<?php
/**
 * Checks --html5ever-lanes and the syntax that html5ever does not support.
 *
 * Usage: php tools/html-api-fuzz/tests/html5ever-lanes-smoke.php
 */
require_once dirname( __DIR__ ) . '/lib/autoload.php';

use HtmlApiFuzz\Generator;
use HtmlApiFuzz\HtmlApiBootstrap;
use HtmlApiFuzz\OracleRenderer;
use HtmlApiFuzz\Worker;

function html5ever_lanes_smoke_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

HtmlApiBootstrap::load();
$html5ever = OracleRenderer::from_options( array( 'dom-oracle' => OracleRenderer::KIND_HTML5EVER_SOURCE ) );
if ( true !== ( $html5ever->metadata()['available'] ?? false ) ) {
	echo "SKIP html5ever-lanes-smoke: the html5ever oracle is not built\n";
	exit( 0 );
}

$limits   = array(
	'maxTokens' => 2000,
	'maxNodes'  => 3000,
);
$evaluate = static function ( string $html ) use ( $html5ever, $limits ): array {
	return Worker::evaluate_input( $html, 1, 'replay', Generator::MODE_FRAGMENT_BODY, null, 'body', null, 'input-base64', $limits, false, $html5ever );
};

$result = $evaluate( '<p><?target data?>' );
html5ever_lanes_smoke_assert( 'oracle-unsupported' === $result['status'], 'Expected a processing instruction to be unsupported by html5ever, got ' . $result['status'] . '.' );
html5ever_lanes_smoke_assert( false === $result['oracleExecuted'], 'Expected html5ever not to run on unsupported syntax.' );

$result = $evaluate( '<p><?1 bogus comment>' );
html5ever_lanes_smoke_assert( true === $result['oracleExecuted'], 'Expected html5ever to run on a bogus comment.' );
html5ever_lanes_smoke_assert( 'tree-mismatch' !== ( $result['failureClass'] ?? null ), 'Expected html5ever to agree on a bogus comment.' );

$run_dir = sys_get_temp_dir() . '/html-api-fuzz-html5ever-lanes-' . getmypid();
$proc    = \HtmlApiFuzz\run_php_process(
	array( dirname( __DIR__ ) . '/launcher.php', '--lanes', '2', '--html5ever-lanes', '1', '--max-seeds', '6', '--duration-seconds', '0', '--max-input-bytes', '512', '--output-dir', $run_dir ),
	\HtmlApiFuzz\repo_root(),
	60000
);
$kinds = array();
foreach ( array( '00', '01' ) as $lane ) {
	$path = "{$run_dir}/lane-{$lane}/" . \HtmlApiFuzz\ResultStore::FILENAME;
	html5ever_lanes_smoke_assert( is_file( $path ), 'Expected a result store for each lane: ' . substr( $proc['output'], -500 ) );
	$db      = new SQLite3( $path, SQLITE3_OPEN_READONLY );
	$kinds[] = $db->querySingle( 'SELECT group_concat( DISTINCT oracle_kind ) FROM attempts' );
	$db->close();
}
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $run_dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $file ) {
	$file->isDir() ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
}
rmdir( $run_dir );
html5ever_lanes_smoke_assert(
	array( OracleRenderer::KIND_LEXBOR_SOURCE, OracleRenderer::KIND_HTML5EVER_SOURCE ) === $kinds,
	'Expected the last lane to use html5ever, got ' . implode( ' and ', array_map( 'strval', $kinds ) ) . '.'
);

echo "OK html5ever-lanes-smoke\n";
