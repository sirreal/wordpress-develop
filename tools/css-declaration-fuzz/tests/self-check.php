#!/usr/bin/env php
<?php
require_once dirname( __DIR__ ) . '/lib/autoload.php';

use CssDeclarationFuzz\CaseGenerator;
use CssDeclarationFuzz\Worker;

\CssDeclarationFuzz\throw_on_php_error();

function css_declaration_fuzz_check( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "self-check failed: {$message}\n" );
		exit( 1 );
	}
}

css_declaration_fuzz_check(
	array(
		array( 'name' => 'color', 'important' => false ),
		array( 'name' => 'color', 'important' => true ),
		array( 'name' => '--Tone', 'important' => false ),
	) === Worker::capture_style( 'COLOR: red; c\\6f lor: blue !/**/important; --Tone: warm' ),
	'known declaration traversal'
);

css_declaration_fuzz_check(
	array( array( 'name' => 'color', 'important' => false ) ) === Worker::capture_style( 'garbage; @skip x; :bad; color: red' ),
	'invalid fragments are skipped'
);

$nul_name = "co\0lor: red; background: blue";
css_declaration_fuzz_check(
	array(
		array( 'name' => "co\u{FFFD}lor", 'important' => false ),
		array( 'name' => 'background', 'important' => false ),
	) === Worker::capture_style( $nul_name ),
	'NUL preprocessing does not desynchronize declaration traversal'
);

\CssDeclarationFuzz\Bootstrap::load();
$eof = new WP_HTML_Style_Attribute_Processor( 'color: var(--x' );
css_declaration_fuzz_check( $eof->append_declaration( 'background', 'white' ), 'EOF repair append succeeds' );
css_declaration_fuzz_check( 'color: var(--x); background: white;' === $eof->get_updated_style(), 'EOF repair is precise' );

// Returns a $check callback that adds the name of each failed check to $failures.
$collect = static function ( array &$failures ): callable {
	$failures = array();
	return static function ( bool $condition, string $invariant, array $detail = array() ) use ( &$failures ): void {
		if ( ! $condition ) {
			$failures[] = $invariant;
		}
	};
};

$failures = array();
$check    = $collect( $failures );
$check( false, 'example' );
css_declaration_fuzz_check( array( 'example' ) === $failures, 'failed checks are collected' );

$tricky = array(
	'', 'a', '<!/**/--x', '--/**/>', "a\\\n b", 'uRl(a b', 'URL( x )', 'url(a', '1\\65 3', '1e3px', '#1a', '#-1', '#\\31 a',
	"\"open\\", "'bad\nx", "/* open", 'calc(1px + (2px', 'f([{', "\0\xc0\xed\xa0\x80", "a\r\nb\fc", '@\\31', '-\\', '\\',
	'u\\72l(x)', '\\75 rl(x)', 'url(\\29 )', 'a/**/b', '1/**/%', '.5', '+.5', '-->', '<!--', 'é中', "\u{FEFF}x",
);
foreach ( $tricky as $css ) {
	$check      = $collect( $failures );
	$types      = array();
	$operations = array();
	\CssDeclarationFuzz\TokenChecks::roundtrip( $css, $check, $types, $operations );
	css_declaration_fuzz_check( empty( $failures ), 'token round trip of ' . json_encode( \CssDeclarationFuzz\printable_bytes( $css ) ) . ': ' . implode( ', ', $failures ) );
}

$view = static function ( string $css ): array {
	$check = static function (): void {};
	return \CssDeclarationFuzz\TokenChecks::parsed_view( \CssDeclarationFuzz\TokenChecks::tokenize( $css, $check, 'self-check' ) );
};
css_declaration_fuzz_check( $view( 'a/**/b' ) !== $view( 'ab' ), 'parsed view keeps separate tokens separate' );
css_declaration_fuzz_check( $view( 'a/**/ /**/b' ) === $view( 'a b' ), 'parsed view collapses whitespace runs broken by comments' );
css_declaration_fuzz_check( $view( 'f([' ) === $view( 'f([])' ), 'parsed view closes open blocks' );
css_declaration_fuzz_check( $view( 'f(]' ) === $view( 'f(])' ), 'parsed view ignores closers that do not match the innermost block' );
css_declaration_fuzz_check( $view( '"a' ) === $view( '"a"' ), 'parsed view ignores missing closing quotes' );

