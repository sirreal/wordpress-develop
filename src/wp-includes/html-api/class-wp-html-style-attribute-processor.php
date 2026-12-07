<?php
/**
 * HTML API: WP_HTML_Style_Attribute_Processor class
 *
 * @package WordPress
 * @subpackage HTML-API
 * @since 7.3.0
 */

/**
 * Core class used to inspect and modify CSS declarations in an HTML style attribute.
 *
 * The processor operates on the decoded CSS text value of a style attribute:
 * the CSS declaration-list contents of a declaration block, excluding the
 * delimiting braces. It does not parse HTML attribute syntax, decode character
 * references, or operate on raw HTML markup.
 *
 * Values read from {@see WP_HTML_Tag_Processor::get_attribute()} can be passed
 * to the constructor, and values returned by
 * {@see WP_HTML_Style_Attribute_Processor::get_updated_style()} can be passed
 * back to {@see WP_HTML_Tag_Processor::set_attribute()}. A missing (`null`) or
 * boolean (`true`) style attribute gives an empty style.
 *
 * Unlike associative-array based style helpers, this processor preserves the
 * declaration list model of CSS. Multiple declarations with the same property
 * name remain separate entries and can be inspected or changed individually.
 *
 * ## Setting a property
 *
 * To set a property, remove its declarations in one `next_declaration( $name )`
 * loop, then call append_declaration().
 *
 * Example:
 *
 * ```php interactive
 * $styles = new WP_HTML_Style_Attribute_Processor( 'background-image: url(a.png); color: red' );
 * while ( $styles->next_declaration( 'background-image' ) ) {
 *     $styles->remove_declaration();
 * }
 * $styles->append_declaration( 'background-image', WP_CSS_Builder::url( 'https://example.com/b.png' ) );
 * echo $styles->get_updated_style();
 * // Outputs: color: red; background-image: url("https://example.com/b.png");
 * ```
 *
 * The cursor moves forward only. After one `next_declaration( $name )` loop
 * ends, a second one finds nothing. To set several properties, remove all of
 * their declarations in one `next_declaration()` loop that compares
 * get_property_name() with each name, then append each declaration.
 *
 * Example:
 *
 * ```php interactive
 * $values = array(
 *     'color' => 'green',
 *     'width' => '2px',
 * );
 * $styles = new WP_HTML_Style_Attribute_Processor( 'color: red; width: 1px; COLOR: blue; height: 2px' );
 * while ( $styles->next_declaration() ) {
 *     if ( isset( $values[ $styles->get_property_name() ] ) ) {
 *         $styles->remove_declaration();
 *     }
 * }
 * foreach ( $values as $name => $value ) {
 *     $styles->append_declaration( $name, $value );
 * }
 * echo $styles->get_updated_style();
 * // Outputs: height: 2px; color: green; width: 2px;
 * ```
 *
 * The appended declaration is last, so it overrides earlier declarations that
 * set the same thing, shorthands included:
 *
 * - In `background-image: url(a); background: red`, setting `background-image`
 *   to `url(b)` gives `background: red; background-image: url(b);`, which shows
 *   image b.
 * - In `background-color: blue`, setting `background` to `url(c)` gives
 *   `background-color: blue; background: url(c);`. The shorthand resets the
 *   color.
 *
 * set_value() keeps the declaration where it is, so a later shorthand still
 * overrides it.
 *
 * @since 7.3.0
 *
 * @see WP_CSS_Builder
 */
class WP_HTML_Style_Attribute_Processor {
	/**
	 * CSS whitespace characters.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string
	 */
	private const WHITESPACE = " \t\n\r\f";

	/**
	 * Closing characters of the tokens that open a block.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var array<string, string>
	 */
	private const BLOCK_CLOSERS = array(
		WP_CSS_Token_Processor::TOKEN_FUNCTION     => ')',
		WP_CSS_Token_Processor::TOKEN_LEFT_PAREN   => ')',
		WP_CSS_Token_Processor::TOKEN_LEFT_BRACKET => ']',
		WP_CSS_Token_Processor::TOKEN_LEFT_BRACE   => '}',
	);

	/**
	 * Characters of the tokens that close a block.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var array<string, string>
	 */
	private const CLOSING_CHARACTERS = array(
		WP_CSS_Token_Processor::TOKEN_RIGHT_PAREN   => ')',
		WP_CSS_Token_Processor::TOKEN_RIGHT_BRACKET => ']',
		WP_CSS_Token_Processor::TOKEN_RIGHT_BRACE   => '}',
	);

	/**
	 * Decoded style attribute value.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string
	 */
	private $style;

	/**
	 * Parsed declarations, 32 bytes each.
	 *
	 * A declaration is eight byte offsets into the style text, packed as
	 * unsigned 32-bit little-endian integers in this order: name start, name
	 * end, start, after, value start, value end, `!important` start and
	 * `!important` end. The offsets of the second declaration in this style
	 * are:
	 *
	 *     color: red;  width: 1px !important;  top: 0
	 *                  ╰───╯                      name start to name end
	 *                  ╰────────────────────╯     start to after
	 *                         ╰─╯                 value start to value end
	 *                             ╰────────╯      !important start to end
	 *
	 * Both `!important` offsets are 0 when the declaration has no priority.
	 * The offsets fit in 32 bits for a style shorter than 4 GiB.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @see WP_HTML_Style_Attribute_Processor::get_declaration()
	 *
	 * @var string
	 */
	private $declarations = '';

	/**
	 * Number of parsed declarations.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var int
	 */
	private $declaration_count = 0;

	/**
	 * Byte offset of the whitespace token that ends the style, or null when
	 * the last token is of another type.
	 *
	 * In `color: red; ` it is 11. In `content: "a ` the last space is part of
	 * an unterminated string token, so it is null.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var int|null
	 */
	private $trailing_whitespace_start = null;

	/**
	 * Whether the style attribute value has been parsed.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var bool
	 */
	private $parsed = false;

	/**
	 * Index of the current declaration, or -1 before the first declaration.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var int
	 */
	private $current_declaration = -1;

	/**
	 * Whether the current declaration was removed and no new declaration has been selected.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var bool
	 */
	private $current_declaration_removed = false;

	/**
	 * Constructor.
	 *
	 * `true` and `null` give an empty style.
	 *
	 * @since 7.3.0
	 *
	 * @param string|true|null $decoded_css_text Decoded CSS text value from a style attribute.
	 */
	public function __construct( $decoded_css_text ) {
		if ( true === $decoded_css_text || null === $decoded_css_text ) {
			$decoded_css_text = '';
		}

		if ( ! is_string( $decoded_css_text ) ) {
			throw new TypeError( __METHOD__ . '(): Argument #1 ($decoded_css_text) must be of type string|true|null' );
		}

		$this->style = $decoded_css_text;
	}

