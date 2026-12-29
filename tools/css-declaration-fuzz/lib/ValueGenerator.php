<?php
namespace CssDeclarationFuzz;

/** Generates property names and declaration values whose validity is known, and ones that may be invalid. */
class ValueGenerator {
	/** Component values that are complete and may appear anywhere in a declaration value. */
	private const COMPONENTS = array(
		'red', 'important', 'IMPORTANT', '-x', '--x', '--', 'é', '中文', "a\u{00B7}b", 'url', '\\75 rl', '\\69mportant', 'a\\;b', 'a\\:b', '\\!important', 'x\\0 y', '\\31 a',
		'0', '9', '10px', '-1.25e2ms', '+.5', '1e9', '1e-0%', '50%', '1\\65 3', '1--a', '0\\25 ',
		'""', "''", '"a;b"', "'!important'", '"\\22 }"', "\"x\\\n y\"", "\"x\\\r\ny\"", '"/*"', "'*/'", '"é"',
		'url()', 'url( a )', 'URL(a\\)b)', "url('x;y')", 'url("a)b")', 'uRl(\\29 )', 'url(/*)', 'url(a;b)', 'url(!important)',
		'#fff', '#1a', '#\\31 ', '@media', '@-x', '#', '@',
		'+', '-', '*', '/', '.', '<', '>', '=', '%', '&', '|', '~', '$', '^', '?', ',', ':', '<!--', '-->', '--/**/>', "\\\n", "\\\r\n",
	);

	/** Text allowed inside a block and not at the top level of a value. */
	private const BLOCK_ONLY = array( ';', '!', '!important', '! important', ';;', 'a:b;', '{}', '{a;b}', '@x {};', '</**/!/**/--x', '</**/!/**/x' );

	private const SEPARATORS = array( ' ', ' ', "\n", "\t", "\r\n", "\f", '/**/', '/*;*/', ' /*!important*/ ', '/*"*/' );

	/** Block openers and their closers. */
	private const BLOCKS = array( '(' => ')', '[' => ']', 'f(' => ')', 'VAR(' => ')', '-x(' => ')', '\\66 n(' => ')' );

	/** Token text left open at the end of the input that a declaration keeps. */
	private const OPEN_ENDINGS = array(
		'"open', "'open", "'open\\", '"\\', '"a\\\\', "\"a\\\n", 'url(', 'url( ', 'url(a', 'url(a ', "url(a\n", 'url(a\\', 'url(a\\\\', '/*', '/*c', '/* c *', '/*"', 'a\\', '--a\\', '#a\\', '@x\\', '1px\\', '1\\',
	);

	/** Generates a value that a declaration with the given kind of name accepts. */
	public static function valid( Prng $prng, bool $is_custom ): string {
		// A `{}` block is the entire value, except in a custom property.
		if ( $prng->chance( 8 ) ) {
			return self::block( $prng, '{', '}', 0 );
		}

		$value = '';
		$count = $prng->weighted( array( '1' => 40, '2' => 25, '3' => 20, '6' => 15 ) );
		for ( $i = 0; $i < (int) $count; $i++ ) {
			if ( $i > 0 ) {
				$value .= $prng->choice( self::SEPARATORS );
			}
			$value .= $is_custom && $prng->chance( 10 ) ? self::block( $prng, '{', '}', 1 ) : self::component( $prng, 0 );
		}
		return $value;
	}

	/** Generates a value that may be invalid: adjacent tokens, stray closers, `;`, `!` and open text. */
	public static function any( Prng $prng ): string {
		$is_custom = $prng->chance( 50 );
		switch ( $prng->int( 0, 5 ) ) {
			case 0:
				return CaseGenerator::token_stream( $prng );
			case 1:
				return self::valid( $prng, $is_custom ) . $prng->choice( array( '!', '!x', '! important', '!/**/important', ' !\\69mportant', '!important!', ';', '; ', ')', '}', ']', '{}', "\\", '/*', '/**/', ' ', "\"\n", 'url(a b)', 'url(a', '(', '[', '"' ) );
			case 2:
				return $prng->choice( array( '', ' ', '/**/', '!important', '!', ';', '{', '}', '{a}{b}', '{a} b', 'a {b}', '{a}/**/', ' {a} ', '{a}[b]' ) );
			case 3:
				return self::left_open( $prng, $is_custom );
			case 4:
				$value = self::valid( $prng, $is_custom );
				$at    = $prng->int( 0, strlen( $value ) );
				return substr( $value, 0, $at ) . $prng->choice( array( ';', '!', '(', ')', '[', ']', '{', '}', '"', "'", "\n", '\\', '/*', '*/', "\0", "\xff" ) ) . substr( $value, $at );
			default:
				return self::valid( $prng, $is_custom );
		}
	}

