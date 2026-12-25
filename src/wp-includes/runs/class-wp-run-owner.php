<?php
/**
 * Runs: WP_Run_Owner class
 *
 * @package WordPress
 * @subpackage Runs
 * @since 7.3.0
 */

/**
 * Checks whether the person who started a run may still do it.
 *
 * @since 7.3.0
 * @access private
 */
final class WP_Run_Owner {

	/**
	 * Limits that a request can have, by name.
	 *
	 * @since 7.3.0
	 * @var array<string, array{ get: callable, apply: callable }>
	 */
	private static array $limits = array();

	/**
	 * Registers a limit.
	 *
	 * @since 7.3.0
	 *
	 * @see wp_register_run_limit()
	 *
	 * @param string   $name  Name of the limit.
	 * @param callable $get   Returns the limit of the current request.
	 * @param callable $apply Does something with the limit.
	 */
	public static function register_limit( string $name, callable $get, callable $apply ): void {
		self::$limits[ $name ] = array(
			'get'   => $get,
			'apply' => $apply,
		);
	}

	/**
	 * Unregisters a limit. Runs that have it can not go on.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Name of the limit.
	 */
	public static function unregister_limit( string $name ): void {
		unset( self::$limits[ $name ] );
	}

	/**
	 * What a limit says when a request does not have it.
	 *
	 * It is a word, because null, false or nothing could also mean that somebody forgot it.
	 *
	 * @since 7.3.0
	 */
	const NO_LIMIT = 'none';

	/**
	 * Origin of the run that works now.
	 *
	 * @since 7.3.0
	 * @var array<string, mixed>|null
	 */
	private static ?array $current = null;

	/**
	 * Returns how the current user came here, for the run that they start.
	 *
	 * The work goes on in other requests, where nothing of this is left. So the run keeps it, and each slice checks it.
	 * WordPress stores it for every run. The one who starts it could forget it. A run that another run starts has the
	 * same origin.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed>|WP_Error {
	 *     What is known, or an error if a limit gives no clear answer.
	 *
	 *     @type string $kind     `browser`, `password` for an application password, `cron`, `cli`, or `other`.
	 *     @type array  $limits   What the request may do less than the user, by the name of the limit. An array with what
	 *                            it needs, or WP_Run_Owner::NO_LIMIT.
	 *     @type array  $session  The session of a browser: `hash` of its token, and `expires`.
	 *     @type string $password UUID of the application password.
	 * }
	 */
	public static function get_origin() {
		if ( self::$current ) {
			return self::$current;
		}

		$origin   = array(
			'kind'   => 'other',
			'limits' => array(),
		);
		$token    = wp_get_session_token();
		$session  = $token ? WP_Session_Tokens::get_instance( get_current_user_id() )->get( $token ) : null;
		$password = rest_get_authenticated_app_password();

		if ( $password ) {
			$origin['kind']     = 'password';
			$origin['password'] = $password;
		} elseif ( $session ) {
			$origin['kind']    = 'browser';
			$origin['session'] = array(
				'hash'    => hash( 'sha256', $token ),
				'expires' => (int) $session['expiration'],
			);
		} elseif ( wp_doing_cron() ) {
			$origin['kind'] = 'cron';
		} elseif ( defined( 'WP_CLI' ) && WP_CLI ) {
			$origin['kind'] = 'cli';
		}

		foreach ( self::$limits as $name => $limit ) {
			$data = $limit['get']();
			if ( self::NO_LIMIT !== $data && ! is_array( $data ) ) {
				/* translators: %s: Name of a limit, such as "access-token". */
				return new WP_Error( 'run_limit_unclear', sprintf( __( 'The site can not tell which limits this request has: %s' ), $name ), array( 'status' => 500 ) );
			}
			$origin['limits'][ $name ] = $data;
		}

		return $origin;
	}

	/**
	 * Whether a person sent this request with a browser, and not an app or a model that acts for them.
	 *
	 * @since 7.3.0
	 */
	public static function is_person(): bool {
		$origin = self::$current ? null : self::get_origin();

		return is_array( $origin ) && 'browser' === $origin['kind'] && ! array_filter( $origin['limits'], 'is_array' );
	}