	/**
	 * Moves to the next declaration in the style attribute value.
	 *
	 * When a property name is provided, normal CSS properties are matched
	 * ASCII-case-insensitively while custom properties are matched exactly.
	 *
	 * @since 7.3.0
	 *
	 * @param string|null $property_name Optional declaration property name to match.
	 * @return bool Whether a matching declaration was found.
	 */
	public function next_declaration( ?string $property_name = null ): bool {
		$this->ensure_parsed();

		for ( $i = $this->current_declaration + 1; $i < $this->declaration_count; $i++ ) {
			if (
				null === $property_name ||
				$this->matches_property_name( $this->get_declaration_name( $i ), $property_name )
			) {
				$this->current_declaration         = $i;
				$this->current_declaration_removed = false;
				return true;
			}
		}

		$this->current_declaration         = $this->declaration_count;
		$this->current_declaration_removed = false;
		return false;
	}

	/**
	 * Gets the current declaration's property name.
	 *
	 * @since 7.3.0
	 *
	 * @return string|null Property name, or null when not on a declaration.
	 */
	public function get_property_name(): ?string {
		$declaration = $this->get_current_declaration();
		return null === $declaration ? null : $declaration['name'];
	}

	/**
	 * Indicates whether the current declaration has an !important priority.
	 *
	 * @since 7.3.0
	 *
	 * @return bool|null Whether the current declaration has an !important priority,
	 *                   or null when not on a declaration.
	 */
	public function is_important(): ?bool {
		$declaration = $this->get_current_declaration();
		return null === $declaration ? null : $declaration['important'];
	}

	/**
	 * Gets the current declaration's value as CSS tokens, one at a time.
	 *
	 * The generator yields the declaration value only. Leading and trailing
	 * whitespace and comments and the `!important` priority are excluded;
	 * whitespace and comments between value tokens are included. It yields
	 * nothing when the declaration has no value tokens, as in `color:;`.
	 *
	 *     color:  red  blue !important;
	 *             ╰───┬───╯
	 *     The value tokens are `red`, a whitespace token and `blue`.
	 *
	 * The generator reads the style text and the value's byte range as they
	 * are when this method is called, and token offsets index that text: the
	 * text {@see WP_HTML_Style_Attribute_Processor::get_updated_style()}
	 * returns at the call. A change made after the call does not change the
	 * tokens the generator yields. To read the value after a change, call
	 * this method again.
	 *
	 * Each token is created when the generator reaches it, so reading a value
	 * one token at a time keeps one token in memory. To read the tokens more
	 * than once, collect them with `iterator_to_array()`.
	 *
	 * Example:
	 *
	 * ```php interactive
	 * $styles = new WP_HTML_Style_Attribute_Processor( 'margin: 1px  2px !important' );
	 * $styles->next_declaration();
	 * foreach ( $styles->get_value_tokens() as $token ) {
	 *     echo $token->get_type() . ' at byte ' . $token->get_start() . "\n";
	 * }
	 * // Outputs:
	 * // dimension-token at byte 8
	 * // whitespace-token at byte 11
	 * // dimension-token at byte 13
	 * ```
	 *
	 * @since 7.3.0
	 *
	 * @return Generator<int, WP_CSS_Token, mixed, void>|null Value tokens, or null when not on a declaration.
	 */
	public function get_value_tokens(): ?Generator {
		$declaration = $this->get_current_declaration();
		if ( null === $declaration ) {
			return null;
		}

		return self::generate_tokens( $this->style, $declaration['value_start'], $declaration['value_end'] - $declaration['value_start'] );
	}

	/**
	 * Gets the current declaration's value as serialize_declaration() writes it.
	 *
	 * The value is written from the tokens get_value_tokens() yields:
	 * comments are dropped, each whitespace run becomes one space, and blocks
	 * left open at the end of the style are closed. The `!important`
	 * priority is not part of the value; is_important() reports it. The
	 * value is an empty string when the declaration has no value tokens, as
	 * in `color:;`.
	 *
	 * Example:
	 *
	 * ```php interactive
	 * $styles = new WP_HTML_Style_Attribute_Processor( 'margin: 1px  2px !important; width: calc(1px + (2px' );
	 * while ( $styles->next_declaration() ) {
	 *     echo $styles->get_value() . "\n";
	 * }
	 * // Outputs:
	 * // 1px 2px
	 * // calc(1px + (2px))
	 * ```
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token_Serializer::serialize()
	 *
	 * @return string|null Value text, or null when not on a declaration.
	 */
	public function get_value(): ?string {
		$tokens = $this->get_value_tokens();
		if ( null === $tokens ) {
			return null;
		}

		return WP_CSS_Token_Serializer::serialize( $tokens );
	}

	/**
	 * Serializes the current declaration.
	 *
	 * The property name is escaped as an identifier, and the value is written
	 * from its tokens: comments are dropped, each whitespace run becomes one
	 * space, and blocks left open at the end of the style are closed. The
	 * result is `name: value;` or `name: value !important;`, as in CSSOM, and
	 * CSS reads it as the same declaration.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token_Serializer::serialize()
	 *
	 * @return string|null Declaration text, or null when not on a declaration.
	 */
	public function serialize_declaration(): ?string {
		$declaration = $this->get_current_declaration();
		if ( null === $declaration ) {
			return null;
		}

		return $this->format_declaration(
			WP_CSS_Token_Serializer::escape_ident( $declaration['name'] ),
			WP_CSS_Token_Serializer::serialize( $this->get_value_tokens() ),
			$declaration['important']
		);
	}

