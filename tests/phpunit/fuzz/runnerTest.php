<?php
/**
 * @package WordPress
 * @subpackage Tests
 */

/**
 * @group fuzz-runner
 */
class Tests_Fuzz_Runner extends PHPUnit\Framework\TestCase {
	public function test_seed_range_has_replayable_names(): void {
		$rows  = iterator_to_array( WP_Fuzz_TestCase::data_seeds() );
		$start = getenv( 'WP_FUZZ_SEED' );
		$count = getenv( 'WP_FUZZ_CASES' );

		$this->assertCount( false === $count ? 100 : (int) $count, $rows );
		$seed = false === $start ? reset( $rows )[0] : (int) $start;
		foreach ( $rows as $name => $arguments ) {
			$this->assertSame( "seed-$seed", $name );
			$this->assertSame( array( $seed ), $arguments );
			$seed = ( $seed + 1 ) % 1000000000;
		}
	}

	public function test_replay_is_independent_of_previous_draws(): void {
		$case = new class( 'test_fuzz' ) extends WP_Fuzz_TestCase {
			public $input;

			protected function generate_case(): array {
				$input = '';
				for ( $i = 0; $i < 32; ++$i ) {
					$input .= $this->pick( array( 'a', 'b', 'c', 'd' ) );
				}
				return array( $input, $input );
			}

			protected function evaluate( string $input ): string {
				$this->input = $input;
				return $input;
			}
		};

		$case->test_fuzz( 42 );
		$first = $case->input;
		$case->test_fuzz( 43 );
		$this->assertNotSame( $first, $case->input );
		$case->test_fuzz( 42 );
		$this->assertSame( $first, $case->input );
	}
}
