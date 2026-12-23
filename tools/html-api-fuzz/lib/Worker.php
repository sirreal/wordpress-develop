<?php
namespace HtmlApiFuzz;

class Worker {
	public static function run( array $options ): array {
		$output_dir = option_string( $options, 'output-dir', getcwd() . DIRECTORY_SEPARATOR . 'html-api-fuzz-worker' );
		ensure_dir( $output_dir );

		$seed    = option_int( $options, 'seed', 1 );
		$profile = option_string( $options, 'profile', 'auto' );
		$mode    = option_string( $options, 'mode', 'auto' );
		$payload_policy_option = option_string( $options, 'payload-policy', null );
		$payload_policy        = $payload_policy_option ?? 'auto';
		$max_input_bytes_value = option_int( $options, 'max-input-bytes', 0 );
		$max_input_bytes       = $max_input_bytes_value > 0 ? $max_input_bytes_value : null;
		$fragment_context_option = option_string( $options, 'fragment-context', null );
		$fragment_context        = $fragment_context_option ?? 'body';
		self::validate_fragment_context_metadata( $fragment_context );
		$has_direct_input = null !== option_string( $options, 'input-base64', null ) || null !== option_string( $options, 'input-file', null );
		$context_mode     = $has_direct_input ? option_string( $options, 'mode', Generator::MODE_FRAGMENT_BODY ) : $mode;
		self::validate_fragment_context_mode_metadata( $fragment_context, $context_mode );
		$generator_parameters  = null;
		$input_source          = 'generated';
		$git_metadata          = null === option_string( $options, 'git-metadata-base64', null )
			? git_metadata( 100 )
			: git_metadata_from_base64( option_string( $options, 'git-metadata-base64' ) );

		if ( null !== option_string( $options, 'input-base64', null ) ) {
			$input = base64_decode( option_string( $options, 'input-base64' ), true );
			if ( false === $input ) {
				throw new \InvalidArgumentException( 'Invalid --input-base64.' );
			}
			$profile = option_string( $options, 'profile', 'replay' );
			$mode    = option_string( $options, 'mode', Generator::MODE_FRAGMENT_BODY );
			$payload_policy = $payload_policy_option;
			$input_source   = 'input-base64';
			self::validate_profile_metadata( $profile );
			self::validate_mode_metadata( $mode );
			self::validate_payload_policy_metadata( $payload_policy );
		} elseif ( null !== option_string( $options, 'input-file', null ) ) {
			$input = file_get_contents( option_string( $options, 'input-file' ) );
			if ( false === $input ) {
				throw new \InvalidArgumentException( 'Could not read --input-file.' );
			}
			$profile = option_string( $options, 'profile', 'replay' );
			$mode    = option_string( $options, 'mode', Generator::MODE_FRAGMENT_BODY );
			$payload_policy = $payload_policy_option;
			$input_source   = 'input-file';
			self::validate_profile_metadata( $profile );
			self::validate_mode_metadata( $mode );
			self::validate_payload_policy_metadata( $payload_policy );
		} elseif ( self::seed_selects_corpus_stage( $seed, option_int( $options, 'corpus-mutate-percent', 20 ) ) ) {
			$corpus               = self::corpus_mutated_input( $seed, $mode, $max_input_bytes );
			$input                = $corpus['input'];
			$profile              = 'corpus-mutated';
			$mode                 = $corpus['mode'];
			$payload_policy       = null;
			$fragment_context     = $fragment_context_option ?? 'body';
			$generator_parameters = $corpus['parameters'];
			$input_source         = 'corpus-mutated';
		} else {
			$generated            = Generator::generate( $seed, $profile ?? 'auto', $mode ?? 'auto', $payload_policy ?? 'auto', $max_input_bytes, $fragment_context_option );
			$input                = $generated['input'];
			$profile              = $generated['profile'];
			$mode                 = $generated['mode'];
			$payload_policy       = $generated['payloadPolicy'];
			$fragment_context     = $generated['fragmentContext'];
			$generator_parameters = $generated['parameters'];
		}

		if ( in_array( $input_source, array( 'generated', 'corpus-mutated' ), true ) ) {
			$repaired                           = InputRepair::repair( $input, $seed, $mode, $fragment_context, option_int( $options, 'repair-percent', InputRepair::DEFAULT_PERCENT ) );
			$input                              = $repaired['input'];
			$generator_parameters['repair']     = $repaired['repair'];
			$generator_parameters['byteLength'] = strlen( $input );
		}

		$limits = array(
			'maxTokens' => option_int( $options, 'max-tokens', 2000 ),
			'maxNodes'  => option_int( $options, 'max-nodes', 3000 ),
		);
		$fail_unsupported     = option_bool( $options, 'fail-unsupported', false );
		$force_primary_oracle = option_bool( $options, 'force-primary-oracle', false );
		$oracle_renderer       = OracleRenderer::from_options( $options );
		$oracle_metadata       = $oracle_renderer->metadata();
		$replay_oracle_metadata = $oracle_renderer->replay_metadata();

		$replay_path = $output_dir . DIRECTORY_SEPARATOR . 'replay.json';
		$result_path = $output_dir . DIRECTORY_SEPARATOR . 'result.json';
		$input_path  = $output_dir . DIRECTORY_SEPARATOR . 'input.bin';
		file_put_contents( $input_path, $input );

		$replay = self::base_replay( $seed, $profile, $mode, $payload_policy, $fragment_context, $generator_parameters, $input_source, $input, $output_dir, $limits, $fail_unsupported, $force_primary_oracle, $git_metadata, $replay_oracle_metadata, $oracle_renderer->replay_options() );
		write_json_file( $replay_path, $replay );

		$result = self::evaluate_input(
			$input,
			$seed,
			$profile,
			$mode,
			$payload_policy,
			$fragment_context,
			$generator_parameters,
			$input_source,
			$limits,
			$fail_unsupported,
			$oracle_renderer,
			$force_primary_oracle,
			// A direct input without a seed has no edit sequences of its own.
			! $has_direct_input || null !== option_string( $options, 'seed', null )
		);
		$result['paths'] = array(
			'outputDir'  => $output_dir,
			'inputPath'  => $input_path,
			'replayPath' => $replay_path,
			'resultPath' => $result_path,
		);
		$result['wordpress'] = self::compact_parse_result( $result['wordpress'], $output_dir, 'wordpress-tree.txt' );
		$result['dom']       = self::compact_parse_result( $result['dom'], $output_dir, 'dom-tree.txt' );
		$signature           = $result['signature'] ?? null;

		$replay['result']    = array(
			'ok'           => $result['ok'],
			'status'       => $result['status'],
			'failureClass' => $result['failureClass'] ?? null,
			'signature'    => $signature,
			'oracleFinding' => $result['oracleFinding'] ?? null,
			'oracle'       => OracleRenderer::replay_safe_metadata( is_array( $result['oracle'] ?? null ) ? $result['oracle'] : $oracle_metadata ),
			'resultPath'   => $result_path,
		);
		$replay['signature'] = $signature;
		$replay['oracleFinding'] = $result['oracleFinding'] ?? null;
		write_json_file( $replay_path, $replay );
		write_json_file( $result_path, $result );

		return $result;
	}