	/**
	 * Sets the value of the current declaration.
	 *
	 * The declaration is written as serialize_declaration() writes it: the
	 * name is escaped as an identifier and the value is written from its
	 * tokens.
	 *
	 * @since 7.3.0
	 *
	 * @param string    $value     CSS declaration value, without the property name.
	 * @param bool|null $important Optional. Whether the declaration should be important.
	 *                             Defaults to preserving the current priority.
	 * @return bool Whether the current declaration was updated.
	 */
	public function set_value( string $value, ?bool $important = null ): bool {
		$declaration = $this->get_current_declaration();
		if ( null === $declaration ) {
			return false;
		}

		if ( ! $this->is_valid_declaration_value( $value ) ) {
			return false;
		}

		$is_important = null === $important ? $declaration['important'] : $important;
		$text         = $this->format_declaration( WP_CSS_Token_Serializer::escape_ident( $declaration['name'] ), $this->serialize_value( $value ), $is_important );
		$parsed_value = $this->get_parsed_declaration_value( $text );
		if ( null === $parsed_value ) {
			return false;
		}

		$updated = $this->verify_current_declaration_replacement(
			$declaration,
			$declaration['start'],
			$declaration['after'] - $declaration['start'],
			$text,
			$is_important,
			$parsed_value
		);
		if ( null === $updated ) {
			return false;
		}

		$this->apply_update( $updated, $this->current_declaration );

		return true;
	}

	/**
	 * Sets the !important priority of the current declaration.
	 *
	 * @since 7.3.0
	 *
	 * @param bool $important Whether the declaration should be important.
	 * @return bool Whether the current declaration priority is set as requested.
	 */
	public function set_important( bool $important ): bool {
		$declaration = $this->get_current_declaration();
		if ( null === $declaration ) {
			return false;
		}

		if ( $important === $declaration['important'] ) {
			return true;
		}

		if ( $important ) {
			if ( $declaration['value_start'] >= $declaration['value_end'] ) {
				return false;
			}

			$insert_text = ' !important';
			$updated     = $this->verify_current_declaration_replacement(
				$declaration,
				$declaration['value_end'],
				0,
				$insert_text,
				true
			);
			if ( null === $updated ) {
				$eof_repair    = strlen( $this->style ) === $declaration['after']
					? $this->get_eof_repair( $declaration['after'] )
					: null;
				$current_value = substr( $this->style, $declaration['value_start'], $declaration['after'] - $declaration['value_start'] );

				if ( null === $eof_repair || '' === $eof_repair ) {
					return false;
				}

				$updated = $this->verify_current_declaration_replacement(
					$declaration,
					$declaration['after'],
					0,
					$eof_repair . $insert_text,
					true,
					trim( $current_value . $eof_repair, self::WHITESPACE )
				);
			}
		} else {
			if ( null === $declaration['important_start'] || null === $declaration['important_end'] ) {
				return false;
			}

			$updated = $this->verify_current_declaration_replacement(
				$declaration,
				$declaration['important_start'],
				$declaration['important_end'] - $declaration['important_start'],
				'',
				false
			);
		}

		if ( null === $updated ) {
			return false;
		}

		$this->apply_update( $updated, $this->current_declaration );

		return true;
	}

	/**
	 * Removes the current declaration from the style attribute value.
	 *
	 * Only the current declaration is removed. Other declarations with the same
	 * property name remain in place.
	 *
	 * Each call parses the whole style text again, so removing most of the
	 * declarations of a long style one at a time is slow. To keep some
	 * declarations, join the {@see WP_HTML_Style_Attribute_Processor::serialize_declaration()}
	 * output of the ones to keep instead.
	 *
	 * @since 7.3.0
	 *
	 * @return bool Whether the current declaration was removed.
	 */
	public function remove_declaration(): bool {
		$declaration = $this->get_current_declaration();
		if ( null === $declaration ) {
			return false;
		}

		$remove_start = $this->get_offset_before_preceding_whitespace( $declaration['start'] );
		$remove_end   = $this->get_offset_after_following_whitespace( $declaration['after'] );
		$replacement  = ( $remove_start > 0 && $remove_end < strlen( $this->style ) ) ? ' ' : '';

		$updated = $this->verify_declaration_removal( $this->current_declaration, $remove_start, $remove_end - $remove_start, $replacement );
		if ( null === $updated ) {
			return false;
		}

		$this->apply_update( $updated, $this->current_declaration - 1, true );

		return true;
	}

	/**
	 * Appends a declaration to the style attribute value.
	 *
	 * Appending does not remove or replace existing declarations with the same
	 * property name. The declaration is written as serialize_declaration()
	 * writes it: the name is escaped as an identifier and the value is
	 * written from its tokens.
	 *
	 * @since 7.3.0
	 *
	 * @param string $property_name CSS property name.
	 * @param string $value         CSS declaration value, without the property name.
	 * @param bool   $important     Optional. Whether the declaration should be important. Default false.
	 * @return bool Whether the declaration was appended.
	 */
	public function append_declaration( string $property_name, string $value, bool $important = false ): bool {
		if (
			'' === trim( $value, self::WHITESPACE ) ||
			! $this->is_valid_property_name( $property_name ) ||
			! $this->is_valid_declaration_value( $value )
		) {
			return false;
		}

		$this->ensure_parsed();

		$old_declaration_count = $this->declaration_count;
		$insert_at             = $this->get_append_offset();
		$eof_repair            = $this->get_eof_repair( $insert_at );
		if ( null === $eof_repair ) {
			return false;
		}

		$separator        = $this->get_append_separator( $insert_at );
		$name             = $this->is_custom_property_name( $property_name ) ? $property_name : strtolower( $property_name );
		$declaration_text = $this->format_declaration( WP_CSS_Token_Serializer::escape_ident( $name ), $this->serialize_value( $value ), $important );
		$parsed_value     = $this->get_parsed_declaration_value( $declaration_text );
		if ( null === $parsed_value ) {
			return false;
		}

		$updated = $this->verify_append( $insert_at, $eof_repair, $separator, $declaration_text, $old_declaration_count, $name, $parsed_value, $important );
		if ( null === $updated ) {
			return false;
		}

		$append_after_exhausted_cursor = $this->current_declaration >= $old_declaration_count;
		$current_after_append          = $append_after_exhausted_cursor
			? $old_declaration_count - 1
			: $this->current_declaration;

		$this->apply_update(
			$updated,
			$current_after_append,
			$this->current_declaration_removed || $append_after_exhausted_cursor
		);

		return true;
	}

	/**
	 * Returns the updated decoded CSS text value for the style attribute.
	 *
	 * @since 7.3.0
	 *
	 * @return string Updated decoded CSS text value for the style attribute.
	 */
	public function get_updated_style(): string {
		return $this->style;
	}

