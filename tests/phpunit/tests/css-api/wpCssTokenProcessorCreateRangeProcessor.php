<?php

/**
 * Tests for WP_CSS_Token_Processor::create_range_processor().
 *
 * @group css-api
 *
 * @coversDefaultClass WP_CSS_Token_Processor
 */
class Tests_CssApi_WpCssTokenProcessorCreateRangeProcessor extends WP_UnitTestCase {
	/**
	 * Collects the type, raw text, start and length of every remaining token.
	 *
	 * @param string                 $css       CSS the processor reads.
	 * @param WP_CSS_Token_Processor $processor Processor to read.
	 * @return array[] Token descriptions.
	 */
	private static function collect_tokens( string $css, WP_CSS_Token_Processor $processor ): array {
		$tokens = array();
		while ( $processor->next_token() ) {
			$token    = $processor->get_token();
			$tokens[] = array(
				'type'   => $token->get_type(),
				'raw'    => substr( $css, $token->get_start(), $token->get_length() ),
				'start'  => $token->get_start(),
				'length' => $token->get_length(),
			);
		}
		return $tokens;
	}

	/**
	 * Tests that token offsets in a range index the whole string.
	 *
	 * @ticket 65738
	 *
	 * @covers ::create_range_processor
	 */
	public function test_offsets_index_the_whole_string(): void {
		$css       = 'color: red; width: 10px';
		$processor = WP_CSS_Token_Processor::create( $css );
		$range     = $processor->create_range_processor( 7, 3 );

		$this->assertTrue( $range->next_token() );
		$this->assertSame( WP_CSS_Token_Processor::TOKEN_IDENT, $range->get_token_type() );
		$this->assertSame( 7, $range->get_token_start() );
		$this->assertSame( 3, $range->get_token_length() );
		$this->assertSame( 7, $range->get_token()->get_start() );
		$this->assertSame( 'red', $range->get_token()->get_value() );
		$this->assertFalse( $range->next_token() );
	}

	/**
	 * Tests that a range ending in `\` before a newline gives a delim token.
	 *
	 * In `--x: a\` followed by a newline, the range covers `a\`. The `\` is
	 * followed by a newline in the string, so it is a delim token, as in the
	 * whole string. Tokenized alone, `a\` is one ident token.
	 *
	 * @ticket 65738
	 *
	 * @covers ::create_range_processor
	 */
	public function test_backslash_before_newline_at_range_end(): void {
		$css       = "--x: a\\\n;";
		$processor = WP_CSS_Token_Processor::create( $css );

		$expected = array(
			array(
				'type'   => WP_CSS_Token_Processor::TOKEN_IDENT,
				'raw'    => 'a',
				'start'  => 5,
				'length' => 1,
			),
			array(
				'type'   => WP_CSS_Token_Processor::TOKEN_DELIM,
				'raw'    => '\\',
				'start'  => 6,
				'length' => 1,
			),
		);
		$this->assertSame( $expected, self::collect_tokens( $css, $processor->create_range_processor( 5, 2 ) ) );

		$alone = self::collect_tokens( 'a\\', WP_CSS_Token_Processor::create( 'a\\' ) );
		$this->assertCount( 1, $alone, 'The bytes `a\\` tokenized alone should form one token.' );
		$this->assertSame( WP_CSS_Token_Processor::TOKEN_IDENT, $alone[0]['type'] );
	}

	/**
	 * Tests that a token that starts in the range and ends past it is produced whole.
	 *
	 * The range covers `"a` of `"abc" x`; the string token runs to its
	 * closing quote.
	 *
	 * @ticket 65738
	 *
	 * @covers ::create_range_processor
	 */
	public function test_token_running_past_range_end_is_whole(): void {
		$processor = WP_CSS_Token_Processor::create( '"abc" x' );
		$range     = $processor->create_range_processor( 0, 2 );

		$this->assertTrue( $range->next_token() );
		$this->assertSame( WP_CSS_Token_Processor::TOKEN_STRING, $range->get_token_type() );
		$this->assertSame( 0, $range->get_token_start() );
		$this->assertSame( 5, $range->get_token_length() );
		$this->assertTrue( $range->get_token()->is_terminated() );
		$this->assertSame( 'abc', $range->get_token()->get_value() );
		$this->assertFalse( $range->next_token() );
	}

