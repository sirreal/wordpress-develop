<?php
/**
 * Tests the peak memory of the parser-based implementation of safecss_filter_attr().
 *
 * Peak memory is measured with memory_reset_peak_usage(), which PHP 8.2 added.
 *
 * @group kses
 * @group style-processor-memory
 *
 * @requires function memory_reset_peak_usage
 *
 * @covers ::safecss_filter_attr
 * @covers ::_safecss_filter_attr_declarations
 * @covers ::_safecss_filter_attr_value_is_allowed
 */
class Tests_Kses_SafecssFilterAttrMemory extends WP_UnitTestCase {
	/**
	 * Most bytes of peak memory allowed per byte of style text.
	 *
	 * The style string itself is not counted; the filtered string is.
	 *
	 * @var int
	 */
	const BYTES_PER_INPUT_BYTE = 10;

	/**
	 * Filtering a large style stays within the memory budget and returns the
	 * filtered style.
	 *
	 * @ticket 65738
	 *
	 * @dataProvider data_large_styles
	 *
	 * @param string $prefix       Text at the start of the style.
	 * @param string $repeated     Text repeated after the prefix.
	 * @param int    $repeat_count Number of times to repeat the text.
	 * @param string $expected     Filtered style.
	 */
	public function test_filtering_a_large_style_stays_within_the_memory_budget( string $prefix, string $repeated, int $repeat_count, string $expected ) {
		$style    = $prefix . str_repeat( $repeated, $repeat_count );
		$filtered = null;

		$peak = self::get_peak_memory(
			static function () use ( $style, &$filtered ) {
				$filtered = safecss_filter_attr( $style );
			}
		);

		$this->assertSame( $expected, $filtered, 'Returned the wrong filtered style.' );
		$this->assert_within_memory_budget( $peak, strlen( $style ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_large_styles(): array {
		return array(
			// 300 KB of `a `: one long run of tokens that forms no declaration, so nothing is kept.
			'300 KB of tokens and no declarations' => array( '', 'a ', 150000, '' ),
			// One declaration whose value opens 100,000 nested blocks; a bare `(` block is not allowed in `max-width`, so it is dropped.
			'one declaration with 100,000 unclosed ( blocks' => array( 'max-width:', '(', 100000, '' ),
			// 300 KB of `a:b; `: 60,000 short declarations of a property that is not allowed, so all are dropped.
			'60,000 short declarations'            => array( '', 'a:b; ', 60000, '' ),
			// 300 KB in one `color` declaration of 150,000 `a `: kept, without the trailing space.
			'one declaration with a 300 KB value'  => array( 'color: ', 'a ', 150000, 'color: ' . rtrim( str_repeat( 'a ', 150000 ) ) . ';' ),
		);
	}

	/**
	 * Runs a callback and returns the peak memory it used.
	 *
	 * Memory allocated before the call, including the style string, is not
	 * counted.
	 *
	 * @param callable $callback Function to measure.
	 * @return int Bytes of peak memory above the usage before the call.
	 */
	private static function get_peak_memory( callable $callback ): int {
		gc_collect_cycles();
		$baseline = memory_get_usage();
		memory_reset_peak_usage();
		$callback();
		return memory_get_peak_usage() - $baseline;
	}

	/**
	 * Asserts that a peak memory measurement is within the budget for a style
	 * of the given length.
	 *
	 * @param int $peak         Bytes of peak memory.
	 * @param int $style_length Bytes of style text.
	 */
	private function assert_within_memory_budget( int $peak, int $style_length ) {
		$budget = self::BYTES_PER_INPUT_BYTE * $style_length;
		$this->assertLessThanOrEqual(
			$budget,
			$peak,
			sprintf(
				'Peak memory of %d bytes (%.2f bytes per input byte) exceeds the budget of %d bytes (%d bytes per input byte).',
				$peak,
				$peak / $style_length,
				$budget,
				self::BYTES_PER_INPUT_BYTE
			)
		);
	}
}
