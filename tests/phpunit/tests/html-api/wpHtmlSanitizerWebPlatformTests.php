<?php

require_once __DIR__ . '/wpHtmlProcessorWebPlatformTests.php';

/**
 * Unit tests covering WP_HTML_Sanitizer with the Web Platform Tests sanitizer fixtures.
 *
 * The fixtures describe the trees that Element.setHTML() builds in browsers. Each case
 * sanitizes its input, parses the result in a BODY context and compares the tree with
 * the expected tree.
 *
 * See the README file at DIR_TESTDATA / web-platform-tests for details on the third-party suite.
 *
 * @package WordPress
 * @subpackage HTML-API
 *
 * @since 7.3.0
 *
 * @group html-api
 * @group html-api-web-platform-tests
 *
 * @covers WP_HTML_Sanitizer::sanitize
 */
class Tests_HtmlApi_SanitizerWebPlatformTests extends WP_UnitTestCase {
	/**
	 * Host name the Web Platform Tests server substitutes for `{{host}}` in `.sub.` files.
	 */
	const HOST = 'web-platform.test';

	/**
	 * Fixture files and the test case groups that the browser tests pass to Element.setHTML().
	 *
	 * Null selects every case in the file. A list selects the cases in the HTML SCRIPT
	 * elements with those IDs.
	 */
	const FIXTURES = array(
		'sanitizer-basic-filtering.html'         => null,
		'sanitizer-in-adoption-agency.sub.dat'   => null,
		'sanitizer-in-noahs-ark.html'            => null,
		'sanitizer-javascript-url.html'          => null,
		'sanitizer-mathml-elements.html'         => array( 'all', 'safe' ),
		'sanitizer-processing-instructions.html' => array( 'agnostic', 'safe-only' ),
		'sanitizer-script-tokenizer.sub.dat'     => null,
		'sethtml-safety.sub.dat'                 => null,
		'sethtml-tree-construction.sub.dat'      => null,
	);

	/**
	 * Configurations that sanitizer-javascript-url.html applies to each of its cases.
	 */
	const JAVASCRIPT_URL_CONFIGS = array(
		'empty-config'         => '{}',
		'javascriptURLs-false' => '{ "javascriptURLs": false }',
		'javascriptURLs-true'  => '{ "javascriptURLs": true }',
	);

	/**
	 * Skip specific tests that may not be supported or have known issues.
	 */
	const SKIP_TESTS = array(
		'sethtml-safety.sub/line0039'            => 'By design: The sanitizer removes every unqualified attribute whose name starts with "on", including "one".',
		'sethtml-safety.sub/line0048'            => 'By design: The sanitizer removes every unqualified attribute whose name starts with "on", including "one".',
		'sethtml-tree-construction.sub/line0067' => 'By design: The sanitizer rejects unknown configuration keys.',
		'sethtml-tree-construction.sub/line0524' => 'By design: The sanitizer rejects names that are not strings.',
		'sethtml-tree-construction.sub/line0532' => 'By design: The sanitizer rejects names that are not strings.',
		'sethtml-tree-construction.sub/line0913' => 'By design: The sanitizer rejects output that parses differently. The parser inserts a TR around the TD.',
		'sethtml-tree-construction.sub/line0923' => 'By design: The sanitizer rejects output that parses differently. The parser ignores TBODY, TR and TD outside a TABLE.',
		'sethtml-tree-construction.sub/line1007' => 'By design: The sanitizer rejects output that parses differently. The parser inserts a TBODY around the TR.',
		'sethtml-tree-construction.sub/line1017' => 'By design: The sanitizer rejects output that parses differently. The parser inserts a COLGROUP around the COL.',
		'sethtml-tree-construction.sub/line1042' => 'By design: The sanitizer rejects output that parses differently. A DIV in SVG content ends the SVG element.',
	);

	/**
	 * Verifies the sanitized tree against the Web Platform Tests sanitizer fixtures.
	 *
	 * @dataProvider data_external_web_platform_tests
	 *
	 * @param string|null  $fragment_context Context element for Element.setHTML(), or null for the default DIV.
	 * @param string       $html             Given test HTML.
	 * @param string|array $config           'default' or a SanitizerConfig array.
	 * @param string|null  $expected_error   Name of the JavaScript exception the browser throws, if any.
	 * @param string       $expected_tree    Tree structure of the sanitized HTML.
	 */
	public function test_sanitize( ?string $fragment_context, string $html, $config, ?string $expected_error, string $expected_tree ) {
		if ( array_key_exists( $this->dataName(), self::SKIP_TESTS ) ) {
			$this->markTestSkipped( self::SKIP_TESTS[ $this->dataName() ] );
		}

		if ( null !== $fragment_context ) {
			$this->markTestSkipped( "Unsupported: The sanitizer only accepts BODY fragments, not <{$fragment_context}> fragments." );
		}

		if ( null !== $expected_error ) {
			$this->expectException( InvalidArgumentException::class );
		}

		$sanitized = WP_HTML_Sanitizer::sanitize( $html, $config );

		if ( null === $sanitized ) {
			$unsupported = self::get_unsupported_reason( $html );
			if ( null !== $unsupported ) {
				$this->markTestSkipped( "Unsupported markup: {$unsupported}" );
			}
		}

		$this->assertNotNull( $sanitized, "The sanitizer rejected supported input:\n{$html}" );

		$processed_tree = Tests_HtmlApi_WebPlatformTests::build_tree_representation( 'body', $sanitized );

		$this->assertSame(
			self::normalize_tree( $expected_tree ),
			self::normalize_tree( self::convert_comments( $processed_tree ) ),
			"HTML was not sanitized correctly:\n{$html}\nSanitized:\n{$sanitized}"
		);
	}

