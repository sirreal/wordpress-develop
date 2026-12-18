<?php
/**
 * Unit tests for the HTML API ensuring proper handling of behaviors related to
 * active format reconstruction.
 *
 * @package WordPress
 * @subpackage HTML-API
 *
 * @since 6.5.0
 *
 * @group html-api
 *
 * @coversDefaultClass WP_HTML_Processor
 */
class Tests_HtmlApi_WpHtmlSupportRequiredActiveFormatReconstruction extends WP_UnitTestCase {
	/**
	 * Ensures that active formats are properly reconstructed when visiting text nodes,
	 * verifying that the proper breadcrumbs are maintained when scanning through HTML.
	 *
	 * @ticket 60455
	 */
	public function test_reconstructs_active_formats_on_text_nodes() {
		$processor = WP_HTML_Processor::create_fragment( '<p><b>One<p><source>Two<source>' );

		// The SOURCE element doesn't trigger reconstruction, and this test asserts that.
		$this->assertTrue(
			$processor->next_tag( 'SOURCE' ),
			'Should have found the first custom element.'
		);

		$this->assertSame(
			array( 'HTML', 'BODY', 'P', 'SOURCE' ),
			$processor->get_breadcrumbs(),
			'Should have closed formatting element at first P element.'
		);

		// Only the text between the two SOURCE elements triggers reconstruction.
		$this->assertTrue( $processor->next_tag( 'SOURCE' ) );
		$this->assertSame( array( 'HTML', 'BODY', 'P', 'B', 'SOURCE' ), $processor->get_breadcrumbs() );
		$this->assertNull( $processor->get_last_error() );
	}
}