$last_complete = static function ( string $css ): bool {
	$check  = static function (): void {};
	$tokens = \CssDeclarationFuzz\TokenChecks::tokenize( $css, $check, 'self-check' );
	return end( $tokens )->is_complete_token();
};
foreach ( array( '"abc', 'url(a', 'url(a b', '/* x', 'a\\', '#a\\', "'a\\" ) as $css ) {
	css_declaration_fuzz_check( ! $last_complete( $css ), 'incomplete last token in ' . $css );
}
foreach ( array( '"abc"', 'url(a)', 'calc(', 'a', '1px', '\\\\', "a\\\n" ) as $css ) {
	css_declaration_fuzz_check( $last_complete( $css ), 'complete last token in ' . $css );
}

$lexbor = static function ( string $css ): array {
	return \CssDeclarationFuzz\LexborHarness::tokenize( $css );
};
$lexbor_compare = static function ( string $css ) use ( $collect ): array {
	$failures   = array();
	$check      = $collect( $failures );
	$operations = array();
	$tokens     = \CssDeclarationFuzz\TokenChecks::tokenize( $css, $check, 'self-check' );
	\CssDeclarationFuzz\LexborOracle::compare( $css, $tokens, $check, 'style', $operations );
	unset( $operations['lexbor.compared'] );
	return array( $failures, array_keys( $operations ) );
};
css_declaration_fuzz_check(
	array( 'ident-token', '/*x*/', 'dimension-token', 'px', 1.5, true ) === array(
		$lexbor( 'a/**/' )[0]['type'],
		substr( 'a/*x*/', $lexbor( 'a/*x*/' )[1]['start'], $lexbor( 'a/*x*/' )[1]['length'] ),
		$lexbor( '+1.5p\\78' )[0]['type'],
		$lexbor( '+1.5p\\78' )[0]['value'],
		$lexbor( '+1.5p\\78' )[0]['number'],
		$lexbor( '+1.5p\\78' )[0]['haveSign'],
	),
	'Lexbor reports types, ranges, comments, decoded values and numbers'
);
foreach (
	array(
		'color: "a\\62 c" url( x ) #1a 1e3px -5% /* c */ f([{}]) !@x' => array(),
		'"a\\'            => array( 'lexborKnown.stringEndsInBackslash' ),
		'a u\\72l('        => array( 'lexborKnown.urlAtEnd' ),
		"\u{E9} URL( \n"     => array( 'lexborKnown.urlAtEnd' ),
		"-\u{A7} b"       => array( 'lexborKnown.nonAsciiIdent' ),
		"a-\x80 -\x80"    => array( 'lexborKnown.hyphenInvalidByte' ),
		"-\u{D7} -\x80 \"\\" => array( 'lexborKnown.stringEndsInBackslash', 'lexborKnown.nonAsciiIdent', 'lexborKnown.hyphenInvalidByte' ),
	) as $css => $known
) {
	css_declaration_fuzz_check( array( array(), $known ) === $lexbor_compare( $css ), 'Lexbor comparison of ' . \CssDeclarationFuzz\printable_bytes( $css ) . ': ' . json_encode( $lexbor_compare( $css ) ) );
}

