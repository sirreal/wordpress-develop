#!/usr/bin/env php
<?php
/**
 * Checks that a CDATA section does not split a text node in the rendered tree.
 *
 * The HTML tokenizer's CDATA section state emits character tokens, so
 * `<svg><g>a<![CDATA[b]]>c` puts one text node "abc" in the DOM, and every
 * oracle renders one line. `WP_HTML_Tag_Processor` reports the three runs as
 * separate `#text`, `#cdata-section`, and `#text` tokens, and the renderer used
 * to flush its pending text on any token whose name was not `#text`. WordPress
 * therefore rendered two lines where no oracle renders two, a false
 * `tree-mismatch` that also hid any genuine divergence later in the same tree.
 */

require_once dirname( __DIR__ ) . '/lib/autoload.php';

use HtmlApiFuzz\Generator;
use HtmlApiFuzz\OracleRenderer;
use HtmlApiFuzz\TreeRenderer;

$failures = 0;

function cdata_smoke_fail( string $message ): void {
	global $failures;
	++$failures;
	fwrite( STDERR, "FAIL: {$message}\n" );
}

$limits = array(
	'maxTokens' => 500,
	'maxNodes'  => 500,
);

/*
 * Every case here is foreign content, where WP_HTML_Tag_Processor recognizes
 * CDATA. The expected tree is the one both source oracles produce.
 */
$cases = array(
	'<svg><g>a<![CDATA[b]]>c'          => "<svg svg>\n  <svg g>\n    \"abc\"\n",
	'<svg><g><![CDATA[b]]>'            => "<svg svg>\n  <svg g>\n    \"b\"\n",
	'<svg><g>a<![CDATA[b]]>'           => "<svg svg>\n  <svg g>\n    \"ab\"\n",
	'<svg><g><![CDATA[b]]>c'           => "<svg svg>\n  <svg g>\n    \"bc\"\n",
	'<svg><g>a<![CDATA[b]]><![CDATA[d]]>e' => "<svg svg>\n  <svg g>\n    \"abde\"\n",
	'<math><mrow>a<![CDATA[b]]>c'      => "<math math>\n  <math mrow>\n    \"abc\"\n",
);

foreach ( $cases as $input => $expected ) {
	$result = TreeRenderer::render_wordpress( $input, Generator::MODE_FRAGMENT_BODY, $limits, 'body' );
	if ( TreeRenderer::STATUS_OK !== ( $result['status'] ?? null ) ) {
		cdata_smoke_fail( "WordPress did not parse {$input}: status=" . (string) ( $result['status'] ?? 'null' ) . ' error=' . (string) ( $result['error'] ?? '' ) );
		continue;
	}

	$actual = rtrim( (string) ( $result['tree'] ?? '' ), "\n" ) . "\n";
	if ( $actual !== $expected ) {
		cdata_smoke_fail( "WordPress tree for {$input}: expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
	}
}

/*
 * A CDATA section must still not merge across an element boundary, and a
 * comment must still break the text node.
 */
$boundaries = array(
	'<svg><g>a<![CDATA[b]]><p>c' => "<svg svg>\n  <svg g>\n    \"ab\"\n<p>\n  \"c\"\n",
	'<svg><g>a<!--x-->b'         => "<svg svg>\n  <svg g>\n    \"a\"\n    <!-- x -->\n    \"b\"\n",
);
foreach ( $boundaries as $input => $expected ) {
	$result = TreeRenderer::render_wordpress( $input, Generator::MODE_FRAGMENT_BODY, $limits, 'body' );
	$actual = rtrim( (string) ( $result['tree'] ?? '' ), "\n" ) . "\n";
	if ( $actual !== $expected ) {
		cdata_smoke_fail( "WordPress tree for {$input}: expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
	}
}

/*
 * The source oracles must agree with the expectations above; if they ever
 * disagree the expectations are wrong, not the renderer.
 */
$oracles = array();
$lexbor_bin = \HtmlApiFuzz\repo_root() . '/tools/html-api-fuzz/oracles/lexbor/build/lexbor-tree-oracle';
if ( is_file( $lexbor_bin ) && is_executable( $lexbor_bin ) ) {
	$oracles['lexbor'] = OracleRenderer::from_options(
		array(
			'dom-oracle'        => OracleRenderer::KIND_LEXBOR_SOURCE,
			'lexbor-oracle-bin' => $lexbor_bin,
		)
	);
}
$html5ever_bin = \HtmlApiFuzz\repo_root() . '/tools/html-api-fuzz/oracles/html5ever/build/html5ever-tree-oracle';
if ( is_file( $html5ever_bin ) && is_executable( $html5ever_bin ) ) {
	$oracles['html5ever'] = OracleRenderer::from_options(
		array(
			'dom-oracle'           => OracleRenderer::KIND_HTML5EVER_SOURCE,
			'html5ever-oracle-bin' => $html5ever_bin,
		)
	);
}
if ( array() === $oracles ) {
	echo "SKIP oracles: build tools/html-api-fuzz/oracles first\n";
}

foreach ( array_merge( $cases, $boundaries ) as $input => $expected ) {
	foreach ( $oracles as $name => $oracle ) {
		$result = $oracle->render( $input, Generator::MODE_FRAGMENT_BODY, $limits, 'body' );
		$actual = rtrim( (string) ( $result['tree'] ?? '' ), "\n" ) . "\n";
		if ( $actual !== $expected ) {
			cdata_smoke_fail( "{$name} tree for {$input}: expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
		}
	}
}

if ( 0 !== $failures ) {
	fwrite( STDERR, "cdata-text-merge-smoke: {$failures} failure(s)\n" );
	exit( 1 );
}

echo 'OK cdata-text-merge-smoke (oracles: ' . ( array() === $oracles ? 'none' : implode( ', ', array_keys( $oracles ) ) ) . ")\n";
