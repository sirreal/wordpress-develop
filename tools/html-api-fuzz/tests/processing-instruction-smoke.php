#!/usr/bin/env php
<?php
/**
 * Checks that processing-instruction nodes reach the rendered tree.
 *
 * Every renderer in this harness used to lose `#processing-instruction`:
 *
 *  - `lib/TreeRenderer.php` returned "Unhandled WordPress token type", which
 *    the July 2026 campaign reported 3,633 times (signatures 25979c691aa0
 *    and 8de629f6105d);
 *  - the Lexbor, html5ever, and Chrome oracles fell through a default branch
 *    that rendered nothing for any node type they did not name, so the node
 *    vanished from the oracle tree with no signal.
 *
 * A dropped node type makes the differential comparison meaningless, so this
 * test replays the tracked web platform tests corpus for processing
 * instructions through every renderer and requires the expected instruction
 * lines.
 *
 * It compares the processing-instruction lines, not whole trees: the corpus
 * also exercises implied-BODY-at-EOF, which `WP_HTML_Processor` gets wrong on
 * trunk today (sirreal/wordpress-develop#46), and this test is about the
 * harness, not the parser.
 *
 * html5ever 0.39.0 predates processing instructions in the HTML standard and
 * still produces a bogus comment. That divergence is asserted below so the pin
 * stays honest: when the pin moves, this test says so.
 */

require_once dirname( __DIR__ ) . '/lib/autoload.php';

use HtmlApiFuzz\Generator;
use HtmlApiFuzz\OracleRenderer;
use HtmlApiFuzz\TreeRenderer;

$failures = 0;

function pi_smoke_fail( string $message ): void {
	global $failures;
	++$failures;
	fwrite( STDERR, "FAIL: {$message}\n" );
}

/**
 * Mirrors TreeRenderer::escape_tree_scalar(), which is private.
 *
 * The corpus stores raw bytes; every renderer escapes them the same way.
 */
function pi_smoke_escape( string $value ): string {
	$output = '';
	$length = strlen( $value );
	for ( $i = 0; $i < $length; ++$i ) {
		$byte = $value[ $i ];
		switch ( $byte ) {
			case "\n":
				$output .= '\\n';
				break;
			case "\r":
				$output .= '\\r';
				break;
			case "\t":
				$output .= '\\t';
				break;
			case "\0":
				$output .= '\\0';
				break;
			case '\\':
				$output .= '\\\\';
				break;
			case '"':
				$output .= '\\"';
				break;
			default:
				$ord     = ord( $byte );
				$output .= ( $ord < 0x20 || 0x7f === $ord )
					? sprintf( '\\x%02X', $ord )
					: $byte;
				break;
		}
	}

	return $output;
}

/**
 * Reads `#data` / `#document` pairs from a web platform tests data file.
 *
 * @return array<int, array{data: string, document: array<int, string>, line: int}>
 */
function pi_smoke_read_dat( string $path ): array {
	$lines = explode( "\n", file_get_contents( $path ) );
	$cases = array();
	$index = 0;
	$count = count( $lines );

	while ( $index < $count ) {
		if ( '#data' !== $lines[ $index ] ) {
			++$index;
			continue;
		}

		$case_line = $index + 1;
		++$index;
		$data = array();
		while ( $index < $count && ! str_starts_with( $lines[ $index ], '#' ) ) {
			$data[] = $lines[ $index ];
			++$index;
		}

		// Skip #errors, #script-off, and any other section before #document.
		while ( $index < $count && '#document' !== $lines[ $index ] ) {
			++$index;
			while ( $index < $count && ! str_starts_with( $lines[ $index ], '#' ) ) {
				++$index;
			}
		}

		if ( $index >= $count ) {
			break;
		}

		++$index;
		$document = array();
		while ( $index < $count && str_starts_with( $lines[ $index ], '| ' ) ) {
			$document[] = substr( $lines[ $index ], 2 );
			++$index;
		}

		$cases[] = array(
			'data'     => implode( "\n", $data ),
			'document' => $document,
			'line'     => $case_line,
		);
	}

	return $cases;
}

/**
 * Applies the two documented Chrome 150.0.7871.114 divergences to a corpus
 * expectation.
 *
 * Chrome ASCII-lowercases the processing-instruction target, and it rejects
 * `_` in a target, turning the token into a bogus comment. WordPress, Lexbor,
 * and the corpus all keep the target's case and accept `_`. Encoding the two
 * rules here keeps the corpus comparison exact: if Chrome changes either rule,
 * this test fails.
 *
 * @param array<int, string> $expected
 * @return array<int, string>
 */
