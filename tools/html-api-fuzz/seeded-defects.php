#!/usr/bin/env php
<?php
/**
 * Measures which deliberate parser defects the fuzz inputs catch.
 *
 * Each defect in `seeded-defects/defects.php` changes one place in a scratch
 * copy of the HTML API. Every copy gets the same seeds. A defect is caught by a
 * seed that fails with it, and passes or fails with another signature without
 * it. A seed whose input and tree stay the same is not checked further, so a
 * defect that only shows after an edit or in normalized output counts as missed.
 */
require_once __DIR__ . '/lib/autoload.php';

use HtmlApiFuzz\CachedOracleRenderer;
use HtmlApiFuzz\Corpus;
use HtmlApiFuzz\Generator;
use HtmlApiFuzz\HtmlApiBootstrap;
use HtmlApiFuzz\InputRepair;
use HtmlApiFuzz\OracleRenderer;
use HtmlApiFuzz\TreeRenderer;
use HtmlApiFuzz\Worker;

const HTML_API_FUZZ_SEEDED_LIMITS = array(
	'maxTokens' => 2000,
	'maxNodes'  => 3000,
);

function seeded_defects_input( int $seed, int $max_input_bytes, int $corpus_percent ): array {
	$selects = new ReflectionMethod( Worker::class, 'seed_selects_corpus_stage' );
	if ( $selects->invoke( null, $seed, $corpus_percent ) ) {
		$corpus = ( new ReflectionMethod( Worker::class, 'corpus_mutated_input' ) )->invoke( null, $seed, 'auto', $max_input_bytes );
		return array( $corpus['input'], $corpus['mode'], 'body', 'corpus-mutated' );
	}
	$generated = Generator::generate( $seed, 'auto', 'auto', 'auto', $max_input_bytes );
	return array( $generated['input'], $generated['mode'], $generated['fragmentContext'], $generated['profile'] );
}

function seeded_defects_evaluate( int $seed, array $options, OracleRenderer $oracle, ?string $expected_tree = null ): ?array {
	list( $input, $mode, $context, $profile ) = seeded_defects_input( $seed, $options['maxInputBytes'], $options['corpusPercent'] );

	$input = InputRepair::repair( $input, $seed, $mode, $context )['input'];
	$tree  = TreeRenderer::render_wordpress( $input, $mode, HTML_API_FUZZ_SEEDED_LIMITS, $context );
	$tree  = sha1( $input . "\0" . $tree['status'] . ( $tree['tree'] ?? '' ) );
	if ( $tree === $expected_tree ) {
		return null;
	}

	$result = Worker::evaluate_input( $input, $seed, $profile, $mode, null, $context, null, 'generated', HTML_API_FUZZ_SEEDED_LIMITS, false, $oracle );
	return array(
		'ok'       => $result['ok'],
		'status'   => $result['status'],
		'class'    => $result['failureClass'] ?? null,
		'hash'     => $result['signature']['hash'] ?? null,
		'compared' => $result['oracleExecuted'],
		'length'   => strlen( $input ),
		'profile'  => $profile,
		'tree'     => $tree,
	);
}

function seeded_defects_corpus_trees(): string {
	$trees = '';
	foreach ( Corpus::entries() as $entry ) {
		foreach ( Generator::modes() as $mode ) {
			$rendered = TreeRenderer::render_wordpress( $entry['data'], $mode );
			$trees   .= $rendered['status'] . ' ' . sha1( $rendered['tree'] ?? '' ) . "\n";
		}
	}
	return $trees;
}

function seeded_defects_apply( array $defect, string $directory ): void {
	list( $file, $anchor, $search, $replace ) = $defect;

	$source = \HtmlApiFuzz\repo_root() . '/src/wp-includes/html-api';
	\HtmlApiFuzz\ensure_dir( $directory );
	foreach ( glob( $source . '/*.php' ) as $path ) {
		copy( $path, $directory . '/' . basename( $path ) );
	}
	$code   = file_get_contents( "{$source}/{$file}" );
	$anchor = strpos( $code, $anchor );
	$at     = false === $anchor ? false : strpos( $code, $search, $anchor );
	if ( false === $at ) {
		throw new RuntimeException( "The defect does not match the current {$file}." );
	}
	file_put_contents( "{$directory}/{$file}", substr_replace( $code, $replace, $at, strlen( $search ) ) );
}

