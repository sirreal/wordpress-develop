<?php
/**
 * CSS API: WP_CSS_Builder class
 *
 * @package WordPress
 * @subpackage CSS-API
 * @since 7.3.0
 */

/**
 * Writes PHP values as CSS text.
 *
 * To set a style attribute, pass the CSS directly to
 * WP_HTML_Tag_Processor::set_attribute(). The Tag Processor escapes
 * the attribute value. Use esc_attr() on the complete value only when
 * printing the attribute yourself.
 *
 * Example:
 *
 * ```php interactive
 * $style = 'font-family: ' . WP_CSS_Builder::string( 'Exo 2' ) . ', serif';
 * $tags  = new WP_HTML_Tag_Processor( '<p>Hello</p>' );
 * $tags->next_tag();
 * $tags->set_attribute( 'style', $style );
 * echo $tags->get_updated_html();
 * // Outputs: <p style="font-family: &quot;Exo 2&quot;, serif">Hello</p>
 * ```
 *
 * The builder escapes more characters than CSSOM requires. The spelling
 * of CSS escapes may change.
 *
 * @since 7.3.0
 *
 * @link https://www.w3.org/TR/css-syntax-3/#escaping
 */
class WP_CSS_Builder {
	/**
	 * Writes a value as a quoted CSS string.
	 *
	 * Quotes, `\`, control characters and `< > & , ; { }` are hex-escaped.
	 * The CSS text includes the opening and closing double quotes. Use
	 * esc_attr() on the full value when printing an HTML attribute.
	 *
	 * CSSOM specifies how to serialize a null character in a string.
	 *
	 * > If the character is NULL (U+0000), then the REPLACEMENT CHARACTER (U+FFFD).
	 *
	 * The builder also replaces invalid UTF-8 with U+FFFD.
	 *
	 * Example:
	 *
	 * ```php interactive
	 * echo 'content: ' . WP_CSS_Builder::string( 'Say "hi"' );
	 * // Outputs: content: "Say \22 hi\22 "
	 * ```
	 *
	 * @since 7.3.0
	 *
	 * @link https://drafts.csswg.org/cssom/#serialize-a-string
	 * @link https://www.w3.org/TR/css-syntax-3/#escaping
	 *
	 * @param string $value Value the string should read back as.
	 * @return string Quoted CSS string.
	 */
	public static function string( string $value ): string {
		return WP_CSS_Token_Serializer::escape_string( $value );
	}

	/**
	 * Writes a URL as a CSS `url()` function holding a quoted string.
	 *
	 * CSS Values defines two forms of `url()`. The builder uses the string form.
	 *
	 * > <url()> = url( <string> <url-modifier>* ) | <url-token>
	 *
	 * Pass the URL as it should read back in CSS. This method escapes it
	 * with string() without validating or rewriting the URL. esc_url()
	 * can encode `&` as an HTML character reference and sanitize_url() can
	 * prepend `http://` to a relative URL such as `images/a.png`.
	 *
	 * To check the protocol, reject the URL if wp_kses_bad_protocol()
	 * changes it. Use esc_attr() on the full value when printing the
	 * resulting CSS text in an HTML attribute.
	 *
	 * ```php interactive
	 * $url = 'images/a.png?w=1&h=2';
	 * if ( $url === wp_kses_bad_protocol( $url, wp_allowed_protocols() ) ) {
	 *     echo WP_CSS_Builder::url( $url );
	 * }
	 * // Outputs: url("images/a.png?w=1\26 h=2")
	 * ```
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-values-4/#urls
	 *
	 * @param string $url URL the function should read back as.
	 * @return string CSS `url()` function.
	 */
	public static function url( string $url ): string {
		return 'url(' . self::string( $url ) . ')';
	}

	/**
	 * Writes a value as a CSS identifier.
	 *
	 * Use this for a property name or a keyword. CSS Fonts allows two
	 * forms for a font family name.
	 *
	 * > <font-family-name> = <string> | <custom-ident>+
	 *
	 * For a literal name, use string(). In `font-family`, unquoted
	 * `serif` selects a generic family and `inherit` is a CSS-wide keyword.
	 *
	 * Code points that cannot appear at their position in an identifier
	 * are hex-escaped. An empty value returns an empty string, which is
	 * not an identifier. Use esc_attr() on the full value when printing
	 * the resulting CSS text in an HTML attribute.
	 *
	 * Example:
	 *
	 * ```php interactive
	 * echo 'color: var(' . WP_CSS_Builder::ident( '--brand color' ) . ')';
	 * // Outputs: color: var(--brand\20 color)
	 * ```
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#ident-token-diagram
	 * @link https://www.w3.org/TR/css-syntax-3/#would-start-an-identifier
	 * @link https://www.w3.org/TR/css-syntax-3/#escaping
	 * @link https://drafts.csswg.org/cssom/#serialize-an-identifier
	 * @link https://www.w3.org/TR/css-fonts-4/#font-family-name-syntax
	 *
	 * @param string $value Value the identifier should read back as.
	 * @return string CSS identifier, or an empty string for an empty value.
	 */
	public static function ident( string $value ): string {
		return WP_CSS_Token_Serializer::escape_ident( $value );
	}
}
