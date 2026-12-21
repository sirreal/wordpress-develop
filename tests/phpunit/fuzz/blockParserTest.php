<?php
/**
 * @package WordPress
 * @subpackage Tests
 */

/**
 * @group blocks
 */
class Tests_Fuzz_Block_Parser extends WP_Fuzz_TestCase {
	protected function generate_case(): array {
		$document = '';
		$blocks   = array();
		$count    = $this->pick( array( 1, 2, 3 ) );
		for ( $i = 0; $i <= $count; ++$i ) {
			$html = $this->pick( array( '', "\n\n", '<p>Hi</p>' ) );
			if ( '' !== $html ) {
				$document .= $html;
				$blocks[]  = array(
					'blockName'    => null,
					'attrs'        => array(),
					'innerBlocks'  => array(),
					'innerHTML'    => $html,
					'innerContent' => array( $html ),
				);
			}
			if ( $i < $count ) {
				list( $markup, $blocks[] ) = $this->make_block( 2 );
				$document                 .= $markup;
			}
		}

		return array( $document, $blocks );
	}

	/**
	 * @param int $depth Remaining levels of nested blocks.
	 * @return array{0: string, 1: array} Block markup and the expected parsed block.
	 */
	private function make_block( int $depth ): array {
		$name  = $this->pick( array( 'group', 'example/card', 'example/row' ) );
		$attrs = $this->pick(
			array(
				array(),
				array( 'title' => '東京' ),
				array(
					'levels' => array( 1, 2 ),
					'open'   => false,
				),
			)
		);
		$block = array(
			'blockName'    => 'group' === $name ? 'core/group' : $name,
			'attrs'        => $attrs,
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		);

		$open = "<!-- wp:$name ";
		if ( $attrs ) {
			$open .= json_encode( $attrs, JSON_THROW_ON_ERROR ) . ' ';
		}
		if ( $this->pick( array( true, false, false ) ) ) {
			return array( $open . '/-->', $block );
		}

		$markup = $open . '-->';
		$count  = $depth > 0 ? $this->pick( array( 0, 1, 2 ) ) : 0;
		for ( $i = 0; $i <= $count; ++$i ) {
			$html = $this->pick( array( '', "\n", '<p>Hello</p>', 'café', '0' ) );
			if ( '' !== $html ) {
				$markup                 .= $html;
				$block['innerHTML']     .= $html;
				$block['innerContent'][] = $html;
			}

			if ( $i < $count ) {
				list( $child, $block['innerBlocks'][] ) = $this->make_block( $depth - 1 );
				$block['innerContent'][]                = null;
				$markup                                .= $child;
			}
		}

		return array( $markup . "<!-- /wp:$name -->", $block );
	}

	protected function evaluate( string $input ): array {
		return ( new WP_Block_Parser() )->parse( $input );
	}
}
