<?php
namespace HtmlApiFuzz;

/**
 * Applies a sequence of edits, moves, seeks and flushes to an input and checks
 * every step against an independent model of its tokens.
 *
 * The operations depend on the seed and never on the input, so a replay or a
 * minimized input runs the same sequence. The model is the token list read
 * from the unedited input, changed only by what the operations request. Each
 * sequence runs three ways: as generated, with every getter called after each
 * operation, and with get_updated_html() called after each operation. All
 * three must match the model.
 *
 * Not reported, because the API documents or permits it:
 *
 *  - remove_attribute() returns false for an attribute that is still pending,
 *    and true for the same attribute once it is flushed.
 *  - The order in which new attributes and new class names appear.
 *  - A NUL reads back as itself while pending and as U+FFFD once parsed.
 */
class EditSequence {
	const ENGINE_TAG  = 'tag-processor';
	const ENGINE_HTML = 'html-processor';

	const VARIANTS = array( 'plain', 'reads', 'flush' );

	/** Sequences to run on each input. */
	const SEQUENCES = 4;

	/** Inputs with more tokens than this are skipped to bound the cost. */
	const MAX_TOKENS = 500;

	private const NAMES = array( 'data-a', 'data-ab', 'DATA-A', 'Data-Ab', 'id', 'ID', 'class', 'Class', 'title', 'checked', 'style', 'x', 'aria-label', 'a b', '' );

	private const VALUES = array( 'v', '', '0', 'a b', 'a&b', '&amp;', '&lt', '<b>', '"', "'", "q'\"z", "a\0b", "a\nb", '=', '>', 'é', true, false );

	private const CLASSES = array( 'c', 'C', 'cc', 'c-1', 'd', 'a&b', '"q', '<c', 'é' );

	/**
	 * Names and classes that PHP turns into integer array keys. Only the first
	 * sequence of a seed uses them, and only that sequence checks which
	 * attribute names are listed. Open defects fail there often; the other
	 * sequences stay free to find something else.
	 */
	private const INTEGER_KEYS = array( '0', '1', '12' );

	private const TEXTS = array( 'x', '0', 'a&b<c', '&amp;', "q'\"z", 'é', 'much longer replacement text' );

	private const TEXT_TAGS = array( 'SCRIPT', 'STYLE', 'IFRAME', 'NOEMBED', 'NOFRAMES', 'XMP', 'TEXTAREA', 'TITLE' );

	/** These values change how the HTML Processor builds the tree. */
	private const TREE_ATTRIBUTES = array( 'type', 'color', 'face', 'size', 'encoding', 'charset', 'http-equiv', 'content' );

	private static $is_virtual  = null;
	private static $compat_mode = null;
	private static $is_closing  = null;

	private static $check_listing = true;

	/** Tests replace the class to check that defects are reported. */
	public static $tag_processor_class = \WP_HTML_Tag_Processor::class;

	/**
	 * @return array[] Operations, each an operation kind followed by arguments.
	 */
	public static function operations( int $seed, int $sequence = 0 ): array {
		$rng = new Prng( "edit-sequence:{$seed}:{$sequence}" );
		$ops = array( self::move( $rng ) );
		$integer_keys = 0 === $sequence;

		if ( $rng->chance( 30 ) ) {
			// Edit between two bookmarks, so that the edits move the second one.
			$ops[] = array( 'bookmark', 'm' );
			$ops[] = self::move( $rng );
			$ops[] = array( 'bookmark', 'n' );
			$ops[] = array( 'seek', 'm' );
			self::edits( $ops, $rng, $rng->int( 1, 2 ), $integer_keys );
			$ops[] = array( 'seek', 'n' );
			self::edits( $ops, $rng, $rng->int( 0, 2 ), $integer_keys );
			if ( $rng->chance( 30 ) ) {
				$ops[] = array( 'seek', 'm' );
			}
			return $ops;
		}

		if ( $rng->chance( 45 ) ) {
			// Return to a bookmark after edits on both sides of it.
			$bookmark = $rng->choice( array( 'm', '0' ) );
			self::edits( $ops, $rng, $rng->int( 0, 1 ), $integer_keys );
			$ops[] = array( 'bookmark', $bookmark );
			self::edits( $ops, $rng, $rng->int( 0, 2 ), $integer_keys );
			$ops[] = self::move( $rng );
			self::edits( $ops, $rng, $rng->int( 0, 2 ), $integer_keys );
			$ops[] = array( 'seek', $bookmark );
			if ( $rng->chance( 60 ) ) {
				self::edits( $ops, $rng, $rng->int( 0, 2 ), $integer_keys );
				$ops[] = self::move( $rng );
			}
			if ( $rng->chance( 25 ) ) {
				$ops[] = array( $rng->choice( array( 'seek', 'release' ) ), $bookmark );
			}
			return $ops;
		}

		$groups = $rng->int( 1, 3 );
		for ( $i = 0; $i < $groups; $i++ ) {
			self::edits( $ops, $rng, $rng->int( 1, 4 ), $integer_keys );
			if ( $rng->chance( 60 ) ) {
				$ops[] = self::move( $rng );
			}
		}
		return $ops;
	}