	/**
	 * Parses the declarations of the style attribute value in one pass over its tokens.
	 *
	 * The pass keeps no tokens. For each declaration it records byte offsets,
	 * and it records where a whitespace token that ends the style starts.
	 *
	 * - `$state` is the part of the declaration list that the token is in:
	 *   `list` between declarations, `at-rule` in an at-rule, `name` after a
	 *   property name, `value` after the colon of a declaration, and `skip` in
	 *   text that is not a declaration.
	 * - `$closers` is a stack of the closing characters of the open blocks,
	 *   innermost last, one byte per block. `$depth` is its height; bytes at
	 *   `$depth` and after are not used.
	 *
	 * A token that opens a block pushes its closing character. A closing token
	 * pops only when it matches the innermost block. Otherwise it is part of
	 * that block, as CSS Syntax reads it:
	 *
	 *     --x: ( [ ) ] );
	 *          │ │ │ │ ╰─ matches ")": closers ""
	 *          │ │ │ ╰─── matches "]": closers ")"
	 *          │ │ ╰───── does not match "]": closers ")]"
	 *          │ ╰─────── push "]": closers ")]"
	 *          ╰───────── push ")": closers ")"
	 *
	 * Only a semicolon at depth 0 ends a declaration. In a value, a closing
	 * token that does not match makes CSS drop the declaration, as does a bad
	 * string, a bad URL or a `!` at depth 0 that does not start the priority.
	 *
	 * The priority is a `!` delim and an `important` ident, the last two
	 * tokens of the value at depth 0. An `important` ident right after a `!`
	 * at depth 0 sets `$important_start`, `$important_end` and
	 * `$important_value_end`, where the value ends without the priority. Any
	 * later token at depth 0 clears them:
	 *
	 *     a: b (c) ! important;
	 *             ││          ╰─ $important_end
	 *             │╰──────────── $important_start
	 *             ╰───────────── $important_value_end
	 *
	 * @since 7.3.0
	 * @ignore
	 */
	private function parse(): void {
		$this->declarations              = '';
		$this->declaration_count         = 0;
		$this->trailing_whitespace_start = null;

		$processor = WP_CSS_Token_Processor::create( $this->style );
		$state     = 'list';
		$closers   = '';
		$depth     = 0;
		$type      = null;
		$start     = 0;
		$end       = 0;

		$ends_at_block_end   = false;
		$is_custom           = false;
		$name_start          = 0;
		$name_end            = 0;
		$colon_end           = 0;
		$value_start         = 0;
		$value_end           = null;
		$is_valid            = true;
		$has_block           = false;
		$other_count         = 0;
		$bang_count          = 0;
		$bang_start          = null;
		$bang_value_end      = null;
		$important_start     = null;
		$important_end       = null;
		$important_value_end = null;

		do {
			$has_token = $processor->next_token();
			$ends      = ! $has_token;

			if ( $has_token ) {
				$type       = $processor->get_token_type();
				$start      = $processor->get_token_start();
				$end        = $start + $processor->get_token_length();
				$is_ignored = WP_CSS_Token_Processor::TOKEN_WHITESPACE === $type || WP_CSS_Token_Processor::TOKEN_COMMENT === $type;

				if ( 'list' === $state ) {
					if ( $is_ignored || WP_CSS_Token_Processor::TOKEN_SEMICOLON === $type ) {
						continue;
					}

					if ( WP_CSS_Token_Processor::TOKEN_AT_KEYWORD === $type ) {
						$state             = 'at-rule';
						$ends_at_block_end = false;
						continue;
					}

					// A declaration starts with its name.
					$state = 'skip';
					if ( WP_CSS_Token_Processor::TOKEN_IDENT === $type ) {
						$state           = 'name';
						$is_custom       = $this->is_custom_property_name( (string) $processor->get_token()->get_value() );
						$name_start      = $start;
						$name_end        = $end;
						$value_end       = null;
						$is_valid        = true;
						$has_block       = false;
						$other_count     = 0;
						$bang_count      = 0;
						$bang_start      = null;
						$important_start = null;
						$important_end   = null;
					}
				} elseif ( 0 === $depth && WP_CSS_Token_Processor::TOKEN_SEMICOLON === $type ) {
					$ends = true;
				} elseif ( ! $is_ignored ) {
					if ( 'name' === $state ) {
						$state     = WP_CSS_Token_Processor::TOKEN_COLON === $type ? 'value' : 'skip';
						$colon_end = $end;
					} elseif ( 'value' === $state ) {
						if ( null === $value_end ) {
							$value_start = $start;
						}

						if ( 0 === $depth ) {
							if ( WP_CSS_Token_Processor::TOKEN_LEFT_BRACE === $type ) {
								$has_block = true;
							} else {
								++$other_count;
							}

							$important_start = null;
							$important_end   = null;
							if ( null !== $bang_start && WP_CSS_Token_Processor::TOKEN_IDENT === $type && $this->is_important_keyword( $processor ) ) {
								$important_start     = $bang_start;
								$important_end       = $end;
								$important_value_end = $bang_value_end;
							}

							$bang_start = null;
							if ( WP_CSS_Token_Processor::TOKEN_DELIM === $type && '!' === $this->style[ $start ] ) {
								$bang_start     = $start;
								$bang_value_end = $value_end;
								++$bang_count;
							}
						}

						if (
							WP_CSS_Token_Processor::TOKEN_BAD_STRING === $type ||
							WP_CSS_Token_Processor::TOKEN_BAD_URL === $type
						) {
							$is_valid = false;
						}

						$value_end = $end;
					} elseif ( 'at-rule' === $state && 0 === $depth && WP_CSS_Token_Processor::TOKEN_LEFT_BRACE === $type ) {
						// An at-rule ends at a semicolon or after its `{}` block.
						$ends_at_block_end = true;
					}
				}

				if ( isset( self::BLOCK_CLOSERS[ $type ] ) ) {
					$closers[ $depth ] = self::BLOCK_CLOSERS[ $type ];
					++$depth;
				} elseif ( isset( self::CLOSING_CHARACTERS[ $type ] ) ) {
					if ( $depth > 0 && self::CLOSING_CHARACTERS[ $type ] === $closers[ $depth - 1 ] ) {
						--$depth;
						if ( 0 === $depth && 'at-rule' === $state && $ends_at_block_end ) {
							$state = 'list';
						}
					} elseif ( 'value' === $state ) {
						$is_valid = false;
					}
				}
			}

			// A semicolon at depth 0 or the end of the style ends a declaration or an at-rule.
			if ( $ends ) {
				if ( 'value' === $state ) {
					if ( null !== $important_start ) {
						$value_end    = $important_value_end;
						$other_count -= 2;
						--$bang_count;
					}

					if ( null === $value_end ) {
						$value_start = $colon_end;
						$value_end   = $colon_end;
					}

					/*
					 * CSS drops the declaration for a `!` outside the priority and,
					 * except in a custom property, for a `{}` block that is not the
					 * whole value.
					 */
					if ( $is_valid && 0 === $bang_count && ( ! $has_block || 0 === $other_count || $is_custom ) ) {
						$this->add_declaration( $name_start, $name_end, $end, $value_start, $value_end, $important_start, $important_end );
					}
				}

				$state = 'list';
			}
		} while ( $has_token );

		if ( WP_CSS_Token_Processor::TOKEN_WHITESPACE === $type ) {
			$this->trailing_whitespace_start = $start;
		}

		$this->parsed = true;
	}

