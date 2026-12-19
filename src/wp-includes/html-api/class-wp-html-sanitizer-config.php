<?php
/**
 * HTML API: WP_HTML_Sanitizer_Config class
 *
 * @package WordPress
 * @subpackage HTML-API
 * @since 7.3.0
 */

/**
 * Validates a SanitizerConfig dictionary and indexes its lists by namespace and local name.
 *
 * Reuse instances in memory only. To persist a configuration, store the original array.
 *
 * @since 7.3.0
 *
 * @link https://html.spec.whatwg.org/multipage/dynamic-markup-insertion.html#sanitizerconfig
 */
final class WP_HTML_Sanitizer_Config {
	/**
	 * Indexed lists and flags. An absent allow list and an empty allow list have different meanings.
	 *
	 * @since 7.3.0
	 * @var array|null Null until initialization.
	 */
	private $config = null;

	/**
	 * Compiles a configuration using the defaults for safe HTML insertion.
	 *
	 * @since 7.3.0
	 *
	 * @param string|array $config Optional. 'default' for the built-in preset, or a SanitizerConfig array.
	 * @throws InvalidArgumentException If the configuration is invalid.
	 * @throws LogicException If the configuration was already initialized.
	 */
	public function __construct( $config = 'default' ) {
		if ( $this->is_initialized() ) {
			throw new LogicException( 'This sanitizer configuration is already initialized.' );
		}

		if ( 'default' === $config ) {
			static $default = null;

			if ( null === $default ) {
				$default = new self( WP_HTML_Sanitizer_Policy::default_config() );
			}
			$this->config = $default->config;
			return;
		}
		if ( ! is_array( $config ) ) {
			throw new InvalidArgumentException( 'Expected a SanitizerConfig array or the default preset.' );
		}

		$lists = array(
			'elements',
			'removeElements',
			'replaceWithChildrenElements',
			'attributes',
			'removeAttributes',
			'processingInstructions',
			'removeProcessingInstructions',
		);

		$index = array();
		foreach ( $config as $field => $value ) {
			if ( in_array( $field, $lists, true ) ) {
				continue;
			}
			if ( ! in_array( $field, array( 'comments', 'dataAttributes', 'javascriptURLs' ), true ) ) {
				throw new InvalidArgumentException( "Unknown SanitizerConfig field '$field'." );
			}
			if ( ! is_bool( $value ) ) {
				throw new InvalidArgumentException( "$field must be a boolean." );
			}
			$index[ $field ] = $value;
		}

		foreach ( $lists as $field ) {
			if ( array_key_exists( $field, $config ) ) {
				$index[ $field ] = self::index_list( $field, $config[ $field ], $index['dataAttributes'] ?? false );
			}
		}

		self::validate( $index );
		$this->config = $index;
	}

	/**
	 * Prevents restoring a configuration without validating it.
	 *
	 * @since 7.3.0
	 *
	 * @throws LogicException Always.
	 */
	public function __wakeup(): void {
		throw new LogicException( __CLASS__ . ' should never be unserialized' );
	}

	/**
	 * Checks whether the configuration has passed validation.
	 *
	 * @since 7.3.0
	 * @access private
	 *
	 * @return bool Whether the sanitizer can use this configuration.
	 */
	public function is_initialized(): bool {
		return null !== $this->config;
	}

	/**
	 * Builds an unambiguous key even when a name or namespace contains a separator.
	 *
	 * @since 7.3.0
	 *
	 * @param string      $name          Local name.
	 * @param string|null $namespace_uri Namespace URI, or null for no namespace.
	 * @return string Lookup key.
	 */
	private static function key( string $name, ?string $namespace_uri ): string {
		return strlen( (string) $namespace_uri ) . ':' . $namespace_uri . $name;
	}