// Tokens read from other CSS stand in for a tokenizer defect.
foreach (
	array(
		'type'        => array( 'a', '1' ),
		'length'      => array( 'ab', 'a' ),
		'count'       => array( 'a b', 'a' ),
		'value'       => array( '"a"', '"b"' ),
		'number'      => array( '1px', '2px' ),
		'number-sign' => array( '+1', '01' ),
		'number-flag' => array( '1e0', '001' ),
	) as $kind => $pair
) {
	$check      = $collect( $failures );
	$operations = array();
	$tokens     = \CssDeclarationFuzz\TokenChecks::tokenize( $pair[1], $check, 'self-check' );
	\CssDeclarationFuzz\LexborOracle::compare( $pair[0], $tokens, $check, 'style', $operations );
	css_declaration_fuzz_check( array( "lexbor-style-{$kind}-mismatch" ) === $failures, "Lexbor comparison detects a {$kind} difference: " . implode( ', ', $failures ) );
}

css_declaration_fuzz_check(
	array(
		array( 'nameStart' => 1, 'nameEnd' => 2, 'valueStart' => 4, 'valueEnd' => 5, 'important' => true ),
		array( 'nameStart' => 0, 'nameEnd' => 0, 'valueStart' => 17, 'valueEnd' => 20, 'important' => false ),
	) === \CssDeclarationFuzz\LexborHarness::declarations( ' a: b !important;x y;' ),
	'Lexbor reports declaration ranges, priorities and other text'
);
css_declaration_fuzz_check(
	'a     : f(b &important)  !important   ' === \CssDeclarationFuzz\LexborDeclarationOracle::equivalent_style( 'a/*;*/: f(b !important) ! \\69mportant ' ),
	'equivalent style has no comments or unusual priorities'
);
css_declaration_fuzz_check(
	'@x (    ;) [       ; y: {z}; {w}' === \CssDeclarationFuzz\LexborDeclarationOracle::equivalent_style( '@x (    ;) [       ; y: {z}; {w}' ),
	'equivalent style keeps blocks that do not end an at-rule'
);
css_declaration_fuzz_check(
	'@x (a)       ; y: {z}' === \CssDeclarationFuzz\LexborDeclarationOracle::equivalent_style( '@x (a) {b;{c}} y: {z}' ),
	'equivalent style ends an at-rule block with a semicolon'
);
foreach (
	array(
		'',
		'a/**/:b/**/;/**/c/**/ : /**/d/**/ !/**/important/**/',
		'a: b ! important; c: d !\\69 mportant; e: !important; f:; --g:',
		'a: f(b !important; c: d',
		'a: b !important !important; c: d !important e; f: g ! h',
		'a: {b}; c: {d}{e}; f: {g} h; i: j {k}; --l: {m}{n} o',
		'a: b); c: [d}; e: "f' . "\n" . '; g: url(h i); j: k',
		'@x y; a: b; @z {c: d} e: f; {}; g: h',
		'c\\6f lor: \\5/**/; --\\54 one: x',
		"\u{A7}a: \u{A7}; b: -\x80 \u{D7}",
		'a: url(',
		'a: "b\\',
	) as $css
) {
	$check      = $collect( $failures );
	$operations = array();
	\CssDeclarationFuzz\LexborDeclarationOracle::compare( $css, $check, $operations );
	css_declaration_fuzz_check( empty( $failures ), 'Lexbor declarations of ' . \CssDeclarationFuzz\printable_bytes( $css ) . ': ' . implode( ', ', $failures ) );
}

for ( $seed = 1; $seed <= 50; $seed++ ) {
	$check      = $collect( $failures );
	$operations = array();
	\CssDeclarationFuzz\TokenChecks::builder( $seed, $check, $operations );
	css_declaration_fuzz_check( empty( $failures ), "builder seed {$seed}: " . implode( ', ', $failures ) );
}