	/**
	 * Lazily parses the style attribute value when declaration access needs it.
	 *
	 * @since 7.3.0
	 * @ignore
	 */
	private function ensure_parsed(): void {
		if ( $this->parsed ) {
			return;
		}

		$this->parse();
	}

	/**
	 * Checks whether the processor's current ident token is `important`, ASCII case-insensitively.
	 *
	 * @since 7.3.0
	 * @access private
	 * @ignore
	 *
	 * @param WP_CSS_Token_Processor $processor Processor on an ident token.
	 * @return bool Whether the ident is `important`.
	 */
	private function is_important_keyword( WP_CSS_Token_Processor $processor ): bool {
		$length = $processor->get_token_length();
		if ( $length < 9 ) {
			return false;
		}

		$text = substr( $this->style, $processor->get_token_start(), $length );

		// Without an escape, the value is `important` only when the text is.
		if ( false === strpos( $text, '\\' ) ) {
			return 0 === strcasecmp( 'important', $text );
		}

		return 0 === strcasecmp( 'important', (string) $processor->get_token()->get_value() );
	}

	/**
	 * Adds a parsed declaration.
	 *
	 * @since 7.3.0
	 * @access private
	 * @ignore
	 *
	 * @param int      $name_start      Byte offset of the property name, where the declaration starts.
	 * @param int      $name_end        Byte offset after the property name.
	 * @param int      $after           Byte offset after the declaration and its semicolon.
	 * @param int      $value_start     Byte offset of the value.
	 * @param int      $value_end       Byte offset after the value.
	 * @param int|null $important_start Byte offset of the `!` of the priority, or null.
	 * @param int|null $important_end   Byte offset after the priority, or null.
	 */
	private function add_declaration( int $name_start, int $name_end, int $after, int $value_start, int $value_end, ?int $important_start, ?int $important_end ): void {
		$this->declarations .= pack( 'V8', $name_start, $name_end, $name_start, $after, $value_start, $value_end, $important_start ?? 0, $important_end ?? 0 );
		++$this->declaration_count;
	}

	/**
	 * Gets a parsed declaration.
	 *
	 * @since 7.3.0
	 * @access private
	 * @ignore
	 *
	 * @param int $index Declaration index.
	 * @return array{name:string, start:int, after:int, value_start:int, value_end:int, important:bool, important_start:int|null, important_end:int|null}|null
	 *         Declaration, or null when there is no declaration at the index.
	 */
	private function get_declaration( int $index ): ?array {
		if ( $index < 0 || $index >= $this->declaration_count ) {
			return null;
		}

		$offsets   = unpack( 'V8', $this->declarations, $index * 32 );
		$important = $offsets[8] > $offsets[7];

		return array(
			'name'            => $this->decode_property_name( $offsets[1], $offsets[2] ),
			'start'           => $offsets[3],
			'after'           => $offsets[4],
			'value_start'     => $offsets[5],
			'value_end'       => $offsets[6],
			'important'       => $important,
			'important_start' => $important ? $offsets[7] : null,
			'important_end'   => $important ? $offsets[8] : null,
		);
	}

	/**
	 * Gets the property name of a parsed declaration.
	 *
	 * @since 7.3.0
	 * @access private
	 * @ignore
	 *
	 * @param int $index Declaration index, which must exist.
	 * @return string Property name, lowercased unless it is a custom property.
	 */
	private function get_declaration_name( int $index ): string {
		$offsets = unpack( 'V2', $this->declarations, $index * 32 );
		return $this->decode_property_name( $offsets[1], $offsets[2] );
	}

