<?php
/**
 * HTML API: WP_HTML_Sanitizer_Policy class
 *
 * @package WordPress
 * @subpackage HTML-API
 * @since 7.3.0
 */

/**
 * Defines the default sanitizer configuration and the rules that apply to every configuration.
 *
 * @since 7.3.0
 * @access private
 *
 * @link https://html.spec.whatwg.org/multipage/dynamic-markup-insertion.html#sanitization-constants
 */
final class WP_HTML_Sanitizer_Policy {
	/**
	 * HTML namespace URI.
	 *
	 * @since 7.3.0
	 * @access private
	 * @var string
	 */
	const HTML_NAMESPACE = 'http://www.w3.org/1999/xhtml';

	/**
	 * MathML namespace URI.
	 *
	 * @since 7.3.0
	 * @access private
	 * @var string
	 */
	const MATHML_NAMESPACE = 'http://www.w3.org/1998/Math/MathML';

	/**
	 * SVG namespace URI.
	 *
	 * @since 7.3.0
	 * @access private
	 * @var string
	 */
	const SVG_NAMESPACE = 'http://www.w3.org/2000/svg';

	/**
	 * XLink namespace URI.
	 *
	 * @since 7.3.0
	 * @access private
	 * @var string
	 */
	const XLINK_NAMESPACE = 'http://www.w3.org/1999/xlink';

	/**
	 * Checks the element against the built-in safe baseline.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name          Local name of the element.
	 * @param string $namespace_uri Element namespace URI.
	 * @return bool Whether the baseline permits the element.
	 */
	public static function allows_element( string $name, string $namespace_uri ): bool {
		switch ( $namespace_uri ) {
			case self::HTML_NAMESPACE:
				return ! in_array( $name, array( 'base', 'embed', 'frame', 'iframe', 'object', 'script' ), true );

			case self::SVG_NAMESPACE:
				return 'script' !== $name && 'use' !== $name;

			default:
				return true;
		}
	}

