<?php
/**
 * HTML API: WP_HTML_Sanitizer class
 *
 * @package WordPress
 * @subpackage HTML-API
 * @since 7.3.0
 */

/**
 * Filters HTML fragments using the safe mode of the HTML Sanitizer API.
 *
 * @since 7.3.0
 *
 * @link https://html.spec.whatwg.org/multipage/dynamic-markup-insertion.html#html-sanitization
 */
final class WP_HTML_Sanitizer {
	/**
	 * Namespace URIs for the HTML Processor's element namespaces.
	 *
	 * @since 7.3.0
	 * @var string[]
	 */
	private const NAMESPACES = array(
		'html' => WP_HTML_Sanitizer_Policy::HTML_NAMESPACE,
		'math' => WP_HTML_Sanitizer_Policy::MATHML_NAMESPACE,
		'svg'  => WP_HTML_Sanitizer_Policy::SVG_NAMESPACE,
	);

	/**
	 * Namespace URIs for adjusted foreign attributes.
	 *
	 * @since 7.3.0
	 * @var string[]
	 */
	private const ATTRIBUTE_NAMESPACES = array(
		'xlink' => WP_HTML_Sanitizer_Policy::XLINK_NAMESPACE,
		'xml'   => 'http://www.w3.org/XML/1998/namespace',
		'xmlns' => 'http://www.w3.org/2000/xmlns/',
	);