	/**
	 * Decodes the property name at a byte range of the style.
	 *
	 * @since 7.3.0
	 * @access private
	 * @ignore
	 *
	 * @param int $start Byte offset of the ident token of the name.
	 * @param int $end   Byte offset after the ident token.
	 * @return string Property name, lowercased unless it is a custom property.
	 */
	private function decode_property_name( int $start, int $end ): string {
		$name = substr( $this->style, $start, $end - $start );

		// An ident of only ASCII letters, digits, `-` and `_` is its own value.
		if ( strlen( $name ) !== strspn( $name, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-_' ) ) {
			$processor = WP_CSS_Token_Processor::create( $this->style )->create_range_processor( $start, $end - $start );
			$processor->next_token();
			$name = (string) $processor->get_token()->get_value();
		}

		return $this->is_custom_property_name( $name ) ? $name : strtolower( $name );
	}

	/**
	 * Checks whether a token is ignored by declaration-list grammar.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param WP_CSS_Token $token Token.
	 * @return bool Whether the token is ignored.
	 */
	private function is_ignored_token( WP_CSS_Token $token ): bool {
		return (
			WP_CSS_Token_Processor::TOKEN_WHITESPACE === $token->get_type() ||
			WP_CSS_Token_Processor::TOKEN_COMMENT === $token->get_type()
		);
	}

	/**
	 * Gets the byte offset before contiguous whitespace ending at an offset.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param int $offset Byte offset.
	 * @return int Offset before preceding whitespace.
	 */
	private function get_offset_before_preceding_whitespace( int $offset ): int {
		while ( $offset > 0 && false !== strpos( self::WHITESPACE, $this->style[ $offset - 1 ] ) ) {
			--$offset;
		}

		return $offset;
	}

	/**
	 * Gets the byte offset after contiguous whitespace beginning at an offset.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param int $offset Byte offset.
	 * @return int Offset after following whitespace.
	 */
	private function get_offset_after_following_whitespace( int $offset ): int {
		$length = strlen( $this->style );

		while ( $offset < $length && false !== strpos( self::WHITESPACE, $this->style[ $offset ] ) ) {
			++$offset;
		}

		return $offset;
	}

	/**
	 * Gets the current declaration metadata.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @return array{name:string, start:int, after:int, value_start:int, value_end:int, important:bool, important_start:int|null, important_end:int|null}|null
	 */
	private function get_current_declaration(): ?array {
		if ( $this->current_declaration_removed ) {
			return null;
		}

		return $this->get_declaration( $this->current_declaration );
	}

	/**
	 * Yields the tokens of a byte range of a CSS text.
	 *
	 * The text is a parameter, so the generator keeps reading the text it was
	 * given after the processor's style changes.
	 *
	 * @since 7.3.0
	 * @access private
	 * @ignore
	 *
	 * @param string $css    CSS text.
	 * @param int    $start  Byte offset of the first token.
	 * @param int    $length Byte length of the range.
	 * @return Generator<int, WP_CSS_Token, mixed, void> Tokens of the range.
	 */
	private static function generate_tokens( string $css, int $start, int $length ): Generator {
		if ( 0 === $length ) {
			return;
		}

		$processor = WP_CSS_Token_Processor::create( $css )->create_range_processor( $start, $length );
		while ( $processor->next_token() ) {
			yield $processor->get_token();
		}
	}

	/**
	 * Parses the style with a replacement and checks that it preserves the current declaration's structure.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param array{name:string, start:int, after:int, value_start:int, value_end:int, important:bool, important_start:int|null, important_end:int|null} $declaration        Current declaration metadata.
	 * @param int                                                                                                                                        $start              Byte offset at which to start the replacement.
	 * @param int                                                                                                                                        $length             Number of bytes to replace.
	 * @param string                                                                                                                                     $text               Replacement text.
	 * @param bool                                                                                                                                       $expected_important Expected important flag after replacement.
	 * @param string|null                                                                                                                                $expected_value     Optional expected value source after replacement.
	 * @return self|null Parsed processor for the replaced style, or null when the replacement is not safe.
	 */
	private function verify_current_declaration_replacement( array $declaration, int $start, int $length, string $text, bool $expected_important, ?string $expected_value = null ): ?self {
		$candidate_style = substr( $this->style, 0, $start ) . $text . substr( $this->style, $start + $length );
		$candidate       = new self( $candidate_style );
		$candidate->ensure_parsed();

		$updated_declaration = $candidate->get_declaration( $this->current_declaration );
		if ( $candidate->declaration_count !== $this->declaration_count || null === $updated_declaration ) {
			return null;
		}

		if (
			$updated_declaration['name'] !== $declaration['name'] ||
			$updated_declaration['important'] !== $expected_important
		) {
			return null;
		}

		$old_value = trim(
			substr( $this->style, $declaration['value_start'], $declaration['value_end'] - $declaration['value_start'] ),
			self::WHITESPACE
		);
		$new_value = trim(
			substr( $candidate_style, $updated_declaration['value_start'], $updated_declaration['value_end'] - $updated_declaration['value_start'] ),
			self::WHITESPACE
		);

		$is_safe = null === $expected_value ? $old_value === $new_value : $expected_value === $new_value;

		return $is_safe ? $candidate : null;
	}

	/**
	 * Parses the style with a declaration removed and checks that the remaining structure is preserved.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param int    $removed_declaration Removed declaration index.
	 * @param int    $start               Byte offset at which to start the replacement.
	 * @param int    $length              Number of bytes to replace.
	 * @param string $text                Replacement text.
	 * @return self|null Parsed processor for the style without the declaration, or null when the removal is not safe.
	 */
	private function verify_declaration_removal( int $removed_declaration, int $start, int $length, string $text ): ?self {
		$candidate_style = substr( $this->style, 0, $start ) . $text . substr( $this->style, $start + $length );
		$candidate       = new self( $candidate_style );
		$candidate->ensure_parsed();

		if ( $candidate->declaration_count !== $this->declaration_count - 1 ) {
			return null;
		}

		$candidate_index = 0;
		for ( $index = 0; $index < $this->declaration_count; $index++ ) {
			if ( $removed_declaration === $index ) {
				continue;
			}

			$declaration           = $this->get_declaration( $index );
			$candidate_declaration = $candidate->get_declaration( $candidate_index );
			if ( null === $declaration || null === $candidate_declaration ) {
				return null;
			}

			$value           = trim(
				substr( $this->style, $declaration['value_start'], $declaration['value_end'] - $declaration['value_start'] ),
				self::WHITESPACE
			);
			$candidate_value = trim(
				substr( $candidate_style, $candidate_declaration['value_start'], $candidate_declaration['value_end'] - $candidate_declaration['value_start'] ),
				self::WHITESPACE
			);

			if (
				$candidate_declaration['name'] !== $declaration['name'] ||
				$candidate_declaration['important'] !== $declaration['important'] ||
				$candidate_value !== $value
			) {
				return null;
			}

			++$candidate_index;
		}

		return $candidate;
	}

	/**
	 * Gets the parsed value source from a serialized declaration.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $declaration_text Serialized declaration text.
	 * @return string|null Parsed declaration value, or null if parsing failed.
	 */
	private function get_parsed_declaration_value( string $declaration_text ): ?string {
		$processor = new self( $declaration_text );
		$processor->ensure_parsed();

		$declaration = $processor->get_declaration( 0 );
		if ( 1 !== $processor->declaration_count || null === $declaration ) {
			return null;
		}

		return trim(
			substr( $declaration_text, $declaration['value_start'], $declaration['value_end'] - $declaration['value_start'] ),
			self::WHITESPACE
		);
	}

	/**
	 * Replaces the style text and its parse with those of a verified update.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param self $updated                     Parsed processor for the updated style.
	 * @param int  $current_declaration         Declaration index to keep before the next cursor advance.
	 * @param bool $current_declaration_removed Optional. Whether the current declaration was removed.
	 */
	private function apply_update( self $updated, int $current_declaration, bool $current_declaration_removed = false ): void {
		$this->style                     = $updated->style;
		$this->declarations              = $updated->declarations;
		$this->declaration_count         = $updated->declaration_count;
		$this->trailing_whitespace_start = $updated->trailing_whitespace_start;
		$this->parsed                    = true;

		$this->current_declaration         = $current_declaration;
		$this->current_declaration_removed = $current_declaration_removed;

		if ( $this->current_declaration >= $this->declaration_count ) {
			$this->current_declaration = $this->declaration_count;
		}
	}

	/**
	 * Gets the byte offset at which to append a declaration.
	 *
	 * A whitespace token at the end of the style stays after the appended
	 * declaration, so the separator follows the text before it. Trailing
	 * whitespace inside another token, such as an unterminated string or
	 * an escaped space, is part of that token and stays before the
	 * appended declaration.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @return int Byte offset.
	 */
	private function get_append_offset(): int {
		return $this->trailing_whitespace_start ?? strlen( $this->style );
	}

	/**
	 * Gets the separator to use before an appended declaration.
	 *
	 * Comments and whitespace are CSS parser trivia. They do not determine
	 * whether the existing declaration list needs a semicolon before appending.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param int $insert_at Byte offset at which the declaration will be inserted.
	 * @return string Separator text.
	 */
	private function get_append_separator( int $insert_at ): string {
		$last_type = $this->get_last_top_level_token_type_before( $insert_at );

		if ( null === $last_type ) {
			return $insert_at > 0 ? ' ' : '';
		}

		return WP_CSS_Token_Processor::TOKEN_SEMICOLON === $last_type ? ' ' : '; ';
	}

	/**
	 * Gets the type of the last token at depth 0 before a byte offset, skipping whitespace and comments.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param int $insert_at Byte offset before which to scan.
	 * @return string|null Token type, or null when there is no such token.
	 */
	private function get_last_top_level_token_type_before( int $insert_at ): ?string {
		$processor = WP_CSS_Token_Processor::create( $this->style );
		$closers   = '';
		$depth     = 0;
		$last_type = null;

		while ( $processor->next_token() ) {
			$type = $processor->get_token_type();

			if ( 0 === $depth ) {
				if ( $processor->get_token_start() >= $insert_at ) {
					break;
				}

				if ( WP_CSS_Token_Processor::TOKEN_WHITESPACE !== $type && WP_CSS_Token_Processor::TOKEN_COMMENT !== $type ) {
					$last_type = $type;
				}
			}

			// Blocks nest as in parse().
			if ( isset( self::BLOCK_CLOSERS[ $type ] ) ) {
				$closers[ $depth ] = self::BLOCK_CLOSERS[ $type ];
				++$depth;
			} elseif ( $depth > 0 && isset( self::CLOSING_CHARACTERS[ $type ] ) && self::CLOSING_CHARACTERS[ $type ] === $closers[ $depth - 1 ] ) {
				--$depth;
			}
		}

		return $last_type;
	}

	/**
	 * Gets required closing delimiters before appending at EOF.
	 *
	 * CSS closes unterminated strings, comments, functions and simple blocks at
	 * EOF. Appending must materialize those closers before adding a new
	 * declaration.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param int $insert_at Byte offset at which the declaration will be inserted.
	 * @return string|null Closing delimiters, or null when repair cannot be precise.
	 */
	private function get_eof_repair( int $insert_at ): ?string {
		$processor    = WP_CSS_Token_Processor::create( $this->style );
		$closers      = '';
		$depth        = 0;
		$token_closer = '';

		while ( $processor->next_token() ) {
			$type  = $processor->get_token_type();
			$start = $processor->get_token_start();
			if ( $start >= $insert_at ) {
				break;
			}

			if ( $start + $processor->get_token_length() > $insert_at ) {
				return null;
			}

			switch ( $type ) {
				case WP_CSS_Token_Processor::TOKEN_BAD_STRING:
				case WP_CSS_Token_Processor::TOKEN_BAD_URL:
					return null;

				case WP_CSS_Token_Processor::TOKEN_COMMENT:
					if ( ! $processor->get_token()->is_terminated() ) {
						$token_closer = '*/';
					}
					break;

				case WP_CSS_Token_Processor::TOKEN_STRING:
					if ( ! $processor->get_token()->is_terminated() ) {
						// The string ends with the quote it starts with.
						$token_closer = $this->style[ $start ];
					}
					break;

				case WP_CSS_Token_Processor::TOKEN_URL:
					if ( ! $processor->get_token()->is_terminated() ) {
						$closers[ $depth ] = ')';
						++$depth;
					}
					break;

				default:
					// Blocks nest as in parse().
					if ( isset( self::BLOCK_CLOSERS[ $type ] ) ) {
						$closers[ $depth ] = self::BLOCK_CLOSERS[ $type ];
						++$depth;
					} elseif ( $depth > 0 && isset( self::CLOSING_CHARACTERS[ $type ] ) && self::CLOSING_CHARACTERS[ $type ] === $closers[ $depth - 1 ] ) {
						--$depth;
					}
			}
		}

		return $token_closer . strrev( substr( $closers, 0, $depth ) );
	}

	/**
	 * Parses the style with a declaration appended and checks that it parses as a new declaration.
	 *
	 * Malformed existing declarations can leave the append point inside an
	 * unclosed component value. In that case preserving the original text and
	 * appending a top-level declaration are incompatible.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param int    $insert_at             Byte offset at which the declaration will be inserted.
	 * @param string $eof_repair            EOF repair text.
	 * @param string $separator             Separator text.
	 * @param string $declaration_text      Serialized declaration text.
	 * @param int    $old_declaration_count Number of declarations before appending.
	 * @param string $expected_name          Expected parsed property name.
	 * @param string $expected_value         Expected parsed value source.
	 * @param bool   $expected_important     Expected important flag.
	 * @return self|null Parsed processor for the style with the declaration, or null when it does not parse as a new declaration.
	 */
	private function verify_append( int $insert_at, string $eof_repair, string $separator, string $declaration_text, int $old_declaration_count, string $expected_name, string $expected_value, bool $expected_important ): ?self {
		$expected_start  = $insert_at + strlen( $eof_repair ) + strlen( $separator );
		$expected_after  = $expected_start + strlen( $declaration_text );
		$candidate_style = substr( $this->style, 0, $insert_at ) . $eof_repair . $separator . $declaration_text . substr( $this->style, $insert_at );
		$candidate       = new self( $candidate_style );
		$candidate->ensure_parsed();

		if ( $candidate->declaration_count !== $old_declaration_count + 1 ) {
			return null;
		}

		for ( $index = 0; $index < $candidate->declaration_count; $index++ ) {
			$declaration = $candidate->get_declaration( $index );
			if ( null !== $declaration && $expected_start === $declaration['start'] && $expected_after === $declaration['after'] ) {
				$parsed_value = trim(
					substr( $candidate_style, $declaration['value_start'], $declaration['value_end'] - $declaration['value_start'] ),
					self::WHITESPACE
				);

				$is_parseable = (
					$expected_name === $declaration['name'] &&
					$expected_value === $parsed_value &&
					$expected_important === $declaration['important']
				);

				return $is_parseable ? $candidate : null;
			}
		}

		return null;
	}

	/**
	 * Formats a declaration as `name: value;` or `name: value !important;`.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $property_name CSS property name text.
	 * @param string $value         CSS declaration value text.
	 * @param bool   $important     Whether to append !important.
	 * @return string Declaration text.
	 */
	private function format_declaration( string $property_name, string $value, bool $important ): string {
		return $property_name . ': ' . $value . ( $important ? ' !important' : '' ) . ';';
	}

	/**
	 * Writes a declaration value from its tokens.
	 *
	 * Whitespace and comments before and after the value are removed, and the
	 * rest is written as serialize_declaration() writes a value.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $value CSS declaration value.
	 * @return string Value text.
	 */
	private function serialize_value( string $value ): string {
		$processor = WP_CSS_Token_Processor::create( $value );
		$tokens    = array();
		while ( $processor->next_token() ) {
			$tokens[] = $processor->get_token();
		}

		$start = 0;
		$end   = count( $tokens );
		while ( $start < $end && $this->is_ignored_token( $tokens[ $start ] ) ) {
			++$start;
		}
		while ( $end > $start && $this->is_ignored_token( $tokens[ $end - 1 ] ) ) {
			--$end;
		}

		return WP_CSS_Token_Serializer::serialize( array_slice( $tokens, $start, $end - $start ) );
	}

	/**
	 * Checks whether two property names match.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $actual Property name from a declaration.
	 * @param string $query  Queried property name.
	 * @return bool Whether the property names match.
	 */
	private function matches_property_name( string $actual, string $query ): bool {
		if ( $this->is_custom_property_name( $actual ) || $this->is_custom_property_name( $query ) ) {
			return $actual === $query;
		}

		return 0 === strcasecmp( $actual, $query );
	}

	/**
	 * Checks whether a property name is a custom property.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $property_name Property name.
	 * @return bool Whether this is a custom property name.
	 */
	private function is_custom_property_name( string $property_name ): bool {
		return strlen( $property_name ) >= 2 && '--' === substr( $property_name, 0, 2 );
	}

	/**
	 * Checks whether a CSS property name is syntactically valid.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $property_name CSS property name.
	 * @return bool Whether the property name is valid.
	 */
	private function is_valid_property_name( string $property_name ): bool {
		if (
			'' === $property_name ||
			false !== strpos( $property_name, '\\' ) ||
			'--' === $property_name
		) {
			return false;
		}

		$processor = WP_CSS_Token_Processor::create( $property_name );
		if ( ! $processor->next_token() ) {
			return false;
		}

		if (
			WP_CSS_Token_Processor::TOKEN_IDENT !== $processor->get_token_type() ||
			$processor->get_token_start() !== 0 ||
			$processor->get_token_length() !== strlen( $property_name )
		) {
			return false;
		}

		if ( $processor->next_token() ) {
			return false;
		}

		$sentinel_processor = WP_CSS_Token_Processor::create( $property_name . ': sentinel' );
		if ( ! $sentinel_processor->next_token() ) {
			return false;
		}

		if (
			WP_CSS_Token_Processor::TOKEN_IDENT !== $sentinel_processor->get_token_type() ||
			$sentinel_processor->get_token_start() !== 0 ||
			$sentinel_processor->get_token_length() !== strlen( $property_name )
		) {
			return false;
		}

		return (
			$sentinel_processor->next_token() &&
			WP_CSS_Token_Processor::TOKEN_COLON === $sentinel_processor->get_token_type()
		);
	}

	/**
	 * Checks whether a CSS declaration value is syntactically safe to insert.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $value CSS declaration value.
	 * @return bool Whether the value is valid.
	 */
	private function is_valid_declaration_value( string $value ): bool {
		if ( '' === trim( $value, self::WHITESPACE ) ) {
			return false;
		}

		$sentinel_property = '--wp-style-attribute-processor-sentinel';
		$processor         = WP_CSS_Token_Processor::create( $value . ';' . $sentinel_property . ':1' );

		$stack            = array();
		$top_level_tokens = array();
		$found_sentinel   = false;

		while ( $processor->next_token() ) {
			$type = $processor->get_token_type();

			if ( empty( $stack ) && WP_CSS_Token_Processor::TOKEN_WHITESPACE !== $type && WP_CSS_Token_Processor::TOKEN_COMMENT !== $type ) {
				if ( WP_CSS_Token_Processor::TOKEN_SEMICOLON === $type ) {
					if ( strlen( $value ) !== $processor->get_token_start() ) {
						return false;
					}

					$found_sentinel = true;
					break;
				}

				$top_level_tokens[] = array(
					'type'  => $type,
					'value' => $processor->get_token()->get_value(),
				);
			}

			switch ( $type ) {
				case WP_CSS_Token_Processor::TOKEN_SEMICOLON:
					if ( empty( $stack ) ) {
						return false;
					}
					break;

				case WP_CSS_Token_Processor::TOKEN_BAD_STRING:
				case WP_CSS_Token_Processor::TOKEN_BAD_URL:
					return false;

				case WP_CSS_Token_Processor::TOKEN_FUNCTION:
				case WP_CSS_Token_Processor::TOKEN_LEFT_PAREN:
					$stack[] = WP_CSS_Token_Processor::TOKEN_RIGHT_PAREN;
					break;

				case WP_CSS_Token_Processor::TOKEN_LEFT_BRACKET:
					$stack[] = WP_CSS_Token_Processor::TOKEN_RIGHT_BRACKET;
					break;

				case WP_CSS_Token_Processor::TOKEN_LEFT_BRACE:
					$stack[] = WP_CSS_Token_Processor::TOKEN_RIGHT_BRACE;
					break;

				case WP_CSS_Token_Processor::TOKEN_RIGHT_PAREN:
				case WP_CSS_Token_Processor::TOKEN_RIGHT_BRACKET:
				case WP_CSS_Token_Processor::TOKEN_RIGHT_BRACE:
					if ( empty( $stack ) || array_pop( $stack ) !== $processor->get_token_type() ) {
						return false;
					}
					break;
			}
		}

		if ( ! $found_sentinel || ! empty( $stack ) ) {
			return false;
		}

		if ( empty( $top_level_tokens ) ) {
			return false;
		}

		for ( $i = 1; $i < count( $top_level_tokens ); $i++ ) {
			$token        = $top_level_tokens[ $i ];
			$before_token = $top_level_tokens[ $i - 1 ];

			if (
				WP_CSS_Token_Processor::TOKEN_IDENT === $token['type'] &&
				0 === strcasecmp( 'important', (string) $token['value'] ) &&
				WP_CSS_Token_Processor::TOKEN_DELIM === $before_token['type'] &&
				'!' === $before_token['value']
			) {
				return false;
			}
		}

		return true;
	}
}
