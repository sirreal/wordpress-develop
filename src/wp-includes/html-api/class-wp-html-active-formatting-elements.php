<?php
/**
 * HTML API: WP_HTML_Active_Formatting_Elements class
 *
 * @package WordPress
 * @subpackage HTML-API
 * @since 6.4.0
 */

/**
 * Core class used by the HTML processor during HTML parsing
 * for managing the stack of active formatting elements.
 *
 * This class is designed for internal use by the HTML processor.
 *
 * > Initially, the list of active formatting elements is empty.
 * > It is used to handle mis-nested formatting element tags.
 * >
 * > The list contains elements in the formatting category, and markers.
 * > The markers are inserted when entering applet, object, marquee,
 * > template, td, th, and caption elements, and are used to prevent
 * > formatting from "leaking" into applet, object, marquee, template,
 * > td, th, and caption elements.
 * >
 * > In addition, each element in the list of active formatting elements
 * > is associated with the token for which it was created, so that
 * > further elements can be created for that token if necessary.
 *
 * @since 6.4.0
 *
 * @access private
 * @ignore
 *
 * @see WP_HTML_Processor
 * @link https://html.spec.whatwg.org/#list-of-active-formatting-elements
 */
class WP_HTML_Active_Formatting_Elements {
	/**
	 * Holds the stack of active formatting element references.
	 *
	 * @since 6.4.0
	 *
	 * @var WP_HTML_Token[]
	 */
	private $stack = array();

	/**
	 * Equivalent entries since the last marker, in list order.
	 *
	 * @since 7.3.0
	 * @var array<string, WP_HTML_Token[]>|null
	 */
	private $equivalent_entries = null;

	/**
	 * Reports if a specific node is in the stack of active formatting elements.
	 *
	 * @since 6.4.0
	 *
	 * @param WP_HTML_Token $token Look for this node in the stack.
	 * @return bool Whether the referenced node is in the stack of active formatting elements.
	 */
	public function contains_node( WP_HTML_Token $token ) {
		return in_array( $token, $this->stack, true );
	}

	/**
	 * Returns how many nodes are currently in the stack of active formatting elements.
	 *
	 * @since 6.4.0
	 *
	 * @return int How many nodes are in the stack of active formatting elements.
	 */
	public function count() {
		return count( $this->stack );
	}

	/**
	 * Returns the node at the end of the stack of active formatting elements,
	 * if one exists. If the stack is empty, returns null.
	 *
	 * @since 6.4.0
	 *
	 * @return WP_HTML_Token|null Last node in the stack of active formatting elements, if one exists, otherwise null.
	 */
	public function current_node() {
		$current_node = end( $this->stack );

		return $current_node ? $current_node : null;
	}

	/**
	 * Inserts a "marker" at the end of the list of active formatting elements.
	 *
	 * > The markers are inserted when entering applet, object, marquee,
	 * > template, td, th, and caption elements, and are used to prevent
	 * > formatting from "leaking" into applet, object, marquee, template,
	 * > td, th, and caption elements.
	 *
	 * @link https://html.spec.whatwg.org/#concept-parser-marker
	 *
	 * @since 6.7.0
	 */
	public function insert_marker(): void {
		$this->stack[]            = new WP_HTML_Token( null, 'marker', false );
		$this->equivalent_entries = null;
	}

	/**
	 * Pushes a node onto the stack of active formatting elements.
	 *
	 * @since 6.4.0
	 *
	 * @link https://html.spec.whatwg.org/#push-onto-the-list-of-active-formatting-elements
	 *
	 * @param WP_HTML_Token $token Push this node onto the stack.
	 */
	public function push( WP_HTML_Token $token ) {
		// The Noah's Ark clause allows three equivalent entries after the last marker.
		if ( count( $this->stack ) < 3 ) {
			$this->stack[] = $token;
			return;
		}

		if ( null === $this->equivalent_entries ) {
			$this->equivalent_entries = array();
			foreach ( $this->walk_up() as $entry ) {
				if ( 'marker' === $entry->node_name ) {
					break;
				}
				$key                              = self::equivalence_key( $entry );
				$this->equivalent_entries[ $key ] = array_merge( array( $entry ), $this->equivalent_entries[ $key ] ?? array() );
			}
		}

		$key = self::equivalence_key( $token );
		if ( 3 === count( $this->equivalent_entries[ $key ] ?? array() ) ) {
			$earliest = array_shift( $this->equivalent_entries[ $key ] );
			array_splice( $this->stack, array_search( $earliest, $this->stack, true ), 1 );
		}

		$this->equivalent_entries[ $key ][] = $token;
		$this->stack[]                      = $token;
	}

	/**
	 * Compares parsed values independent of source order and attribute syntax.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_HTML_Token $token Formatting element.
	 * @return string Key for the three-entry limit.
	 */
	private static function equivalence_key( WP_HTML_Token $token ): string {
		$attributes = $token->get_attributes();
		foreach ( $attributes as $name => $value ) {
			if ( true === $value ) {
				$attributes[ $name ] = '';
			}
		}
		ksort( $attributes, SORT_STRING );

		return serialize( array( $token->namespace, $token->node_name, $attributes ) );
	}

	/**
	 * Removes a node from the stack of active formatting elements.
	 *
	 * @since 6.4.0
	 *
	 * @param WP_HTML_Token $token Remove this node from the stack, if it's there already.
	 * @return bool Whether the node was found and removed from the stack of active formatting elements.
	 */
	public function remove_node( WP_HTML_Token $token ) {
		if ( $token === $this->current_node() ) {
			array_pop( $this->stack );
		} else {
			$index = array_search( $token, $this->stack, true );
			if ( false === $index ) {
				return false;
			}
			array_splice( $this->stack, $index, 1 );
		}

		if ( count( $this->stack ) < 3 || 'marker' === $token->node_name ) {
			$this->equivalent_entries = null;
		} elseif ( null !== $this->equivalent_entries ) {
			$this->update_equivalent_entries( $token );
		}

		return true;
	}