function pi_smoke_chrome_expectation( array $expected ): array {
	$chrome = array();
	foreach ( $expected as $line ) {
		$indent = strlen( $line ) - strlen( ltrim( $line, ' ' ) );
		$body   = substr( ltrim( $line, ' ' ), 2 );
		$space  = strpos( $body, ' ' );
		$target = false === $space ? $body : substr( $body, 0, $space );
		$rest   = false === $space ? '' : substr( $body, $space );

		if ( str_contains( $target, '_' ) ) {
			continue;
		}

		$chrome[] = str_repeat( ' ', $indent ) . '<?' . strtolower( $target ) . $rest;
	}

	return $chrome;
}

/**
 * Keeps only the processing-instruction lines of a rendered tree, with their
 * indentation.
 *
 * @return array<int, string>
 */
function pi_smoke_instruction_lines( string $tree ): array {
	$lines = array();
	foreach ( explode( "\n", $tree ) as $line ) {
		if ( str_starts_with( ltrim( $line, ' ' ), '<?' ) ) {
			$lines[] = $line;
		}
	}

	return $lines;
}

$dat_path = \HtmlApiFuzz\repo_root() . '/tests/phpunit/data/web-platform-tests/html_syntax_parsing_resources/processing-instructions.dat';
if ( ! is_file( $dat_path ) ) {
	fwrite( STDERR, "FAIL: missing tracked corpus {$dat_path}\n" );
	exit( 1 );
}

$cases = pi_smoke_read_dat( $dat_path );
if ( count( $cases ) < 100 ) {
	pi_smoke_fail( 'Expected at least 100 processing-instruction cases, parsed ' . count( $cases ) . '.' );
}

$limits = array(
	'maxTokens' => 500,
	'maxNodes'  => 500,
);

$renderers = array(
	'wordpress' => static function ( string $html ) use ( $limits ): array {
		return TreeRenderer::render_wordpress( $html, Generator::MODE_FULL_DOCUMENT, $limits, 'body' );
	},
);

$lexbor_bin = \HtmlApiFuzz\repo_root() . '/tools/html-api-fuzz/oracles/lexbor/build/lexbor-tree-oracle';
if ( is_file( $lexbor_bin ) && is_executable( $lexbor_bin ) ) {
	$lexbor              = OracleRenderer::from_options(
		array(
			'dom-oracle'        => OracleRenderer::KIND_LEXBOR_SOURCE,
			'lexbor-oracle-bin' => $lexbor_bin,
		)
	);
	$renderers['lexbor'] = static function ( string $html ) use ( $lexbor, $limits ): array {
		return $lexbor->render( $html, Generator::MODE_FULL_DOCUMENT, $limits, 'body' );
	};
} else {
	echo "SKIP lexbor: build tools/html-api-fuzz/oracles/lexbor/build/lexbor-tree-oracle first\n";
}

/*
 * Chrome is behind a flag: a browser launch makes this slow enough to be
 * unpleasant to run in a loop. It passes the same corpus.
 */
if ( '1' === getenv( 'HTML_API_FUZZ_PI_SMOKE_CHROME' ) ) {
	$chrome_bin = trim( (string) shell_exec( escapeshellarg( \HtmlApiFuzz\repo_root() . '/tools/html-api-fuzz/oracles/chrome/install.sh' ) . ' --print-path' ) );
	if ( '' !== $chrome_bin && is_executable( $chrome_bin ) ) {
		$chrome              = OracleRenderer::from_options(
			array(
				'dom-oracle'        => OracleRenderer::KIND_CHROME_CDP,
				'chrome-executable' => $chrome_bin,
				'oracle-timeout-ms' => 20000,
			)
		);
		$renderers['chrome'] = static function ( string $html ) use ( $chrome, $limits ): array {
			return $chrome->render( $html, Generator::MODE_FULL_DOCUMENT, $limits, 'body' );
		};
	} else {
		echo "SKIP chrome: install tools/html-api-fuzz/oracles/chrome first\n";
	}
}

