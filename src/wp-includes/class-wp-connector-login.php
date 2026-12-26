<?php
/**
 * Connectors API: WP_Connector_Login class.
 *
 * @package WordPress
 * @subpackage Connectors
 * @since 7.3.0
 */

/**
 * Logs in at the service of a connector, as an app that somebody has registered there (OAuth 2.0 with PKCE).
 *
 * It works for the connection of the site and for the one of a person, see _wp_run_with_connector_owner(). The service gives a
 * token that ends after a while, and another one to get the next. Both are what a key is for other connectors.
 *
 * @since 7.3.0
 * @access private
 */
final class WP_Connector_Login {

	/**
	 * How long a person can take at the service, in seconds.
	 *
	 * @since 7.3.0
	 */
	const MAX_TIME = 10 * MINUTE_IN_SECONDS;

	/**
	 * Returns the app that WordPress is for the service.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id The ID of the connector.
	 * @return array|null {
	 *     The app, or null when nobody has entered one, or when its secret can not be read.
	 *
	 *     @type string $id     The ID that the service has given it.
	 *     @type string $secret The secret. Empty for an app without one.
	 *     @type string $source Where it is from: 'constant' (also for the environment), 'database' or 'plugin'.
	 * }
	 */
	public static function get_app( string $id ): ?array {
		$auth  = wp_get_connector( $id )['authentication'];
		$fixed = isset( $auth['env_var_name'] ) ? getenv( $auth['env_var_name'] ) : '';
		$fixed = $fixed ? $fixed : ( isset( $auth['constant_name'] ) && defined( $auth['constant_name'] ) ? constant( $auth['constant_name'] ) : '' );
		if ( is_string( $fixed ) && '' !== $fixed ) {
			// As with other names and passwords, `ID:secret`.
			$parts = explode( ':', $fixed, 2 );
			return array(
				'id'     => $parts[0],
				'secret' => $parts[1] ?? '',
				'source' => 'constant',
			);
		}
		$stored = get_option( "wp_connector.app.$id" );
		if ( is_array( $stored ) ) {
			$secret = '' === $stored['secret'] ? '' : _wp_decrypt_secret( $stored['secret'], "connector_app_$id" );
			return false === $secret ? null : array(
				'id'     => $stored['id'],
				'secret' => $secret,
				'source' => 'database',
			);
		}
		return empty( $auth['client_id'] ) ? null : array(
			'id'     => $auth['client_id'],
			'secret' => '',
			'source' => 'plugin',
		);
	}

	/**
	 * Stores the app, or forgets it.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id     The ID of the connector.
	 * @param string $app_id The ID of the app. Empty to forget it.
	 * @param string $secret The secret of the app.
	 */
	public static function save_app( string $id, string $app_id, #[SensitiveParameter] string $secret ): void {
		if ( '' === $app_id ) {
			delete_option( "wp_connector.app.$id" );
			return;
		}
		update_option(
			"wp_connector.app.$id",
			array(
				'id'     => $app_id,
				'secret' => '' === $secret ? '' : _wp_encrypt_secret( $secret, "connector_app_$id" ),
			),
			false
		);
	}

	/**
	 * Returns where the service sends people after the login. Whoever registers the app enters it there.
	 *
	 * Each connector has its own one. Otherwise, a bad service could send people to a good one, and get the code that
	 * the good one gives (a "mix-up attack", see RFC 9700).
	 *
	 * @since 7.3.0
	 *
	 * @param string $id The ID of the connector.
	 * @return string The address.
	 */
	public static function get_redirect_url( string $id ): string {
		return admin_url( "admin-post.php?action=connector_login&connector=$id" );
	}

