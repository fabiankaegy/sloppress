<?php
/**
 * Runs: WP_Run_Types_Registry class
 *
 * @package WordPress
 * @subpackage Runs
 * @since 7.3.0
 */

/**
 * Holds the kinds of work that a run can do.
 *
 * @since 7.3.0
 *
 * @phpstan-type Run_Type array{ label: string, callback: callable, permission_callback: callable, cancel_callback: callable|null, show_in_rest: bool, is_request: bool, is_conversation: bool }
 */
final class WP_Run_Types_Registry {

	/**
	 * The instance.
	 *
	 * @since 7.3.0
	 */
	private static ?self $instance = null;

	/**
	 * The types, by name.
	 *
	 * @since 7.3.0
	 * @var array<string, array<string, mixed>>
	 * @phpstan-var array<string, Run_Type>
	 */
	private array $types = array();

	/**
	 * Registers a type.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $name Name with a prefix, such as `my-plugin/import`.
	 * @param array<string, mixed> $args See wp_register_run_type().
	 * @return bool Whether the type was registered.
	 */
	public function register( string $name, array $args ): bool {
		if ( ! preg_match( '/^[a-z0-9-]+\/[a-z0-9-]+$/', $name ) || strlen( $name ) > 100 ) {
			_doing_it_wrong( 'wp_register_run_type', __( 'The name of a run type needs a prefix, such as "my-plugin/import".' ), '7.3.0' );
			return false;
		}

		if ( isset( $this->types[ $name ] ) ) {
			/* translators: %s: Name of a run type. */
			_doing_it_wrong( 'wp_register_run_type', sprintf( __( 'The run type "%s" is already registered.' ), $name ), '7.3.0' );
			return false;
		}

		if ( ! is_callable( $args['callback'] ?? null ) || ! is_callable( $args['permission_callback'] ?? null ) ) {
			/* translators: %s: Name of a run type. */
			_doing_it_wrong( 'wp_register_run_type', sprintf( __( 'The run type "%s" needs a callback and a permission callback.' ), $name ), '7.3.0' );
			return false;
		}

		$this->types[ $name ] = array(
			'label'               => (string) ( $args['label'] ?? $name ),
			'callback'            => $args['callback'],
			'permission_callback' => $args['permission_callback'],
			'cancel_callback'     => $args['cancel_callback'] ?? null,
			'show_in_rest'        => ! empty( $args['show_in_rest'] ),
			// A person comes back to a conversation, too.
			'is_request'          => ! empty( $args['is_request'] ) || ! empty( $args['is_conversation'] ),
			'is_conversation'     => ! empty( $args['is_conversation'] ),
		);

		return true;
	}

	/**
	 * Unregisters a type. Its runs stay, and fail when somebody works on them.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Name of the type.
	 * @return bool Whether the type was registered.
	 */
	public function unregister( string $name ): bool {
		$exists = isset( $this->types[ $name ] );
		unset( $this->types[ $name ] );
		return $exists;
	}

	/**
	 * Whether nothing on the site uses runs.
	 *
	 * @since 7.3.0
	 */
	public function is_empty(): bool {
		return ! $this->types;
	}

	/**
	 * Whether people can ask for something on this site, and come back to it.
	 *
	 * @since 7.3.0
	 *
	 * @param bool $or_conversations Optional. Whether conversations count, too. Default true.
	 */
	public function has_requests( bool $or_conversations = true ): bool {
		return (bool) array_filter( $this->types, static fn( array $type ): bool => $type['is_request'] && ( $or_conversations || ! $type['is_conversation'] ) );
	}

	/**
	 * Whether people can talk to an assistant on this site.
	 *
	 * @since 7.3.0
	 */
	public function has_conversations(): bool {
		foreach ( $this->types as $name => $type ) {
			// The one of WordPress is always registered, and only there when the site has an AI.
			if ( ! $type['is_conversation'] ) {
				continue;
			}
			wp_load_assistant();
			if ( 'core/assistant' !== $name || wp_is_assistant_connected() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Returns a type.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Name of the type.
	 * @return array<string, mixed>|null The type, or null.
	 * @phpstan-return Run_Type|null
	 */
	public function get( string $name ): ?array {
		return $this->types[ $name ] ?? null;
	}

	/**
	 * Returns the instance.
	 *
	 * @since 7.3.0
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}
}
