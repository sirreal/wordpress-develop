<?php
namespace CssDeclarationFuzz;

use WP_CSS_Token;
use WP_CSS_Token_Processor;

/**
 * Compares WP_CSS_Token_Processor with Lexbor's CSS tokenizer.
 *
 * Differences with a known cause are counted under `lexborKnown.*` and are not
 * failures. README.md lists them.
 */
class LexborOracle {
	/**
	 * Compares the tokens of one CSS string.
	 *
	 * @param WP_CSS_Token[]                    $tokens     Tokens WP_CSS_Token_Processor read from $css.
	 * @param callable(bool,string,array):void $check
	 * @param string                            $where      What $css is, used in the failure signature.
	 * @param array<string,int>                 $operations
	 */
	public static function compare( string $css, array $tokens, callable $check, string $where, array &$operations ): void {
		$prefix = 'lexbor-' . $where . '-';
		$detail = array( 'cssBase64' => base64_encode( $css ), 'css' => printable_bytes( $css ) );
		$lexbor = LexborHarness::tokenize( $css );
		if ( null === $lexbor ) {
			$check( false, $prefix . 'harness-died', $detail );
			return;
		}
		self::count( $operations, 'lexbor.compared' );

		$wp         = self::describe( $tokens );
		$known      = array();
		$difference = self::difference( self::allow_known_endings( $css, $lexbor, $wp, $known ), $wp );
		if ( null === $difference ) {
			self::count_known( $operations, $known );
			return;
		}

		/*
		 * Lexbor and WordPress differ on which non-ASCII characters an
		 * identifier can contain, which moves token boundaries. Compare again
		 * with those characters replaced by ones that both accept. A value
		 * difference inside equal boundaries has another cause.
		 */
		if ( in_array( $difference['kind'], array( 'type', 'start', 'length', 'count' ), true ) ) {
			$rewrites = array(
				'nonAsciiIdent'     => self::replace_excluded_characters( $css ),
				'hyphenInvalidByte' => self::replace_invalid_after_hyphen( $css ),
				'both'              => self::replace_invalid_after_hyphen( self::replace_excluded_characters( $css ) ),
			);
			foreach ( $rewrites as $cause => $rewritten ) {
				if ( $rewritten === $css ) {
					continue;
				}

				$lexbor_again = LexborHarness::tokenize( $rewritten );
				if ( null === $lexbor_again ) {
					$check( false, $prefix . 'harness-died', array( 'cssBase64' => base64_encode( $rewritten ), 'css' => printable_bytes( $rewritten ) ) );
					return;
				}

				$wp_again   = self::describe( self::tokenize( $rewritten ) );
				$known      = array();
				$remaining  = self::difference( self::allow_known_endings( $rewritten, $lexbor_again, $wp_again, $known ), $wp_again );
				$same_shape = self::boundaries( $wp ) === self::boundaries( $wp_again );
				if ( null === $remaining && $same_shape ) {
					// Serializer and builder output reads the same under both identifier rules.
					if ( 'style' !== $where ) {
						$check( false, $prefix . 'excluded-character', $detail );
						return;
					}
					$known = array_merge( $known, 'both' === $cause ? array( 'nonAsciiIdent', 'hyphenInvalidByte' ) : array( $cause ) );
					self::count_known( $operations, $known );
					return;
				}
			}
		}

		$check( false, $prefix . $difference['kind'] . '-mismatch', $detail + $difference );
	}

	/**
	 * Finds the first difference between two token lists.
	 *
	 * @return array{kind:string,index:int,lexbor:array|null,wordpress:array|null}|null
	 */
	public static function difference( array $lexbor, array $wp ): ?array {
		$count = max( count( $lexbor ), count( $wp ) );
		for ( $i = 0; $i < $count; $i++ ) {
			$kind = self::token_difference( $lexbor[ $i ] ?? null, $wp[ $i ] ?? null );
			if ( null !== $kind ) {
				return array( 'kind' => $kind, 'index' => $i, 'lexbor' => $lexbor[ $i ] ?? null, 'wordpress' => $wp[ $i ] ?? null );
			}
		}
		return null;
	}

	private static function token_difference( ?array $lexbor, ?array $wp ): ?string {
		if ( null === $lexbor || null === $wp ) {
			return 'count';
		}
		foreach ( array( 'type', 'start', 'length' ) as $field ) {
			if ( $lexbor[ $field ] !== $wp[ $field ] ) {
				return $field;
			}
		}

		if ( null !== $lexbor['number'] ) {
			$number = (float) $wp['value'];
			// The two decimal parsers can differ in the last bits.
			if ( $number !== $lexbor['number'] && ! ( abs( $number - $lexbor['number'] ) <= 1e-12 * abs( $number ) ) ) {
				return 'number';
			}
			if ( in_array( $wp['value'][0], array( '+', '-' ), true ) !== $lexbor['haveSign'] ) {
				return 'number-sign';
			}
			// Percentages have no type flag in WordPress.
			if ( 'percentage-token' !== $wp['type'] && ( WP_CSS_Token_Processor::FLAG_NUMBER_NUMBER === $wp['flag'] ) !== $lexbor['isFloat'] ) {
				return 'number-flag';
			}
		}

		if ( null === $lexbor['value'] ) {
			return null;
		}
		return $lexbor['value'] === ( 'dimension-token' === $wp['type'] ? $wp['unit'] : $wp['value'] ) ? null : 'value';
	}

