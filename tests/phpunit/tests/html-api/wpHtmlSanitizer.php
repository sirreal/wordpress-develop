<?php
/**
 * Tests for HTML fragment sanitization.
 *
 * @package WordPress
 * @subpackage HTML-API
 * @since 7.3.0
 *
 * @group html-api
 * @covers WP_HTML_Sanitizer::sanitize
 */
class Tests_HtmlApi_WpHtmlSanitizer extends WP_UnitTestCase {
	/**
	 * @dataProvider data_fragments
	 *
	 * @param string       $html     Input fragment.
	 * @param string       $expected Serialized result.
	 * @param string|array $config   Sanitizer configuration.
	 */
	public function test_sanitizes_fragment( string $html, string $expected, $config = 'default' ): void {
		$actual = WP_HTML_Sanitizer::sanitize( $html, $config );
		$this->assertSame( $expected, $actual );
		$this->assertSame( $expected, WP_HTML_Sanitizer::sanitize( $actual, $config ), 'Sanitizing the output changed it.' );
	}

	/**
	 * @return array[]
	 */
	public static function data_fragments(): array {
		return array(
			'empty input'                   => array( '', '' ),
			'empty result'                  => array( '<script>text</script>', '' ),
			'implicit end tags'             => array(
				'<UL><Li>one<li>two',
				'<ul><li>one</li><li>two</li></ul>',
			),
			'implied elements'              => array(
				'<table><td>x',
				'<table><tbody><tr><td>x</td></tr></tbody></table>',
			),
			'remove implied element'        => array(
				'<table><td>x</table>after',
				'<table></table>after',
				array( 'removeElements' => array( 'tbody' ) ),
			),
			'removed subtree with siblings' => array(
				'<div>before<x><x>1</x><b>2</b></x><br>after</div>',
				'<div>before<br>after</div>',
			),
			'siblings of removed subtree'   => array(
				'<a><svg><desc>before<span><em></em><b>removed</b></span>after</desc></svg></a>',
				'<svg><desc>beforeafter</desc></svg>',
				array(
					'replaceWithChildrenElements' => array( 'a' ),
					'removeElements'              => array( 'span' ),
				),
			),
			'discard void and atomic tags'  => array(
				'<b>a<img>b<script>hidden</script>c</b>',
				'<b>abc</b>',
			),
			'unsafe configuration'          => array(
				'<a href="Jav&#x41;Script&colon;" onclick="">one</a><script>two</script>',
				'<a>one</a>',
				array(
					'elements'       => array( 'a', 'script' ),
					'attributes'     => array( 'href', 'onclick' ),
					'javascriptURLs' => true,
				),
			),
			'local event handler'           => array(
				'<a onclick="" title="x">one</a>',
				'<a title="x">one</a>',
				array(
					'elements' => array(
						array(
							'name'       => 'a',
							'attributes' => array( 'onclick', 'title' ),
						),
					),
				),
			),
			'unsafe element unwrapping'     => array(
				'<object>hidden</object><b>visible</b>',
				'<b>visible</b>',
				array( 'replaceWithChildrenElements' => array( 'object' ) ),
			),
			'SVG links and animations'      => array(
				'<svg><use/><a xlink:href="j&#97;VaScRipt&colon;" href="#id">ok</a><animate attributeName="xlink:href"/></svg>',
				'<svg><a href="#id">ok</a><animate></animate></svg>',
				array(),
			),
			'MathML links'                  => array(
				'<math><mrow href="JaVa&Tab;Script&colon;">a</mrow></math>',
				'<math><mrow>a</mrow></math>',
				array(),
			),
			'unwrap and filter children'    => array(
				'<div>a<span><b id=x>b<script>c</script></b></span>d</div>',
				'a<b>b</b>d',
				array(
					'elements'                    => array( 'b' ),
					'replaceWithChildrenElements' => array( 'div', 'span' ),
					'attributes'                  => array(),
				),
			),
			'template has no children'      => array(
				'<div><template><p>inert</p></template>after</div>',
				'<div>after</div>',
				array( 'replaceWithChildrenElements' => array( 'template' ) ),
			),
			'filter template contents'      => array(
				'<template><p>inert<script>text</script></p></template>',
				'<template><p>inert</p></template>',
				array(),
			),
			'template at fragment root'     => array(
				'<template shadowRootMode=open FoR=x title=y>one</template>',
				'<template title="y">one</template>',
				array(),
			),
			'template parent unwrapped'     => array(
				'<div><span><template shadowrootmode=open for=x>one</template></span></div>',
				'<div><template>one</template></div>',
				array( 'replaceWithChildrenElements' => array( 'span' ) ),
			),
			'template parent retained'      => array(
				'<div><template shadowrootmode=open for=x>one</template></div><label for=x>two</label>',
				'<div><template shadowrootmode="open" for="x">one</template></div><label for="x">two</label>',
				array(),
			),
			'SVG patch marker'              => array(
				'<div><svg><?marker name="m"?></svg><template for=m><circle></circle></template></div>',
				'<div><svg><?marker name="m"?></svg><template><circle></circle></template></div>',
				array( 'processingInstructions' => array( 'marker' ) ),
			),
			'SVG patch range'               => array(
				'<div><svg><?start name="m"?><?end ?></svg><template for=m><g></g></template></div>',
				'<div><svg><?start name="m"?><?end ?></svg><template><g></g></template></div>',
				array( 'removeProcessingInstructions' => array( 'marker' ) ),
			),
			'MathML patch marker'           => array(
				'<div><math><?marker name="m"?></math><template for=m><mi>x</mi></template></div>',
				'<div><math><?marker name="m"?></math><template><mi>x</mi></template></div>',
				array( 'processingInstructions' => array( 'marker' ) ),
			),
			'MathML patch range'            => array(
				'<div><math><?start name="m"?><?end ?></math><template for=m><mi>x</mi></template></div>',
				'<div><math><?start name="m"?><?end ?></math><template><mi>x</mi></template></div>',
				array( 'removeProcessingInstructions' => array() ),
			),
			'only range markers'            => array(
				'<div><?start name="m"?><?end ?><template for=m>one</template><label for=x>two</label></div>',
				'<div><?start name="m"?><?end ?><template>one</template><label for="x">two</label></div>',
				array( 'processingInstructions' => array( 'start', 'end' ) ),
			),
			'patch markers removed'         => array(
				'<div><?marker name="m"?><template for=m>one</template></div>',
				'<div><template for="m">one</template></div>',
				array( 'removeProcessingInstructions' => array( 'marker', 'start' ) ),
			),
			'noscript parent closed'        => array( '<div><noscript></div><b>y</b>', '<div></div><b>y</b>' ),
			'noscript closer in comment'    => array( '<noscript><!--</noscript><b>x</b>-->', '' ),
			'remove noscript directly'      => array(
				'<noscript><p>one</p></noscript>two',
				'two',
				array( 'removeElements' => array( 'noscript' ) ),
			),
			'removed noscript'              => array(
				'<div><noscript>one</noscript></div>two',
				'two',
				array(
					'removeElements'              => array( 'div' ),
					'replaceWithChildrenElements' => array( 'noscript' ),
				),
			),
			'data attributes omitted'       => array(
				'<p data-x="one">two</p>',
				'<p>two</p>',
				array( 'attributes' => array() ),
			),
			'unserializable attribute'      => array(
				'<p a"b=x title=y>one</p>',
				'<p title="y">one</p>',
				array(),
			),
			'first attribute value'         => array(
				'<p title=one TITLE=two>Text</p>',
				'<p title="one">Text</p>',
			),
			'attribute and text escaping'   => array(
				'<p title="&quot;&amp;&#13;\'">&lt;b&gt; &amp;lt;\'</p>',
				'<p title="&quot;&amp;&#xD;&apos;">&lt;b&gt; &amp;lt;&apos;</p>',
			),
			'preformatted leading newline'  => array( "<pre>\n\nx</pre>", "<pre>\n\nx</pre>" ),
			'listing leading newline'       => array( "<listing>\n\nx</listing>", "<listing>\n\nx</listing>", array() ),
			'retained title'                => array(
				'<title>&amp;amp;<b>one</b></title>',
				'<title>&amp;amp;&lt;b&gt;one&lt;/b&gt;</title>',
			),
			'RCDATA'                        => array(
				'<textarea disabled>&lt;b&gt;</textarea>',
				"<textarea disabled=\"\">\n&lt;b&gt;</textarea>",
				array(),
			),
			'unwrap RCDATA and raw text'    => array(
				'<title>a&amp;b<b></title><xmp>a&amp;b<b></xmp>',
				'a&amp;b&lt;b&gt;a&amp;amp;b&lt;b&gt;',
				array( 'replaceWithChildrenElements' => array( 'title', 'xmp' ) ),
			),
			'retained raw text'             => array(
				'<xmp>A & B</xmp>',
				'<xmp>A & B</xmp>',
				array(),
			),
			'other raw text elements'       => array(
				'<style>a&b</style><noembed>x&amp;</noembed><noframes>y&z</noframes>',
				'<style>a&b</style><noembed>x&amp;</noembed><noframes>y&z</noframes>',
				array(),
			),
			'foreign content'               => array(
				'<svg viewbox="0 0 1 1"><lineargradient/><text><![CDATA[<&]]></text></svg>',
				'<svg viewBox="0 0 1 1"><linearGradient></linearGradient><text>&lt;&amp;</text></svg>',
				array(),
			),
			'foreign CDATA'                 => array(
				'<svg><g><![CDATA[a > b]]></g></svg>',
				'<svg><g>a &gt; b</g></svg>',
				array(),
			),
			'CDATA inside a comment'        => array(
				'<svg><desc><!--[CDATA[x]]--></desc></svg>',
				'<svg><desc><!--[CDATA[x]]--></desc></svg>',
				array( 'comments' => true ),
			),
			'HTML CDATA lookalike'          => array(
				'<![CDATA[x]]>',
				'<!--[CDATA[x]]-->',
				array( 'comments' => true ),
			),
			'removed select'                => array(
				'<select><math></math></select><svg></svg>',
				'<svg></svg>',
				array( 'removeElements' => array( 'select' ) ),
			),
			'unwrapped select'              => array(
				'<select><svg><title>one</title></svg></select>',
				'<svg><title>one</title></svg>',
				array( 'replaceWithChildrenElements' => array( 'select' ) ),
			),
			'foreign select and sibling'    => array(
				'<select></select><svg><select><svg></svg></select></svg>',
				'<select></select><svg><select><svg></svg></select></svg>',
				array(),
			),
			'XMLNS attribute'               => array(
				'<svg xmlns="http://www.w3.org/2000/svg"></svg>',
				'<svg xmlns="http://www.w3.org/2000/svg"></svg>',
				array(
					'attributes' => array(
						array(
							'name'      => 'xmlns',
							'namespace' => 'http://www.w3.org/2000/xmlns/',
						),
					),
				),
			),
			'adjusted attributes'           => array(
				'<svg xml:lang="en"><a xlink:href="#id" href="#other">link</a></svg>',
				'<svg xml:lang="en"><a xlink:href="#id">link</a></svg>',
				array(
					'attributes' => array(
						array(
							'name'      => 'lang',
							'namespace' => 'http://www.w3.org/XML/1998/namespace',
						),
						array(
							'name'      => 'href',
							'namespace' => 'http://www.w3.org/1999/xlink',
						),
					),
				),
			),
			'NUL in HTML text'              => array( "<p>a\0b</p>", '<p>ab</p>' ),
			'funky comment'                 => array( '</#x>', '<!--#x-->', array( 'comments' => true ) ),
			'instructions off by default'   => array( '<?example x?>', '', array( 'comments' => true ) ),
			'instruction at first closer'   => array(
				'<?example a > b?>',
				'<?example a ?> b?&gt;',
				array( 'processingInstructions' => array( 'example' ) ),
			),
			'comments and instructions'     => array(
				'<!--one--><?example two?><?other three?>',
				'<!--one--><?example two?>',
				array(
					'comments'               => true,
					'processingInstructions' => array( 'example' ),
				),
			),
		);
	}

