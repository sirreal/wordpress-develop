<?php
/**
 * Tests for the HTML Sanitizer's default and mandatory rules.
 *
 * @package WordPress
 * @subpackage HTML-API
 * @since 7.3.0
 *
 * @group html-api
 * @covers WP_HTML_Sanitizer_Policy
 */
class Tests_HtmlApi_WpHtmlSanitizerPolicy extends WP_UnitTestCase {
	/**
	 * Compare the indexed rules so that the order of entries is immaterial.
	 */
	public function test_default_configuration_matches_web_platform_tests(): void {
		$json = file_get_contents( DIR_TESTDATA . '/web-platform-tests/sanitizer-default-config.json' );
		$this->assertEquals( new WP_HTML_Sanitizer_Config( json_decode( $json, true ) ), new WP_HTML_Sanitizer_Config() );
	}

	/**
	 * Checks the scope of per-element attributes in the default configuration.
	 */
	public function test_default_attribute_scope(): void {
		$config = new WP_HTML_Sanitizer_Config();
		$html   = WP_HTML_Sanitizer_Policy::HTML_NAMESPACE;
		$svg    = WP_HTML_Sanitizer_Policy::SVG_NAMESPACE;
		$math   = WP_HTML_Sanitizer_Policy::MATHML_NAMESPACE;

		$this->assertTrue( $config->allows_attribute( 'a', $html, 'href', null ) );
		$this->assertFalse( $config->allows_attribute( 'span', $html, 'href', null ) );
		$this->assertTrue( $config->allows_attribute( 'marker', $svg, 'viewBox', null ) );
		$this->assertFalse( $config->allows_attribute( 'marker', $svg, 'viewbox', null ) );
		$this->assertTrue( $config->allows_attribute( 'mo', $math, 'stretchy', null ) );
		$this->assertFalse( $config->allows_attribute( 'mi', $math, 'stretchy', null ) );
	}

	/**
	 * The baseline excludes script-capable elements by namespace.
	 */
	public function test_baseline_elements(): void {
		foreach ( array( 'base', 'embed', 'frame', 'iframe', 'object', 'script' ) as $name ) {
			$this->assertFalse( WP_HTML_Sanitizer_Policy::allows_element( $name, WP_HTML_Sanitizer_Policy::HTML_NAMESPACE ), $name );
		}

		$this->assertFalse( WP_HTML_Sanitizer_Policy::allows_element( 'script', WP_HTML_Sanitizer_Policy::SVG_NAMESPACE ) );
		$this->assertFalse( WP_HTML_Sanitizer_Policy::allows_element( 'use', WP_HTML_Sanitizer_Policy::SVG_NAMESPACE ) );
		$this->assertTrue( WP_HTML_Sanitizer_Policy::allows_element( 'use', WP_HTML_Sanitizer_Policy::HTML_NAMESPACE ) );
	}

	/**
	 * @dataProvider data_attribute_rules
	 *
	 * @param string      $element           Element local name.
	 * @param string      $element_namespace Element namespace URI.
	 * @param string      $name              Attribute local name.
	 * @param string|null $namespace_uri     Attribute namespace URI.
	 * @param string      $value             Decoded value.
	 * @param bool        $allowed           Whether to keep this attribute.
	 */
	public function test_attribute_rules( $element, $element_namespace, $name, $namespace_uri, $value, $allowed ): void {
		$this->assertSame( $allowed, WP_HTML_Sanitizer_Policy::allows_attribute( $element, $element_namespace, $name, $namespace_uri, $value ) );
	}

	/**
	 * @return array[] Attribute cases.
	 */
	public static function data_attribute_rules(): array {
		$html   = WP_HTML_Sanitizer_Policy::HTML_NAMESPACE;
		$svg    = WP_HTML_Sanitizer_Policy::SVG_NAMESPACE;
		$math   = WP_HTML_Sanitizer_Policy::MATHML_NAMESPACE;
		$xlink  = WP_HTML_Sanitizer_Policy::XLINK_NAMESPACE;
		$script = "\x01 \x1fJa\tVa\nSc\rRiPt:";

		return array(
			'event handler'       => array( 'a', $html, 'onclick', null, '', false ),
			'unknown handler'     => array( 'a', $html, 'onexample', null, '', false ),
			'SVG handler'         => array( 'svg', $svg, 'onload', null, '', false ),
			'anchor'              => array( 'a', $html, 'href', null, $script, false ),
			'area'                => array( 'area', $html, 'href', null, $script, false ),
			'button'              => array( 'button', $html, 'formaction', null, $script, false ),
			'input'               => array( 'input', $html, 'formaction', null, $script, false ),
			'form'                => array( 'form', $html, 'action', null, $script, false ),
			'unrelated attribute' => array( 'a', $html, 'title', null, $script, true ),
			'relative URL'        => array( 'a', $html, 'href', null, '/javascript:', true ),
			'SVG link'            => array( 'a', $svg, 'href', null, $script, false ),
			'SVG XLink'           => array( 'a', $svg, 'href', $xlink, $script, false ),
			'MathML link'         => array( 'mrow', $math, 'href', null, $script, false ),
			'MathML XLink'        => array( 'mi', $math, 'href', $xlink, $script, false ),
			'animated link'       => array( 'animate', $svg, 'attributeName', null, 'href', false ),
			'animated XLink'      => array( 'animateTransform', $svg, 'attributeName', null, 'xlink:href', false ),
			'alternate prefix'    => array( 'set', $svg, 'attributeName', null, 'other:href', false ),
			'other target'        => array( 'set', $svg, 'attributeName', null, 'hreflang', true ),
			'motion'              => array( 'animateMotion', $svg, 'attributeName', null, 'href', true ),
		);
	}
}
