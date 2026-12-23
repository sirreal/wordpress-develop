<?php
namespace CssDeclarationFuzz;

use WP_CSS_Token;
use WP_CSS_Token_Processor;
use WP_HTML_Style_Attribute_Processor;

/**
 * Compares the declarations WP_HTML_Style_Attribute_Processor reads with
 * those Lexbor's declaration parser reads.
 *
 * Lexbor misreads some comments, priorities and at-rules, so it is given an
 * equivalent style without them. WordPress must read the same declarations from both
 * styles, which checks its handling of what Lexbor cannot be asked about.
 * README.md lists the differences.
 */
class LexborDeclarationOracle {
	private const BLOCK_CLOSERS = array(
		WP_CSS_Token_Processor::TOKEN_FUNCTION     => WP_CSS_Token_Processor::TOKEN_RIGHT_PAREN,
		WP_CSS_Token_Processor::TOKEN_LEFT_PAREN   => WP_CSS_Token_Processor::TOKEN_RIGHT_PAREN,
		WP_CSS_Token_Processor::TOKEN_LEFT_BRACKET => WP_CSS_Token_Processor::TOKEN_RIGHT_BRACKET,
		WP_CSS_Token_Processor::TOKEN_LEFT_BRACE   => WP_CSS_Token_Processor::TOKEN_RIGHT_BRACE,
	);

	/**
	 * Compares the declarations of one style.
	 *
	 * @param callable(bool,string,array):void $check
	 * @param array<string,int>                $operations
	 */
	public static function compare( string $style, callable $check, array &$operations ): void {
		$equivalent = self::equivalent_style( $style );
		$original   = self::read_wordpress( $style );
		$rewritten  = self::read_wordpress( $equivalent );
		$check(
			$original === $rewritten,
			'declarations-equivalent-style-mismatch',
			self::detail( $style ) + array( 'equivalent' => printable_bytes( $equivalent ), 'original' => $original, 'rewritten' => $rewritten )
		);

		$css       = LexborOracle::replace_invalid_after_hyphen( LexborOracle::replace_excluded_characters( $equivalent ) );
		$wordpress = self::read_wordpress( $css );
		$check(
			self::without_names( $rewritten ) === self::without_names( $wordpress ),
			'declarations-replaced-characters-mismatch',
			self::detail( $css ) + array( 'original' => $rewritten, 'rewritten' => $wordpress )
		);

		$ranges = LexborHarness::declarations( $css );
		if ( null === $ranges ) {
			$check( false, 'lexbor-declarations-harness-died', self::detail( $css ) );
			return;
		}

		$tokens  = self::tokenize( $css );
		$lexbor  = array();
		$dropped = 0;
		foreach ( $ranges as $range ) {
			// Lexbor reports text that is not a declaration with an empty name.
			if ( $range['nameStart'] === $range['nameEnd'] ) {
				continue;
			}

			$name  = (string) self::between( $tokens, $range['nameStart'], $range['nameEnd'] )[0]->get_value();
			$name  = 0 === strpos( $name, '--' ) ? $name : strtolower( $name );
			$value = self::trim( self::between( $tokens, $range['valueStart'], $range['valueEnd'] ) );
			if ( self::is_dropped( $name, $value ) ) {
				++$dropped;
				continue;
			}
			$lexbor[] = self::declaration( $css, $name, $range['important'], $value );
		}

		$operations['lexborDeclarations.compared'] = 1;
		$operations['lexborDeclarations.read']     = count( $lexbor );
		$operations['lexborDeclarations.dropped']  = $dropped;
		$check( $lexbor === $wordpress, 'lexbor-declarations-mismatch', self::detail( $css ) + array( 'lexbor' => $lexbor, 'wordpress' => $wordpress ) );
	}

	/**
	 * Rewrites the CSS that Lexbor's declaration parser misreads, keeping
	 * every byte offset outside the rewritten text.
	 *
	 * - A comment becomes spaces.
	 * - The keyword of a top-level priority loses its escapes, and whitespace
	 *   after its `!` moves before it.
	 * - A `!` inside a block, where it is part of the value, becomes `&`.
	 * - The block that ends an at-rule becomes spaces and a `;`.
	 */
	public static function equivalent_style( string $style ): string {
		foreach ( self::tokenize( $style ) as $token ) {
			if ( WP_CSS_Token_Processor::TOKEN_COMMENT === $token->get_type() ) {
				$style = substr_replace( $style, str_repeat( ' ', $token->get_length() ), $token->get_start(), $token->get_length() );
			}
		}

		$tokens      = self::tokenize( $style );
		$closers     = array();
		$is_at_rule  = null; // Null between items.
		$block_start = null;
		foreach ( $tokens as $i => $token ) {
			$type = $token->get_type();
			if ( empty( $closers ) ) {
				if ( WP_CSS_Token_Processor::TOKEN_SEMICOLON === $type ) {
					$is_at_rule = null;
				} elseif ( null === $is_at_rule && WP_CSS_Token_Processor::TOKEN_WHITESPACE !== $type ) {
					$is_at_rule = WP_CSS_Token_Processor::TOKEN_AT_KEYWORD === $type;
				}
				if ( true === $is_at_rule && WP_CSS_Token_Processor::TOKEN_LEFT_BRACE === $type ) {
					$block_start = $token->get_start();
				}
			}

			if ( isset( self::BLOCK_CLOSERS[ $type ] ) ) {
				$closers[] = self::BLOCK_CLOSERS[ $type ];
			} elseif ( end( $closers ) === $type ) {
				array_pop( $closers );
				if ( empty( $closers ) && null !== $block_start ) {
					$length      = $token->get_start() - $block_start;
					$style       = substr_replace( $style, str_repeat( ' ', $length ) . ';', $block_start, $length + 1 );
					$is_at_rule  = null;
					$block_start = null;
				}
			} elseif ( self::is_bang( $token ) ) {
				if ( ! empty( $closers ) ) {
					$style[ $token->get_start() ] = '&';
					continue;
				}

				$next = $tokens[ $i + 1 ] ?? null;
				if ( null !== $next && WP_CSS_Token_Processor::TOKEN_WHITESPACE === $next->get_type() ) {
					$next = $tokens[ $i + 2 ] ?? null;
				}
				if ( null !== $next && WP_CSS_Token_Processor::TOKEN_IDENT === $next->get_type() && 0 === strcasecmp( 'important', $next->get_value() ) ) {
					$start    = $token->get_start();
					$space    = $next->get_start() - $start - 1;
					$priority = str_repeat( ' ', $space ) . '!' . str_pad( 'important', $next->get_length() );
					$style    = substr_replace( $style, $priority, $start, strlen( $priority ) );
				}
			}
		}
		return $style;
	}

