<?php
namespace CssDeclarationFuzz;

class CaseGenerator {
	/** @return array{bucket:string,style:string,expected:array<int,array{name:string,important:bool}>|null} */
	public static function generate( int $seed ): array {
		$prng   = new Prng( (string) $seed, 'case' );
		$bucket = $prng->weighted(
			array(
				'structured'   => 45,
				'mutated'      => 20,
				'eof-repair'   => 8,
				'raw-bytes'    => 7,
				'token-stream' => 20,
			)
		);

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
			$style .= $prng->choice( array( ';', ';; ', 'garbage;', ':bad;', '@ignored x;', '/*lead*/' ) );
		}

		for ( $i = 0; $i < $count; $i++ ) {
			$name      = self::property( $prng );
			$value     = self::valid_value( $prng );
			$important = $prng->chance( 30 );
			$before    = $prng->choice( array( '', ' ', "\t", "\n", '/*a*/', ' /*a*/ ' ) );
			$after     = $prng->choice( array( '', ' ', "\t", '/*b*/', ' /*b*/ ' ) );
			$priority  = '';
			if ( $important ) {
				$priority = $prng->choice( array( ' !important', '!IMPORTANT', ' !/**/important', " !\timportant" ) );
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
				$style .= $prng->choice( array( 'garbage;', ':bad;', '@ignored;', '{};' ) );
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
		$name  = self::property( $prng );
		$value = $prng->choice(
			array(
				'var(--x',
				'calc(1px + (2%',
				'[one {two: three',
				'{one: [two',
				'url(image.png',
			)
		);
		return array(
			'bucket' => 'eof-repair',
			'style'  => $name['raw'] . ': ' . $value,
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
		for ( $i = 0; $i < $count; $i++ ) {
			$css .= self::token_fragment( $prng );
		}

		if ( $prng->chance( 40 ) ) {
			$css .= $prng->choice( self::EOF_TAILS );
		}

		if ( $prng->chance( 15 ) && strlen( $css ) > 1 ) {
			$css = substr( $css, 0, $prng->int( 1, strlen( $css ) - 1 ) );
		}

		return substr( $css, 0, 512 );
	}

	/** Fragments that leave a token or block open at the end of the input. */
	private const EOF_TAILS = array(
		'"open', "'open\\", '"', 'url(', 'url(a', 'URL(a b', 'url(a\\', 'url( ', '/*', '/* open *', 'calc(1px', 'f([{', 'a\\', '#a\\', '@x\\', '1px\\', '\\', 'uRl(x', 'url("a', 'u\\72l(a', '-\\', '--\\', '"\\', "'a\\\r",
	);

	/** Token fragments grouped by the tokenizer paths they reach. */
	private const TOKEN_FRAGMENTS = array(
		'ident'       => array( 'a', 'Foo', '-x', '--', '--x', '-', '_a', 'é', '中文', "\u{00A0}", "\u{FEFF}", "\u{2028}", "\u{10FFFF}", 'e3', 'E-3', 'important', 'inherit' ),
		'escape'      => array( '\\', '\\41', '\\41 ', '\\0', '\\0 ', '\\110000', '\\d800 ', '\\DFFF', '\\\n', "\\\r\n", "\\\f", '\\fffff', '\\FFFFFFF', '\\g', "\\\0", "\\\x80", '\\é', '\\ ', '\\-', '\\2d', '\\30 ', '\\\\' ),
		'number'      => array( '1', '-1', '+.5', '1e3', '1E-3', '1e', '1.', '.5%', '10px', '1\\65 3', '1e3px', '0x', '+', '.', '-.5em', '1e+', '1e-x', '-0', '+-1', '9999999999999999999', '1--a', '1\\', '50%' ),
		'string'      => array( '"a"', "'b'", '"a\\"b"', "\"x\\\n y\"", "\"bad\n", "'bad\r", "\"bad\f", '"\\', '"a\\', '""', "''", '"\\0"', '"é"', "\"\0\"", '"\\22"' ),
		'url'         => array( 'url(a)', 'uRl(a b)', 'URL( x )', 'url("q")', "url( 'q' )", "url(a'b)", 'url(a(b)', 'url(\\29 )', 'url()', 'url( )', 'u\\72l(x)', '\\75 rl(x)', 'url(a\\)', "url(\0)", "url(\x7f)", 'url(a"b)', "url(a\nb)", 'url(é)', 'url(a\\\n)' ),
		'function'    => array( 'calc(', 'rgb(', 'VAR(', 'f\\(', 'URL(', 'a(', '-x(', '--y(', '\\66(', 'é(' ),
		'punctuation' => array( '(', ')', '[', ']', '{', '}', ':', ';', ',', '<!--', '-->', '<!-', '<!', '--!>', '@', '@media', '@-x', '@--', '@1', '@\\31', '#', '#a', '#1a', '#-', '#--', '#-1', '#\\31', '#é', '!', '%', '*', '/', '<', '>', '&', '|', '~', '$', '^', '=', 'u+1', 'U+0-7F', '!important' ),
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
			'a', 'Z', '0', '9', '-', '--', '_', ' ', '"', "'", '\\', '(', ')', ';', ':', ',', '{', '}', '<', '>', '&', '#', '@', '.', '+', '%', '*', '/', '!', 'e', 'E',
			"\0", "\t", "\n", "\r", "\f", "\x01", "\x1f", "\x7f",
			"\x80", "\xc0", "\xc0\x80", "\xff", "\xed\xa0\x80", "\xf4\x90\x80\x80", "\xe2\x82",
			'é', '中', "\u{00A0}", "\u{00B7}", "\u{00D7}", "\u{037E}", "\u{200B}", "\u{200C}", "\u{2028}", "\u{FEFF}", "\u{FFFD}", "\u{FFFE}", "\u{1F600}", "\u{10FFFF}",
		);

		$value = '';
		$count = $prng->int( 1, 12 );
		for ( $i = 0; $i < $count; $i++ ) {
			$value .= $prng->choice( $parts );
		}

		return $value;
	}
}
