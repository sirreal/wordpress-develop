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
	 * Parsers without HTML processing instruction support interpret allowed
	 * processing instructions as comments, even when comments are disabled.
	 *
	 * Configuration keys must be known fields. Use PHP lists for sequences,
	 * associative arrays for dictionaries, strings for names and booleans for flags.
	 *
	 *     WP_HTML_Sanitizer::sanitize( '<p id="one">Hello</p>' );
	 *     // '<p>Hello</p>'
	 *
	 *     WP_HTML_Sanitizer::sanitize(
	 *         '<p><b>Hello</b></p>',
	 *         array( 'replaceWithChildrenElements' => array( 'p' ) )
	 *     );
	 *     // '<b>Hello</b>'
	 *
	 * The result requires a standards-compliant HTML parser. Parse it only as a
	 * UTF-8 fragment in an HTML BODY in standards mode. The sanitizer rejects
	 * foreign content inside HTML SELECT because older parsers handle it differently.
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
	 * @param string       $html   HTML fragment in UTF-8.
	 * @param string|array $config Optional. 'default' or a SanitizerConfig array. Default 'default'.
	 * @return string|null Sanitized HTML, or null for invalid UTF-8, incomplete or unsupported
	 *                     input, or a fragment that cannot be serialized reliably.
	 */
	public static function sanitize( string $html, $config = 'default' ): ?string {
		$rules = new WP_HTML_Sanitizer_Config( $config );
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
					// Older parsers ignore foreign start tags in SELECT.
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
		$attributes        = '';
		$detached_template = ! $parent_kept && 'template' === $element && WP_HTML_Sanitizer_Policy::HTML_NAMESPACE === $element_namespace;
		foreach ( $processor->get_attribute_names_with_prefix( '' ) ?? array() as $attribute ) {
			// A template must not attach to a different host after filtering.
			if ( $detached_template && ( 'shadowrootmode' === $attribute || 'for' === $attribute ) ) {
				continue;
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
	 * Checks for delimiters that cannot be escaped in tag or attribute names.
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
	 * The stability check compares these bytes with the output of
	 * WP_HTML_Processor::serialize_token(), which uses the same escaping rules.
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
