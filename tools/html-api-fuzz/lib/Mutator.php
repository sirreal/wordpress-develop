<?php
namespace HtmlApiFuzz;

/**
 * Deterministic byte- and token-level mutations over corpus inputs. All
 * randomness flows through the provided Prng, so a (seed, corpus) pair always
 * produces the same mutated input.
 *
 * Byte edits reach the tokenizer. Token edits keep the markup well formed and
 * change which insertion mode and stack of open elements each token meets.
 */
class Mutator {
	private const INTERESTING_BYTES = array( '<', '>', '&', '"', "'", '=', '/', '!', '-', ' ', "\n", "\r", "\t", "\f", "\0", ';', '`' );

	/** Tag names that the tree construction rules name, in HTML and foreign content. */
	private const TAG_NAMES = array(
		'a', 'address', 'annotation-xml', 'applet', 'b', 'base', 'basefont', 'body', 'br', 'button',
		'caption', 'center', 'code', 'col', 'colgroup', 'dd', 'desc', 'details', 'div', 'dl', 'dt', 'em',
		'embed', 'fieldset', 'font', 'foreignObject', 'form', 'frame', 'frameset', 'g', 'h1', 'h6', 'head',
		'hr', 'html', 'i', 'iframe', 'image', 'img', 'input', 'keygen', 'li', 'link', 'listing',
		'malignmark', 'marquee', 'math', 'meta', 'mglyph', 'mi', 'mo', 'ms', 'mtext', 'nobr', 'noembed',
		'noframes', 'noscript', 'object', 'ol', 'optgroup', 'option', 'p', 'param', 'plaintext', 'pre',
		'rb', 'rp', 'rt', 'rtc', 'ruby', 'script', 'search', 'select', 'span', 'style', 'svg', 'table',
		'tbody', 'td', 'template', 'textarea', 'tfoot', 'th', 'thead', 'title', 'tr', 'ul', 'wbr', 'x-y', 'xmp',
	);

	/** Text whose handling depends on the insertion mode or on the preceding tag. */
	private const TEXTS = array( 'x', ' ', "\n", "\r\n", "\r", "\f", "\0", " \0x", "\n\n", '&#0;', '&#13;', '&#x80;', '&amp', '&notit;', '&NotEqualTilde;', '<![CDATA[x]]>', '<!--x-->', '<!DOCTYPE html>', '<?x y?>', '</>', '</ x>' );

	/** Attributes that change tree construction, serialization, or attribute name adjustment. */
	private const ATTRIBUTES = array(
		'type=hidden',
		'TYPE="HiDdEn"',
		'encoding=text/html',
		'encoding="application/xhtml+xml"',
		'color=red',
		'size',
		'definitionurl=x',
		'viewbox="0 0 1 1"',
		'xlink:href=x',
		'xml:lang=x',
		'xmlns:xlink=x',
		'a=1 a=2',
		'A=1',
		'a="&notit;&amp"',
		'a="x&amp=y"',
		"a='\"'",
		"a\0b=1",
		'="x"',
		"a\n=\n'\r\n'",
		'class',
		'/',
	);

	/**
	 * Applies 1-4 mutations to the input and reports which operations ran.
	 *
	 * @return array{input: string, operations: string[]}
	 */
	public static function mutate( string $input, Prng $rng, array $corpus_entries = array() ): array {
		$operations = array();
		$rounds     = $rng->int( 1, 4 );
		for ( $i = 0; $i < $rounds; $i++ ) {
			$operation = $rng->weighted(
				array(
					'insert-byte'        => 8,
					'delete-chunk'       => 5,
					'duplicate-chunk'    => 4,
					'replace-byte'       => 7,
					'toggle-case'        => 4,
					'splice-corpus'      => 4,
					'swap-tag-name'      => 12,
					'insert-tag'         => 14,
					'close-open-element' => 10,
					'wrap-tokens'        => 8,
					'splice-tokens'      => 12,
					'duplicate-token'    => 6,
					'move-token'         => 6,
					'drop-token'         => 6,
					'insert-text'        => 10,
					'add-attribute'      => 8,
				)
			);

			$mutated = self::apply( $operation, $input, $rng, $corpus_entries );
			if ( null !== $mutated ) {
				$input        = $mutated;
				$operations[] = $operation;
			}
		}

		return array(
			'input'      => $input,
			'operations' => $operations,
		);
	}

	/**
	 * Splits markup into tags, comments, other markup declarations, and text.
	 * Joining the result always gives back the input.
	 *
	 * @return string[]
	 */
	public static function tokens( string $input ): array {
		$found = preg_match_all( '~<!--.*?(?:-->|\z)|</?[a-z][^>]*(?:>|\z)|<[!?/][^>]*(?:>|\z)|[^<]+|<~is', $input, $matches );
		return false === $found ? array( $input ) : $matches[0];
	}

