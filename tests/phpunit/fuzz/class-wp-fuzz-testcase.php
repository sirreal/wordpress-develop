<?php
/**
 * Shared support for reproducible, generated PHPUnit cases.
 *
 * @package WordPress
 * @subpackage Tests
 */

abstract class WP_Fuzz_TestCase extends PHPUnit\Framework\TestCase {
	private static $start;
	private $seed;
	private $draw = 0;

	/**
	 * Returns the input and its independently generated expected result.
	 *
	 * @return array{0: string, 1: mixed}
	 */
	abstract protected function generate_case(): array;

	/**
	 * @param string $input Generated input.
	 * @return mixed Result to compare strictly against the model.
	 */
	abstract protected function evaluate( string $input );

	public static function data_seeds(): Generator {
		if ( null === self::$start ) {
			self::$start = self::setting( 'WP_FUZZ_SEED', 0, 999999999 );
			if ( null === self::$start ) {
				self::$start = random_int( 0, 999999999 );
				fwrite( STDERR, 'WP_FUZZ_SEED=' . self::$start . "\n" );
			}
		}

		$count = self::setting( 'WP_FUZZ_CASES', 1, 1000 ) ?? 100;
		for ( $i = 0; $i < $count; ++$i ) {
			$seed = ( self::$start + $i ) % 1000000000;
			yield "seed-$seed" => array( $seed );
		}
	}

	private static function setting( string $name, int $min, int $max ): ?int {
		$value = getenv( $name );
		if ( false === $value ) {
			return null;
		}

		if ( ! preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) || $value < $min || $value > $max ) {
			throw new InvalidArgumentException( "$name must be a decimal integer from $min to $max." );
		}

		return (int) $value;
	}

	/**
	 * Picks from a list without changing PHP's global random state.
	 *
	 * @param array $choices Nonempty list of alternatives.
	 * @return mixed
	 */
	final protected function pick( array $choices ) {
		$draw = $this->draw++;
		$hash = hash( 'sha256', static::class . ":$this->seed:$draw" );

		return $choices[ hexdec( substr( $hash, 0, 7 ) ) % count( $choices ) ];
	}

	/**
	 * @dataProvider data_seeds
	 *
	 * @param int $seed Independent case seed.
	 */
	final public function test_fuzz( int $seed ): void {
		$this->seed = $seed;
		$this->draw = 0;
		$replay     = "WP_FUZZ_SEED=$seed WP_FUZZ_CASES=1 vendor/bin/phpunit -c tests/phpunit/fuzz.xml --filter '^" . preg_quote( static::class, '/' ) . "::'";
		$message    = "Replay: $replay";

		try {
			list( $input, $expected ) = $this->generate_case();
			$message                 .= "\nInput: " . var_export( $input, true );
			$actual                   = $this->evaluate( $input );
		} catch ( Throwable $error ) {
			throw new RuntimeException( $message . "\n" . $error->getMessage(), 0, $error );
		}

		$this->assertSame( $expected, $actual, $message );
	}
}
