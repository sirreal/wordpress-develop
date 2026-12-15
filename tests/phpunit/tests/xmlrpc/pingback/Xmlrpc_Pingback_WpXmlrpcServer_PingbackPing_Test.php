<?php

/**
 * Tests for the XML-RPC pingback.ping method.
 *
 * @group xmlrpc
 * @group comment
 *
 * @covers wp_xmlrpc_server::pingback_ping
 */
class Xmlrpc_Pingback_WpXmlrpcServer_PingbackPing_Test extends WP_XMLRPC_UnitTestCase {

	private int $post_id;

	public function set_up() {
		parent::set_up();

		$this->post_id = self::factory()->post->create( array( 'ping_status' => 'open' ) );
		$target        = get_permalink( $this->post_id );

		add_filter(
			'pre_http_request',
			static function () use ( $target ) {
				return array( 'body' => '<title>Source</title><p><a href="' . $target . '">Target</a></p>' );
			}
		);

		// Inspect the fault before the default filter removes the message.
		remove_filter( 'xmlrpc_pingback_error', 'xmlrpc_pingback_error' );
	}

	/**
	 * @return string|IXR_Error
	 */
	private function send_pingback() {
		return $this->myxmlrpcserver->pingback_ping( array( home_url( '/source/' ), get_permalink( $this->post_id ) ) );
	}

	public function test_failed_insert_returns_a_fault(): void {
		// Keep the author too long for the column on both insert attempts.
		add_filter(
			'pre_comment_author_name',
			static function () {
				return str_repeat( 'a', 256 );
			}
		);

		$result = $this->send_pingback();

		$this->assertIXRError( $result );
		$this->assertSame( 0, $result->code );
		$this->assertSame( 'Could not save the pingback.', $result->message );
		$this->assertSame( 0, did_action( 'pingback_post' ) );
	}

	public function test_duplicate_comment_returns_a_fault(): void {
		add_filter( 'duplicate_comment_id', '__return_true' );

		$result = $this->send_pingback();

		$this->assertIXRError( $result );
		$this->assertSame( 0, $result->code );
		$this->assertStringContainsString( 'Duplicate comment detected', $result->message );
		$this->assertSame( 0, did_action( 'pingback_post' ) );
	}

	public function test_success_fires_pingback_post_with_the_comment_id(): void {
		$action = new MockAction();
		add_action( 'pingback_post', array( $action, 'action' ) );

		$result = $this->send_pingback();

		$this->assertIsString( $result );
		$comments = get_comments(
			array(
				'post_id' => $this->post_id,
				'type'    => 'pingback',
			)
		);
		$this->assertCount( 1, $comments );
		$this->assertSame( array( array( (int) $comments[0]->comment_ID ) ), $action->get_args() );
	}
}