$options = \HtmlApiFuzz\parse_cli_options( $argv );
if ( \HtmlApiFuzz\option_bool( $options, 'help', false ) ) {
	echo "Usage: php tools/html-api-fuzz/seeded-defects.php [--start-seed N] [--seeds N] [--jobs N] [--only NAME,...] [--stop-after N] [--max-input-bytes N] [--corpus-mutate-percent N] [--lexbor-oracle-bin PATH] --output-dir DIR\n";
	exit( 0 );
}

$output_dir = \HtmlApiFuzz\option_string( $options, 'output-dir', null );
if ( null === $output_dir ) {
	fwrite( STDERR, "--output-dir is required.\n" );
	exit( 1 );
}
$start_seed = \HtmlApiFuzz\option_int( $options, 'start-seed', 1 );
$seeds      = \HtmlApiFuzz\option_int( $options, 'seeds', 1200 );
$jobs       = max( 1, \HtmlApiFuzz\option_int( $options, 'jobs', 4 ) );
$stop_after = max( 1, \HtmlApiFuzz\option_int( $options, 'stop-after', 5 ) );
$settings   = array(
	'maxInputBytes' => \HtmlApiFuzz\option_int( $options, 'max-input-bytes', 4096 ),
	'corpusPercent' => \HtmlApiFuzz\option_int( $options, 'corpus-mutate-percent', 20 ),
);
$defects    = require __DIR__ . '/seeded-defects/defects.php';
$only       = \HtmlApiFuzz\option_string( $options, 'only', null );
if ( null !== $only ) {
	$defects = array_intersect_key( $defects, array_flip( explode( ',', $only ) ) );
}

$worker = \HtmlApiFuzz\option_string( $options, 'worker', null );
if ( null !== $worker ) {
	$oracle = OracleRenderer::from_options( $options );

	if ( 0 === strpos( $worker, 'baseline-' ) ) {
		HtmlApiBootstrap::load();
		$cache    = new CachedOracleRenderer( $oracle );
		$outcomes = array();
		$started  = microtime( true );
		for ( $seed = $start_seed + (int) substr( $worker, 9 ); $seed < $start_seed + $seeds; $seed += $jobs ) {
			$outcomes[ $seed ] = seeded_defects_evaluate( $seed, $settings, $cache );
		}
		$report = array(
			'outcomes' => $outcomes,
			'oracle'   => $cache->results(),
			'seconds'  => microtime( true ) - $started,
			'trees'    => 'baseline-0' === $worker ? seeded_defects_corpus_trees() : '',
		);
	} else {
		$directory = "{$output_dir}/{$worker}";
		seeded_defects_apply( $defects[ $worker ], $directory );
		HtmlApiBootstrap::load( $directory );
		$baseline = unserialize( file_get_contents( "{$output_dir}/baseline.ser" ), array( 'allowed_classes' => false ) );
		$cache    = new CachedOracleRenderer( $oracle, $baseline['oracle'] );
		$changed  = array_diff_assoc( explode( "\n", seeded_defects_corpus_trees() ), explode( "\n", $baseline['trees'] ) );
		$report   = array(
			'corpusChanged' => count( $changed ),
			'corpusWrong'   => count( preg_grep( '/^ok /', $changed ) ),
			'caught'        => array(),
			'statusOnly'    => 0,
			'seedsRun'      => 0,
		);
		$running_seed = null;
		register_shutdown_function(
			static function () use ( &$running_seed, &$report, $output_dir, $worker ) {
				if ( null !== $running_seed ) {
					$report['caught'][ $running_seed ] = 'no-result';
					file_put_contents( "{$output_dir}/{$worker}.ser", serialize( $report ) );
				}
			}
		);
		foreach ( $baseline['outcomes'] as $seed => $expected ) {
			// A defect can make the parser loop forever or exhaust the memory limit.
			set_time_limit( 10 );
			$running_seed = $seed;
			++$report['seedsRun'];
			$actual = seeded_defects_evaluate( $seed, $settings, $cache, $expected['tree'] );
			if ( null === $actual ) {
				continue;
			}
			if ( ! $actual['ok'] && $actual['hash'] !== $expected['hash'] ) {
				$report['caught'][ $seed ] = $actual['class'];
				if ( count( $report['caught'] ) >= $stop_after ) {
					break;
				}
			} elseif ( $actual['status'] !== $expected['status'] || $actual['hash'] !== $expected['hash'] ) {
				++$report['statusOnly'];
			}
		}
		$running_seed = null;
	}
	file_put_contents( "{$output_dir}/{$worker}.ser", serialize( $report ) );
	exit( 0 );
}