	/**
	 * An independent HTML parser should see the same namespace change at an SVG integration point.
	 *
	 * @requires PHP >= 8.4
	 */
	public function test_reparsed_element_namespaces(): void {
		if ( ! class_exists( Dom\HTMLDocument::class ) ) {
			$this->markTestSkipped( 'The DOM extension is required to reparse HTML.' );
		}

		$html = WP_HTML_Sanitizer::sanitize( '<svg><foreignObject><p>text</p></foreignObject></svg>', array() );
		$this->assertNotNull( $html );

		$document = Dom\HTMLDocument::createFromString( "<!DOCTYPE html><body>{$html}", LIBXML_NOERROR );
		$outer    = $document->getElementsByTagNameNS( 'http://www.w3.org/2000/svg', 'foreignObject' )->item( 0 );
		$this->assertNotNull( $outer );
		$this->assertCount( 1, $outer->getElementsByTagNameNS( 'http://www.w3.org/1999/xhtml', 'p' ) );
	}

	/**
	 * Compare elements, attributes and text after parsing the output with two HTML parsers.
	 *
	 * @requires PHP >= 8.4
	 */
	public function test_fragment_elements_match_dom(): void {
		if ( ! class_exists( Dom\HTMLDocument::class ) || ! class_exists( Dom\AdjacentPosition::class ) ) {
			$this->markTestSkipped( 'The DOM extension is required to reparse HTML.' );
		}

		$namespaces = array(
			'html' => 'http://www.w3.org/1999/xhtml',
			'svg'  => 'http://www.w3.org/2000/svg',
			'math' => 'http://www.w3.org/1998/Math/MathML',
		);
		foreach ( self::data_fragments() as $case => $args ) {
			$html = WP_HTML_Sanitizer::sanitize( $args[0], $args[2] ?? 'default' );
			$this->assertNotNull( $html, $case );

			// A traversal of the document omits the separate template contents.
			if ( str_contains( $html, '<template' ) ) {
				continue;
			}

			$body = Dom\HTMLDocument::createFromString( '<!DOCTYPE html><body>' )->body;
			$body->insertAdjacentHTML( Dom\AdjacentPosition::BeforeEnd, $html );
			$processor = WP_HTML_Processor::create_fragment( $html );
			$elements  = $body->getElementsByTagName( '*' );
			$index     = 0;
			$text      = '';
			while ( $processor->next_token() ) {
				$type = $processor->get_token_type();
				if ( '#text' === $type || '#cdata-section' === $type ) {
					$text .= $processor->get_modifiable_text();
				}
				if ( '#tag' !== $type || $processor->is_tag_closer() ) {
					continue;
				}

				$text   .= $processor->get_modifiable_text();
				$element = $elements->item( $index++ );
				$this->assertNotNull( $element, $case );
				$this->assertSame( $element->nodeName, $processor->get_qualified_tag_name(), $case );
				$this->assertSame( $element->lookupNamespaceURI( null ), $namespaces[ $processor->get_namespace() ], $case );

				$names = $element->getAttributeNames();
				$this->assertCount( count( $names ), $processor->get_attribute_names_with_prefix( '' ) ?? array(), $case );
				foreach ( $names as $name ) {
					$this->assertSame( $element->getAttribute( $name ), $processor->get_attribute( $name ), $case );
					if ( 'xml:lang' === $name && 'svg' === $processor->get_namespace() ) {
						$this->assertSame( $processor->get_attribute( $name ), $element->getAttributeNS( 'http://www.w3.org/XML/1998/namespace', 'lang' ), $case );
					}
				}
			}
			$this->assertCount( $index, $elements, $case );
			$this->assertSame( $body->textContent, $text, $case );
		}
	}

