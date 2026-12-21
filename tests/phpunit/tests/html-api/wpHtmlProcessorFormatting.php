<?php
/**
 * Tests for misnested formatting elements in the HTML Processor.
 *
 * @package WordPress
 * @subpackage HTML-API
 *
 * @group html-api
 *
 * @coversDefaultClass WP_HTML_Processor
 */
class Tests_HtmlApi_WpHtmlProcessorFormatting extends WP_UnitTestCase {
	/**
	 * @covers ::run_adoption_agency_algorithm
	 * @covers ::reconstruct_active_formatting_elements
	 *
	 * @dataProvider data_misnested_formatting
	 *
	 * @param string $html     Input fragment.
	 * @param string $expected Serialization of the resulting tree.
	 */
	public function test_misnested_formatting( $html, $expected ) {
		$this->assertSame( $expected, WP_HTML_Processor::normalize( $html ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_misnested_formatting() {
		return array(
			'Each nested DIV opens after many adopted paragraphs' => array(
				'<b>' . str_repeat( '<div>' . str_repeat( '<i><p>x</i>y</p>', 257 ), 3 ) . '</div></div></div></b>',
				'<b>' . str_repeat( '<div>' . str_repeat( '<i></i><p><i>x</i>y</p>', 257 ), 3 ) . '</div></div></div></b>',
			),
			'Moving the DIV and its child P preserves the next P move' => array(
				'<b><section><i><div><u><p>x</u>y</p></i>z</div><em><p>a</em>b</p></b>c</section>',
				'<b></b><section><b><i></i><div><i><u></u><p><u>x</u>y</p></i>z</div><em></em><p><em>a</em>b</p></b>c</section>',
			),
			'The enclosing SECTION moves after many inner paragraphs' => array(
				'<b><section>' . str_repeat( '<i><p>x</i>y</p>', 300 ) . '</b>z</section>',
				'<b></b><section><b>' . str_repeat( '<i></i><p><i>x</i>y</p>', 300 ) . '</b>z</section>',
			),
			'BUTTON opens before the first P'              => array(
				'<b>1<button><p>2</b>3',
				'<b>1</b><button><b></b><p><b>2</b>3</p></button>',
			),
			'The next P closes the first P and moves out of B' => array(
				'<b><p>one<p>two</b>three',
				'<b><p>one</p></b><p><b>two</b>three</p>',
			),
			'Adoption after an explicit sibling close'     => array(
				'<b><div>one</div><div>two</b>three',
				'<b><div>one</div></b><div><b>two</b>three</div>',
			),
			'The inner P moves before the outer DIV'       => array(
				'<b><div><i><p>x</i>y</p></b>z</div>',
				'<b></b><div><b><i></i><p><i>x</i>y</p></b>z</div>',
			),
			'Reconstruct the same entries twice in list order' => array(
				'<p><b title=x><i>A<p>B<p>C</i>D</b>E',
				'<p><b title="x"><i>A</i></b></p><p><b title="x"><i>B</i></b></p><p><b title="x"><i>C</i>D</b>E</p>',
			),
			'Only the inner B is absent from the stack'    => array(
				'<b id=x><p><b id=y>A</p></b>B',
				'<b id="x"><p><b id="y">A</b></p>B</b>',
			),
			'OBJECT marker limits both adoption and reconstruction' => array(
				'<b>A<object><p><i>B</p></b>C</object>D',
				'<b>A<object><p><i>B</i></p><i>C</i></object>D</b>',
			),
			'An evicted B cannot adopt a DIV'              => array(
				'<b><b><b><b>1</b></b></b><div>2</b>3',
				'<b><b><b><b>1</b></b></b><div>23</div></b>',
			),
			'An evicted B still closes under the any other end tag rule' => array(
				'<b><b><b><b>1</b></b></b><span>2</b>3',
				'<b><b><b><b>1</b></b></b><span>2</span></b>3',
			),
			'Compare parsed attributes when limiting identical entries to three' => array(
				'<p><b title=a><b TITLE="&#97;"><b title=a><b title=a>x</p>y',
				'<p><b title="a"><b title="a"><b title="a"><b title="a">x</b></b></b></b></p><b title="a"><b title="a"><b title="a">y</b></b></b>',
			),
			'Each B adopts its own children across nested blocks' => array(
				'<b id=1>A<div>B<b id=2>C<div>D</b>E</b>F',
				'<b id="1">A</b><div><b id="1">B<b id="2">C</b></b><div><b id="1"><b id="2">D</b>E</b>F</div></div>',
			),
			'The inner loop counts SPAN but only copies formatting elements' => array(
				'<b><i><span><u><em><div>X</b>Y</div>Z',
				'<b><i><span><u><em></em></u></span></i></b><u><em><div><b>X</b>Y</div>Z</em></u>',
			),
			'Reconstruct EM inside and outside the adopted block' => array(
				'<b><i><div>A<em>B</b>C</div>D',
				'<b><i></i></b><i><div><b>A<em>B</em></b><em>C</em></div><em>D</em></i>',
			),
			'The eighth adoption leaves the replacement B open' => array(
				'<b>A' . str_repeat( '<div>', 8 ) . 'B</b>C',
				'<b>A</b>' . str_repeat( '<div><b></b>', 7 ) . '<div><b>BC</b>' . str_repeat( '</div>', 8 ),
			),
			'Reconstructed anchor around SVG DESC'         => array(
				'<p><a>1<p><svg><desc><a>2</a>3',
				'<p><a>1</a></p><p><a><svg><desc><a>2</a>3</desc></svg></a></p>',
			),
			'Reconstructed anchor around SELECT'           => array(
				'<p><a>1<p><select><a>2</a>3</select>4',
				'<p><a>1</a></p><p><a><select><a>2</a>3</select></a>4</p>',
			),
			'Nested anchor across an SVG integration point' => array(
				'<a><svg><foreignObject><a>inner</a></foreignObject></svg>outer</a>',
				'<a><svg><foreignObject><a>inner</a></foreignObject></svg></a>outer',
			),
			'The adopted block moves out of an anchor removed from the stack' => array(
				'<b><a><div><svg><foreignObject><a>x</a></foreignObject></svg>y</b>z',
				'<b><a></a></b><div><b><svg><foreignObject><a>x</a></foreignObject></svg>y</b>z</div>',
			),
			'Nested anchor across a SELECT scope boundary' => array(
				'<a><select><option>1<a>2</select>3',
				'<a><select><option>1<a>2</a></option></select></a><a>3</a>',
			),
			'A second A start tag triggers adoption'       => array(
				'<a href=x><i>A<div>B<a href=y>C</a>D',
				'<a href="x"><i>A</i></a><i><div><a href="x">B</a><a href="y">C</a>D</div></i>',
			),
			'A second NOBR start tag triggers adoption'    => array(
				'<nobr><em>A<div>B<nobr>C</nobr>D',
				'<nobr><em>A</em></nobr><em><div><nobr>B</nobr><nobr>C</nobr>D</div></em>',
			),
		);
	}

	/**
	 * @covers ::next_tag
	 * @covers ::get_attribute
	 * @covers ::get_attribute_names_with_prefix
	 * @covers ::class_list
	 */
	public function test_reconstructed_element_has_original_attributes() {
		$processor = WP_HTML_Processor::create_fragment( '<p><b class="x y" data-id="a&amp;b" data-id=2>A<p>B' );

		$this->assertTrue( $processor->next_tag( 'B' ) );
		$this->assertTrue( $processor->set_attribute( 'class', 'edited' ) );
		$this->assertTrue( $processor->remove_attribute( 'data-id' ) );
		$this->assertSame( '<p><b class="edited"  >A<p>B', $processor->get_updated_html() );
		$this->assertTrue( $processor->next_tag( array( 'class_name' => 'y' ) ) );
		$this->assertSame( array( 'x', 'y' ), iterator_to_array( $processor->class_list() ) );
		$this->assertSame( array( 'data-id' ), $processor->get_attribute_names_with_prefix( 'data-' ) );
		$this->assertSame( 'a&b', $processor->get_attribute( 'DATA-ID' ) );
		$this->assertFalse( $processor->set_attribute( 'data-id', 'other' ) );
		$this->assertTrue( $processor->next_token() );
		$this->assertSame( 'B', $processor->get_modifiable_text() );

		$reparsed = WP_HTML_Processor::create_fragment( $processor->get_updated_html() );
		$this->assertTrue( $reparsed->next_tag( 'B' ) );
		$this->assertTrue( $reparsed->next_tag( 'B' ) );
		$this->assertSame( 'edited', $reparsed->get_attribute( 'class' ) );
		$this->assertNull( $reparsed->get_attribute( 'data-id' ) );
	}

	/**
	 * @covers ::get_breadcrumbs
	 * @covers ::next_token
	 * @covers ::set_attribute
	 */
	public function test_adopted_block_keeps_its_source_position_and_reports_its_final_parent() {
		$processor = WP_HTML_Processor::create_fragment( '<b><i>A<div>B</b>C</div>D' );

		$this->assertTrue( $processor->next_tag( 'DIV' ) );
		$this->assertSame( array( 'HTML', 'BODY', 'I', 'DIV' ), $processor->get_breadcrumbs() );
		$this->assertTrue( $processor->set_attribute( 'id', 'moved' ) );
		$this->assertSame( '<b><i>A<div id="moved">B</b>C</div>D', $processor->get_updated_html() );

		$paths = array();
		while ( $processor->next_token() ) {
			if ( '#text' === $processor->get_token_type() ) {
				$paths[] = array( $processor->get_modifiable_text(), $processor->get_breadcrumbs() );
			}
		}

		$this->assertNull( $processor->get_last_error() );
		$this->assertSame(
			array(
				array( 'B', array( 'HTML', 'BODY', 'I', 'DIV', 'B', '#text' ) ),
				array( 'C', array( 'HTML', 'BODY', 'I', 'DIV', '#text' ) ),
				array( 'D', array( 'HTML', 'BODY', 'I', '#text' ) ),
			),
			$paths
		);
	}

	/**
	 * @covers ::next_token
	 * @covers ::seek
	 */
	public function test_lookahead_preserves_the_callers_cursor() {
		$processor = new class( '<!doctype html><b><div>X</b>Y</div>', WP_HTML_Processor::CONSTRUCTOR_UNLOCK_CODE ) extends WP_HTML_Processor {
			private function __clone() {}
		};

		$this->assertTrue( $processor->next_tag( 'DIV' ) );
		$this->assertTrue( $processor->set_bookmark( 'block' ) );
		$this->assertSame( array( 'HTML', 'BODY', 'DIV' ), $processor->get_breadcrumbs() );
		$this->assertTrue( $processor->next_token() );
		$this->assertSame( 'B', $processor->get_tag() );
		$this->assertTrue( $processor->seek( 'block' ) );
		$this->assertSame( array( 'HTML', 'BODY', 'DIV' ), $processor->get_breadcrumbs() );
		$this->assertTrue( $processor->next_token() );
		$this->assertSame( '<b>', $processor->serialize_token() );
		$this->assertTrue( $processor->next_token() );
		$this->assertSame( 'X', $processor->get_modifiable_text() );
	}

	/**
	 * @covers ::next_token
	 * @covers ::get_breadcrumbs
	 */
	public function test_lookahead_does_not_retain_bookmarks_for_reconstructed_entries() {
		$parser = new class( '', WP_HTML_Processor::CONSTRUCTOR_UNLOCK_CODE ) extends WP_HTML_Processor {
			const MAX_BOOKMARKS = 20;
		};

		// The B elements leave the stack before the inner SPAN elements open.
		$html = '<i><span>';
		for ( $i = 0; $i < 10; ++$i ) {
			$html .= "<b id={$i}>";
		}
		$html .= '</span><div>x' . str_repeat( '<span>', 10 ) . '</i>y';

		$processor = $parser::create_fragment( $html );
		$this->assertTrue( $processor->next_tag( 'DIV' ) );
		$this->assertSame( array( 'HTML', 'BODY', 'DIV' ), $processor->get_breadcrumbs() );
		$this->assertFalse( $processor->next_tag( 'DIV' ) );
		$this->assertNull( $processor->get_last_error() );
	}

	/**
	 * @covers ::next_token
	 * @covers ::get_last_error
	 */
	public function test_lookahead_preserves_events_before_unsupported_input() {
		// The outer I keeps the scan active until the PLAINTEXT token.
		$processor = WP_HTML_Processor::create_fragment( '<i><b><!--a--><div><!--b-->x</b><!--c--><plaintext>' );
		$events    = array();
		while ( $processor->next_token() ) {
			$events[] = $processor->serialize_token();
		}

		$this->assertSame( array( '<i>', '<b>', '<!--a-->', '</b>', '<div>', '<b>', '<!--b-->', 'x', '</b>', '<!--c-->' ), $events );
		$this->assertSame( WP_HTML_Processor::ERROR_UNSUPPORTED, $processor->get_last_error() );
	}

	/**
	 * @covers WP_HTML_Open_Elements::has_node_in_scope
	 */
	public function test_scope_distinguishes_copies_of_the_same_formatting_element() {
		$open  = new WP_HTML_Open_Elements();
		$outer = new WP_HTML_Token( null, 'B', false );
		$inner = new WP_HTML_Token( null, 'B', false );
		$open->push( $outer );
		$open->push( new WP_HTML_Token( '1', 'OBJECT', false ) );
		$open->push( $inner );

		$this->assertTrue( $open->has_element_in_scope( 'B' ) );
		$this->assertTrue( $open->has_node_in_scope( $inner ) );
		$this->assertFalse( $open->has_node_in_scope( $outer ) );
	}

	/**
	 * @covers ::next_token
	 * @covers ::get_breadcrumbs
	 */
	public function test_lookahead_respects_a_higher_bookmark_limit() {
		$parser = new class( '', WP_HTML_Processor::CONSTRUCTOR_UNLOCK_CODE ) extends WP_HTML_Processor {
			const MAX_BOOKMARKS = WP_HTML_Processor::MAX_BOOKMARKS + 10;
		};

		$html      = '<b>' . str_repeat( '<div>', WP_HTML_Processor::MAX_BOOKMARKS ) . '</b>';
		$processor = $parser::create_fragment( $html );
		$this->assertTrue( $processor->next_tag( 'DIV' ) );
		$this->assertSame( array( 'HTML', 'BODY', 'DIV' ), $processor->get_breadcrumbs() );
	}

	/**
	 * @covers WP_HTML_Open_Elements::has_p_in_button_scope
	 */
	public function test_adopted_paragraph_inside_button_scope() {
		$html = '<p>outer<button><b><p>inner</b></p></button>tail<p>next';
		$this->assertSame(
			'<p>outer<button><b></b><p><b>inner</b></p></button>tail</p><p>next</p>',
			WP_HTML_Processor::normalize( $html )
		);
	}

	/**
	 * @covers ::reconstruct_active_formatting_elements
	 */
	public function test_three_entry_limit_compares_the_parsed_tokens_before_edits() {
		$processor = WP_HTML_Processor::create_fragment( '<p><b class=x><b class=x><b class=x><b class=x></p>tail' );
		$this->assertTrue( $processor->next_tag( 'B' ) );
		$this->assertTrue( $processor->set_attribute( 'class', 'y' ) );
		$reparsed = WP_HTML_Processor::create_fragment( $processor->get_updated_html() );

		foreach ( array( $processor, $reparsed ) as $cursor ) {
			while ( $cursor->next_token() && '#text' !== $cursor->get_token_type() ) {
				continue;
			}
			$this->assertSame( 'tail', $cursor->get_modifiable_text() );
		}

		$this->assertSame( array( 'HTML', 'BODY', 'B', 'B', 'B', '#text' ), $processor->get_breadcrumbs() );
		$this->assertSame( array( 'HTML', 'BODY', 'B', 'B', 'B', 'B', '#text' ), $reparsed->get_breadcrumbs() );
	}

	/**
	 * @covers ::get_qualified_attribute_name
	 */
	public function test_qualified_attribute_name_on_reconstructed_opener_and_eof_closer() {
		$processor = WP_HTML_Processor::create_fragment( '<p><b class=x>one<p>two' );
		$this->assertTrue( $processor->next_tag( 'B' ) );
		$this->assertTrue( $processor->next_tag( 'B' ) );
		$this->assertSame( 'class', $processor->get_qualified_attribute_name( 'class' ) );
		$this->assertTrue( $processor->next_token() );
		$this->assertSame( 'two', $processor->get_modifiable_text() );
		$this->assertTrue( $processor->next_token() );
		$this->assertTrue( $processor->is_tag_closer() );
		$this->assertNull( $processor->get_qualified_attribute_name( 'class' ) );
	}
}
