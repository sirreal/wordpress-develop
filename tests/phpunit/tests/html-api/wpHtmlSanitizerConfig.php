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
	 * A reusable configuration keeps its original lists and always applies the safety rules.
	 */
	public function test_reusable_configuration(): void {
		$input  = array(
			'elements'   => array( 'p', 'script' ),
			'attributes' => array( 'title', 'onclick' ),
		);
		$config = new WP_HTML_Sanitizer_Config( $input );

		$this->assertSame( '<p>A</p>', WP_HTML_Sanitizer::sanitize( '<p onclick="">A</p><script>B</script>', $config ) );
		$input['elements'][] = 'b';
		$this->assertSame( '<p title="x">C</p>', WP_HTML_Sanitizer::sanitize( '<p title=x onclick="">C</p><b>D</b>', $config ) );
		$this->assertSame( '<b>D</b>', WP_HTML_Sanitizer::sanitize( '<b>D</b>', $input ) );
	}

	/**
	 * Calling the constructor again cannot alter a validated configuration.
	 */
	public function test_configuration_cannot_be_reinitialized(): void {
		$config = new WP_HTML_Sanitizer_Config( array() );

		$this->expectException( LogicException::class );
		$this->expectExceptionMessage( 'already initialized' );
		try {
			$config->__construct(
				array(
					'elements' => array(),
					'comments' => 1,
				)
			);
		} finally {
			$this->assertSame( '<p>A</p>', WP_HTML_Sanitizer::sanitize( '<p>A</p>', $config ) );
		}
	}

	/**
	 * A valid second constructor argument cannot replace existing restrictions.
	 */
	public function test_valid_configuration_cannot_replace_the_original(): void {
		$config = new WP_HTML_Sanitizer_Config( array( 'elements' => array() ) );

		$this->expectException( LogicException::class );
		$this->expectExceptionMessage( 'already initialized' );
		try {
			$config->__construct( array() );
		} finally {
			$this->assertSame( '', WP_HTML_Sanitizer::sanitize( '<p>A</p>', $config ) );
		}
	}

	/**
	 * A configuration without a constructor call has no validated rules.
	 */
	public function test_uninitialized_configuration(): void {
		$config = ( new ReflectionClass( WP_HTML_Sanitizer_Config::class ) )->newInstanceWithoutConstructor();

		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'not initialized' );
		WP_HTML_Sanitizer::sanitize( '<p>A</p>', $config );
	}

	/**
	 * Only successful validation initializes the configuration.
	 */
	public function test_failed_configuration_can_be_retried(): void {
		$config = ( new ReflectionClass( WP_HTML_Sanitizer_Config::class ) )->newInstanceWithoutConstructor();

		try {
			$config->__construct(
				array(
					'attributes'       => array(),
					'removeAttributes' => array(),
				)
			);
			$this->fail( 'Expected conflicting lists to be rejected.' );
		} catch ( InvalidArgumentException $exception ) {
			$this->assertFalse( $config->is_initialized() );
		}

		$config->__construct( array( 'elements' => array( 'p' ) ) );
		$this->assertSame( '<p>A</p>', WP_HTML_Sanitizer::sanitize( '<p>A</p><b>B</b>', $config ) );
	}

	/**
	 * Reject persistence when writing an instance to a cache.
	 */
	public function test_configuration_cannot_be_serialized(): void {
		$this->expectException( LogicException::class );
		$this->expectExceptionMessage( 'should never be serialized' );
		serialize( new WP_HTML_Sanitizer_Config() );
	}

	/**
	 * Unserialization bypasses constructor validation.
	 */
	public function test_configuration_cannot_be_unserialized(): void {
		$serialized = 'O:24:"WP_HTML_Sanitizer_Config":1:{s:32:"' . "\0WP_HTML_Sanitizer_Config\0config" . '";a:0:{}}';

		$this->expectException( LogicException::class );
		$this->expectExceptionMessage( 'should never be unserialized' );
		unserialize( $serialized );
	}

	/**
	 * Configuration names match the parsed local names case-sensitively.
	 */
	public function test_case_sensitive_configuration_names(): void {
		$config = array(
			'elements'   => array( 'P', 'b' ),
			'attributes' => array( 'TITLE', 'lang' ),
		);
		$html   = '<P>one</P><B TITLE="x" LANG="en">two</B>';

		$this->assertSame( '<b lang="en">two</b>', WP_HTML_Sanitizer::sanitize( $html, $config ) );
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
		$this->expectExceptionMessage( 'A data attribute cannot be listed' );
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
	 * @param string $message Expected diagnostic.
	 */
	public function test_invalid_configurations( $config, string $message ): void {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( $message );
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
		$later_allow  = array(
			'name'       => 'a',
			'attributes' => array( 'title', 'href' ),
		);
		$later_remove = array(
			'name'             => 'a',
			'removeAttributes' => array( 'title', 'href' ),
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
			'null'                            => array( null, 'Expected a SanitizerConfig array' ),
			'boolean'                         => array( true, 'Expected a SanitizerConfig array' ),
			'scalar list'                     => array( array( 'elements' => 'p' ), 'Expected a list for elements' ),
			'non-string name'                 => array( array( 'elements' => array( 1 ) ), 'Invalid entry at elements[0]' ),
			'non-string dictionary name'      => array( array( 'attributes' => array( array( 'name' => 1 ) ) ), 'Invalid entry at attributes[0]' ),
			'non-boolean dataAttributes'      => array(
				array(
					'attributes'     => array( 'data-x' ),
					'dataAttributes' => 1,
				),
				'dataAttributes must be a boolean',
			),
			'flag before nested list'         => array(
				array(
					'elements'       => array(
						array(
							'name'       => 'p',
							'attributes' => array( 'data-x' ),
						),
					),
					'attributes'     => array(),
					'dataAttributes' => 'true',
				),
				'dataAttributes must be a boolean',
			),
			'unknown preset'                  => array( 'strict', 'Expected a SanitizerConfig array' ),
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
				'Invalid entry at elements[0]',
			),
			'non-boolean flag'                => array( array( 'comments' => 'false' ), 'comments must be a boolean' ),
			'sparse list'                     => array( array( 'elements' => array( 1 => 'p' ) ), 'array_values()' ),
			'out-of-order keys'               => array(
				array(
					'elements' => array(
						1 => 'b',
						0 => 'a',
					),
				),
				'array_values() to reindex the array',
			),
			'nested duplicate'                => array(
				array(
					'elements' => array(
						'p',
						array(
							'name'       => 'a',
							'attributes' => array( 'title', 'title' ),
						),
					),
				),
				'Duplicate entry at elements[1][attributes][1]',
			),
			'non-list'                        => array( array( 'attributes' => array( 'name' => 'href' ) ), 'Unexpected string key in attributes' ),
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
				'Invalid namespace at attributes[0]',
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
				'Duplicate entry at attributes[1]',
			),
			'duplicate target'                => array( array( 'processingInstructions' => array( 'ab', array( 'target' => 'ab' ) ) ), 'Duplicate entry at processingInstructions[1]' ),
			'both element lists'              => array(
				array(
					'elements'       => array(),
					'removeElements' => array(),
				),
				'Cannot specify both elements and removeElements',
			),
			'both attribute lists'            => array(
				array(
					'attributes'       => array(),
					'removeAttributes' => array(),
				),
				'Cannot specify both attributes and removeAttributes',
			),
			'both target lists'               => array(
				array(
					'processingInstructions'       => array(),
					'removeProcessingInstructions' => array(),
				),
				'Cannot specify both processingInstructions and removeProcessingInstructions',
			),
			'HTML root'                       => array( array( 'replaceWithChildrenElements' => array( 'html' ) ), 'Cannot replace a root element' ),
			'SVG root'                        => array( array( 'replaceWithChildrenElements' => array( $svg ) ), 'Cannot replace a root element' ),
			'MathML root'                     => array( array( 'replaceWithChildrenElements' => array( $math ) ), 'Cannot replace a root element' ),
			'allow and unwrap'                => array(
				array(
					'elements'                    => array( $local_allow ),
					'replaceWithChildrenElements' => array( 'a' ),
				),
				'Cannot replace a root element or a listed element',
			),
			'remove and unwrap'               => array(
				array(
					'removeElements'              => array( 'a' ),
					'replaceWithChildrenElements' => array( 'a' ),
				),
				'Cannot replace a root element or a listed element',
			),
			'later unwrap conflict'           => array(
				array(
					'elements'                    => array( 'a' ),
					'replaceWithChildrenElements' => array( 'p', 'a' ),
				),
				'replaceWithChildrenElements[1]',
			),
			'later local allow conflict'      => array(
				array(
					'elements'   => array( 'p', $later_allow ),
					'attributes' => array( 'href' ),
				),
				'elements[1][attributes][1]',
			),
			'later local removal conflict'    => array(
				array(
					'elements'   => array( 'p', $later_remove ),
					'attributes' => array( 'title' ),
				),
				'elements[1][removeAttributes][1]',
			),
			'later duplicate removal'         => array(
				array(
					'elements'         => array( 'p', $later_remove ),
					'removeAttributes' => array( 'href' ),
				),
				'elements[1][removeAttributes][1]',
			),
			'later list conflict'             => array(
				array( 'elements' => array( 'p', $local_allow + $local_remove ) ),
				'elements[1][attributes] and elements[1][removeAttributes]',
			),
			'data without allow list'         => array( array( 'dataAttributes' => false ), 'dataAttributes requires an attributes list' ),
			'duplicate data attribute'        => array(
				array(
					'attributes'     => array( 'data-x' ),
					'dataAttributes' => true,
				),
				'A data attribute cannot be listed',
			),
			'duplicate allow'                 => array(
				array(
					'attributes' => array( 'href' ),
					'elements'   => array( $local_allow ),
				),
				'A locally allowed attribute',
			),
			'remove outside allow list'       => array(
				array(
					'attributes' => array(),
					'elements'   => array( $local_remove ),
				),
				'Locally removed attributes',
			),
			'duplicate removal'               => array(
				array(
					'removeAttributes' => array( 'title' ),
					'elements'         => array( $local_remove ),
				),
				'Conflicting attribute lists',
			),
			'local allow and global removal'  => array(
				array(
					'removeAttributes' => array( 'href' ),
					'elements'         => array( $local_allow ),
				),
				'A locally allowed attribute',
			),
			'both local lists without global' => array( array( 'elements' => array( $local_allow + $local_remove ) ), 'Conflicting attribute lists' ),
		);
	}
}