	/** Generates a value that the end of the input closes. */
	public static function left_open( Prng $prng, bool $is_custom ): string {
		$value = '';
		if ( $prng->chance( 60 ) ) {
			$value .= self::component( $prng, 0 ) . $prng->choice( self::SEPARATORS );
		}
		$is_first = '' === $value;
		$count    = $prng->int( 0, 4 );
		for ( $i = 0; $i < $count; $i++ ) {
			$value .= ( $is_custom || $is_first || $i > 0 ) && $prng->chance( 25 ) ? '{' : $prng->choice( array_keys( self::BLOCKS ) );
			if ( $prng->chance( 50 ) ) {
				$value .= $prng->choice( self::BLOCK_ONLY ) . $prng->choice( self::SEPARATORS );
			}
		}
		if ( 0 === $count || $prng->chance( 75 ) ) {
			// A comment is not a value.
			$value .= ( 0 === $count && $is_first ? 'x ' : '' ) . $prng->choice( self::OPEN_ENDINGS );
		}
		return $value;
	}

	private static function component( Prng $prng, int $depth ): string {
		if ( $depth < 4 && $prng->chance( 20 ) ) {
			$open = $prng->choice( array_keys( self::BLOCKS ) );
			return self::block( $prng, $open, self::BLOCKS[ $open ], $depth );
		}
		return $prng->choice( self::COMPONENTS );
	}

	private static function block( Prng $prng, string $open, string $close, int $depth ): string {
		$out   = $open;
		$count = $prng->int( 0, 3 );
		for ( $i = 0; $i < $count; $i++ ) {
			$out .= $prng->chance( 25 ) ? $prng->choice( self::BLOCK_ONLY ) : self::component( $prng, $depth + 1 );
			$out .= $prng->choice( self::SEPARATORS );
		}
		return $out . $close;
	}

	/**
	 * Generates a property name with some characters escaped.
	 *
	 * @return array{raw:string,decoded:string}
	 */
	public static function property( Prng $prng ): array {
		$name = $prng->choice( array( 'color', 'Margin-Top', '-webkit-Mask', '--tone', '--Tone', '--1', '---', '--é', 'é', '_x', '-é', 'a;b', 'a:b', '1x', '-1', '-', 'a b', '--{', 'x!', "a\u{FFFD}b", '--a\\b' ) );
		$raw  = '';
		foreach ( mb_str_split( $name, 1, 'UTF-8' ) as $i => $character ) {
			$is_name = 1 === preg_match( '/[A-Za-z_\x80-\xFF-]/', $character ) || ( ctype_digit( $character ) && ( $i > 1 || ( 1 === $i && '-' !== $name[0] ) || ( 0 < $i && '--' === substr( $name, 0, 2 ) ) ) );
			$is_name = $is_name && '-' !== $name;
			if ( $is_name && $prng->chance( 85 ) ) {
				$raw .= $character;
			} elseif ( ! ctype_xdigit( $character ) && $prng->chance( 40 ) ) {
				$raw .= '\\' . $character;
			} else {
				$raw .= sprintf( $prng->choice( array( '\\%x ', '\\%06X', "\\%X\n", "\\%04x\r\n", '\\%05x	' ) ), mb_ord( $character, 'UTF-8' ) );
			}
		}
		return array(
			'raw'     => $raw,
			'decoded' => 0 === strpos( $name, '--' ) ? $name : strtolower( $name ),
		);
	}

	/** Generates an unescaped property name that may be invalid. */
	public static function any_name( Prng $prng ): string {
		if ( $prng->chance( 25 ) ) {
			$name = '';
			for ( $i = $prng->int( 1, 4 ); $i > 0; $i-- ) {
				$name .= $prng->choice( array( 'a', 'Z', '0', '9', '-', '--', '_', 'é', "\u{A0}", ' ', "\n", ':', ';', '(', '\\', "\0", "\xff", '/**/', '"', '@', '#', '.', '!' ) );
			}
			return $name;
		}
		return $prng->choice( array( '', '-', '--', '---', '--1', '-1', '1a', '-a', '--a', '--A', 'Color', 'COLOR', 'a b', ' a', 'a ', 'a:', ':a', 'a;', 'a/**/', '/**/a', 'a\\62', '\\61', 'a(', 'url(', '@a', '#a', "a\0", "a\xff", 'é', '-é', "a\u{FFFD}", '"a"', 'a!', 'x{}' ) );
	}

	/** Items that a declaration list ignores, complete with what ends them. */
	public static function ignored_item( Prng $prng ): string {
		return $prng->choice(
			array(
				';', ';; ', 'garbage;', ':bad;', '@ignored x;', '{};', 'a b:c;', 'a;', '1a:b;', '{a;b} c:d;', ':(;);', ');', '};', 'a:!;', 'a:b!;', 'a:b!c;', 'a:!important!important;', 'a:b ! important c;', "a:'b\n;", 'a:url(b c);', 'a:);', 'a:(];);', 'a:{b}{c};', 'a:{b} c;', 'a:b {c};', '"a":b;', '--a b:c;', 'a(b:c;);',
				'@a{}', '@a {b:c;d:e}', '@a (;) [{}] {;}', '@a{{}}', '@a"{};"{}', '@a({});', '@a [;{}] ;', "@a \n{}/**/", '@a{)]}',
			)
		);
	}
}