/**
 * @param string[] $workers Worker names.
 */
function seeded_defects_run( array $workers, int $jobs, array $arguments, string $output_dir ): void {
	$running = array();
	while ( $workers || $running ) {
		while ( $workers && count( $running ) < $jobs ) {
			$name    = array_shift( $workers );
			$pipes   = array();
			$log     = array( 'file', "{$output_dir}/{$name}.log", 'w' );
			$process = proc_open( array_merge( array( PHP_BINARY ), $arguments, array( '--worker', $name ) ), array( 1 => $log, 2 => $log ), $pipes );
			if ( false === $process ) {
				throw new RuntimeException( "Could not start {$name}." );
			}
			$running[ $name ] = $process;
		}
		foreach ( $running as $name => $process ) {
			$status = proc_get_status( $process );
			if ( ! $status['running'] ) {
				unset( $running[ $name ] );
				proc_close( $process );
			}
		}
		usleep( 20000 );
	}
}

\HtmlApiFuzz\ensure_dir( $output_dir );
$arguments = array_merge( array( '-d', 'memory_limit=1G', __FILE__ ), array_slice( $argv, 1 ) );
$baselines = array();
for ( $i = 0; $i < $jobs; $i++ ) {
	$baselines[] = "baseline-{$i}";
}
seeded_defects_run( $baselines, $jobs, $arguments, $output_dir );

$merged = array( 'outcomes' => array(), 'oracle' => array(), 'trees' => '', 'seconds' => 0 );
foreach ( $baselines as $name ) {
	$part                = unserialize( file_get_contents( "{$output_dir}/{$name}.ser" ), array( 'allowed_classes' => false ) );
	$merged['outcomes'] += $part['outcomes'];
	$merged['oracle']   += $part['oracle'];
	$merged['trees']    .= $part['trees'];
	$merged['seconds']  += $part['seconds'];
}
ksort( $merged['outcomes'] );
file_put_contents( "{$output_dir}/baseline.ser", serialize( $merged ) );

$compared = count( array_filter( array_column( $merged['outcomes'], 'compared' ) ) );
printf(
	"Baseline: %d seeds, %d compared (%.1f%%), %d failed, %.1f compared per process second, %d bytes on average.\n",
	count( $merged['outcomes'] ),
	$compared,
	100 * $compared / count( $merged['outcomes'] ),
	count( array_filter( $merged['outcomes'], static function ( $outcome ) { return ! $outcome['ok']; } ) ),
	$compared / $merged['seconds'],
	array_sum( array_column( $merged['outcomes'], 'length' ) ) / count( $merged['outcomes'] )
);

if ( 2 * $compared < count( $merged['outcomes'] ) ) {
	fwrite( STDERR, "Fewer than half of the seeds were compared with the oracle, so the count of caught defects would mean nothing.\n" );
	exit( 1 );
}

seeded_defects_run( array_keys( $defects ), $jobs, $arguments, $output_dir );

$rows = array();
foreach ( array_keys( $defects ) as $name ) {
	$path = "{$output_dir}/{$name}.ser";
	if ( ! is_file( $path ) ) {
		printf( "ERROR %s: %s\n", $name, trim( substr( (string) file_get_contents( "{$output_dir}/{$name}.log" ), 0, 500 ) ) );
		continue;
	}
	$report        = unserialize( file_get_contents( $path ), array( 'allowed_classes' => false ) );
	$rows[ $name ] = $report + array( 'rate' => 1000 * count( $report['caught'] ) / $report['seedsRun'] );
}
uasort( $rows, static function ( $a, $b ) { return $a['rate'] <=> $b['rate']; } );
printf( "%-32s %10s %10s %12s %14s %14s\n", 'defect', 'per 1000', 'first seed', 'status only', 'corpus changed', 'and complete' );
foreach ( $rows as $name => $row ) {
	printf( "%-32s %10.1f %10s %12d %14d %14d\n", $name, $row['rate'], array_key_first( $row['caught'] ) ?? '-', $row['statusOnly'], $row['corpusChanged'], $row['corpusWrong'] );
}
printf( "Caught %d of %d.\n", count( array_filter( array_column( $rows, 'caught' ) ) ), count( $rows ) );