	private static function move( Prng $rng ): array {
		return array(
			$rng->chance( 65 ) ? 'next-tag' : 'next-token',
			$rng->weighted( array( 1 => 55, 2 => 20, 3 => 10, 5 => 8, 12 => 7 ) ),
		);
	}

	private static function edits( array &$ops, Prng $rng, int $count, bool $integer_keys ): void {
		// Consecutive edits usually address the same attribute or class.
		$classes = $integer_keys ? array_merge( self::CLASSES, self::INTEGER_KEYS ) : self::CLASSES;
		$name    = self::name( $rng, $integer_keys );
		$class   = $rng->choice( $classes );
		for ( $i = 0; $i < $count; $i++ ) {
			if ( $rng->chance( 35 ) ) {
				$name = self::name( $rng, $integer_keys );
			}
			if ( $rng->chance( 35 ) ) {
				$class = $rng->choice( $classes );
			}
			switch ( $rng->weighted( array( 'set' => 32, 'remove' => 20, 'add-class' => 15, 'remove-class' => 13, 'text' => 12, 'flush' => 8 ) ) ) {
				case 'set':
					$ops[] = array( 'set', $name, $rng->choice( self::VALUES ) );
					break;
				case 'remove':
					$ops[] = array( 'remove', $name );
					break;
				case 'add-class':
					$ops[] = array( 'add-class', $class );
					break;
				case 'remove-class':
					$ops[] = array( 'remove-class', $rng->chance( 50 ) ? $rng->int( 0, 5 ) : $class );
					break;
				case 'text':
					$ops[] = array( 'text', $rng->choice( self::TEXTS ) );
					break;
				default:
					$ops[] = array( 'flush' );
			}
		}
	}

	/**
	 * An attribute name, or the position of an attribute the token already has.
	 *
	 * @return string|int
	 */
	private static function name( Prng $rng, bool $integer_keys ) {
		if ( $integer_keys && $rng->chance( 3 ) ) {
			return $rng->choice( self::INTEGER_KEYS );
		}
		return $rng->chance( 45 ) ? $rng->int( 0, 3 ) : $rng->choice( self::NAMES );
	}

	public static function check( string $html, int $seed, string $mode, string $fragment_context = 'body' ): array {
		$sequences = array();
		for ( $i = 0; $i < self::SEQUENCES; $i++ ) {
			$sequences[] = self::operations( $seed, $i );
		}
		return self::check_operations( $html, $sequences, $mode, $fragment_context );
	}

	/**
	 * @param array[] $sequences Lists of operations, each run on the original input.
	 */
	public static function check_operations( string $html, array $sequences, string $mode, string $fragment_context = 'body' ): array {
		HtmlApiBootstrap::load();
		$ran = array();
		foreach ( array( self::ENGINE_TAG, self::ENGINE_HTML ) as $engine ) {
			$base = self::scan( $engine, $html, $mode, $fragment_context );
			if ( null === $base ) {
				continue;
			}
			$ran[] = $engine;
			foreach ( $sequences as $sequence => $ops ) {
				foreach ( self::VARIANTS as $variant ) {
					$run     = static function ( array $candidate ) use ( $engine, $html, $base, $variant, $mode, $fragment_context, $sequence ): ?array {
						self::$check_listing = 0 === $sequence;
						return self::run( $engine, $html, $base, $candidate, $variant, $mode, $fragment_context );
					};
					$failure = $run( $ops );
					if ( null !== $failure ) {
						return array(
							'ok'      => false,
							'status'  => 'failed',
							'failure' => self::with_cause( self::reduce( $ops, $failure, $run, $engine ), $engine ) + array( 'variant' => $variant ),
						);
					}
				}
			}
		}
		return array( 'ok' => true, 'status' => empty( $ran ) ? 'skipped-input' : 'passed', 'engines' => $ran );
	}