	private static function apply( string $operation, string $input, Prng $rng, array $corpus_entries ): ?string {
		switch ( $operation ) {
			case 'insert-tag':
			case 'close-open-element':
			case 'wrap-tokens':
			case 'splice-tokens':
			case 'duplicate-token':
			case 'move-token':
			case 'drop-token':
			case 'insert-text':
			case 'add-attribute':
				return self::apply_to_tokens( $operation, self::tokens( $input ), $rng, $corpus_entries );
		}

		$length = strlen( $input );

		switch ( $operation ) {
			case 'insert-byte':
				$at = $length > 0 ? $rng->int( 0, $length ) : 0;
				return substr( $input, 0, $at ) . $rng->choice( self::INTERESTING_BYTES ) . substr( $input, $at );

			case 'delete-chunk':
				if ( $length < 2 ) {
					return null;
				}
				$at  = $rng->int( 0, $length - 1 );
				$len = $rng->int( 1, max( 1, min( 32, $length - $at ) ) );
				return substr( $input, 0, $at ) . substr( $input, $at + $len );

			case 'duplicate-chunk':
				if ( $length < 1 ) {
					return null;
				}
				$at    = $rng->int( 0, $length - 1 );
				$len   = $rng->int( 1, max( 1, min( 24, $length - $at ) ) );
				$chunk = substr( $input, $at, $len );
				return substr( $input, 0, $at + $len ) . $chunk . substr( $input, $at + $len );

			case 'replace-byte':
				if ( $length < 1 ) {
					return null;
				}
				$at = $rng->int( 0, $length - 1 );
				return substr( $input, 0, $at ) . $rng->choice( self::INTERESTING_BYTES ) . substr( $input, $at + 1 );

			case 'swap-tag-name':
				if ( ! preg_match_all( '/<\/?([a-zA-Z][a-zA-Z0-9-]*)/', $input, $m, PREG_OFFSET_CAPTURE ) ) {
					return null;
				}
				$pick    = $m[1][ $rng->int( 0, count( $m[1] ) - 1 ) ];
				$replace = $rng->choice( self::TAG_NAMES );
				return substr( $input, 0, $pick[1] ) . $replace . substr( $input, $pick[1] + strlen( $pick[0] ) );

			case 'toggle-case':
				if ( $length < 1 ) {
					return null;
				}
				$at   = $rng->int( 0, $length - 1 );
				$len  = $rng->int( 1, max( 1, min( 16, $length - $at ) ) );
				$head = substr( $input, $at, $len );
				$head = $rng->chance( 50 ) ? strtoupper( $head ) : strtolower( $head );
				return substr( $input, 0, $at ) . $head . substr( $input, $at + $len );

			case 'splice-corpus':
				if ( array() === $corpus_entries ) {
					return null;
				}
				$other = $corpus_entries[ $rng->int( 0, count( $corpus_entries ) - 1 ) ]['data'];
				$at    = $length > 0 ? $rng->int( 0, $length ) : 0;
				$from  = strlen( $other ) > 0 ? $rng->int( 0, strlen( $other ) - 1 ) : 0;
				$len   = $rng->int( 1, max( 1, min( 96, strlen( $other ) - $from ) ) );
				return substr( $input, 0, $at ) . substr( $other, $from, $len ) . substr( $input, $at );

			default:
				return null;
		}
	}

	/**
	 * @param string[] $tokens
	 */
	private static function apply_to_tokens( string $operation, array $tokens, Prng $rng, array $corpus_entries ): ?string {
		$count = count( $tokens );
		$at    = $rng->int( 0, $count );

		switch ( $operation ) {
			case 'insert-tag':
				$name = $rng->choice( self::TAG_NAMES );
				array_splice( $tokens, $at, 0, array( $rng->chance( 70 ) ? "<{$name}>" : "</{$name}>" ) );
				return implode( '', $tokens );

			case 'insert-text':
				array_splice( $tokens, $at, 0, array( $rng->choice( self::TEXTS ) ) );
				return implode( '', $tokens );

			case 'wrap-tokens':
				$name = $rng->choice( self::TAG_NAMES );
				$end  = $rng->int( $at, $count );
				array_splice( $tokens, $end, 0, array( "</{$name}>" ) );
				array_splice( $tokens, $at, 0, array( "<{$name}>" ) );
				return implode( '', $tokens );

			case 'splice-tokens':
				if ( array() === $corpus_entries ) {
					return null;
				}
				$other = self::tokens( $corpus_entries[ $rng->int( 0, count( $corpus_entries ) - 1 ) ]['data'] );
				$from  = $rng->int( 0, max( 0, count( $other ) - 1 ) );
				array_splice( $tokens, $at, 0, array_slice( $other, $from, $rng->int( 1, 6 ) ) );
				return implode( '', $tokens );

			case 'close-open-element':
			case 'add-attribute':
				$start_tags = array_keys( preg_grep( '~^<[a-z][^>]*>\z~i', $tokens ) );
				if ( array() === $start_tags ) {
					return null;
				}
				$index = $rng->choice( $start_tags );
				if ( 'add-attribute' === $operation ) {
					$tokens[ $index ] = substr( $tokens[ $index ], 0, -1 ) . ' ' . $rng->choice( self::ATTRIBUTES ) . '>';
					return implode( '', $tokens );
				}
				preg_match( '~^<([^\s/>]+)~', $tokens[ $index ], $name );
				array_splice( $tokens, $rng->int( $index + 1, $count ), 0, array( "</{$name[1]}>" ) );
				return implode( '', $tokens );
		}

		if ( 0 === $count ) {
			return null;
		}

		$index = $rng->int( 0, $count - 1 );
		$token = $tokens[ $index ];
		if ( 'duplicate-token' !== $operation ) {
			array_splice( $tokens, $index, 1 );
		}
		if ( 'drop-token' !== $operation ) {
			array_splice( $tokens, $rng->int( 0, count( $tokens ) ), 0, array( $token ) );
		}
		return implode( '', $tokens );
	}
}
