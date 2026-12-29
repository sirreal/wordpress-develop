<?php
namespace CssDeclarationFuzz;

class CaseGenerator {
	/** @return array{bucket:string,style:string,expected:array<int,array{name:string,important:bool}>|null} */
	public static function generate( int $seed ): array {
		$prng   = new Prng( (string) $seed, 'case' );
		$bucket = $prng->weighted(
			array(
				'structured'         => 35,
				'mutated'            => 17,
				'eof-repair'         => 10,
				'raw-bytes'          => 5,
				'token-stream'       => 15,
				'token-declarations' => 18,
			)
		);

		if ( 'token-declarations' === $bucket ) {
			return array(
				'bucket'   => $bucket,
				'style'    => self::token_declarations( $prng ),
				'expected' => null,
			);
		}

		if ( 'token-stream' === $bucket ) {
			return array(
				'bucket'   => $bucket,
				'style'    => self::token_stream( $prng ),
				'expected' => null,
			);
		}

		if ( 'structured' === $bucket ) {
			return self::structured( $prng, $bucket );
		}

		if ( 'eof-repair' === $bucket ) {
			return self::eof_repair( $prng );
		}

		if ( 'raw-bytes' === $bucket ) {
			return array(
				'bucket'   => $bucket,
				'style'    => self::raw_bytes( $prng, $prng->int( 0, 192 ) ),
				'expected' => null,
			);
		}

		$case  = self::structured( $prng, $bucket );
		$style = self::mutate( $case['style'], $prng );
		return array(
			'bucket'   => $bucket,
			'style'    => $style,
			'expected' => null,
		);
	}

	/** @return array{bucket:string,style:string,expected:array<int,array{name:string,important:bool}>} */
	private static function structured( Prng $prng, string $bucket ): array {
		$count    = $prng->int( 1, 8 );
		$style    = '';
		$expected = array();

		if ( $prng->chance( 30 ) ) {
			$style .= $prng->chance( 15 ) ? '/*lead*/' : ValueGenerator::ignored_item( $prng );
		}

		for ( $i = 0; $i < $count; $i++ ) {
			$name      = $prng->chance( 50 ) ? self::property( $prng ) : ValueGenerator::property( $prng );
			$value     = $prng->chance( 30 ) ? self::valid_value( $prng ) : ValueGenerator::valid( $prng, 0 === strpos( $name['decoded'], '--' ) );
			$important = $prng->chance( 30 );
			$before    = $prng->choice( array( '', ' ', "\t", "\n", '/*a*/', ' /*a*/ ' ) );
			$after     = $prng->choice( array( '', ' ', "\t", '/*b*/', ' /*b*/ ' ) );
			$priority  = '';
			if ( $important ) {
				$priority = $prng->choice( array( ' !important', '!IMPORTANT', ' !/**/important', " !\timportant", "/**/!\n/**/ImPortant/**/", ' !\\69 mportant', '!importan\\000074', "\t! \\i\\m\\portant " ) );
			}

			$style .= $name['raw'] . $before . ':' . $after . $value . $priority;
			if ( $i + 1 < $count || $prng->chance( 80 ) ) {
				$style .= ';';
			}
			$style .= $prng->choice( array( '', ' ', "\n", '/*between*/', ' /*between*/ ' ) );

			$expected[] = array(
				'name'      => $name['decoded'],
				'important' => $important,
			);

			if ( $i + 1 < $count && $prng->chance( 15 ) ) {
				$style .= ValueGenerator::ignored_item( $prng );
			}
		}

		return array(
			'bucket'   => $bucket,
			'style'    => $style,
			'expected' => $expected,
		);
	}

	/** @return array{bucket:string,style:string,expected:array<int,array{name:string,important:bool}>} */
	private static function eof_repair( Prng $prng ): array {
		$name  = $prng->chance( 50 ) ? self::property( $prng ) : ValueGenerator::property( $prng );
		$value = ValueGenerator::left_open( $prng, 0 === strpos( $name['decoded'], '--' ) );
		return array(
			'bucket' => 'eof-repair',
			'style'  => $name['raw'] . $prng->choice( array( ':', ': ', ':/**/' ) ) . $value,
			'expected' => array(
				array(
					'name'      => $name['decoded'],
					'important' => false,
				),
			),
		);
	}