	public static function evaluate_input( string $input, int $seed, string $profile, string $mode, ?string $payload_policy, string $fragment_context, ?array $generator_parameters, string $input_source, array $limits, bool $fail_unsupported, OracleRenderer $oracle_renderer, bool $force_primary_oracle = false, bool $check_edits = true ): array {
		$oracle_metadata = $oracle_renderer->metadata();
		$tag_result      = TagInvariants::check( $input, $limits, $mode, $fragment_context );
		$wp_result       = TreeRenderer::render_wordpress( $input, $mode, $limits, $fragment_context );
		$dom_result = array( 'status' => TreeRenderer::STATUS_ERROR, 'error' => 'Not run.', 'oracle' => $oracle_metadata );

		$result = array(
			'schemaVersion' => 1,
			'kind'          => 'html-api-fuzz-worker-result',
			'createdAt'     => gmdate( 'c' ),
			'ok'            => true,
			'status'        => 'passed',
			'seed'          => $seed,
			'profile'       => $profile,
			'mode'          => $mode,
			'payloadPolicy' => $payload_policy,
			'fragmentContext' => $fragment_context,
			'generator'     => $generator_parameters,
			'inputSource'   => $input_source,
			'inputSha1'     => sha1( $input ),
			'inputLength'   => strlen( $input ),
			'inputPreview'  => preview_bytes( $input ),
			'oracle'        => $oracle_metadata,
			'tagProcessor'  => $tag_result,
			'wordpress'     => $wp_result,
			'dom'           => $dom_result,
			'comparison'    => null,
			'oracleExecuted'=> false,
		);

		$comparable = true === ( $tag_result['ok'] ?? false ) && TreeRenderer::STATUS_OK === ( $wp_result['status'] ?? null );

		if ( ! $tag_result['ok'] ) {
			$result['ok']           = false;
			$result['failureClass'] = self::tag_invariant_failure_class( $tag_result );
			$result['status']       = 'resource-limit' === $result['failureClass'] ? 'resource-limit' : 'failed';
		} elseif ( TreeRenderer::STATUS_UNSUPPORTED === $wp_result['status'] ) {
			$result['status']       = 'unsupported';
			$result['failureClass'] = 'unsupported';
			if ( $fail_unsupported ) {
				$result['ok'] = false;
			}
		} elseif ( TreeRenderer::STATUS_ERROR === $wp_result['status'] ) {
			$wp_failure_class       = $wp_result['failureClass'] ?? 'wordpress-parse-error';
			$result['ok']           = false;
			$result['status']       = self::is_resource_limit_failure( $wp_failure_class ) ? 'resource-limit' : 'failed';
			$result['failureClass'] = self::is_resource_limit_failure( $wp_failure_class ) ? 'resource-limit' : $wp_failure_class;
		}

		if ( $comparable || $force_primary_oracle ) {
			try {
				$unsupported_syntax = $oracle_renderer->unsupported_syntax( $input );
				if ( null === $unsupported_syntax ) {
					$result['oracleExecuted'] = true;
					$dom_result = $oracle_renderer->render( $input, $mode, $limits, $fragment_context );
				} else {
					$dom_result = array(
						'status'       => TreeRenderer::STATUS_UNSUPPORTED,
						'error'        => $unsupported_syntax,
						'failureClass' => 'oracle-unsupported',
						'oracle'       => $oracle_metadata,
					);
				}
			} catch ( \Throwable $e ) {
				$dom_result = array(
					'status'       => TreeRenderer::STATUS_ERROR,
					'error'        => $e->getMessage(),
					'throwable'    => get_class( $e ),
					'failureClass' => 'oracle-renderer-error',
					'oracle'       => $oracle_metadata,
				);
			}
			$result['dom'] = $dom_result;
			if ( is_array( $dom_result['oracle'] ?? null ) ) {
				$result['oracle'] = $dom_result['oracle'];
			}

			if ( ! $comparable ) {
				$dom_failure_class = $dom_result['failureClass'] ?? null;
				if ( self::is_oracle_infrastructure_failure( $dom_failure_class ) ) {
					$result['ok']           = false;
					$result['status']       = 'failed';
					$result['failureClass'] = $dom_failure_class;
				}
			} elseif ( TreeRenderer::STATUS_ERROR === $dom_result['status'] ) {
				$dom_failure_class      = $dom_result['failureClass'] ?? 'oracle-renderer-error';
				$result['failureClass'] = self::is_resource_limit_failure( $dom_failure_class ) ? 'resource-limit' : $dom_failure_class;
				$result['status']       = self::is_resource_limit_failure( $dom_failure_class )
					? 'resource-limit'
					: ( 'oracle-parse-error' === $result['failureClass'] ? 'oracle-parse-error' : 'failed' );
				if ( 'oracle-parse-error' !== $result['failureClass'] ) {
					$result['ok'] = false;
				}
			} elseif ( TreeRenderer::STATUS_UNSUPPORTED === $dom_result['status'] ) {
				$result['status']       = 'oracle-unsupported';
				$result['failureClass'] = $dom_result['failureClass'] ?? 'oracle-unsupported';
			} else {
				$comparison = TreeRenderer::compare_trees( $wp_result['tree'], $dom_result['tree'] );
				$result['comparison'] = $comparison;
				if ( ! $comparison['ok'] ) {
					$result['ok']           = false;
					$result['status']       = 'failed';
					$result['failureClass'] = self::is_encoding_mismatch( $input, $comparison['firstDifference'] ?? array() )
						? 'encoding-mismatch'
						: 'tree-mismatch';
				}
			}
		}

		$normalize_result = $tag_result['normalize'] ?? array( 'ok' => true );
		$normalized_html  = $normalize_result['normalizedHtml'] ?? null;
		unset( $result['tagProcessor']['normalize']['normalizedHtml'] );

		$has_clean_baseline = true === ( $result['ok'] ?? false )
			&& in_array( $result['status'] ?? null, array( 'passed', 'oracle-tolerated' ), true )
			&& true === ( $result['comparison']['ok'] ?? false );

		if ( $has_clean_baseline ) {
			$mutation           = self::check_mutation_differential( $input, $mode, $limits, $wp_result['tree'] ?? null, $oracle_renderer, $fragment_context );
			$result['mutation'] = $mutation;
			if ( false === $mutation['ok'] ) {
				$result['ok']           = false;
				$result['status']       = 'failed';
				$result['failureClass'] = $mutation['failureClass'];
				$has_clean_baseline     = false;
			}
		}

		if ( $has_clean_baseline && is_string( $normalized_html ) ) {
			$preservation                     = self::check_normalize_tree_preservation( $normalized_html, $mode, $limits, $wp_result['tree'] ?? null, $fragment_context );
			$result['normalizePreservation'] = $preservation;
			if ( false === $preservation['ok'] ) {
				$result['ok']           = false;
				$result['status']       = 'failed';
				$result['failureClass'] = 'normalize-tree-changed';
				$has_clean_baseline     = false;
			}
		}

		if (
			false === ( $normalize_result['ok'] ?? true ) &&
			true === ( $result['ok'] ?? false ) &&
			in_array( $result['status'] ?? null, array( 'passed', 'oracle-tolerated' ), true )
		) {
			$result['ok']           = false;
			$result['status']       = 'failed';
			$result['failureClass'] = 'normalize-invariant-failed';
		}

		$oracle_finding = OracleFinding::from_result( $result );
		if ( null !== $oracle_finding ) {
			$result['oracleFinding'] = $oracle_finding;
		}

		if ( $check_edits && true === ( $result['ok'] ?? false ) ) {
			$edits                   = EditSequence::check( $input, $seed, $mode, $fragment_context );
			$result['editSequences'] = $edits;
			if ( false === $edits['ok'] ) {
				$result['ok']           = false;
				$result['status']       = 'failed';
				$result['failureClass'] = 'edit-sequence-failed';
			}
		}

		$signature = Signature::from_result( $result );
		if ( null !== $signature ) {
			$result['signature'] = $signature;
		}

		return $result;
	}