	/**
	 * Removes and simplifies operations while the same relation fails.
	 */
	private static function reduce( array $ops, array $failure, callable $run, string $engine ): array {
		$relation = self::relation( $failure, $engine );
		$try      = static function ( array $candidate ) use ( &$ops, &$failure, $run, $engine, $relation ): bool {
			$result = $run( $candidate );
			if ( null === $result || self::relation( $result, $engine ) !== $relation ) {
				return false;
			}
			$ops     = $candidate;
			$failure = $result;
			return true;
		};

		do {
			$changed = false;
			for ( $i = count( $ops ) - 1; $i >= 0; $i-- ) {
				$candidate = $ops;
				array_splice( $candidate, $i, 1 );
				$changed = $try( $candidate ) || $changed;
			}
		} while ( $changed );

		$settled = array();
		foreach ( array_keys( $ops ) as $i ) {
			$simpler = array(
				'set'          => array( array( 1, 'data-a' ), array( 1, '12' ), array( 1, 'class' ), array( 2, 'v' ) ),
				'remove'       => array( array( 1, 'data-a' ), array( 1, '12' ), array( 1, 'class' ) ),
				'add-class'    => array( array( 1, 'c' ) ),
				'remove-class' => array( array( 1, 'c' ), array( 1, '0' ) ),
				'text'         => array( array( 1, 'x' ) ),
				'next-tag'     => array( array( 1, 1 ) ),
				'next-token'   => array( array( 1, 1 ) ),
			);
			foreach ( $simpler[ $ops[ $i ][0] ] ?? array() as $change ) {
				if ( $ops[ $i ][ $change[0] ] === $change[1] ) {
					continue;
				}
				// The first name that still fails is the simplest one.
				if ( isset( $settled[ $i ][ $change[0] ] ) ) {
					continue;
				}
				$candidate                     = $ops;
				$candidate[ $i ][ $change[0] ] = $change[1];
				if ( $try( $candidate ) ) {
					$settled[ $i ][ $change[0] ] = true;
				}
			}
		}

		$kinds  = array();
		$traits = array();
		foreach ( $ops as $op ) {
			if ( ! str_starts_with( $op[0], 'next-' ) ) {
				$kinds[ $op[0] ] = true;
			}
			if ( in_array( $op[0], array( 'set', 'remove' ), true ) ) {
				if ( is_int( $op[1] ) ) {
					$traits['source-attribute'] = true;
				} elseif ( is_int( array_key_first( array( $op[1] => 0 ) ) ) ) {
					$traits['numeric-name'] = true;
				} elseif ( 'class' === strtolower( $op[1] ) ) {
					$traits['class-attribute'] = true;
				}
				if ( 'set' === $op[0] && is_bool( $op[2] ) ) {
					$traits[ $op[2] ? 'boolean-true' : 'boolean-false' ] = true;
				}
			} elseif ( in_array( $op[0], array( 'add-class', 'remove-class' ), true ) && is_int( array_key_first( array( $op[1] => 0 ) ) ) ) {
				$traits[ is_int( $op[1] ) ? 'source-class' : 'numeric-class' ] = true;
			}
		}
		ksort( $kinds );
		ksort( $traits );

		$failure['operations']     = $ops;
		$failure['operationKinds'] = array_keys( $kinds );
		$failure['traits']         = array_keys( $traits );
		return $failure;
	}