	/** @return array{raw:string,decoded:string} */
	public static function property( Prng $prng ): array {
		return $prng->choice(
			array(
				array( 'raw' => 'color', 'decoded' => 'color' ),
				array( 'raw' => 'COLOR', 'decoded' => 'color' ),
				array( 'raw' => 'background-image', 'decoded' => 'background-image' ),
				array( 'raw' => 'margin-top', 'decoded' => 'margin-top' ),
				array( 'raw' => 'font-family', 'decoded' => 'font-family' ),
				array( 'raw' => '--tone', 'decoded' => '--tone' ),
				array( 'raw' => '--Tone', 'decoded' => '--Tone' ),
				array( 'raw' => 'c\\6f lor', 'decoded' => 'color' ),
				array( 'raw' => '\\63 olor', 'decoded' => 'color' ),
				array( 'raw' => '--\\54 one', 'decoded' => '--Tone' ),
			)
		);
	}

	public static function valid_value( Prng $prng ): string {
		return $prng->choice(
			array(
				'red',
				'10px',
				'-1.25e2ms',
				'calc(100% - 2px)',
				'var(--x, rgb(1 2 3 / .5))',
				'linear-gradient(45deg, red, #00ff00)',
				'"a; !important"',
				"'line\\A break'",
				'url(image.png)',
				'url("x;y.png")',
				'[a;b]',
				'{x:y; z:w}',
				'/*before*/ green /*after*/',
				'attr(data-x type(<number>), 1)',
				'color(display-p3 1 0 0 / 50%)',
			)
		);
	}

	public static function mutation_value( int $seed ): string {
		return 'var(--fuzz-' . ( $seed % 97 ) . ', calc(1px + 2%))';
	}

	public static function append_property( int $seed ): string {
		return 0 === $seed % 3 ? '--Fuzz' . ( $seed % 31 ) : 'fuzz-prop-' . ( $seed % 31 );
	}

	private static function mutate( string $style, Prng $prng ): string {
		$rounds = $prng->int( 1, 5 );
		for ( $round = 0; $round < $rounds; $round++ ) {
			$at = $prng->int( 0, strlen( $style ) );
			switch ( $prng->int( 0, 4 ) ) {
				case 0:
					$style = substr( $style, 0, $at ) . self::raw_bytes( $prng, $prng->int( 1, 8 ) ) . substr( $style, $at );
					break;
				case 1:
					if ( strlen( $style ) > 0 ) {
						$length = $prng->int( 1, min( 12, strlen( $style ) - min( $at, strlen( $style ) - 1 ) ) );
						$at     = min( $at, strlen( $style ) - 1 );
						$style  = substr( $style, 0, $at ) . substr( $style, $at + $length );
					}
					break;
				case 2:
					$style = substr( $style, 0, $at );
					break;
				case 3:
					$style = substr( $style, 0, $at ) . $prng->choice( array( "\0", "\r", "\f", "\xc0", "\xed\xa0\x80", '\\', '/*' ) ) . substr( $style, $at );
					break;
				case 4:
					if ( strlen( $style ) > 0 ) {
						$at    = min( $at, strlen( $style ) - 1 );
						$style = substr( $style, 0, $at ) . str_repeat( $style[ $at ], $prng->int( 2, 8 ) ) . substr( $style, $at + 1 );
					}
					break;
			}
		}
		return substr( $style, 0, 512 );
	}

	private static function raw_bytes( Prng $prng, int $length ): string {
		$alphabet = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-_:;!#.%()[]{}'\"/\\ \t\n\r\f\0";
		$out      = '';
		for ( $i = 0; $i < $length; $i++ ) {
			if ( $prng->chance( 8 ) ) {
				$out .= chr( $prng->int( 0x80, 0xff ) );
			} else {
				$out .= $alphabet[ $prng->int( 0, strlen( $alphabet ) - 1 ) ];
			}
		}
		return $out;
	}

	/**
	 * Concatenates CSS fragments chosen to reach every token type and the
	 * tokenizer's edge cases: escapes, NUL, invalid UTF-8, CR/LF/FF,
	 * non-ASCII names, mixed-case `url(`, and strings, URLs, comments and
	 * blocks left open at the end of the input.
	 */
	public static function token_stream( Prng $prng ): string {
		$css   = '';
		$count = $prng->int( 1, 24 );
		// Comments keep tokens apart that the serializer must also keep apart.
		$separator = $prng->chance( 30 ) ? '/**/' : '';
		for ( $i = 0; $i < $count; $i++ ) {
			$css .= self::token_fragment( $prng ) . $separator;
		}

		if ( $prng->chance( 40 ) ) {
			$css .= $prng->choice( self::EOF_TAILS );
		}

		if ( $prng->chance( 15 ) && strlen( $css ) > 1 ) {
			$css = substr( $css, 0, $prng->int( 1, strlen( $css ) - 1 ) );
		}

		return substr( $css, 0, 512 );
	}