	/**
	 * The fragment has two context elements, HTML and BODY.
	 */
	public function test_nesting_limit_applies_to_output(): void {
		$fragment = str_repeat( '<div>', 510 ) . str_repeat( '</div>', 510 );
		$deeper   = "<section>{$fragment}</section>";

		$this->assertSame( $fragment, WP_HTML_Sanitizer::sanitize( $fragment ) );
		$this->assertNull( WP_HTML_Sanitizer::sanitize( $deeper ) );
		$this->assertSame( $fragment, WP_HTML_Sanitizer::sanitize( $deeper, array( 'replaceWithChildrenElements' => array( 'section' ) ) ) );
	}

	/**
	 * Void, atomic and closed elements leave the output depth unchanged for siblings.
	 */
	public function test_output_depth_at_boundary(): void {
		$open  = str_repeat( '<div>', 509 );
		$close = str_repeat( '</div>', 509 );
		$html  = $open . '<br><title>one</title><b>two</b><br>' . $close;

		$this->assertSame( $html, WP_HTML_Sanitizer::sanitize( $html ) );
		$this->assertNull( WP_HTML_Sanitizer::sanitize( $open . '<b><br></b>' . $close ) );
	}

	/**
	 * The input limit counts every element, including removed and unwrapped ancestors.
	 */
	public function test_input_nesting_limit(): void {
		$fragment = str_repeat( '<div>', 1022 ) . 'text' . str_repeat( '</div>', 1022 );
		$deeper   = "<div>{$fragment}</div>";
		$remove   = array( 'removeElements' => array( 'div' ) );
		$unwrap   = array( 'replaceWithChildrenElements' => array( 'div' ) );

		$this->assertSame( '', WP_HTML_Sanitizer::sanitize( $fragment, $remove ) );
		$this->assertSame( 'text', WP_HTML_Sanitizer::sanitize( $fragment, $unwrap ) );
		$this->assertNull( WP_HTML_Sanitizer::sanitize( $deeper, $remove ) );
		$this->assertNull( WP_HTML_Sanitizer::sanitize( $deeper, $unwrap ) );
	}