foreach ( array( 'a', ' a ', 'f(;)', '(!important)', '{a;b}', '/**/{a}/**/', '"!"', 'important', "a \\\n", 'url(a;b)', '\\!important' ) as $value ) {
	css_declaration_fuzz_check( \CssDeclarationFuzz\EditChecks::accepts( 'x', $value ), "the model accepts the value {$value}" );
}
foreach ( array( '', ' ', '/**/', 'a;b', 'a;', 'a!', '!important', 'a ! important', 'f(', 'a)', '(]', '{a}{b}', '{a} b', 'a {b}', "'a\n'", "'a", 'url(a b)', 'url(a', 'a\\', '/*a' ) as $value ) {
	css_declaration_fuzz_check( ! \CssDeclarationFuzz\EditChecks::accepts( 'x', $value ), "the model rejects the value {$value}" );
}
css_declaration_fuzz_check( \CssDeclarationFuzz\EditChecks::accepts( '--x', '{a} b {c}' ), 'the model accepts blocks beside other values in a custom property' );
foreach ( array( 'a', '-a', '--a', '--1', '---', '_', "\u{E9}", "-\u{E9}" ) as $name ) {
	css_declaration_fuzz_check( \CssDeclarationFuzz\EditChecks::is_name( $name ), "the model accepts the name {$name}" );
}
foreach ( array( '', '-', '--', '1a', '-1', 'a b', 'a:', "a\n", 'a\\62', "a\0", "a\xff", 'a(' ) as $name ) {
	css_declaration_fuzz_check( ! \CssDeclarationFuzz\EditChecks::is_name( $name ), 'the model rejects the name ' . \CssDeclarationFuzz\printable_bytes( $name ) );
}

// Values generated as valid are valid under both the model and the processor.
for ( $seed = 1; $seed <= 500; $seed++ ) {
	$name  = 0 === $seed % 2 ? '--x' : 'x';
	$value = \CssDeclarationFuzz\ValueGenerator::valid( new \CssDeclarationFuzz\Prng( (string) $seed, 'self-check' ), 0 === $seed % 2 );
	css_declaration_fuzz_check( \CssDeclarationFuzz\EditChecks::accepts( $name, $value ), 'generated value is valid: ' . \CssDeclarationFuzz\printable_bytes( $value ) );
}

$operations = array();
for ( $seed = 1; $seed <= 40; $seed++ ) {
	$check = $collect( $failures );
	\CssDeclarationFuzz\EditChecks::nesting_limit( $seed, $check, $operations );
	css_declaration_fuzz_check( empty( $failures ), "nesting limit seed {$seed}: " . implode( ', ', $failures ) );
}
css_declaration_fuzz_check( isset( $operations['nestingLimit.within'], $operations['nestingLimit.exceeded'] ), 'both sides of the nesting limit are reachable' );

// Output with a character that identifiers exclude differs from Lexbor's reading.
$check      = $collect( $failures );
$operations = array();
$tokens     = \CssDeclarationFuzz\TokenChecks::tokenize( "a\u{A7}", $check, 'self-check' );
\CssDeclarationFuzz\LexborOracle::compare( "a\u{A7}", $tokens, $check, 'serialized', $operations );
css_declaration_fuzz_check( array( 'lexbor-serialized-excluded-character' ) === $failures, 'unescaped excluded characters in output are reported' );

$exhausted = new WP_HTML_Style_Attribute_Processor( 'a: b' );
while ( $exhausted->next_declaration() ) {
}
css_declaration_fuzz_check( $exhausted->append_declaration( 'c', 'd' ) && ! $exhausted->next_declaration(), 'the cursor does not visit appended declarations' );

$buckets = array();
for ( $seed = 1; $seed <= 300; $seed++ ) {
	$case = CaseGenerator::generate( $seed );
	css_declaration_fuzz_check( $case === CaseGenerator::generate( $seed ), "seed {$seed} generation is deterministic" );
	$buckets[ $case['bucket'] ] = true;
	$result = Worker::run_case( $seed );
	css_declaration_fuzz_check( empty( $result['failures'] ), "seed {$seed} is clean: " . json_encode( $result['failures'] ) );
}

foreach ( array( 'structured', 'mutated', 'eof-repair', 'raw-bytes', 'token-stream', 'token-declarations' ) as $bucket ) {
	css_declaration_fuzz_check( isset( $buckets[ $bucket ] ), "bucket {$bucket} is reachable" );
}

echo "self-check OK\n";