	/** Writes declarations with token streams as values, so most values have adjacent or malformed tokens. */
	private static function token_declarations( Prng $prng ): string {
		$style = '';
		$count = $prng->int( 1, 4 );
		for ( $i = 0; $i < $count; $i++ ) {
			$style .= ValueGenerator::property( $prng )['raw'] . $prng->choice( array( ':', ': ', ' :', '/**/:/**/' ) );
			for ( $j = $prng->int( 0, 6 ); $j > 0; $j-- ) {
				$style .= self::token_fragment( $prng );
			}
			$style .= $prng->choice( array( '', '', '', '!important', ' ! important ', '!important!important', '!importan\\74 ', '!important x', '!x', '!', '(!important', '!important/*' ) );
			if ( $i + 1 < $count ) {
				$style .= $prng->choice( array( ';', ';', '; ', ')}];', '";', "\n;" ) );
			}
		}
		if ( $prng->chance( 40 ) ) {
			$style .= $prng->choice( self::EOF_TAILS );
		}
		return substr( $style, 0, 512 );
	}

	/** Fragments that leave a token or block open at the end of the input. */
	private const EOF_TAILS = array(
		'"open', "'open\\", '"', 'url(', 'url(a', 'URL(a b', 'url(a\\', 'url( ', '/*', '/* open *', 'calc(1px', 'f([{', 'a\\', '#a\\', '@x\\', '1px\\', '\\', 'uRl(x', 'url("a', 'u\\72l(a', '-\\', '--\\', '"\\', "'a\\\r", 'url(a ', "url(a\n\t", "url(\n", 'url(a\\\\', "\"a\\\n", "\"a\\\r\n", "'a\\\f", '"a\\\\', '/*/', '1e', '1e+', '+', '-', '.', '+.', '-.', '<!-', '<!', '--', '#', '#-', '@', '@-', 'é', "\xe2\x82", "a\xf0\x9f", '[(', '{[',
	);

	/** Token fragments grouped by the tokenizer paths they reach. */
	private const TOKEN_FRAGMENTS = array(
		'ident'       => array( 'a', 'Foo', '-x', '--', '--x', '-', '_a', 'é', '中文', "\u{00A0}", "\u{FEFF}", "\u{2028}", "\u{10FFFF}", 'e3', 'E-3', 'important', 'inherit' ),
		'escape'      => array( '\\', '\\41', '\\41 ', '\\0', '\\0 ', '\\110000', '\\d800 ', '\\DFFF', '\\\n', "\\\r\n", "\\\f", '\\fffff', '\\FFFFFFF', '\\g', "\\\0", "\\\x80", '\\é', '\\ ', '\\-', '\\2d', '\\30 ', '\\\\', "\\\r", '\\D7FF ', '\\d800', '\\dfff ', '\\e000 ', '\\10ffff ', "\\41\r\n", "\\41\f", "\\\u{FFFF}", 'a\\', '\\9', '\\a ', '\\20 ' ),
		'number'      => array( '1', '-1', '+.5', '1e3', '1E-3', '1e', '1.', '.5%', '10px', '1\\65 3', '1e3px', '0x', '+', '.', '-.5em', '1e+', '1e-x', '-0', '+-1', '9999999999999999999', '1--a', '1\\', '50%', '0', '9', '.0', '.9', '+0', '-9', '+.0', '-.9', '1.0', '1.9', '1e0', '1e9', '1e+0', '1e-9', '+.', '-.', '-.a', '09', '1e1e1', '1.5.5', '1E9x', '1-', '1-\\', '1%%' ),
		'string'      => array( '"a"', "'b'", '"a\\"b"', "\"x\\\n y\"", "\"bad\n", "'bad\r", "\"bad\f", '"\\', '"a\\', '""', "''", '"\\0"', '"é"', "\"\0\"", '"\\22"', "\"a\\\r\nb\"", "'a\\\rb'", "\"a\\\fb\"", "\"\\\n\\\n\"", "\"a\\\n\\41 \"", "'\x01'", "\"\xff\"", "'\\''", '"\\d800 "', "'\\\0'" ),
		'url'         => array( 'url(a)', 'uRl(a b)', 'URL( x )', 'url("q")', "url( 'q' )", "url(a'b)", 'url(a(b)', 'url(\\29 )', 'url()', 'url( )', 'u\\72l(x)', '\\75 rl(x)', 'url(a\\)', "url(\0)", "url(\x7f)", 'url(a"b)', "url(a\nb)", 'url(é)', 'url(a\\\n)', "url(\x01)", "url(\x08)", "url(\x0b)", "url(\x0e)", "url(\x1f)", "url(\xff)", "url(a\t\n)", "url(\r\na\f)", 'url(a\\)b)', 'url(a b\\)c)', 'url(\\41 b)', 'url(a\\', 'url(/**/)', "url(\n\"q\")", "url(\t 'q')", 'url(;)', 'url({)', 'url(a\\20 b)', 'url(\\1 b)', 'url(\\a )', 'url(\\7f)', 'url(\\0)' ),
		'function'    => array( 'calc(', 'rgb(', 'VAR(', 'f\\(', 'URL(', 'a(', '-x(', '--y(', '\\66(', 'é(', '--(', 'url-prefix(', 'url\\(' ),
		'punctuation' => array( '(', ')', '[', ']', '{', '}', ':', ';', ',', '<!--', '-->', '<!-', '<!', '--!>', '@', '@media', '@-x', '@--', '@1', '@\\31', '#', '#a', '#1a', '#-', '#--', '#-1', '#\\31', '#é', '!', '%', '*', '/', '<', '>', '&', '|', '~', '$', '^', '=', 'u+1', 'U+0-7F', '!important', '</**/!/**/--x', '</**/!/**/--', '<!/**/--', '</**/!--', '--/**/>', '-/**/->', '-/**/-/**/>', '-+>', '- >', '-.>', '->', '<!x-', '<!-x', '<--' ),
		'comment'     => array( '/*c*/', '/**/', '/*/', '/***/', "/*\0*/", "/*\r\n*/", '/*"*/' ),
		'whitespace'  => array( ' ', "\t", "\n", "\r", "\r\n", "\f", '  ', "\n\r" ),
		'bytes'       => array( "\0", "\x80", "\xc0", "\xc0\x80", "\xff", "\xed\xa0\x80", "\xf4\x90\x80\x80", "\xe2\x82", "\xf0\x9f", "\x7f", "\x01", "\x0b" ),
	);