	/**
	 * @dataProvider data_rejected_fragments
	 *
	 * @param string       $html   Input fragment.
	 * @param string|array $config Sanitizer configuration.
	 */
	public function test_rejects_entire_fragment( string $html, $config = 'default' ): void {
		$this->assertNull( WP_HTML_Sanitizer::sanitize( '<p>before</p>' . $html, $config ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_rejected_fragments(): array {
		return array(
			'invalid UTF-8'                => array( "\xff" ),
			'incomplete tag'               => array( '<div><span' ),
			'incomplete comment'           => array( '<!--' ),
			'unsupported parser input'     => array( '<plaintext>text' ),
			// The processor stops at foster parenting. With support the result would be <div>X</div>.
			'unsupported foster parenting' => array(
				'<div><table>X</table></div>',
				array( 'removeElements' => array( 'table' ) ),
			),
			// With foster parenting during sanitization the result would be <div>AX</div>.
			'foster parenting on unwrap'   => array(
				'<div><table><tr><td>A</td></tr>X</table></div>',
				array( 'replaceWithChildrenElements' => array( 'table', 'tbody', 'tr', 'td' ) ),
			),
			// With the adoption agency algorithm during sanitization the result would be <b>12</b><b></b>3.
			'adoption agency on unwrap'    => array(
				'<b>1<div>2</b>3</div>',
				array( 'replaceWithChildrenElements' => array( 'div' ) ),
			),
			'scripting-dependent parsing'  => array( '<noscript>x</noscript>', array() ),
			'unwrapped noscript'           => array(
				'<noscript>one</noscript>',
				array( 'replaceWithChildrenElements' => array( 'noscript' ) ),
			),
			'SVG in select'                => array( '<select><svg></svg></select>', array() ),
			'SVG textarea in select'       => array( '<select><svg><textarea>one</textarea></svg></select>', array() ),
			'CDATA in SVG description'     => array( '<svg><desc><![CDATA[a > b]]></desc></svg>' ),
			'CDATA in MathML token'        => array( '<math><mi><![CDATA[x]]></mi></math>', array( 'comments' => true ) ),
			'CDATA inside removed parent'  => array(
				'<div><svg><desc><![CDATA[x]]></desc></svg></div>',
				array( 'removeElements' => array( 'div' ) ),
			),
			'MathML in select'             => array( '<select><option><math><mi>x</mi></math></option></select>', array() ),
			'raw text markup'              => array( '<xmp><b></xmp>', array() ),
			'unsafe element name'          => array( '<a"b>text</a"b>', array() ),
			'unwrapped ancestor closes'    => array(
				'<a>1<svg><desc><span><a>2</a>4</span>5</desc>6</svg>3',
				array( 'replaceWithChildrenElements' => array( 'a' ) ),
			),
			'removed descendant is open'   => array(
				'<a><svg><desc><span><a></a><b>removed</b></span></desc></svg>',
				array(
					'replaceWithChildrenElements' => array( 'a' ),
					'removeElements'              => array( 'span' ),
				),
			),
			'deeper descendant is open'    => array(
				'<a><math><mi><span><em><a></a></em><b>removed</b></span></mi></math>',
				array(
					'replaceWithChildrenElements' => array( 'a' ),
					'removeElements'              => array( 'span' ),
				),
			),
			'implied element on reparse'   => array(
				'<table><tr><td>x',
				array( 'replaceWithChildrenElements' => array( 'tbody' ) ),
			),
			'unwrap button inside p'       => array(
				'<p><button><div>x</div></button></p>',
				array( 'replaceWithChildrenElements' => array( 'button' ) ),
			),
			'removed annotation encoding'  => array(
				'<math><annotation-xml encoding="text/html"><div>x</div></annotation-xml></math>',
				array( 'attributes' => array() ),
			),
			'changed markup on reparse'    => array(
				'<svg><desc><p>x</p></desc></svg>',
				array(
					'replaceWithChildrenElements' => array(
						array(
							'name'      => 'desc',
							'namespace' => 'http://www.w3.org/2000/svg',
						),
					),
				),
			),
			'changed namespace on reparse' => array(
				'<svg><foreignObject><a>text</a></foreignObject></svg>',
				array(
					'replaceWithChildrenElements' => array(
						array(
							'name'      => 'foreignObject',
							'namespace' => 'http://www.w3.org/2000/svg',
						),
					),
				),
			),
		);
	}
}
