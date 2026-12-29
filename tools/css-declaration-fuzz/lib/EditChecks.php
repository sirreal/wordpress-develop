<?php
namespace CssDeclarationFuzz;

use WP_CSS_Token_Processor;
use WP_HTML_Style_Attribute_Processor;

/**
 * Checks edits against a model of the declaration list.
 *
 * The model is a list of names, priorities and value tokens. It applies the
 * rules for which names and values an edit accepts, and tracks the cursor.
 */
class EditChecks {
	private const CLOSERS = array(
		WP_CSS_Token_Processor::TOKEN_FUNCTION     => WP_CSS_Token_Processor::TOKEN_RIGHT_PAREN,
		WP_CSS_Token_Processor::TOKEN_LEFT_PAREN   => WP_CSS_Token_Processor::TOKEN_RIGHT_PAREN,
		WP_CSS_Token_Processor::TOKEN_LEFT_BRACKET => WP_CSS_Token_Processor::TOKEN_RIGHT_BRACKET,
		WP_CSS_Token_Processor::TOKEN_LEFT_BRACE   => WP_CSS_Token_Processor::TOKEN_RIGHT_BRACE,
	);

	/**
	 * Applies random edits to a style and to its model, and compares them after every step.
	 *
	 * @param callable(bool,string,array):void $check
	 * @param array<string,int>                $operations
	 */
	public static function script( string $style, int $seed, callable $check, array &$operations ): void {
		$prng      = new Prng( (string) $seed, 'edits' );
		$processor = new WP_HTML_Style_Attribute_Processor( $style );
		$model     = self::read( $style );
		$sources   = self::sources( $style );
		$appended  = array();
		$cursor    = null; // Index in $model of the current declaration.
		$next      = 0;    // Index in $model of the declaration after the cursor.
		$is_edited = false;
		$trace     = array();
		$failed    = false;
		$expect    = static function ( bool $condition, string $invariant, array $detail = array() ) use ( $check, &$trace, &$failed ): void {
			if ( ! $condition && ! $failed ) {
				$failed = true;
				$check( false, $invariant, $detail + array( 'trace' => $trace ) );
			}
		};

		$steps = $prng->int( 3, 12 );
		for ( $step = 0; $step < $steps && ! $failed; $step++ ) {
			$operation = $prng->weighted( array( 'next' => 35, 'find' => 8, 'set-value' => 20, 'set-important' => 10, 'remove' => 8, 'append' => 9, 'read' => 5, 'clone' => 5 ) );
			switch ( $operation ) {
				case 'next':
				case 'find':
					$query = null;
					if ( 'find' === $operation ) {
						$query = empty( $model ) || $prng->chance( 15 ) ? 'absent' : $model[ $prng->int( 0, count( $model ) - 1 ) ]['name'];
						$query = $prng->chance( 40 ) ? strtoupper( $query ) : $query;
					}
					$trace[] = array( $operation, null === $query ? null : printable_bytes( $query ) );
					while ( $next < count( $model ) && null !== $query && ! self::same_name( $model[ $next ]['name'], $query ) ) {
						++$next;
					}
					$has_next = $next < count( $model );
					$cursor   = $has_next ? $next++ : null;
					$expect( $has_next === $processor->next_declaration( $query ), 'edits-next-mismatch', array( 'expected' => $has_next ) );
					break;

				case 'set-value':
					$value     = ValueGenerator::any( $prng );
					$important = $prng->choice( array( null, true, false ) );
					$trace[]   = array( $operation, printable_bytes( $value ), $important );
					$accepted  = null !== $cursor && self::accepts( $model[ $cursor ]['name'], $value );
					$expect( $accepted === $processor->set_value( $value, $important ), $accepted ? 'edits-valid-value-refused' : 'edits-invalid-value-accepted', array( 'value' => printable_bytes( $value ) ) );
					if ( $accepted ) {
						$model[ $cursor ]['important'] = $important ?? $model[ $cursor ]['important'];
						$model[ $cursor ]['value']     = self::view( self::tokenize( $value ) );
						$sources[ $cursor ]            = '';
						$is_edited                     = true;
					}
					if ( null !== $cursor ) {
						self::count( $operations, 'edits.setValue.' . ( $accepted ? 'success' : 'refused' ) );
					}
					break;

				case 'set-important':
					$important = $prng->chance( 50 );
					$trace[]   = array( $operation, $important );
					$expect( ( null !== $cursor ) === $processor->set_important( $important ), 'edits-set-important-result-mismatch' );
					if ( null !== $cursor ) {
						$is_edited                     = $is_edited || $important !== $model[ $cursor ]['important'];
						$model[ $cursor ]['important'] = $important;
					}
					break;

				case 'remove':
					$trace[] = array( $operation );
					$expect( ( null !== $cursor ) === $processor->remove_declaration(), 'edits-remove-result-mismatch' );
					if ( null !== $cursor ) {
						array_splice( $model, $cursor, 1 );
						array_splice( $sources, $cursor, 1 );
						$next      = $cursor;
						$cursor    = null;
						$is_edited = true;
					}
					break;

				case 'append':
					$name      = ValueGenerator::any_name( $prng );
					$value     = $prng->chance( 60 ) ? ValueGenerator::valid( $prng, false ) : ValueGenerator::any( $prng );
					$important = $prng->chance( 40 );
					$trace[]   = array( $operation, printable_bytes( $name ), printable_bytes( $value ), $important );
					$accepted  = self::is_name( $name ) && self::accepts( $name, $value );
					$expect( $accepted === $processor->append_declaration( $name, $value, $important ), $accepted ? 'edits-valid-append-refused' : 'edits-invalid-append-accepted', array( 'name' => printable_bytes( $name ), 'value' => printable_bytes( $value ) ) );
					if ( $accepted ) {
						$appended[] = array(
							'name'      => 0 === strpos( $name, '--' ) ? $name : strtolower( $name ),
							'important' => $important,
							'value'     => self::view( self::tokenize( $value ) ),
						);
						$is_edited  = true;
					}
					self::count( $operations, 'edits.append.' . ( $accepted ? 'success' : 'refused' ) );
					break;

				case 'read':
					$trace[] = array( $operation );
					self::compare_output( $processor, $style, $is_edited, array_merge( $model, $appended ), $sources, $expect );
					break;

				case 'clone':
					// Changes to the original must not reach the clone.
					$trace[]   = array( $operation );
					$original  = $processor;
					$processor = clone $processor;
					$original->remove_declaration();
					$original->append_declaration( 'original', 'x' );
					$original->next_declaration();
					$original->set_value( 'original' );
					break;
			}

			$current = null === $cursor ? null : $model[ $cursor ];
			$tokens  = $processor->get_value_tokens();
			$actual  = null === $tokens ? null : array(
				'name'      => $processor->get_property_name(),
				'important' => $processor->is_important(),
				'value'     => self::view( iterator_to_array( $tokens, false ) ),
			);
			$expect( $current === $actual, 'edits-current-declaration-mismatch', array( 'expected' => $current, 'actual' => $actual ) );
			$expect( ( null === $current ) === ( null === $processor->get_value() ) && ( null === $current ) === ( null === $processor->serialize_declaration() ), 'edits-getter-null-mismatch' );
			if ( null !== $current && ! $failed ) {
				$expect( array( $current ) === self::read( $processor->serialize_declaration() ), 'edits-serialized-declaration-mismatch' );
			}
		}

		if ( $failed ) {
			return;
		}
		self::compare_output( $processor, $style, $is_edited, array_merge( $model, $appended ), $sources, $expect );
		$rest = array();
		while ( $processor->next_declaration() ) {
			$rest[] = $processor->get_property_name();
		}
		$expect( array_column( array_slice( $model, $next ), 'name' ) === $rest, 'edits-rest-mismatch', array( 'actual' => $rest ) );
		self::compare_output( $processor, $style, $is_edited, array_merge( $model, $appended ), $sources, $expect );
		self::count( $operations, 'edits.scripts' );
	}

