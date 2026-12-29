<?php

/**
 * Test the RSS 0.92 feed by generating a feed and parsing it.
 *
 * @group feed
 */
class Tests_Feed_RSS extends WP_UnitTestCase {

	/**
	 * Buffers the output of the RSS 0.92 feed template.
	 *
	 * @return string Feed output.
	 */
	private function do_rss() {
		ob_start();
		global $post;
		try {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@require ABSPATH . 'wp-includes/feed-rss.php';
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

		$this->go_to( '/?feed=rss' );
		$xml = xml_to_array( $this->do_rss() );

		$items = xml_find( $xml, 'rss', 'channel', 'item' );
		$this->assertCount( 1, $items, 'The feed should have one item.' );

		$description = xml_find( $items[0]['child'], 'description' );
		$this->assertSame( $excerpt, $description[0]['content'] );
	}
}
