<?php
/**
 * @package WordPress
 * @subpackage Tests
 */

/**
 * @group html-api
 */
class Tests_Fuzz_HTML_Processor extends WP_Fuzz_TestCase {
	protected function generate_case(): array {
		$events = array();
		$html   = $this->make_list( $events, 3 );

		return array( $html, $events );
	}

	/**
	 * Generates a list and records its tree before choosing which P and LI end tags to omit.
	 *
	 * @param array $events Ordered opening, text and closing events.
	 * @param int   $depth  List depth, starting at 3 in the BODY context.
	 */
	private function make_list( array &$events, int $depth ): string {
		$list     = $this->pick( array( 'ol', 'ul' ) );
		$html     = "<$list>";
		$events[] = array( $depth, strtoupper( $list ), array() );
		$count    = $this->pick( array( 1, 2, 3 ) );

		for ( $i = 0; $i < $count; ++$i ) {
			$title    = $this->pick( array( 'A & B', 'café', '"quoted"', '東京' ) );
			$text     = $this->pick( array( 'one', 'one < two', 'B & C', '🍎' ) );
			$tag      = $this->pick( array( 'span', 'strong', 'em', 'p' ) );
			$events[] = array( $depth + 1, 'LI', array( 'title' => $title ) );
			$events[] = array( $depth + 2, strtoupper( $tag ), array() );
			$events[] = array( $depth + 3, '#text', $text );
			$events[] = array( $depth + 1, '/' . strtoupper( $tag ) );

			$html .= '<li title="' . $this->encode( $title ) . '">';
			$html .= "<$tag>" . $this->encode( $text );
			if ( 'p' !== $tag || $this->pick( array( true, false ) ) ) {
				$html .= "</$tag>";
			}

			if ( $depth < 7 && $this->pick( array( true, false ) ) ) {
				$html .= $this->make_list( $events, $depth + 2 );
			}

			$events[] = array( $depth, '/LI' );
			$html    .= $this->pick( array( '</li>', '' ) );
		}

		$events[] = array( $depth - 1, '/' . strtoupper( $list ) );
		return $html . "</$list>";
	}

	private function encode( string $value ): string {
		return str_replace(
			array( '&amp;', '&lt;', '&quot;', '🍎' ),
			array(
				$this->pick( array( '&amp;', '&#38;', '&#x26;' ) ),
				$this->pick( array( '&lt;', '&#60;', '&#x3c;' ) ),
				$this->pick( array( '&quot;', '&#34;', '&#x22;' ) ),
				$this->pick( array( '🍎', '&#127822;', '&#x1f34e;' ) ),
			),
			htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' )
		);
	}

	protected function evaluate( string $input ): array {
		$parser = WP_HTML_Processor::create_fragment( $input );
		$events = array();
		while ( $parser->next_token() ) {
			if ( count( $events ) >= strlen( $input ) ) {
				throw new RuntimeException( 'Exceeded one event per input byte.' );
			}

			$depth = $parser->get_current_depth();
			if ( '#text' === $parser->get_token_type() ) {
				$events[] = array( $depth, '#text', $parser->get_modifiable_text() );
			} elseif ( $parser->is_tag_closer() ) {
				$events[] = array( $depth, '/' . $parser->get_tag() );
			} else {
				$attributes = array();
				foreach ( $parser->get_attribute_names_with_prefix( '' ) ?? array() as $name ) {
					$attributes[ $name ] = $parser->get_attribute( $name );
				}
				$events[] = array( $depth, $parser->get_tag(), $attributes );
			}
		}

		if ( null !== $parser->get_last_error() || $parser->paused_at_incomplete_token() ) {
			$cause = $parser->get_unsupported_exception();
			$error = $cause ? $cause->getMessage() : ( $parser->get_last_error() ?? 'Incomplete token' );
			throw new RuntimeException( 'Incomplete HTML traversal: ' . $error, 0, $cause );
		}

		return $events;
	}
}
