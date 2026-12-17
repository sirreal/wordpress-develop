<?php
/**
 * Shared test cases for the CSS Token Processor and CSS Token.
 *
 * @package WordPress
 * @subpackage CSS_API
 */

/**
 * Provides the tokenizer test corpus for both token APIs.
 */
trait WP_CSS_Tokenizer_Corpus {
	/**
	 * Loads cases derived from the @rmenke/css-tokenizer-tests corpus (MIT).
	 *
	 * @link https://github.com/romainmenke/css-tokenizer-tests/
	 *
	 * @return array[]
	 */
	public static function data_corpus(): array {
		$cases = json_decode( file_get_contents( DIR_TESTDATA . '/css-api/css-test-cases.json' ), true );

		foreach ( $cases as $name => $case ) {
			foreach ( $case['tokens'] as $index => $token ) {
				if ( 'comment' === $token['type'] ) {
					$cases[ $name ]['tokens'][ $index ]['type'] = 'comment-token';
				}
			}
		}

		return $cases;
	}
}