	/**
	 * Tests that next_token() returns false at a token that starts at the range end.
	 *
	 * The range covers `a` of `a b`; the whitespace token starts at the range end.
	 *
	 * @ticket 65738
	 *
	 * @covers ::create_range_processor
	 * @covers ::next_token
	 */
	public function test_stops_at_token_starting_at_range_end(): void {
		$processor = WP_CSS_Token_Processor::create( 'a b' );
		$range     = $processor->create_range_processor( 0, 1 );

		$this->assertTrue( $range->next_token() );
		$this->assertSame( 0, $range->get_token_start() );
		$this->assertSame( 1, $range->get_token_length() );
		$this->assertFalse( $range->next_token() );
		$this->assertNull( $range->get_token_type() );
		$this->assertNull( $range->get_token() );
		$this->assertFalse( $range->next_token(), 'next_token() should keep returning false after the range end.' );
	}

	/**
	 * Tests that an empty range produces no tokens.
	 *
	 * @ticket 65738
	 * @dataProvider data_empty_ranges
	 *
	 * @covers ::create_range_processor
	 *
	 * @param string $css   CSS to tokenize.
	 * @param int    $start Start of the empty range.
	 */
	public function test_empty_range_produces_no_tokens( string $css, int $start ): void {
		$range = WP_CSS_Token_Processor::create( $css )->create_range_processor( $start, 0 );

		$this->assertInstanceOf( WP_CSS_Token_Processor::class, $range );
		$this->assertFalse( $range->next_token() );
		$this->assertNull( $range->get_token_type() );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_empty_ranges(): array {
		return array(
			'Empty string'          => array( '', 0 ),
			'Start of the string'   => array( 'a b', 0 ),
			'Inside the string'     => array( 'a b', 1 ),
			'At the end of string'  => array( 'a b', 3 ),
			'Before a long comment' => array( 'a /* b */', 2 ),
		);
	}

	/**
	 * Tests that a range of a range uses offsets in the whole string.
	 *
	 * The outer range covers `b c d` of `a b c d e`; the inner range covers `c`.
	 *
	 * @ticket 65738
	 *
	 * @covers ::create_range_processor
	 */
	public function test_range_of_a_range(): void {
		$css       = 'a b c d e';
		$processor = WP_CSS_Token_Processor::create( $css );
		$outer     = $processor->create_range_processor( 2, 5 );
		$inner     = $outer->create_range_processor( 4, 1 );

		$expected = array(
			array(
				'type'   => WP_CSS_Token_Processor::TOKEN_IDENT,
				'raw'    => 'c',
				'start'  => 4,
				'length' => 1,
			),
		);
		$this->assertSame( $expected, self::collect_tokens( $css, $inner ) );

		$this->assertSame(
			array( 'b', ' ', 'c', ' ', 'd' ),
			array_column( self::collect_tokens( $css, $outer ), 'raw' ),
			'Creating an inner range should not move the outer range.'
		);
	}

	/**
	 * Tests that a range of a range may end where its outer range ends.
	 *
	 * The outer range covers `"a` of `"abc" x`, and its string token runs
	 * past it. The inner range covers the same bytes and produces the same
	 * whole string token.
	 *
	 * @ticket 65738
	 *
	 * @covers ::create_range_processor
	 */
	public function test_range_of_a_range_ending_at_outer_end(): void {
		$css   = '"abc" x';
		$outer = WP_CSS_Token_Processor::create( $css )->create_range_processor( 0, 2 );
		$inner = $outer->create_range_processor( 0, 2 );

		$this->assertSame( self::collect_tokens( $css, $outer ), self::collect_tokens( $css, $inner ) );
	}

	/**
	 * Tests that a range starting inside a token tokenizes as if a token started there.
	 *
	 * The range starts at the `;` inside the string token `"a;b"` and covers
	 * `;b"`. The `"` at its end starts a string token that runs to the end of
	 * the input.
	 *
	 * @ticket 65738
	 *
	 * @covers ::create_range_processor
	 */
	public function test_start_inside_a_token(): void {
		$css   = '"a;b" c';
		$range = WP_CSS_Token_Processor::create( $css )->create_range_processor( 2, 3 );

		$expected = array(
			array(
				'type'   => WP_CSS_Token_Processor::TOKEN_SEMICOLON,
				'raw'    => ';',
				'start'  => 2,
				'length' => 1,
			),
			array(
				'type'   => WP_CSS_Token_Processor::TOKEN_IDENT,
				'raw'    => 'b',
				'start'  => 3,
				'length' => 1,
			),
			array(
				'type'   => WP_CSS_Token_Processor::TOKEN_STRING,
				'raw'    => '" c',
				'start'  => 4,
				'length' => 3,
			),
		);
		$this->assertSame( $expected, self::collect_tokens( $css, $range ) );
	}

	/**
	 * Tests that a range produces the tokens that the whole string has in that range.
	 *
	 * @ticket 65738
	 * @dataProvider data_ranges_at_token_boundaries
	 *
	 * @covers ::create_range_processor
	 *
	 * @param string $css CSS to tokenize.
	 */
	public function test_range_matches_whole_string_tokens( string $css ): void {
		$all    = self::collect_tokens( $css, WP_CSS_Token_Processor::create( $css ) );
		$starts = array_column( $all, 'start' );

		// Token starts and the string length are the token boundaries.
		$boundaries   = $starts;
		$boundaries[] = strlen( $css );

		$processor = WP_CSS_Token_Processor::create( $css );
		foreach ( $boundaries as $start ) {
			for ( $end = $start; $end <= strlen( $css ); $end++ ) {
				$expected = array();
				foreach ( $all as $token ) {
					if ( $token['start'] >= $start && $token['start'] < $end ) {
						$expected[] = $token;
					}
				}

				$range = $processor->create_range_processor( $start, $end - $start );
				$this->assertSame(
					$expected,
					self::collect_tokens( $css, $range ),
					"Range from byte {$start} to byte {$end} of " . var_export( $css, true ) . ' should produce the tokens that start in it.'
				);
			}
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_ranges_at_token_boundaries(): array {
		return array(
			'Declarations'                  => array( 'color: red; width: calc(1px + 2px)' ),
			'Backslash before a newline'    => array( "--x: a\\\n; b: c\\" ),
			'Backslash before CR LF'        => array( "a\\\r\nb \\\r c\r\n" ),
			'Backslash before a form feed'  => array( "a\\\fb \\\f" ),
			'Strings and comments'          => array( "a: 'x;y' /* z */ \"w" ),
			'URL and bad URL'               => array( 'a: url( b.png ) url(c d) e' ),
			'Escapes and numbers'           => array( '\\66 oo #\\31 a 1\\70 x -1.5e3% --y' ),
			'Non-ASCII and invalid UTF-8'   => array( "ü \xFF \xE2\x82 é" ),
			'CDO and CDC'                   => array( '<!-- a --> b' ),
			'Unterminated comment at end'   => array( 'a /* b' ),
			'Whitespace run across the end' => array( "a \t\n b" ),
		);
	}

	/**
	 * Tests that a range outside the processor's range is rejected.
	 *
	 * @ticket 65738
	 * @dataProvider data_bad_ranges
	 *
	 * @covers ::create_range_processor
	 *
	 * @expectedIncorrectUsage WP_CSS_Token_Processor::create_range_processor
	 *
	 * @param int[]|null $outer Start and length of a first range, or null for the whole string.
	 * @param int        $start Start of the requested range.
	 * @param int        $length Length of the requested range.
	 */
	public function test_rejects_range_outside_processor_range( ?array $outer, int $start, int $length ): void {
		$processor = WP_CSS_Token_Processor::create( 'a b c d e' );
		if ( null !== $outer ) {
			$processor = $processor->create_range_processor( $outer[0], $outer[1] );
		}

		$this->assertNull( $processor->create_range_processor( $start, $length ) );
	}

	/**
	 * Data provider.
	 *
	 * The string is `a b c d e`, 9 bytes long.
	 *
	 * @return array[]
	 */
	public static function data_bad_ranges(): array {
		return array(
			'Negative start'                    => array( null, -1, 1 ),
			'Negative length'                   => array( null, 2, -1 ),
			'Start past the end of the string'  => array( null, 10, 0 ),
			'End past the end of the string'    => array( null, 8, 2 ),
			'Length near PHP_INT_MAX'           => array( null, 2, PHP_INT_MAX ),
			'Start before the outer range'      => array( array( 2, 5 ), 0, 3 ),
			'End past the outer range'          => array( array( 2, 5 ), 6, 2 ),
			'Start past the end of outer range' => array( array( 2, 5 ), 8, 0 ),
		);
	}
}