	/**
	 * Adds the facts that identify a defect, without generated names, positions
	 * or the many operations that apply pending edits in the same way.
	 */
	private static function with_cause( array $failure, string $engine ): array {
		$failure['engine'] = $engine;
		$relation          = self::relation( $failure, $engine );

		$integer_keys = array(
			'numeric-name'  => 'integer-attribute-name',
			'numeric-class' => 'integer-class-name',
		);
		foreach ( $integer_keys as $trait => $field ) {
			if ( $field === $failure['field'] || in_array( $trait, $failure['traits'], true ) ) {
				return $failure + array( 'cause' => array( 'relation' => 'integer-array-key', 'operations' => $trait ) );
			}
		}

		if ( in_array( $relation, array( 'class-listing', 'self-closing' ), true ) ) {
			return $failure + array( 'cause' => array( 'relation' => $relation ) );
		}

		$edits = array( 'set', 'remove', 'add-class', 'remove-class' );
		$kinds = array_diff( $failure['operationKinds'], array( 'flush' ) );
		if ( 'token-stream' !== $relation ) {
			// A seek is only another way to apply pending edits.
			$kinds = array_diff( $kinds, array( 'bookmark', 'seek' ) );
		}
		if ( 'class-names' !== $relation && ! empty( array_intersect( $kinds, $edits ) ) ) {
			$kinds = array_merge( array( 'attribute-edit' ), array_diff( $kinds, $edits ) );
		}
		if ( 'attributes' === $relation && in_array( 'boolean-true', $failure['traits'], true ) ) {
			$kinds[] = 'boolean-true';
		} elseif ( 'token-stream' === $relation ) {
			$kinds[] = $engine;
		}
		return $failure + array( 'cause' => array( 'relation' => $relation, 'operations' => implode( '+', $kinds ) ) );
	}

	private static function relation( array $failure, string $engine ): string {
		$groups = array(
			'attribute-listed-without-value'  => 'class-listing',
			'attribute-value-without-listing' => 'class-listing',
			'attribute-missing'               => 'attributes',
			'attribute-added'                 => 'attributes',
			'attribute-value'                 => 'attributes',
			'class-names'                     => 'class-names',
			'self-closing'                    => 'self-closing',
			'integer-attribute-name'          => 'integer-array-key',
			'integer-class-name'              => 'integer-array-key',
		);
		return $groups[ $failure['field'] ] ?? ( 'return-value' === $failure['check'] && 'seek' !== $failure['field'] && self::ENGINE_TAG === $engine ? 'return-value' : 'token-stream' );
	}

	private static function create( string $engine, string $html, string $mode, string $fragment_context ): ?\WP_HTML_Tag_Processor {
		if ( self::ENGINE_TAG === $engine ) {
			return new self::$tag_processor_class( $html );
		}
		return Generator::MODE_FULL_DOCUMENT === $mode
			? \WP_HTML_Processor::create_full_parser( $html )
			: \WP_HTML_Processor::create_fragment( $html, "<{$fragment_context}>" );
	}

	/**
	 * Reads every token of a document that is not being edited.
	 *
	 * @return array[]|null Tokens, or null when the parser does not support the input.
	 */
	private static function scan( string $engine, string $html, string $mode, string $fragment_context, int $max_tokens = self::MAX_TOKENS ): ?array {
		$processor = self::create( $engine, $html, $mode, $fragment_context );
		if ( null === $processor ) {
			return null;
		}
		$tokens = array();
		while ( $processor->next_token() ) {
			if ( count( $tokens ) >= $max_tokens ) {
				return null;
			}
			$tokens[] = self::snapshot( $processor );
		}
		return $processor instanceof \WP_HTML_Processor && null !== $processor->get_last_error() ? null : $tokens;
	}

	private static function snapshot( \WP_HTML_Tag_Processor $processor ): array {
		$is_html = $processor instanceof \WP_HTML_Processor;
		self::$is_virtual  = self::$is_virtual ?? \Closure::bind( static fn( $p ) => $p->is_virtual(), null, \WP_HTML_Processor::class );
		self::$compat_mode = self::$compat_mode ?? \Closure::bind( static fn( $p ) => $p->compat_mode, null, \WP_HTML_Tag_Processor::class );

		self::$is_closing  = self::$is_closing ?? \Closure::bind( static fn( $p ) => $p->is_closing_tag, null, \WP_HTML_Tag_Processor::class );

		$token = array(
			'type'         => $processor->get_token_type(),
			'name'         => $processor->get_token_name(),
			'closer'       => $processor->is_tag_closer(),
			'self-closing' => $processor->has_self_closing_flag(),
			'virtual'      => $is_html && ( self::$is_virtual )( $processor ),
			// is_tag_closer() reports </br> as an opening tag, but it takes no attributes.
			'end-syntax'   => (bool) ( self::$is_closing )( $processor ),
			'depth'        => $is_html ? $processor->get_current_depth() : 0,
			'quirks'       => \WP_HTML_Tag_Processor::QUIRKS_MODE === ( self::$compat_mode )( $processor ),
			'text'         => $processor->get_modifiable_text(),
			'attributes'   => array(),
			'class-only'   => false,
		);

		// get_attribute( 'class' ) applies pending class changes, so the names come first.
		$names = $processor->get_attribute_names_with_prefix( '' ) ?? array();
		foreach ( $names as $name ) {
			$token['attributes'][ 'n:' . $name ] = self::normalize_value( $processor->get_attribute( (string) $name ) );
		}
		$class = $token['end-syntax'] ? null : self::normalize_value( $processor->get_attribute( 'class' ) );
		if ( in_array( null, $token['attributes'], true ) ) {
			$token['listing'] = 'attribute-listed-without-value';
		} elseif ( null !== $class && ! isset( $token['attributes']['n:class'] ) ) {
			$token['listing'] = 'attribute-value-without-listing';
		}
		$token['attributes']['n:class'] = $class;
		$token['attributes']            = array_filter( $token['attributes'], static fn( $value ) => null !== $value );
		return $token;
	}

