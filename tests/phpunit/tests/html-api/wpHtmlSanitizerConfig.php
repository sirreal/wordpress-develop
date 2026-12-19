<?php
/**
 * Tests for SanitizerConfig dictionaries.
 *
 * @package WordPress
 * @subpackage HTML-API
 *
 * @since 7.3.0
 *
 * @group html-api
 *
 * @covers WP_HTML_Sanitizer_Config
 */
class Tests_HtmlApi_WpHtmlSanitizerConfig extends WP_UnitTestCase {
	/**
	 * An explicit dictionary uses the defaults for safe HTML insertion.
	 */
	public function test_empty_configuration_differs_from_default_preset(): void {
		$html = '<p id="a">A</p><!--comment--><?test data?>';

		$this->assertSame( '<p>A</p>', WP_HTML_Sanitizer::sanitize( $html ) );
		$this->assertSame( '<p id="a">A</p>', WP_HTML_Sanitizer::sanitize( $html, array() ) );
		$this->assertSame( '<p>A</p>', WP_HTML_Sanitizer::sanitize( $html, 'default' ) );
	}

	/**
	 * Only custom data attributes duplicate the dataAttributes flag.
	 */
	public function test_data_attribute_name_validation(): void {
		$namespaced = array(
			'name'      => 'data-x',
			'namespace' => 'urn:example',
		);
		$config     = array(
			'attributes'     => array( 'data-', 'data-X', $namespaced ),
			'dataAttributes' => true,
			'elements'       => array(
				array(
					'name'       => 'p',
					'attributes' => array( 'data-a b', 'data-a/b', 'data-a=b', 'data-a>b', "data-a\0b", "data-a\nb" ),
				),
			),
		);

		$html = '<p data-="a" data-x="b"></p>';
		$this->assertSame( $html, WP_HTML_Sanitizer::sanitize( $html, $config ) );
	}

	/**
	 * Local allow lists cannot repeat a custom data attribute covered by dataAttributes.
	 */
	public function test_duplicate_local_data_attribute(): void {
		$config = array(
			'attributes'     => array(),
			'dataAttributes' => true,
			'elements'       => array(
				array(
					'name'       => 'p',
					'attributes' => array( 'data-x' ),
				),
			),
		);

		$this->expectException( InvalidArgumentException::class );
		WP_HTML_Sanitizer::sanitize( '', $config );
	}

	/**
	 * A local allow list extends the global allow list. Local removals take precedence.
	 */
	public function test_local_rules_with_global_allow_list(): void {
		$config = array(
			'elements'       => array(
				'p',
				array(
					'name'             => 'a',
					'attributes'       => array( 'href' ),
					'removeAttributes' => array( 'title' ),
				),
			),
			'attributes'     => array( 'title', 'lang' ),
			'dataAttributes' => true,
		);
		$html   = '<p title="p" href="/" data-x="1"><a title="a" lang="en" href="/" data-y="2">A</a></p>';

		$this->assertSame(
			'<p title="p" data-x="1"><a lang="en" href="/" data-y="2">A</a></p>',
			WP_HTML_Sanitizer::sanitize( $html, $config )
		);
	}

	/**
	 * With global removals, a local allow list limits the element to the named attributes.
	 */
	public function test_local_rules_with_global_remove_list(): void {
		$config = array(
			'elements'         => array(
				array(
					'name'             => 'p',
					'removeAttributes' => array( 'lang' ),
				),
				array(
					'name'       => 'a',
					'attributes' => array( 'href' ),
				),
				array(
					'name'       => 'b',
					'attributes' => array(),
				),
			),
			'removeAttributes' => array( 'id' ),
		);
		$html   = '<p id="a" title="p" lang="es"><a href="/" title="a"><b title="b">A</b></a></p>';

		$this->assertSame( '<p title="p"><a href="/"><b>A</b></a></p>', WP_HTML_Sanitizer::sanitize( $html, $config ) );
	}

	/**
	 * Attribute and element names include their namespace.
	 */
	public function test_foreign_names(): void {
		$svg    = 'http://www.w3.org/2000/svg';
		$xlink  = 'http://www.w3.org/1999/xlink';
		$config = array(
			'elements'   => array(
				'a',
				array(
					'name'      => 'svg',
					'namespace' => $svg,
				),
				array(
					'name'       => 'a',
					'namespace'  => $svg,
					'attributes' => array(
						array(
							'name'      => 'href',
							'namespace' => $xlink,
						),
					),
				),
			),
			'attributes' => array( 'viewBox' ),
		);

		$this->assertSame(
			'<a>A</a><svg viewBox="0 0 1 1"><a xlink:href="#x">B</a></svg>',
			WP_HTML_Sanitizer::sanitize(
				'<a href="/">A</a><svg viewbox="0 0 1 1"><a href="#y" xlink:href="#x">B</a></svg>',
				$config
			)
		);
	}

	/**
	 * A colon can be part of the namespace or the local name.
	 */
	public function test_colons_in_names_and_namespaces(): void {
		$config = array(
			'attributes' => array(
				array(
					'name'      => 'b',
					'namespace' => 'urn:a',
				),
				array(
					'name'      => 'a:b',
					'namespace' => 'urn',
				),
			),
		);

		$this->assertSame( '<p></p>', WP_HTML_Sanitizer::sanitize( '<p a:b="x" b="y"></p>', $config ) );
	}

