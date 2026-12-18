#!/usr/bin/env php
<?php
/**
 * Checks the set_modifiable_text() mutation invariant in TagInvariants.
 *
 * The invariant picks one token that can hold modifiable text and one
 * replacement from the input bytes, so this test drives it through inputs
 * whose only candidate token is known and asserts on the failure names.
 */

require_once dirname( __DIR__ ) . '/lib/autoload.php';

use HtmlApiFuzz\Generator;
use HtmlApiFuzz\TagInvariants;

$failures = 0;

function modifiable_text_smoke_fail( string $message ): void {
	global $failures;
	++$failures;
	fwrite( STDERR, "FAIL: {$message}\n" );
}

/**
 * @return array<int, string>
 */
function modifiable_text_smoke_failure_names( string $html ): array {
	$result = TagInvariants::check( $html, array( 'maxTokens' => 2000 ), Generator::MODE_FRAGMENT_BODY, 'body' );

	return array_values(
		array_filter(
			array_map(
				static function ( array $failure ): string {
					return (string) ( $failure['name'] ?? '' );
				},
				$result['failures'] ?? array()
			),
			static function ( string $name ): bool {
				return str_starts_with( $name, 'modifiable-text-' );
			}
		)
	);
}

\HtmlApiFuzz\HtmlApiBootstrap::load();

/*
 * Inputs whose modifiable-text token accepts every replacement the invariant
 * may choose and reads it back unchanged.
 */
$clean = array(
	'',
	'<div></div>',
	'text only',
	'<p>a &amp; b</p>',
	'<!-- comment -->',
	'<?target data?>',
	'<textarea>a</textarea>',
	'<title>a</title>',
	'<xmp>a</xmp>',
	'<iframe>a</iframe>',
	'<noembed>a</noembed>',
	'<noframes>a</noframes>',
	'<script>a</script>',
	'<script type="text/plain">a</script>',
	'<style>a</style>',
	"<pre>\na</pre>",
	"<textarea>\na</textarea>",
);
foreach ( $clean as $html ) {
	$names = modifiable_text_smoke_failure_names( $html );
	if ( array() !== $names ) {
		modifiable_text_smoke_fail( 'Unexpected failure for ' . var_export( $html, true ) . ': ' . json_encode( $names ) );
	}
}

/*
 * A stray closing tag of a special element is a candidate token, and the
 * only one in these inputs. On 2026-12-18 set_modifiable_text() returned
 * true on it and wrote the text at the start of the document, so while that
 * holds the invariant must report it whichever replacement it chooses.
 */
$processor = new WP_HTML_Tag_Processor( 'a</textarea>b' );
$processor->next_token();
$processor->next_token();
if ( $processor->set_modifiable_text( 'x' ) ) {
	foreach ( array( '<b></textarea>', '<i></xmp>', '<b></title>' ) as $html ) {
		$names = modifiable_text_smoke_failure_names( $html );
		if ( array() === $names ) {
			modifiable_text_smoke_fail( 'No modifiable-text failure for ' . var_export( $html, true ) . '.' );
		}
	}
}

if ( 0 !== $failures ) {
	fwrite( STDERR, "modifiable-text-mutation-smoke: {$failures} failure(s)\n" );
	exit( 1 );
}

echo "OK modifiable-text-mutation-smoke\n";
