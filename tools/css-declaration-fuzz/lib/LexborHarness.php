<?php
namespace CssDeclarationFuzz;

/** Client for lexbor/harness, which reads CSS with Lexbor. */
class LexborHarness {
	private const TIMEOUT_SECONDS = 5;

	/** Lexbor token type names that differ from the CSS Syntax names. */
	private const TYPES = array(
		'left-parenthesis'     => '(-token',
		'right-parenthesis'    => ')-token',
		'left-square-bracket'  => '[-token',
		'right-square-bracket' => ']-token',
		'left-curly-bracket'   => '{-token',
		'right-curly-bracket'  => '}-token',
	);

	/** @var string|null */
	private static $path = null;
	/** @var resource|null */
	private static $process = null;
	/** @var array<int,resource> */
	private static $pipes = array();

	/** Selects a harness binary, resolved so that a later rebuild does not change it. */
	public static function use_path( string $path ): void {
		self::stop();
		self::$path = $path;
	}

	/** Gets the resolved harness path, or throws when it is not built. */
	public static function path(): string {
		if ( null === self::$path ) {
			$path = realpath( dirname( __DIR__ ) . '/lexbor/harness' );
			if ( false === $path ) {
				throw new \RuntimeException( 'The Lexbor harness is not built. Run: sh tools/css-declaration-fuzz/lexbor/build.sh' );
			}
			self::$path = $path;
		}
		if ( ! is_executable( self::$path ) ) {
			throw new \RuntimeException( 'The Lexbor harness is not executable: ' . self::$path );
		}
		return self::$path;
	}

	/** Gets the Lexbor commit the harness was built from. */
	public static function commit(): string {
		$commit = trim( (string) shell_exec( escapeshellarg( self::path() ) . ' --commit' ) );
		if ( 1 !== preg_match( '/^[0-9a-f]{40}$/', $commit ) ) {
			throw new \RuntimeException( 'The Lexbor harness did not report its commit: ' . self::path() );
		}
		return $commit;
	}

	/**
	 * Tokenizes CSS.
	 *
	 * @return array<int,array{type:string,start:int,length:int,value:string|null,number:float|null,isFloat:bool|null,haveSign:bool|null}>|null
	 *         Null when the harness exited or timed out on this input.
	 */
	public static function tokenize( string $css ): ?array {
		$response = self::request( 'T', $css );
		if ( null === $response ) {
			return null;
		}

		$tokens = array();
		foreach ( explode( "\n", $response ) as $line ) {
			if ( '' === $line ) {
				continue;
			}
			$fields = explode( "\t", $line );
			$type   = self::TYPES[ $fields[0] ] ?? $fields[0] . '-token';
			$value  = null;
			if ( 'delim-token' === $type ) {
				$value = mb_chr( (int) $fields[3], 'UTF-8' );
			} elseif ( in_array( $type, array( 'ident-token', 'function-token', 'at-keyword-token', 'hash-token', 'string-token', 'url-token', 'comment-token', 'dimension-token' ), true ) ) {
				$value = hex2bin( $fields[3] );
			}
			$tokens[] = array(
				'type'     => $type,
				'start'    => (int) $fields[1],
				'length'   => (int) $fields[2],
				'value'    => $value,
				'number'   => isset( $fields[4] ) ? (float) $fields[4] : null,
				'isFloat'  => isset( $fields[5] ) ? '1' === $fields[5] : null,
				'haveSign' => isset( $fields[6] ) ? '1' === $fields[6] : null,
			);
		}
		return $tokens;
	}

	/**
	 * Reads a declaration list.
	 *
	 * Text that is not a declaration has an empty name range.
	 *
	 * @return array<int,array{nameStart:int,nameEnd:int,valueStart:int,valueEnd:int,important:bool}>|null
	 *         Null when the harness exited or timed out on this input.
	 */
	public static function declarations( string $css ): ?array {
		$response = self::request( 'D', $css );
		if ( null === $response ) {
			return null;
		}

		$declarations = array();
		foreach ( explode( "\n", $response ) as $line ) {
			if ( '' === $line ) {
				continue;
			}
			$fields         = array_map( 'intval', explode( "\t", $line ) );
			$declarations[] = array(
				'nameStart'  => $fields[0],
				'nameEnd'    => $fields[1],
				'valueStart' => $fields[2],
				'valueEnd'   => $fields[3],
				'important'  => 1 === $fields[4],
			);
		}
		return $declarations;
	}

	/** Sends one request and gets its response, or null when the harness exited or timed out. */
	private static function request( string $kind, string $css ): ?string {
		self::start();
		$request = $kind . pack( 'V', strlen( $css ) ) . $css;
		if ( strlen( $request ) !== @fwrite( self::$pipes[0], $request ) ) {
			self::stop();
			return null;
		}

		$size     = self::read( 4 );
		$response = null === $size ? null : self::read( unpack( 'V', $size )[1] );
		if ( null === $response ) {
			self::stop();
		}
		return $response;
	}

	private static function start(): void {
		if ( null !== self::$process ) {
			return;
		}
		$process = proc_open(
			array( self::path() ),
			array(
				0 => array( 'pipe', 'r' ),
				1 => array( 'pipe', 'w' ),
				2 => array( 'file', '/dev/null', 'w' ),
			),
			$pipes
		);
		if ( ! is_resource( $process ) ) {
			throw new \RuntimeException( 'Could not start the Lexbor harness: ' . self::path() );
		}
		stream_set_blocking( $pipes[1], false );
		self::$process = $process;
		self::$pipes   = $pipes;
	}

	private static function stop(): void {
		if ( null === self::$process ) {
			return;
		}
		fclose( self::$pipes[0] );
		fclose( self::$pipes[1] );
		proc_terminate( self::$process, 9 );
		proc_close( self::$process );
		self::$process = null;
		self::$pipes   = array();
	}

	private static function read( int $length ): ?string {
		$bytes    = '';
		$deadline = microtime( true ) + self::TIMEOUT_SECONDS;
		while ( strlen( $bytes ) < $length ) {
			$chunk = fread( self::$pipes[1], $length - strlen( $bytes ) );
			if ( is_string( $chunk ) && '' !== $chunk ) {
				$bytes .= $chunk;
				continue;
			}
			if ( feof( self::$pipes[1] ) || microtime( true ) > $deadline ) {
				return null;
			}
			$read   = array( self::$pipes[1] );
			$write  = null;
			$except = null;
			stream_select( $read, $write, $except, 0, 200000 );
		}
		return $bytes;
	}
}
