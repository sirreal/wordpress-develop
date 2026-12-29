<?php
namespace CssDeclarationFuzz;

use WP_CSS_Builder;
use WP_CSS_Token;
use WP_CSS_Token_Processor;
use WP_CSS_Token_Serializer;

/** Tokenizer, serializer and builder invariants. */
class TokenChecks {
	/** Token types that open a block, with the type of the token that closes it. */
	private const BLOCK_CLOSERS = array(
		WP_CSS_Token_Processor::TOKEN_FUNCTION     => WP_CSS_Token_Processor::TOKEN_RIGHT_PAREN,
		WP_CSS_Token_Processor::TOKEN_LEFT_PAREN   => WP_CSS_Token_Processor::TOKEN_RIGHT_PAREN,
		WP_CSS_Token_Processor::TOKEN_LEFT_BRACKET => WP_CSS_Token_Processor::TOKEN_RIGHT_BRACKET,
		WP_CSS_Token_Processor::TOKEN_LEFT_BRACE   => WP_CSS_Token_Processor::TOKEN_RIGHT_BRACE,
	);

	/**
	 * Tokenizes CSS and checks that the token ranges partition the input.
	 *
	 * @param callable(bool,string,array):void $check
	 * @return WP_CSS_Token[]|null Tokens, or null when the processor made no forward progress.
	 */
	public static function tokenize( string $css, callable $check, string $prefix ): ?array {
		$processor = WP_CSS_Token_Processor::create( $css );
		$tokens    = array();
		$at        = 0;
		$limit     = strlen( $css ) + 1;
		while ( $processor->next_token() ) {
			if ( count( $tokens ) >= $limit ) {
				$check( false, $prefix . '-no-forward-progress', array( 'limit' => $limit ) );
				return null;
			}

			$token  = $processor->get_token();
			$type   = $processor->get_token_type();
			$start  = $processor->get_token_start();
			$length = $processor->get_token_length();
			if ( ! $token instanceof WP_CSS_Token || ! is_string( $type ) || ! is_int( $start ) || ! is_int( $length ) || $length <= 0 ) {
				$check( false, $prefix . '-invalid-token', array( 'index' => count( $tokens ), 'type' => $type, 'start' => $start, 'length' => $length ) );
				return null;
			}

			$check(
				$token->get_type() === $type && $token->get_start() === $start && $token->get_length() === $length,
				$prefix . '-token-view-mismatch',
				array( 'index' => count( $tokens ), 'type' => $type, 'start' => $start, 'length' => $length )
			);
			$check( $at === $start, $prefix . '-range-gap-or-overlap', array( 'expectedStart' => $at, 'actualStart' => $start ) );
			$at       = $start + $length;
			$tokens[] = $token;
		}

		$check( strlen( $css ) === $at, $prefix . '-range-tail-gap', array( 'expectedEnd' => strlen( $css ), 'actualEnd' => $at ) );
		$check( null === $processor->get_token() && null === $processor->get_token_type(), $prefix . '-token-after-end' );
		return $tokens;
	}

	/**
	 * Describes a token by its type, value, unit and flag.
	 *
	 * @return array{type:string,value:string|null,unit:string|null,flag:string|null}
	 */
	public static function describe( WP_CSS_Token $token ): array {
		return array(
			'type'  => $token->get_type(),
			'value' => $token->get_value(),
			'unit'  => $token->get_unit(),
			'flag'  => $token->get_flag(),
		);
	}

	/**
	 * Lists the tokens a parser sees: comments dropped, each whitespace run
	 * (including one broken by comments) as one whitespace token, and the
	 * blocks left open at the end closed.
	 *
	 * @param WP_CSS_Token[] $tokens
	 * @return array<int,array{type:string,value:string|null,unit:string|null,flag:string|null}>
	 */
	public static function parsed_view( array $tokens ): array {
		$view = array();
		$open = array();
		foreach ( $tokens as $token ) {
			$type = $token->get_type();
			if ( WP_CSS_Token_Processor::TOKEN_COMMENT === $type ) {
				continue;
			}

			if ( WP_CSS_Token_Processor::TOKEN_WHITESPACE === $type ) {
				$last = end( $view );
				if ( false === $last || WP_CSS_Token_Processor::TOKEN_WHITESPACE !== $last['type'] ) {
					$view[] = array( 'type' => $type, 'value' => null, 'unit' => null, 'flag' => null );
				}
				continue;
			}

			$view[] = self::describe( $token );
			if ( isset( self::BLOCK_CLOSERS[ $type ] ) ) {
				$open[] = self::BLOCK_CLOSERS[ $type ];
			} elseif ( ! empty( $open ) && end( $open ) === $type ) {
				array_pop( $open );
			}
		}

		while ( ! empty( $open ) ) {
			$view[] = array( 'type' => array_pop( $open ), 'value' => null, 'unit' => null, 'flag' => null );
		}

		return $view;
	}

