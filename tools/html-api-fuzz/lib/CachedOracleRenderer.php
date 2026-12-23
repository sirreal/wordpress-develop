<?php
namespace HtmlApiFuzz;

/**
 * Lexbor results for a fixed set of inputs, with the binary as a fallback.
 */
class CachedOracleRenderer extends OracleRenderer {
	private $oracle;
	private $results;

	public function __construct( OracleRenderer $oracle, array $results = array() ) {
		$this->oracle  = $oracle;
		$this->results = $results;
	}

	public function results(): array {
		return $this->results;
	}

	public function metadata(): array {
		return array( 'kind' => 'cached' );
	}

	public function unsupported_syntax( string $html ): ?string {
		return $this->oracle->unsupported_syntax( $html );
	}

	public function render( string $html, string $mode, array $limits = array(), string $fragment_context = 'body' ): array {
		$key = sha1( "{$mode}|{$fragment_context}|{$html}", true );
		if ( ! isset( $this->results[ $key ] ) ) {
			$result                = $this->oracle->render( $html, $mode, $limits, $fragment_context );
			$this->results[ $key ] = array_intersect_key( $result, array_flip( array( 'status', 'tree', 'failureClass', 'error', 'nodeCount' ) ) );
		}
		return $this->results[ $key ];
	}
}