	/**
	 * Converts strings and dictionaries to the same keys, retaining local attribute rules.
	 *
	 * @since 7.3.0
	 *
	 * @param string $field           Configuration field.
	 * @param mixed  $items           List of names or dictionaries.
	 * @param bool   $data_attributes Whether to allow custom data attributes.
	 * @param string $path            Optional. Location of a nested list for diagnostics.
	 * @return array Indexed list.
	 * @throws InvalidArgumentException If an entry is invalid or repeated.
	 */
	private static function index_list( string $field, $items, bool $data_attributes, string $path = '' ): array {
		if ( '' === $path ) {
			$path = $field;
		}

		if ( ! is_array( $items ) ) {
			throw new InvalidArgumentException( "Expected a list for $path." );
		}
		if ( ! array_is_list( $items ) ) {
			foreach ( array_keys( $items ) as $key ) {
				if ( is_string( $key ) ) {
					throw new InvalidArgumentException( "Unexpected string key in $path. Expected a list." );
				}
			}
			throw new InvalidArgumentException( "Expected a list for $path. Use array_values() to reindex the array." );
		}

		$is_pi      = 'processingInstructions' === $field || 'removeProcessingInstructions' === $field;
		$is_element = in_array( $field, array( 'elements', 'removeElements', 'replaceWithChildrenElements' ), true );
		$member     = $is_pi ? 'target' : 'name';
		$fields     = $is_pi ? array( 'target' ) : array( 'name', 'namespace' );
		if ( 'elements' === $field ) {
			$fields[] = 'attributes';
			$fields[] = 'removeAttributes';
		}

		$index = array();
		foreach ( $items as $position => $item ) {
			if ( is_string( $item ) ) {
				$item = array( $member => $item );
			}
			if ( ! is_array( $item ) || ! is_string( $item[ $member ] ?? null ) || array_diff( array_keys( $item ), $fields ) ) {
				throw new InvalidArgumentException( "Invalid entry at {$path}[$position]." );
			}

			$namespace_uri = $is_element ? WP_HTML_Sanitizer_Policy::HTML_NAMESPACE : null;
			if ( array_key_exists( 'namespace', $item ) ) {
				$namespace_uri = '' === $item['namespace'] ? null : $item['namespace'];
				if ( null !== $namespace_uri && ! is_string( $namespace_uri ) ) {
					throw new InvalidArgumentException( "Invalid namespace at {$path}[$position]." );
				}
			}

			// Only custom data attributes conflict with dataAttributes.
			if ( $data_attributes && 'attributes' === $field && null === $namespace_uri &&
				preg_match( '~\Adata-[^A-Z\x00\t\n\f\r /=>]+\z~', $item['name'] )
			) {
				throw new InvalidArgumentException( "A data attribute cannot be listed at {$path}[$position] when dataAttributes is true." );
			}

			$key = $is_pi ? $item['target'] : self::key( $item['name'], $namespace_uri );
			if ( isset( $index[ $key ] ) ) {
				throw new InvalidArgumentException( "Duplicate entry at {$path}[$position]." );
			}

			$index[ $key ] = array();
			foreach ( array( 'attributes', 'removeAttributes' ) as $local ) {
				if ( array_key_exists( $local, $item ) ) {
					$index[ $key ][ $local ] = self::index_list( $local, $item[ $local ], $data_attributes, "{$path}[$position][$local]" );
				}
			}
		}
		return $index;
	}

