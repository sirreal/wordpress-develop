<?php
/**
 * Tests for the list of active formatting elements.
 *
 * @package WordPress
 * @subpackage HTML-API
 *
 * @since 7.3.0
 *
 * @group html-api
 *
 * @covers WP_HTML_Active_Formatting_Elements
 */
class Tests_HtmlApi_WpHtmlActiveFormattingElements extends WP_UnitTestCase {
	/**
	 * The fourth equivalent entry removes the earliest match, regardless of attribute order.
	 */
	public function test_removes_only_the_earliest_matching_entry() {
		$list               = new WP_HTML_Active_Formatting_Elements();
		$first              = new WP_HTML_Token( '1', 'B', false );
		$first->attributes  = array(
			'id'    => '01',
			'class' => 'x',
		);
		$second             = clone $first;
		$third              = clone $first;
		$fourth             = clone $first;
		$fourth->attributes = array_reverse( $first->attributes, true );

		$different_tag                        = clone $first;
		$different_tag->node_name             = 'I';
		$different_namespace                  = clone $first;
		$different_namespace->namespace       = 'svg';
		$different_id                         = clone $first;
		$different_id->attributes['id']       = '1';
		$extra_attribute                      = clone $first;
		$extra_attribute->attributes['title'] = '';

		$list->push( $different_tag );
		$list->push( $different_namespace );
		$list->push( $different_id );
		$list->push( $extra_attribute );
		$list->push( $first );
		$list->push( $second );
		$list->push( $third );
		$list->push( $fourth );

		$this->assertSame(
			array( $different_tag, $different_namespace, $different_id, $extra_attribute, $second, $third, $fourth ),
			iterator_to_array( $list->walk_down() )
		);
	}

	/**
	 * A valueless attribute parses as an empty string.
	 */
	public function test_matches_valueless_and_empty_attributes() {
		$list                            = new WP_HTML_Active_Formatting_Elements();
		$empty                           = new WP_HTML_Token( '1', 'I', false );
		$empty->attributes               = array( 'hidden' => '' );
		$valueless                       = clone $empty;
		$valueless->attributes['hidden'] = true;
		$one                             = clone $empty;
		$one->attributes['hidden']       = '1';

		$list->push( $one );
		$list->push( $valueless );
		$list->push( clone $empty );
		$list->push( clone $empty );
		$list->push( clone $empty );
		$this->assertFalse( $list->contains_node( $valueless ) );
		$this->assertTrue( $list->contains_node( $one ) );
	}

	/**
	 * The limit applies separately to each group delimited by a marker.
	 */
	public function test_counts_matches_after_the_last_marker() {
		$list = new WP_HTML_Active_Formatting_Elements();
		$bold = new WP_HTML_Token( '1', 'B', false );
		$list->push( $bold );
		$list->insert_marker();
		$list->push( clone $bold );
		$list->push( clone $bold );
		$list->push( clone $bold );
		$this->assertSame( 5, $list->count() );

		$list->clear_up_to_last_marker();
		$this->assertSame( $bold, $list->current_node() );
	}

	/**
	 * Reconstructed nodes can share a source token with other entries.
	 */
	public function test_distinguishes_nodes_with_the_same_bookmark() {
		$list = new WP_HTML_Active_Formatting_Elements();
		$a    = new WP_HTML_Token( '1', 'B', false );
		$b    = clone $a;
		$c    = clone $a;
		$d    = clone $a;
		$list->push( $a );
		$list->push( $b );

		$this->assertFalse( $list->contains_node( $c ) );
		$this->assertTrue( $list->replace_node( $b, $c ) );
		$this->assertTrue( $list->insert_after( $a, $d ) );
		$this->assertSame( array( $a, $d, $c ), iterator_to_array( $list->walk_down() ) );
		$this->assertTrue( $list->remove_node( $a ) );
		$this->assertFalse( $list->remove_node( $b ) );
		$this->assertFalse( $list->replace_node( $b, $c ) );
		$this->assertFalse( $list->insert_after( $b, $d ) );
		$this->assertSame( array( $d, $c ), iterator_to_array( $list->walk_down() ) );
	}

	/**
	 * Replacement and insertion change which of three equivalent entries is first.
	 */
	public function test_limit_after_replacing_and_inserting_entries() {
		$list = new WP_HTML_Active_Formatting_Elements();
		$one  = new WP_HTML_Token( '1', 'B', false );
		$two  = clone $one;
		$list->push( $one );
		$list->push( $two );
		$list->push( new WP_HTML_Token( '2', 'I', false ) );
		$list->push( new WP_HTML_Token( '3', 'EM', false ) );

		$copy = clone $one;
		$list->replace_node( $one, $copy );
		$list->push( new WP_HTML_Token( '4', 'U', false ) );
		$list->insert_after( $copy, clone $two );
		$list->push( clone $one );
		$this->assertFalse( $list->contains_node( $copy ) );
		$this->assertTrue( $list->contains_node( $two ) );
		$this->assertSame( 6, $list->count() );
	}

	/**
	 * The index must evict the replacement when its group reaches four again.
	 */
	public function test_limit_after_replacement_and_removal() {
		$list = new WP_HTML_Active_Formatting_Elements();
		$one  = new WP_HTML_Token( null, 'B', false );
		$two  = clone $one;
		$copy = clone $one;
		$list->push( $one );
		$list->push( $two );
		$list->push( clone $one );
		$list->push( new WP_HTML_Token( null, 'I', false ) );

		$this->assertTrue( $list->replace_node( $one, $copy ) );
		$this->assertTrue( $list->remove_node( $two ) );
		$list->push( clone $one );
		$this->assertTrue( $list->contains_node( $copy ) );
		$list->push( clone $one );
		$this->assertFalse( $list->contains_node( $copy ) );
		$this->assertSame( 4, $list->count() );
	}
}