	/**
	 * Data provider.
	 *
	 * Tests from https://github.com/web-platform-tests/wpt/tree/master/sanitizer-api
	 *
	 * @return Generator<string, array> Test cases.
	 */
	public static function data_external_web_platform_tests() {
		$test_dir = DIR_TESTDATA . '/web-platform-tests/sanitizer_api/';

		foreach ( self::FIXTURES as $filename => $groups ) {
			$contents   = file_get_contents( $test_dir . $filename );
			$test_suite = preg_replace( '/\.(dat|html)$/', '', $filename );

			if ( str_ends_with( $filename, '.dat' ) ) {
				$testcases = self::parse_testcases( $contents, 1 );
			} else {
				$testcases = array();
				foreach ( self::get_testcase_groups( $contents, $groups ) as $group ) {
					$testcases = array_merge( $testcases, self::parse_testcases( $group[1], $group[0] ) );
				}
			}

			// The Web Platform Tests server replaces `{{host}}` in `.sub.` files.
			if ( str_contains( $filename, '.sub.' ) ) {
				foreach ( $testcases as &$testcase ) {
					$testcase[1] = str_replace( '{{host}}', self::HOST, $testcase[1] );
				}
				unset( $testcase );
			}

			foreach ( $testcases as list( $line_number, $sections ) ) {
				// The sanitizer implements the safe methods only.
				if ( isset( $sections['method'] ) && 'setHTML' !== $sections['method'] ) {
					continue;
				}

				$line      = str_pad( strval( $line_number ), 4, '0', STR_PAD_LEFT );
				$test_name = "{$test_suite}/line{$line}";

				if ( 'sanitizer-javascript-url.html' === $filename ) {
					$configs = array();
					foreach ( self::JAVASCRIPT_URL_CONFIGS as $config_name => $config ) {
						$configs[ "{$test_name}/{$config_name}" ] = $config;
					}
				} else {
					$configs = array( $test_name => $sections['config'] ?? null );
				}

				foreach ( $configs as $name => $config ) {
					yield $name => array(
						$sections['document-fragment'] ?? null,
						$sections['data'] ?? '',
						self::decode_config( $config ),
						$sections['error'] ?? null,
						$sections['document'] ?? '',
					);
				}
			}
		}
	}

	/**
	 * Extracts the text of SCRIPT elements that contain html5lib-style test cases.
	 *
	 * @param string        $html HTML document.
	 * @param string[]|null $ids  SCRIPT element IDs to include, or null for all.
	 * @return array[] Pairs of the line number where each SCRIPT's text begins and the text.
	 */
	private static function get_testcase_groups( string $html, ?array $ids ): array {
		$groups    = array();
		$offset    = 0;
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag( 'SCRIPT' ) ) {
			if ( 'html5lib-testcases' !== $processor->get_attribute( 'type' ) ) {
				continue;
			}

			$text   = $processor->get_modifiable_text();
			$offset = strpos( $html, $text, $offset );
			if ( null === $ids || in_array( $processor->get_attribute( 'id' ), $ids, true ) ) {
				$groups[] = array( substr_count( $html, "\n", 0, $offset ) + 1, $text );
			}
			$offset += strlen( $text );
		}

