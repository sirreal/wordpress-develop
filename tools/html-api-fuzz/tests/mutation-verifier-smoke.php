#!/usr/bin/env php
<?php
/**
 * Checks that the set_attribute() mutation oracle verifies the tag it mutated.
 *
 * `WP_HTML_Tag_Processor::next_tag()` skips a `</br>` in the source, while
 * `next_token()` reports the BR the tokenizer synthesizes from it as a start
 * tag ("Reports all BR tags as opening tags"). The mutator selects with
 * next_tag() and the verifier used to scan with next_token(), so every input
 * beginning with `</br>` reported a false `mutation-attribute-missing`: the
 * verifier looked at the synthesized BR, not at the tag set_attribute() had
 * written to.
 *
 * The July 2026 campaign reported that as signature 0e85461c5c58 (26 hits) and
 * as the second failure of signature a71bb6fef5d4, which the campaign then
 * misfiled as a tag-invariant failure rather than the resource limit it is.
 */

require_once dirname( __DIR__ ) . '/lib/autoload.php';

use HtmlApiFuzz\Generator;
use HtmlApiFuzz\TagInvariants;

$failures = 0;

function mutation_smoke_fail( string $message ): void {
	global $failures;
	++$failures;
	fwrite( STDERR, "FAIL: {$message}\n" );
}

/**
 * @return array<int, string>
 */
function mutation_smoke_failure_names( string $html ): array {
	$result = TagInvariants::check( $html, array( 'maxTokens' => 2000 ), Generator::MODE_FRAGMENT_BODY, 'body' );

	return array_map(
		static function ( array $failure ): string {
			return (string) ( $failure['name'] ?? '' );
		},
		$result['failures'] ?? array()
	);
}

\HtmlApiFuzz\HtmlApiBootstrap::load();

/*
 * The asymmetry that caused the bug. If core ever makes the two selections
 * agree, this test says so and the verifier can be simplified.
 */
$processor = new WP_HTML_Tag_Processor( '</br><strong a=1>' );
if ( ! $processor->next_token() ) {
	mutation_smoke_fail( 'next_token() found no token in "</br><strong a=1>".' );
} elseif ( 'BR' !== $processor->get_token_name() || $processor->is_tag_closer() ) {
	mutation_smoke_fail(
		sprintf(
			'Expected next_token() to report "</br>" as a BR start tag; got name=%s closer=%s.',
			var_export( $processor->get_token_name(), true ),
			var_export( $processor->is_tag_closer(), true )
		)
	);
}

$processor = new WP_HTML_Tag_Processor( '</br><strong a=1>' );
if ( ! $processor->next_tag() || 'STRONG' !== $processor->get_tag() ) {
	mutation_smoke_fail(
		sprintf(
			'Expected next_tag() to skip "</br>" and select STRONG; got %s.',
			var_export( $processor->get_tag(), true )
		)
	);
}

/*
 * Inputs whose first next_tag() match follows a `</br>`. Every one of these
 * reported mutation-attribute-missing before the verifier used next_tag().
 */
$clean = array(
	'</br><strong a=1>',
	'</br>x<div>',
	'</br></br><p id=a>',
	'</br><svg><g>',
	'</br><table><tr><td>x',
	'</br><template><b>',
	"</br>\n<a href='#'>t</a>",
);
foreach ( $clean as $html ) {
	$names = mutation_smoke_failure_names( $html );
	if ( in_array( 'mutation-attribute-missing', $names, true ) ) {
		mutation_smoke_fail( 'False mutation-attribute-missing for ' . var_export( $html, true ) . '; failures: ' . json_encode( $names ) );
	}
	if ( in_array( 'mutation-removed-first-tag', $names, true ) ) {
		mutation_smoke_fail( 'False mutation-removed-first-tag for ' . var_export( $html, true ) . '; failures: ' . json_encode( $names ) );
	}
}

/*
 * Ordinary documents and documents with no mutable tag must stay clean too:
 * the mutator returns early when next_tag() finds nothing, so the verifier
 * must never run on them.
 */
$also_clean = array(
	'<div>x</div>',
	'<p><b>bold</b></p>',
	'</br>',
	'</br></br>',
	'',
	'text only',
	'<!-- comment -->',
	'<?target data?>',
);
foreach ( $also_clean as $html ) {
	$names = mutation_smoke_failure_names( $html );
	$mutation_names = array_values(
		array_filter(
			$names,
			static function ( string $name ): bool {
				return str_starts_with( $name, 'mutation-' );
			}
		)
	);
	if ( array() !== $mutation_names ) {
		mutation_smoke_fail( 'Unexpected mutation failure for ' . var_export( $html, true ) . ': ' . json_encode( $mutation_names ) );
	}
}

/*
 * The verifier must still see the attribute the mutator wrote, on the tag
 * next_tag() selects, for each of the inputs above.
 */
foreach ( array_merge( $clean, array( '<div>x</div>' ) ) as $html ) {
	$mutator = new WP_HTML_Tag_Processor( $html );
	if ( ! $mutator->next_tag() ) {
		continue;
	}
	if ( ! $mutator->set_attribute( 'data-fuzz', '1' ) ) {
		continue;
	}

	$verifier = new WP_HTML_Tag_Processor( $mutator->get_updated_html() );
	if ( ! $verifier->next_tag() ) {
		mutation_smoke_fail( 'next_tag() found no tag after mutating ' . var_export( $html, true ) . '.' );
		continue;
	}
	if ( '1' !== $verifier->get_attribute( 'data-fuzz' ) ) {
		mutation_smoke_fail( 'The mutated tag lost data-fuzz for ' . var_export( $html, true ) . ': ' . var_export( $mutator->get_updated_html(), true ) );
	}
}

if ( 0 !== $failures ) {
	fwrite( STDERR, "mutation-verifier-smoke: {$failures} failure(s)\n" );
	exit( 1 );
}

echo "OK mutation-verifier-smoke\n";