$checked = 0;
$skipped = array();
foreach ( $cases as $case ) {
	$expected = array();
	foreach ( $case['document'] as $line ) {
		if ( str_starts_with( ltrim( $line, ' ' ), '<?' ) ) {
			$indent     = strlen( $line ) - strlen( ltrim( $line, ' ' ) );
			$expected[] = str_repeat( ' ', $indent ) . pi_smoke_escape( ltrim( $line, ' ' ) );
		}
	}

	foreach ( $renderers as $name => $render ) {
		$case_expected = 'chrome' === $name ? pi_smoke_chrome_expectation( $expected ) : $expected;
		$result        = $render( $case['data'] );
		$status        = (string) ( $result['status'] ?? 'null' );

		if ( TreeRenderer::STATUS_UNSUPPORTED === $status ) {
			/*
			 * Truncated input ("Paused at incomplete token.") and content
			 * outside BODY are documented WP_HTML_Processor limits, not
			 * processing-instruction handling. Record them and move on.
			 */
			$skipped[] = sprintf( '%s %s: %s', $name, var_export( $case['data'], true ), (string) ( $result['unsupported']['message'] ?? '' ) );
			continue;
		}

		if ( TreeRenderer::STATUS_OK !== $status ) {
			pi_smoke_fail(
				sprintf(
					'%s did not parse %s (line %d): status=%s error=%s',
					$name,
					var_export( $case['data'], true ),
					$case['line'],
					$status,
					(string) ( $result['error'] ?? '' )
				)
			);
			continue;
		}

		$actual = pi_smoke_instruction_lines( (string) ( $result['tree'] ?? '' ) );
		if ( $actual !== $case_expected ) {
			pi_smoke_fail(
				sprintf(
					"%s processing-instruction lines differ for %s (line %d).\n  expected: %s\n  actual:   %s",
					$name,
					var_export( $case['data'], true ),
					$case['line'],
					json_encode( $case_expected ),
					json_encode( $actual )
				)
			);
		}
		++$checked;
	}
}

/*
 * Exact whole-tree assertions on the body fragments the July campaign reported
 * as "Unhandled WordPress token type: #processing-instruction".
 */
$fragment_cases = array(
	'<?a>'    => "<?a ?>\n",
	'<?a b?>' => "<?a b?>\n",
	'<?a$>'   => "<!-- ?a\$ -->\n",
);
foreach ( $fragment_cases as $input => $expected_tree ) {
	$result = TreeRenderer::render_wordpress( $input, Generator::MODE_FRAGMENT_BODY, $limits, 'body' );
	if ( TreeRenderer::STATUS_OK !== ( $result['status'] ?? null ) ) {
		pi_smoke_fail( "WordPress body fragment {$input}: status=" . (string) ( $result['status'] ?? 'null' ) . ' error=' . (string) ( $result['error'] ?? '' ) );
		continue;
	}
	$actual_tree = rtrim( (string) ( $result['tree'] ?? '' ), "\n" ) . "\n";
	if ( $actual_tree !== $expected_tree ) {
		pi_smoke_fail( "WordPress body fragment {$input}: expected " . var_export( $expected_tree, true ) . ', got ' . var_export( $actual_tree, true ) );
	}

	if ( isset( $renderers['lexbor'] ) ) {
		$oracle_result = $lexbor->render( $input, Generator::MODE_FRAGMENT_BODY, $limits, 'body' );
		$oracle_tree   = rtrim( (string) ( $oracle_result['tree'] ?? '' ), "\n" ) . "\n";
		if ( $oracle_tree !== $expected_tree ) {
			pi_smoke_fail( "Lexbor body fragment {$input}: expected " . var_export( $expected_tree, true ) . ', got ' . var_export( $oracle_tree, true ) );
		}
	}
}

/*
 * html5ever 0.39.0 has no processing instruction support in its HTML tree
 * builder: `<?a>` becomes the pre-2025 bogus comment. Assert it so a pin move
 * shows up here rather than as a campaign full of tree mismatches.
 */
$html5ever_bin = \HtmlApiFuzz\repo_root() . '/tools/html-api-fuzz/oracles/html5ever/build/html5ever-tree-oracle';
if ( is_file( $html5ever_bin ) && is_executable( $html5ever_bin ) ) {
	$html5ever   = OracleRenderer::from_options(
		array(
			'dom-oracle'           => OracleRenderer::KIND_HTML5EVER_SOURCE,
			'html5ever-oracle-bin' => $html5ever_bin,
		)
	);
	$result      = $html5ever->render( '<?a>', Generator::MODE_FRAGMENT_BODY, $limits, 'body' );
	$actual_tree = rtrim( (string) ( $result['tree'] ?? '' ), "\n" ) . "\n";
	if ( "<!-- ?a -->\n" !== $actual_tree ) {
		pi_smoke_fail( 'html5ever 0.39.0 no longer renders <?a> as a bogus comment; it produced ' . var_export( $actual_tree, true ) . '. Re-check the known-divergence list in README.md.' );
	}
} else {
	echo "SKIP html5ever: build tools/html-api-fuzz/oracles/html5ever/build/html5ever-tree-oracle first\n";
}

if ( 0 !== $failures ) {
	fwrite( STDERR, "processing-instruction-smoke: {$failures} failure(s)\n" );
	exit( 1 );
}

printf(
	"OK processing-instruction-smoke (%d corpus cases, %d renderer checks, %d unsupported skips, renderers: %s)\n",
	count( $cases ),
	$checked,
	count( $skipped ),
	implode( ', ', array_keys( $renderers ) )
);