	/**
	 * Whether this request can work on a run without mixing its own limits with those of the run.
	 *
	 * An app that only looks at a run can not do the work that the user started, and not the one of another app.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 */
	public static function can_work( WP_Run $run ): bool {
		$mine = self::get_origin();
		if ( is_wp_error( $mine ) ) {
			return false;
		}

		$mine = array_filter( $mine['limits'], 'is_array' );
		return ! $mine || wp_json_encode( $mine ) === wp_json_encode( array_filter( (array) ( $run->get_origin()['limits'] ?? array() ), 'is_array' ) );
	}

	/**
	 * Does something as the owner of a run, with the limits of the request that started it.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run   $run      The run.
	 * @param callable $callback What to do.
	 * @return mixed What the callback returns. A WP_Error if it was not called, because nobody knows the limits, because
	 *               one does not exist anymore, or because one refuses it.
	 */
	public static function run_as( WP_Run $run, callable $callback ) {
		$origin = $run->get_origin();
		if ( ! is_string( $origin['kind'] ?? null ) || ! is_array( $origin['limits'] ?? null ) ) {
			return new WP_Error( 'run_origin_unknown', __( 'Nobody knows how this was started, so it can not go on.' ) );
		}

		foreach ( $origin['limits'] as $name => $data ) {
			if ( self::NO_LIMIT === $data ) {
				continue;
			}
			$apply = self::$limits[ $name ]['apply'] ?? null;
			if ( ! $apply || ! is_array( $data ) ) {
				// Without it, the work would have all rights of the user.
				return new WP_Error( 'run_limit_missing', __( 'An app with limited rights started this, and the site can not check these limits anymore.' ) );
			}
			$callback = static fn() => $apply( $data, $callback, $run );
		}

		$previous      = self::switch_to( $run->user_id );
		$parent        = self::$current;
		self::$current = $origin;
		try {
			return $callback();
		} finally {
			self::$current = $parent;
			self::switch_to( $previous );
		}
	}

	/**
	 * Checks if the owner may still do the work, with the limits of the request that started it.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 * @return true|WP_Error True, or why not. The code `run_logged_out` is no reason to fail, only to wait.
	 */
	public static function check( WP_Run $run ) {
		$type = WP_Run_Types_Registry::get_instance()->get( $run->type );
		if ( ! $type ) {
			/* translators: %s: Name of a run type. */
			return new WP_Error( 'run_unknown_type', sprintf( __( 'What does this work is not active anymore: %s' ), $run->type ) );
		}

		if ( $run->user_id && ! get_userdata( $run->user_id ) ) {
			return new WP_Error( 'run_no_user', __( 'The user who started this does not exist anymore.' ) );
		}

		$allowed = self::run_as( $run, static fn() => call_user_func( $type['permission_callback'], $run->input ) );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		if ( ! $allowed ) {
			return new WP_Error( 'run_forbidden', __( 'The user who started this is not allowed to do it anymore.' ) );
		}

		$origin = $run->get_origin();
		if ( isset( $origin['password'] ) && null === WP_Application_Passwords::get_user_application_password( $run->user_id, $origin['password'] ) ) {
			return new WP_Error( 'run_disconnected', __( 'The app that started this is not connected anymore.' ) );
		}

		return self::is_logged_out( $run ) ? new WP_Error( 'run_logged_out', __( 'You logged out.' ) ) : true;
	}

	/**
	 * Whether the session in which the run started was ended by somebody. One that got too old does not count, because
	 * a run can wait for days.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 */
	private static function is_logged_out( WP_Run $run ): bool {
		$session = $run->get_origin()['session'] ?? null;
		if ( ! $session || $session['expires'] <= time() || 'WP_User_Meta_Session_Tokens' !== get_class( WP_Session_Tokens::get_instance( $run->user_id ) ) ) {
			return false;
		}

		$sessions = get_user_meta( $run->user_id, 'session_tokens', true );
		return ! is_array( $sessions ) || ! isset( $sessions[ $session['hash'] ] );
	}

	/**
	 * Makes a user the current one, with the rights that they have now.
	 *
	 * @since 7.3.0
	 *
	 * @param int $user_id ID of the user.
	 * @return int ID of the user from before.
	 */
	public static function switch_to( int $user_id ): int {
		$previous = get_current_user_id();
		// WordPress keeps the object of the same user, which can have old rights.
		wp_set_current_user( 0 );
		wp_set_current_user( $user_id );

		return $previous;
	}
}