	/**
	 * Starts a login.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id    The ID of the connector.
	 * @param int    $owner Whose connection it will be: 0 for the site, or the ID of the current user.
	 * @param string $return_to Optional. Where in the admin the person comes back to. Default empty string.
	 * @return string|WP_Error Where to send the person.
	 */
	public static function start( string $id, int $owner, string $return_to = '' ) {
		$auth = wp_get_connector( $id )['authentication'];
		$app  = self::get_app( $id );
		if ( ! $app ) {
			return new WP_Error( 'connector_no_app', __( 'An administrator has to enter an app for this service first, in Settings → Connectors.' ) );
		}
		$state    = wp_generate_password( 43, false );
		$verifier = wp_generate_password( 64, false );
		set_transient(
			self::get_name_of_state( $state ),
			array(
				'connector' => $id,
				'owner'     => $owner,
				'user'      => get_current_user_id(),
				'app'       => $app['id'],
				'verifier'  => _wp_encrypt_secret( $verifier, $state ),
				'return_to' => $return_to,
			),
			self::MAX_TIME
		);
		$params = array_filter(
			array(
				'response_type'         => 'code',
				'client_id'             => $app['id'],
				'redirect_uri'          => self::get_redirect_url( $id ),
				'scope'                 => $auth['scope'] ?? '',
				'state'                 => $state,
				'code_challenge'        => self::encode( hash( 'sha256', $verifier, true ) ),
				'code_challenge_method' => 'S256',
			)
		) + ( $auth['authorize_params'] ?? array() );
		return $auth['authorize_url'] . ( str_contains( $auth['authorize_url'], '?' ) ? '&' : '?' ) . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Finishes a login, when the service has sent the person back.
	 *
	 * @since 7.3.0
	 *
	 * @param string   $id    The ID of the connector whose address it is.
	 * @param string[] $query The query of the address.
	 * @return array|WP_Error `owner` and `return_to`, see start(). An error has them in its data, when they are known.
	 */
	public static function finish( string $id, array $query ) {
		$state = (string) ( $query['state'] ?? '' );
		$name  = self::get_name_of_state( $state );
		$login = get_transient( $name );
		// Each one works once.
		delete_transient( $name );
		if ( ! is_array( $login ) || $login['connector'] !== $id || get_current_user_id() !== $login['user'] ) {
			return new WP_Error( 'connector_login', __( 'This login is too old, or somebody else has started it. Try again.' ) );
		}
		$owner = $login['owner'];
		$data  = array(
			'owner'     => $owner,
			'return_to' => $login['return_to'],
		);
		if ( ! self::can_connect( $id, $owner ) ) {
			return new WP_Error( 'connector_login', __( 'Sorry, you are not allowed to do that.' ), $data );
		}
		if ( ! empty( $query['error'] ) || empty( $query['code'] ) ) {
			return new WP_Error(
				'connector_login',
				'access_denied' === ( $query['error'] ?? '' )
					? __( 'Nothing changed, because you did not agree.' )
					/* translators: %s: Name of a service. */
					: sprintf( __( '%s did not finish the login. Try again.' ), wp_get_connector( $id )['name'] ),
				$data
			);
		}
		$app = self::get_app( $id );
		if ( ! $app || $app['id'] !== $login['app'] ) {
			return new WP_Error( 'connector_login', __( 'The app has changed during the login. Try again.' ), $data );
		}
		$tokens = self::request_tokens(
			$id,
			array(
				'grant_type'    => 'authorization_code',
				'code'          => (string) $query['code'],
				'redirect_uri'  => self::get_redirect_url( $id ),
				'code_verifier' => (string) _wp_decrypt_secret( $login['verifier'], $state ),
			)
		);
		if ( is_wp_error( $tokens ) ) {
			return new WP_Error( 'connector_login', $tokens->get_error_message(), $data );
		}
		return _wp_run_with_connector_owner(
			$owner,
			static function () use ( $id, $tokens, $data ) {
				$before = _wp_get_connector_connection( $id );
				$is_own = ( $before['home'] ?? '' ) === _wp_get_connector_home();
				if ( ! _wp_start_connector_connection( $id, wp_json_encode( $tokens ) ) ) {
					return new WP_Error( 'connector_login', __( 'WordPress could not store the login. Nothing changed.' ), $data );
				}
				$checked = wp_check_connector( $id );
				if ( is_wp_error( $checked ) && _wp_is_connector_refusal( $checked ) ) {
					if ( $before ) {
						// Its token stays open at the service: when it is for the same account, ending it can end the old one, too.
						_wp_store_connector_connection( $id, $before );
						_wp_forget_connector_answers( $id );
					} else {
						wp_disconnect_connector( $id );
					}
					return new WP_Error( 'connector_login', $checked->get_error_message(), $data );
				}
				// Many services end all tokens of an account together, and that would end the new login. So only for another account.
				$account = _wp_get_connector_connection( $id )['account'] ?? '';
				if ( $is_own && ! empty( $before['account'] ) && '' !== $account && $account !== $before['account'] ) {
					self::revoke( $id, self::read( $id, $before ) );
				}
				return $data;
			}
		);
	}

	/**
	 * Says if the current user can connect a service.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id    The ID of the connector.
	 * @param int    $owner For whom: 0 for the site, or the ID of a user.
	 * @return bool Whether they can.
	 */
	public static function can_connect( string $id, int $owner ): bool {
		$auth = wp_get_connector( $id )['authentication'] ?? array();
		if ( 'oauth' !== ( $auth['method'] ?? '' ) ) {
			return false;
		}
		return $owner
			? get_current_user_id() === $owner && ! empty( $auth['for_people'] ) && current_user_can( 'edit_posts' )
			: current_user_can( 'manage_options' );
	}

	/**
	 * Returns a token that works now.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id     The ID of the connector.
	 * @param bool   $is_new Whether the stored one does not work.
	 * @return string|WP_Error The token.
	 */
	public static function get_token( string $id, bool $is_new ) {
		$tokens = self::read( $id );
		if ( ! $tokens ) {
			return new WP_Error( 'connector_not_connected', __( 'Nobody is logged in at this service.' ), array( 'status' => 409 ) );
		}
		if ( ! $is_new && self::is_valid( $tokens ) ) {
			return $tokens['access'];
		}
		if ( '' === $tokens['refresh'] ) {
			return _wp_get_connector_error( $id, 'refused' );
		}

		// Many services accept the token for the next one only once. So only one request can use it, and the others wait.
		$name  = 'wp_connector_login_' . _wp_get_connection_name( $id ) . '.lock';
		$start = microtime( true );
		while ( ! ( $time = self::lock( $name ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- It tries again.
			if ( microtime( true ) - $start > 20 ) {
				return _wp_get_connector_error( $id, 'failed' );
			}
			usleep( 100000 );
		}
		try {
			$before = $tokens['access'];
			// What this request has in its memory can be the one from before.
			_wp_refresh_connector_connection( $id );
			$stored = _wp_get_connector_connection( $id );
			$tokens = self::read( $id );
			if ( ! $tokens ) {
				return new WP_Error( 'connector_not_connected', __( 'Nobody is logged in at this service.' ), array( 'status' => 409 ) );
			}
			if ( $tokens['access'] !== $before && self::is_valid( $tokens ) ) {
				return $tokens['access'];
			}
			$new = self::request_tokens(
				$id,
				array(
					'grant_type'    => 'refresh_token',
					'refresh_token' => $tokens['refresh'],
				)
			);
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			// Not every service gives another one.
			$new['refresh'] = '' === $new['refresh'] ? $tokens['refresh'] : $new['refresh'];
			$key            = _wp_encrypt_secret( wp_json_encode( $new ), 'connector_' . _wp_get_connection_name( $id ) );
			if ( ! _wp_update_connector_connection( $id, array( 'key' => $key ), $stored['key'] ) ) {
				// Somebody has disconnected or logged in again in the meantime. That counts.
				if ( ! _wp_get_connector_connection( $id ) ) {
					self::revoke( $id, $new );
				}
				return new WP_Error( 'connector_not_connected', __( 'The connection to this service has just changed. Try again.' ), array( 'status' => 409 ) );
			}
			return $new['access'];
		} finally {
			self::unlock( $name, $time );
		}
	}

	/**
	 * Ends the login at the service, when it has a way for that. When it does not answer, the login ends there by itself.
	 *
	 * @since 7.3.0
	 *
	 * @param string     $id     The ID of the connector.
	 * @param array|null $tokens Optional. The tokens. By default, the stored ones.
	 */
	public static function revoke( string $id, #[SensitiveParameter] ?array $tokens = null ): void {
		$url    = wp_get_connector( $id )['authentication']['revoke_url'] ?? '';
		$tokens = $tokens ?? self::read( $id );
		if ( '' !== $url && $tokens && self::get_app( $id ) ) {
			$is_refresh = '' !== $tokens['refresh'];
			self::send(
				$id,
				$url,
				array(
					'token'           => $is_refresh ? $tokens['refresh'] : $tokens['access'],
					'token_type_hint' => $is_refresh ? 'refresh_token' : 'access_token',
				),
				5
			);
		}
	}

	/**
	 * Ends the logins of a user who is deleted, or who leaves a site of a network.
	 *
	 * @since 7.3.0
	 *
	 * @param int $user The ID of the user.
	 */
	public static function end_logins_of_user( int $user ): void {
		foreach ( wp_get_connectors() as $id => $connector ) {
			if ( ! empty( $connector['authentication']['for_people'] ) && 'none' !== wp_get_connector_state( $id, $user )['state'] ) {
				wp_disconnect_connector( $id, $user );
			}
		}
	}

	/**
	 * Returns the stored tokens.
	 *
	 * @param string     $id     The ID of the connector.
	 * @param array|null $stored Optional. What was stored about the connection before. By default, the current one.
	 * @return array|null With `access`, `refresh` and `expires`.
	 */
	private static function read( string $id, ?array $stored = null ): ?array {
		$key    = null === $stored
			? _wp_get_connector_key( $id )
			: _wp_decrypt_secret( $stored['key'] ?? '', 'connector_' . _wp_get_connection_name( $id ) );
		$tokens = is_string( $key ) ? json_decode( $key, true ) : null;
		return isset( $tokens['access'] ) ? $tokens : null;
	}

	/**
	 * Says if a token is still good for a request.
	 *
	 * @param array $tokens The tokens.
	 * @return bool Whether it is.
	 */
	private static function is_valid( array $tokens ): bool {
		return ! $tokens['expires'] || $tokens['expires'] - MINUTE_IN_SECONDS > time();
	}

	/**
	 * Asks the service for tokens.
	 *
	 * @param string   $id   The ID of the connector.
	 * @param string[] $body The request.
	 * @return array|WP_Error With `access`, `refresh` and `expires`, or an error with a code of wp_ask_connector().
	 */
	private static function request_tokens( string $id, #[SensitiveParameter] array $body ) {
		$response = self::send( $id, wp_get_connector( $id )['authentication']['token_url'], $body, 15 );
		$status   = (int) wp_remote_retrieve_response_code( $response );
		$answer   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 === $status && is_string( $answer['access_token'] ?? null ) && self::is_bearer( $answer['token_type'] ?? 'bearer' ) ) {
			return array(
				'access'  => $answer['access_token'],
				'refresh' => is_string( $answer['refresh_token'] ?? null ) ? $answer['refresh_token'] : '',
				'expires' => empty( $answer['expires_in'] ) ? 0 : time() + (int) $answer['expires_in'],
			);
		}
		$error = is_string( $answer['error'] ?? null ) ? $answer['error'] : '';
		if ( 'invalid_client' === $error || 'unauthorized_client' === $error ) {
			/* translators: %s: Name of a service. */
			return new WP_Error( 'connector_invalid', sprintf( __( '%s does not know the app, or its secret is wrong. An administrator can change that in Settings → Connectors.' ), wp_get_connector( $id )['name'] ), array( 'status' => 409 ) );
		}
		return _wp_get_connector_error( $id, 'invalid_grant' === $error ? 'refused' : 'failed' );
	}

	/**
	 * Says if a token goes into the header of a request.
	 *
	 * @param mixed $type The type of the token.
	 * @return bool Whether it does.
	 */
	private static function is_bearer( $type ): bool {
		return is_string( $type ) && 'bearer' === strtolower( $type );
	}

	/**
	 * Sends a request as the app.
	 *
	 * @param string   $id      The ID of the connector.
	 * @param string   $url     The address.
	 * @param string[] $body    The request.
	 * @param int      $timeout How many seconds to wait.
	 * @return array|WP_Error The response.
	 */
	private static function send( string $id, string $url, #[SensitiveParameter] array $body, int $timeout ) {
		$app = self::get_app( $id );
		if ( ! $app ) {
			return new WP_Error( 'connector_no_app', __( 'There is no app for this service.' ) );
		}
		$headers = array( 'Accept' => 'application/json' );
		if ( 'basic' === ( wp_get_connector( $id )['authentication']['client_auth'] ?? 'post' ) && '' !== $app['secret'] ) {
			$headers['Authorization'] = 'Basic ' . base64_encode( rawurlencode( $app['id'] ) . ':' . rawurlencode( $app['secret'] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The format of the header.
		} else {
			$body += array_filter(
				array(
					'client_id'     => $app['id'],
					'client_secret' => $app['secret'],
				)
			);
		}
		return wp_safe_remote_post(
			$url,
			array(
				'timeout'             => $timeout,
				'redirection'         => 0,
				'limit_response_size' => 100 * KB_IN_BYTES,
				'headers'             => $headers,
				'body'                => $body,
			)
		);
	}

	/**
	 * Returns the name of what is stored during a login. A copy of the database does not have the state itself.
	 *
	 * @param string $state The state.
	 * @return string The name.
	 */
	private static function get_name_of_state( string $state ): string {
		return 'wp_connector_login_' . substr( hash( 'sha256', $state ), 0, 40 );
	}

	/**
	 * Encodes bytes for an address.
	 *
	 * @param string $bytes The bytes.
	 * @return string The text.
	 */
	private static function encode( string $bytes ): string {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- RFC 7636 wants this.
	}

	/**
	 * Takes a lock.
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $name The name.
	 * @return int The time of the lock, or 0 if another request has it.
	 */
	private static function lock( string $name ): int {
		global $wpdb;
		$now = time();
		// The row stays, and a request that stopped with a fatal error does not release its lock.
		if ( $wpdb->query( $wpdb->prepare( "UPDATE $wpdb->options SET option_value = %d WHERE option_name = %s AND option_value < %d", $now, $name, $now - MINUTE_IN_SECONDS ) ) ) {
			return $now;
		}
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM $wpdb->options WHERE option_name = %s", $name ) ) ) {
			return 0;
		}
		return $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $wpdb->options ( option_name, option_value, autoload ) VALUES ( %s, %d, 'off' )", $name, $now ) ) ? $now : 0;
	}

	/**
	 * Releases a lock.
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $name The name.
	 * @param int    $time What lock() returned.
	 */
	private static function unlock( string $name, int $time ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE $wpdb->options SET option_value = 0 WHERE option_name = %s AND option_value = %d", $name, $time ) );
	}
}

add_action( 'delete_user', array( 'WP_Connector_Login', 'end_logins_of_user' ) );
// Also runs for each site when a network deletes a user.
add_action( 'remove_user_from_blog', array( 'WP_Connector_Login', 'end_logins_of_user' ) );