	/**
	 * Replaces Lexbor's last token with the standard's when the input ends
	 * where Lexbor departs from it.
	 *
	 * - A `\` at the end of input inside a string adds nothing to the string.
	 *   Lexbor adds U+FFFD.
	 * - `url(` and any whitespace at the end of input is a URL token. Lexbor
	 *   returns a function token, then the whitespace.
	 *
	 * @param string[] $known Receives the causes that applied.
	 */
	private static function allow_known_endings( string $css, array $lexbor, array $wp, array &$known ): array {
		$last = count( $wp ) - 1;
		if ( $last < 0 || ! isset( $lexbor[ $last ] ) || $lexbor[ $last ]['start'] !== $wp[ $last ]['start'] ) {
			return $lexbor;
		}

		$theirs = $lexbor[ $last ];
		$ours   = $wp[ $last ];
		$rest   = array_slice( $lexbor, $last + 1 );
		if (
			'string-token' === $theirs['type'] && 'string-token' === $ours['type'] && array() === $rest &&
			'\\' === substr( $css, -1 ) && $theirs['value'] === $ours['value'] . "\u{FFFD}"
		) {
			$known[]                  = 'stringEndsInBackslash';
			$lexbor[ $last ]['value'] = $ours['value'];
		} elseif (
			'function-token' === $theirs['type'] && 'url-token' === $ours['type'] &&
			0 === strcasecmp( 'url', $theirs['value'] ) &&
			( array() === $rest || array( 'whitespace-token' ) === array_column( $rest, 'type' ) )
		) {
			$known[]                   = 'urlAtEnd';
			$lexbor                    = array_slice( $lexbor, 0, $last + 1 );
			$lexbor[ $last ]['type']   = 'url-token';
			$lexbor[ $last ]['length'] = strlen( $css ) - $theirs['start'];
			$lexbor[ $last ]['value']  = '';
		}
		return $lexbor;
	}

	/**
	 * Replaces each non-ASCII character that the CSS Syntax draft excludes
	 * from identifiers with a permitted one of the same byte length.
	 *
	 * @link https://drafts.csswg.org/css-syntax-3/#non-ascii-ident-code-point
	 */
	public static function replace_excluded_characters( string $css ): string {
		return preg_replace_callback(
			'/[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]/',
			static function ( array $matches ): string {
				$code_point = mb_ord( $matches[0], 'UTF-8' );
				$permitted  = 0xB7 === $code_point
					|| ( $code_point >= 0xC0 && $code_point <= 0xD6 )
					|| ( $code_point >= 0xD8 && $code_point <= 0xF6 )
					|| ( $code_point >= 0xF8 && $code_point <= 0x37D )
					|| ( $code_point >= 0x37F && $code_point <= 0x1FFF )
					|| in_array( $code_point, array( 0x200C, 0x200D, 0x203F, 0x2040 ), true )
					|| ( $code_point >= 0x2070 && $code_point <= 0x218F )
					|| ( $code_point >= 0x2C00 && $code_point <= 0x2FEF )
					|| ( $code_point >= 0x3001 && $code_point <= 0xD7FF )
					|| ( $code_point >= 0xF900 && $code_point <= 0xFDCF )
					|| ( $code_point >= 0xFDF0 && $code_point <= 0xFFFD );
				if ( $permitted ) {
					return $matches[0];
				}
				return 2 === strlen( $matches[0] ) ? "\u{E9}" : "\u{4E2D}";
			},
			$css
		);
	}

	/**
	 * Replaces invalid UTF-8 that follows a hyphen with a letter of the same
	 * byte length.
	 *
	 * The invalid bytes decode to U+FFFD, which can start an identifier after
	 * a hyphen. Lexbor does not start one there.
	 */
	public static function replace_invalid_after_hyphen( string $css ): string {
		$letters = array( 1 => 'z', 2 => "\u{E9}", 3 => "\u{4E2D}" );
		for ( $at = strpos( $css, '-' ); false !== $at; $at = strpos( $css, '-', $at + 1 ) ) {
			$next           = $at + 1;
			$invalid_length = 0;
			if ( 0 === _wp_scan_utf8( $css, $next, $invalid_length, null, 1 ) && $invalid_length > 0 ) {
				$css = substr_replace( $css, $letters[ $invalid_length ], $next, $invalid_length );
			}
		}
		return $css;
	}

	/** @return WP_CSS_Token[] */
	private static function tokenize( string $css ): array {
		$processor = WP_CSS_Token_Processor::create( $css );
		$tokens    = array();
		while ( $processor->next_token() ) {
			$tokens[] = $processor->get_token();
		}
		return $tokens;
	}

	/** @param WP_CSS_Token[] $tokens */
	private static function describe( array $tokens ): array {
		return array_map(
			static function ( WP_CSS_Token $token ): array {
				return TokenChecks::describe( $token ) + array( 'start' => $token->get_start(), 'length' => $token->get_length() );
			},
			$tokens
		);
	}

	private static function boundaries( array $tokens ): array {
		return array_map(
			static function ( array $token ): array {
				return array( $token['type'], $token['start'], $token['length'] );
			},
			$tokens
		);
	}

	private static function count( array &$operations, string $name ): void {
		$operations[ $name ] = ( $operations[ $name ] ?? 0 ) + 1;
	}

	private static function count_known( array &$operations, array $known ): void {
		foreach ( $known as $cause ) {
			self::count( $operations, 'lexborKnown.' . $cause );
		}
	}
}
