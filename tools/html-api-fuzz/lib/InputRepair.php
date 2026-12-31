<?php
namespace HtmlApiFuzz;

/**
 * Makes an input parseable when WordPress stops before the end of it.
 *
 * The oracle comparison needs a complete WordPress tree, so one unsupported
 * token, or an incomplete token at the end, excludes the whole input from it.
 */
class InputRepair {
	const DEFAULT_PERCENT = 85;
	const MAX_REMOVALS    = 12;
	const INCOMPLETE      = 'Incomplete token at the end of the input.';

	/**
	 * Removes the tokens WordPress stops at, or cuts the input before one.
	 *
	 * The seed selects the strategy. `$percent` is the share of seeds that are
	 * eligible for repair; the others keep their input.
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
		while ( null !== ( $stop = self::first_stop( $repaired, $mode, $fragment_context ) ) ) {
			list( $at, $length, $reason ) = $stop;
			$repair['reasons'][ $reason ] = true;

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

	/**
	 * Finds where WordPress stops before the end of the input.
	 *
	 * @return array{int, int, string}|null Byte offset, bytes to remove and reason.
	 */
	private static function first_stop( string $input, string $mode, string $fragment_context ): ?array {
		$processor = Generator::MODE_FULL_DOCUMENT === $mode
			? \WP_HTML_Processor::create_full_parser( $input )
			: \WP_HTML_Processor::create_fragment( $input, '<' . $fragment_context . '>' );
		if ( null === $processor ) {
			return null;
		}

		while ( $processor->next_token() ) {
			continue;
		}

		if ( \WP_HTML_Processor::ERROR_UNSUPPORTED === $processor->get_last_error() ) {
			$unsupported = $processor->get_unsupported_exception();
			return array( $unsupported->token_at, strlen( $unsupported->token ), $unsupported->getMessage() );
		}

		if ( $processor->paused_at_incomplete_token() ) {
			// The public API does not report the offset of an incomplete token.
			$at = ( new \ReflectionProperty( \WP_HTML_Tag_Processor::class, 'bytes_already_parsed' ) )->getValue( $processor );
			// Removing only "<" turns the token into text, so the rest is parsed as markup.
			return array( $at, '<' === ( $input[ $at ] ?? '' ) ? 1 : 0, self::INCOMPLETE );
		}

		return null;
	}
}
