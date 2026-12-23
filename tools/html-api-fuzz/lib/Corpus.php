<?php
namespace HtmlApiFuzz;

/**
 * Seed corpus drawn from the Web Platform Tests tree-construction cases that
 * WordPress tracks. These inputs encode decades of parser edge cases;
 * mutating them explores neighborhoods that the structural generator's
 * grammar never reaches.
 */
class Corpus {
	/**
	 * Markup that opens each fragment context element.
	 *
	 * `create_fragment()` supports only `<body>`, so a case written for another
	 * context runs behind the tags that put the parser inside that element.
	 * Contexts that are absent here open with their own start tag.
	 */
	private const CONTEXT_PREFIXES = array(
		'html'     => '',
		'thead'    => '<table><thead>',
		'tbody'    => '<table><tbody>',
		'tfoot'    => '<table><tfoot>',
		'tr'       => '<table><tbody><tr>',
		'td'       => '<table><tbody><tr><td>',
		'th'       => '<table><tbody><tr><th>',
		'caption'  => '<table><caption>',
		'colgroup' => '<table><colgroup>',
	);

	/** Contexts that exist only in a full document. */
	private const DOCUMENT_CONTEXTS = array( 'html', 'head', 'frameset' );

	private static $entries = null;

	public static function default_directory(): string {
		return repo_root() . '/tests/phpunit/data/web-platform-tests/html_syntax_parsing_resources';
	}

	/**
	 * Returns every case from every .dat file, sorted deterministically.
	 * Cached per process.
	 *
	 * @throws \RuntimeException When the directory has no cases.
	 *
	 * @return array<int, array{file: string, line: int, data: string, context: string|null}>
	 */
	public static function entries( ?string $directory = null ): array {
		if ( null === $directory && null !== self::$entries ) {
			return self::$entries;
		}

		$dir     = $directory ?? self::default_directory();
		$entries = array();
		$files   = is_dir( $dir ) ? glob( $dir . '/*.dat' ) : false;
		$files   = false === $files ? array() : $files;
		sort( $files );
		foreach ( $files as $file ) {
			foreach ( self::parse_dat_cases( $file ) as $case ) {
				$entries[] = array( 'file' => basename( $file ) ) + $case;
			}
		}

		if ( array() === $entries ) {
			throw new \RuntimeException( "No tree-construction cases found in {$dir}. Use --corpus-mutate-percent 0 to run without the corpus." );
		}

		if ( null === $directory ) {
			self::$entries = $entries;
		}
		return $entries;
	}

	/**
	 * Returns the mode a case was written for.
	 */
	public static function mode_for_context( ?string $context ): string {
		return null === $context || in_array( $context, self::DOCUMENT_CONTEXTS, true )
			? Generator::MODE_FULL_DOCUMENT
			: Generator::MODE_FRAGMENT_BODY;
	}

	/**
	 * Returns the markup that opens a case's context element.
	 */
	public static function prefix_for_context( ?string $context ): string {
		if ( null === $context || 'body' === $context ) {
			return '';
		}

		if ( isset( self::CONTEXT_PREFIXES[ $context ] ) ) {
			return self::CONTEXT_PREFIXES[ $context ];
		}

		// "svg path" and "math mi" name an element inside a foreign root.
		$parts = explode( ' ', $context, 2 );
		if ( 2 === count( $parts ) ) {
			return $parts[0] === $parts[1] ? "<{$parts[0]}>" : "<{$parts[0]}><{$parts[1]}>";
		}

		return "<{$context}>";
	}

	/**
	 * Parses one .dat file the way Tests_HtmlApi_WebPlatformTests does.
	 *
	 * Every line that starts with `#` names a section. The data is the lines
	 * of the `#data` section without the final newline. Scripting-enabled
	 * cases are included because the oracles, not the file, supply the tree.
	 */
	private static function parse_dat_cases( string $file ): array {
		$lines = file( $file );
		if ( false === $lines ) {
			throw new \RuntimeException( "Could not read {$file}." );
		}

		$cases   = array();
		$case    = null;
		$section = null;
		foreach ( $lines as $index => $line ) {
			if ( '#' === $line[0] ) {
				if ( "#data\n" === $line ) {
					if ( null !== $case ) {
						$cases[] = $case;
					}
					$case = array(
						'line'    => $index + 1,
						'data'    => '',
						'context' => null,
					);
				}
				$section = trim( substr( $line, 1 ) );
				continue;
			}

			if ( null === $case ) {
				continue;
			}
			if ( 'data' === $section ) {
				$case['data'] .= $line;
			} elseif ( 'document-fragment' === $section ) {
				$case['context'] = trim( $line );
			}
		}
		if ( null !== $case ) {
			$cases[] = $case;
		}

		foreach ( $cases as &$case ) {
			$case['data'] = substr( $case['data'], 0, -1 );
		}
		return $cases;
	}
}