	/**
	 * Checks for event handlers, script URLs and animations of link targets.
	 *
	 * @since 7.3.0
	 *
	 * @param string      $element           Local name of the element.
	 * @param string      $element_namespace Element namespace URI.
	 * @param string      $name              Local name of the attribute.
	 * @param string|null $namespace_uri     Attribute namespace URI, or null for no namespace.
	 * @param string      $value             Decoded attribute value.
	 * @return bool Whether the baseline permits the attribute and value.
	 */
	public static function allows_attribute( string $element, string $element_namespace, string $name, ?string $namespace_uri, string $value ): bool {
		// Exclude every unqualified on* attribute to cover browser-specific and future event handlers.
		if ( null === $namespace_uri && str_starts_with( $name, 'on' ) ) {
			return false;
		}

		if ( self::SVG_NAMESPACE === $element_namespace && null === $namespace_uri && 'attributeName' === $name &&
			in_array( $element, array( 'animate', 'animateTransform', 'set' ), true )
		) {
			// Any namespace prefix can refer to XLink.
			return 'href' !== $value && ! str_ends_with( $value, ':href' );
		}

		if ( self::HTML_NAMESPACE === $element_namespace && null === $namespace_uri ) {
			$is_navigation = ( 'href' === $name && ( 'a' === $element || 'area' === $element ) )
				|| ( 'action' === $name && 'form' === $element )
				|| ( 'formaction' === $name && ( 'button' === $element || 'input' === $element ) );
		} else {
			$is_navigation = 'href' === $name && ( null === $namespace_uri || self::XLINK_NAMESPACE === $namespace_uri )
				&& ( self::MATHML_NAMESPACE === $element_namespace || ( self::SVG_NAMESPACE === $element_namespace && 'a' === $element ) );
		}

		if ( ! $is_navigation ) {
			return true;
		}

		// URL parsing strips leading C0 controls and space, and ignores ASCII tabs and newlines.
		$url    = str_replace( array( "\t", "\n", "\r" ), '', ltrim( $value, "\x00..\x20" ) );
		$prefix = substr( $url, 0, strlen( 'javascript:' ) );

		// Reject the scheme prefix even on malformed URLs to avoid relying on parser error handling.
		return 'javascript:' !== strtr( $prefix, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz' );
	}

	/**
	 * Returns the built-in safe default configuration.
	 *
	 * @since 7.3.0
	 *
	 * @return array SanitizerConfig with global and per-element attribute lists.
	 */
	public static function default_config(): array {
		$allowed = array(
			self::HTML_NAMESPACE   => array(
				'a'          => array( 'href', 'hreflang', 'type' ),
				'abbr'       => array(),
				'address'    => array(),
				'article'    => array(),
				'aside'      => array(),
				'b'          => array(),
				'bdi'        => array(),
				'bdo'        => array(),
				'blockquote' => array( 'cite' ),
				'body'       => array(),
				'br'         => array(),
				'caption'    => array(),
				'cite'       => array(),
				'code'       => array(),
				'col'        => array( 'span' ),
				'colgroup'   => array( 'span' ),
				'data'       => array( 'value' ),
				'dd'         => array(),
				'del'        => array( 'cite', 'datetime' ),
				'dfn'        => array(),
				'div'        => array(),
				'dl'         => array(),
				'dt'         => array(),
				'em'         => array(),
				'figcaption' => array(),
				'figure'     => array(),
				'footer'     => array(),
				'h1'         => array(),
				'h2'         => array(),
				'h3'         => array(),
				'h4'         => array(),
				'h5'         => array(),
				'h6'         => array(),
				'head'       => array(),
				'header'     => array(),
				'hgroup'     => array(),
				'hr'         => array(),
				'html'       => array(),
				'i'          => array(),
				'ins'        => array( 'cite', 'datetime' ),
				'kbd'        => array(),
				'li'         => array( 'value' ),
				'main'       => array(),
				'mark'       => array(),
				'menu'       => array(),
				'nav'        => array(),
				'ol'         => array( 'reversed', 'start', 'type' ),
				'p'          => array(),
				'pre'        => array(),
				'q'          => array(),
				'rp'         => array(),
				'rt'         => array(),
				'ruby'       => array(),
				's'          => array(),
				'samp'       => array(),
				'search'     => array(),
				'section'    => array(),
				'small'      => array(),
				'span'       => array(),
				'strong'     => array(),
				'sub'        => array(),
				'sup'        => array(),
				'table'      => array(),
				'tbody'      => array(),
				'td'         => array( 'colspan', 'headers', 'rowspan' ),
				'tfoot'      => array(),
				'th'         => array( 'abbr', 'colspan', 'headers', 'rowspan', 'scope' ),
				'thead'      => array(),
				'time'       => array( 'datetime' ),
				'title'      => array(),
				'tr'         => array(),
				'u'          => array(),
				'ul'         => array(),
				'var'        => array(),
				'wbr'        => array(),
			),
			self::MATHML_NAMESPACE => array(
				'a'             => array( 'href', 'hreflang', 'type' ),
				'math'          => array(),
				'merror'        => array(),
				'mfrac'         => array(),
				'mi'            => array(),
				'mmultiscripts' => array(),
				'mn'            => array(),
				'mo'            => array( 'fence', 'form', 'largeop', 'lspace', 'maxsize', 'minsize', 'movablelimits', 'rspace', 'separator', 'stretchy', 'symmetric' ),
				'mover'         => array( 'accent' ),
				'mpadded'       => array( 'depth', 'height', 'lspace', 'voffset', 'width' ),
				'mphantom'      => array(),
				'mprescripts'   => array(),
				'mroot'         => array(),
				'mrow'          => array(),
				'ms'            => array(),
				'mspace'        => array( 'depth', 'height', 'width' ),
				'msqrt'         => array(),
				'mstyle'        => array(),
				'msub'          => array(),
				'msubsup'       => array(),
				'msup'          => array(),
				'mtable'        => array(),
				'mtd'           => array( 'columnspan', 'rowspan' ),
				'mtext'         => array(),
				'mtr'           => array(),
				'munder'        => array( 'accentunder' ),
				'munderover'    => array( 'accent', 'accentunder' ),
				'semantics'     => array(),
			),
			self::SVG_NAMESPACE    => array(
				'a'             => array( 'href', 'hreflang', 'type' ),
				'circle'        => array( 'cx', 'cy', 'pathLength', 'r' ),
				'defs'          => array(),
				'desc'          => array(),
				'ellipse'       => array( 'cx', 'cy', 'pathLength', 'rx', 'ry' ),
				'foreignObject' => array( 'height', 'width', 'x', 'y' ),
				'g'             => array(),
				'line'          => array( 'pathLength', 'x1', 'x2', 'y1', 'y2' ),
				'marker'        => array( 'markerHeight', 'markerUnits', 'markerWidth', 'orient', 'preserveAspectRatio', 'refX', 'refY', 'viewBox' ),
				'metadata'      => array(),
				'path'          => array( 'd', 'pathLength' ),
				'polygon'       => array( 'pathLength', 'points' ),
				'polyline'      => array( 'pathLength', 'points' ),
				'rect'          => array( 'height', 'pathLength', 'rx', 'ry', 'width', 'x', 'y' ),
				'svg'           => array( 'height', 'preserveAspectRatio', 'viewBox', 'width', 'x', 'y' ),
				'text'          => array( 'dx', 'dy', 'lengthAdjust', 'rotate', 'textLength', 'x', 'y' ),
				'textPath'      => array( 'lengthAdjust', 'method', 'path', 'side', 'spacing', 'startOffset', 'textLength' ),
				'title'         => array(),
				'tspan'         => array( 'dx', 'dy', 'lengthAdjust', 'rotate', 'textLength', 'x', 'y' ),
			),
		);

		$elements = array();
		foreach ( $allowed as $namespace_uri => $names ) {
			foreach ( $names as $name => $attributes ) {
				$elements[] = array(
					'name'       => $name,
					'namespace'  => $namespace_uri,
					'attributes' => $attributes,
				);
			}
		}

		return array(
			'elements'               => $elements,
			'attributes'             => array(
				'alignment-baseline',
				'baseline-shift',
				'clip-path',
				'clip-rule',
				'color',
				'color-interpolation',
				'cursor',
				'dir',
				'direction',
				'display',
				'displaystyle',
				'dominant-baseline',
				'fill',
				'fill-opacity',
				'fill-rule',
				'font-family',
				'font-size',
				'font-size-adjust',
				'font-stretch',
				'font-style',
				'font-variant',
				'font-weight',
				'lang',
				'letter-spacing',
				'marker-end',
				'marker-mid',
				'marker-start',
				'mathbackground',
				'mathcolor',
				'mathsize',
				'opacity',
				'paint-order',
				'pointer-events',
				'scriptlevel',
				'shape-rendering',
				'stop-color',
				'stop-opacity',
				'stroke',
				'stroke-dasharray',
				'stroke-dashoffset',
				'stroke-linecap',
				'stroke-linejoin',
				'stroke-miterlimit',
				'stroke-opacity',
				'stroke-width',
				'text-anchor',
				'text-decoration',
				'text-overflow',
				'text-rendering',
				'title',
				'transform',
				'transform-origin',
				'unicode-bidi',
				'vector-effect',
				'visibility',
				'white-space',
				'word-spacing',
				'writing-mode',
			),
			'comments'               => false,
			'dataAttributes'         => false,
			'javascriptURLs'         => false,
			'processingInstructions' => array(),
		);
	}
}
