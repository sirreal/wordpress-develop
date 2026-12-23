#!/usr/bin/env php
<?php
require_once dirname( __DIR__ ) . '/lib/autoload.php';

use HtmlApiFuzz\Generator;
use HtmlApiFuzz\InputRepair;

function html_api_fuzz_repair_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function html_api_fuzz_repair_parse_error( string $html ): ?string {
	$processor = WP_HTML_Processor::create_fragment( $html );
	while ( $processor->next_token() ) {
		continue;
	}
	return $processor->get_last_error();
}

HtmlApiFuzz\HtmlApiBootstrap::load();

/*
 * PLAINTEXT is unsupported, and the text after it is parsed as markup only when
 * the token is removed.
 */
$unsupported = '<p>one<plaintext><em>two</em>';
html_api_fuzz_repair_assert( WP_HTML_Processor::ERROR_UNSUPPORTED === html_api_fuzz_repair_parse_error( $unsupported ), 'the fixture should be unsupported.' );

$outputs = array();
for ( $seed = 1; $seed <= 200; $seed++ ) {
	$result = InputRepair::repair( $unsupported, $seed, Generator::MODE_FRAGMENT_BODY );
	html_api_fuzz_repair_assert( InputRepair::repair( $unsupported, $seed, Generator::MODE_FRAGMENT_BODY ) === $result, "seed {$seed} should always repair the same way." );
	$outputs[ $result['repair']['strategy'] ][ $result['input'] ] = $result['repair'];
}
ksort( $outputs );

html_api_fuzz_repair_assert( array( 'cut', 'none', 'remove' ) === array_keys( $outputs ), 'seeds should cover both strategies and leave some inputs alone.' );
html_api_fuzz_repair_assert( array( $unsupported ) === array_keys( $outputs['none'] ), 'an unselected seed should keep its input.' );
html_api_fuzz_repair_assert( array( '<p>one' ) === array_keys( $outputs['cut'] ), 'cutting should keep only the input before the unsupported token.' );
html_api_fuzz_repair_assert( array( '<p>one<em>two</em>' ) === array_keys( $outputs['remove'] ), 'removing should keep the input after the unsupported token.' );

$removed = $outputs['remove']['<p>one<em>two</em>'];
html_api_fuzz_repair_assert( 'repaired' === $removed['status'] && 1 === $removed['removed'] && false === $removed['cut'], 'a removal should be recorded.' );
html_api_fuzz_repair_assert( strlen( $unsupported ) === $removed['originalLength'], 'the original length should be recorded.' );
html_api_fuzz_repair_assert( array( 'Cannot process PLAINTEXT elements.' ) === $removed['reasons'], 'the unsupported reason should be recorded once.' );

// More unsupported tokens than the removal limit.
$many = str_repeat( '<plaintext>x', InputRepair::MAX_REMOVALS + 5 );
for ( $seed = 1; $seed <= 50; $seed++ ) {
	$result = InputRepair::repair( $many, $seed, Generator::MODE_FRAGMENT_BODY, 'body', 100 );
	html_api_fuzz_repair_assert( true === $result['repair']['cut'], 'an input over the removal limit should be cut.' );
	html_api_fuzz_repair_assert( null === html_api_fuzz_repair_parse_error( $result['input'] ), 'a repaired input should be supported.' );
	html_api_fuzz_repair_assert( $many === InputRepair::repair( $many, $seed, Generator::MODE_FRAGMENT_BODY, 'body', 0 )['input'], 'zero percent should turn repair off.' );
}

// An unclosed RCDATA element, a comment and a tag that end with the input.
$incomplete = array(
	'<p>a<title>b<em>c</em>' => array( '<p>a', '<p>atitle>b<em>c</em>' ),
	'<p>a<!--b'              => array( '<p>a', '<p>a!--b' ),
	'<p>a<em b="c'           => array( '<p>a', '<p>aem b="c' ),
);
foreach ( $incomplete as $html => $expected ) {
	$outputs = array();
	for ( $seed = 1; $seed <= 50; $seed++ ) {
		$result                      = InputRepair::repair( $html, $seed, Generator::MODE_FRAGMENT_BODY, 'body', 100 );
		$outputs[ $result['input'] ] = $result['repair']['reasons'];
	}
	ksort( $outputs );
	html_api_fuzz_repair_assert( array_fill_keys( $expected, array( InputRepair::INCOMPLETE ) ) === $outputs, "both strategies should repair {$html}" );
}

$supported = InputRepair::repair( '<p>one', 1, Generator::MODE_FRAGMENT_BODY, 'body', 100 );
html_api_fuzz_repair_assert( '<p>one' === $supported['input'] && 'not-needed' === $supported['repair']['status'], 'a supported input should not change.' );

// Replayed inputs reach the parser unchanged.
$output_dir = sys_get_temp_dir() . '/html-api-fuzz-input-repair-' . getmypid();
$replayed   = HtmlApiFuzz\Worker::run(
	array(
		'input-base64'   => base64_encode( $unsupported ),
		'repair-percent' => '100',
		'output-dir'     => $output_dir,
	)
);
html_api_fuzz_repair_assert( 'unsupported' === $replayed['status'] && sha1( $unsupported ) === $replayed['inputSha1'], 'a direct input should not be repaired.' );
$generated = HtmlApiFuzz\Worker::run(
	array(
		'seed'                  => '1',
		'corpus-mutate-percent' => '0',
		'repair-percent'        => '100',
		'output-dir'            => $output_dir,
	)
);
html_api_fuzz_repair_assert( isset( $generated['generator']['repair']['strategy'] ), 'a generated result should record its repair.' );
html_api_fuzz_repair_assert( $generated['inputLength'] === $generated['generator']['byteLength'], 'the recorded byte length should describe the repaired input.' );
array_map( 'unlink', glob( $output_dir . '/*' ) );
rmdir( $output_dir );

echo "input-repair smoke passed\n";