	/**
	 * Lists the source text of each value, which an edited style keeps until
	 * the value itself is set.
	 *
	 * The text is empty for a last value that ends in an escape at the end
	 * of the style, which is written from its tokens.
	 *
	 * @return string[]
	 */
	private static function sources( string $style ): array {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );
		$sources   = array();
		while ( $processor->next_declaration() ) {
			$tokens = iterator_to_array( $processor->get_value_tokens(), false );
			$last   = end( $tokens );
			$end    = false === $last ? 0 : $last->get_start() + $last->get_length();
			if ( false !== $last && '\\' !== substr( $style, -1 ) && self::is_left_open( substr( $style, $tokens[0]->get_start() ) ) ) {
				// Text in a block left open at the end of the style stays in the block.
				$sources[] = substr( $style, $tokens[0]->get_start() );
			} elseif ( false === $last || ( strlen( $style ) === $end && ! $last->is_complete_token() ) ) {
				$sources[] = '';
			} else {
				$sources[] = substr( $style, $tokens[0]->get_start(), $end - $tokens[0]->get_start() );
			}
		}
		return $sources;
	}

	/** Determines whether CSS that starts with a value ends inside one of the value's blocks. */
	private static function is_left_open( string $css ): bool {
		$closers = array();
		foreach ( self::tokenize( $css ) as $token ) {
			$type = $token->get_type();
			if ( empty( $closers ) && WP_CSS_Token_Processor::TOKEN_SEMICOLON === $type ) {
				return false;
			}
			if ( isset( self::CLOSERS[ $type ] ) ) {
				$closers[] = self::CLOSERS[ $type ];
			} elseif ( end( $closers ) === $type ) {
				array_pop( $closers );
			}
		}
		return ! empty( $closers );
	}

	/** Compares the updated style with the model, and checks that it is written as one declaration block. */
	private static function compare_output( WP_HTML_Style_Attribute_Processor $processor, string $style, bool $is_edited, array $model, array $sources, callable $expect ): void {
		$updated = $processor->get_updated_style();
		$expect( $updated === $processor->get_updated_style(), 'edits-output-not-repeatable' );
		if ( ! $is_edited ) {
			$expect( $style === $updated, 'edits-output-changed-without-edit', array( 'actual' => printable_bytes( $updated ) ) );
			return;
		}

		$actual = self::read( $updated );
		$expect( $model === $actual, 'edits-output-mismatch', array( 'expected' => $model, 'actual' => $actual, 'output' => printable_bytes( $updated ) ) );

		$at = 0;
		foreach ( $sources as $source ) {
			$found = strpos( $updated, $source, $at );
			$expect( false !== $found, 'edits-output-changed-source-text', array( 'source' => printable_bytes( $source ), 'output' => printable_bytes( $updated ) ) );
			$at = false === $found ? $at : $found + strlen( $source );
		}

		// Editing the written style again keeps its text.
		$again = new WP_HTML_Style_Attribute_Processor( $updated );
		$again->append_declaration( 'last', '1' );
		$expect( ( '' === $updated ? '' : $updated . ' ' ) . 'last: 1;' === $again->get_updated_style(), 'edits-output-not-normalized', array( 'output' => printable_bytes( $updated ), 'again' => printable_bytes( $again->get_updated_style() ) ) );
	}

	/**
	 * Checks the limit on nested blocks, in the style and in a new value.
	 *
	 * @param callable(bool,string,array):void $check
	 * @param array<string,int>                $operations
	 */
	public static function nesting_limit( int $seed, callable $check, array &$operations ): void {
		$prng     = new Prng( (string) $seed, 'nesting' );
		$limit    = WP_HTML_Style_Attribute_Processor::MAX_NESTING_DEPTH;
		$depth    = $limit + ( $prng->chance( 60 ) ? 1 : $prng->int( -1, 0 ) );
		$exceeds  = $depth > $limit;
		$open     = $prng->choice( array( '(', '[', '{', 'f(' ) );
		$nested   = str_repeat( $open, $depth ) . str_repeat( array( '(' => ')', '[' => ']', '{' => '}', 'f(' => ')' )[ $open ], $depth );
		$deep     = $prng->choice( array( 'deep:', '--deep:', '@deep ', 'deep ' ) ) . $nested . ';c:d';
		$style    = 'a:b;m:n;' . $deep;
		$expected = array( 'a', 'm' );
		if ( ! $exceeds ) {
			if ( ':' === substr( $deep, strspn( $deep, '-dep' ), 1 ) ) {
				$expected[] = substr( $deep, 0, strpos( $deep, ':' ) );
			}
			$expected[] = 'c';
		}
		$detail = array( 'depth' => $depth, 'start' => substr( $deep, 0, 12 ) );
		$error  = $exceeds ? WP_HTML_Style_Attribute_Processor::ERROR_EXCEEDED_MAX_NESTING_DEPTH : null;

		$processor = new WP_HTML_Style_Attribute_Processor( $style );
		$names     = array();
		while ( $processor->next_declaration() ) {
			$names[] = $processor->get_property_name();
		}
		$check( $expected === $names && $error === $processor->get_last_error(), 'nesting-limit-traversal-mismatch', $detail + array( 'expected' => $expected, 'actual' => $names, 'error' => $processor->get_last_error() ) );
		$check( $style === $processor->get_updated_style(), 'nesting-limit-output-changed-without-edit', $detail );
		$check( ! $exceeds === $processor->append_declaration( 'e', 'f' ), 'nesting-limit-append-after-stop-mismatch', $detail );
		$check( ! $processor->next_declaration(), 'nesting-limit-continued', $detail );

		// The style from the start of the text that exceeds the limit is kept unchanged.
		$processor = new WP_HTML_Style_Attribute_Processor( $style );
		$processor->next_declaration();
		$check( ! $exceeds === $processor->append_declaration( 'e', 'f' ), 'nesting-limit-append-mismatch', $detail );
		$check( null === $processor->get_last_error() && $processor->set_value( 'x' ), 'nesting-limit-edit-before-refused', $detail );
		$updated = $processor->get_updated_style();
		if ( $exceeds ) {
			$check( 'a: x; m:n; ' . $deep === $updated, 'nesting-limit-output-mismatch', $detail + array( 'output' => substr( $updated, 0, 40 ) ) );
			$check( $updated === $processor->get_updated_style() && $error === $processor->get_last_error(), 'nesting-limit-output-not-repeatable', $detail );
			$check( null === $processor->get_property_name() && ! $processor->set_value( 'y' ) && ! $processor->set_important( true ) && ! $processor->remove_declaration(), 'nesting-limit-edit-after-stop', $detail );
		} else {
			$check( 'e: f;' === substr( $updated, -5 ) && null === $processor->get_last_error(), 'nesting-limit-output-mismatch', $detail + array( 'output' => substr( $updated, 0, 40 ) ) );
		}

		$processor = new WP_HTML_Style_Attribute_Processor( $style );
		$processor->next_declaration();
		$processor->remove_declaration();
		while ( $processor->next_declaration() ) {
			continue;
		}
		$updated = $processor->get_updated_style();
		$check( $exceeds ? 'm:n; ' . $deep === $updated : 'c:d;' === substr( $updated, -4 ), 'nesting-limit-output-after-traversal-mismatch', $detail + array( 'output' => substr( $updated, 0, 40 ) ) );

		$processor = new WP_HTML_Style_Attribute_Processor( 'a:b' );
		$processor->next_declaration();
		$check( ! $exceeds === $processor->set_value( $nested ), 'nesting-limit-value-mismatch', $detail );
		self::count( $operations, 'nestingLimit.' . ( $exceeds ? 'exceeded' : 'within' ) );
	}

	/**
	 * Determines whether a declaration with this name accepts a value.
	 *
	 * A `;` after the value must end it, with every string, URL, comment and
	 * block closed. The value needs a component, and cannot have a bad string
	 * or URL, an unmatched closer, or a `!` outside blocks. Except in a custom
	 * property, a `{}` block must be the entire value.
	 */
	public static function accepts( string $name, string $value ): bool {
		$closers    = array();
		$components = 0;
		$has_block  = false;
		foreach ( self::tokenize( $value . ';' ) as $token ) {
			$type = $token->get_type();
			if ( empty( $closers ) && WP_CSS_Token_Processor::TOKEN_SEMICOLON === $type ) {
				return strlen( $value ) === $token->get_start() && $components > 0 && ( ! $has_block || 1 === $components || 0 === strpos( $name, '--' ) );
			}
			if ( in_array( $type, array( WP_CSS_Token_Processor::TOKEN_BAD_STRING, WP_CSS_Token_Processor::TOKEN_BAD_URL ), true ) ) {
				return false;
			}
			if ( in_array( $type, self::CLOSERS, true ) ) {
				if ( array_pop( $closers ) !== $type ) {
					return false;
				}
				continue;
			}
			if ( empty( $closers ) && ! in_array( $type, array( WP_CSS_Token_Processor::TOKEN_WHITESPACE, WP_CSS_Token_Processor::TOKEN_COMMENT ), true ) ) {
				if ( WP_CSS_Token_Processor::TOKEN_DELIM === $type && '!' === $token->get_value() ) {
					return false;
				}
				++$components;
				$has_block = $has_block || WP_CSS_Token_Processor::TOKEN_LEFT_BRACE === $type;
			}
			if ( isset( self::CLOSERS[ $type ] ) ) {
				$closers[] = self::CLOSERS[ $type ];
			}
		}
		return false;
	}

	/** Determines whether text is an identifier without escapes, other than the reserved `--`. */
	public static function is_name( string $name ): bool {
		return '--' !== $name && 1 === preg_match( '/^(?:--|-?[A-Za-z_\x{80}-\x{10FFFF}])[A-Za-z0-9_\x{80}-\x{10FFFF}-]*$/Du', $name );
	}

	private static function same_name( string $name, string $query ): bool {
		return 0 === strpos( $name, '--' ) || 0 === strpos( $query, '--' ) ? $name === $query : strtolower( $name ) === strtolower( $query );
	}

	/** @return array<int,array{name:string,important:bool,value:array}> */
	private static function read( string $style ): array {
		$processor    = new WP_HTML_Style_Attribute_Processor( $style );
		$declarations = array();
		while ( $processor->next_declaration() ) {
			$declarations[] = array(
				'name'      => $processor->get_property_name(),
				'important' => $processor->is_important(),
				'value'     => self::view( iterator_to_array( $processor->get_value_tokens(), false ) ),
			);
		}
		return $declarations;
	}

	/**
	 * Lists a value's tokens without comments, and without whitespace at
	 * either end and before closers.
	 *
	 * Whitespace at the end of a style is outside the value of the last
	 * declaration, but inside a block that the updated style closes.
	 */
	private static function view( array $tokens ): array {
		$view = array();
		foreach ( TokenChecks::parsed_view( $tokens ) as $token ) {
			if ( in_array( $token['type'], self::CLOSERS, true ) && ! empty( $view ) && WP_CSS_Token_Processor::TOKEN_WHITESPACE === end( $view )['type'] ) {
				array_pop( $view );
			}
			$view[] = $token;
		}
		while ( ! empty( $view ) && WP_CSS_Token_Processor::TOKEN_WHITESPACE === $view[0]['type'] ) {
			array_shift( $view );
		}
		while ( ! empty( $view ) && WP_CSS_Token_Processor::TOKEN_WHITESPACE === end( $view )['type'] ) {
			array_pop( $view );
		}
		return $view;
	}

	private static function tokenize( string $css ): array {
		$processor = WP_CSS_Token_Processor::create( $css );
		$tokens    = array();
		while ( $processor->next_token() ) {
			$tokens[] = $processor->get_token();
		}
		return $tokens;
	}

	private static function count( array &$operations, string $name ): void {
		$operations[ $name ] = ( $operations[ $name ] ?? 0 ) + 1;
	}
}
