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
			'Ignored token closes an SVG'        => array( '<div><svg><head></div>', 'SVG', 'x', '<div><svg>x<head></div>' ),
			'Leading newline in PRE'             => array( '<pre>old</pre>', 'PRE', "\nX", "<pre>\nX</pre>" ),
			'Ignored token closes a SELECT'      => array( '<select>x<select>after', 'SELECT', 'y', '<select>y<select>after' ),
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
			'List item end tag before the target'        => array( '<dl><dd><li><button></li><span>x</span>after</dd></dl>', 'SPAN', '<dt></dt>' ),
			'Remove an ancestor link across SVG'         => array( '<a><svg><foreignObject><span>x</span></foreignObject></svg>', 'SPAN', '<a>new</a>' ),
			'Start a sibling cell'                       => array( '<table><tr><td>x</td></tr></table>', 'TD', '<td>new' ),
			'Foster parent text before the table'        => array( '<table></table>', 'TABLE', 'new' ),
			'Leave a nested element open'                => array( '<div>x</div>after', 'DIV', '<div>new' ),
			'Continue formatting after the element'      => array( '<div>x</div>after', 'DIV', '<b>new' ),
			'Remove formatting from following text'      => array( '<div><b>x</div>after', 'DIV', 'new' ),
			// Active formatting prevents verification even when no later text requires reconstruction.
			'Leave formatting active at end of input'    => array( '<div>x</div>', 'DIV', '<b>new' ),
			'Remove active formatting before a comment'  => array( '<div><i>x</div><!-- next -->', 'DIV', 'new' ),
			'Remove the form owner of a later input'     => array( '<div><form>x</div><input>', 'DIV', 'new' ),
			'Form in a table inside a new template'      => array( '<div>old</div><form>after</form>', 'DIV', '<template><table><form></table></template>' ),
			'Ignore a following form'                    => array( '<div>x</div><form></form>', 'DIV', '<form>' ),
			'Allow a previously ignored form'            => array( '<div><form></div><form></form>', 'DIV', 'new' ),
			'Out-of-scope form end tag before target'    => array( '<table><form></table></form><div>x</div><form>after</form>', 'DIV', '<form>new' ),
			'Form end tag in SVG before target'          => array( '<form><svg><title></form></title></svg><div>x</div><form>after</form>', 'DIV', '<form>new' ),
			'Form in template table before target'       => array( '<template><table><form></table></template><div>x</div><form>after</form>', 'DIV', '<form>new' ),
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
			'CDATA at an SVG integration point'          => array( '<div>x</div><p>after</p>', 'DIV', '<svg><title><![CDATA[x></title></svg>' ),
			'CDATA in existing MathML'                   => array( '<div><math><mi><![CDATA[x></mi></math></div><p>after</p>', 'DIV', 'new' ),
			'Change the parsed text after the target'    => array( "<p><svg><listing>\nX", 'P', '' ),
			'CDATA before the target'                    => array( '<svg><desc><![CDATA[x></desc></svg><div>x</div><p>after</p>', 'DIV', 'new' ),
			'Change the owner of a later input'          => array( '<div>x</div><input>', 'DIV', '<form>' ),
			'Unsupported reconstruction after target'    => array( '<div><b><span>x</span></div>after', 'SPAN', '<b><b><b>y</b></b></b>' ),
			'NOSCRIPT in replacement'                    => array( '<div>x</div>', 'DIV', '<noscript><p>y</p></noscript>' ),
			'NOSCRIPT before the target'                 => array( '<noscript>x</noscript><div>x</div>', 'DIV', 'new' ),
			'BODY end tag in fragment'                   => array( '<div>x</div>', 'DIV', '</body>' ),
			'HTML end tag in fragment'                   => array( '<div>x</div>', 'DIV', '</html>' ),
			'FRAMESET in fragment'                       => array( '<div>x</div>', 'DIV', '<frameset>' ),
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
			'Whitespace before frameset'           => array( '<!doctype html><div>x</div><frameset></frameset>', ' a' ),
			'BODY end tag in template'             => array( '<!doctype html><body><template><div>x</div></template>after', '</body><!--c-->' ),
			'HTML end tag in template'             => array( '<!doctype html><body><template><div>x</div></template>after', '</html><!--c-->' ),
			'Old BODY end tag in template'         => array( '<!doctype html><body><template><div></body><!--c--></div></template>after', 'y' ),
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
			'HTML integration point'       => array( '<svg><foreignObject>x</foreignObject></svg>', 'FOREIGNOBJECT' ),
			'Scripting-dependent content'  => array( '<noscript>x</noscript>', 'NOSCRIPT' ),
			'Raw text'                     => array( '<style>body{}</style>', 'STYLE' ),
			'Script data'                  => array( '<script>1</script>', 'SCRIPT' ),
			'Escapable raw text'           => array( '<textarea>x</textarea>', 'TEXTAREA' ),
			'Implied element'              => array( '<table><tr><td>x</td></tr></table>', 'TBODY' ),
		);
	}

	/**
	 * BODY end tags do not pop the BODY element from the stack.
	 */
	public function test_rejects_body_in_a_document(): void {
		$html      = '<!doctype html><body>old</body><!-- after -->';
		$processor = WP_HTML_Processor::create_full_parser( $html );
		$this->assertTrue( $processor->next_tag( 'BODY' ) );
		$this->assertFalse( $processor->set_inner_html( 'new' ) );
		$this->assertSame( $html, $processor->get_updated_html() );
	}

	/**
	 * An attribute can change the parsing context of the matched element.
	 *
	 * @dataProvider data_context_changes
	 *
	 * @param string $html        Original HTML.
	 * @param string $target      Name of the element to update.
	 * @param string $attribute   Attribute which changes the context.
	 * @param string $value       New attribute value.
	 * @param string $replacement Proposed contents.
	 */
	public function test_rejects_changed_context( string $html, string $target, string $attribute, string $value, string $replacement ): void {
		$processor = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $processor->next_tag( $target ) );
		$this->assertTrue( $processor->set_attribute( $attribute, $value ) );
		$this->assertFalse( $processor->set_inner_html( $replacement ) );
		$this->assertSame( $value, $processor->get_attribute( $attribute ) );
		$this->assertTrue( $processor->next_token() );
		$this->assertSame( 'x', $processor->get_modifiable_text() );
	}

	/**
	 * @return array[]
	 */
	public static function data_context_changes(): array {
		return array(
			'FONT exits SVG'         => array( '<svg><font>x</font></svg><p>after</p>', 'FONT', 'color', 'red', 'y' ),
			'HTML integration point' => array( '<math><annotation-xml>x</annotation-xml></math><p>after</p>', 'ANNOTATION-XML', 'encoding', 'text/html', '<div>y</div>' ),
		);
	}

	/**
	 * Only an opening tag from the input can identify the element to edit.
	 */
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

	/**
	 * Repeated edits preserve changes to the opening tag and allow traversal into the new children.
	 */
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

	/**
	 * A rejected edit leaves earlier attribute changes and the current position intact.
	 */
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

	/**
	 * The input excludes any text a subclass appends for display.
	 */
	public function test_subclass_output_is_not_inserted_into_the_document(): void {
		$processor = Tests_HtmlApi_Decorating_Processor::create_fragment( '<div>old</div>' );
		$this->assertTrue( $processor->next_tag( 'DIV' ) );
		$this->assertTrue( $processor->set_inner_html( 'new' ) );
		$this->assertSame( '<div>new</div><!-- end -->', $processor->get_updated_html() );
	}

	/**
	 * The first newline in PRE remains in the source and is skipped when reading text.
	 */
	public function test_reads_text_after_leading_newline_in_pre(): void {
		$processor = WP_HTML_Processor::create_fragment( '<pre>old</pre>' );
		$this->assertTrue( $processor->next_tag( 'PRE' ) );
		$this->assertTrue( $processor->set_inner_html( "\nX" ) );
		$this->assertTrue( $processor->next_token() );
		$this->assertSame( '', $processor->get_modifiable_text() );
		$this->assertTrue( $processor->next_token() );
		$this->assertSame( 'X', $processor->get_modifiable_text() );
	}

	/**
	 * Seeking back from PRE must not cause an unrelated newline to be skipped.
	 *
	 * @dataProvider data_newline_after_seek
	 *
	 * @param string $html   Original HTML.
	 * @param string $target Name of the element to update.
	 */
	public function test_newline_in_replacement_after_seeking_back_from_pre( string $html, string $target ): void {
		$processor = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $processor->next_tag( $target ) );
		$this->assertTrue( $processor->set_bookmark( 'target' ) );
		$this->assertTrue( $processor->next_tag( 'PRE' ) );
		$this->assertTrue( $processor->seek( 'target' ) );

		// The newline in the new text starts at the former offset of the newline after PRE.
		$this->assertTrue( $processor->set_inner_html( "<i>1234567</i>\nZ" ) );
		$this->assertTrue( $processor->next_tag( 'I' ) );
		$this->assertTrue( $processor->next_tag( array( 'tag_closers' => 'visit' ) ) );
		$this->assertTrue( $processor->next_token() );
		$this->assertSame( "\n", $processor->get_modifiable_text() );
	}

	/**
	 * @return array[]
	 */
	public static function data_newline_after_seek(): array {
		return array(
			'DIV'             => array( "<div>abc</div><pre>\nX</pre>", 'DIV' ),
			'PRE exiting SVG' => array( "<svg><pre>abc</pre><pre>\nX</pre>", 'PRE' ),
		);
	}

	/**
	 * An attribute edit can move the end of the start tag to a stale newline offset.
	 */
	public function test_newline_after_lengthening_the_start_tag_at_a_bookmark(): void {
		$processor = WP_HTML_Processor::create_fragment( "<div>abc</div><pre>\nX</pre>" );
		$this->assertTrue( $processor->next_tag( 'DIV' ) );
		$this->assertTrue( $processor->set_bookmark( 'target' ) );
		$this->assertTrue( $processor->next_tag( 'PRE' ) );
		$this->assertTrue( $processor->seek( 'target' ) );
		$this->assertTrue( $processor->set_attribute( 'data-x', 'abcd' ) );
		$this->assertTrue( $processor->set_inner_html( "\nZ" ) );
		$this->assertTrue( $processor->next_token() );
		$this->assertSame( "\n", $processor->get_modifiable_text() );
	}

	/**
	 * The closing tag starts at the first byte after the replacement.
	 *
	 * @dataProvider data_bookmarked_end_tag
	 *
	 * @param string $html Original HTML.
	 */
	public function test_preserves_bookmark_on_end_tag( string $html ): void {
		$processor = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $processor->next_tag( 'DIV' ) );
		$this->assertTrue( $processor->set_bookmark( 'start' ) );
		$this->assertTrue( $processor->next_tag( array( 'tag_closers' => 'visit' ) ) );
		$this->assertTrue( $processor->is_tag_closer() );
		$this->assertTrue( $processor->set_bookmark( 'end' ) );
		$this->assertTrue( $processor->seek( 'start' ) );
		$this->assertTrue( $processor->set_inner_html( '<span>new</span>' ) );
		$this->assertTrue( $processor->has_bookmark( 'end' ) );
		$this->assertTrue( $processor->seek( 'end' ) );
		$this->assertTrue( $processor->is_tag_closer() );
		$this->assertSame( 'DIV', $processor->get_tag() );
	}

	/**
	 * @return array[]
	 */
	public static function data_bookmarked_end_tag(): array {
		return array(
			'Empty element'    => array( '<div></div>' ),
			'Nonempty element' => array( '<div>old</div>' ),
		);
	}

	/**
	 * Only bookmarks on removed tokens become invalid.
	 */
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

	/**
	 * The next LI closes the target only after all inserted bytes.
	 */
	public function test_reprocesses_sibling_after_implied_end(): void {
		$p = WP_HTML_Processor::create_fragment( '<ul><li>x<li>y</ul>' );
		$this->assertTrue( $p->next_tag( 'LI' ) );
		$this->assertFalse( $p->set_inner_html( '<li>z' ) );
		$this->assertTrue( $p->set_inner_html( '<b>z</b>' ) );
		$this->assertSame( '<ul><li><b>z</b><li>y</ul>', $p->get_updated_html() );
		$this->assertTrue( $p->next_tag( 'LI' ) );
		$this->assertTrue( $p->next_token() );
		$this->assertSame( 'y', $p->get_modifiable_text() );
	}

	/**
	 * A discarded continuation must not release the live parser's bookmarks.
	 */
	public function test_repeated_edits_inside_formatting_and_form(): void {
		$p = WP_HTML_Processor::create_fragment( '<form><b><span><span></span></span></b></form>' );
		$this->assertTrue( $p->next_tag( 'SPAN' ) );
		$this->assertTrue( $p->set_bookmark( 'outer' ) );
		$this->assertTrue( $p->set_inner_html( '<span>x</span>' ) );
		$this->assertTrue( $p->next_tag( 'SPAN' ) );
		$this->assertTrue( $p->set_bookmark( 'inner' ) );
		$this->assertFalse( $p->set_inner_html( '</form>' ) );
		$this->assertFalse( $p->set_inner_html( '</b>' ) );
		gc_collect_cycles();
		$this->assertNull( $p->get_last_error() );
		$this->assertTrue( $p->set_inner_html( 'longer' ) );
		$this->assertSame( '<form><b><span><span>longer</span></span></b></form>', $p->get_updated_html() );
		$this->assertTrue( $p->seek( 'outer' ) );
		$this->assertTrue( $p->set_inner_html( '' ) );
		$this->assertFalse( $p->has_bookmark( 'inner' ) );
		$this->assertSame( '<form><b><span></span></b></form>', $p->get_updated_html() );
	}

	/**
	 * A pending attribute can turn the opener into an integration point.
	 */
	public function test_revalidates_cached_opener_after_attribute_change(): void {
		$p = WP_HTML_Processor::create_fragment( '<math><annotation-xml>x</annotation-xml></math>' );
		$this->assertTrue( $p->next_tag( 'ANNOTATION-XML' ) );
		$this->assertTrue( $p->set_inner_html( 'y' ) );
		$this->assertTrue( $p->set_attribute( 'encoding', 'text/html' ) );
		$this->assertFalse( $p->set_inner_html( 'z' ) );
		$this->assertSame( '<math><annotation-xml encoding="text/html">y</annotation-xml></math>', $p->get_updated_html() );
	}

	/**
	 * A seek can return to a verified opener after later input has changed.
	 *
	 * @dataProvider data_changed_suffix
	 *
	 * @param string $suffix Markup parsed differently at an integration point.
	 */
	public function test_rechecks_suffix_after_seek( string $suffix ): void {
		$p = WP_HTML_Processor::create_fragment( '<div>x</div><math><annotation-xml>' . $suffix );
		$this->assertTrue( $p->next_tag( 'DIV' ) );
		$this->assertTrue( $p->set_bookmark( 'target' ) );
		$this->assertTrue( $p->set_inner_html( 'y' ) );
		$this->assertTrue( $p->next_tag( 'ANNOTATION-XML' ) );
		$this->assertTrue( $p->set_attribute( 'encoding', 'text/html' ) );
		$this->assertTrue( $p->seek( 'target' ) );
		$this->assertFalse( $p->set_inner_html( 'z' ) );
		$this->assertSame( '<div>y</div><math><annotation-xml encoding="text/html">' . $suffix, $p->get_updated_html() );
	}

	/**
	 * @return array[]
	 */
	public static function data_changed_suffix(): array {
		return array(
			'Incomplete token'     => array( '<textarea>' ),
			'Unsupported adoption' => array( '<a><section></a>' ),
		);
	}

	/**
	 * A second edit must still check the prefix for scripting-dependent markup.
	 */
	public function test_checks_intervening_nodes_after_success(): void {
		$p = WP_HTML_Processor::create_fragment( '<div>x</div><noscript>n</noscript><div>z</div>' );
		$this->assertTrue( $p->next_tag( 'DIV' ) );
		$this->assertTrue( $p->set_inner_html( 'y' ) );
		$this->assertTrue( $p->next_tag( 'DIV' ) );
		$this->assertFalse( $p->set_inner_html( 'new' ) );
		$this->assertSame( '<div>y</div><noscript>n</noscript><div>z</div>', $p->get_updated_html() );
	}

	/**
	 * A following NOSCRIPT can hide differences in the frameset-ok flag.
	 */
	public function test_rejects_uncertain_frameset_after_noscript(): void {
		$html = '<!doctype html><div>x</div><noscript>y</noscript><frameset></frameset>';
		$p    = WP_HTML_Processor::create_full_parser( $html );
		$this->assertTrue( $p->next_tag( 'DIV' ) );
		$this->assertFalse( $p->set_inner_html( '' ) );
		$this->assertSame( $html, $p->get_updated_html() );
		$this->assertTrue( $p->set_inner_html( 'new' ) );
	}

	/**
	 * A template must stay in the same insertion mode until the target.
	 */
	public function test_rejects_uncertain_template_context(): void {
		$html = '<template></br><td><span>x</span></td></template>';
		$p    = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( 'SPAN' ) );
		$this->assertFalse( $p->set_inner_html( '</td><td>y' ) );
		$this->assertSame( $html, $p->get_updated_html() );
	}

	/**
	 * A marker left after closing the cell can hide an enclosing link.
	 */
	public function test_compares_formatting_markers_after_implied_object_end(): void {
		$html = '<a href=1><table><tr><td>x</td></tr></table><a href=2>z</a>';
		$p    = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( 'TD' ) );
		$this->assertFalse( $p->set_inner_html( '<object>' ) );
		$this->assertSame( $html, $p->get_updated_html() );
		$this->assertTrue( $p->set_inner_html( '<object></object>' ) );
	}

	/**
	 * Parser errors and incomplete tokens do not establish equality.
	 *
	 * @dataProvider data_unverified_suffix
	 *
	 * @param string $suffix Input following the target.
	 */
	public function test_requires_success_when_comparing_through_eof( string $suffix ): void {
		$html = '<!doctype html><div>x</div>' . $suffix;
		$p    = WP_HTML_Processor::create_full_parser( $html );
		$this->assertTrue( $p->next_tag( 'DIV' ) );
		$this->assertFalse( $p->set_inner_html( ' ' ) );
		$this->assertSame( $html, $p->get_updated_html() );
		$this->assertNull( $p->get_last_error() );
	}

	/**
	 * @return array[]
	 */
	public static function data_unverified_suffix(): array {
		return array(
			'Adoption'       => array( '<a><section></a>' ),
			'Reconstruction' => array( '<p><b></p><span></span>' ),
			'Incomplete'     => array( '<i' ),
		);
	}

	/**
	 * The opener can keep its byte position and path but change namespace.
	 *
	 * @dataProvider data_changed_ancestor_namespace
	 *
	 * @param string $replacement Proposed child markup.
	 */
	public function test_revalidates_same_length_ancestor_edit( string $replacement ): void {
		$p = WP_HTML_Processor::create_fragment( '<div>a</div><math><annotation-xml encoding="text/html"><section>x</section></annotation-xml></math>' );
		$this->assertTrue( $p->next_tag( 'DIV' ) );
		$this->assertTrue( $p->set_inner_html( 'b' ) );
		$this->assertTrue( $p->next_tag( 'ANNOTATION-XML' ) );
		$this->assertTrue( $p->set_attribute( 'encoding', 'text/xhtm' ) );
		$this->assertTrue( $p->next_tag( 'SECTION' ) );
		$this->assertFalse( $p->set_inner_html( $replacement ) );
		$this->assertSame( '<div>b</div><math><annotation-xml encoding="text/xhtm"><section>x</section></annotation-xml></math>', $p->get_updated_html() );
	}

	/**
	 * @return array[]
	 */
	public static function data_changed_ancestor_namespace(): array {
		return array(
			'Same text in either namespace' => array( 'z' ),
			'Exit foreign content'          => array( '<p>z</p>' ),
		);
	}

	/**
	 * Repeated formatting elements can evict an entry outside the target.
	 */
	public function test_rejects_possible_formatting_eviction(): void {
		$p = WP_HTML_Processor::create_fragment( '<b><ul><li><b x>T</li></ul></b><p>z' );
		$this->assertTrue( $p->next_tag( 'B' ) );
		$this->assertTrue( $p->next_tag( 'B' ) );
		$this->assertTrue( $p->set_inner_html( '<b>y</b>' ) );
		$this->assertFalse( $p->set_inner_html( '<b><b><b>y</b></b></b>' ) );
		$this->assertSame( '<b><ul><li><b x><b>y</b></li></ul></b><p>z', $p->get_updated_html() );
	}

	/**
	 * The current children can also affect formatting outside the target.
	 */
	public function test_rejects_removing_possible_formatting_eviction(): void {
		$html = '<b><ul><li><b x><b><b><b>y</b></b></b></li></ul></b><p>z';
		$p    = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( 'B' ) );
		$this->assertTrue( $p->next_tag( 'B' ) );
		$this->assertFalse( $p->set_inner_html( 'T' ) );
		$this->assertSame( $html, $p->get_updated_html() );
	}

	/**
	 * A marker can remain after the target closes.
	 */
	public function test_rejects_stale_marker_after_template(): void {
		$p = WP_HTML_Processor::create_fragment( '<em><template></template></em>x' );
		$this->assertTrue( $p->next_tag( 'TEMPLATE' ) );
		$this->assertFalse( $p->set_inner_html( '<td>' ) );
		$this->assertNull( $p->get_last_error() );
	}

	/**
	 * An incomplete token cannot close an element at the preceding end tag.
	 */
	public function test_incomplete_token_after_last_child(): void {
		$p = WP_HTML_Processor::create_fragment( '<div><p>a</p><i' );
		$this->assertTrue( $p->next_tag( 'DIV' ) );
		$this->assertFalse( $p->set_inner_html( 'z' ) );
		$this->assertSame( '<div><p>a</p><i', $p->get_updated_html() );
	}

	/**
	 * A child cannot clear a formatting reference from the prefix.
	 */
	public function test_protects_formatting_outside_the_open_stack(): void {
		$p = WP_HTML_Processor::create_fragment( '<p><nobr><div></nobr></div>' );
		$this->assertTrue( $p->next_tag( 'DIV' ) );
		$this->assertFalse( $p->set_inner_html( '' ) );
		$this->assertSame( '<p><nobr><div></nobr></div>', $p->get_updated_html() );
	}

	/**
	 * A marker left in the list can affect formatting after the target.
	 */
	public function test_rejects_marker_that_changes_later_formatting(): void {
		$html = '<b><table><tr><td>a</td></tr></table><ul><li><b x><b><b><b>y</b></b></b></li></ul></b><p>z';
		$p    = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( 'TD' ) );
		$this->assertFalse( $p->set_inner_html( '<object>q' ) );
		$this->assertSame( $html, $p->get_updated_html() );
	}

	/**
	 * A template before an implied BODY can affect frameset eligibility.
	 */
	public function test_rejects_uncertain_frameset_after_head_template(): void {
		$html = '<!doctype html><head><template></template></head><div>x</div><frameset></frameset>';
		$p    = WP_HTML_Processor::create_full_parser( $html );
		$this->assertTrue( $p->next_tag( 'DIV' ) );
		$this->assertFalse( $p->set_inner_html( '' ) );
		$this->assertSame( $html, $p->get_updated_html() );
	}

	/**
	 * Later formatting can depend on a marker after a cell or template closes.
	 *
	 * @dataProvider data_formatting_after_marker
	 *
	 * @param string $html        Input fragment.
	 * @param string $target      Target tag.
	 * @param string $replacement Proposed contents.
	 */
	public function test_checks_formatting_after_marker( string $html, string $target, string $replacement ): void {
		$p = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( $target ) );
		$this->assertFalse( $p->set_inner_html( $replacement ) );
		$this->assertSame( $html, $p->get_updated_html() );
	}

	/**
	 * @return array[]
	 */
	public static function data_formatting_after_marker(): array {
		return array(
			'After a cell'     => array( '<b><table><tr><td>T</td></tr></table><b><b><b></b></b></b><ul><li><b x>T</li></ul></b><p>z', 'TD', '<object>' ),
			'After a template' => array( '<b><template>a</template><p><b><b><b>y</b></b></p></b>z', 'TEMPLATE', '<td>q' ),
		);
	}

	/**
	 * A frameset can remove the target even when both parses agree.
	 */
	public function test_rejects_target_missing_with_scripting_enabled(): void {
		$html = '<!doctype html><div></div><noscript>y</noscript><frameset></frameset>';
		$p    = WP_HTML_Processor::create_full_parser( $html );
		$this->assertTrue( $p->next_tag( 'DIV' ) );
		$this->assertFalse( $p->set_inner_html( ' ' ) );
		$this->assertSame( $html, $p->get_updated_html() );
	}

	/**
	 * Browser tree construction can differ for these HTML elements.
	 *
	 * @dataProvider data_rejects_browser_tree_changes
	 *
	 * @param string $html Full input document or fragment.
	 * @param string $tag  Target element name.
	 * @param string $replacement Proposed contents.
	 * @param bool   $full Whether the input is a full document.
	 */
	public function test_rejects_browser_tree_changes( string $html, string $tag, string $replacement, bool $full ): void {
		$p = $full ? WP_HTML_Processor::create_full_parser( $html ) : WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( $tag ) );
		$this->assertFalse( $p->set_inner_html( $replacement ) );
		$this->assertSame( $html, $p->get_updated_html() );
	}

	/**
	 * @return array[]
	 */
	public static function data_rejects_browser_tree_changes(): array {
		return array(
			'replacement character before frameset'  => array( '<!doctype html><div>x</div><frameset></frameset>', 'DIV', "\xef\xbf\xbd", true ),
			'list item across search'                => array( '<ul><li><search>old</search></li></ul>', 'SEARCH', '<li>new</li>', false ),
			'end tag across dialog'                  => array( '<b><dialog></b><span>x</span>after', 'SPAN', '</dialog>y', false ),
			'nested button'                          => array( '<button><button><p></p></button></button>', 'BUTTON', 'x', false ),
			'replacement adds search'                => array( '<ul><li><span>x</span></li></ul>', 'SPAN', '<search><li>new</li></search>', false ),
			'replacement adds dialog'                => array( '<span>x</span>after', 'SPAN', '<dialog>', false ),
			'old replacement character'              => array( '<!doctype html><div>&#0;</div><frameset></frameset>', 'DIV', 'y', true ),
			'implicit body after template'           => array( '<!doctype html><head><template></template></head><div></div><frameset></frameset>', 'DIV', 'a', true ),
			'search in end-tag walk'                 => array( '<div><span>x</span>after</div>', 'SPAN', '<search></span>new</search>', false ),
			'dialog in list-item walk'               => array( '<ul><li>x<li>after</ul>', 'LI', '<dialog>y', false ),
			'nested button after implied table body' => array( '<div>x</div><button><button>', 'DIV', '<table><tr></tr></table>', false ),
			'Firefox RT across OPTION in list'       => array( '<ul><li>x</li><li>b</ul>', 'LI', '<rt><option>x</rt>y', false ),
			'Firefox RT across OPTION in document'   => array( '<!doctype html><body><ul><li>x</li><li>b</ul>', 'LI', '<rt><option>x</rt>y', true ),
			'Firefox OPTGROUP across OPTION in list' => array( '<ul><li>x</li><li>b</ul>', 'LI', '<optgroup><option>x</optgroup>y', false ),
			'Firefox old RT across OPTION in list'   => array( '<ul><li><rt><option>x</rt>y</li><li>b</ul>', 'LI', 'new', false ),
			'Firefox OPTION end tag'                 => array( '<dl><dd>a</dd><dt>b</dl>', 'DD', '<option><rt>x</option>y', false ),
			'Firefox OPTGROUP end tag'               => array( '<dl><dd>a</dd><dt>b</dl>', 'DD', '<optgroup><rt>x</optgroup>y', false ),
			'Firefox RB end tag'                     => array( '<dl><dd>a</dd><dt>b</dl>', 'DD', '<rb><rt>x</rb>y', false ),
			'Firefox RP end tag'                     => array( '<dl><dd>a</dd><dt>b</dl>', 'DD', '<rp><rt>x</rp>y', false ),
			'Firefox RT end tag'                     => array( '<dl><dd>a</dd><dt>b</dl>', 'DD', '<rt><rtc>x</rt>y', false ),
			'Firefox RTC end tag'                    => array( '<dl><dd>a</dd><dt>b</dl>', 'DD', '<rtc><rt>x</rtc>y', false ),
			'Firefox DT parent'                      => array( '<ul><li>a</li><li>b</ul>', 'LI', '<dt><rt><option>x</rt>y', false ),
			'Firefox LI parent'                      => array( '<ul><li>a</li><li>b</ul>', 'LI', '<rb><rt>x</rb>y', false ),
			'Firefox OPTGROUP parent'                => array( '<dl><dd>a</dd><dt>b</dl>', 'DD', '<optgroup><rb><rt>x</rb>y', false ),
			'Firefox OPTION parent'                  => array( '<select><option>a</option><option>b</select>', 'OPTION', '<rb><rt>x</rb>y', false ),
			'Firefox P parent'                       => array( '<p>a</p><p>b</p>', 'P', '<rb><rt>x</rb>y', false ),
			'Firefox RB parent'                      => array( '<dl><dd>a</dd><dt>b</dl>', 'DD', '<rb><rb><rt>x</rb>y', false ),
			'Firefox RP parent'                      => array( '<dl><dd>a</dd><dt>b</dl>', 'DD', '<rp><rp><option>x</rp>y', false ),
			'Firefox RT parent'                      => array( '<ul><li>a</li><li>b</ul>', 'LI', '<rt><rt><option>x</rt>y', false ),
			'Firefox RTC parent'                     => array( '<ruby>a<rtc>a</rtc>b</ruby>', 'RTC', '<rp><option>x</rp>y', false ),
		);
	}

	/**
	 * Deep nesting can place a child outside its target in browsers.
	 */
	public function test_rejects_deep_target(): void {
		$html = str_repeat( '<div>', 511 ) . '<p>x</p>' . str_repeat( '</div>', 511 ) . '<span>after</span>';
		$p    = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( 'P' ) );
		$this->assertFalse( $p->set_inner_html( '<i>y</i>' ) );
		$this->assertSame( $html, $p->get_updated_html() );
	}

	/**
	 * WebKit stops pushing elements after 512 open elements.
	 *
	 * @dataProvider data_inner_html_deep_contents
	 *
	 * @param int    $inside    Number of nested elements in the contents.
	 * @param bool   $full      Whether to parse a full document.
	 * @param bool   $old_depth Whether the original contents are deep.
	 * @param bool   $expected  Whether the edit is verifiable.
	 */
	public function test_inner_html_deep_contents( int $inside, bool $full, bool $old_depth, bool $expected, string $inner = 'y' ): void {
		$outer       = str_repeat( '<div>', 497 );
		$end_outer   = str_repeat( '</div>', 497 );
		$deep        = str_repeat( '<div>', $inside ) . $inner . str_repeat( '</div>', $inside ) . '<p>z</p>';
		$old         = $old_depth ? $deep : 'x';
		$replacement = $old_depth ? 'x' : $deep;
		$html        = ( $full ? '<!doctype html><body>' : '' ) . $outer . '<section>' . $old . '</section>' . $end_outer;
		$p           = $full ? WP_HTML_Processor::create_full_parser( $html ) : WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( 'SECTION' ) );
		$this->assertSame( $expected, $p->set_inner_html( $replacement ) );
		$this->assertSame( $expected ? str_replace( '<section>' . $old . '</section>', '<section>' . $replacement . '</section>', $html ) : $html, $p->get_updated_html() );
	}

	/**
	 * @return array[]
	 */
	public static function data_inner_html_deep_contents(): array {
		return array(
			'Fragment at 512, new'         => array( 13, false, false, true ),
			'Fragment at 513, new'         => array( 14, false, false, false ),
			'Fragment at 512, old'         => array( 13, false, true, true ),
			'Fragment at 513, old'         => array( 14, false, true, false ),
			'Document at 512, new'         => array( 12, true, false, true ),
			'Document at 513, new'         => array( 13, true, false, false ),
			'Document at 512, old'         => array( 12, true, true, true ),
			'Document at 513, old'         => array( 13, true, true, false ),
			'Fragment at 511, new comment' => array( 12, false, false, true, '<!--c-->' ),
			'Fragment at 512, new comment' => array( 13, false, false, false, '<!--c-->' ),
			'Fragment at 512, old comment' => array( 13, false, true, false, '<!--c-->' ),
			'Document at 511, new comment' => array( 11, true, false, true, '<!--c-->' ),
			'Document at 512, new comment' => array( 12, true, false, false, '<!--c-->' ),
			'Document at 512, old comment' => array( 12, true, true, false, '<!--c-->' ),
		);
	}

	/**
	 * A deep prefix can affect an edit after that prefix.
	 */
	public function test_rejects_deep_prefix(): void {
		$html = '<span><div>' . str_repeat( '<div>', 520 ) . 'x' . str_repeat( '</div>', 520 ) . '<em>x</em>after</div></span>tail';
		$p    = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( 'EM' ) );
		$this->assertFalse( $p->set_inner_html( '</span>y' ) );
		$this->assertSame( $html, $p->get_updated_html() );
	}

	/**
	 * A deep comment before the target can affect later containment.
	 */
	public function test_rejects_deep_comment_in_prefix(): void {
		$html = '<span><div>' . str_repeat( '<div>', 509 ) . '<!--c-->' . str_repeat( '</div>', 509 ) . '<em id=t>x</em>after</div></span>tail';
		$p    = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( 'EM' ) );
		$this->assertFalse( $p->set_inner_html( '</span>y' ) );
		$this->assertSame( $html, $p->get_updated_html() );
	}

	/**
	 * An intervening SPAN keeps the RT end tag within the target.
	 */
	public function test_accepts_rt_end_tag_across_span(): void {
		$html = '<ul><li>x</li><li>b</ul>';
		$p    = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( 'LI' ) );
		$this->assertTrue( $p->set_inner_html( '<rt><span><option>x</rt>y' ) );
	}

	/**
	 * An RT end tag that closes the current node leaves its parent open.
	 */
	public function test_accepts_rt_end_tag_on_current_node(): void {
		$p = WP_HTML_Processor::create_fragment( '<ul><li>x</li><li>b</ul>' );
		$this->assertTrue( $p->next_tag( 'LI' ) );
		$this->assertTrue( $p->set_inner_html( '<rt>x</rt>y' ) );
	}

	/**
	 * An omitted OPTION end tag may precede an OPTGROUP end tag.
	 */
	public function test_accepts_omitted_option_end_tag(): void {
		$p = WP_HTML_Processor::create_fragment( '<select></select>' );
		$this->assertTrue( $p->next_tag( 'SELECT' ) );
		$this->assertTrue( $p->set_inner_html( '<optgroup label=g><option>x</optgroup>' ) );
	}

	/**
	 * A surviving caller bookmark counts against the later traversal limit.
	 */
	public function test_preserves_bookmark_capacity_for_later_traversal(): void {
		$p = WP_HTML_Processor::create_fragment( '<div>x</div>' . str_repeat( '<span>', 9996 ) );
		$this->assertTrue( $p->next_tag( 'DIV' ) );
		$this->assertTrue( $p->set_bookmark( 'target' ) );
		$this->assertFalse( $p->set_inner_html( '<table><td></td></table>' ) );
		$this->assertNull( $p->get_last_error() );
	}

	/**
	 * Cached verification must observe the caller's bookmark limit.
	 *
	 * @dataProvider data_bookmark_peak_bound
	 *
	 * @param int  $count    Number of trailing SPAN elements.
	 * @param bool $expected Whether the held-bookmark edit succeeds.
	 */
	public function test_bookmark_peak_bound_with_cached_verifier( int $count, bool $expected ): void {
		$html  = '<div>x</div><p>y</p>' . str_repeat( '<span>', $count );
		$fresh = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $fresh->next_tag( 'P' ) );
		$this->assertTrue( $fresh->set_bookmark( 'held' ) );
		$this->assertSame( $expected, $fresh->set_inner_html( 'z' ) );

		$cached = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $cached->next_tag( 'DIV' ) );
		$this->assertTrue( $cached->set_inner_html( 'w' ) );
		$this->assertTrue( $cached->next_tag( 'P' ) );
		$this->assertTrue( $cached->set_bookmark( 'held' ) );
		$this->assertSame( $expected, $cached->set_inner_html( 'z' ) );
		$this->assertNull( $cached->get_last_error() );
	}

	/**
	 * Cached verification retains the highest bookmark count across earlier edits.
	 */
	public function test_bookmark_peak_bound_after_two_cached_edits(): void {
		$html = '<div>x</div><em>e</em><p>y</p>' . str_repeat( '<span>', 9998 );
		$p    = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( 'DIV' ) );
		$this->assertTrue( $p->set_inner_html( 'w' ) );
		$this->assertTrue( $p->next_tag( 'EM' ) );
		$this->assertTrue( $p->set_inner_html( 'v' ) );
		$this->assertTrue( $p->next_tag( 'P' ) );
		$this->assertTrue( $p->set_bookmark( 'held' ) );
		$this->assertFalse( $p->set_inner_html( 'z' ) );
		$this->assertNull( $p->get_last_error() );
	}

	/**
	 * Cached verification includes bookmarks created by the replacement.
	 */
	public function test_bookmark_peak_bound_after_implied_table_body(): void {
		$p = WP_HTML_Processor::create_fragment( '<div>x</div><p>y</p>' . str_repeat( '<span>', 9997 ) );
		$this->assertTrue( $p->next_tag( 'DIV' ) );
		$this->assertTrue( $p->set_inner_html( '<table><tr><td>a</td></tr></table>' ) );
		$this->assertTrue( $p->next_tag( 'P' ) );
		$this->assertTrue( $p->set_bookmark( 'held' ) );
		$this->assertFalse( $p->set_inner_html( 'z' ) );
		$this->assertNull( $p->get_last_error() );

		$fresh = WP_HTML_Processor::create_fragment( $p->get_updated_html() );
		$this->assertTrue( $fresh->next_tag( 'P' ) );
		$this->assertTrue( $fresh->set_bookmark( 'held' ) );
		$this->assertFalse( $fresh->set_inner_html( 'z' ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_bookmark_peak_bound(): array {
		return array(
			'Within limit' => array( 9997, true ),
			'At limit'     => array( 9998, false ),
		);
	}

	/**
	 * A failed verification must not report a caller bookmark error.
	 */
	public function test_bookmark_limit_during_verification_has_no_notice(): void {
		$p = WP_HTML_Processor::create_fragment( '<div>x</div>' . str_repeat( '<span>', 9999 ) );
		$this->assertTrue( $p->next_tag( 'DIV' ) );
		$this->assertFalse( $p->set_inner_html( 'z' ) );
		$this->assertNull( $p->get_last_error() );
	}

	/**
	 * A following NOSCRIPT can conceal an active formatting marker.
	 */
	public function test_rejects_noscript_after_leftover_marker(): void {
		$html = '<a href=1><template></template><noscript><object></noscript><a href=2>z</a>';
		$p    = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( 'TEMPLATE' ) );
		$this->assertFalse( $p->set_inner_html( '<td>' ) );
		$this->assertSame( $html, $p->get_updated_html() );
	}

	/**
	 * Ordinary BUTTON contents can change within the same element.
	 */
	public function test_replaces_button_contents(): void {
		$p = WP_HTML_Processor::create_fragment( '<button>old</button>' );
		$this->assertTrue( $p->next_tag( 'BUTTON' ) );
		$this->assertTrue( $p->set_inner_html( 'new' ) );
		$this->assertSame( '<button>new</button>', $p->get_updated_html() );
	}

	/**
	 * The second adjacent BUTTON is uncertain in Chromium and WebKit.
	 */
	public function test_rejects_second_adjacent_button(): void {
		$p = WP_HTML_Processor::create_fragment( '<button><button><p></p></button></button>' );
		$this->assertTrue( $p->next_tag( 'BUTTON' ) );
		$this->assertTrue( $p->next_tag( 'BUTTON' ) );
		$this->assertFalse( $p->set_inner_html( 'x' ) );
	}

	/**
	 * A later BUTTON can nest in a fragment after the edit.
	 */
	public function test_rejects_nested_button_in_suffix(): void {
		$html = '<button><span><p></p></span><button>z</button></button>after';
		$p    = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( 'SPAN' ) );
		$this->assertFalse( $p->set_inner_html( 'x' ) );
		$this->assertSame( $html, $p->get_updated_html() );
	}

	/**
	 * An ordinary later BUTTON does not require unrelated suffix checks.
	 */
	public function test_replaces_contents_before_button_and_noscript(): void {
		$html = '<p>x</p><button>b</button><noscript>n</noscript>';
		$p    = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( 'P' ) );
		$this->assertTrue( $p->set_inner_html( 'y' ) );
		$this->assertSame( '<p>y</p><button>b</button><noscript>n</noscript>', $p->get_updated_html() );
	}

	/**
	 * A prior edit cannot bypass nested BUTTON verification.
	 */
	public function test_rejects_nested_button_after_cached_edit(): void {
		$html = '<div>x</div><button><span><p></p></span><button>z</button></button>after';
		$p    = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( 'DIV' ) );
		$this->assertFalse( $p->set_inner_html( '<table><tr></tr></table>' ) );
		$this->assertTrue( $p->next_tag( 'SPAN' ) );
		$this->assertFalse( $p->set_inner_html( 'x' ) );

		$fresh = WP_HTML_Processor::create_fragment( $p->get_updated_html() );
		$this->assertTrue( $fresh->next_tag( 'SPAN' ) );
		$this->assertFalse( $fresh->set_inner_html( 'x' ) );
		$this->assertSame( $html, $p->get_updated_html() );
	}

	/**
	 * Chromium handles a FORM end tag differently inside TEMPLATE.
	 */
	public function test_rejects_form_end_across_special_element_in_template(): void {
		$html = '<template><form>x</form><p>after</p></template>';
		$p    = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( 'FORM' ) );
		$this->assertFalse( $p->set_inner_html( '<div>x' ) );
		$this->assertSame( $html, $p->get_updated_html() );
	}

	/**
	 * Firefox handles end tags differently at foreign integration points.
	 */
	public function test_rejects_end_tag_at_foreign_integration_point(): void {
		$html = '<math><mi>x</mi></math>';
		$p    = WP_HTML_Processor::create_fragment( $html );
		$this->assertTrue( $p->next_tag( 'MATH' ) );
		$this->assertFalse( $p->set_inner_html( '<mi></br></mi>' ) );
		$this->assertSame( $html, $p->get_updated_html() );
	}

	/**
	 * The depth limit starts above 500 elements.
	 */
	public function test_inner_html_depth_boundary(): void {
		foreach ( array(
			497 => true,
			498 => false,
		) as $outer_count => $expected ) {
			$p = WP_HTML_Processor::create_fragment( str_repeat( '<div>', $outer_count ) . '<p>x</p>' . str_repeat( '</div>', $outer_count ) );
			$this->assertTrue( $p->next_tag( 'P' ) );
			$this->assertSame( $expected, $p->set_inner_html( '<i>y</i>' ) );
		}
	}
}

/**
 * Appends a comment to the output without changing the input document.
 */
class Tests_HtmlApi_Decorating_Processor extends WP_HTML_Processor {
	public function get_updated_html(): string {
		return parent::get_updated_html() . '<!-- end -->';
	}
}
