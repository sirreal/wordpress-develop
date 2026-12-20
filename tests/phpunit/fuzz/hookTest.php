<?php
/**
 * @package WordPress
 * @subpackage Tests
 */

/**
 * @group hooks
 */
class Tests_Fuzz_Hook extends WP_Fuzz_TestCase {
	protected function generate_case(): array {
		$priorities = array( -5, 0, 5, 10, 20 );
		$priority   = $this->pick( $priorities );

		// A null argument count removes the callback at that priority.
		$operations = array(
			array( 'a', $priority, 0 ),
			array( 'b', $priority, 1 ),
			array( 'c', $priority, $this->pick( array( 0, 1, 2, 4 ) ) ),
			array( 'a', $priority, $this->pick( array( 1, 2, 4 ) ) ),
			array( 'b', $priority, null ),
			array( 'b', $priority, 4 ),
		);
		$count      = $this->pick( array( 3, 5, 8, 13 ) );
		for ( $i = 0; $i < $count; ++$i ) {
			$operations[] = array(
				$this->pick( array( 'a', 'b', 'c', 'd' ) ),
				$this->pick( $priorities ),
				$this->pick( array( null, null, 0, 1, 2, 3, 4 ) ),
			);
		}

		$removed  = array();
		$registry = array();
		foreach ( $operations as $index => list( $id, $priority, $accepted ) ) {
			$key = "$id:$priority";
			if ( null === $accepted ) {
				$removed[] = isset( $registry[ $key ] );
				unset( $registry[ $key ] );
			} else {
				// Replacing a callback preserves its position among peers.
				$position         = $registry[ $key ][1] ?? $index;
				$registry[ $key ] = array( $priority, $position, $id, $accepted );
			}
		}

		if ( $this->pick( array( true, false, false, false ) ) ) {
			foreach ( $registry as list( $priority, , $id ) ) {
				$operations[] = array( $id, $priority, null );
				$removed[]    = true;
			}
			$registry = array();
		}

		sort( $registry );
		$actions = array();
		$filters = array();
		$value   = 'filter';
		foreach ( $registry as list( , , $id, $accepted ) ) {
			$actions[] = array( $id, array_slice( array( 'action', 'extra', 42 ), 0, $accepted ) );
			$filters[] = array( $id, array_slice( array( $value, 'extra', 42 ), 0, $accepted ) );
			$value     = ( $accepted ? $value : '' ) . $id;
		}

		return array( json_encode( $operations, JSON_THROW_ON_ERROR ), array( $removed, $actions, $filters, $value ) );
	}

	protected function evaluate( string $input ): array {
		$hook      = new WP_Hook();
		$callbacks = array();
		$removed   = array();
		$calls     = array();
		foreach ( json_decode( $input, true, 512, JSON_THROW_ON_ERROR ) as list( $id, $priority, $accepted ) ) {
			$callbacks[ $id ] ??= static function ( ...$args ) use ( &$calls, $id ) {
				$calls[] = array( $id, $args );
				return ( $args[0] ?? '' ) . $id;
			};

			if ( null === $accepted ) {
				$removed[] = $hook->remove_filter( 'test', $callbacks[ $id ], $priority );
			} else {
				$hook->add_filter( 'test', $callbacks[ $id ], $priority, $accepted );
			}
		}

		$hook->do_action( array( 'action', 'extra', 42 ) );
		$actions = $calls;
		$calls   = array();
		$value   = $hook->apply_filters( 'filter', array( 'filter', 'extra', 42 ) );

		return array( $removed, $actions, $calls, $value );
	}
}