		return $groups;
	}

	/**
	 * Splits html5lib-style test cases into their sections.
	 *
	 * This follows `parse_html5lib_testcases()` in the Web Platform Tests file
	 * sanitizer-api/support/html5lib-testcase-support.js: an empty line ends a
	 * test case, and a line starting with "#" begins a section.
	 *
	 * @param string $text        Test cases.
	 * @param int    $line_number Line number of the first line of text.
	 * @return array[] Pairs of the line number where each test case begins and its sections.
	 */
	private static function parse_testcases( string $text, int $line_number ): array {
		$testcases = array();
		$sections  = array();
		$section   = null;
		$start     = null;

		foreach ( explode( "\n", $text ) as $offset => $line ) {
			if ( '' === $line ) {
				if ( $sections ) {
					$testcases[] = array( $start, self::join_sections( $sections ) );
				}
				$sections = array();
				$section  = null;
				$start    = null;
			} elseif ( '#' === $line[0] ) {
				$section              = substr( $line, 1 );
				$sections[ $section ] = array();
				$start                = $start ?? $line_number + $offset;
			} elseif ( null !== $section ) {
				$sections[ $section ][] = $line;
			}
		}

		if ( $sections ) {
			$testcases[] = array( $start, self::join_sections( $sections ) );
		}

		return $testcases;
	}

	/**
	 * Joins the lines of each test case section.
	 *
	 * @param array[] $sections Lines keyed by section name.
	 * @return string[] Section contents keyed by section name.
	 */
	private static function join_sections( array $sections ): array {
		return array_map(
			static function ( $lines ) {
				return implode( "\n", $lines );
			},
			$sections
		);
	}

	/**
	 * Converts a test case's JSON configuration to the sanitizer's configuration argument.
	 *
	 * @param string|null $config JSON SanitizerConfig, or null for the default configuration.
	 * @return string|array 'default' or a SanitizerConfig array.
	 */
	private static function decode_config( ?string $config ) {
		if ( null === $config ) {
			return 'default';
		}

		return json_decode( $config, true, 512, JSON_THROW_ON_ERROR );
	}

	/**
	 * Explains why the HTML Processor cannot parse the input, if it cannot.
	 *
	 * @param string $html Given test HTML.
	 * @return string|null Reason the input is unsupported, or null if the processor parses it.
	 */
	private static function get_unsupported_reason( string $html ): ?string {
		$processor = WP_HTML_Processor::create_fragment( $html );
		if ( null === $processor ) {
			return 'Could not create a fragment parser.';
		}

		while ( $processor->next_token() ) {
			continue;
		}

		if ( null !== $processor->get_unsupported_exception() ) {
			return $processor->get_unsupported_exception()->getMessage();
		}

		if ( null !== $processor->get_last_error() ) {
			return "Parser error: {$processor->get_last_error()}";
		}

		if ( $processor->paused_at_incomplete_token() ) {
			return 'Paused at incomplete token.';
		}

		return null;
	}

	/**
	 * Converts comments from the html5lib tree format to the format of the sanitizer fixtures.
	 *
	 * The html5lib format adds a space around comment data. The sanitizer fixtures do not.
	 *
	 * @param string $tree Tree structure from build_tree_representation().
	 * @return string Tree structure with unpadded comment data.
	 */
	private static function convert_comments( string $tree ): string {
		return preg_replace( '/^( *)<!-- (.*) -->$/m', '$1<!--$2-->', $tree );
	}

	/**
	 * Normalizes differences in a tree structure that the browser tests do not observe.
	 *
	 * The browser tests compare DOM nodes, so attribute order and the space before
	 * an empty processing instruction do not matter. Serialized HTML cannot represent
	 * adjacent text nodes, so they are merged.
	 *
	 * @param string $tree Tree structure.
	 * @return string Normalized tree structure.
	 */
	private static function normalize_tree( string $tree ): string {
		$lines = array();
		foreach ( explode( "\n", $tree ) as $line ) {
			if ( '' === $line ) {
				continue;
			}

			// The browser tests round odd indentation up to the next level.
			$line = preg_replace( '/^\| ?/', '', $line );
			preg_match( '/^( *)(.*)$/', $line, $parts );
			$indent = str_repeat( '  ', intdiv( strlen( $parts[1] ) + 1, 2 ) );
			$node   = preg_replace( '/^<\?([^ ?]*) \?>$/', '<?$1?>', $parts[2] );
			$last   = count( $lines ) - 1;

			// Adjacent text nodes at the same depth merge into one.
			if ( $last >= 0 && '"' === ( $node[0] ?? '' ) && str_starts_with( $lines[ $last ], "{$indent}\"" ) ) {
				$lines[ $last ] = substr( $lines[ $last ], 0, -1 ) . substr( $node, 1 );
				continue;
			}

			$lines[] = $indent . $node;
		}

		// Sorts each element's attributes, which follow it at one deeper indentation.
		$sorted = array();
		$run    = array();
		foreach ( $lines as $line ) {
			$node = ltrim( $line, ' ' );
			if ( '' !== $node && '<' !== $node[0] && '"' !== $node[0] && 'content' !== $node
				&& ( ! $run || strspn( $run[0], ' ' ) === strspn( $line, ' ' ) )
			) {
				$run[] = $line;
				continue;
			}

			sort( $run, SORT_STRING );
			$sorted = array_merge( $sorted, $run );
			$run    = array();

			if ( '' !== $node && '<' !== $node[0] && '"' !== $node[0] && 'content' !== $node ) {
				$run[] = $line;
			} else {
				$sorted[] = $line;
			}
		}
		sort( $run, SORT_STRING );

		return implode( "\n", array_merge( $sorted, $run ) );
	}
}