	private static function token_fragment( Prng $prng ): string {
		$group = $prng->weighted(
			array(
				'ident'       => 16,
				'escape'      => 12,
				'number'      => 10,
				'string'      => 8,
				'url'         => 8,
				'function'    => 7,
				'punctuation' => 16,
				'comment'     => 5,
				'whitespace'  => 12,
				'bytes'       => 6,
			)
		);

		return $prng->choice( self::TOKEN_FRAGMENTS[ $group ] );
	}

	/** Values for WP_CSS_Builder: quotes, escapes, controls, NUL, invalid UTF-8 and non-ASCII. */
	public static function builder_value( int $seed ): string {
		$prng  = new Prng( (string) $seed, 'builder' );
		$parts = array(
			'a', 'z', 'A', 'Z', '0', '9', '-', '--', '_', ' ', '"', "'", '\\', '(', ')', ';', ':', ',', '{', '}', '<', '>', '&', '#', '@', '.', '+', '%', '*', '/', '!', 'e', 'E',
			"\0", "\t", "\n", "\r", "\f", "\x01", "\x1f", "\x7f",
			"\x80", "\xc0", "\xc0\x80", "\xff", "\xed\xa0\x80", "\xf4\x90\x80\x80", "\xe2\x82",
			'é', '中', "\u{80}", "\u{B6}", "\u{B8}", "\u{BF}", "\u{C0}", "\u{D6}", "\u{D8}", "\u{F6}", "\u{F7}", "\u{F8}", "\u{37D}", "\u{37F}", "\u{1FFF}", "\u{2000}", "\u{200D}", "\u{200E}", "\u{203E}", "\u{203F}", "\u{2040}", "\u{2041}", "\u{206F}", "\u{2070}", "\u{218F}", "\u{2190}", "\u{2BFF}", "\u{2C00}", "\u{2FEF}", "\u{2FF0}", "\u{3000}", "\u{3001}", "\u{D7FF}", "\u{E000}", "\u{F8FF}", "\u{F900}", "\u{FDCF}", "\u{FDD0}", "\u{FDEF}", "\u{FDF0}", "\u{FFFF}", "\u{10000}", "\u{00A0}", "\u{00B7}", "\u{00D7}", "\u{037E}", "\u{200B}", "\u{200C}", "\u{2028}", "\u{FEFF}", "\u{FFFD}", "\u{FFFE}", "\u{1F600}", "\u{10FFFF}",
		);

		$value = '';
		$count = $prng->int( 1, 12 );
		for ( $i = 0; $i < $count; $i++ ) {
			$value .= $prng->choice( $parts );
		}

		return $value;
	}
}