	/**
	 * Removes or replaces one of at most three equivalent entries.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_HTML_Token      $old         Entry to remove.
	 * @param WP_HTML_Token|null $replacement Optional. Copy to put in its place.
	 */
	private function update_equivalent_entries( WP_HTML_Token $old, ?WP_HTML_Token $replacement = null ): void {
		$key   = self::equivalence_key( $old );
		$index = array_search( $old, $this->equivalent_entries[ $key ] ?? array(), true );
		if ( false === $index ) {
			// Entries before the last marker are outside the index.
			return;
		}

		if ( null === $replacement ) {
			array_splice( $this->equivalent_entries[ $key ], $index, 1 );
			if ( empty( $this->equivalent_entries[ $key ] ) ) {
				unset( $this->equivalent_entries[ $key ] );
			}
		} elseif ( self::equivalence_key( $replacement ) === $key ) {
			$this->equivalent_entries[ $key ][ $index ] = $replacement;
		} else {
			$this->equivalent_entries = null;
		}
	}

	/**
	 * Replaces an entry with the element reconstructed from its token.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_HTML_Token $old         Entry to replace.
	 * @param WP_HTML_Token $replacement Reconstructed element.
	 * @param int|null      $position    Optional. Known zero-based position in the list.
	 * @return bool Whether the list contained the entry.
	 */
	public function replace_node( WP_HTML_Token $old, WP_HTML_Token $replacement, ?int $position = null ): bool {
		$index = $position ?? array_search( $old, $this->stack, true );
		if ( false === $index || ( $this->stack[ $index ] ?? null ) !== $old ) {
			return false;
		}

		if ( null !== $this->equivalent_entries ) {
			$this->update_equivalent_entries( $old, $replacement );
		}
		$this->stack[ $index ] = $replacement;
		return true;
	}

	/**
	 * Inserts an element at the adoption agency algorithm's bookmark.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_HTML_Token $existing    Entry immediately before the bookmark.
	 * @param WP_HTML_Token $replacement Element to insert.
	 * @return bool Whether the list contained the bookmarked entry.
	 */
	public function insert_after( WP_HTML_Token $existing, WP_HTML_Token $replacement ): bool {
		$index = array_search( $existing, $this->stack, true );
		if ( false === $index ) {
			return false;
		}

		if ( count( $this->stack ) === $index + 1 ) {
			$this->stack[] = $replacement;
			if ( null !== $this->equivalent_entries ) {
				$this->equivalent_entries[ self::equivalence_key( $replacement ) ][] = $replacement;
			}
		} else {
			$this->equivalent_entries = null;
			array_splice( $this->stack, $index + 1, 0, array( $replacement ) );
		}
		return true;
	}

	/**
	 * Steps through the stack of active formatting elements, starting with the
	 * top element (added first) and walking downwards to the one added last.
	 *
	 * This generator function is designed to be used inside a "foreach" loop.
	 *
	 * Example:
	 *
	 *     $html = '<em><strong><a>We are here';
	 *     foreach ( $stack->walk_down() as $node ) {
	 *         echo "{$node->node_name} -> ";
	 *     }
	 *     > EM -> STRONG -> A ->
	 *
	 * To start with the most-recently added element and walk towards the top,
	 * see WP_HTML_Active_Formatting_Elements::walk_up().
	 *
	 * @since 6.4.0
	 */
	public function walk_down() {
		$count = count( $this->stack );

		for ( $i = 0; $i < $count; $i++ ) {
			yield $this->stack[ $i ];
		}
	}

	/**
	 * Steps through the stack of active formatting elements, starting with the
	 * bottom element (added last) and walking upwards to the one added first.
	 *
	 * This generator function is designed to be used inside a "foreach" loop.
	 *
	 * Example:
	 *
	 *     $html = '<em><strong><a>We are here';
	 *     foreach ( $stack->walk_up() as $node ) {
	 *         echo "{$node->node_name} -> ";
	 *     }
	 *     > A -> STRONG -> EM ->
	 *
	 * To start with the first added element and walk towards the bottom,
	 * see WP_HTML_Active_Formatting_Elements::walk_down().
	 *
	 * @since 6.4.0
	 */
	public function walk_up() {
		for ( $i = count( $this->stack ) - 1; $i >= 0; $i-- ) {
			yield $this->stack[ $i ];
		}
	}

	/**
	 * Clears the list of active formatting elements up to the last marker.
	 *
	 * > When the steps below require the UA to clear the list of active formatting elements up to
	 * > the last marker, the UA must perform the following steps:
	 * >
	 * > 1. Let entry be the last (most recently added) entry in the list of active
	 * >    formatting elements.
	 * > 2. Remove entry from the list of active formatting elements.
	 * > 3. If entry was a marker, then stop the algorithm at this point.
	 * >    The list has been cleared up to the last marker.
	 * > 4. Go to step 1.
	 *
	 * @link https://html.spec.whatwg.org/multipage/parsing.html#clear-the-list-of-active-formatting-elements-up-to-the-last-marker
	 *
	 * @since 6.7.0
	 */
	public function clear_up_to_last_marker(): void {
		$this->equivalent_entries = null;
		foreach ( $this->walk_up() as $item ) {
			array_pop( $this->stack );
			if ( 'marker' === $item->node_name ) {
				break;
			}
		}
	}
}