	/**
	 * Tokenizes, serializes and re-tokenizes CSS.
	 *
	 * The re-tokenized output must give the parser the same tokens as the
	 * input, serializing it again must not change it, and every token that
	 * does not end at the end of the input must be complete.
	 *
	 * @param callable(bool,string,array):void $check
	 * @param array<string,int>                 $token_types
	 * @param array<string,int>                 $operations
	 */
	public static function roundtrip( string $css, callable $check, array &$token_types, array &$operations ): void {
		$tokens = self::tokenize( $css, $check, 'token' );
		if ( null === $tokens ) {
			return;
		}

		foreach ( $tokens as $token ) {
			$token_types[ $token->get_type() ] = ( $token_types[ $token->get_type() ] ?? 0 ) + 1;
		}

		LexborOracle::compare( $css, $tokens, $check, 'style', $operations );
		self::check_completeness( $css, $tokens, $check );
		self::check_ranges( $css, $tokens, $check );
		self::check_decoding( $css, $check );
		$operations['tokenRoundtrip.checked'] = 1;
		if ( ! empty( $tokens ) && ! end( $tokens )->is_complete_token() ) {
			$operations['tokenRoundtrip.incompleteLastToken'] = 1;
		}

		$serialized = WP_CSS_Token_Serializer::serialize( $tokens );
		$check( 1 === preg_match( '//u', $serialized ), 'serialize-invalid-utf8', array( 'serializedBase64' => base64_encode( $serialized ) ) );
		$check( false === strpos( $serialized, "\0" ), 'serialize-emitted-nul', array( 'serializedBase64' => base64_encode( $serialized ) ) );

		$reread = self::tokenize( $serialized, $check, 'serialized' );
		if ( null === $reread ) {
			return;
		}

		LexborOracle::compare( $serialized, $reread, $check, 'serialized', $operations );

		$expected = self::parsed_view( $tokens );
		$actual   = self::parsed_view( $reread );
		if ( $expected !== $actual ) {
			$index = 0;
			while ( isset( $expected[ $index ], $actual[ $index ] ) && $expected[ $index ] === $actual[ $index ] ) {
				++$index;
			}
			$check(
				false,
				'serialize-roundtrip-mismatch',
				array(
					'serializedBase64' => base64_encode( $serialized ),
					'serialized'       => printable_bytes( $serialized ),
					'firstDifference'  => $index,
					'expected'         => array_slice( $expected, max( 0, $index - 1 ), 3 ),
					'actual'           => array_slice( $actual, max( 0, $index - 1 ), 3 ),
				)
			);
		}

		foreach ( $reread as $index => $token ) {
			if ( ! $token->is_complete_token() ) {
				$check( false, 'serialized-token-incomplete', array( 'index' => $index, 'serialized' => printable_bytes( $serialized ) ) );
				break;
			}
		}

		$again = WP_CSS_Token_Serializer::serialize( $reread );
		$check(
			$serialized === $again,
			'serialize-not-idempotent',
			array( 'serialized' => printable_bytes( $serialized ), 'again' => printable_bytes( $again ) )
		);
	}

	/**
	 * Checks that a range between two token boundaries has the tokens between
	 * them, and that a range outside the CSS or the parent range is refused.
	 *
	 * @param WP_CSS_Token[]                    $tokens
	 * @param callable(bool,string,array):void $check
	 */
	private static function check_ranges( string $css, array $tokens, callable $check ): void {
		$prng     = new Prng( $css, 'ranges' );
		$count    = count( $tokens );
		$first    = $prng->int( 0, $count );
		$last     = $prng->int( $first, $count );
		$start    = $first < $count ? $tokens[ $first ]->get_start() : strlen( $css );
		$end      = $last < $count ? $tokens[ $last ]->get_start() : strlen( $css );
		$detail   = array( 'start' => $start, 'length' => $end - $start );
		$range    = WP_CSS_Token_Processor::create( $css )->create_range_processor( $start, $end - $start );
		$expected = array_slice( $tokens, $first, $last - $first );
		foreach ( $expected as $token ) {
			$actual = null !== $range && $range->next_token() ? $range->get_token() : null;
			if ( null === $actual || self::describe( $token ) !== self::describe( $actual ) || $token->get_start() !== $actual->get_start() || $token->get_length() !== $actual->get_length() || $token->is_complete_token() !== $actual->is_complete_token() ) {
				$check( false, 'range-token-mismatch', $detail + array( 'expected' => self::describe( $token ), 'actual' => null === $actual ? null : self::describe( $actual ) ) );
				return;
			}
		}
		$check( null !== $range && ! $range->next_token(), 'range-continued-past-end', $detail );
		$check( null !== $range && null !== $range->create_range_processor( $start, $end - $start ) && null !== $range->create_range_processor( $end, 0 ), 'range-equal-to-parent-refused', $detail );
		$check(
			null !== $range
				&& null === $range->create_range_processor( $start - 1, 1 )
				&& null === $range->create_range_processor( $start, $end - $start + 1 )
				&& null === $range->create_range_processor( $end + 1, 0 )
				&& null === $range->create_range_processor( $start, -1 ),
			'range-outside-parent-accepted',
			$detail
		);
	}