	private static function normalize_value( $value ) {
		return is_string( $value ) ? str_replace( "\0", "\u{FFFD}", $value ) : $value;
	}

	private static function class_names( $value, bool $quirks ): array {
		if ( ! is_string( $value ) ) {
			return array();
		}
		$names = preg_split( '/[ \t\f\r\n]+/', $quirks ? strtolower( $value ) : $value, -1, PREG_SPLIT_NO_EMPTY );
		$names = array_values( array_unique( $names ) );
		sort( $names, SORT_STRING );
		return $names;
	}

	/**
	 * Names the first part of a token that differs from the model.
	 */
	private static function difference( array $expected, array $actual ): ?array {
		foreach ( array( 'type', 'name', 'closer', 'virtual', 'depth', 'self-closing', 'text' ) as $field ) {
			if ( $expected[ $field ] !== $actual[ $field ] ) {
				return array( $field, $expected[ $field ], $actual[ $field ] );
			}
		}

		if ( self::$check_listing && isset( $actual['listing'] ) ) {
			return array( $actual['listing'], $expected['attributes'], $actual['attributes'] );
		}

		$want = $expected['attributes'];
		$have = $actual['attributes'];
		if ( $expected['class-only'] ) {
			$want_classes = self::class_names( $want['n:class'] ?? null, $expected['quirks'] );
			$have_classes = self::class_names( $have['n:class'] ?? null, $expected['quirks'] );
			if ( $want_classes !== $have_classes ) {
				foreach ( array_merge( array_diff( $want_classes, $have_classes ), array_diff( $have_classes, $want_classes ) ) as $class ) {
					if ( 1 === preg_match( '/^(?:0|[1-9][0-9]*)$/D', $class ) ) {
						return array( 'integer-class-name', $want_classes, $have_classes );
					}
				}
				return array( 'class-names', $want_classes, $have_classes );
			}
			unset( $want['n:class'], $have['n:class'] );
		}
		$different = array_filter( array_keys( $want + $have ), static fn( $key ) => ( $want[ $key ] ?? null ) !== ( $have[ $key ] ?? null ) );
		foreach ( $different as $key ) {
			if ( 1 === preg_match( '/^n:(?:0|[1-9][0-9]*)$/D', $key ) ) {
				return array( 'integer-attribute-name', $want, $have );
			}
		}
		if ( ! empty( array_diff_key( $want, $have ) ) ) {
			return array( 'attribute-missing', $want, $have );
		}
		if ( ! empty( array_diff_key( $have, $want ) ) ) {
			return array( 'attribute-added', $want, $have );
		}
		foreach ( $want as $name => $value ) {
			if ( $value !== $have[ $name ] ) {
				return array( 'attribute-value', $value, $have[ $name ] );
			}
		}
		return null;
	}

	private static function failure( string $check, string $field, $expected = null, $actual = null, ?array $op = null ): array {
		return array(
			'check'     => $check,
			'field'     => $field,
			'operation' => $op,
			'expected'  => $expected,
			'actual'    => $actual,
		);
	}

