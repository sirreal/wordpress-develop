<?php
/**
 * Tests for replacing the contents of an element with the HTML Processor.
 *
 * @package WordPress
 * @subpackage HTML-API
 */

/**
 * @group html-api
 *
 * @covers WP_HTML_Processor::set_inner_html
 */
class Tests_HtmlApi_WpHtmlProcessor_SetInnerHtml extends WP_UnitTestCase {
	/**
	 * @dataProvider data_replaces_contents
	 *
	 * @param string $html        Original HTML.
	 * @param string $target      Name of the element to update.
	 * @param string $replacement New contents.
	 * @param string $expected    Updated HTML.
	 */
	public function test_replaces_contents( string $html, string $target, string $replacement, string $expected ): void {
		$processor = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $processor->next_tag( $target ) );
		$this->assertTrue( $processor->set_inner_html( $replacement ) );
		$this->assertSame( $expected, $processor->get_updated_html() );
		$this->assertSame( $target, $processor->get_tag() );
		$this->assertFalse( $processor->is_tag_closer() );
	}

	/**
	 * @return array[]
	 */
	public static function data_replaces_contents(): array {
		return array(
			'Nested elements of the same name'   => array(
				'<DIV id=one><div>old</div>text</DIV><div>after</div>',
				'DIV',
				'<div class=new>&#65;</div>',
				'<DIV id=one><div class=new>&#65;</div></DIV><div>after</div>',
			),
			'Clear contents'                     => array( '<p><em>old</em></p>', 'P', '', '<p></p>' ),
			'Insert into an empty element'       => array( '<p></p>', 'P', '0', '<p>0</p>' ),
			'Implied end tag before a sibling'   => array( '<ul><li>one<li>two</ul>', 'LI', 'first', '<ul><li>first<li>two</ul>' ),
			'Implied end tag at end of input'    => array( '<div>old', 'DIV', '<span>new</span>', '<div><span>new</span>' ),
			'Implied end tags inside the target' => array( '<div>x</div>', 'DIV', '<p>one<p>two', '<div><p>one<p>two</div>' ),
			'Apparent end tag in a comment'      => array( '<div><!-- </div> -->old</div>', 'DIV', 'new', '<div>new</div>' ),
			'Apparent end tag in text'           => array( '<div>x</div>', 'DIV', '<textarea></div></textarea>', '<div><textarea></div></textarea></div>' ),
			'Formatting inside a link'           => array( '<a href="/">old</a>', 'A', '<em>text</em>', '<a href="/"><em>text</em></a>' ),
			'Self-closing child in SVG'          => array( '<svg><g></g></svg>', 'SVG', '<path />', '<svg><path /></svg>' ),
			'Ignored BODY in a template'         => array( '<div>x</div>', 'DIV', '<template><body lang=en></template>', '<div><template><body lang=en></template></div>' ),
			'Implied end of a table cell'        => array(
				'<table><tr><td>old<td>second</table>',
				'TD',
				'<b>first</b>',
				'<table><tr><td><b>first</b><td>second</table>',
			),
			'Implied table body'                 => array( '<table></table>', 'TABLE', '<tr><td>x</td></tr>', '<table><tr><td>x</td></tr></table>' ),
		);
	}

	/**
	 * @dataProvider data_rejects_changes_outside_element
	 *
	 * @param string $html        Original HTML.
	 * @param string $target      Name of the element to update.
	 * @param string $replacement Proposed contents.
	 */
	public function test_rejects_changes_outside_element( string $html, string $target, string $replacement ): void {
		$processor = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $processor->next_tag( $target ) );
		$breadcrumbs = $processor->get_breadcrumbs();

		$this->assertFalse( $processor->set_inner_html( $replacement ) );
		$this->assertSame( $html, $processor->get_updated_html() );
		$this->assertSame( $breadcrumbs, $processor->get_breadcrumbs() );
		$this->assertFalse( $processor->is_tag_closer() );
		$this->assertNull( $processor->get_last_error() );
	}

	/**
	 * @return array[]
	 */
	public static function data_rejects_changes_outside_element(): array {
		return array(
			'Close and reopen at the same depth'         => array( '<div>x</div>', 'DIV', '</div><div>' ),
			'Close an ancestor'                          => array( '<main><span>x</span></main>', 'SPAN', '</main>' ),
			'Close the paragraph implicitly'             => array( '<p>x</p>', 'P', '<div>new</div>' ),
			'Close an ancestor link implicitly'          => array( '<a><span>x</span></a>', 'SPAN', '<a>new</a>' ),
			'End a list item across a button'            => array( '<ul><li><button>x</button>after</li></ul>', 'BUTTON', '</li>' ),
			'Remove a list item end tag across a button' => array( '<ul><li><button></li></button>after</li></ul>', 'BUTTON', 'x' ),
			'Start a sibling cell'                       => array( '<table><tr><td>x</td></tr></table>', 'TD', '<td>new' ),
			'Foster parent text before the table'        => array( '<table></table>', 'TABLE', 'new' ),
			'Leave a nested element open'                => array( '<div>x</div>after', 'DIV', '<div>new' ),
			'Continue formatting after the element'      => array( '<div>x</div>after', 'DIV', '<b>new' ),
			'Remove formatting from following text'      => array( '<div><b>x</div>after', 'DIV', 'new' ),
			'Ignore a following form'                    => array( '<div>x</div><form></form>', 'DIV', '<form>' ),
			'Allow a previously ignored form'            => array( '<div><form></div><form></form>', 'DIV', 'new' ),
			'Clear an out-of-scope form pointer'         => array(
				'<form><table><tr><td>x</td></tr></table><form id=second></form>',
				'TD',
				'</form>',
			),
			'Incomplete markup after the target'         => array( '<div>x</div><i', 'DIV', 'new' ),
			'End an ancestor form'                       => array( '<form><div>x</div><input></form>', 'DIV', '</form>' ),
			'Consume following markup in a comment'      => array( '<div>x</div><p>after</p>', 'DIV', '<!--' ),
			'Consume the end tag in an attribute'        => array( '<div>x</div><p>after</p>', 'DIV', '<span title="' ),
			'Incomplete original content'                => array( '<div><span title="', 'DIV', 'new' ),
			'Leave the SVG namespace'                    => array( '<svg></svg>', 'SVG', '<p>new</p>' ),
			'Update selected content outside the option' => array(
				'<select><button><selectedcontent></selectedcontent></button><option selected>x</option></select>',
				'OPTION',
				'new',
			),
		);
	}

	/**
	 * @dataProvider data_rejects_document_changes
	 *
	 * @param string $html        Original document.
	 * @param string $replacement Proposed DIV contents.
	 */
	public function test_rejects_document_changes( string $html, string $replacement ): void {
		$processor = WP_HTML_Processor::create_full_parser( $html );
		$this->assertTrue( $processor->next_tag( 'DIV' ) );
		$this->assertFalse( $processor->set_inner_html( $replacement ) );
		$this->assertSame( $html, $processor->get_updated_html() );
		$this->assertNull( $processor->get_last_error() );
	}

	/**
	 * @return array[]
	 */
	public static function data_rejects_document_changes(): array {
		return array(
			'Add attributes to HTML'               => array( '<!doctype html><html><body><div>x</div>', '<html lang=en>' ),
			'Add attributes to BODY'               => array( '<!doctype html><body><div>x</div>', '<body class=new>' ),
			'Remove attributes from HTML'          => array( '<!doctype html><html><body><div><html lang=en></div>', 'new' ),
			'Remove attributes from BODY'          => array( '<!doctype html><body><div><body class=old></div>', 'new' ),
			'Move a comment outside BODY'          => array( '<!doctype html><body><div>x</div>', '</body><!-- after -->' ),
			'Allow a frameset to replace the body' => array( '<!doctype html><div>x</div><frameset></frameset>', ' ' ),
		);
	}

	/**
	 * @dataProvider data_rejects_unsupported_elements
	 *
	 * @param string $html   Original HTML.
	 * @param string $target Name of the element to update.
	 */
	public function test_rejects_unsupported_elements( string $html, string $target ): void {
		$processor = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $processor->next_tag( $target ) );
		$this->assertFalse( $processor->set_inner_html( 'new' ) );
		$this->assertSame( $html, $processor->get_updated_html() );
	}

	/**
	 * @return array[]
	 */
	public static function data_rejects_unsupported_elements(): array {
		return array(
			'Void element'                 => array( '<br>', 'BR' ),
			'Self-closing foreign element' => array( '<svg><path /></svg>', 'PATH' ),
			'Raw text'                     => array( '<style>body{}</style>', 'STYLE' ),
			'Script data'                  => array( '<script>1</script>', 'SCRIPT' ),
			'Escapable raw text'           => array( '<textarea>x</textarea>', 'TEXTAREA' ),
			'Implied element'              => array( '<table><tr><td>x</td></tr></table>', 'TBODY' ),
		);
	}

	public function test_requires_an_opening_tag(): void {
		$html      = '<div>x</div>';
		$processor = WP_HTML_Processor::create_fragment( $html );
		$this->assertFalse( $processor->set_inner_html( 'new' ), 'Before scanning.' );
		$this->assertTrue( $processor->next_tag( 'DIV' ) );
		$this->assertTrue( $processor->next_token() );
		$this->assertSame( '#text', $processor->get_token_type() );
		$this->assertFalse( $processor->set_inner_html( 'new' ), 'On a text node.' );
		$this->assertTrue( $processor->next_token() );
		$this->assertTrue( $processor->is_tag_closer() );
		$this->assertFalse( $processor->set_inner_html( 'new' ), 'On a closing tag.' );
		$this->assertFalse( $processor->next_token() );
		$this->assertFalse( $processor->set_inner_html( 'new' ), 'After scanning.' );
		$this->assertSame( $html, $processor->get_updated_html() );
	}

	public function test_continues_into_replacement_in_full_document(): void {
		$processor = WP_HTML_Processor::create_full_parser( '<!doctype html><body><div></div><p>after</p></body>' );
		$this->assertTrue( $processor->next_tag( 'DIV' ) );
		$this->assertTrue( $processor->add_class( 'updated' ) );
		$this->assertTrue( $processor->set_inner_html( 'first' ) );
		$this->assertTrue( $processor->set_inner_html( '<em>second</em>' ) );
		$this->assertTrue( $processor->next_token() );
		$this->assertSame( array( 'HTML', 'BODY', 'DIV', 'EM' ), $processor->get_breadcrumbs() );
		$this->assertTrue( $processor->next_tag() );
		$this->assertSame( array( 'HTML', 'BODY', 'P' ), $processor->get_breadcrumbs() );
		$this->assertSame(
			'<!doctype html><body><div class="updated"><em>second</em></div><p>after</p></body>',
			$processor->get_updated_html()
		);
	}

	public function test_rejection_preserves_pending_edits_and_cursor(): void {
		$processor = WP_HTML_Processor::create_fragment( '<div><span>old</span></div>' );
		$this->assertTrue( $processor->next_tag( 'DIV' ) );
		$this->assertTrue( $processor->set_attribute( 'id', 'updated' ) );
		$this->assertFalse( $processor->set_inner_html( '</div>' ) );
		$this->assertSame( '<div id="updated"><span>old</span></div>', $processor->get_updated_html() );
		$this->assertSame( 'updated', $processor->get_attribute( 'id' ) );
		$this->assertTrue( $processor->next_token() );
		$this->assertSame( array( 'HTML', 'BODY', 'DIV', 'SPAN' ), $processor->get_breadcrumbs() );
	}

	public function test_releases_only_bookmarks_in_replaced_contents(): void {
		$processor = WP_HTML_Processor::create_fragment( '<div><p>old</p></div><span id=after></span>' );
		foreach ( array( 'DIV', 'P', 'SPAN' ) as $tag ) {
			$this->assertTrue( $processor->next_tag( $tag ) );
			$this->assertTrue( $processor->set_bookmark( $tag ) );
		}

		$this->assertTrue( $processor->seek( 'DIV' ) );
		$this->assertFalse( $processor->set_inner_html( '</div>' ) );
		$this->assertTrue( $processor->has_bookmark( 'P' ) );

		$this->assertTrue( $processor->set_inner_html( 'new' ) );
		$this->assertFalse( $processor->has_bookmark( 'P' ) );
		$this->assertTrue( $processor->has_bookmark( 'SPAN' ) );
		$this->assertTrue( $processor->seek( 'SPAN' ) );
		$this->assertSame( 'after', $processor->get_attribute( 'id' ) );
		$this->assertTrue( $processor->has_bookmark( 'DIV' ) );
		$this->assertTrue( $processor->seek( 'DIV' ) );
		$this->assertTrue( $processor->next_token() );
		$this->assertSame( 'new', $processor->get_modifiable_text() );
	}
}