	/**
	 * Sanitizes a UTF-8 HTML fragment for use in an HTML BODY.
	 *
	 * The default preset allows a subset of HTML, SVG and MathML. An array
	 * specifies a complete SanitizerConfig. An empty array permits all elements
	 * and attributes except those removed by the mandatory safety checks.
	 * Custom configurations can allow CSS, custom elements and application data.
	 *
	 * Comments and processing instructions require explicit opt-in. With an
	 * attribute allow list, dataAttributes defaults to false. javascriptURLs
	 * is always disabled. The sanitizer removes navigation attributes whose URL
	 * starts with javascript: even if malformed. On SVG animate, animateTransform
	 * and set elements, it removes attributeName targeting href with any prefix
	 * or none. It removes all unqualified on* attributes to cover browser-specific
	 * and future event handlers.
	 * Parsers without HTML processing instruction support interpret allowed
	 * processing instructions as comments, even when comments are disabled.
	 *
	 * Each call validates the supplied array. Use only known configuration fields,
	 * associative arrays for dictionaries, strings for names and booleans for flags.
	 * Sequences must be PHP lists with consecutive integer keys starting at zero.
	 * Elements with the same namespace and local name count as duplicates even
	 * when their attribute lists differ.
	 *
	 *     WP_HTML_Sanitizer::sanitize( '<p id="one">Hello</p>' );
	 *     // '<p>Hello</p>'
	 *
	 * Use a WP_HTML_Sanitizer_Config to validate the rules once for multiple fragments.
	 *
	 *     $config = new WP_HTML_Sanitizer_Config( array( 'replaceWithChildrenElements' => array( 'p' ) ) );
	 *     WP_HTML_Sanitizer::sanitize( '<p><b>Hello</b></p>', $config ); // '<b>Hello</b>'
	 *     WP_HTML_Sanitizer::sanitize( '<p>World</p>', $config );       // 'World'
	 *
	 * The result requires a standards-compliant HTML parser. Parse it only as a
	 * UTF-8 fragment in an HTML BODY in standards mode. Never insert the result
	 * into foreign content, SELECT, TABLE, an attribute or a raw text element.
	 *
	 * The sanitizer rejects foreign content inside HTML SELECT because older
	 * parsers handle it differently. It removes both `shadowrootmode` and `for`
	 * from HTML templates at the fragment root or under an unwrapped parent.
	 * It also removes `for` from other HTML templates if the configuration permits
	 * `marker` or `start` processing instructions, which can identify patch targets.
	 *
	 * The processor parses NOSCRIPT with scripting disabled. Removing it can
	 * discard more or less content than a scripting-enabled browser would.
	 * The sanitizer rejects retained or unwrapped NOSCRIPT and some misnested
	 * formatting elements. Reparsing cannot detect differences in leading
	 * newlines after leaving foreign content or in how misnested forms are handled.
	 * Discard the fragment on null. An empty string is a successful result.
	 *
	 * Input may nest up to 1024 elements, including those the sanitizer removes.
	 * Browsers can flatten deeply nested trees, so output may nest up to 512
	 * elements. Both limits count the HTML and BODY context elements.
	 *
	 * @since 7.3.0
	 *
	 * @throws InvalidArgumentException When the configuration is invalid.
	 *
	 * @param string                                $html   HTML fragment in UTF-8.
	 * @param string|array|WP_HTML_Sanitizer_Config $config Optional. 'default', a SanitizerConfig array
	 *                                                      or a validated configuration. Default 'default'.
	 * @return string|null Sanitized HTML, or null for invalid UTF-8, incomplete or unsupported
	 *                     input, or a fragment that cannot be serialized reliably.
	 */
	public static function sanitize( string $html, $config = 'default' ): ?string {
		$rules = $config instanceof WP_HTML_Sanitizer_Config ? $config : new WP_HTML_Sanitizer_Config( $config );
		if ( ! $rules->is_initialized() ) {
			throw new InvalidArgumentException( 'The sanitizer configuration is not initialized.' );
		}

		if ( ! wp_is_valid_utf8( $html ) ) {
			return null;
		}

		$processor = WP_HTML_Processor::create_fragment( $html );
		if ( null === $processor ) {
			return null;
		}

		$output       = '';
		$namespaces   = '';
		$stack        = array();
		$output_depth = $processor->get_current_depth();

		while ( $processor->next_token() ) {
			// A null closer suppresses the subtree. An empty closer unwraps the element.
			$suppressed = $stack && null === end( $stack )[2];
			$token_type = $processor->get_token_type();

			// Mistaking foreign CDATA for a comment can change where a removed subtree ends.
			if ( '#comment' === $token_type && 'html' !== $processor->get_namespace() ) {
				$type = $processor->get_comment_type();
				if ( WP_HTML_Tag_Processor::COMMENT_AS_CDATA_LOOKALIKE === $type ||
					( WP_HTML_Tag_Processor::COMMENT_AS_INVALID_HTML === $type && str_starts_with( $processor->get_full_comment_text() ?? '', '[CDATA[' ) )
				) {
					return null;
				}
			}

			if ( $suppressed && '#tag' !== $token_type ) {
				continue;
			}

			switch ( $token_type ) {
				case '#tag':
					break;

				case '#text':
				case '#cdata-section':
					$output .= self::escape( $processor->get_modifiable_text() );
					continue 2;

				case '#comment':
				case '#funky-comment':
					if ( $rules->allows_comments() ) {
						$comment = $processor->get_full_comment_text();
						if ( null === $comment || str_starts_with( $comment, '>' ) || str_starts_with( $comment, '->' )
							|| str_contains( $comment, '-->' ) || str_contains( $comment, '--!>' )
						) {
							return null;
						}
						$output .= "<!--{$comment}-->";
					}
					continue 2;

				case '#processing-instruction':
					if ( $rules->allows_processing_instruction( $processor->get_tag() ) ) {
						$output .= $processor->serialize_token();
					}
					continue 2;

				default:
					continue 2;
			}

			$tag = $processor->get_tag();
			$ns  = $processor->get_namespace();
			if ( $processor->is_tag_closer() ) {
				// The processor can close an ancestor while its descendants are still open.
				$opener = array_pop( $stack );
				if ( null === $opener || $tag !== $opener[0] || $ns !== $opener[1] ) {
					return null;
				}
				if ( $opener[2] ) {
					--$output_depth;
					$output .= $opener[2];
				}
				continue;
			}

			if ( $processor->get_current_depth() > 1024 ) {
				return null;
			}

			$namespace = self::NAMESPACES[ $ns ];
			$in_html   = 'html' === $ns;
			$name      = $in_html ? strtr( $tag, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz' ) : $processor->get_qualified_tag_name();
			$action    = ! $suppressed && WP_HTML_Sanitizer_Policy::allows_element( $name, $namespace )
				? $rules->element_action( $name, $namespace )
				: 'remove';

			// A template's contents belong to a separate document fragment.
			if ( 'remove' === $action || ( 'unwrap' === $action && $in_html && 'template' === $name ) ) {
				if ( $processor->expects_closer() ) {
					$stack[] = array( $tag, $ns, null );
				}
				continue;
			}

			// NOSCRIPT contents depend on whether the recipient enables scripting.
			if ( $in_html && 'noscript' === $name ) {
				return null;
			}

			if ( 'unwrap' === $action ) {
				if ( $processor->expects_closer() ) {
					$stack[] = array( $tag, $ns, '' );
				} elseif ( $in_html ) {
					$output .= self::escape( $processor->get_modifiable_text() );
				}
				continue;
			}

			// Reject excess depth before serializing the rest of the fragment.
			if ( $output_depth >= 512 || ! self::is_serializable_name( $name ) ) {
				return null;
			}

			$parent_kept = $stack && '' !== end( $stack )[2];
			$namespaces .= $ns;
			$output     .= '<' . $name . self::attributes( $processor, $rules, $name, $namespace, $parent_kept ) . '>';

			// HTML parsers discard one leading newline in these elements.
			if ( $in_html && in_array( $name, array( 'pre', 'listing', 'textarea' ), true ) ) {
				$output .= "\n";
			}

			if ( $processor->expects_closer() ) {
				++$output_depth;
				$stack[] = array( $tag, $ns, "</{$name}>" );
			} elseif ( ! $in_html ) {
				$output .= "</{$name}>";
			} elseif ( ! WP_HTML_Processor::is_void( $tag ) ) {
				$text = $processor->get_modifiable_text();
				if ( 'textarea' === $name || 'title' === $name ) {
					$text = self::escape( $text );
				} elseif ( str_contains( $text, '<' ) ) {
					// Raw text cannot escape a potential start or end tag.
					return null;
				}
				$output .= "{$text}</{$name}>";
			}
		}

		if ( null !== $processor->get_last_error() || $processor->paused_at_incomplete_token() || $stack ) {
			return null;
		}

		return self::is_stable( $output, $namespaces ) ? $output : null;
	}

	/**
	 * Checks that reparsing the output preserves its serialization and element namespaces.
	 *
	 * Removing a parent can change its children's namespaces without changing
	 * their markup. The parser can also insert new elements, such as TBODY.
	 *
	 * @since 7.3.0
	 *
	 * @param string $html       Serialized fragment.
	 * @param string $namespaces Sequence of element namespaces.
	 * @return bool Whether the fragment and namespaces are stable.
	 */
	private static function is_stable( string $html, string $namespaces ): bool {
		$processor = WP_HTML_Processor::create_fragment( $html );
		if ( null === $processor ) {
			return false;
		}

		$offset       = 0;
		$seen         = '';
		$open_selects = 0;
		while ( $processor->next_token() ) {
			if ( '#tag' === $processor->get_token_type() ) {
				$ns = $processor->get_namespace();
				if ( 'html' === $ns && 'SELECT' === $processor->get_tag() ) {
					$open_selects += $processor->is_tag_closer() ? -1 : 1;
				} elseif ( $open_selects && 'html' !== $ns ) {
					// Older parsers can treat foreign descendants of SELECT as HTML.
					return false;
				}

				if ( ! $processor->is_tag_closer() ) {
					if ( $processor->get_current_depth() > 512 ) {
						return false;
					}
					$seen .= $ns;
				}
			}

			$token = $processor->serialize_token();
			if ( 0 !== substr_compare( $html, $token, $offset, strlen( $token ) ) ) {
				return false;
			}
			$offset += strlen( $token );
		}

		return null === $processor->get_last_error()
			&& ! $processor->paused_at_incomplete_token()
			&& strlen( $html ) === $offset
			&& $namespaces === $seen;
	}

	/**
	 * Serializes permitted attributes from their decoded values.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_HTML_Processor        $processor         Processor on a start tag.
	 * @param WP_HTML_Sanitizer_Config $rules             Configured filtering rules.
	 * @param string                   $element           Element local name.
	 * @param string                   $element_namespace Element namespace URI.
	 * @param bool                     $parent_kept       Whether the immediate parent appears in the output.
	 * @return string Serialized attributes.
	 */
	private static function attributes( WP_HTML_Processor $processor, WP_HTML_Sanitizer_Config $rules, string $element, string $element_namespace, bool $parent_kept ): string {
		$attributes  = '';
		$is_template = 'template' === $element && WP_HTML_Sanitizer_Policy::HTML_NAMESPACE === $element_namespace;
		foreach ( $processor->get_attribute_names_with_prefix( '' ) ?? array() as $attribute ) {
			if ( $is_template ) {
				// A template must not attach to a different host after filtering.
				if ( ! $parent_kept && ( 'shadowrootmode' === $attribute || 'for' === $attribute ) ) {
					continue;
				}

				// The processor cannot determine the namespace of a template's patch target.
				if ( 'for' === $attribute && ( $rules->allows_processing_instruction( 'marker' ) || $rules->allows_processing_instruction( 'start' ) ) ) {
					continue;
				}
			}

			$qualified = $processor->get_qualified_attribute_name( $attribute );
			$name      = $qualified;
			$namespace = null;

			// The processor separates adjusted foreign attribute prefixes with a space.
			if ( str_contains( $qualified, ' ' ) ) {
				list( $prefix, $name ) = explode( ' ', $qualified, 2 );
				if ( ! isset( self::ATTRIBUTE_NAMESPACES[ $prefix ] ) ) {
					continue;
				}
				$namespace = self::ATTRIBUTE_NAMESPACES[ $prefix ];
				$qualified = "{$prefix}:{$name}";
			} elseif ( 'xmlns' === $qualified && WP_HTML_Sanitizer_Policy::HTML_NAMESPACE !== $element_namespace ) {
				$namespace = self::ATTRIBUTE_NAMESPACES['xmlns'];
			}

			if ( ! self::is_serializable_name( $qualified ) || ! $rules->allows_attribute( $element, $element_namespace, $name, $namespace ) ) {
				continue;
			}

			$value = $processor->get_attribute( $attribute );
			$value = true === $value ? '' : $value;
			if ( WP_HTML_Sanitizer_Policy::allows_attribute( $element, $element_namespace, $name, $namespace, $value ) ) {
				$attributes .= ' ' . $qualified . '="' . self::escape( $value ) . '"';
			}
		}

		return $attributes;
	}

	/**
	 * Conservatively excludes delimiters and ASCII controls from tag and attribute names.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Name to serialize.
	 * @return bool Whether the name is safe to emit as-is.
	 */
	private static function is_serializable_name( string $name ): bool {
		return '' !== $name && 0 === preg_match( '/[\x00-\x20"\'\/<=>\x7f]/', $name );
	}

	/**
	 * Escapes text and quoted attribute values for serialization.
	 *
	 * The processor has already removed or replaced NUL bytes. Other characters
	 * must serialize as they do in WP_HTML_Processor::serialize_token().
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Decoded text.
	 * @return string Escaped text with carriage returns preserved across input preprocessing.
	 */
	private static function escape( string $text ): string {
		return str_replace( "\r", '&#xD;', htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' ) );
	}
}