	/**
	 * Runs one sequence and returns the first disagreement with the model.
	 */
	private static function run( string $engine, string $html, array $model, array $ops, string $variant, string $mode, string $fragment_context ): ?array {
		$errors = array();
		set_error_handler(
			static function ( int $errno, string $message ) use ( &$errors ): bool {
				$errors[] = Signature::normalize_message_for_finding( $message );
				return true;
			}
		);
		try {
			$failure = self::run_operations( $engine, $html, $model, $ops, $variant, $mode, $fragment_context );
		} catch ( \Throwable $e ) {
			$failure = self::failure( 'throwable', get_class( $e ), null, $e->getMessage() );
		} finally {
			restore_error_handler();
		}
		return $failure ?? ( empty( $errors ) ? null : self::failure( 'php-error', $errors[0] ) );
	}

	private static function run_operations( string $engine, string $html, array $model, array $ops, string $variant, string $mode, string $fragment_context ): ?array {
		$processor = self::create( $engine, $html, $mode, $fragment_context );
		$count     = count( $model );
		$at        = -1;
		$marks     = array();

		foreach ( $ops as $op ) {
			$on_token = $at >= 0 && $at < $count;
			$editable = $on_token && '#tag' === $model[ $at ]['type'] && ! $model[ $at ]['closer'] && ! $model[ $at ]['end-syntax'] && ! $model[ $at ]['virtual'];
			$expected = null;
			$returned = null;

			switch ( $op[0] ) {
				case 'next-tag':
				case 'next-token':
					for ( $steps = $op[1]; $steps > 0 && $at < $count; ) {
						++$at;
						$moved = $processor->next_token();
						if ( $moved !== ( $at < $count ) ) {
							return self::failure( 'move', $moved ? 'extra-token' : 'ended-early', $at < $count, $moved, $op );
						}
						if (
							'next-token' === $op[0] ||
							( $moved && '#tag' === $model[ $at ]['type'] && ! $model[ $at ]['closer'] && ! $model[ $at ]['virtual'] )
						) {
							--$steps;
						}
					}
					break;

				case 'set':
				case 'remove':
					if ( $at < 0 ) {
						break;
					}
					$name  = self::resolve_name( $op[1], $on_token ? $model[ $at ] : null, $engine );
					$key   = 'n:' . strtolower( $name );
					$value = 'set' === $op[0] ? $op[2] : false;
					if ( 'n:class' === $key && "a\0b" === $value ) {
						// A pending NUL is not the U+FFFD that a class name has once parsed.
						$value = 'a b';
					}
					$valid = 1 === preg_match( '~^[^"\'>&</ =\x00-\x1f]+$~D', $name ) && ! wp_has_noncharacters( $name );
					$returned = 'set' === $op[0] ? $processor->set_attribute( $name, $value ) : $processor->remove_attribute( $name );
					if ( ! $editable || ( 'set' === $op[0] && ! $valid ) ) {
						$expected = false;
						break;
					}
					if ( false === $value ) {
						$returned = null;
						unset( $model[ $at ]['attributes'][ $key ] );
					} else {
						$expected                          = true;
						$model[ $at ]['attributes'][ $key ] = self::normalize_value( $value );
					}
					if ( 'n:class' === $key ) {
						$model[ $at ]['class-only'] = false;
					}
					break;

				case 'add-class':
				case 'remove-class':
					if ( $at < 0 ) {
						break;
					}
					$token = $on_token ? $model[ $at ] : null;
					$names = null === $token ? array() : self::class_names( $token['attributes']['n:class'] ?? null, $token['quirks'] );
					$class = is_int( $op[1] ) ? (string) ( $names[ $op[1] % max( 1, count( $names ) ) ] ?? 'c' ) : $op[1];
					if ( is_int( $op[1] ) && $op[1] > 2 ) {
						// Only quirks mode treats the uppercase name as the same class.
						$class = strtoupper( $class );
					}

					$expected = $editable;
					$returned = 'add-class' === $op[0] ? $processor->add_class( $class ) : $processor->remove_class( $class );
					if ( ! $editable ) {
						break;
					}
					$class = $token['quirks'] ? strtolower( $class ) : $class;
					$names = array_values( array_diff( $names, array( $class ) ) );
					if ( 'add-class' === $op[0] ) {
						$names[] = $class;
					}
					$model[ $at ]['class-only']            = true;
					$model[ $at ]['attributes']['n:class'] = implode( ' ', $names );
					break;

				case 'text':
					if ( ! $on_token || ! self::can_set_text( $model, $at, $engine ) ) {
						break;
					}
					$returned = $processor->set_modifiable_text( $op[1] );
					if ( $returned ) {
						$model[ $at ]['text'] = $op[1];
					}
					$expected = '#text' === $model[ $at ]['type'] ? true : $returned;
					break;

				case 'bookmark':
					if ( $at < 0 ) {
						break;
					}
					$expected = $on_token && ! $model[ $at ]['virtual'];
					$returned = $processor->set_bookmark( $op[1] );
					if ( $expected ) {
						$marks[ 'm:' . $op[1] ] = $at;
					}
					break;

				case 'release':
					$expected = isset( $marks[ 'm:' . $op[1] ] );
					$returned = $processor->release_bookmark( $op[1] );
					unset( $marks[ 'm:' . $op[1] ] );
					break;

				case 'seek':
					if ( isset( $marks[ 'm:' . $op[1] ] ) ) {
						$expected = true;
						$returned = $processor->seek( $op[1] );
						$at       = $marks[ 'm:' . $op[1] ];
					}
					break;

				case 'flush':
					$processor->get_updated_html();
					break;
			}

			if ( null !== $expected && $returned !== $expected ) {
				return self::failure( 'return-value', $op[0], $expected, $returned, $op );
			}
			if ( 'flush' === $variant ) {
				$processor->get_updated_html();
			}
			if ( 'plain' !== $variant && $at >= 0 && $at < $count ) {
				$difference = self::difference( $model[ $at ], self::snapshot( $processor ) );
				if ( null !== $difference ) {
					return self::failure( 'read', $difference[0], $difference[1], $difference[2], $op );
				}
			}
		}

		if ( $at >= 0 && $at < $count ) {
			$difference = self::difference( $model[ $at ], self::snapshot( $processor ) );
			if ( null !== $difference ) {
				return self::failure( 'read', $difference[0], $difference[1], $difference[2] );
			}
		}

		$updated = $processor->get_updated_html();
		if ( $processor->get_updated_html() !== $updated ) {
			return self::failure( 'repeated-update', 'html' );
		}
		$after = self::scan( $engine, $updated, $mode, $fragment_context, $count + 1 );
		if ( null === $after ) {
			return self::failure( 'reparse', 'unsupported-or-longer', $count, null );
		}
		foreach ( $model as $index => $token ) {
			if ( ! isset( $after[ $index ] ) ) {
				break;
			}
			$difference = self::difference( $token, $after[ $index ] );
			if ( null !== $difference ) {
				return self::failure( 'reparse', $difference[0], $difference[1], $difference[2] );
			}
		}
		return count( $after ) === $count ? null : self::failure( 'reparse', 'token-count', $count, count( $after ) );
	}

