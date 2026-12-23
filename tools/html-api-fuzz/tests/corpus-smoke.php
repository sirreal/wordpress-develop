#!/usr/bin/env php
<?php
/**
 * Checks that corpus-mutated seeds come from the tracked web platform tests,
 * and that a missing corpus stops a run.
 */

require_once dirname( __DIR__ ) . '/lib/autoload.php';

use HtmlApiFuzz\Corpus;
use HtmlApiFuzz\Generator;
use HtmlApiFuzz\Mutator;
use HtmlApiFuzz\Prng;
use HtmlApiFuzz\Worker;

$failures = 0;

function corpus_smoke_check( bool $condition, string $message ): void {
	global $failures;
	if ( ! $condition ) {
		++$failures;
		fwrite( STDERR, "FAIL: {$message}\n" );
	}
}

$tmp = sys_get_temp_dir() . '/html-api-fuzz-corpus-smoke-' . getmypid();
\HtmlApiFuzz\ensure_dir( $tmp . '/dat' );
\HtmlApiFuzz\ensure_dir( $tmp . '/empty' );

$entries = Corpus::entries();
$files   = glob( Corpus::default_directory() . '/*.dat' );
corpus_smoke_check(
	count( $files ) === count( array_unique( array_column( $entries, 'file' ) ) ),
	'every tracked .dat file should supply cases.'
);

file_put_contents(
	$tmp . '/dat/cases.dat',
	"#data\na\n\nb\n#errors\n#document\n| x\n\n#data\n<td>\n#errors\n#document-fragment\ntr\n#document\n| <td>\n\n#data\n<g>\n#errors\n#document-fragment\nsvg desc\n#document\n| <g>\n"
);
corpus_smoke_check(
	array(
		array(
			'file'    => 'cases.dat',
			'line'    => 1,
			'data'    => "a\n\nb",
			'context' => null,
		),
		array(
			'file'    => 'cases.dat',
			'line'    => 9,
			'data'    => '<td>',
			'context' => 'tr',
		),
		array(
			'file'    => 'cases.dat',
			'line'    => 17,
			'data'    => '<g>',
			'context' => 'svg desc',
		),
	) === Corpus::entries( $tmp . '/dat' ),
	'data, line, and context should match the file.'
);

foreach (
	array(
		array( null, Generator::MODE_FULL_DOCUMENT, '' ),
		array( 'body', Generator::MODE_FRAGMENT_BODY, '' ),
		array( 'frameset', Generator::MODE_FULL_DOCUMENT, '<frameset>' ),
		array( 'td', Generator::MODE_FRAGMENT_BODY, '<table><tbody><tr><td>' ),
		array( 'svg svg', Generator::MODE_FRAGMENT_BODY, '<svg>' ),
		array( 'math mi', Generator::MODE_FRAGMENT_BODY, '<math><mi>' ),
	) as list( $context, $mode, $prefix )
) {
	corpus_smoke_check(
		Corpus::mode_for_context( $context ) === $mode && Corpus::prefix_for_context( $context ) === $prefix,
		'wrong mode or prefix for context ' . var_export( $context, true ) . '.'
	);
}

try {
	Corpus::entries( $tmp . '/empty' );
	corpus_smoke_check( false, 'a directory without cases should throw.' );
} catch ( \RuntimeException $e ) {
	corpus_smoke_check( str_contains( $e->getMessage(), $tmp . '/empty' ), 'the exception should name the directory.' );
}

foreach ( $entries as $entry ) {
	if ( implode( '', Mutator::tokens( $entry['data'] ) ) !== $entry['data'] ) {
		corpus_smoke_check( false, "the mutator's tokens should join to the input: {$entry['file']}:{$entry['line']}." );
	}
}
corpus_smoke_check(
	array( '<!--a>b-->', '<p class=x>', 'c', '</p>', '<', '3' ) === Mutator::tokens( '<!--a>b--><p class=x>c</p><3' ),
	'the mutator should split tags, comments, and text.'
);

$operations = array();
for ( $seed = 0; $seed < 1000; $seed++ ) {
	$mutation   = Mutator::mutate( '<p>a<b>c</p>', new Prng( $seed ), $entries );
	$operations = array_merge( $operations, $mutation['operations'] );
}
corpus_smoke_check( 16 === count( array_unique( $operations ) ), 'every mutation should apply to an ordinary input.' );

$inputs = array();
foreach ( array( 'first', 'second' ) as $run ) {
	$result           = Worker::run(
		array(
			'seed'                  => '1',
			'corpus-mutate-percent' => '100',
			'output-dir'            => "{$tmp}/{$run}",
		)
	);
	$inputs[ $run ] = file_get_contents( "{$tmp}/{$run}/input.bin" );
	corpus_smoke_check( 'corpus-mutated' === $result['inputSource'], 'a corpus seed should not fall back to the generator.' );
}
corpus_smoke_check( $inputs['first'] === $inputs['second'], 'a corpus seed should always produce the same input.' );

$result = Worker::run(
	array(
		'seed'                  => '1',
		'corpus-mutate-percent' => '0',
		'output-dir'            => $tmp . '/generated',
	)
);
corpus_smoke_check( 'generated' === $result['inputSource'], '--corpus-mutate-percent 0 should use the generator.' );

if ( $failures > 0 ) {
	exit( 1 );
}
printf( "OK corpus-smoke (%d cases from %d files)\n", count( $entries ), count( $files ) );
