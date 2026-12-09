<?php

/**
 * Test the RSS 1.0 (RDF) feed by generating a feed and parsing it.
 *
 * @group feed
 */
class Tests_Feed_RDF extends WP_UnitTestCase {

	/**
	 * Buffers the output of the RDF feed template.
	 *
	 * @return string Feed output.
	 */
	private function do_rdf() {
		ob_start();
		global $post;
		try {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@require ABSPATH . 'wp-includes/feed-rdf.php';
			$out = ob_get_clean();
		} catch ( Exception $e ) {
			$out = ob_get_clean();
			throw $e;
		}
		return $out;
	}

	/**
	 * Data provider for HTML that contains the CDATA section end, `]]>`.
	 *
	 * @return array[]
	 */
	public static function data_html_with_cdata_end() {
		return array(
			'end tag' => array( 'Nice post! </]]>' ),
			'comment' => array( '<!--]]>-->' ),
		);
	}

	/**
	 * A manual excerpt containing `]]>` must not end the CDATA section around it.
	 *
	 * @ticket 66993
	 *
	 * @dataProvider data_html_with_cdata_end
	 *
	 * @param string $excerpt Manual excerpt.
	 */
	public function test_excerpt_with_cdata_end( $excerpt ) {
		self::factory()->post->create( array( 'post_excerpt' => $excerpt ) );

		$this->go_to( '/?feed=rdf' );
		$xml = xml_to_array( $this->do_rdf() );

		$items = xml_find( $xml, 'rdf:RDF', 'item' );
		$this->assertCount( 1, $items, 'The feed should have one item.' );

		$description = xml_find( $items[0]['child'], 'description' );
		$this->assertSame( $excerpt, $description[0]['content'] );
	}

	/**
	 * Post content with a character XML forbids must not make the feed not well-formed.
	 *
	 * @ticket 66993
	 * @ticket 19998
	 */
	public function test_content_with_forbidden_character() {
		// KSES removes U+000C on save; users with `unfiltered_html` save it unchanged.
		kses_remove_filters();

		self::factory()->post->create( array( 'post_content' => "Form\u{000C}feed" ) );

		$this->go_to( '/?feed=rdf' );
		$xml = xml_to_array( $this->do_rdf() );

		$items = xml_find( $xml, 'rdf:RDF', 'item' );
		$this->assertCount( 1, $items, 'The feed should have one item.' );

		$content = xml_find( $items[0]['child'], 'content:encoded' );
		$this->assertStringContainsString( "Form\u{FFFD}feed", $content[0]['content'] );
	}

	/**
	 * An author display name with a character XML forbids must not make the feed not well-formed.
	 *
	 * @ticket 66993
	 * @ticket 19998
	 */
	public function test_author_with_forbidden_character() {
		global $wpdb;

		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		// wp_insert_user() removes U+000C from display names, but the users table can hold it.
		$wpdb->update( $wpdb->users, array( 'display_name' => "Form\u{000C}feed" ), array( 'ID' => $user_id ) );
		clean_user_cache( $user_id );

		self::factory()->post->create( array( 'post_author' => $user_id ) );

		$this->go_to( '/?feed=rdf' );
		$xml = xml_to_array( $this->do_rdf() );

		$items = xml_find( $xml, 'rdf:RDF', 'item' );
		$this->assertCount( 1, $items, 'The feed should have one item.' );

		$creator = xml_find( $items[0]['child'], 'dc:creator' );
		$this->assertSame( "Form\u{FFFD}feed", $creator[0]['content'] );
	}
}