	/**
	 * Applies the rules that Lexbor leaves to the grammar of each property.
	 *
	 * CSS drops a declaration whose value has a bad string or URL, a closer
	 * that matches no open block, or a `!` outside blocks. Except in a custom
	 * property, it also drops one with a `{}` block that is not the whole value.
	 *
	 * @param WP_CSS_Token[] $value
	 */
	private static function is_dropped( string $name, array $value ): bool {
		$closers    = array();
		$components = 0;
		$has_block  = false;
		foreach ( $value as $token ) {
			$type = $token->get_type();
			if ( in_array( $type, array( WP_CSS_Token_Processor::TOKEN_BAD_STRING, WP_CSS_Token_Processor::TOKEN_BAD_URL ), true ) ) {
				return true;
			}

			$is_closer = in_array( $type, self::BLOCK_CLOSERS, true );
			if ( $is_closer && array_pop( $closers ) !== $type ) {
				return true;
			}
			if ( ! $is_closer && empty( $closers ) && WP_CSS_Token_Processor::TOKEN_WHITESPACE !== $type ) {
				if ( self::is_bang( $token ) ) {
					return true;
				}
				++$components;
				$has_block = $has_block || WP_CSS_Token_Processor::TOKEN_LEFT_BRACE === $type;
			}
			if ( isset( self::BLOCK_CLOSERS[ $type ] ) ) {
				$closers[] = self::BLOCK_CLOSERS[ $type ];
			}
		}
		return $has_block && $components > 1 && 0 !== strpos( $name, '--' );
	}

	/** @return array<int,array{name:string,important:bool,start:int|null,end:int|null}> */
	private static function read_wordpress( string $css ): array {
		$processor    = new WP_HTML_Style_Attribute_Processor( $css );
		$declarations = array();
		while ( $processor->next_declaration() ) {
			if ( count( $declarations ) > strlen( $css ) ) {
				throw new \RuntimeException( 'Declaration traversal did not make forward progress.' );
			}
			$value          = self::trim( iterator_to_array( $processor->get_value_tokens(), false ) );
			$declarations[] = self::declaration( $css, (string) $processor->get_property_name(), (bool) $processor->is_important(), $value );
		}
		return $declarations;
	}

	/**
	 * Describes a declaration by its name, priority and value range.
	 *
	 * The range ends before any whitespace in the last token, because an
	 * escape at its end takes one of the spaces written in place of a comment.
	 *
	 * @param WP_CSS_Token[] $value
	 */
	private static function declaration( string $css, string $name, bool $important, array $value ): array {
		$last = end( $value );
		return array(
			'name'      => $name,
			'important' => $important,
			'start'     => empty( $value ) ? null : $value[0]->get_start(),
			'end'       => empty( $value ) ? null : strlen( rtrim( substr( $css, 0, $last->get_start() + $last->get_length() ), " \t\r\n\f" ) ),
		);
	}

	private static function without_names( array $declarations ): array {
		return array_map(
			static function ( array $declaration ): array {
				unset( $declaration['name'] );
				return $declaration;
			},
			$declarations
		);
	}

	/**
	 * Removes whitespace and comments from both ends of a value.
	 *
	 * @param WP_CSS_Token[] $tokens
	 * @return WP_CSS_Token[]
	 */
	private static function trim( array $tokens ): array {
		$ignored = array( WP_CSS_Token_Processor::TOKEN_WHITESPACE, WP_CSS_Token_Processor::TOKEN_COMMENT );
		while ( ! empty( $tokens ) && in_array( end( $tokens )->get_type(), $ignored, true ) ) {
			array_pop( $tokens );
		}
		while ( ! empty( $tokens ) && in_array( $tokens[0]->get_type(), $ignored, true ) ) {
			array_shift( $tokens );
		}
		return $tokens;
	}

	/**
	 * Gets the tokens that start in a byte range.
	 *
	 * @param WP_CSS_Token[] $tokens
	 * @return WP_CSS_Token[]
	 */
	private static function between( array $tokens, int $start, int $end ): array {
		return array_values(
			array_filter(
				$tokens,
				static function ( WP_CSS_Token $token ) use ( $start, $end ): bool {
					return $token->get_start() >= $start && $token->get_start() < $end;
				}
			)
		);
	}

	private static function is_bang( WP_CSS_Token $token ): bool {
		return WP_CSS_Token_Processor::TOKEN_DELIM === $token->get_type() && '!' === $token->get_value();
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

	private static function detail( string $css ): array {
		return array( 'cssBase64' => base64_encode( $css ), 'css' => printable_bytes( $css ) );
	}
}
