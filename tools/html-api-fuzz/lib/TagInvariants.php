<?php
namespace HtmlApiFuzz;

class TagInvariants {
	public static function check( string $html, array $limits = array(), string $mode = Generator::MODE_FRAGMENT_BODY, string $fragment_context = 'body' ): array {
		HtmlApiBootstrap::load();
		$max_tokens = $limits['maxTokens'] ?? 2000;
		$failures   = array();
		$tokens     = 0;
		$normalize  = array(
			'status' => 'not-run',
			'ok'     => true,
		);

		try {
			$processor = new \WP_HTML_Tag_Processor( $html );
			while ( $processor->next_token() ) {
				++$tokens;
				if ( $tokens > $max_tokens ) {
					$failures[] = array(
						'name'    => 'tag-token-limit-exceeded',
						'message' => 'WP_HTML_Tag_Processor exceeded token limit.',
					);
					break;
				}

				$type = $processor->get_token_type();
				$name = $processor->get_token_name();
				if ( null === $type ) {
					$failures[] = array(
						'name'    => 'null-token-type-after-next-token',
						'message' => 'get_token_type() returned null after next_token().',
					);
					break;
				}
				if ( null === $name ) {
					$failures[] = array(
						'name'    => 'null-token-name-after-next-token',
						'message' => 'get_token_name() returned null after next_token().',
					);
					break;
				}

				if ( '#tag' === $type && ! $processor->is_tag_closer() ) {
					$tag = $processor->get_tag();
					if ( null === $tag ) {
						$failures[] = array(
							'name'    => 'null-tag-for-tag-token',
							'message' => 'get_tag() returned null for a tag token.',
						);
						break;
					}
					$attrs = $processor->get_attribute_names_with_prefix( '' );
					if ( is_array( $attrs ) ) {
						foreach ( $attrs as $attr ) {
							$processor->get_attribute( $attr );
							$processor->get_qualified_attribute_name( $attr );
						}
					}
					if ( null !== $processor->get_attribute( 'class' ) ) {
						foreach ( $processor->class_list() as $_class_name ) {
							// Iteration itself is the invariant check.
						}
					}
				}

				$processor->get_modifiable_text();
			}

			if ( $processor->get_updated_html() !== $html ) {
				$failures[] = array(
					'name'    => 'updated-html-changed-without-edits',
					'message' => 'get_updated_html() changed HTML even though no edits were queued.',
				);
			}

			$mutation = self::check_simple_mutation( $html, $max_tokens );
			if ( ! $mutation['ok'] ) {
				$failures[] = $mutation['failure'];
			}

			$seek = self::check_seek_consistency( $html, $max_tokens, $tokens );
			if ( ! $seek['ok'] ) {
				$failures[] = $seek['failure'];
			}

			if ( $tokens <= $max_tokens ) {
				$modifiable_text = self::check_modifiable_text_mutation( $html, $max_tokens );
				if ( ! $modifiable_text['ok'] ) {
					$failures[] = $modifiable_text['failure'];
				}
			}
		} catch ( \Throwable $e ) {
			$failures[] = array(
				'name'      => 'tag-processor-throwable',
				'message'   => $e->getMessage(),
				'throwable' => get_class( $e ),
			);
		}

		if ( self::has_resource_limit_failure( $failures ) ) {
			$normalize = array(
				'status' => 'skipped-resource-limit',
				'ok'     => true,
			);
		} else {
			$normalize = self::check_normalize_idempotence( $html, $mode, $fragment_context );
		}

		return array(
			'ok'         => empty( $failures ),
			'failures'   => $failures,
			'tokenCount' => $tokens,
			'normalize'  => $normalize,
		);
	}