	private static function validate_payload_policy_metadata( ?string $payload_policy ): void {
		if ( null !== $payload_policy && ! in_array( $payload_policy, Generator::payload_policy_labels(), true ) ) {
			throw new \InvalidArgumentException( 'Unknown generator payload policy: ' . $payload_policy );
		}
	}

	private static function validate_profile_metadata( string $profile ): void {
		if ( ! in_array( $profile, array( 'replay', 'corpus-mutated' ), true ) && ! in_array( $profile, Generator::profiles(), true ) ) {
			throw new \InvalidArgumentException( 'Unknown generator profile: ' . $profile );
		}
	}

	/**
	 * Deterministically routes a share of seeds to the corpus-mutation stage.
	 * Uses a hash of the seed rather than a modulus so stride-partitioned
	 * lanes (which see arithmetic seed progressions) still sample evenly.
	 */
	private static function seed_selects_corpus_stage( int $seed, int $percent ): bool {
		if ( $percent <= 0 ) {
			return false;
		}
		$bucket = hexdec( substr( hash( 'sha256', 'corpus-stage:' . $seed ), 0, 8 ) ) % 100;
		return $bucket < min( 100, $percent );
	}

	/**
	 * Builds a deterministic mutated input from the web platform tests corpus.
	 */
	private static function corpus_mutated_input( int $seed, ?string $mode, ?int $max_input_bytes ): array {
		$entries = Corpus::entries();
		$rng     = new Prng( 'corpus:' . $seed );
		$index   = $rng->int( 0, count( $entries ) - 1 );
		$entry   = $entries[ $index ];
		$prefix  = Corpus::prefix_for_context( $entry['context'] );

		/*
		 * PHPUnit compares the trees of the original cases but does not check
		 * the edit, seek, and normalize invariants on them, and skips every
		 * context other than BODY.
		 */
		$mutation = $rng->chance( 5 )
			? array(
				'input'      => $entry['data'],
				'operations' => array(),
			)
			: Mutator::mutate( $entry['data'], $rng, $entries );

		$input     = $prefix . $mutation['input'];
		$truncated = false;
		if ( null !== $max_input_bytes && $max_input_bytes > 0 && strlen( $input ) > $max_input_bytes ) {
			$input     = substr( $input, 0, $max_input_bytes );
			$truncated = true;
		}

		$resolved_mode = $mode;
		if ( null === $mode || 'auto' === $mode ) {
			$resolved_mode = Corpus::mode_for_context( $entry['context'] );
			if ( $rng->chance( 15 ) ) {
				$resolved_mode = Generator::MODE_FULL_DOCUMENT === $resolved_mode ? Generator::MODE_FRAGMENT_BODY : Generator::MODE_FULL_DOCUMENT;
			}
		}

		return array(
			'input'      => $input,
			'mode'       => $resolved_mode,
			'parameters' => array(
				'seed'          => $seed,
				'stage'         => 'corpus-mutated',
				'corpusFile'    => $entry['file'],
				'corpusLine'    => $entry['line'],
				'corpusIndex'   => $index,
				'corpusContext' => $entry['context'],
				'operations'    => $mutation['operations'],
				'truncated'     => $truncated,
				'byteLength'    => strlen( $input ),
			),
		);
	}

