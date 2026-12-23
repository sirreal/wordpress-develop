#!/usr/bin/env php
<?php
require_once dirname( __DIR__ ) . '/lib/autoload.php';

use HtmlApiFuzz\EditSequence;
use HtmlApiFuzz\Generator;

\HtmlApiFuzz\HtmlApiBootstrap::load();

function html_api_fuzz_smoke_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

// The operations depend on the seed alone and cover every kind.
$kinds = array();
for ( $seed = 1; $seed <= 300; $seed++ ) {
	$operations = EditSequence::operations( $seed );
	html_api_fuzz_smoke_assert( $operations === EditSequence::operations( $seed ), "Seed {$seed} must always give the same operations." );
	foreach ( $operations as $operation ) {
		$kinds[ $operation[0] ] = true;
	}
}
foreach ( array( 'next-tag', 'next-token', 'set', 'remove', 'add-class', 'remove-class', 'text', 'bookmark', 'release', 'seek', 'flush' ) as $kind ) {
	html_api_fuzz_smoke_assert( isset( $kinds[ $kind ] ), "Expected some seed to generate a {$kind} operation." );
}

// Correct edits must pass, including what the API documents as allowed.
$passing = array(
	'edits, seek and text'          => array(
		'<div id=a class="x y">one</div><p>two</p>',
		array( array( 'next-tag', 1 ), array( 'bookmark', 'm' ), array( 'set', 'title', '<&"' ), array( 'next-tag', 1 ), array( 'set', 'data-a', true ), array( 'next-token', 1 ), array( 'text', 'a&b<c' ), array( 'seek', 'm' ), array( 'remove', 'id' ), array( 'remove-class', 'x' ) ),
	),
	'pending attribute removed'     => array( '<p>x', array( array( 'next-tag', 1 ), array( 'set', 'title', 'v' ), array( 'remove', 'title' ) ) ),
	'invalid name and end tag'      => array( '<p>x</p>', array( array( 'next-tag', 1 ), array( 'set', 'a b', 'v' ), array( 'next-token', 2 ), array( 'set', 'title', 'v' ), array( 'add-class', 'c' ) ) ),
	'NUL value'                     => array( '<p>x</p>', array( array( 'next-tag', 1 ), array( 'set', 'title', "a\0b" ) ) ),
	'edits after the last token'    => array( '<p>', array( array( 'next-token', 5 ), array( 'set', 'title', 'v' ), array( 'bookmark', 'm' ) ) ),
	'end tag of a BR'               => array( '</br><i>', array( array( 'next-token', 1 ), array( 'set', 'title', 'v' ) ) ),
);
foreach ( $passing as $name => list( $html, $operations ) ) {
	$result = EditSequence::check_operations( $html, array( 1 => $operations ), Generator::MODE_FRAGMENT_BODY );
	html_api_fuzz_smoke_assert( true === $result['ok'], "Expected no failure for {$name}: " . json_encode( $result ) );
	html_api_fuzz_smoke_assert( 2 === count( $result['engines'] ), "Expected both processors to run for {$name}." );
}

/*
 * A Tag Processor that corrupts edits must be reported, reduced to the
 * operation that fails, and given a signature free of generated names.
 */
$broken = new class( '' ) extends WP_HTML_Tag_Processor {
	public function set_attribute( $name, $value ): bool {
		return parent::set_attribute( $name, is_string( $value ) && 'class' !== $name ? $value . '!' : $value );
	}
};
EditSequence::$tag_processor_class = get_class( $broken );

$signatures = array();
foreach ( array( 'title', 'data-ab' ) as $name ) {
	$result = EditSequence::check_operations(
		'<div id=a>one</div><p>two</p>',
		array( 1 => array( array( 'next-tag', 1 ), array( 'add-class', 'cc' ), array( 'bookmark', 'm' ), array( 'next-tag', 1 ), array( 'set', $name, 'x' ), array( 'seek', 'm' ) ) ),
		Generator::MODE_FRAGMENT_BODY
	);
	html_api_fuzz_smoke_assert( false === $result['ok'], 'Expected a corrupted value to be reported.' );
	html_api_fuzz_smoke_assert( array( 'set' ) === $result['failure']['operationKinds'], 'Expected the sequence to be reduced to one edit: ' . json_encode( $result['failure'] ) );
	$signature    = \HtmlApiFuzz\Signature::from_result( array( 'ok' => false, 'failureClass' => 'edit-sequence-failed', 'editSequences' => $result ) );
	$signatures[] = $signature['hash'];
}
html_api_fuzz_smoke_assert( $signatures[0] === $signatures[1], 'Expected one signature for one defect.' );

echo "OK edit-sequence-smoke\n";