	/**
	 * Unwrapping takes precedence over an empty element allow list.
	 */
	public function test_empty_element_allow_list(): void {
		$config = array(
			'elements'                    => array(),
			'replaceWithChildrenElements' => array( 'b' ),
		);
		$this->assertSame( 'A', WP_HTML_Sanitizer::sanitize( '<b>A<i>B</i></b>', $config ) );
	}

	/**
	 * Processing instruction targets are case-sensitive and independent of comments.
	 */
	public function test_processing_instruction_targets(): void {
		$html  = '<!--A--><?ab x?><?AB y?>';
		$allow = array( 'processingInstructions' => array( array( 'target' => 'ab' ) ) );
		$deny  = array(
			'comments'                     => true,
			'removeProcessingInstructions' => array( 'ab' ),
		);

		$this->assertSame( '<?ab x?>', WP_HTML_Sanitizer::sanitize( $html, $allow ) );
		$this->assertSame( '<!--A--><?AB y?>', WP_HTML_Sanitizer::sanitize( $html, $deny ) );
	}

	/**
	 * @dataProvider data_invalid_configurations
	 *
	 * @param mixed  $config  Invalid configuration.
	 * @param string $message Expected diagnostic, if specified.
	 */
	public function test_invalid_configurations( $config, string $message = '' ): void {
		$this->expectException( InvalidArgumentException::class );
		if ( '' !== $message ) {
			$this->expectExceptionMessage( $message );
		}
		WP_HTML_Sanitizer::sanitize( '', $config );
	}

	/**
	 * @return array Invalid SanitizerConfig dictionaries and presets.
	 */
	public static function data_invalid_configurations(): array {
		$local_allow  = array(
			'name'       => 'a',
			'attributes' => array( 'href' ),
		);
		$local_remove = array(
			'name'             => 'a',
			'removeAttributes' => array( 'title' ),
		);
		$svg          = array(
			'name'      => 'svg',
			'namespace' => 'http://www.w3.org/2000/svg',
		);
		$math         = array(
			'name'      => 'math',
			'namespace' => 'http://www.w3.org/1998/Math/MathML',
		);

		return array(
			'unknown preset'                  => array( 'strict' ),
			'unknown field'                   => array( array( 'element' => array() ), 'Unknown SanitizerConfig field' ),
			'unknown element field'           => array(
				array(
					'elements' => array(
						array(
							'name'            => 'p',
							'removeAttribute' => array( 'title' ),
						),
					),
				),
			),
			'non-boolean flag'                => array( array( 'comments' => 'false' ), 'comments must be a boolean' ),
			'sparse list'                     => array( array( 'elements' => array( 1 => 'p' ) ), 'array_values()' ),
			'non-list'                        => array( array( 'attributes' => array( 'name' => 'href' ) ) ),
			'missing name'                    => array( array( 'elements' => array( array() ) ), 'Invalid entry at elements[0]' ),
			'invalid namespace'               => array(
				array(
					'attributes' => array(
						array(
							'name'      => 'id',
							'namespace' => 1,
						),
					),
				),
			),
			'duplicate HTML element'          => array( array( 'elements' => array( 'a', $local_allow ) ), 'Duplicate entry at elements[1]' ),
			'duplicate null namespace'        => array(
				array(
					'attributes' => array(
						'id',
						array(
							'name'      => 'id',
							'namespace' => '',
						),
					),
				),
			),
			'duplicate target'                => array( array( 'processingInstructions' => array( 'ab', array( 'target' => 'ab' ) ) ) ),
			'both element lists'              => array(
				array(
					'elements'       => array(),
					'removeElements' => array(),
				),
			),
			'both attribute lists'            => array(
				array(
					'attributes'       => array(),
					'removeAttributes' => array(),
				),
			),
			'both target lists'               => array(
				array(
					'processingInstructions'       => array(),
					'removeProcessingInstructions' => array(),
				),
			),
			'HTML root'                       => array( array( 'replaceWithChildrenElements' => array( 'html' ) ) ),
			'SVG root'                        => array( array( 'replaceWithChildrenElements' => array( $svg ) ) ),
			'MathML root'                     => array( array( 'replaceWithChildrenElements' => array( $math ) ) ),
			'allow and unwrap'                => array(
				array(
					'elements'                    => array( $local_allow ),
					'replaceWithChildrenElements' => array( 'a' ),
				),
			),
			'remove and unwrap'               => array(
				array(
					'removeElements'              => array( 'a' ),
					'replaceWithChildrenElements' => array( 'a' ),
				),
			),
			'data without allow list'         => array( array( 'dataAttributes' => false ) ),
			'duplicate data attribute'        => array(
				array(
					'attributes'     => array( 'data-x' ),
					'dataAttributes' => true,
				),
			),
			'duplicate allow'                 => array(
				array(
					'attributes' => array( 'href' ),
					'elements'   => array( $local_allow ),
				),
			),
			'remove outside allow list'       => array(
				array(
					'attributes' => array(),
					'elements'   => array( $local_remove ),
				),
			),
			'duplicate removal'               => array(
				array(
					'removeAttributes' => array( 'title' ),
					'elements'         => array( $local_remove ),
				),
			),
			'local allow and global removal'  => array(
				array(
					'removeAttributes' => array( 'href' ),
					'elements'         => array( $local_allow ),
				),
			),
			'both local lists without global' => array( array( 'elements' => array( $local_allow + $local_remove ) ) ),
		);
	}
}
