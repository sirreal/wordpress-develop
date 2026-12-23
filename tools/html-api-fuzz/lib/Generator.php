<?php
namespace HtmlApiFuzz;

class Generator {
	const MODE_FRAGMENT_BODY = 'fragment-body';
	const MODE_FULL_DOCUMENT = 'full-document';

	/** Public identifiers that select quirks or limited-quirks mode. */
	const QUIRKS_PUBLIC_IDENTIFIERS = array(
		'+//silmaril//dtd html pro v0r11 19970101//',
		'-//advasoft ltd//dtd html 3.0 aswedit + extensions//',
		'-//as//dtd html 3.0 aswedit + extensions//',
		'-//ietf//dtd html 2.0 level 1//',
		'-//ietf//dtd html 2.0 level 2//',
		'-//ietf//dtd html 2.0 strict level 1//',
		'-//ietf//dtd html 2.0 strict level 2//',
		'-//ietf//dtd html 2.0 strict//',
		'-//ietf//dtd html 2.0//',
		'-//ietf//dtd html 2.1e//',
		'-//ietf//dtd html 3.0//',
		'-//ietf//dtd html 3.2 final//',
		'-//ietf//dtd html 3.2//',
		'-//ietf//dtd html 3//',
		'-//ietf//dtd html level 0//',
		'-//ietf//dtd html level 1//',
		'-//ietf//dtd html level 2//',
		'-//ietf//dtd html level 3//',
		'-//ietf//dtd html strict level 0//',
		'-//ietf//dtd html strict level 1//',
		'-//ietf//dtd html strict level 2//',
		'-//ietf//dtd html strict level 3//',
		'-//ietf//dtd html strict//',
		'-//ietf//dtd html//',
		'-//metrius//dtd metrius presentational//',
		'-//microsoft//dtd internet explorer 2.0 html strict//',
		'-//microsoft//dtd internet explorer 2.0 html//',
		'-//microsoft//dtd internet explorer 2.0 tables//',
		'-//microsoft//dtd internet explorer 3.0 html strict//',
		'-//microsoft//dtd internet explorer 3.0 html//',
		'-//microsoft//dtd internet explorer 3.0 tables//',
		'-//netscape comm. corp.//dtd html//',
		'-//netscape comm. corp.//dtd strict html//',
		'-//softquad software//dtd hotmetal pro 6.0::19990601::extensions to html 4.0//',
		'-//softquad//dtd hotmetal pro 4.0::19971010::extensions to html 4.0//',
		'-//spyglass//dtd html 2.0 extended//',
		'-//sq//dtd html 2.0 hotmetal + extensions//',
		'-//sun microsystems corp.//dtd hotjava html//',
		'-//sun microsystems corp.//dtd hotjava strict html//',
		'-//w3c//dtd html 3 1995-03-24//',
		'-//w3c//dtd html 3.2 draft//',
		'-//w3c//dtd html 3.2 final//',
		'-//w3c//dtd html 3.2//',
		'-//w3c//dtd html 3.2s draft//',
		'-//w3c//dtd html 4.0 frameset//',
		'-//w3c//dtd html 4.0 transitional//',
		'-//w3c//dtd html 4.01 frameset//',
		'-//w3c//dtd html 4.01 transitional//',
		'-//w3c//dtd html experimental 19960712//',
		'-//w3c//dtd html experimental 970421//',
		'-//w3c//dtd w3 html//',
		'-//w3c//dtd xhtml 1.0 frameset//',
		'-//w3c//dtd xhtml 1.0 transitional//',
		'-//w3o//dtd w3 html 3.0//',
		'-//w3o//dtd w3 html strict 3.0//en//',
		'-//webtechs//dtd mozilla html 2.0//',
		'-//webtechs//dtd mozilla html//',
	);

	/** SVG element names whose case the parser adjusts. */
	const SVG_ADJUSTED_TAGS = array(
		'altglyph',
		'altglyphdef',
		'altglyphitem',
		'animatecolor',
		'animatemotion',
		'animatetransform',
		'clippath',
		'feblend',
		'fecolormatrix',
		'fecomponenttransfer',
		'fecomposite',
		'feconvolvematrix',
		'fediffuselighting',
		'fedisplacementmap',
		'fedistantlight',
		'fedropshadow',
		'feflood',
		'fefunca',
		'fefuncb',
		'fefuncg',
		'fefuncr',
		'fegaussianblur',
		'feimage',
		'femerge',
		'femergenode',
		'femorphology',
		'feoffset',
		'fepointlight',
		'fespecularlighting',
		'fespotlight',
		'fetile',
		'feturbulence',
		'foreignobject',
		'glyphref',
		'lineargradient',
		'radialgradient',
		'textpath',
	);

	/** SVG attribute names whose case the parser adjusts. */
	const SVG_ADJUSTED_ATTRIBUTES = array(
		'attributename',
		'attributetype',
		'basefrequency',
		'baseprofile',
		'calcmode',
		'clippathunits',
		'diffuseconstant',
		'edgemode',
		'filterunits',
		'glyphref',
		'gradienttransform',
		'gradientunits',
		'kernelmatrix',
		'kernelunitlength',
		'keypoints',
		'keysplines',
		'keytimes',
		'lengthadjust',
		'limitingconeangle',
		'markerheight',
		'markerunits',
		'markerwidth',
		'maskcontentunits',
		'maskunits',
		'numoctaves',
		'pathlength',
		'patterncontentunits',
		'patterntransform',
		'patternunits',
		'pointsatx',
		'pointsaty',
		'pointsatz',
		'preservealpha',
		'preserveaspectratio',
		'primitiveunits',
		'refx',
		'refy',
		'repeatcount',
		'repeatdur',
		'requiredextensions',
		'requiredfeatures',
		'specularconstant',
		'specularexponent',
		'spreadmethod',
		'startoffset',
		'stddeviation',
		'stitchtiles',
		'surfacescale',
		'systemlanguage',
		'tablevalues',
		'targetx',
		'targety',
		'textlength',
		'viewbox',
		'viewtarget',
		'xchannelselector',
		'ychannelselector',
		'zoomandpan',
		'xmlns',
	);

	/** Elements that end a scope, in any of the scopes of the HTML standard. */
	const SCOPE_BOUNDARIES = array(
		'applet', 'button', 'caption', 'marquee', 'object', 'ol', 'select', 'table', 'td', 'template', 'th', 'ul',
		'math><mi', 'math><mo', 'math><mn', 'math><ms', 'math><mtext', 'math><annotation-xml', 'math><annotation-xml encoding="text/html"',
		'svg><desc', 'svg><foreignObject', 'svg><title',
	);

	/** Elements whose start or end tag looks for an open element. */
	const SCOPED_ELEMENTS = array(
		'a', 'address', 'b', 'button', 'code', 'dd', 'div', 'dt', 'form', 'h1', 'h2', 'li', 'nobr', 'option', 'optgroup', 'p', 'pre', 'rt', 'span', 'x-y',
	);

	private $rng;
	private $profile;
	private $payload_policy;
	private $features = array();
	private $compact;
	private $body_implied = false;