	private static function validate_fragment_context_metadata( string $fragment_context ): void {
		if ( ! in_array( $fragment_context, Generator::fragment_contexts(), true ) ) {
			throw new \InvalidArgumentException( 'Unknown fragment context: ' . $fragment_context );
		}
	}

	private static function validate_fragment_context_mode_metadata( string $fragment_context, string $mode ): void {
		if ( 'body' !== $fragment_context && Generator::MODE_FRAGMENT_BODY !== $mode ) {
			throw new \InvalidArgumentException( 'Non-body fragment context requires explicit fragment-body mode.' );
		}
	}

	private static function validate_mode_metadata( string $mode ): void {
		if ( ! in_array( $mode, Generator::modes(), true ) ) {
			throw new \InvalidArgumentException( 'Unknown generator mode: ' . $mode );
		}
	}

	private static function base_replay( int $seed, string $profile, string $mode, ?string $payload_policy, string $fragment_context, ?array $generator_parameters, string $input_source, string $input, string $output_dir, array $limits, bool $fail_unsupported, bool $force_primary_oracle, array $git_metadata, array $oracle_metadata, array $oracle_options ): array {
		return array(
			'schemaVersion' => 1,
			'kind'          => 'html-api-fuzz-replay',
			'createdAt'     => gmdate( 'c' ),
			'repoRoot'      => repo_root(),
			'repoCommit'    => $git_metadata['commit'] ?? '',
			'repoDirty'     => $git_metadata['dirty'] ?? null,
			'phpVersion'    => PHP_VERSION,
			'seed'          => $seed,
			'profile'       => $profile,
			'mode'          => $mode,
			'payloadPolicy' => $payload_policy,
			'fragmentContext' => $fragment_context,
			'generator'     => $generator_parameters,
			'inputSource'   => $input_source,
			'inputBase64'   => base64_encode( $input ),
			'inputSha1'     => sha1( $input ),
			'inputLength'   => strlen( $input ),
			'inputPreview'  => preview_bytes( $input ),
			'limits'        => $limits,
			'oracle'        => $oracle_metadata,
			'options'       => array(
				'failUnsupported' => $fail_unsupported,
				'forcePrimaryOracle' => $force_primary_oracle,
				'domOracle'       => $oracle_options['domOracle'] ?? OracleRenderer::KIND_LEXBOR_SOURCE,
				'lexborOracleBin' => $oracle_options['lexborOracleBin'] ?? null,
				'html5everOracleBin' => $oracle_options['html5everOracleBin'] ?? null,
				'chromeOracleScript' => $oracle_options['chromeOracleScript'] ?? null,
				'chromeExecutable'   => $oracle_options['chromeExecutable'] ?? null,
				'nodeBin'                => $oracle_options['nodeBin'] ?? null,
				'oracleTimeoutMs' => $oracle_options['oracleTimeoutMs'] ?? null,
			),
			'command'       => array(
				'program' => PHP_BINARY,
				'args'    => array(
					'tools/html-api-fuzz/replay.php',
					'--replay',
					$output_dir . DIRECTORY_SEPARATOR . 'replay.json',
				),
				'cwd'     => repo_root(),
			),
		);
	}

