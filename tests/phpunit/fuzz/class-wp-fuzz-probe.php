<?php
/**
 * Test doubles for the fuzz runner.
 *
 * @package WordPress
 * @subpackage Tests
 */

class WP_Fuzz_Probe extends WP_Fuzz_TestCase {
	public $input;
	public $suffix = '';
	public $pass   = true;

	protected function generate_case(): array {
		$input = '';
		for ( $i = 0; $i < 32; ++$i ) {
			$input .= $this->pick( array( 'a', 'b', 'c', 'd' ) );
		}
		return array( $input . $this->suffix, true );
	}

	protected function evaluate( string $input ): bool {
		$this->input = $input;
		return $this->pass;
	}
}

class WP_Fuzz_Other_Probe extends WP_Fuzz_Probe {}