	private $normal_tags = array( 'div', 'p', 'span', 'section', 'article', 'main', 'header', 'footer', 'a', 'b', 'i', 'em', 'strong', 'small', 'mark', 'code', 'pre', 'blockquote', 'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'h1', 'h2', 'h3', 'button', 'form', 'label', 'select', 'option' );
	private $less_common_tags = array( 'address', 'applet', 'aside', 'big', 'caption', 'center', 'colgroup', 'details', 'dialog', 'dir', 'fieldset', 'figcaption', 'figure', 'font', 'h4', 'h5', 'h6', 'hgroup', 'listing', 'marquee', 'menu', 'nav', 'nobr', 'object', 'optgroup', 'rb', 'rp', 'rt', 'rtc', 'ruby', 's', 'search', 'strike', 'sub', 'summary', 'sup', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'tt', 'u', 'var' );
	private $void_tags   = array( 'area', 'base', 'basefont', 'bgsound', 'br', 'col', 'embed', 'frame', 'hr', 'image', 'img', 'input', 'keygen', 'link', 'meta', 'param', 'source', 'track', 'wbr' );
	private $foreign_breakout_tags = array( 'b', 'big', 'blockquote', 'body', 'br', 'center', 'code', 'dd', 'div', 'dl', 'dt', 'em', 'embed', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'head', 'hr', 'i', 'img', 'li', 'listing', 'menu', 'meta', 'nobr', 'ol', 'p', 'pre', 'ruby', 's', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'table', 'tt', 'u', 'ul', 'var' );
	private $raw_tags    = array( 'script', 'style', 'iframe', 'noembed', 'noframes', 'xmp', 'noscript' );
	private $rcdata_tags = array( 'title', 'textarea' );
	private $named_character_references = array( 'amp', 'AMP', 'lt', 'LT', 'gt', 'GT', 'quot', 'QUOT', 'apos', 'nbsp', 'copy', 'COPY', 'reg', 'not', 'notin', 'notinva', 'AElig', 'NotEqualTilde', 'CounterClockwiseContourIntegral', 'centerdot', 'divideontimes', 'ncaron', 'ngt', 'nGt' );
	private $legacy_semicolonless_named_character_references = array( 'amp', 'AMP', 'lt', 'LT', 'gt', 'GT', 'quot', 'QUOT', 'nbsp', 'copy', 'COPY', 'reg', 'not', 'AElig' );
	private $invalid_semicolonless_named_character_references = array( 'apos', 'notin', 'NotEqualTilde', 'CounterClockwiseContourIntegral' );
	private $unusual_attr_names         = array( 'aria-label', 'data-id', 'data--x', '_', ':colon', '@click', '[data-x]', 'xml:space', 'xmlns:xlink', 'xlink:href', 'on:click', 'data.thing', 'data🙂' );
	private $unusual_tag_names          = array( 'x-widget', 'x-0', 'a-b-c', 'foo:bar', 'foo.bar', 'foo_bar', 'x🙂', 'MiXeD-Custom' );

	public static function profiles(): array {
		return array(
			'balanced',
			'full-document',
			'body-fragment',
			'tables',
			'template',
			'select',
			'foreign-content',
			'rawtext-rcdata',
			'text-fragment',
			'formatting-adoption',
			'attributes-entities',
			'comments-doctype-bogus',
			'deep-nesting',
			'resource-stress',
			'incomplete-malformed',
		);
	}

	public static function payload_policies(): array {
		return array(
			'valid-utf8',
			'mostly-valid',
			'ascii-structural',
			'stress-long',
		);
	}

	public static function payload_policy_labels(): array {
		return array_merge(
			self::payload_policies(),
			array(
				'invalid-byte-heavy',
			)
		);
	}

	public static function modes(): array {
		return array(
			self::MODE_FRAGMENT_BODY,
			self::MODE_FULL_DOCUMENT,
		);
	}

	/**
	 * Fragment parsing context elements. WordPress currently supports only
	 * `<body>`; the others receive a small probe weight so the fuzzer
	 * exercises the unsupported-context path today and picks up real
	 * coverage automatically when create_fragment() gains context support.
	 */
	public static function fragment_contexts(): array {
		return array( 'body', 'div', 'p', 'td', 'tr', 'table', 'caption', 'colgroup', 'select', 'option', 'template', 'title', 'textarea', 'script', 'style', 'svg', 'math' );
	}

	public static function generate( int $seed, string $profile = 'auto', string $mode = 'auto', string $payload_policy = 'auto', ?int $max_input_bytes = null, ?string $fragment_context_override = null ): array {
		$rng = new Prng( $seed );
		$requested_profile        = $profile;
		$requested_mode           = $mode;
		$requested_payload_policy = $payload_policy;
		if ( null !== $fragment_context_override && ! in_array( $fragment_context_override, self::fragment_contexts(), true ) ) {
			throw new \InvalidArgumentException( 'Unknown fragment context: ' . $fragment_context_override );
		}
		if ( null !== $fragment_context_override && 'body' !== $fragment_context_override && self::MODE_FRAGMENT_BODY !== $requested_mode ) {
			throw new \InvalidArgumentException( 'Non-body fragment context requires explicit fragment-body mode.' );
		}
		if ( 'auto' === $profile ) {
			$profile = $rng->weighted(
				array(
					'balanced'               => 22,
					'full-document'          => 8,
					'body-fragment'          => 8,
					'tables'                 => 11,
					'template'               => 8,
					'select'                 => 8,
					'foreign-content'        => 10,
					'rawtext-rcdata'         => 8,
					'text-fragment'          => 4,
					'formatting-adoption'    => 10,
					'attributes-entities'    => 7,
					'comments-doctype-bogus' => 5,
					'deep-nesting'           => 2,
					'resource-stress'        => 1,
					'incomplete-malformed'   => 2,
				)
			);
		} elseif ( ! in_array( $profile, self::profiles(), true ) ) {
			throw new \InvalidArgumentException( 'Unknown generator profile: ' . $profile );
		}

		if ( 'auto' === $payload_policy ) {
			$payload_policy = 'resource-stress' === $profile
				? $rng->weighted(
					array(
						'stress-long'  => 75,
						'mostly-valid' => 15,
						'valid-utf8'   => 10,
					)
				)
				: $rng->weighted(
					array(
						'valid-utf8'       => 52,
						'mostly-valid'     => 33,
						'ascii-structural' => 15,
					)
				);
		} elseif ( ! in_array( $payload_policy, self::payload_policies(), true ) ) {
			throw new \InvalidArgumentException( 'Unknown generator payload policy: ' . $payload_policy );
		}

		if ( 'auto' === $mode ) {
			$mode = 'full-document' === $profile ? self::MODE_FULL_DOCUMENT : ( in_array( $profile, array( 'body-fragment', 'text-fragment' ), true ) ? self::MODE_FRAGMENT_BODY : $rng->weighted( array( self::MODE_FRAGMENT_BODY => 70, self::MODE_FULL_DOCUMENT => 30 ) ) );
		} elseif ( ! in_array( $mode, self::modes(), true ) ) {
			throw new \InvalidArgumentException( 'Unknown generator mode: ' . $mode );
		}

		$fragment_context = 'body';
		if ( self::MODE_FRAGMENT_BODY === $mode ) {
			if ( null !== $fragment_context_override ) {
				$fragment_context = $fragment_context_override;
			} else {
				$weights = array( 'body' => 1200 );
				foreach ( self::fragment_contexts() as $context ) {
					if ( 'body' !== $context ) {
						$weights[ $context ] = 1;
					}
				}
				$fragment_context = $rng->weighted( $weights );
			}
		}

		$generator = new self( $rng, $profile, $payload_policy );
		if ( 'body' !== $fragment_context ) {
			$generator->mark_feature( 'fragment-context:' . $fragment_context );
		}
		$max_depth = $generator->depth_for_profile();
		$body      = 'text-fragment' === $profile ? $generator->text_fragment_input() : $generator->nodes( $max_depth, 'body' );

		if ( self::MODE_FULL_DOCUMENT === $mode ) {
			$html = $generator->full_document( $body );
		} else {
			$html = $body;
		}
		$truncated = false;
		if ( null !== $max_input_bytes && $max_input_bytes > 0 && strlen( $html ) > $max_input_bytes ) {
			$html      = self::trim_to_max_bytes( $html, $max_input_bytes );
			$truncated = true;
			$generator->mark_feature( 'generator:truncated' );
		}

		return array(
			'input'           => $html,
			'mode'            => $mode,
			'profile'         => $profile,
			'payloadPolicy'   => $payload_policy,
			'fragmentContext' => $fragment_context,
			'parameters'      => array(
				'seed'                   => $seed,
				'requestedProfile'       => $requested_profile,
				'requestedMode'          => $requested_mode,
				'requestedPayloadPolicy' => $requested_payload_policy,
				'requestedFragmentContext' => $fragment_context_override,
				'profile'                => $profile,
				'mode'                   => $mode,
				'payloadPolicy'          => $payload_policy,
				'fragmentContext'        => $fragment_context,
				'maxDepth'               => $max_depth,
				'maxInputBytes'          => $max_input_bytes,
				'truncated'              => $truncated,
				'byteLength'             => strlen( $html ),
				'features'               => $generator->features(),
			),
		);
	}

	private function __construct( Prng $rng, string $profile, string $payload_policy ) {
		$this->rng            = $rng;
		$this->profile        = $profile;
		$this->payload_policy = $payload_policy;
		$this->compact        = ! in_array( $profile, array( 'text-fragment', 'deep-nesting', 'resource-stress' ), true ) && $rng->chance( 40 );
		if ( $this->compact ) {
			$this->mark_feature( 'generator:compact' );
		}
	}

	private static function trim_to_max_bytes( string $html, int $max_input_bytes ): string {
		$trimmed = substr( $html, 0, $max_input_bytes );
		while ( '' !== $trimmed && 1 !== preg_match( '//u', $trimmed ) ) {
			$trimmed = substr( $trimmed, 0, -1 );
		}

		return $trimmed;
	}

	private function mark_feature( string $feature ): void {
		$this->features[ $feature ] = true;
	}

	private function features(): array {
		$features = array_keys( $this->features );
		sort( $features );
		return $features;
	}

	private function depth_for_profile(): int {
		if ( 'resource-stress' === $this->profile ) {
			return $this->rng->int( 10, 20 );
		}
		if ( 'deep-nesting' === $this->profile ) {
			return $this->rng->int( 8, 18 );
		}
		if ( $this->compact ) {
			return $this->rng->int( 1, 3 );
		}
		if ( 'balanced' === $this->profile ) {
			return $this->rng->int( 3, 5 );
		}
		return $this->rng->int( 3, 6 );
	}

	private function full_document( string $body ): string {
		$doctype = $this->rng->chance( 70 ) ? $this->doctype( 45 ) : '';
		$head    = $this->rng->chance( 65 ) ? '<head>' . $this->head_nodes() . '</head>' : $this->head_nodes();
		$attrs   = $this->attrs();
		$body_at = $this->attrs();

		if ( $this->body_implied && $this->rng->chance( 95 ) ) {
			// WordPress drops the attributes of a repeated BODY tag. This known failure would hide any other in the input.
			$body_at = '';
		}

		if ( $this->rng->chance( false === stripos( $doctype, 'PUBLIC' ) ? 5 : 85 ) ) {
			// TABLE closes an open P except in quirks mode, the only effect of the mode on the tree.
			$this->mark_feature( 'doctype:quirks-probe' );
			$body = '<p>x<table></table>' . $body;
		}
		if ( $this->rng->chance( 10 ) ) {
			// A BODY start tag makes the parser ignore FRAMESET.
			return $doctype . $head . $this->frameset_ok_probe() . $body;
		}

		if ( $this->rng->chance( 7 ) ) {
			return $doctype . '<html' . $attrs . '>' . $head . $this->frameset( 2 ) . $this->frameset_trailer() . ( $this->rng->chance( 15 ) ? $body : '' );
		}

		if ( $this->rng->chance( 20 ) ) {
			$this->mark_feature( 'after-head' );
			$after = $this->rng->choice( array( $this->whitespace(), '<!--x-->', '<head>', '</head>', '</html>', '</br>', '<html>', '</template>' ) );
			$head .= $after;
			if ( in_array( $after, array( '</html>', '</br>' ), true ) && $this->rng->chance( 95 ) ) {
				$body_at = '';
			}
		}

		if ( $this->rng->chance( 20 ) ) {
			return $doctype . $head . $body;
		}

		$trailer = '';
		if ( $this->rng->chance( 8 ) ) {
			$this->mark_feature( 'content-after-html' );
			$trailer = $this->rng->choice( array( $this->terminal_ascii( 6 ), '<!--x-->', '<div>tail</div>', '<!DOCTYPE html>', '<html>', $this->whitespace() ) );
		}

		return $doctype . '<html' . $attrs . '>' . $head . '<body' . $body_at . '>' . $body . ( $this->rng->chance( 75 ) ? '</body></html>' . $trailer : '' );
	}

	/**
	 * A FRAMESET after a few tokens, some of which make the parser ignore it.
	 */
	private function frameset_ok_probe(): string {
		$this->mark_feature( 'frameset:ok-probe' );
		$out = '';
		for ( $i = $this->rng->int( 1, 2 ); $i > 0; $i-- ) {
			$tag  = $this->rng->choice( array_merge( $this->void_tags, $this->normal_tags, $this->less_common_tags ) );
			$out .= $this->rng->choice( array( ' ', "\0", '<input type=HIDDEN>', '<!--x-->', "<{$tag}>", "<{$tag}>", "<{$tag}>", "</{$tag}>" ) );
		}
		return $out . '<frameset><frame></frameset>';
	}

	private function frameset( int $depth ): string {
		$this->mark_feature( 'frameset' );
		$out = '';
		for ( $i = $this->rng->int( 1, 4 ); $i > 0; $i-- ) {
			switch ( $this->rng->weighted( array( 'frame' => 35, 'noframes' => 12, 'nested' => 15, 'whitespace' => 12, 'ignored-raw' => 12, 'ignored' => 14 ) ) ) {
				case 'frame':
					$out .= '<frame' . $this->attrs() . '>';
					break;
				case 'noframes':
					$out .= '<noframes>' . $this->terminal_text( true ) . '</noframes>';
					break;
				case 'nested':
					$out .= $depth > 0 ? $this->frameset( $depth - 1 ) : '<frame>';
					break;
				case 'whitespace':
					$out .= $this->whitespace();
					break;
				case 'ignored-raw':
					// FRAMESET ignores every RAWTEXT and RCDATA start tag except NOFRAMES.
					$this->mark_feature( 'frameset-ignored-raw' );
					$out .= $this->raw_element();
					break;
				default:
					$out .= $this->rng->choice( array( '<html>', '<div>', '</div>', '</frame>', '</html>', '<!--x-->', '<!DOCTYPE html>' ) );
			}
		}
		return '<frameset' . $this->attrs() . '>' . $out . ( $this->rng->chance( 80 ) ? '</frameset>' : '' );
	}

	/**
	 * Tokens for "after frameset" and "after after frameset". Text other than
	 * whitespace is unsupported in both.
	 */
	private function frameset_trailer(): string {
		$tokens = static function ( Prng $rng ): string {
			return $rng->choice( array( '<!--x-->', '<html>', '<noframes>x</noframes>', '<div>', '</div>', '<frame>', '<!DOCTYPE html>', "\n" ) );
		};

		$out = '';
		while ( $this->rng->chance( 45 ) ) {
			$out .= $tokens( $this->rng );
		}
		if ( $this->rng->chance( 60 ) ) {
			$this->mark_feature( 'frameset:after-html' );
			$out .= '</html>';
			while ( $this->rng->chance( 45 ) ) {
				$out .= $tokens( $this->rng );
			}
		}
		return $out;
	}

	private function head_nodes(): string {
		$out = '';
		if ( $this->rng->chance( 45 ) ) {
			$out .= '<title>' . $this->terminal_text() . '</title>';
		}
		if ( $this->rng->chance( 35 ) ) {
			$out .= '<meta' . $this->attrs() . '>';
		}
		if ( $this->rng->chance( 25 ) ) {
			$out .= '<template>' . $this->nodes( 2, 'body' ) . '</template>';
		}
		while ( $this->rng->chance( 40 ) ) {
			$out .= $this->rng->chance( 35 ) ? $this->head_noscript() : $this->head_node();
		}
		return $out;
	}

	private function head_node(): string {
		$this->mark_feature( 'head:content' );
		switch ( $this->rng->weighted( array( 'void' => 40, 'raw' => 25, 'whitespace' => 15, 'comment' => 10, 'closer' => 10 ) ) ) {
			case 'void':
				return '<' . $this->rng->choice( array( 'base', 'basefont', 'bgsound', 'link', 'meta' ) ) . $this->attrs() . '>';
			case 'raw':
				$tag = $this->rng->choice( array( 'noframes', 'script', 'style' ) );
				return '<' . $tag . $this->attrs() . '>' . $this->terminal_text( true ) . '</' . $tag . '>';
			case 'whitespace':
				return $this->whitespace();
			case 'comment':
				return $this->comment();
			case 'closer':
			default:
				$closer = $this->rng->choice( array( 'base', 'br', 'p', 'style', 'template', 'title' ) );
				if ( 'br' === $closer ) {
					$this->body_implied = true;
				}
				return '</' . $closer . '>';
		}
	}

	/**
	 * NOSCRIPT in HEAD contains parsed markup because scripting is disabled.
	 * Anything outside its short list of allowed tags closes it and HEAD.
	 */
	private function head_noscript(): string {
		$this->mark_feature( 'head:noscript' );
		$out = '';
		for ( $i = $this->rng->int( 0, 3 ); $i > 0; $i-- ) {
			$out .= $this->head_node();
		}
		if ( $this->rng->chance( 25 ) ) {
			$this->mark_feature( 'head:noscript-breaker' );
			$this->body_implied = true;
			$out .= $this->rng->choice( array( '<head>', '<noscript>', '<html>', '<p>', '</br>', '</p>', 'x', '<title>t</title>' ) );
		}
		return '<noscript' . $this->attrs() . '>' . $out . ( $this->rng->chance( 85 ) ? '</noscript>' : '' );
	}

	private function nodes( int $depth, string $context ): string {
		if ( 'deep-nesting' === $this->profile ) {
			$count = $this->rng->int( 1, 2 );
		} elseif ( $this->compact ) {
			$count = $this->rng->int( 1, 3 );
		} elseif ( $depth > 4 ) {
			$count = $this->rng->int( 1, 3 );
		} elseif ( $depth > 2 ) {
			$count = $this->rng->int( 1, 5 );
		} else {
			$count = $this->rng->int( 1, 7 );
		}

		$out = '';
		for ( $i = 0; $i < $count; ++$i ) {
			$out .= $this->node( $depth, $context );
			if ( strlen( $out ) > 131072 ) {
				$this->mark_feature( 'generator:hard-truncated' );
				return self::trim_to_max_bytes( $out, 131072 );
			}
		}
		return $out;
	}

	private function node( int $depth, string $context ): string {
		if ( $depth <= 0 ) {
			return $this->leaf();
		}

		$weights = array(
			'element'         => 33,
			'text'            => 16,
			'charref'         => 1,
			'comment'         => 7,
			'void'            => 8,
			'raw'             => 5,
			'template'        => 5,
			'table'           => 5,
			'select'          => 2,
			'foreign'         => 5,
			'adoption'        => 2,
			'reconstruction'  => 0,
			'list-chain'      => 1,
			'special-closers' => 1,
			'document-tag'    => 1,
			'scope-boundary'  => 1,
			'scope-walk'      => 12,
			'weird-tag'       => 0,
			'doctype'         => 2,
			'bogus'           => 2,
		);

		if ( 'tables' === $this->profile ) {
			$weights['table'] = 35;
			$weights['element'] = 15;
		} elseif ( 'template' === $this->profile ) {
			$weights['template'] = 35;
		} elseif ( 'select' === $this->profile ) {
			$weights['select'] = 35;
			$weights['table']  = 8;
			$weights['element'] = 15;
		} elseif ( 'foreign-content' === $this->profile ) {
			$weights['foreign'] = 35;
		} elseif ( 'rawtext-rcdata' === $this->profile ) {
			$weights['raw'] = 35;
		} elseif ( 'comments-doctype-bogus' === $this->profile ) {
			$weights['comment'] = 25;
			$weights['doctype'] = 12;
			$weights['bogus'] = 15;
		} elseif ( 'attributes-entities' === $this->profile ) {
			$weights['element'] = 50;
			$weights['text'] = 22;
			$weights['charref'] = 12;
			$weights['weird-tag'] = 8;
		} elseif ( 'formatting-adoption' === $this->profile ) {
			$weights['element'] = 35;
			$weights['adoption'] = 20;
			$weights['reconstruction'] = 30;
		} elseif ( 'incomplete-malformed' === $this->profile ) {
			$weights['bogus'] = 25;
			$weights['element'] = 28;
			$weights['weird-tag'] = 15;
			$weights['special-closers'] = 4;
		}

		switch ( $this->rng->weighted( $weights ) ) {
			case 'text':
				$this->mark_feature( 'text' );
				return $this->terminal_text();
			case 'charref':
				$this->mark_feature( 'text' );
				return $this->character_reference( 'text' ) . $this->terminal_payload();
			case 'comment':
				$this->mark_feature( 'comment' );
				return $this->comment();
			case 'void':
				$this->mark_feature( 'void-element' );
				return '<' . $this->rng->choice( $this->void_tags ) . $this->attrs() . ( $this->rng->chance( 25 ) ? '/>' : '>' );
			case 'raw':
				return $this->raw_element();
			case 'template':
				$this->mark_feature( 'template' );
				$leading = '';
				if ( $this->rng->chance( 'template' === $this->profile ? 20 : 5 ) ) {
					// A leading COL puts the template in "in column group", which ignores RAWTEXT and RCDATA start tags.
					$this->mark_feature( 'template-column-group' );
					$leading = '<col' . $this->attrs() . '>' . $this->raw_element();
				} elseif ( $this->rng->chance( 'template' === $this->profile ? 50 : 25 ) ) {
					// The first start tag selects the template insertion mode.
					$this->mark_feature( 'template-table-mode' );
					$leading = $this->table_parts( $depth - 1 );
				}
				return '<template' . $this->attrs() . '>' . $leading . $this->nodes( $depth - 1, 'body' ) . ( $this->rng->chance( 80 ) ? '</template>' : '' );
			case 'table':
				return $this->table( $depth - 1 );
			case 'select':
				return $this->select_stress( $depth - 1 );
			case 'foreign':
				return $this->foreign( $depth - 1 );
			case 'adoption':
				return $this->adoption_pattern( $depth - 1 );
			case 'reconstruction':
				return $this->active_formatting_reconstruction_pattern( $depth - 1 );
			case 'list-chain':
				return $this->auto_closing_chain( $depth - 1 );
			case 'special-closers':
				return $this->special_closers();
			case 'document-tag':
				return $this->document_tag();
			case 'scope-boundary':
				return $this->scope_boundary( $depth - 1 );
			case 'scope-walk':
				return $this->scope_walk() . $this->scope_walk();
			case 'weird-tag':
				return $this->weird_element( $depth - 1 );
			case 'doctype':
				$this->mark_feature( 'doctype' );
				return $this->doctype();
			case 'bogus':
				$this->mark_feature( 'bogus-markup' );
				return $this->bogus();
			case 'element':
			default:
				return $this->element( $depth - 1 );
		}
	}

	private function element( int $depth ): string {
		if ( 'attributes-entities' === $this->profile && $this->rng->chance( 16 ) ) {
			return $this->weird_element( $depth );
		}
		if ( 'incomplete-malformed' === $this->profile && $this->rng->chance( 12 ) ) {
			return $this->weird_element( $depth );
		}

		$tag = $this->tag_name();
		if ( 'formatting-adoption' === $this->profile ) {
			$tag = $this->rng->choice( array( 'a', 'b', 'big', 'button', 'em', 'font', 'i', 'nobr', 'p', 'span', 'strong' ) );
			$this->mark_feature( 'formatting-adoption-candidate' );
		}

		$close = $this->rng->chance( 'incomplete-malformed' === $this->profile ? 55 : 85 );
		$end   = $close ? $this->end_tag( $this->rng->chance( 88 ) ? $tag : $this->tag_name() ) : '';
		return '<' . $tag . $this->attrs() . '>' . $this->leading_newline( $tag ) . $this->nodes( $depth, 'body' ) . $end;
	}

	/**
	 * PRE, LISTING and TEXTAREA drop one leading newline.
	 */
	private function leading_newline( string $tag ): string {
		if ( ! in_array( $tag, array( 'listing', 'pre', 'textarea' ), true ) || ! $this->rng->chance( 50 ) ) {
			return '';
		}
		$this->mark_feature( 'text:leading-newline' );
		return $this->rng->choice( array( "\n", "\n\n", "\r\n", "\r", '&#10;', "\0\n", "<!--x-->\n" ) );
	}

	private function weird_element( int $depth ): string {
		$this->mark_feature( 'tag:weird-syntax' );
		$case = $this->rng->weighted(
			array(
				'unusual-name'      => 36,
				'invalid-name'      => 30,
				'boundary-spacing'  => 18,
				'malformed-closer'  => 16,
			)
		);

		if ( 'invalid-name' === $case ) {
			$tag = $this->invalid_tag_name();
			return '<' . $tag . $this->attrs() . '>' . $this->nodes( $depth, 'body' ) . ( $this->rng->chance( 40 ) ? '</' . $tag . '>' : '' );
		}

		$tag = 'unusual-name' === $case ? $this->unusual_tag_name() : $this->tag_name();
		if ( 'boundary-spacing' === $case ) {
			$this->mark_feature( 'tag:weird-spacing' );
			return '<' . $tag . $this->tag_gap() . $this->attrs() . $this->tag_gap() . ( $this->rng->chance( 25 ) ? '/' . $this->tag_gap() : '' ) . '>' . $this->nodes( $depth, 'body' ) . ( $this->rng->chance( 70 ) ? '</' . $tag . $this->tag_gap() . '>' : '' );
		}

		if ( 'malformed-closer' === $case ) {
			return '<' . $tag . $this->attrs() . '>' . $this->nodes( $depth, 'body' ) . '</' . $this->invalid_tag_name() . $this->tag_gap() . '>';
		}

		return '<' . $tag . $this->attrs() . '>' . $this->nodes( $depth, 'body' ) . ( $this->rng->chance( 75 ) ? '</' . $tag . '>' : '' );
	}

	/**
	 * select/option/optgroup nesting stress, including elements that end or
	 * are disallowed in select (input, textarea, button, nested select) and
	 * select inside table structures.
	 */
	private function select_stress( int $depth ): string {
		$this->mark_feature( 'select' );
		$out   = '';
		$count = $this->rng->int( 1, 4 );
		for ( $i = 0; $i < $count; ++$i ) {
			switch ( $this->rng->weighted( array( 'option' => 38, 'optgroup' => 22, 'breaker' => 18, 'nested-select' => 10, 'other' => 12 ) ) ) {
				case 'option':
					$this->mark_feature( 'select:option' );
					$out .= '<option' . $this->attrs() . '>' . $this->terminal_text() . ( $this->rng->chance( 55 ) ? '</option>' : '' );
					break;
				case 'optgroup':
					$this->mark_feature( 'select:optgroup' );
					$out .= '<optgroup' . $this->attrs() . '><option>' . $this->terminal_text() . ( $this->rng->chance( 50 ) ? '</optgroup>' : '' );
					break;
				case 'breaker':
					$this->mark_feature( 'select:breaker' );
					$out .= $this->rng->choice( array( '<input>', '<textarea>x</textarea>', '<keygen>', '<button>b</button>', '<hr>', '<datalist><option>d</datalist>' ) );
					break;
				case 'nested-select':
					$this->mark_feature( 'select:nested' );
					$out .= '<select' . $this->attrs() . '><option>' . $this->terminal_text();
					break;
				default:
					$out .= $depth > 0 ? $this->node( max( 0, $depth - 1 ), 'select' ) : $this->terminal_text();
					break;
			}
		}

		$select = '<select' . $this->attrs() . '>' . $out . ( $this->rng->chance( 70 ) ? '</select>' : '' );
		if ( $this->rng->chance( 20 ) ) {
			$this->mark_feature( 'select:in-table' );
			$cell = $this->rng->choice( array( 'td', 'caption', 'tr' ) );
			return '<table><' . $cell . '>' . $select . '</' . $cell . '></table>';
		}
		return $select;
	}

	/**
	 * Classic adoption-agency and formatting-reconstruction shapes. Random
	 * unclosed formatting tags reach these interleavings too rarely to rely
	 * on, so emit the canonical patterns directly with random filler.
	 */
	private function adoption_pattern( int $depth ): string {
		$this->mark_feature( 'adoption-agency-pattern' );
		$f1 = $this->rng->choice( array( 'b', 'i', 'em', 'strong', 'a', 'font', 'nobr', 'big' ) );
		$f2 = $this->rng->choice( array( 'b', 'i', 'em', 'strong', 'a', 'font', 'nobr', 'big' ) );
		$block = $this->rng->choice( array( 'p', 'div', 'address', 'blockquote' ) );
		$t1 = $this->terminal_ascii( $this->rng->int( 1, 6 ) );
		$t2 = $this->terminal_ascii( $this->rng->int( 1, 6 ) );
		$t3 = $this->terminal_ascii( $this->rng->int( 1, 6 ) );

		switch ( $this->rng->int( 1, 6 ) ) {
			case 1:
				// Misnested closers: <b><i></b></i>
				$this->mark_feature( 'adoption:misnested-closers' );
				return "<{$f1}>{$t1}<{$f2}>{$t2}</{$f1}>{$t3}</{$f2}>";
			case 2:
				// Formatting element spanning a block: <b><p>...</b>...</p>
				$this->mark_feature( 'adoption:block-boundary' );
				$inner = $depth > 0 ? $this->node( max( 0, $depth - 1 ), 'body' ) : $t3;
				return "<{$f1}>{$t1}<{$block}>{$t2}</{$f1}>{$inner}</{$block}>";
			case 3:
				// Reconstruction across sibling blocks: <p><b>x</p><p>y</p>
				$this->mark_feature( 'adoption:reconstruction' );
				$gap = $this->rng->choice( array( '', ' ', "\0", '<!--x-->' ) );
				return "<{$block}><{$f1}>{$t1}</{$block}>{$gap}<{$block}>{$t2}</{$block}>";
			case 4:
				// Nested anchors: <a>1<div>2<a>3
				$this->mark_feature( 'adoption:nested-anchor' );
				return "<a>{$t1}<{$block}>{$t2}<a>{$t3}";
			case 5:
				// Noah's Ark: more than three identical formatting entries.
				$this->mark_feature( 'adoption:noahs-ark' );
				$open = str_repeat( "<{$f1}>{$t1}", $this->rng->int( 4, 8 ) );
				return "<{$block}>{$open}</{$block}>{$t2}";
			default:
				// Repeated closers with content between.
				$this->mark_feature( 'adoption:repeated-closers' );
				return "<{$f1}><{$f2}>{$t1}</{$f1}>{$t2}</{$f1}>{$t3}</{$f2}>";
		}
	}

	/**
	 * Active-formatting reconstruction stress where the same formatting tag and
	 * attribute signature appears four or more times before a block boundary.
	 */
	private function active_formatting_reconstruction_pattern( int $depth ): string {
		$this->mark_feature( 'active-formatting-reconstruction-pattern' );

		switch ( $this->rng->int( 1, 5 ) ) {
			case 1:
				$this->mark_feature( 'active-formatting:four-plus-same-tag' );
				$this->mark_feature( 'active-formatting:same-tag-empty-attrs' );
				return $this->reconstructing_block_pair(
					$this->formatting_cluster(
						$this->formatting_tag_name(),
						array_fill( 0, $this->rng->int( 4, 8 ), '' )
					),
					$depth
				);

			case 2:
				$this->mark_feature( 'active-formatting:four-plus-same-tag' );
				$this->mark_feature( 'active-formatting:same-tag-distinct-attrs' );
				$tag   = $this->formatting_tag_name();
				$count = $this->rng->int( 4, 8 );
				$attrs = array();
				for ( $i = 0; $i < $count; ++$i ) {
					$attrs[] = ' data-af="' . $i . '"';
				}
				return $this->reconstructing_block_pair( $this->formatting_cluster( $tag, $attrs ), $depth );

			case 3:
				$this->mark_feature( 'active-formatting:four-plus-same-tag' );
				$this->mark_feature( 'active-formatting:four-plus-same-signature' );
				$this->mark_feature( 'active-formatting:same-tag-matching-attrs' );
				$tag   = $this->formatting_tag_name();
				$attrs = $this->formatting_attribute_signature();
				return $this->reconstructing_block_pair(
					$this->formatting_cluster(
						$tag,
						array_fill( 0, $this->rng->int( 4, 8 ), $attrs )
					),
					$depth
				);

			case 4:
				$this->mark_feature( 'active-formatting:four-plus-same-signature' );
				$this->mark_feature( 'active-formatting:mixed-formatting' );
				$attrs = $this->formatting_attribute_signature();
				$t1    = $this->terminal_ascii( $this->rng->int( 1, 4 ) );
				$t2    = $this->terminal_ascii( $this->rng->int( 1, 4 ) );
				$t3    = $this->terminal_ascii( $this->rng->int( 1, 4 ) );
				return '<p><em><i' . $attrs . '><strong><i' . $attrs . '>' . $t1 . '</em><i' . $attrs . '><strong><i' . $attrs . '>' . $t2 . '</p><p>' . $t3 . '</p>';

			default:
				$this->mark_feature( 'active-formatting:four-plus-same-signature' );
				$this->mark_feature( 'active-formatting:marker-boundary' );
				$outer_tag     = $this->formatting_tag_name();
				$outer_attrs   = $this->formatting_attribute_signature();
				$outer_cluster = $this->formatting_cluster( $outer_tag, array_fill( 0, $this->rng->int( 4, 7 ), $outer_attrs ) );
				$inner_tag     = $this->formatting_tag_name();
				$inner_attrs   = $this->formatting_attribute_signature();
				$inner_cluster = $this->formatting_cluster( $inner_tag, array_fill( 0, $this->rng->int( 4, 7 ), $inner_attrs ) );
				return '<p>' . $outer_cluster . $this->terminal_ascii( 2 ) . '</p><table><tr><td>' . $this->terminal_ascii( 2 ) . '<p>' . $inner_cluster . $this->terminal_ascii( 2 ) . '</p><p>' . $this->terminal_ascii( 2 ) . '</p></td></tr></table><p>' . $this->terminal_ascii( 2 ) . '</p>';
		}
	}

	private function formatting_tag_name(): string {
		return $this->rng->choice( array( 'b', 'big', 'code', 'em', 'font', 'i', 's', 'small', 'strike', 'strong', 'tt', 'u' ) );
	}

	private function formatting_attribute_signature(): string {
		return $this->rng->choice(
			array(
				' a b',
				' class="af" data-x="1"',
				' data-a="x" data-b="y"',
				' title="same" data-af',
			)
		);
	}

	private function formatting_cluster( string $tag, array $attrs ): string {
		$out = '';
		foreach ( $attrs as $attr ) {
			$out .= '<' . $tag . $attr . '>';
		}
		return $out;
	}

	private function reconstructing_block_pair( string $cluster, int $depth ): string {
		$t1    = $this->terminal_ascii( $this->rng->int( 1, 4 ) );
		$t2    = $this->terminal_ascii( $this->rng->int( 1, 4 ) );
		$inner = $depth > 0 && $this->rng->chance( 35 )
			? $this->node( max( 0, $depth - 1 ), 'body' )
			: $t2;

		$gap = $this->rng->choice( array( '', '', ' ', "\n", "\0", '<!--x-->' ) );
		return '<p>' . $cluster . $t1 . '</p>' . $gap . '<p>' . $gap . $inner . '</p>';
	}

	/**
	 * Elements that auto-close same-kind predecessors: li, dd/dt, headings,
	 * option, p — chains without explicit closers.
	 */
	private function auto_closing_chain( int $depth ): string {
		$this->mark_feature( 'auto-closing-chain' );
		switch ( $this->rng->int( 1, 4 ) ) {
			case 1:
				$wrap  = $this->rng->choice( array( 'ul', 'ol', 'menu' ) );
				$items = '';
				for ( $i = $this->rng->int( 2, 5 ); $i > 0; $i-- ) {
					$items .= '<li' . $this->attrs() . '>' . $this->terminal_text();
				}
				return '<' . $wrap . '>' . $items . ( $this->rng->chance( 70 ) ? '</' . $wrap . '>' : '' );
			case 2:
				$items = '';
				for ( $i = $this->rng->int( 2, 5 ); $i > 0; $i-- ) {
					$items .= '<' . $this->rng->choice( array( 'dt', 'dd' ) ) . '>' . $this->terminal_text();
				}
				return '<dl>' . $items . ( $this->rng->chance( 70 ) ? '</dl>' : '' );
			case 3:
				$out = '';
				for ( $i = $this->rng->int( 2, 4 ); $i > 0; $i-- ) {
					$out .= '<h' . $this->rng->int( 1, 6 ) . '>' . $this->terminal_text();
				}
				return $out;
			default:
				$out = '';
				for ( $i = $this->rng->int( 2, 5 ); $i > 0; $i-- ) {
					$out .= '<p' . $this->attrs() . '>' . $this->terminal_text();
				}
				return $out;
		}
	}

	/**
	 * Spec-special end tags: </br> and </p> create elements, plus assorted
	 * stray closers and the <image> to <img> rename.
	 */
	private function special_closers(): string {
		$this->mark_feature( 'special-closers' );
		return $this->rng->choice(
			array(
				'</br>',
				'</p>',
				'</p>' . $this->terminal_ascii( 4 ),
				'<image' . $this->attrs() . '>',
				'</body>' . $this->terminal_ascii( 4 ),
				'</html>' . $this->terminal_ascii( 4 ),
				'</head>' . $this->terminal_ascii( 4 ),
				'</' . $this->rng->choice( array( 'div', 'span', 'b', 'table', 'select', 'option', 'li' ) ) . '>',
			)
		);
	}

	private function table( int $depth ): string {
		$this->mark_feature( 'table' );
		$noise = $this->rng->chance( 15 ) ? $this->terminal_text() . $this->element( max( 0, $depth - 1 ) ) : '';
		if ( '' !== $noise ) {
			$this->mark_feature( 'foster-parenting-candidate' );
		}
		return '<table' . $this->attrs() . '>' . $noise . $this->table_parts( $depth ) . ( $this->rng->chance( 82 ) ? '</table>' : '' );
	}

	/**
	 * Children of TABLE, in and out of order. Tags that TABLE, a section or a
	 * row accepts without foster parenting appear between the parts.
	 */
	private function table_parts( int $depth ): string {
		$out = '';
		if ( $this->rng->chance( 20 ) ) {
			$out .= $this->table_caption( $depth ) . $this->table_gap();
		}
		if ( $this->rng->chance( 20 ) ) {
			$out .= $this->table_columns() . $this->table_gap();
		}

		for ( $i = $this->rng->int( 1, 2 ); $i > 0; $i-- ) {
			$section = $this->rng->chance( 50 ) ? $this->rng->choice( array( 'tbody', 'thead', 'tfoot' ) ) : '';
			$rows    = '';
			for ( $r = $this->rng->int( 1, 3 ); $r > 0; $r-- ) {
				$rows .= $this->table_row( $depth ) . $this->table_gap();
			}
			if ( '' === $section ) {
				$out .= $rows;
				continue;
			}
			$out .= '<' . $section . $this->attrs() . '>' . $this->table_gap() . $rows;
			if ( $this->rng->chance( 80 ) ) {
				$out .= '</' . ( $this->rng->chance( 85 ) ? $section : $this->rng->choice( array( 'tbody', 'thead', 'tfoot' ) ) ) . '>';
			}
		}

		if ( $this->rng->chance( 10 ) ) {
			$this->mark_feature( 'table:late-part' );
			$out .= $this->rng->chance( 50 ) ? $this->table_caption( $depth ) : $this->table_columns();
		}
		return $out;
	}

	private function table_row( int $depth ): string {
		$cells = '';
		for ( $c = $this->rng->int( 1, 3 ); $c > 0; $c-- ) {
			$tag    = $this->rng->choice( array( 'td', 'th' ) );
			$cells .= '<' . $tag . $this->attrs() . '>' . $this->nodes( max( 0, $depth - 1 ), 'body' );
			if ( $this->rng->chance( 80 ) ) {
				$cells .= '</' . ( $this->rng->chance( 90 ) ? $tag : $this->rng->choice( array( 'td', 'th' ) ) ) . '>' . $this->table_gap();
			}
		}
		if ( $this->rng->chance( 10 ) ) {
			$this->mark_feature( 'table:implied-row' );
			return $cells;
		}
		return '<tr' . $this->attrs() . '>' . $this->table_gap() . $cells . ( $this->rng->chance( 80 ) ? '</tr>' : '' );
	}

	private function table_caption( int $depth ): string {
		$this->mark_feature( 'table:caption' );
		$breaker = '';
		if ( $this->rng->chance( 35 ) ) {
			$this->mark_feature( 'table:caption-breaker' );
			$breaker = $this->rng->choice( array( '<caption>', '<col>', '<colgroup>', '<tbody>', '<td>', '<tfoot>', '<th>', '<thead>', '<tr>', '</body>', '</col>', '</colgroup>', '</html>', '</table>', '</tbody>', '</td>', '</tfoot>', '</th>', '</thead>', '</tr>' ) );
		}
		return '<caption' . $this->attrs() . '>' . $this->nodes( max( 0, $depth - 1 ), 'body' ) . $breaker . ( $this->rng->chance( 75 ) ? '</caption>' : '' );
	}

	private function table_columns(): string {
		$this->mark_feature( 'table:columns' );
		$columns = '';
		for ( $i = $this->rng->int( 0, 3 ); $i > 0; $i-- ) {
			$columns .= $this->rng->choice( array( '<col' . $this->attrs() . '>', $this->whitespace(), '<!--x-->', '<template>x</template>', '</col>', '<html>' ) );
		}
		if ( $this->rng->chance( 25 ) ) {
			return '<col' . $this->attrs() . '>' . $columns;
		}
		return '<colgroup' . $this->attrs() . '>' . $columns . ( $this->rng->chance( 75 ) ? '</colgroup>' : '' );
	}

	private function table_gap(): string {
		if ( ! $this->rng->chance( 30 ) ) {
			return '';
		}
		$this->mark_feature( 'table:gap' );
		switch ( $this->rng->weighted( array( 'whitespace' => 35, 'closer' => 30, 'allowed' => 33, 'form' => 2 ) ) ) {
			case 'whitespace':
				return $this->whitespace();
			case 'closer':
				return '</' . $this->rng->choice( array( 'body', 'caption', 'col', 'colgroup', 'html', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ) ) . '>';
			case 'form':
				return '<form' . $this->attrs() . '>' . ( $this->rng->chance( 50 ) ? '</form>' : '' );
			case 'allowed':
			default:
				return $this->rng->choice( array( '<input type="hidden">', '<input type=HiDDen>', '<script>x</script>', '<style>x</style>', '<template>x</template>', '<!--x-->', '<html>', '<!DOCTYPE html>', "\0" ) );
		}
	}

	private function whitespace(): string {
		return $this->rng->choice( array( ' ', "\n", "\t", "\f", "\r\n", " \n\t " ) );
	}

	/**
	 * A stray document-level tag. HTML and BODY rarely have attributes here
	 * because WordPress drops the attributes of a repeated HTML or BODY tag,
	 * and a known failure would replace every other result for the input.
	 */
	private function document_tag(): string {
		$this->mark_feature( 'document-tag' );
		$tag = $this->rng->choice( array( 'html', 'body', 'head', 'frameset' ) );
		if ( $this->rng->chance( 25 ) ) {
			return '</' . $tag . '>';
		}
		return '<' . $tag . ( $this->rng->chance( 5 ) ? $this->attrs() : '' ) . '>';
	}

	/**
	 * APPLET, MARQUEE and OBJECT add a marker to the active formatting elements
	 * and end every element scope. RUBY closes its own implied end tags.
	 */
	private function scope_boundary( int $depth ): string {
		$this->mark_feature( 'scope-boundary' );
		if ( $this->rng->chance( 30 ) ) {
			$this->mark_feature( 'ruby' );
			$out = '';
			for ( $i = $this->rng->int( 2, 5 ); $i > 0; $i-- ) {
				$tag  = $this->rng->choice( array( 'rb', 'rp', 'rt', 'rtc' ) );
				$out .= '<' . $tag . '>' . $this->terminal_ascii( 2 ) . ( $this->rng->chance( 25 ) ? '</' . $tag . '>' : '' );
			}
			return '<ruby>' . $out . ( $this->rng->chance( 75 ) ? '</ruby>' : '' );
		}

		$boundary = $this->rng->choice( array( 'applet', 'marquee', 'object' ) );
		$outer    = $this->rng->choice( array( 'a', 'b', 'button', 'font', 'form', 'h1', 'li', 'nobr', 'p' ) );
		$inner    = $this->rng->chance( 50 ) ? $this->nodes( max( 0, $depth - 1 ), 'body' ) : '<' . $this->formatting_tag_name() . '>x';
		return "<{$outer}><{$boundary}>{$inner}</{$outer}>" . ( $this->rng->chance( 75 ) ? "</{$boundary}>" : '' ) . $this->terminal_ascii( 2 ) . "</{$outer}>";
	}

	/**
	 * Opens an element, puts others inside it, then sends a start or end tag
	 * that searches the stack of open elements for the first one. Text after
	 * each tag shows its parent.
	 */
	private function scope_walk(): string {
		$this->mark_feature( 'scope-walk' );
		$any     = array_merge( $this->normal_tags, $this->less_common_tags );
		$plain   = $this->rng->chance( 25 );
		$names   = array( $plain ? $this->rng->choice( array( 'span', 'rt', 'x-y' ) ) : $this->rng->choice( self::SCOPED_ELEMENTS ) );
		$out     = '<' . $names[0] . '>';
		for ( $i = $this->rng->int( 1, 3 ); $i > 0; $i-- ) {
			$name = $this->rng->choice( $this->rng->chance( $plain ? 20 : 65 ) ? self::SCOPE_BOUNDARIES : $any );
			if ( in_array( $name, array( 'td', 'th' ), true ) ) {
				$out .= '<table><tr>';
			} elseif ( 'caption' === $name ) {
				$out .= '<table>';
			}
			$out    .= '<' . $name . '>' . $this->rng->choice( array( '', '', '', 'x', ' ', "\0" ) );
			$parts   = explode( '><', $name );
			$names[] = strtok( end( $parts ), ' ' );
		}
		for ( $i = $this->rng->int( 1, 4 ); $i > 0; $i-- ) {
			$name = $this->rng->chance( 60 ) ? $names[0] : $this->rng->choice( $names );
			$out .= $this->rng->chance( 60 ) ? $this->end_tag( $name ) : '<' . $name . '>';
			$out .= $this->rng->choice( array( 'x', 'y', 'z', "\n", "\0" ) );
		}
		return $out;
	}

	private function end_tag( string $name ): string {
		if ( $this->rng->chance( 88 ) ) {
			return '</' . $name . '>';
		}
		$this->mark_feature( 'end-tag:suffix' );
		$suffix = $this->rng->choice( array( ' ', '/', "\n", "\f", "\t/", "\r", ' a=">"', '/a', ' /', '//' ) );
		return '</' . ( $this->rng->chance( 30 ) ? strtoupper( $name ) : $name ) . $suffix . '>';
	}

	private function foreign( int $depth ): string {
		$this->mark_feature( 'foreign-content' );

		if ( $this->rng->chance( 25 ) ) {
			return $this->foreign_breakout( $depth );
		}
		if ( $this->rng->chance( 35 ) ) {
			return $this->foreign_children( $depth );
		}

		if ( $this->rng->chance( 50 ) ) {
			$this->mark_feature( 'mathml-html-integration-point' );
			$encoding = $this->rng->weighted(
				array(
					'encoding="text/html"'              => 55,
					'encoding="application/xhtml+xml"'  => 15,
					'ENCODING="TEXT/HTML"'              => 10,
					'encoding="text/bogus"'             => 10,
					''                                  => 10,
				)
			);
			if ( 'encoding="text/html"' !== $encoding ) {
				$this->mark_feature( 'foreign:annotation-xml-encoding-variant' );
			}
			$inner = '<mi' . $this->attrs() . '>' . $this->terminal_text() . '</mi><annotation-xml' . ( '' === $encoding ? '' : ' ' . $encoding ) . '>' . $this->nodes( max( 0, $depth - 1 ), 'body' ) . '</annotation-xml>';
			if ( $this->rng->chance( 12 ) ) {
				$this->mark_feature( 'foreign:cdata' );
				$inner .= '<![CDATA[' . $this->terminal_ascii( $this->rng->int( 1, 12 ) ) . ']]>';
			}
			return '<math' . $this->attrs() . '>' . $inner . ( $this->rng->chance( 85 ) ? '</math>' : '' );
		}

		$this->mark_feature( 'svg-foreignobject' );
		$foreign_object = $this->rng->weighted(
			array(
				'foreignObject' => 70,
				'foreignobject' => 15,
				'FOREIGNOBJECT' => 8,
				'foreignObjecT' => 7,
			)
		);
		if ( 'foreignObject' !== $foreign_object ) {
			$this->mark_feature( 'foreign:case-mangled-name' );
		}
		$inner = '<g><title>' . $this->terminal_text() . '</title><' . $foreign_object . '>' . $this->nodes( max( 0, $depth - 1 ), 'body' ) . '</' . $foreign_object . '>';
		if ( $this->rng->chance( 12 ) ) {
			$this->mark_feature( 'foreign:cdata' );
			$inner .= '<![CDATA[' . $this->terminal_ascii( $this->rng->int( 1, 12 ) ) . ']]>';
		}
		return '<svg' . $this->attrs() . ' viewBox="0 0 10 10">' . $inner . ( $this->rng->chance( 85 ) ? '</svg>' : '' );
	}

	/**
	 * HTML breakout constructs inside foreign content: breakout start tags
	 * (div, p, table, ...) and <font> with color/face/size, which exit
	 * foreign content; <font> without those attributes, which does not.
	 */
	private function foreign_breakout( int $depth ): string {
		$this->mark_feature( 'foreign:breakout' );
		$root = $this->rng->chance( 50 ) ? 'svg' : 'math';
		switch ( $this->rng->weighted( array( 1 => 50, 2 => 14, 3 => 10, 4 => 12, 5 => 14 ) ) ) {
			case 5:
				// Of all end tags, only BR and P leave foreign content.
				$this->mark_feature( 'foreign:breakout-end-tag' );
				return '<' . $root . '><g>' . $this->terminal_ascii( 3 ) . $this->rng->choice( array( '</br>', '</p>' ) ) . $this->terminal_ascii( 3 );
			case 1:
				$breaker = $this->rng->choice( $this->foreign_breakout_tags );
				$this->mark_feature( 'foreign:breakout-tag' );
				return '<' . $root . '><g>' . $this->terminal_ascii( 3 ) . '<' . $breaker . '>' . $this->nodes( max( 0, $depth - 1 ), 'body' ) . ( $this->rng->chance( 50 ) ? '</' . $breaker . '>' : '' );
			case 2:
				$this->mark_feature( 'foreign:font-breakout' );
				$attr = $this->rng->choice( array( 'color="red"', 'face="serif"', 'size="3"', 'COLOR="x"' ) );
				return '<' . $root . '><font ' . $attr . '>' . $this->terminal_ascii( 4 );
			case 3:
				$this->mark_feature( 'foreign:font-no-breakout' );
				return '<' . $root . '><font ' . $this->rng->choice( array( 'data-x="1"', 'href="x"', '' ) ) . '>' . $this->terminal_ascii( 4 );
			default:
				$this->mark_feature( 'foreign:breakout-closer' );
				return '<' . $root . '><g>' . $this->terminal_ascii( 3 ) . '</' . $root . '>' . $this->terminal_ascii( 3 );
		}
	}

	/**
	 * SVG and MathML children: integration points, self-closing tags, SCRIPT
	 * and STYLE, which contain markup here, and names whose case is adjusted.
	 */
	private function foreign_children( int $depth ): string {
		$this->mark_feature( 'foreign:children' );
		$root  = $this->rng->chance( 50 ) ? 'svg' : 'math';
		$names = 'svg' === $root
			? array( 'desc', 'title', 'foreignObject', 'g', 'path', 'script', 'style', 'textarea', 'template', 'clippath', 'LINEARGRADIENT', 'feGaussianBlur', 'textpath', 'math', 'svg', 'mi', 'annotation-xml' )
			: array( 'mi', 'mo', 'mn', 'ms', 'mtext', 'mglyph', 'malignmark', 'annotation-xml', 'mrow', 'script', 'style', 'svg', 'math', 'title', 'desc' );
		$attrs = 'svg' === $root
			? array( ' viewbox="0"', ' VIEWBOX="0"', ' preserveaspectratio=x', ' gradienttransform', ' attributename="a"', ' xlink:href="#"', ' xml:lang=en', ' xmlns:xlink="x"', ' definitionurl=x' )
			: array( ' definitionurl="x"', ' DEFINITIONURL=x', ' xlink:type=simple', ' xml:space=preserve', ' xmlns:xlink=x', ' viewbox=0', ' color=red' );

		$out = '';
		for ( $i = $this->rng->int( 1, 4 ); $i > 0; $i-- ) {
			$tag  = $this->rng->choice( $names );
			$attr = $this->rng->chance( 40 ) ? $this->rng->choice( $attrs ) : '';
			if ( $this->rng->chance( 20 ) ) {
				$this->mark_feature( 'foreign:adjusted-name' );
				for ( $n = $this->rng->int( 3, 8 ); $n > 0; $n-- ) {
					$tag  = $this->rng->choice( self::SVG_ADJUSTED_TAGS );
					$tag  = $this->rng->chance( 25 ) ? strtoupper( $tag ) : $tag;
					$out .= '<' . $tag . ' ' . $this->rng->choice( self::SVG_ADJUSTED_ATTRIBUTES ) . '=x ' . $this->rng->choice( self::SVG_ADJUSTED_ATTRIBUTES ) . '/>';
				}
				continue;
			} elseif ( $this->rng->chance( 8 ) ) {
				// HTML names that stay in the foreign namespace.
				$this->mark_feature( 'foreign:html-name' );
				$tag = $this->rng->choice( array( 'a', 'button', 'caption', 'form', 'li', 'option', 'select', 'tbody', 'td', 'template', 'tr' ) );
			}
			if ( $this->rng->chance( 25 ) ) {
				$this->mark_feature( 'foreign:self-closing' );
				$out .= '<' . $tag . $attr . '/>';
				continue;
			}
			switch ( $this->rng->weighted( array( 'text' => 35, 'child' => 35, 'nodes' => 20, 'null' => 10 ) ) ) {
				case 'child':
					$child = $this->rng->choice( $this->rng->chance( 50 ) ? $names : array( 'mglyph', 'malignmark', 'b', 'p', 'svg', 'math', 'table' ) );
					$inner = '<' . $child . ( $this->rng->chance( 40 ) ? '/>' : '>' ) . $this->terminal_ascii( 2 );
					break;
				case 'nodes':
					$inner = $this->nodes( max( 0, $depth - 1 ), 'body' );
					break;
				case 'null':
					$inner = $this->rng->choice( array( "\0", " \0 ", "a\0", "<![CDATA[\0]]>" ) );
					break;
				default:
					$inner = $this->terminal_ascii( 3 );
			}
			$out .= '<' . $tag . $attr . '>' . $inner . ( $this->rng->chance( 75 ) ? '</' . $tag . '>' : '' );
		}
		return '<' . $root . ( $this->rng->chance( 40 ) ? $this->rng->choice( $attrs ) : '' ) . ( $this->rng->chance( 8 ) ? '/>' : '>' ) . $out . ( $this->rng->chance( 80 ) ? '</' . $root . '>' : '' );
	}

	private function raw_element(): string {
		if ( $this->rng->chance( 4 ) ) {
			$this->mark_feature( 'plaintext' );
			return '<plaintext' . $this->attrs() . '>' . $this->terminal_text( true ) . $this->rng->choice( array( '', '</plaintext>', '<div>x' ) );
		}

		if ( $this->rng->chance( 45 ) ) {
			$tag = $this->rng->choice( $this->rcdata_tags );
			$this->mark_feature( 'rcdata' );
			return '<' . $tag . $this->attrs() . '>' . $this->leading_newline( $tag ) . $this->terminal_rcdata() . $this->partial_end_tags( $tag ) . ( $this->rng->chance( 82 ) ? $this->end_tag( $tag ) : '' ) . $this->second_end_tag( $tag );
		}

		$tag = $this->rng->chance( 30 ) ? 'script' : $this->rng->choice( $this->raw_tags );
		$this->mark_feature( 'rawtext' );
		$text = 'script' === $tag && $this->rng->chance( 60 ) ? $this->script_escapes() : $this->terminal_text( true ) . $this->partial_end_tags( $tag );
		return '<' . $tag . $this->attrs() . '>' . $text . ( $this->rng->chance( 82 ) ? $this->end_tag( $tag ) : '' ) . $this->second_end_tag( $tag );
	}

	/**
	 * A later end tag, so that a parser that misses the first one still reaches
	 * the end of the input instead of reporting it as incomplete.
	 */
	private function second_end_tag( string $tag ): string {
		return $this->rng->chance( 35 ) ? $this->terminal_ascii( 2 ) . '</' . $tag . '>' : '';
	}

	/**
	 * Text in RAWTEXT and RCDATA elements that starts like their end tag.
	 */
	private function partial_end_tags( string $tag ): string {
		if ( ! $this->rng->chance( 25 ) ) {
			return '';
		}
		$this->mark_feature( 'raw:partial-end-tag' );
		$name = $this->rng->chance( 50 ) ? $tag : substr( $tag, 0, -1 );
		return '</' . $name . $this->rng->choice( array( 'x', '-', '', '<', "\0", '&gt;' ) ) . $this->terminal_ascii( 2 );
	}

	/**
	 * The tokens that move SCRIPT data between its escaped states.
	 */
	private function script_escapes(): string {
		$this->mark_feature( 'script:escapes' );
		$out = '';
		for ( $i = $this->rng->int( 3, 9 ); $i > 0; $i-- ) {
			switch ( $this->rng->weighted( array( 'open' => 22, 'close' => 14, 'tag' => 54, 'text' => 10 ) ) ) {
				case 'open':
					$out .= $this->rng->choice( array( '<!--', '<!--', '<!-->', '<!--->', '<!-' ) );
					break;
				case 'close':
					$out .= $this->rng->choice( array( '-->', '-->', '--!>', '->', '--' ) );
					break;
				case 'tag':
					$out .= $this->rng->choice( array( '<', '</' ) ) . $this->rng->choice( array( 'script', 'script', 'script', 'script', 'SCRIPT', 'scripts', 'scrip' ) ) . $this->rng->choice( array( '>', '>', ' ', '/', "\f" ) );
					break;
				default:
					$out .= $this->rng->choice( array( 'x', '-', '<', "\n", '>' ) );
			}
		}
		return $out;
	}

	private function leaf(): string {
		return $this->rng->chance( 70 ) ? $this->terminal_text() : '<!--' . $this->terminal_comment() . '-->';
	}

	private function tag_name(): string {
		if ( $this->rng->chance( 8 ) ) {
			return $this->unusual_tag_name();
		}
		if ( $this->rng->chance( 12 ) ) {
			return $this->custom_name();
		}
		if ( $this->rng->chance( 30 ) ) {
			$this->mark_feature( 'tag:less-common' );
			return $this->rng->choice( $this->less_common_tags );
		}
		return $this->rng->choice( $this->normal_tags );
	}

	private function unusual_tag_name(): string {
		$this->mark_feature( 'tag:unusual-name' );
		return $this->rng->choice( $this->unusual_tag_names );
	}

	private function invalid_tag_name(): string {
		switch ( $this->rng->int( 1, 12 ) ) {
			case 1:
				$this->mark_feature( 'tag:invalid-name' );
				$this->mark_feature( 'tag:alpha-invalid-name' );
				return 'x' . "\0" . $this->terminal_ascii( $this->rng->int( 1, 6 ) );
			case 2:
				$this->mark_feature( 'tag:alpha-weird-name' );
				return 'x🙂' . $this->terminal_ascii( $this->rng->int( 1, 6 ) );
			case 3:
				$this->mark_feature( 'tag:alpha-weird-name' );
				return 'x<' . $this->terminal_ascii( $this->rng->int( 1, 6 ) );
			case 4:
				$this->mark_feature( 'tag:alpha-weird-name' );
				return 'x"' . $this->terminal_ascii( $this->rng->int( 1, 6 ) );
			case 5:
				$this->mark_feature( 'tag:alpha-weird-name' );
				return 'x=' . $this->terminal_ascii( $this->rng->int( 1, 6 ) );
			case 6:
				$this->mark_feature( 'tag:invalid-name' );
				$this->mark_feature( 'tag:bogus-open-name' );
				return '1' . $this->terminal_special_ascii( $this->rng->int( 1, 5 ) );
			case 7:
				$this->mark_feature( 'tag:invalid-name' );
				$this->mark_feature( 'tag:bogus-open-name' );
				return ':' . $this->terminal_special_ascii( $this->rng->int( 1, 5 ) );
			case 8:
				$this->mark_feature( 'tag:invalid-name' );
				$this->mark_feature( 'tag:bogus-open-name' );
				return '?' . $this->terminal_ascii( $this->rng->int( 1, 6 ) );
			case 9:
				$this->mark_feature( 'tag:invalid-name' );
				$this->mark_feature( 'tag:bogus-open-name' );
				return '!' . $this->terminal_ascii( $this->rng->int( 1, 6 ) );
			case 10:
				$this->mark_feature( 'tag:invalid-name' );
				$this->mark_feature( 'tag:bogus-open-name' );
				return '=' . $this->terminal_ascii( $this->rng->int( 1, 6 ) );
			case 11:
				$this->mark_feature( 'tag:invalid-name' );
				$this->mark_feature( 'tag:bogus-open-name' );
				return '"' . $this->terminal_ascii( $this->rng->int( 1, 6 ) );
			default:
				$this->mark_feature( 'tag:invalid-name' );
				$this->mark_feature( 'tag:bogus-open-name' );
				return $this->rng->choice( array( '#', '@', '$', '%', '|', '~' ) ) . $this->terminal_special_ascii( $this->rng->int( 1, 7 ) );
		}
	}

	private function custom_name(): string {
		$start = $this->rng->choice( array( 'x', 'wp', 'custom', 'a', 'z' ) );
		$payload = $this->rng->chance( 45 )
			? $this->terminal_payload()
			: $this->terminal_ascii( $this->rng->int( 1, 12 ) );
		$name = preg_replace( '/[\x09\x0a\x0c\x0d\x20<>\/]+/', '-', $payload );
		$name = trim( (string) $name, '-' );
		if ( '' === $name ) {
			$name = 'x';
		}

		return $start . '-' . $name;
	}

	private function attrs(): string {
		$count = 'attributes-entities' === $this->profile ? $this->rng->int( 1, 8 ) : $this->rng->int( 0, $this->compact ? 1 : 4 );
		$out   = '';
		$weird_attr_chance = 'attributes-entities' === $this->profile ? 28 : ( 'incomplete-malformed' === $this->profile ? 18 : 0 );
		$seen_names = array();
		for ( $i = 0; $i < $count; ++$i ) {
			if ( $this->rng->chance( $weird_attr_chance ) ) {
				$out .= $this->weird_attr_chunk();
				continue;
			}

			if ( ! empty( $seen_names ) && $this->rng->chance( 8 ) ) {
				// Duplicate attribute names: the parser must keep the first.
				$this->mark_feature( 'attr:duplicate' );
				$name = $this->rng->choice( $seen_names );
				if ( $this->rng->chance( 40 ) ) {
					$name = $this->rng->chance( 50 ) ? strtoupper( $name ) : ucfirst( $name );
				}
			} else {
				$name = $this->attr_name();
			}
			if ( '' === $name ) {
				continue;
			}
			$seen_names[] = $name;
			$gap = $this->attribute_gap();
			if ( $this->rng->chance( 18 ) ) {
				$out .= $gap . $name;
				continue;
			}
			$value = $this->terminal_attr_value();
			$quote = $this->rng->choice( array( '"', "'", '', '"' ) );
			if ( '' === $quote ) {
				$this->mark_feature( 'attr:unquoted' );
				$value = $this->unquoted_attr_value( $value );
				$out .= $gap . $name . $this->attribute_equals() . $value;
			} else {
				$this->mark_feature( 'attr:quoted' );
				$value = $this->quoted_attr_value( $value, $quote );
				$out .= $gap . $name . $this->attribute_equals() . $quote . $value . $quote;
			}
		}
		return $out;
	}

	private function attr_name(): string {
		switch ( $this->rng->weighted( array( 'common' => 62, 'unusual' => 18, 'generated' => 20 ) ) ) {
			case 'common':
				return $this->rng->choice( array( 'id', 'class', 'href', 'src', 'alt', 'title', 'data-x', 'data-Foo', 'xlink:href', 'xml:lang', 'checked', 'disabled', 'style' ) );
			case 'unusual':
				$this->mark_feature( 'attr:weird-name' );
				return $this->rng->choice( $this->unusual_attr_names );
		}

		$name = $this->rng->chance( 45 )
			? $this->terminal_payload()
			: $this->terminal_special_ascii( $this->rng->int( 1, 14 ) );
		$name = preg_replace( '/[\x09\x0a\x0c\x0d\x20"\'<>\/=]+/', '-', $name );
		$name = trim( (string) $name, '-' );
		if ( '' === $name ) {
			return 'data-empty';
		}
		if ( 1 === preg_match( '/[^A-Za-z0-9_:\.-]/', $name ) ) {
			$this->mark_feature( 'attr:weird-name' );
		}
		return $name;
	}

	private function weird_attr_chunk(): string {
		$this->mark_feature( 'attr:malformed' );
		$this->mark_feature( 'attr:weird-name' );
		$name  = $this->terminal_attr_special_name();
		$value = $this->terminal_attr_value();
		$gap   = $this->attribute_gap();

		switch ( $this->rng->int( 1, 8 ) ) {
			case 1:
				return $gap . '@' . $name . $this->attribute_equals() . '"' . $value . '"';
			case 2:
				return $gap . '<' . $name . $this->attribute_equals() . "'" . $value . "'";
			case 3:
				return $gap . $name . '/' . $this->attribute_equals() . '"' . $value . '"';
			case 4:
				return $gap . '"' . $name . '"' . $this->attribute_equals() . "'" . $value . "'";
			case 5:
				return $gap . '=' . '"' . $value . '"';
			case 6:
				return $gap . $name . $this->attribute_gap() . $this->attribute_equals() . $this->attribute_gap() . $this->unquoted_attr_value( $value );
			case 7:
				return $gap . $name . '<' . $this->terminal_attr_special_name();
			default:
				return $gap . $name . $this->attribute_equals() . $this->character_reference( 'attr' ) . $this->terminal_ascii( 2 );
		}
	}

	private function terminal_attr_special_name(): string {
		switch ( $this->rng->int( 1, 8 ) ) {
			case 1:
				return 'data-' . $this->terminal_special_ascii( $this->rng->int( 1, 5 ) );
			case 2:
				return '[' . $this->terminal_ascii( $this->rng->int( 1, 4 ) ) . ']';
			case 3:
				return ':' . $this->terminal_ascii( $this->rng->int( 1, 5 ) );
			case 4:
				return '.' . $this->terminal_ascii( $this->rng->int( 1, 5 ) );
			case 5:
				return '#' . $this->terminal_ascii( $this->rng->int( 1, 5 ) );
			case 6:
				return "'" . $this->terminal_ascii( $this->rng->int( 1, 5 ) );
			case 7:
				return '"' . $this->terminal_ascii( $this->rng->int( 1, 5 ) );
			default:
				return 'x' . "\0" . $this->terminal_ascii( $this->rng->int( 1, 4 ) );
		}
	}

	private function attribute_gap(): string {
		$gap = $this->rng->choice( array( ' ', ' ', ' ', "\t", "\n", "\f", "\r\n", '  ', " \t " ) );
		if ( ' ' !== $gap ) {
			$this->mark_feature( 'attr:weird-spacing' );
		}
		return $gap;
	}

	private function attribute_equals(): string {
		$equals = $this->rng->choice( array( '=', '=', '=', ' = ', "\t=\n", "\f= ", " =\t" ) );
		if ( '=' !== $equals ) {
			$this->mark_feature( 'attr:weird-spacing' );
		}
		return $equals;
	}

	private function unquoted_attr_value( string $value ): string {
		return (string) preg_replace( '/[\x00-\x20"\'<>`=]+/', '_', $value );
	}

	private function quoted_attr_value( string $value, string $quote ): string {
		return str_replace( $quote, '"' === $quote ? "'" : '"', $value );
	}

	private function tag_gap(): string {
		$gap = $this->rng->choice( array( ' ', ' ', "\t", "\n", "\f", "\r\n", '  ', " \t " ) );
		if ( ' ' !== $gap ) {
			$this->mark_feature( 'tag:weird-spacing' );
		}
		return $gap;
	}

	private function doctype( int $plain_percent = 70 ): string {
		if ( $this->rng->chance( $plain_percent ) ) {
			return '<!DOCTYPE html>';
		}
		if ( $this->rng->chance( 60 ) ) {
			// Quirks and limited-quirks doctypes change tree construction.
			$this->mark_feature( 'doctype:quirky' );
			if ( $this->rng->chance( 65 ) ) {
				$public = $this->rng->choice( self::QUIRKS_PUBLIC_IDENTIFIERS );
				$public = $this->rng->chance( 50 ) ? strtoupper( $public ) : $public;
				$public = $this->rng->chance( 60 ) ? $public . 'EN' : $public;
				$system = $this->rng->choice( array( '', '', ' ""', ' "x"' ) );
				return "<!DOCTYPE html PUBLIC \"{$public}\"{$system}>";
			}
			return $this->rng->choice(
				array(
					'<!DOCTYPE html PUBLIC "-//W3C//DTD HTML 4.01 Transitional//EN">',
					'<!DOCTYPE html PUBLIC "-//W3C//DTD HTML 3.2 Final//EN">',
					'<!DOCTYPE html SYSTEM "http://www.ibm.com/data/dtd/v11/ibmxhtml1-transitional.dtd">',
					'<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">',
					'<!doctype HtMl>',
					'<!DOCTYPE>',
				)
			);
		}
		return '<!DOCTYPE ' . $this->rng->choice( array( 'html', 'HTML', 'svg', 'bogus' ) ) . ' "' . $this->terminal_ascii( 8 ) . '">';
	}

	private function bogus(): string {
		switch ( $this->rng->weighted( array( 'cdata' => 28, 'pi' => 20, 'bogus-declaration' => 18, 'bad-end-tag' => 14, 'short-open' => 12, 'double-slash' => 8 ) ) ) {
			case 'pi':
				$this->mark_feature( 'bogus:pi-comment' );
				return $this->processing_instruction();
			case 'bogus-declaration':
				$this->mark_feature( 'bogus:declaration-comment' );
				return '<!not-a-comment>';
			case 'bad-end-tag':
				return '</ ' . $this->terminal_ascii( 5 );
			case 'short-open':
				return '<' . $this->terminal_ascii( $this->rng->int( 0, 12 ) );
			case 'double-slash':
				return '<//' . $this->terminal_ascii( 10 ) . '>';
			case 'cdata':
			default:
				return '<![CDATA[' . $this->terminal_text() . ']]>';
		}
	}

	private function processing_instruction(): string {
		$target = $this->rng->choice( array( 'target', 'php', 'xml', 'XML', 'Xml', 'xml-stylesheet', 'XML-Stylesheet', 'xmlx', 'a:b', 'a.b', '_x', '1x', '-', '' ) );
		$data   = $this->rng->choice( array( '', ' ', " a=\"b\"", '?', "\n\tx ", '??', ' <b', "\r\nx" ) );
		return '<?' . $target . $data . $this->rng->choice( array( '?>', '?>', '>', ' ?>' ) );
	}

	private function comment(): string {
		switch ( $this->rng->weighted( array( 'ordinary' => 40, 'ordinary-simple' => 8, 'empty' => 10, 'space' => 6, 'short' => 8, 'short-hyphen' => 8, 'nested-hyphens' => 8, 'malformed-bang' => 4, 'malformed-greater-than' => 4, 'abrupt-eof' => 4, 'bogus-pi' => 4, 'bogus-declaration' => 4 ) ) ) {
			case 'ordinary-simple':
				$this->mark_feature( 'comment:ordinary-simple' );
				return '<!--comment-->';
			case 'empty':
				$this->mark_feature( 'comment:empty' );
				return '<!---->';
			case 'space':
				$this->mark_feature( 'comment:space' );
				return '<!-- -->';
			case 'short':
				$this->mark_feature( 'comment:short-empty-end' );
				return '<!-->';
			case 'short-hyphen':
				$this->mark_feature( 'comment:short-hyphen-end' );
				return '<!--->';
			case 'nested-hyphens':
				$this->mark_feature( 'comment:nested-hyphens' );
				return '<!--a<!--b--c-->';
			case 'malformed-bang':
				$this->mark_feature( 'comment:malformed-ending' );
				$this->mark_feature( 'comment:malformed-bang-ending' );
				return '<!--x--!>';
			case 'malformed-greater-than':
				$this->mark_feature( 'comment:malformed-ending' );
				$this->mark_feature( 'comment:malformed-greater-than-ending' );
				return '<!--x>';
			case 'abrupt-eof':
				$this->mark_feature( 'comment:malformed-ending' );
				$this->mark_feature( 'comment:unterminated' );
				return '<!--x';
			case 'bogus-pi':
				$this->mark_feature( 'comment:bogus-pi' );
				return $this->processing_instruction();
			case 'bogus-declaration':
				$this->mark_feature( 'comment:bogus-declaration' );
				return '<!not-a-comment>';
			case 'ordinary':
			default:
				$this->mark_feature( 'comment:ordinary' );
				return '<!--' . $this->terminal_comment() . '-->';
		}
	}

	private function terminal_text( bool $raw = false ): string {
		if ( ! $raw && $this->rng->chance( 8 ) ) {
			$this->mark_feature( 'text:whitespace-only' );
			return $this->whitespace();
		}
		if ( ! $raw && $this->rng->chance( 3 ) ) {
			// Text that starts with NUL has its own rules in most insertion modes.
			$this->mark_feature( 'text:null-first' );
			return $this->rng->choice( array( "\0", "\0\0", "\0 ", " \0", "\0x" ) );
		}

		$parts = array();
		$count = $this->rng->int( 1, $this->compact ? 2 : 5 );
		for ( $i = 0; $i < $count; ++$i ) {
			$parts[] = $this->terminal_payload();
			if ( ! $raw && $this->rng->chance( 35 ) ) {
				$parts[] = $this->entity_or_markup_text();
			}
		}
		return implode( '', $parts );
	}

	private function terminal_rcdata(): string {
		$parts = array();
		$count = $this->rng->int( 1, 5 );
		for ( $i = 0; $i < $count; ++$i ) {
			$parts[] = $this->terminal_payload();
			if ( $this->rng->chance( 55 ) ) {
				$parts[] = $this->character_reference( 'rcdata' );
			}
		}
		return implode( '', $parts );
	}

	private function terminal_comment(): string {
		return str_replace( '-->', '-- >', $this->terminal_text( true ) );
	}

	private function terminal_attr_value(): string {
		return $this->terminal_payload() . ( $this->rng->chance( 45 ) ? $this->entity_or_markup_attr() . ( $this->rng->chance( 40 ) ? $this->rng->choice( array( '=', '=x', '1', 'a', 'Z', ';', '-' ) ) : '' ) : '' );
	}

	private function terminal_payload(): string {
		switch ( $this->rng->weighted( $this->payload_weights() ) ) {
			case 'utf8':
				$this->mark_feature( 'payload:utf8' );
				return $this->rng->choice( array( 'é', '雪', '🙂', 'β', 'עברית', 'مرحبا', 'नमस्ते' ) );
			case 'nulls':
				$this->mark_feature( 'payload:nul' );
				return $this->terminal_payload_ascii( 3 ) . "\0" . $this->terminal_payload_ascii( 3 );
			case 'controls':
				$this->mark_feature( 'payload:control' );
				return $this->terminal_control();
			case 'repeat':
				$this->mark_feature( 'payload:repeat' );
				return $this->terminal_repeat();
			case 'long-ascii':
				$this->mark_feature( 'payload:long-ascii' );
				return $this->terminal_payload_ascii( $this->rng->int( 64, 512 ) );
			case 'ascii':
			default:
				$this->mark_feature( 'payload:ascii' );
				return $this->terminal_payload_ascii( $this->terminal_ascii_payload_length() );
		}
	}

	private function text_fragment_input(): string {
		$this->mark_feature( 'input:text-fragment' );
		if ( 'stress-long' === $this->payload_policy ) {
			$this->mark_feature( 'input:long' );
			return $this->terminal_payload_ascii( $this->rng->int( 64, 1024 ) );
		}

		if ( $this->rng->chance( 78 ) ) {
			$length = $this->rng->int( 0, 10 );
			$this->mark_feature( 'input:short' );
			$this->mark_feature( 'input:length-' . $length );
			return $this->terminal_payload_ascii( $length );
		}

		$this->mark_feature( 'input:medium' );
		return $this->terminal_payload_ascii( $this->rng->int( 11, 256 ) );
	}

	private function terminal_ascii_payload_length(): int {
		if ( $this->rng->chance( 72 ) ) {
			$length = $this->rng->int( 0, 10 );
			$this->mark_feature( 'payload:short-ascii' );
			$this->mark_feature( 'payload:ascii-length-' . $length );
			if ( 0 === $length ) {
				$this->mark_feature( 'payload:empty-ascii' );
			}
			return $length;
		}

		$this->mark_feature( 'payload:medium-ascii' );
		return $this->rng->int( 11, $this->compact ? 24 : 96 );
	}

	private function payload_weights(): array {
		switch ( $this->payload_policy ) {
			case 'valid-utf8':
				return array( 'ascii' => 54, 'utf8' => 32, 'nulls' => 4, 'controls' => 4, 'repeat' => 6 );
			case 'ascii-structural':
				return array( 'ascii' => 74, 'nulls' => 4, 'controls' => 6, 'repeat' => 16 );
			case 'stress-long':
				return array( 'ascii' => 20, 'utf8' => 8, 'nulls' => 5, 'controls' => 5, 'repeat' => 42, 'long-ascii' => 20 );
			case 'mostly-valid':
			default:
				return array( 'ascii' => 50, 'utf8' => 25, 'nulls' => 7, 'controls' => 8, 'repeat' => 10 );
		}
	}

	private function entity_or_markup_text(): string {
		if ( $this->rng->chance( 78 ) ) {
			return $this->character_reference( 'text' );
		}

		$value = $this->rng->choice( array( '<', '>' ) );
		$this->mark_entity_feature( $value );
		return $value;
	}

	private function entity_or_markup_attr(): string {
		if ( $this->rng->chance( 82 ) ) {
			return $this->character_reference( 'attr' );
		}

		$value = $this->rng->choice( array( '<tag>', '<', '>' ) );
		$this->mark_entity_feature( $value );
		return $value;
	}

	private function character_reference( string $context ): string {
		$this->mark_feature( 'charref:' . $context );
		switch ( $this->rng->weighted( array( 'named-semicolon' => 28, 'named-missing-semicolon' => 24, 'decimal' => 18, 'hex' => 18, 'invalid' => 12 ) ) ) {
			case 'named-semicolon':
				$this->mark_character_reference_feature( $context, 'named' );
				$this->mark_character_reference_feature( $context, 'named-semicolon' );
				$name = $this->known_named_character_reference( $context );
				return '&' . $name . ';';

			case 'named-missing-semicolon':
				$this->mark_character_reference_feature( $context, 'named' );
				$this->mark_character_reference_feature( $context, 'named-missing-semicolon' );
				if ( $this->rng->chance( 65 ) ) {
					$this->mark_character_reference_feature( $context, 'named-missing-semicolon-legacy' );
					$name = $this->rng->choice( $this->legacy_semicolonless_named_character_references );
				} else {
					$this->mark_character_reference_feature( $context, 'named-missing-semicolon-invalid' );
					$name = $this->rng->choice( $this->invalid_semicolonless_named_character_references );
				}
				if ( strtolower( $name ) !== $name ) {
					$this->mark_character_reference_feature( $context, 'casing' );
				}
				return '&' . $name;

			case 'decimal':
				$this->mark_character_reference_feature( $context, 'numeric-decimal' );
				$this->mark_character_reference_feature( $context, 'numeric-valid' );
				return '&#' . $this->decimal_character_reference_digits( $context ) . ';';

			case 'hex':
				$this->mark_character_reference_feature( $context, 'numeric-hex' );
				$this->mark_character_reference_feature( $context, 'numeric-valid' );
				return '&#' . ( $this->rng->chance( 50 ) ? 'x' : 'X' ) . $this->hex_character_reference_digits( $context ) . ';';

			case 'invalid':
			default:
				return $this->invalid_character_reference( $context );
		}
	}

	private function mark_character_reference_feature( string $context, string $feature ): void {
		$this->mark_feature( 'charref:' . $feature );
		$this->mark_feature( 'charref:' . $context . ':' . $feature );
	}

	private function known_named_character_reference( string $context ): string {
		$name = $this->rng->choice( $this->named_character_references );
		if ( strtolower( $name ) !== $name ) {
			$this->mark_character_reference_feature( $context, 'casing' );
		}
		return $name;
	}

	private function decimal_character_reference_digits( string $context ): string {
		$digits = $this->rng->choice( array( '34', '38', '60', '62', '65', '160', '169', '65533', '128578' ) );
		if ( $this->rng->chance( 45 ) ) {
			$this->mark_character_reference_feature( $context, 'leading-zero' );
			$digits = str_repeat( '0', $this->rng->int( 1, 8 ) ) . $digits;
		}
		return $digits;
	}

	private function hex_character_reference_digits( string $context ): string {
		$digits = $this->rng->choice( array( '22', '26', '3C', '3e', '41', 'a0', '00A9', '1F642', 'FFFD' ) );
		if ( $this->rng->chance( 45 ) ) {
			$this->mark_character_reference_feature( $context, 'leading-zero' );
			$digits = str_repeat( '0', $this->rng->int( 1, 8 ) ) . $digits;
		}
		$out = '';
		foreach ( str_split( $digits ) as $char ) {
			if ( ctype_alpha( $char ) ) {
				$this->mark_character_reference_feature( $context, 'casing' );
				$out .= $this->rng->chance( 50 ) ? strtolower( $char ) : strtoupper( $char );
			} else {
				$out .= $char;
			}
		}
		return $out;
	}

	private function invalid_character_reference( string $context ): string {
		$this->mark_character_reference_feature( $context, 'invalid' );
		switch ( $this->rng->weighted( array( 'named' => 55, 'decimal' => 20, 'hex' => 25 ) ) ) {
			case 'decimal':
				$this->mark_character_reference_feature( $context, 'numeric-decimal' );
				$this->mark_character_reference_feature( $context, 'numeric-invalid' );
				return $this->rng->choice( array( '&#;', '&#0;', '&#00000000;', '&#13;', '&#99999999;', '&#-1;' ) );

			case 'hex':
				$this->mark_character_reference_feature( $context, 'numeric-hex' );
				$this->mark_character_reference_feature( $context, 'numeric-invalid' );
				return $this->rng->choice( array( '&#x;', '&#x0;', '&#X0000;', '&#xD800;', '&#x110000;' ) );

			case 'named':
			default:
				$this->mark_character_reference_feature( $context, 'named' );
				return $this->rng->choice( array( '&bogus;', '&NoSuchEntity', '&;', '&amp ;', '&noti;', '&notit;', '&copyright;', '&centerdo;', '&ngE', '&divideontime;', '&amp&amp;', '&&gt;' ) );
		}
	}

	private function mark_entity_feature( string $value ): void {
		if ( 1 === preg_match( '/^&#(?:0+)?0;$/', $value ) || 1 === preg_match( '/^&#[xX](?:0+)?0;$/', $value ) ) {
			$this->mark_feature( 'entity:numeric-zero' );
		} elseif ( 1 === preg_match( '/^&#[xX](?:0+)?[fF]{3}[dD];$/', $value ) || '&#65533;' === $value ) {
			$this->mark_feature( 'entity:fffd' );
		} elseif ( '<' === $value || '>' === $value || '<tag>' === $value ) {
			$this->mark_feature( 'entity:markup-like' );
		} elseif ( 0 === strpos( $value, '&' ) ) {
			$this->mark_feature( 'entity:named' );
		}
	}

	private function terminal_control(): string {
		return $this->rng->choice( array( "\r", "\n", "\r\n", "\t", "\f", "\x01", "\x1f" ) ) . $this->terminal_payload_ascii( 4 );
	}

	private function terminal_repeat(): string {
		$chars  = array( 'a', '<', '&', ' ' );
		$length = 'stress-long' === $this->payload_policy ? $this->rng->int( 64, 1024 ) : $this->rng->int( 4, 64 );
		if ( $length > 64 ) {
			$this->mark_feature( 'payload:long-repeat' );
		}
		return str_repeat( $this->rng->choice( $chars ), $length );
	}

	private function terminal_ascii( int $length ): string {
		$alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789 -_:/.,;#[](){}';
		$out      = '';
		for ( $i = 0; $i < $length; ++$i ) {
			$out .= $alphabet[ $this->rng->int( 0, strlen( $alphabet ) - 1 ) ];
		}
		return $out;
	}

	private function terminal_special_ascii( int $length ): string {
		$alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-_:.@#[](){}!?$%^*+~,|';
		$out      = '';
		for ( $i = 0; $i < $length; ++$i ) {
			$out .= $alphabet[ $this->rng->int( 0, strlen( $alphabet ) - 1 ) ];
		}
		return $out;
	}

	private function terminal_payload_ascii( int $length ): string {
		$alphabet = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789 -_:/.,;#[](){}&&&&<<<<>>>>\"\"''====";
		$out      = '';
		for ( $i = 0; $i < $length; ++$i ) {
			$char = $alphabet[ $this->rng->int( 0, strlen( $alphabet ) - 1 ) ];
			$this->mark_ascii_syntax_feature( $char );
			$out .= $char;
		}
		return $out;
	}

	private function mark_ascii_syntax_feature( string $char ): void {
		switch ( $char ) {
			case '&':
				$this->mark_feature( 'ascii:syntax-ampersand' );
				break;
			case '<':
				$this->mark_feature( 'ascii:syntax-less-than' );
				break;
			case '>':
				$this->mark_feature( 'ascii:syntax-greater-than' );
				break;
			case '"':
				$this->mark_feature( 'ascii:syntax-double-quote' );
				break;
			case "'":
				$this->mark_feature( 'ascii:syntax-single-quote' );
				break;
			case '=':
				$this->mark_feature( 'ascii:syntax-equals' );
				break;
			default:
				return;
		}

		$this->mark_feature( 'ascii:syntax-char' );
	}
}