	/**
	 * Differential check of a simple mutation: set data-fuzz="1" on the first
	 * tag, then verify the mutated document still parses identically in
	 * WordPress and the selected oracle, and that the WordPress tree changed by
	 * exactly that one attribute line.
	 *
	 * Runs only on a clean baseline so a failure is attributable to the
	 * mutation machinery rather than to a pre-existing divergence.
	 */
	private static function check_mutation_differential( string $input, string $mode, array $limits, ?string $original_tree, OracleRenderer $oracle_renderer, string $fragment_context = 'body' ): array {
		if ( ! is_string( $original_tree ) ) {
			return array(
				'ok'     => true,
				'status' => 'skipped-no-baseline-tree',
			);
		}
		if ( false !== strpos( $input, 'data-fuzz' ) ) {
			return array(
				'ok'     => true,
				'status' => 'skipped-input-contains-marker',
			);
		}

		$processor = new \WP_HTML_Tag_Processor( $input );
		if ( ! $processor->next_tag() || ! $processor->set_attribute( 'data-fuzz', '1' ) ) {
			return array(
				'ok'     => true,
				'status' => 'skipped-no-mutable-tag',
			);
		}
		$updated = $processor->get_updated_html();

		$wp_updated = TreeRenderer::render_wordpress( $updated, $mode, $limits, $fragment_context );
		if ( TreeRenderer::STATUS_OK !== $wp_updated['status'] ) {
			return array(
				'ok'     => true,
				'status' => 'skipped-wordpress-' . $wp_updated['status'],
			);
		}
		$dom_updated = $oracle_renderer->render( $updated, $mode, $limits, $fragment_context );
		if ( TreeRenderer::STATUS_OK !== $dom_updated['status'] ) {
			return array(
				'ok'     => true,
				'status' => 'skipped-oracle-' . $dom_updated['status'],
			);
		}

		$comparison = TreeRenderer::compare_trees( $wp_updated['tree'], $dom_updated['tree'] );
		if ( ! $comparison['ok'] ) {
			return array(
				'ok'              => false,
				'status'          => 'failed',
				'failureClass'    => 'mutation-tree-mismatch',
				'message'         => 'The mutated document parses differently in WordPress and the selected oracle.',
				'firstDifference' => $comparison['firstDifference'] ?? array(),
			);
		}

		$marker        = 'data-fuzz="1"';
		$updated_lines = explode( "\n", $wp_updated['tree'] );
		$marker_lines  = array();
		foreach ( $updated_lines as $i => $line ) {
			if ( ltrim( $line, ' ' ) === $marker ) {
				$marker_lines[] = $i;
			}
		}

		if ( 0 === count( $marker_lines ) ) {
			/*
			 * Tree construction can legitimately drop the mutated element
			 * (for example <col> outside a table), taking the attribute with
			 * it. The mutation must then be a tree no-op.
			 */
			if ( $wp_updated['tree'] !== $original_tree ) {
				return array(
					'ok'              => false,
					'status'          => 'failed',
					'failureClass'    => 'mutation-delta-mismatch',
					'message'         => 'The attribute is missing from the re-parsed tree, yet the tree changed.',
					'firstDifference' => TreeRenderer::diff_trees( $wp_updated['tree'], $original_tree ),
				);
			}
			return array(
				'ok'     => true,
				'status' => 'passed-element-dropped',
			);
		}

		if ( count( $marker_lines ) > 1 ) {
			/*
			 * Active formatting element reconstruction clones attributes onto
			 * reconstructed elements, so a strict one-line delta does not
			 * apply. Correctness is still covered by the differential
			 * comparison of the mutated document above.
			 */
			return array(
				'ok'     => true,
				'status' => 'passed-differential-only',
			);
		}

		unset( $updated_lines[ $marker_lines[0] ] );
		$delta_tree = implode( "\n", $updated_lines );
		if ( $delta_tree !== $original_tree ) {
			return array(
				'ok'              => false,
				'status'          => 'failed',
				'failureClass'    => 'mutation-delta-mismatch',
				'message'         => 'The mutation changed the parsed tree beyond the added attribute.',
				'firstDifference' => TreeRenderer::diff_trees( $delta_tree, $original_tree ),
			);
		}

		return array(
			'ok'     => true,
			'status' => 'passed',
		);
	}

