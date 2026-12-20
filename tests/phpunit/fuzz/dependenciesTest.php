<?php
/**
 * @package WordPress
 * @subpackage Tests
 */

/**
 * @group dependencies
 */
class Tests_Fuzz_Dependencies extends WP_Fuzz_TestCase {
	protected function generate_case(): array {
		$graph = array(
			'base'    => array(),
			'editor'  => array( 'base' ),
			'widgets' => array( 'base' ),
			'page'    => $this->pick( array( array( 'editor', 'widgets' ), array( 'widgets', 'editor' ) ) ),
		);

		// Dependencies on earlier handles keep the graph acyclic.
		$count = $this->pick( array( 2, 3, 4, 5 ) );
		for ( $i = 1; $i <= $count; ++$i ) {
			$deps = array();
			foreach ( array_keys( $graph ) as $handle ) {
				if ( $this->pick( array( true, false ) ) ) {
					$deps[] = $handle;
				}
			}
			$graph[ "addon-$i" ] = $deps;
		}

		$first   = $this->pick( array( 'editor', 'widgets', 'page', 'addon-1' ) );
		$batches = array(
			array( $first, $this->pick( array( 'page', 'editor', 'widgets', 'addon-1' ) ) ),
			array( $first, 'page', "addon-$count" ),
			array(),
		);

		$graph['unused'] = array();
		$register        = array();
		for ( $remaining = count( $graph ); $remaining > 0; --$remaining ) {
			$handle              = $this->pick( array_keys( $graph ) );
			$register[ $handle ] = $graph[ $handle ];
			unset( $graph[ $handle ] );
		}

		$expected = array();
		$needed   = array();
		foreach ( $batches as $batch ) {
			while ( $batch ) {
				$handle = array_pop( $batch );
				if ( ! isset( $needed[ $handle ] ) ) {
					$needed[ $handle ] = true;
					$batch             = array_merge( $batch, $register[ $handle ] );
				}
			}
			ksort( $needed );
			$expected[] = array_keys( $needed );
		}

		return array( json_encode( compact( 'register', 'batches' ), JSON_THROW_ON_ERROR ), $expected );
	}

	protected function evaluate( string $input ): array {
		$case  = json_decode( $input, true, 512, JSON_THROW_ON_ERROR );
		$queue = new class() extends WP_Dependencies {
			public $calls = array();

			public function do_item( $handle, $group = false ) {
				$this->calls[] = $handle;
				return parent::do_item( $handle, $group );
			}
		};

		foreach ( $case['register'] as $handle => $deps ) {
			$queue->add( $handle, "$handle.js", $deps );
		}

		$actual = array();
		foreach ( $case['batches'] as $batch ) {
			$queue->enqueue( $batch );
			$done = $queue->do_items();
			if ( $done !== $queue->calls || $done !== $queue->done ) {
				throw new RuntimeException( 'Processed handles differ from the do_item() call history.' );
			}

			// Independent handles may appear in either order.
			$seen = array();
			foreach ( $done as $handle ) {
				foreach ( $case['register'][ $handle ] as $dependency ) {
					if ( ! isset( $seen[ $dependency ] ) ) {
						throw new RuntimeException( "$handle ran before $dependency." );
					}
				}
				$seen[ $handle ] = true;
			}
			sort( $done );
			$actual[] = $done;
		}

		return $actual;
	}
}
