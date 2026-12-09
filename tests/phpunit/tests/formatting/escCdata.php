<?php

/**
 * @group formatting
 *
 * @covers ::esc_cdata
 */
class Tests_Formatting_EscCdata extends WP_UnitTestCase {

	/**
	 * @ticket 66993
	 *
	 * @dataProvider data_esc_cdata
	 *
	 * @param string $text     Text to prepare.
	 * @param string $expected Expected output.
	 */
	public function test_esc_cdata( $text, $expected ) {
		$this->assertSame( $expected, esc_cdata( $text ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_esc_cdata() {
		return array(
			'empty'                 => array( '', '' ),
			'no section end'        => array( 'a ]] > ]> b', 'a ]] > ]> b' ),
			'section end'           => array( 'a ]]> b', 'a ]]]]><![CDATA[> b' ),
			'two section ends'      => array( ']]>]]>', ']]]]><![CDATA[>]]]]><![CDATA[>' ),
			'extra brackets'        => array( ']]]]>', ']]]]]]><![CDATA[>' ),
			'section start and end' => array( '<![CDATA[x]]>', '<![CDATA[x]]]]><![CDATA[>' ),
			'HTML comment'          => array( '<!--]]>-->', '<!--]]]]><![CDATA[>-->' ),
			'escaped section end'   => array( ']]&gt;', ']]&gt;' ),
		);
	}

	/**
	 * An XML parser reads the prepared text back as the input.
	 *
	 * @ticket 66993
	 *
	 * @dataProvider data_esc_cdata
	 *
	 * @param string $text Text to prepare.
	 */
	public function test_esc_cdata_parses_as_input( $text ) {
		$xml = simplexml_load_string( '<x><![CDATA[' . esc_cdata( $text ) . ']]></x>' );

		$this->assertNotFalse( $xml, 'The XML should be well-formed.' );
		$this->assertSame( $text, (string) $xml );
	}
}