	/**
	 * Verifies that normalize() output parses to the same tree as its input:
	 * normalization may rewrite syntax but must not change document
	 * structure. Stricter than idempotence, which a consistently wrong
	 * serializer can satisfy.
	 */
	private static function check_normalize_tree_preservation( string $normalized_html, string $mode, array $limits, ?string $original_tree, string $fragment_context = 'body' ): array {
		if ( ! is_string( $original_tree ) ) {
			return array(
				'ok'     => true,
				'status' => 'skipped-no-baseline-tree',
			);
		}

		$rendered = TreeRenderer::render_wordpress( $normalized_html, $mode, $limits, $fragment_context );
		if ( TreeRenderer::STATUS_OK !== $rendered['status'] ) {
			return array(
				'ok'     => true,
				'status' => 'skipped-render-' . $rendered['status'],
			);
		}

		/*
		 * normalize() output must reparse to exactly the same canonical tree.
		 */
		$comparison = TreeRenderer::compare_trees( $original_tree, $rendered['tree'] );
		if ( ! $comparison['ok'] ) {
			return array(
				'ok'              => false,
				'status'          => 'failed',
				'failureClass'    => 'normalize-tree-changed',
				'message'         => 'Parsing normalize() output produced a different tree than the original input.',
				'firstDifference' => $comparison['firstDifference'] ?? array(),
			);
		}

		return array(
			'ok'     => true,
			'status' => 'passed',
		);
	}