	private static function has_resource_limit_failure( array $failures ): bool {
		foreach ( $failures as $failure ) {
			if ( in_array( $failure['name'] ?? null, array( 'tag-token-limit-exceeded', 'mutation-token-limit-exceeded' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	private static function check_normalize_idempotence( string $html, string $mode, string $fragment_context ): array {
		$errors = array();
		$normalized = null;
		$normalized_twice = null;
		$throwable = null;

		set_error_handler(
			static function ( int $errno, string $errstr ) use ( &$errors ): bool {
				$errors[] = "{$errno}: {$errstr}";
				return true;
			}
		);

		try {
			$normalized = self::normalize_html( $html, $mode, $fragment_context );
			$normalized_twice = is_string( $normalized ) ? self::normalize_html( $normalized, $mode, $fragment_context ) : null;
		} catch ( \Throwable $e ) {
			$throwable = $e;
		} finally {
			restore_error_handler();
		}

		if ( null !== $throwable ) {
			return array(
				'ok'        => false,
				'status'    => 'failed',
				'mode'      => $mode,
				'api'       => self::normalize_api_for_mode( $mode, $fragment_context ),
				'failure' => array(
					'name'      => 'normalize-throwable',
					'message'   => $throwable->getMessage(),
					'throwable' => get_class( $throwable ),
				),
				'throwable' => get_class( $throwable ),
			);
		}

		if ( ! empty( $errors ) ) {
			return array(
				'ok'     => false,
				'status' => 'failed',
				'mode'   => $mode,
				'api'    => self::normalize_api_for_mode( $mode, $fragment_context ),
				'failure' => array(
					'name'    => 'normalize-native-error',
					'message' => 'WP_HTML_Processor::normalize() emitted native PHP errors.',
					'errors'  => $errors,
				),
				'errors' => $errors,
			);
		}

		if ( null === $normalized ) {
			return array(
				'ok'          => true,
				'status'      => 'unsupported',
				'mode'        => $mode,
				'api'         => self::normalize_api_for_mode( $mode, $fragment_context ),
				'inputLength' => strlen( $html ),
			);
		}

		if ( null === $normalized_twice ) {
			return array(
				'ok'               => false,
				'status'           => 'failed',
				'mode'             => $mode,
				'api'              => self::normalize_api_for_mode( $mode, $fragment_context ),
				'normalizedLength' => strlen( $normalized ),
				'normalizedSha1'   => sha1( $normalized ),
				'failure' => array(
					'name'              => 'normalize-output-unsupported',
					'message'           => 'WP_HTML_Processor::normalize() returned HTML that normalize() could not normalize again.',
					'normalizedLength'  => strlen( $normalized ),
					'normalizedSha1'    => sha1( $normalized ),
					'normalizedPreview' => preview_bytes( $normalized ),
				),
			);
		}

		if ( $normalized !== $normalized_twice ) {
			$first_difference = self::first_string_difference( $normalized, $normalized_twice );
			return array(
				'ok'                    => false,
				'status'                => 'failed',
				'mode'                  => $mode,
				'api'                   => self::normalize_api_for_mode( $mode, $fragment_context ),
				'normalizedLength'      => strlen( $normalized ),
				'normalizedTwiceLength' => strlen( $normalized_twice ),
				'normalizedSha1'        => sha1( $normalized ),
				'normalizedTwiceSha1'   => sha1( $normalized_twice ),
				'firstDifference'       => $first_difference,
				'failure' => array(
					'name'                   => 'normalize-not-idempotent',
					'message'                => 'Normalizing already-normalized HTML changed the output.',
					'normalizedLength'       => strlen( $normalized ),
					'normalizedTwiceLength'  => strlen( $normalized_twice ),
					'normalizedSha1'         => sha1( $normalized ),
					'normalizedTwiceSha1'    => sha1( $normalized_twice ),
					'normalizedPreview'      => preview_bytes( $normalized ),
					'normalizedTwicePreview' => preview_bytes( $normalized_twice ),
					'firstDifference'        => $first_difference,
				),
			);
		}

		return array(
			'ok'               => true,
			'status'           => 'idempotent',
			'mode'             => $mode,
			'api'              => self::normalize_api_for_mode( $mode, $fragment_context ),
			'inputLength'      => strlen( $html ),
			'normalizedLength' => strlen( $normalized ),
			'normalizedSha1'   => sha1( $normalized ),
			// In-memory only: the worker uses this for the tree-preservation
			// check and strips it before persisting results.
			'normalizedHtml'   => $normalized,
		);
	}

	private static function normalize_html( string $html, string $mode, string $fragment_context ): ?string {
		if ( Generator::MODE_FULL_DOCUMENT === $mode ) {
			$processor = \WP_HTML_Processor::create_full_parser( $html );
			return null === $processor ? null : $processor->serialize();
		}

		if ( 'body' !== $fragment_context ) {
			$processor = \WP_HTML_Processor::create_fragment( $html, "<{$fragment_context}>" );
			return null === $processor ? null : $processor->serialize();
		}

		return \WP_HTML_Processor::normalize( $html );
	}

	private static function normalize_api_for_mode( string $mode, string $fragment_context = 'body' ): string {
		if ( Generator::MODE_FULL_DOCUMENT === $mode ) {
			return 'create_full_parser()->serialize()';
		}
		if ( 'body' !== $fragment_context ) {
			return "create_fragment(<{$fragment_context}>)->serialize()";
		}
		return 'normalize()';
	}

	private static function first_string_difference( string $a, string $b ): array {
		$max = min( strlen( $a ), strlen( $b ) );
		$offset = 0;
		while ( $offset < $max && $a[ $offset ] === $b[ $offset ] ) {
			++$offset;
		}

		$window_start = max( 0, $offset - 16 );
		return array(
			'firstByteOffset'        => $offset,
			'normalizedDiffHex'      => bin2hex( substr( $a, $window_start, 64 ) ),
			'normalizedTwiceDiffHex' => bin2hex( substr( $b, $window_start, 64 ) ),
		);
	}

	/**
	 * Verifies that seeking back to a bookmarked token reproduces the exact
	 * token stream that followed it on the first pass.
	 *
	 * The bookmark target is derived deterministically from the input so the
	 * checked position varies across seeds without extra generator plumbing.
	 */
	private static function check_seek_consistency( string $html, int $max_tokens, int $token_count ): array {
		if ( $token_count < 1 ) {
			return array( 'ok' => true );
		}

		$target = 1 + ( crc32( $html ) % min( $token_count, $max_tokens ) );

		$processor = new \WP_HTML_Tag_Processor( $html );
		$index     = 0;
		$bookmarked = false;
		$first_pass = array();
		while ( $processor->next_token() ) {
			++$index;
			if ( $index > $max_tokens ) {
				break;
			}
			if ( ! $bookmarked && $index === $target ) {
				if ( ! $processor->set_bookmark( 'fuzz-seek' ) ) {
					return array(
						'ok'      => false,
						'failure' => array(
							'name'    => 'seek-bookmark-failed',
							'message' => 'set_bookmark() failed on a token reached by next_token().',
						),
					);
				}
				$bookmarked = true;
			}
			if ( $bookmarked ) {
				$first_pass[] = self::token_fingerprint( $processor );
			}
		}

		if ( ! $bookmarked ) {
			return array( 'ok' => true );
		}

		if ( ! $processor->seek( 'fuzz-seek' ) ) {
			return array(
				'ok'      => false,
				'failure' => array(
					'name'    => 'seek-failed',
					'message' => 'seek() failed for a bookmark that set_bookmark() accepted.',
				),
			);
		}

		$second_pass   = array( self::token_fingerprint( $processor ) );
		$second_tokens = 1;
		while ( $second_tokens < count( $first_pass ) && $processor->next_token() ) {
			++$second_tokens;
			$second_pass[] = self::token_fingerprint( $processor );
		}

		if ( $first_pass !== $second_pass ) {
			$divergence = 0;
			$limit      = min( count( $first_pass ), count( $second_pass ) );
			while ( $divergence < $limit && $first_pass[ $divergence ] === $second_pass[ $divergence ] ) {
				++$divergence;
			}
			return array(
				'ok'      => false,
				'failure' => array(
					'name'             => 'seek-token-stream-mismatch',
					'message'          => 'Re-scanning after seek() produced a different token stream.',
					'bookmarkIndex'    => $target,
					'divergenceOffset' => $divergence,
					'firstPassCount'   => count( $first_pass ),
					'secondPassCount'  => count( $second_pass ),
					'firstFingerprint' => $first_pass[ $divergence ] ?? null,
					'secondFingerprint' => $second_pass[ $divergence ] ?? null,
				),
			);
		}

		return array( 'ok' => true );
	}

	private static function token_fingerprint( \WP_HTML_Tag_Processor $processor ): string {
		$parts = array(
			(string) $processor->get_token_type(),
			(string) $processor->get_token_name(),
			$processor->is_tag_closer() ? '/' : '',
			(string) $processor->get_modifiable_text(),
		);

		if ( '#tag' === $processor->get_token_type() && ! $processor->is_tag_closer() ) {
			$names = $processor->get_attribute_names_with_prefix( '' );
			if ( is_array( $names ) ) {
				foreach ( $names as $name ) {
					$value   = $processor->get_attribute( $name );
					$parts[] = $name . '=' . ( true === $value ? '(true)' : (string) $value );
				}
			}
		}

		return sha1( implode( "\x1f", $parts ) );
	}

	/**
	 * Tags whose text set_modifiable_text() can replace.
	 */
	const MODIFIABLE_TEXT_TAGS = array( 'IFRAME', 'NOEMBED', 'NOFRAMES', 'SCRIPT', 'STYLE', 'TEXTAREA', 'TITLE', 'XMP' );

	/**
	 * Replacement texts for set_modifiable_text(). Each one contains syntax
	 * that could end or restructure some token if written unescaped. None
	 * starts with a newline, which PRE, LISTING and TEXTAREA would drop on
	 * re-read, and none is empty, which would remove a text node.
	 */
	const MODIFIABLE_TEXT_PAYLOADS = array(
		'x',
		'a</b>c',
		'&amp;<',
		'--><b>',
		'a-',
		'--!',
		'<!--',
		']]>',
		'?',
		"a\nb",
		'"\'',
		'<!-- <script>',
		'</script><b>',
		'</style><b>',
		'</textarea><b>',
		'</title><b>',
		'</xmp><b>',
		'</iframe><b>',
		'</noembed><b>',
		'</noframes><b>',
		'<script>',
		'-',
		'>',
	);

	/**
	 * Verifies that a set_modifiable_text() call which reports success
	 * changes only the text of the token it was called on.
	 *
	 * A seed-chosen token among those that can hold modifiable text receives
	 * a seed-chosen replacement. When the call returns true, a re-scan of
	 * get_updated_html() must produce the same number of tokens, the same
	 * fingerprint for every other token, the same type and name for the
	 * target, and, except for SCRIPT and STYLE, whose replacement may be
	 * escaped, the replacement as the target's modifiable text.
	 */
	private static function check_modifiable_text_mutation( string $html, int $max_tokens ): array {
		$scan       = new \WP_HTML_Tag_Processor( $html );
		$before     = array();
		$candidates = array();
		while ( $scan->next_token() ) {
			if ( count( $before ) >= $max_tokens ) {
				return array( 'ok' => true );
			}
			$index    = count( $before );
			$before[] = self::token_fingerprint( $scan );
			switch ( $scan->get_token_type() ) {
				case '#text':
				case '#comment':
				case '#processing-instruction':
					$candidates[] = $index;
					break;
				case '#tag':
					if ( in_array( $scan->get_tag(), self::MODIFIABLE_TEXT_TAGS, true ) ) {
						$candidates[] = $index;
					}
					break;
			}
		}

		if ( empty( $candidates ) ) {
			return array( 'ok' => true );
		}

		$target   = $candidates[ crc32( 'modifiable-text-target:' . $html ) % count( $candidates ) ];
		$payloads = self::MODIFIABLE_TEXT_PAYLOADS;

		$processor = new \WP_HTML_Tag_Processor( $html );
		for ( $i = 0; $i <= $target; $i++ ) {
			$processor->next_token();
		}
		$type   = $processor->get_token_type();
		$name   = $processor->get_token_name();
		$closer = $processor->is_tag_closer();
		if ( '#tag' === $type ) {
			$payloads[] = 'a</' . strtolower( (string) $name ) . '>b';
		}
		$payload = $payloads[ crc32( 'modifiable-text-payload:' . $html ) % count( $payloads ) ];

		if ( ! $processor->set_modifiable_text( $payload ) ) {
			return array( 'ok' => true );
		}

		$updated = $processor->get_updated_html();
		$details = array(
			'tokenIndex'  => $target,
			'tokenType'   => $type,
			'tokenName'   => $name,
			'tokenCloser' => $closer,
			'payload'     => $payload,
		);

		$rescan = new \WP_HTML_Tag_Processor( $updated );
		$after  = array();
		$read   = null;
		while ( count( $after ) <= count( $before ) && $rescan->next_token() ) {
			if ( count( $after ) === $target ) {
				$read = array(
					'type'   => $rescan->get_token_type(),
					'name'   => $rescan->get_token_name(),
					'closer' => $rescan->is_tag_closer(),
					'text'   => $rescan->get_modifiable_text(),
				);
			}
			$after[] = self::token_fingerprint( $rescan );
		}

		if ( count( $after ) !== count( $before ) ) {
			return array(
				'ok'      => false,
				'failure' => array_merge(
					array(
						'name'        => 'modifiable-text-token-count-changed',
						'message'     => 'set_modifiable_text() reported success, but the updated HTML has a different number of tokens.',
						'tokensBefore' => count( $before ),
						'tokensAfter'  => count( $after ),
					),
					$details
				),
			);
		}

		foreach ( $before as $index => $fingerprint ) {
			if ( $index !== $target && $after[ $index ] !== $fingerprint ) {
				return array(
					'ok'      => false,
					'failure' => array_merge(
						array(
							'name'         => 'modifiable-text-other-token-changed',
							'message'      => 'set_modifiable_text() reported success, but a token other than the target changed.',
							'changedIndex' => $index,
						),
						$details
					),
				);
			}
		}

		if ( null === $read || $read['type'] !== $type || $read['name'] !== $name || $read['closer'] !== $closer ) {
			return array(
				'ok'      => false,
				'failure' => array_merge(
					array(
						'name'    => 'modifiable-text-target-changed',
						'message' => 'set_modifiable_text() reported success, but the target token changed its type, name or closer flag.',
						'read'    => $read,
					),
					$details
				),
			);
		}

		if ( ! in_array( $name, array( 'SCRIPT', 'STYLE' ), true ) && $read['text'] !== $payload ) {
			return array(
				'ok'      => false,
				'failure' => array_merge(
					array(
						'name'     => 'modifiable-text-not-read-back',
						'message'  => 'set_modifiable_text() reported success, but get_modifiable_text() on the updated HTML returns different text.',
						'readText' => $read['text'],
					),
					$details
				),
			);
		}

		return array( 'ok' => true );
	}

	private static function check_simple_mutation( string $html, int $max_tokens ): array {
		$processor = new \WP_HTML_Tag_Processor( $html );
		if ( ! $processor->next_tag() ) {
			return array( 'ok' => true );
		}

		if ( ! $processor->set_attribute( 'data-fuzz', '1' ) ) {
			return array( 'ok' => true );
		}

		$updated = $processor->get_updated_html();
		$scan    = new \WP_HTML_Tag_Processor( $updated );
		$tokens  = 0;
		while ( $scan->next_token() ) {
			++$tokens;
			if ( $tokens > $max_tokens ) {
				return array(
					'ok'      => false,
					'failure' => array(
						'name'    => 'mutation-token-limit-exceeded',
						'message' => 'A simple set_attribute() mutation produced HTML that exceeded the token limit.',
					),
				);
			}
		}

		/*
		 * Select the verified tag the way the mutator selected it, with
		 * next_tag().
		 *
		 * A `</br>` in the source becomes a BR token that next_token() reports
		 * as a start tag (WP_HTML_Tag_Processor::is_tag_closer(), "Reports all
		 * BR tags as opening tags") and that next_tag() skips. Scanning with
		 * next_token() therefore treated that synthesized BR as the first tag
		 * and reported mutation-attribute-missing for every input beginning
		 * with `</br>`, while set_attribute() had correctly written the
		 * attribute onto the tag that follows it. The two selections must
		 * agree, and next_tag() is the one the mutator used.
		 */
		$verifier = new \WP_HTML_Tag_Processor( $updated );
		if ( ! $verifier->next_tag() ) {
			return array(
				'ok'      => false,
				'failure' => array(
					'name'    => 'mutation-removed-first-tag',
					'message' => 'A simple set_attribute() mutation removed the first tag from the updated HTML.',
				),
			);
		}

		if ( '1' !== $verifier->get_attribute( 'data-fuzz' ) ) {
			return array(
				'ok'      => false,
				'failure' => array(
					'name'    => 'mutation-attribute-missing',
					'message' => 'set_attribute() reported success, but the updated first tag does not contain data-fuzz="1".',
				),
			);
		}

		return array( 'ok' => true );
	}
}