	/**
	 * Checks preprocess_range() against the standard's preprocessing, and
	 * that decode_range() reads text as if it were preprocessed first.
	 *
	 * @param callable(bool,string,array):void $check
	 */
	private static function check_decoding( string $css, callable $check ): void {
		$length       = strlen( $css );
		$preprocessed = str_replace( array( "\r\n", "\r", "\f", "\0" ), array( "\n", "\n", "\n", "\u{FFFD}" ), wp_scrub_utf8( $css ) );
		$check( $preprocessed === WP_CSS_Token_Processor::preprocess_range( $css, 0, $length ), 'preprocess-range-mismatch' );
		foreach ( array( false, true ) as $string_escapes ) {
			$check(
				WP_CSS_Token_Processor::decode_range( $css, 0, $length, $string_escapes ) === WP_CSS_Token_Processor::decode_range( $preprocessed, 0, strlen( $preprocessed ), $string_escapes ),
				'decode-range-preprocessing-mismatch',
				array( 'stringEscapes' => $string_escapes )
			);
		}
	}

	/**
	 * Checks is_complete_token() against what appending `;` does.
	 *
	 * Only the last token can be incomplete. A `;` appended to the input
	 * becomes part of an incomplete last token and leaves a complete last
	 * token unchanged.
	 *
	 * @param WP_CSS_Token[]                    $tokens
	 * @param callable(bool,string,array):void $check
	 */
	private static function check_completeness( string $css, array $tokens, callable $check ): void {
		$count = count( $tokens );
		for ( $i = 0; $i < $count - 1; $i++ ) {
			if ( ! $tokens[ $i ]->is_complete_token() ) {
				$check( false, 'token-incomplete-before-end', array( 'index' => $i, 'type' => $tokens[ $i ]->get_type() ) );
				return;
			}
		}

		if ( 0 === $count ) {
			return;
		}

		$last     = $tokens[ $count - 1 ];
		$complete = $last->is_complete_token();
		$extended = WP_CSS_Token_Processor::create( $css . ';' );
		while ( $extended->next_token() && $extended->get_token_start() < $last->get_start() ) {
		}

		$same = $extended->get_token_start() === $last->get_start()
			&& $extended->get_token_length() === $last->get_length()
			&& $extended->get_token_type() === $last->get_type();
		$check(
			$complete === $same,
			'token-completeness-mismatch',
			array(
				'type'               => $last->get_type(),
				'isCompleteToken'    => $complete,
				'semicolonExtends'   => ! $same,
				'typeAfterSemicolon' => $extended->get_token_type(),
			)
		);
	}

