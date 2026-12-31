<?php
/**
 * @package WordPress
 * @subpackage Tests
 */

/**
 * @group fuzz-runner
 */
class Tests_Fuzz_Runner extends PHPUnit\Framework\TestCase {
	public static function data_ranges(): array {
		return array(
			array(
				iterator_to_array( WP_Fuzz_Probe::data_seeds() ),
				iterator_to_array( WP_Fuzz_Other_Probe::data_seeds() ),
			),
		);
	}

	/**
	 * @dataProvider data_ranges
	 *
	 * @param array $rows   First component's seeds.
	 * @param array $others Second component's seeds.
	 */
	public function test_seed_range_has_replayable_names( array $rows, array $others ): void {
		$start = getenv( 'WP_FUZZ_SEED' );
		$count = getenv( 'WP_FUZZ_CASES' );

		$this->assertSame( $rows, $others );
		$this->assertCount( false === $count ? 100 : (int) $count, $rows );
		$seed = false === $start ? reset( $rows )[0] : (int) $start;
		foreach ( $rows as $name => $arguments ) {
			$this->assertSame( "seed-$seed", $name );
			$this->assertSame( array( $seed ), $arguments );
			$seed = ( $seed + 1 ) % 1000000000;
		}
	}

	public function test_seed_range_wraps_at_one_billion(): void {
		$this->assertSame(
			array(
				'seed-999999999' => array( 999999999 ),
				'seed-0'         => array( 0 ),
			),
			iterator_to_array( WP_Fuzz_TestCase::seed_range( '999999999', '2' ) )
		);
	}

	public function test_empty_range_is_rejected(): void {
		$this->expectException( InvalidArgumentException::class );
		iterator_to_array( WP_Fuzz_TestCase::seed_range( '0', '0' ) );
	}

	public function test_non_decimal_seed_is_rejected(): void {
		$this->expectException( InvalidArgumentException::class );
		iterator_to_array( WP_Fuzz_TestCase::seed_range( '1e2', '1' ) );
	}

	public function test_replay_is_independent_of_previous_draws(): void {
		$case  = new WP_Fuzz_Probe( 'test_fuzz' );
		$other = new WP_Fuzz_Other_Probe( 'test_fuzz' );
		$case->test_fuzz( 42 );
		$first = $case->input;
		$other->test_fuzz( 42 );
		$this->assertNotSame( $first, $other->input );
		$case->test_fuzz( 43 );
		$this->assertNotSame( $first, $case->input );
		$case->test_fuzz( 42 );
		$this->assertSame( $first, $case->input );
	}

	public function test_failure_reports_a_single_case_and_printable_input(): void {
		$case         = new WP_Fuzz_Probe( 'test_fuzz' );
		$case->suffix = "\r\n\0\xff\"\\\$";
		$case->pass   = false;
		try {
			$case->test_fuzz( 42 );
		} catch ( PHPUnit\Framework\ExpectationFailedException $failure ) {
			$command = "WP_FUZZ_SEED=42 WP_FUZZ_CASES=1 vendor/bin/phpunit -c tests/phpunit/fuzz.xml --filter '^WP_Fuzz_Probe::'";
			$literal = '"' . substr( $case->input, 0, 32 ) . '\x0D\x0A\x00\xFF\"\\\\\$"';
			$this->assertStringContainsString( "Replay: $command\nInput: $literal", $failure->getMessage() );
			return;
		}

		$this->fail( 'A mismatch must fail the case.' );
	}
}
