<?php

/**
 * @group formatting
 * @group feed
 *
 * @covers ::wp_encode_text_as_xml_cdata_section
 */
class Tests_Formatting_WpEncodeTextAsXmlCdataSection extends WP_UnitTestCase {

	/**
	 * @ticket 66993
	 *
	 * @dataProvider data_cdata_section_end
	 *
	 * @param string $text     Text to encode.
	 * @param string $expected Expected output.
	 */
	public function test_splits_cdata_section_end( $text, $expected ) {
		$this->assertSame( $expected, wp_encode_text_as_xml_cdata_section( $text ) );
	}

	/**
	 * @ticket 66993
	 *
	 * @dataProvider data_cdata_section_end
	 *
	 * @param string $text Text to encode.
	 */
	public function test_cdata_section_end_parses_as_input( $text ) {
		$this->assertSame( $text, $this->parse( wp_encode_text_as_xml_cdata_section( $text ) ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_cdata_section_end() {
		return array(
			'empty'                 => array( '', '<![CDATA[]]>' ),
			'no section end'        => array( 'a ]] > ]> b', '<![CDATA[a ]] > ]> b]]>' ),
			'section end'           => array( 'a ]]> b', '<![CDATA[a ]]]]><![CDATA[> b]]>' ),
			'two section ends'      => array( ']]>]]>', '<![CDATA[]]]]><![CDATA[>]]]]><![CDATA[>]]>' ),
			'extra brackets'        => array( ']]]]>', '<![CDATA[]]]]]]><![CDATA[>]]>' ),
			'section start and end' => array( '<![CDATA[x]]>', '<![CDATA[<![CDATA[x]]]]><![CDATA[>]]>' ),
			'HTML comment'          => array( '<!--]]>-->', '<![CDATA[<!--]]]]><![CDATA[>-->]]>' ),
			'escaped section end'   => array( ']]&gt;', '<![CDATA[]]&gt;]]>' ),
		);
	}

	/**
	 * @ticket 66993
	 * @ticket 19998
	 *
	 * @dataProvider data_characters
	 *
	 * @param string $text     Text to encode.
	 * @param string $expected Expected text inside the section.
	 */
	public function test_characters( $text, $expected ) {
		$this->assertSame( "<![CDATA[{$expected}]]>", wp_encode_text_as_xml_cdata_section( $text ) );
	}

	/**
	 * @ticket 66993
	 * @ticket 19998
	 *
	 * @dataProvider data_characters
	 *
	 * @param string $text     Text to encode.
	 * @param string $expected Expected text inside the section.
	 */
	public function test_characters_parse( $text, $expected ) {
		// XML parsers normalize CR and CRLF to LF.
		$expected = str_replace( array( "\r\n", "\r" ), "\n", $expected );

		$this->assertSame( $expected, $this->parse( wp_encode_text_as_xml_cdata_section( $text ) ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_characters() {
		return array(
			'ASCII'                       => array( 'a', 'a' ),
			'multibyte'                   => array( "caf\u{E9} \u{1F600}", "caf\u{E9} \u{1F600}" ),
			'invalid lead byte'           => array( ".\xFF.", ".\u{FFFD}." ),
			'truncated sequence'          => array( ".\xE2\x8C.", ".\u{FFFD}." ),
			'surrogate half'              => array( ".\xED\xA0\x80.", ".\u{FFFD}\u{FFFD}\u{FFFD}." ),
			'NUL'                         => array( "a\x00b", "a\u{FFFD}b" ),
			'U+0001 to U+0008'            => array( "a\x01\x08b", "a\u{FFFD}\u{FFFD}b" ),
			'U+000B and U+000C'           => array( "a\x0B\x0Cb", "a\u{FFFD}\u{FFFD}b" ),
			'U+000E to U+001F'            => array( "a\x0E\x1Fb", "a\u{FFFD}\u{FFFD}b" ),
			'tab, LF and CR'              => array( "a\tb\nc\rd\r\ne", "a\tb\nc\rd\r\ne" ),
			'U+FFFE'                      => array( "a\u{FFFE}b", "a\u{FFFD}b" ),
			'U+FFFF'                      => array( "a\u{FFFF}b", "a\u{FFFD}b" ),
			'noncharacter U+FDD0'         => array( "a\u{FDD0}b", "a\u{FDD0}b" ),
			'noncharacter U+1FFFE'        => array( "a\u{1FFFE}b", "a\u{1FFFE}b" ),
			'C1 control U+0085'           => array( "a\u{85}b", "a\u{85}b" ),
			'U+FFFD'                      => array( "a\u{FFFD}b", "a\u{FFFD}b" ),
			'control next to section end' => array( "]]\x00>", "]]\u{FFFD}>" ),
		);
	}

	/**
	 * On sites whose charset is not UTF-8, forbidden controls become `?`
	 * and other bytes are kept.
	 *
	 * @ticket 66993
	 * @ticket 19998
	 *
	 * @dataProvider data_non_utf8_charset
	 *
	 * @param string $text     Text to encode.
	 * @param string $expected Expected text inside the section.
	 */
	public function test_non_utf8_charset( $text, $expected ) {
		add_filter(
			'pre_option_blog_charset',
			static function () {
				return 'ISO-8859-1';
			}
		);

		$encoded = wp_encode_text_as_xml_cdata_section( $text );
		$this->assertSame( "<![CDATA[{$expected}]]>", $encoded );

		$parsed = $this->parse( $encoded, 'ISO-8859-1' );
		$this->assertSame( mb_convert_encoding( $expected, 'UTF-8', 'ISO-8859-1' ), $parsed, 'The parser should read the expected text.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_non_utf8_charset() {
		return array(
			'Latin-1 byte'        => array( "caf\xE9", "caf\xE9" ),
			'C0 control'          => array( "a\x01b", 'a?b' ),
			'NUL'                 => array( "a\x00b", 'a?b' ),
			'tab, LF'             => array( "a\tb\nc", "a\tb\nc" ),
			'UTF-8 U+FFFE bytes'  => array( "a\xEF\xBF\xBEb", "a\xEF\xBF\xBEb" ),
			'invalid UTF-8 bytes' => array( "a\xFFb", "a\xFFb" ),
		);
	}

	/**
	 * @ticket 66993
	 *
	 * @dataProvider data_non_string
	 *
	 * @param mixed $text Value that is not a string.
	 */
	public function test_non_string_returns_empty_string( $text ) {
		$this->assertSame( '', wp_encode_text_as_xml_cdata_section( $text ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_non_string() {
		return array(
			'null'   => array( null ),
			'int'    => array( 1 ),
			'float'  => array( 1.5 ),
			'array'  => array( array( 'a' ) ),
			'object' => array( new stdClass() ),
			'true'   => array( true ),
			'false'  => array( false ),
		);
	}

	/**
	 * Parses a CDATA section as the content of an element.
	 *
	 * @param string $section  CDATA section.
	 * @param string $encoding Optional. Document encoding. Default 'UTF-8'.
	 * @return string Text content of the element.
	 */
	private function parse( $section, $encoding = 'UTF-8' ) {
		$xml = simplexml_load_string( "<?xml version=\"1.0\" encoding=\"{$encoding}\"?><x>{$section}</x>" );

		$this->assertNotFalse( $xml, 'The XML should be well-formed.' );

		return (string) $xml;
	}
}