	/**
	 * Checks that WP_CSS_Builder output reads back as one token of the
	 * intended type and value, alone and inside a declaration.
	 *
	 * @param callable(bool,string,array):void $check
	 * @param array<string,int>                 $operations
	 */
	public static function builder( int $seed, callable $check, array &$operations ): void {
		$value    = CaseGenerator::builder_value( $seed );
		$expected = str_replace( "\0", "\u{FFFD}", wp_scrub_utf8( $value ) );
		$detail   = array( 'valueBase64' => base64_encode( $value ), 'value' => printable_bytes( $value ) );

		$expect = static function ( string $kind, string $css, array $want ) use ( $check, $detail, &$operations ): void {
			$tokens = self::tokenize( $css, $check, 'builder-' . $kind );
			if ( null === $tokens ) {
				return;
			}
			LexborOracle::compare( $css, $tokens, $check, 'builder-' . $kind, $operations );
			$got = array_map( array( self::class, 'describe' ), $tokens );
			foreach ( $want as $index => $fields ) {
				if ( ! isset( $got[ $index ] ) || array_intersect_key( $got[ $index ], $fields ) !== $fields ) {
					$check( false, 'builder-' . $kind . '-mismatch', $detail + array( 'css' => printable_bytes( $css ), 'expected' => $want, 'actual' => $got ) );
					return;
				}
			}
			$check( count( $got ) === count( $want ), 'builder-' . $kind . '-token-count', $detail + array( 'css' => printable_bytes( $css ), 'expected' => $want, 'actual' => $got ) );
			foreach ( $tokens as $token ) {
				$check( $token->is_complete_token(), 'builder-' . $kind . '-incomplete', $detail + array( 'css' => printable_bytes( $css ) ) );
			}
		};

		$string = WP_CSS_Builder::string( $value );
		$expect( 'string', $string, array( array( 'type' => WP_CSS_Token_Processor::TOKEN_STRING, 'value' => $expected ) ) );

		$expect(
			'url',
			WP_CSS_Builder::url( $value ),
			array(
				array( 'type' => WP_CSS_Token_Processor::TOKEN_FUNCTION, 'value' => 'url' ),
				array( 'type' => WP_CSS_Token_Processor::TOKEN_STRING, 'value' => $expected ),
				array( 'type' => WP_CSS_Token_Processor::TOKEN_RIGHT_PAREN ),
			)
		);

		$ident = WP_CSS_Builder::ident( $value );
		$expect( 'ident', $ident, array( array( 'type' => WP_CSS_Token_Processor::TOKEN_IDENT, 'value' => $expected ) ) );
		$expect( 'function', $ident . '(', array( array( 'type' => WP_CSS_Token_Processor::TOKEN_FUNCTION, 'value' => $expected ) ) );
		$expect( 'at-keyword', '@' . $ident, array( array( 'type' => WP_CSS_Token_Processor::TOKEN_AT_KEYWORD, 'value' => $expected ) ) );
		$expect(
			'hash-id',
			'#' . $ident,
			array( array( 'type' => WP_CSS_Token_Processor::TOKEN_HASH, 'value' => $expected, 'flag' => WP_CSS_Token_Processor::FLAG_HASH_ID ) )
		);

		// Every character that identifiers exclude is escaped, and no permitted one is.
		$unescaped = static function ( string $css ): string {
			return preg_replace( '/[\x00-\x7F]+/', '', preg_replace( '/\\\\[0-9A-Fa-f]{1,6}\s?/', '', $css ) );
		};
		$permitted = '';
		foreach ( mb_str_split( preg_replace( '/[\x00-\x7F]+/', '', $expected ), 1, 'UTF-8' ) as $character ) {
			$permitted .= LexborOracle::replace_excluded_characters( $character ) === $character ? $character : '';
		}
		$check( $permitted === $unescaped( $ident ), 'builder-ident-escaping-mismatch', $detail + array( 'css' => $ident ) );
		$check( $permitted === $unescaped( WP_CSS_Builder::escape_name( $value ) ), 'builder-name-escaping-mismatch', $detail );

		$expect( 'hash', '#' . WP_CSS_Builder::escape_name( $value ), array( array( 'type' => WP_CSS_Token_Processor::TOKEN_HASH, 'value' => $expected ) ) );

		// Builder output used as a declaration value reads back as the same token.
		$styles = new \WP_HTML_Style_Attribute_Processor( 'color: red' );
		if ( ! $styles->append_declaration( 'content', $string ) || ! $styles->append_declaration( 'background', WP_CSS_Builder::url( $value ) ) ) {
			$check( false, 'builder-declaration-append-refused', $detail );
			return;
		}
		$operations['builderDeclaration.appended'] = 1;

		$reread = new \WP_HTML_Style_Attribute_Processor( $styles->get_updated_style() );
		$values = array();
		while ( $reread->next_declaration() ) {
			$values[ $reread->get_property_name() ] = array_map( array( self::class, 'describe' ), iterator_to_array( $reread->get_value_tokens(), false ) );
		}

		$check(
			isset( $values['content'] ) && 1 === count( $values['content'] ) && WP_CSS_Token_Processor::TOKEN_STRING === $values['content'][0]['type'] && $expected === $values['content'][0]['value'],
			'builder-declaration-string-mismatch',
			$detail + array( 'style' => printable_bytes( $styles->get_updated_style() ), 'actual' => $values['content'] ?? null )
		);
		$check(
			isset( $values['background'] ) && 3 === count( $values['background'] ) && $expected === $values['background'][1]['value'],
			'builder-declaration-url-mismatch',
			$detail + array( 'style' => printable_bytes( $styles->get_updated_style() ), 'actual' => $values['background'] ?? null )
		);
	}
}