	/**
	 * The wp_scrub_utf8() line comparison happens in
	 * TreeRenderer::first_difference(), where the full differing lines are
	 * available; the diff carries only truncated previews, which would
	 * misclassify long lines if scrubbed and compared here.
	 */
	private static function is_encoding_mismatch( string $input, array $diff ): bool {
		if ( function_exists( 'wp_is_valid_utf8' ) && wp_is_valid_utf8( $input ) ) {
			return false;
		}

		return true === ( $diff['linesMatchAfterWordPressUtf8Scrub'] ?? null );
	}

	private static function tag_invariant_failure_class( array $tag_result ): string {
		$failures = $tag_result['failures'] ?? array();
		if ( empty( $failures ) ) {
			return 'tag-invariant-failed';
		}

		$resource_limit_names = array( 'tag-token-limit-exceeded', 'mutation-token-limit-exceeded' );
		foreach ( $failures as $failure ) {
			if ( ! in_array( $failure['name'] ?? null, $resource_limit_names, true ) ) {
				return 'tag-invariant-failed';
			}
		}

		return 'resource-limit';
	}

	private static function is_resource_limit_failure( ?string $failure_class ): bool {
		return in_array( $failure_class, array( 'token-limit-exceeded', 'node-limit-exceeded' ), true );
	}

	private static function is_oracle_infrastructure_failure( ?string $failure_class ): bool {
		return in_array( $failure_class, array( 'oracle-renderer-error', 'oracle-unavailable' ), true );
	}

	private static function compact_parse_result( array $parse_result, string $output_dir, string $tree_filename ): array {
		if ( isset( $parse_result['tree'] ) ) {
			$tree_path = $output_dir . DIRECTORY_SEPARATOR . $tree_filename;
			file_put_contents( $tree_path, $parse_result['tree'] );
			$parse_result['treePath']    = $tree_path;
			$parse_result['treeSha1']    = sha1( $parse_result['tree'] );
			$parse_result['treePreview'] = preview_bytes( $parse_result['tree'], 400 );
			unset( $parse_result['tree'] );
		}
		return $parse_result;
	}
}
