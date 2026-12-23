<?php
namespace HtmlApiFuzz;

/**
 * Makes an input parseable when it contains tokens WordPress does not support.
 *
 * The oracle comparison needs a complete WordPress tree, so one unsupported
 * token excludes the whole input from it.
 */
class InputRepair {
	const DEFAULT_PERCENT = 85;
	const MAX_REMOVALS    = 12;

	/**
	 * Removes unsupported tokens, or cuts the input before one.
	 *
	 * The seed selects the strategy. `$percent` is the share of seeds that are
	 * eligible for repair; the others keep their unsupported markup.
	 *
	 * @return array{input: string, repair: array{strategy: string, status: string, removed: int, cut: bool, originalLength: int, reasons: string[]}}
	 */
	public static function repair( string $input, int $seed, string $mode, string $fragment_context = 'body', int $percent = self::DEFAULT_PERCENT ): array {
		$rng    = new Prng( 'repair:' . $seed );
		$repair = array(
			'strategy'       => 'none',
			'status'         => 'not-selected',
			'removed'        => 0,
			'cut'            => false,
			'originalLength' => strlen( $input ),
			'reasons'        => array(),
		);
		if ( ! $rng->chance( $percent ) ) {
			return array( 'input' => $input, 'repair' => $repair );
		}

		HtmlApiBootstrap::load();
		$repair['strategy'] = $rng->chance( 70 ) ? 'remove' : 'cut';
		$repair['status']   = 'not-needed';

		$removals = 'remove' === $repair['strategy'] ? self::MAX_REMOVALS : 0;
		$repaired = $input;
		while ( null !== ( $unsupported = self::first_unsupported_token( $repaired, $mode, $fragment_context ) ) ) {
			$repair['reasons'][ $unsupported->getMessage() ] = true;

			$at     = $unsupported->token_at;
			$length = strlen( $unsupported->token );
			if ( $repair['removed'] < $removals && $length > 0 ) {
				$repaired = substr( $repaired, 0, $at ) . substr( $repaired, $at + $length );
				++$repair['removed'];
				continue;
			}

			if ( $at >= strlen( $repaired ) ) {
				// Nothing remains to remove: the end of the input is unsupported.
				$repair['status']  = 'unrepairable';
				$repair['removed'] = 0;
				$repair['cut']     = false;
				$repair['reasons'] = array_keys( $repair['reasons'] );
				return array( 'input' => $input, 'repair' => $repair );
			}
			$repaired      = substr( $repaired, 0, $at );
			$repair['cut'] = true;
		}

		if ( $repaired !== $input ) {
			$repair['status'] = 'repaired';
		}
		$repair['reasons'] = array_keys( $repair['reasons'] );
		return array( 'input' => $repaired, 'repair' => $repair );
	}

	private static function first_unsupported_token( string $input, string $mode, string $fragment_context ): ?\WP_HTML_Unsupported_Exception {
		$processor = Generator::MODE_FULL_DOCUMENT === $mode
			? \WP_HTML_Processor::create_full_parser( $input )
			: \WP_HTML_Processor::create_fragment( $input, '<' . $fragment_context . '>' );
		if ( null === $processor ) {
			return null;
		}

		while ( $processor->next_token() ) {
			continue;
		}

		return \WP_HTML_Processor::ERROR_UNSUPPORTED === $processor->get_last_error()
			? $processor->get_unsupported_exception()
			: null;
	}
}