	/**
	 * @param string|int $name Attribute name, or a position among the token's attributes.
	 */
	private static function resolve_name( $name, ?array $token, string $engine ): string {
		if ( is_int( $name ) ) {
			$names = array_keys( $token['attributes'] ?? array() );
			sort( $names, SORT_STRING );
			$name = empty( $names ) ? 'data-a' : substr( $names[ $name % count( $names ) ], 2 );
		}
		$lower = strtolower( $name );
		if ( in_array( $lower, wp_kses_uri_attributes(), true ) ) {
			// URL attributes pass through esc_url(), which the harness does not load.
			return 'title';
		}
		if ( self::ENGINE_HTML === $engine && in_array( $lower, self::TREE_ATTRIBUTES, true ) ) {
			return 'title';
		}
		return $name;
	}

	/**
	 * Whether replacing the token's text leaves the surrounding tokens alone.
	 */
	private static function can_set_text( array $model, int $at, string $engine ): bool {
		$token = $model[ $at ];
		if ( $token['virtual'] || $token['closer'] ) {
			// TagInvariants checks set_modifiable_text() on closing tags.
			return false;
		}
		if ( '#text' !== $token['type'] ) {
			return '#tag' !== $token['type'] || in_array( $token['name'], self::TEXT_TAGS, true );
		}
		if ( '#text' === ( $model[ $at - 1 ]['type'] ?? null ) || '#text' === ( $model[ $at + 1 ]['type'] ?? null ) ) {
			return false;
		}
		// Whitespace-only text takes other tree construction rules.
		return self::ENGINE_TAG === $engine || '' !== trim( $token['text'], " \t\f\r\n\0" );
	}
}
