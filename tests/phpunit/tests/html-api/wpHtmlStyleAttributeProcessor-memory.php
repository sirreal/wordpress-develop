<?php
/**
 * Unit tests covering WP_HTML_Style_Attribute_Processor memory use.
 *
 * @package WordPress
 * @subpackage HTML-API
 */

/**
 * Peak memory is measured with memory_reset_peak_usage(), which PHP 8.2 added.
 *
 * @group html-api
 * @group style-processor-memory
 *
 * @requires function memory_reset_peak_usage
 *
 * @coversDefaultClass WP_HTML_Style_Attribute_Processor
 */
class Tests_HtmlApi_WpHtmlStyleAttributeProcessor_Memory extends WP_UnitTestCase {
	/**
	 * Most bytes of peak memory allowed per byte of style text.
	 *
	 * The style string itself is not counted. The budget applies to walking
	 * every declaration, to one set_value() call followed by
	 * get_updated_style(), and to reading one value with get_value_tokens()
	 * or get_value().
	 *
	 * @var int
	 */
	const BYTES_PER_INPUT_BYTE = 10;

	/**
	 * Walking every declaration of a large style with next_declaration()
	 * stays within the memory budget and finds each declaration.
	 *
	 * @covers ::next_declaration
	 *
	 * @dataProvider data_large_styles
	 *
	 * @param string $prefix               Text at the start of the style.
	 * @param string $repeated             Text repeated after the prefix.
	 * @param int    $repeat_count         Number of times to repeat the text.
	 * @param int    $expected_count       Number of declarations in the style.
	 */
	public function test_parsing_a_large_style_stays_within_the_memory_budget( string $prefix, string $repeated, int $repeat_count, int $expected_count ) {
		$style = $prefix . str_repeat( $repeated, $repeat_count );
		$count = 0;

		$peak = self::get_peak_memory(
			static function () use ( $style, &$count ) {
				$processor = new WP_HTML_Style_Attribute_Processor( $style );
				while ( $processor->next_declaration() ) {
					++$count;
				}
			}
		);

		$this->assertSame( $expected_count, $count, 'Found the wrong number of declarations.' );
		$this->assert_within_memory_budget( $peak, strlen( $style ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_large_styles(): array {
		return array(
			// 300 KB of `a `: one long run of tokens that forms no declaration.
			'300 KB of tokens and no declarations' => array( '', 'a ', 150000, 0 ),
			// One declaration whose value opens 100,000 nested blocks that end at the end of the style.
			'one declaration with 100,000 unclosed ( blocks' => array( 'max-width:', '(', 100000, 1 ),
			// 300 KB of `a:b; `: 60,000 short declarations.
			'60,000 short declarations'            => array( '', 'a:b; ', 60000, 60000 ),
		);
	}

	/**
	 * A style of 300 KB starts with `color: red; ` followed by 25,000
	 * `width: 1px; ` declarations. Setting the first declaration's value to
	 * `blue` and reading the updated style stays within the memory budget
	 * and changes only that declaration.
	 *
	 * @covers ::set_value
	 * @covers ::get_updated_style
	 */
	public function test_set_value_on_a_large_style_stays_within_the_memory_budget() {
		$filler   = str_repeat( 'width: 1px; ', 25000 );
		$style    = 'color: red; ' . $filler;
		$expected = 'color: blue; ' . $filler;
		$updated  = null;
		$was_set  = null;

		$peak = self::get_peak_memory(
			static function () use ( $style, &$updated, &$was_set ) {
				$processor = new WP_HTML_Style_Attribute_Processor( $style );
				$processor->next_declaration( 'color' );
				$was_set = $processor->set_value( 'blue' );
				$updated = $processor->get_updated_style();
			}
		);

		$this->assertTrue( $was_set, 'Failed to set the value.' );
		$this->assertSame( $expected, $updated, 'Produced the wrong updated style.' );
		$this->assert_within_memory_budget( $peak, strlen( $style ) );
	}

	/**
	 * A style of 300 KB is one declaration, `color: ` followed by 150,000
	 * `a `. Reading every token of its value stays within the memory budget
	 * and yields each token.
	 *
	 * @covers ::get_value_tokens
	 */
	public function test_reading_the_value_tokens_of_a_large_value_stays_within_the_memory_budget() {
		$style = 'color: ' . str_repeat( 'a ', 150000 );
		$count = 0;

		$peak = self::get_peak_memory(
			static function () use ( $style, &$count ) {
				$processor = new WP_HTML_Style_Attribute_Processor( $style );
				$processor->next_declaration();
				foreach ( $processor->get_value_tokens() as $token ) {
					++$count;
				}
			}
		);

		// 150,000 idents and the 149,999 whitespace tokens between them.
		$this->assertSame( 299999, $count, 'Read the wrong number of value tokens.' );
		$this->assert_within_memory_budget( $peak, strlen( $style ) );
	}

	/**
	 * A style of 300 KB is one declaration, `color: ` followed by 150,000
	 * `a `. Reading its value with get_value() stays within the memory budget
	 * and returns the value without the trailing space.
	 *
	 * @covers ::get_value
	 */
	public function test_get_value_of_a_large_value_stays_within_the_memory_budget() {
		$value = str_repeat( 'a ', 150000 );
		$style = 'color: ' . $value;
		$read  = null;

		$peak = self::get_peak_memory(
			static function () use ( $style, &$read ) {
				$processor = new WP_HTML_Style_Attribute_Processor( $style );
				$processor->next_declaration();
				$read = $processor->get_value();
			}
		);

		$this->assertSame( rtrim( $value ), $read, 'Read the wrong value.' );
		$this->assert_within_memory_budget( $peak, strlen( $style ) );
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
