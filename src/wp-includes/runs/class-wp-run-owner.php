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
	 * @var array<string, array{ get: callable, apply: callable, is_same: callable|null }>
	 */
	private static array $limits = array();

	/**
	 * Registers a limit.
	 *
	 * @since 7.3.0
	 *
	 * @see wp_register_run_limit()
	 *
	 * @param string        $name    Name of the limit.
	 * @param callable      $get     Returns the limit of the current request.
	 * @param callable      $apply   Does something with the limit.
	 * @param callable|null $is_same Compares two limits.
	 */
	public static function register_limit( string $name, callable $get, callable $apply, ?callable $is_same = null ): void {
		self::$limits[ $name ] = array(
			'get'     => $get,
			'apply'   => $apply,
			'is_same' => $is_same,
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
	 * User meta with the time of the last new password. What started before that waits until the user says yes.
	 *
	 * @since 7.3.0
	 */
	const PASSWORD_META = '_runs_password_time';

	/**
	 * Names of the limits of WordPress, which plugins can not replace.
	 *
	 * @since 7.3.0
	 */
	const RESERVED_LIMITS = array( 'access-token', 'ability-callers' );

	/**
	 * How a run can start.
	 *
	 * @since 7.3.0
	 */
	const KINDS = array( 'browser', 'password', 'cron', 'cli', 'other' );

	/**
	 * Origin of the run that works now.
	 *
	 * @since 7.3.0
	 * @var array<string, mixed>|null
	 */
	private static ?array $current = null;

	/**
	 * The user from before the run that works now.
	 *
	 * @since 7.3.0
	 */
	private static ?int $user_before = null;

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
			$origin = self::$current;
			// What a model starts in a run of a person is the work of the model, also when it goes on alone.
			$callers = isset( self::$limits['ability-callers'] ) ? self::$limits['ability-callers']['get']() : null;
			if ( is_array( $callers ) ) {
				$origin['limits']['ability-callers'] = $callers;
			}
			return $origin;
		}

		$origin   = array(
			'kind'   => 'other',
			'limits' => array(),
			'time'   => microtime( true ),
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
				/* translators: %s: Name of a limit, such as "my-plugin/token". */
				return new WP_Error( 'run_limit_unclear', sprintf( __( 'The site can not tell which limits this request has: %s' ), $name ), array( 'status' => 500 ) );
			}
			$origin['limits'][ $name ] = $data;
		}

		// Does not depend on what is registered. Without the limit, the run of an app would have all rights of the user.
		if ( null !== wp_get_current_access_token() && ! is_array( $origin['limits']['access-token'] ?? null ) ) {
			return new WP_Error( 'run_limit_unclear', __( 'The site can not keep the limits of this app, so it can not start this.' ), array( 'status' => 500 ) );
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
	 * Whether this request may steer a run: work on it, answer, cancel, or read it.
	 *
	 * An app can not touch the work that the user started, or another app. What it says would be done with their rights.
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
		if ( ! $mine ) {
			return true;
		}

		$others = array_filter( (array) ( $run->get_origin()['limits'] ?? array() ), 'is_array' );
		if ( array_diff_key( $mine, $others ) || array_diff_key( $others, $mine ) ) {
			return false;
		}
		foreach ( $mine as $name => $data ) {
			$is_same = self::$limits[ $name ]['is_same'] ?? null;
			if ( $is_same ? true !== $is_same( $data, $others[ $name ] ) : wp_json_encode( $data ) !== wp_json_encode( $others[ $name ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether this request may read a run and steer it.
	 *
	 * A conversation is only for the person, and not for an app that has all of their rights. A worker does not need this.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 */
	public static function can_read( WP_Run $run ): bool {
		return self::can_work( $run ) && ( null === $run->conversation || self::is_person() );
	}

	/**
	 * Returns what is missing in an origin.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $origin The origin.
	 * @return WP_Error|null The problem.
	 */
	private static function get_problem( array $origin ): ?WP_Error {
		$is_complete = in_array( $origin['kind'] ?? null, self::KINDS, true )
			&& is_array( $origin['limits'] ?? null )
			&& ( 'password' !== $origin['kind'] || ( isset( $origin['password'] ) && wp_is_uuid( $origin['password'] ) ) )
			&& ( 'browser' !== $origin['kind'] || ( is_string( $origin['session']['hash'] ?? null ) && is_int( $origin['session']['expires'] ?? null ) ) );
		if ( ! $is_complete ) {
			return new WP_Error( 'run_origin_unknown', __( 'Nobody knows how this was started, so it can not go on.' ) );
		}

		// Each limit that the site knows has to be there, also with the word that there is none. One that is missing was
		// not registered yet when the run started, and nobody knows if the request had it.
		$is_known = ! array_diff_key( self::$limits, $origin['limits'] );
		foreach ( $origin['limits'] as $name => $data ) {
			$is_known = $is_known && ( self::NO_LIMIT === $data || ( is_array( $data ) && isset( self::$limits[ $name ] ) ) );
		}
		return $is_known ? null : new WP_Error( 'run_limit_missing', __( 'The site can not check anymore if an app with limited rights started this, so it can not go on.' ) );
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
		$origin  = $run->get_origin();
		$problem = self::get_problem( $origin );
		if ( $problem ) {
			return $problem;
		}

		foreach ( $origin['limits'] as $name => $data ) {
			if ( self::NO_LIMIT !== $data ) {
				$apply    = self::$limits[ $name ]['apply'];
				$callback = static fn() => $apply( $data, $callback, $run );
			}
		}

		$parent   = self::$current;
		$previous = self::switch_to( $run->user_id );
		if ( null === self::$user_before ) {
			// `exit` and errors that end PHP skip `finally`, and what plugins do at the end is not for the owner.
			self::$user_before = $previous;
			add_action( 'shutdown', array( self::class, 'leave' ), PHP_INT_MIN );
			if ( doing_action( 'shutdown' ) ) {
				register_shutdown_function( array( self::class, 'leave' ) );
			}
			$is_first = true;
		}
		self::$current = $origin;
		try {
			return $callback();
		} finally {
			self::$current = $parent;
			self::switch_to( $previous );
			if ( isset( $is_first ) ) {
				self::$user_before = null;
				remove_action( 'shutdown', array( self::class, 'leave' ), PHP_INT_MIN );
			}
		}
	}

	/**
	 * Goes back to the user from before a run that ended PHP.
	 *
	 * @since 7.3.0
	 */
	public static function leave(): void {
		if ( null !== self::$user_before ) {
			self::switch_to( self::$user_before );
			self::$user_before = null;
			self::$current     = null;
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
	public static function is_logged_out( WP_Run $run ): bool {
		$origin = $run->get_origin();
		// Somebody else could have started it before the password was new.
		$new_password = $run->user_id ? (float) get_user_meta( $run->user_id, self::PASSWORD_META, true ) : 0;
		if ( $new_password && $new_password >= (float) ( $origin['time'] ?? 0 ) ) {
			return true;
		}

		$session = $origin['session'] ?? null;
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