	/**
	 * Checks the relationships between the lists in the configuration.
	 *
	 * @since 7.3.0
	 *
	 * @param array $config Indexed lists and flags.
	 * @throws InvalidArgumentException If lists conflict or include redundant entries.
	 */
	private static function validate( array $config ): void {
		if ( isset( $config['elements'], $config['removeElements'] ) ||
			isset( $config['attributes'], $config['removeAttributes'] ) ||
			isset( $config['processingInstructions'], $config['removeProcessingInstructions'] )
		) {
			throw new InvalidArgumentException( 'Cannot specify both an allow list and a remove list for the same item type.' );
		}

		$unwrap = $config['replaceWithChildrenElements'] ?? array();
		if ( isset( $unwrap[ self::key( 'html', WP_HTML_Sanitizer_Policy::HTML_NAMESPACE ) ] ) ||
			isset( $unwrap[ self::key( 'svg', WP_HTML_Sanitizer_Policy::SVG_NAMESPACE ) ] ) ||
			isset( $unwrap[ self::key( 'math', WP_HTML_Sanitizer_Policy::MATHML_NAMESPACE ) ] ) ||
			array_intersect_key( $unwrap, $config['elements'] ?? $config['removeElements'] ?? array() )
		) {
			throw new InvalidArgumentException( 'Cannot replace a root element or a listed element with its children.' );
		}

		if ( isset( $config['dataAttributes'] ) && ! isset( $config['attributes'] ) ) {
			throw new InvalidArgumentException( 'dataAttributes requires an attributes list.' );
		}

		$global = $config['attributes'] ?? $config['removeAttributes'] ?? array();
		foreach ( $config['elements'] ?? array() as $element ) {
			$allowed = $element['attributes'] ?? array();
			$removed = $element['removeAttributes'] ?? array();
			if ( array_intersect_key( $allowed, $global ) ) {
				throw new InvalidArgumentException( 'A locally allowed attribute cannot appear in a global list.' );
			}
			if ( isset( $config['attributes'] ) ) {
				if ( array_diff_key( $removed, $global ) ) {
					throw new InvalidArgumentException( 'Locally removed attributes must be in the global allow list.' );
				}
			} elseif ( isset( $element['attributes'], $element['removeAttributes'] ) || array_intersect_key( $removed, $global ) ) {
				throw new InvalidArgumentException( 'Conflicting attribute lists with removeAttributes.' );
			}
		}
	}

	/**
	 * Determines how to handle an element.
	 *
	 * @since 7.3.0
	 * @access private
	 *
	 * @param string      $name          Element local name.
	 * @param string|null $namespace_uri Element namespace URI.
	 * @return string 'keep', 'remove' or 'unwrap'.
	 */
	public function element_action( string $name, ?string $namespace_uri ): string {
		$key = self::key( $name, $namespace_uri );
		if ( isset( $this->config['replaceWithChildrenElements'][ $key ] ) ) {
			return 'unwrap';
		}

		if ( isset( $this->config['removeElements'][ $key ] ) ||
			( isset( $this->config['elements'] ) && ! isset( $this->config['elements'][ $key ] ) )
		) {
			return 'remove';
		}
		return 'keep';
	}

	/**
	 * Checks an attribute name against the local and global lists.
	 *
	 * @since 7.3.0
	 * @access private
	 *
	 * @param string      $element           Element local name.
	 * @param string|null $element_namespace Element namespace URI.
	 * @param string      $name              Attribute local name.
	 * @param string|null $namespace_uri     Attribute namespace URI.
	 * @return bool Whether the lists allow this attribute.
	 */
	public function allows_attribute( string $element, ?string $element_namespace, string $name, ?string $namespace_uri ): bool {
		$local = $this->config['elements'][ self::key( $element, $element_namespace ) ] ?? array();
		$key   = self::key( $name, $namespace_uri );
		if ( isset( $local['removeAttributes'][ $key ] ) ) {
			return false;
		}

		if ( isset( $this->config['attributes'] ) ) {
			return isset( $this->config['attributes'][ $key ] ) ||
				isset( $local['attributes'][ $key ] ) ||
				( ! empty( $this->config['dataAttributes'] ) && null === $namespace_uri && str_starts_with( $name, 'data-' ) );
		}

		return ( ! isset( $local['attributes'] ) || isset( $local['attributes'][ $key ] ) ) &&
			! isset( $this->config['removeAttributes'][ $key ] );
	}

	/**
	 * Checks whether to preserve comments.
	 *
	 * @since 7.3.0
	 * @access private
	 *
	 * @return bool Whether comments are allowed.
	 */
	public function allows_comments(): bool {
		return $this->config['comments'] ?? false;
	}

	/**
	 * Checks a processing instruction target.
	 *
	 * @since 7.3.0
	 * @access private
	 *
	 * @param string $target Processing instruction target.
	 * @return bool Whether the target is allowed.
	 */
	public function allows_processing_instruction( string $target ): bool {
		if ( isset( $this->config['removeProcessingInstructions'] ) ) {
			return ! isset( $this->config['removeProcessingInstructions'][ $target ] );
		}
		return isset( $this->config['processingInstructions'][ $target ] );
	}
}
