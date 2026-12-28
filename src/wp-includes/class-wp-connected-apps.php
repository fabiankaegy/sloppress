<?php
/**
 * WP_Connected_Apps class
 *
 * @package WordPress
 * @subpackage OAuth
 * @since 7.3.0
 */

/**
 * Stores the apps that users have connected with their account, and their tokens.
 *
 * Each connection is one row of user meta, so it goes away with the user, and the database needs no
 * new table. It has hashes, and never a token. The name of the row has the prefix of the site, so a token of
 * one site in a network is unknown on all others.
 *
 * Each token has the ID of its row. So WordPress finds it by the primary key, and a change replaces
 * exactly the version that it has read: of two requests at the same moment, only one can win. Rows are read
 * from the database and not from the object cache, which can be older.
 *
 * @since 7.3.0
 */
class WP_Connected_Apps {

	/**
	 * How long an app can wait before it exchanges the code, in seconds.
	 */
	const CODE_LIFETIME = 5 * MINUTE_IN_SECONDS;

	/**
	 * How long an access token works, in seconds.
	 */
	const ACCESS_LIFETIME = HOUR_IN_SECONDS;

	/**
	 * How long a connection lasts when the app does not use it, in seconds.
	 */
	const IDLE_LIFETIME = 30 * DAY_IN_SECONDS;

	/**
	 * How long a connection lasts at most, also when the app uses it all the time, in seconds.
	 */
	const MAX_LIFETIME = YEAR_IN_SECONDS;

	/**
	 * The same for an app that can manage the site.
	 */
	const MAX_LIFETIME_TO_MANAGE = 90 * DAY_IN_SECONDS;

	/**
	 * How long the tokens before the current ones still work after a refresh, in seconds.
	 */
	const GRACE_PERIOD = 30;

	/**
	 * How many connections a user can have on a site. The one that was not used for the longest time ends.
	 */
	const MAX_CONNECTIONS = 50;

	/**
	 * Returns the name of the row for a connection, or for a code that no app has exchanged yet.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param bool $is_pending Whether it is for a code.
	 * @return string The meta key.
	 */
	private static function get_meta_key( $is_pending = false ) {
		global $wpdb;
		return '_' . $wpdb->get_blog_prefix() . ( $is_pending ? 'connecting_app' : 'connected_app' );
	}

	/**
	 * Creates the code that an app gets after the user has said yes.
	 *
	 * @since 7.3.0
	 *
	 * @param int   $user_id The ID of the user.
	 * @param array $args {
	 *     What the user has agreed to.
	 *
	 *     @type array    $client       The app, see WP_OAuth_Clients::get().
	 *     @type string   $redirect_uri Where the app gets the code.
	 *     @type string   $challenge    The S256 code challenge.
	 *     @type string   $resource     The address of the resource.
	 *     @type string[] $scopes       What the app may do.
	 * }
	 * @return string|WP_Error The code.
	 */
	public static function create_code( $user_id, $args ) {
		$secret = self::create_secret();
		$now    = time();
		$row    = array(
			'expires'   => $now + self::CODE_LIFETIME,
			'version'   => 1,
			'client'    => self::hash_client_id( $args['client']['id'] ),
			'name'      => $args['client']['name'],
			'host'      => $args['client']['host'],
			'return_to' => WP_OAuth_Clients::get_redirect_host( $args['redirect_uri'] ),
			'resource'  => $args['resource'],
			'scopes'    => array_values( $args['scopes'] ),
			'created'   => $now,
			'used'      => $now,
			'code'      => array(
				'hash'         => wp_fast_hash( $secret ),
				'challenge'    => $args['challenge'],
				'redirect_uri' => $args['redirect_uri'],
				'until'        => $now + self::CODE_LIFETIME,
			),
		);

		$id = add_user_meta( $user_id, self::get_meta_key( true ), wp_slash( self::encode( $row ) ) );
		if ( ! $id ) {
			return new WP_Error( 'server_error', __( 'The connection could not be saved.' ) );
		}
		return "wpc_{$id}_{$secret}";
	}

	/**
	 * Exchanges a code for tokens.
	 *
	 * @since 7.3.0
	 *
	 * @param string $code         The code.
	 * @param string $client_id    The ID of the app.
	 * @param string $redirect_uri Where the app got the code, or an empty string when the app has not sent it. OAuth 2.1
	 *                             does not have it here anymore, because the verifier protects the code.
	 * @param string $verifier     The code verifier.
	 * @param string $resource     The address of the resource, or an empty string when the app has not sent it.
	 * @return array|WP_Error The tokens, see WP_Connected_Apps::get_tokens().
	 */
	public static function exchange_code(
		#[\SensitiveParameter]
		$code,
		$client_id,
		$redirect_uri,
		#[\SensitiveParameter]
		$verifier,
		$resource
	) {
		$error = new WP_Error( 'invalid_grant', 'The code is not valid.' );
		$parts = self::parse_token( 'wpc', $code );
		$found = $parts ? self::read( $parts['id'] ) : null;
		if ( ! $found || empty( $found['row']['code'] ) ) {
			return $error;
		}

		$row  = $found['row'];
		$sent = $row['code'];
		if ( ! wp_verify_fast_hash( $parts['secret'], $sent['hash'] )
			|| ! hash_equals( $row['client'], self::hash_client_id( $client_id ) )
			|| ( '' !== $redirect_uri && ! hash_equals( $sent['redirect_uri'], $redirect_uri ) )
			|| ! hash_equals( $sent['challenge'], self::get_challenge( $verifier ) )
			|| time() > $sent['until']
		) {
			// A code that somebody has only seen must not end the connection of the app, so nothing changes here.
			return $error;
		}

		if ( ! $found['is_pending'] ) {
			// The second valid request with the same code. One of the two is not the app.
			self::delete_row( $found );
			return $error;
		}
		if ( '' !== $resource && $resource !== $row['resource'] ) {
			return new WP_Error( 'invalid_target', 'The code is for another resource.' );
		}
		if ( ! self::is_user_allowed( $found['user_id'] ) ) {
			self::delete_row( $found );
			return $error;
		}

		$family           = self::create_secret();
		$access           = self::create_secret();
		$refresh          = self::create_secret();
		$row['family']    = wp_fast_hash( $family );
		$row['connected'] = time();
		$row              = self::set_tokens( $row, $access, $refresh );

		if ( ! self::replace( $found, $row, self::get_meta_key() ) ) {
			// Another request was faster with the same code.
			$found = self::read( $parts['id'] );
			if ( $found ) {
				self::delete_row( $found );
			}
			return $error;
		}
		self::end_oldest( $found['user_id'] );

		$connection = self::prepare( $parts['id'], $found['user_id'], $row );
		/**
		 * Fires when a user has connected an app.
		 *
		 * @since 7.3.0
		 *
		 * @param array $connection The connection, see WP_Connected_Apps::get_connections().
		 */
		do_action( 'wp_app_connected', $connection );

		return self::get_tokens( $parts['id'], $row, $family, $access, $refresh );
	}

	/**
	 * Replaces the tokens of a connection with new ones.
	 *
	 * A refresh token works once. When an old one comes again, somebody has copied it, and the connection
	 * ends for both sides. There is one exception, for apps that never got the answer, or have sent two
	 * requests at once: for 30 seconds, the last token gets the same new tokens again, and not a second pair.
	 *
	 * So this does not find a thief who hits these seconds each time, in step with the app. That is one reason why a
	 * connection has an end, also when it is used.
	 *
	 * @since 7.3.0
	 *
	 * @param string $token     The refresh token.
	 * @param string $client_id The ID of the app.
	 * @param string $resource  The address of the resource, or an empty string when the app has not sent it.
	 * @param string $scope     Optional. The scopes that the app wants. Only the ones that it has, in any order: a token
	 *                          with fewer does not exist. Default empty, for the ones that it has.
	 * @return array|WP_Error The tokens, see WP_Connected_Apps::get_tokens().
	 */
	public static function refresh(
		#[\SensitiveParameter]
		$token,
		$client_id,
		$resource,
		$scope = ''
	) {
		$error = new WP_Error( 'invalid_grant', 'The refresh token is not valid.' );
		$parts = self::parse_token( 'wpr', $token );
		if ( ! $parts ) {
			return $error;
		}

		// The new tokens depend on the old one and on the keys of the site. So the same request has the same answer.
		$access  = self::derive_secret( 'access', $parts['id'], $parts['secret'] );
		$refresh = self::derive_secret( 'refresh', $parts['id'], $parts['secret'] );

		// The second time is for a request that was a moment later than another one.
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$found = self::read( $parts['id'] );
			if ( ! $found || $found['is_pending'] || ! wp_verify_fast_hash( $parts['family'], $found['row']['family'] ) ) {
				return $error;
			}
			$row = $found['row'];
			if ( ! hash_equals( $row['client'], self::hash_client_id( $client_id ) ) || time() > $row['expires'] ) {
				return $error;
			}
			if ( '' !== $resource && $resource !== $row['resource'] ) {
				return new WP_Error( 'invalid_target', 'The refresh token is for another resource.' );
			}
			$wanted = array_unique( preg_split( '/ +/', $scope, -1, PREG_SPLIT_NO_EMPTY ) );
			if ( $wanted && ( array_diff( $wanted, $row['scopes'] ) || array_diff( $row['scopes'], $wanted ) ) ) {
				return new WP_Error( 'invalid_scope', 'Leave out the scope, or send the one of the last answer.' );
			}
			if ( ! self::is_user_allowed( $found['user_id'] ) ) {
				self::delete_row( $found );
				return $error;
			}

			if ( ! wp_verify_fast_hash( $parts['secret'], $row['refresh'] ) ) {
				if ( isset( $row['old_refresh'] ) && time() <= $row['old_refresh']['until']
					&& wp_verify_fast_hash( $parts['secret'], $row['old_refresh']['hash'] )
					&& wp_verify_fast_hash( $refresh, $row['refresh'] )
				) {
					return self::get_tokens( $parts['id'], $row, $parts['family'], $access, $refresh );
				}
				self::delete_row( $found );
				return $error;
			}

			$now                = time();
			$row['old_refresh'] = array(
				'hash'  => $row['refresh'],
				'until' => $now + self::GRACE_PERIOD,
			);
			$row['old_access']  = array(
				'hash'  => $row['access']['hash'],
				'until' => min( $row['access']['until'], $now + self::GRACE_PERIOD ),
			);
			$row['used']        = $now;
			$row                = self::set_tokens( $row, $access, $refresh );
			if ( self::replace( $found, $row ) ) {
				return self::get_tokens( $parts['id'], $row, $parts['family'], $access, $refresh );
			}
		}
		return new WP_Error( 'temporarily_unavailable', 'Another request has changed the connection. Try again.', array( 'status' => 503 ) );
	}

	/**
	 * Returns who an access token belongs to. It is the answer of WordPress in the filter {@see 'wp_verify_access_token'}.
	 *
	 * @since 7.3.0
	 *
	 * @param array|WP_Error|null $claims What is known already.
	 * @param string              $token  The access token.
	 * @return array|WP_Error|null The claims, an error when it is a token of WordPress that is not valid, or the
	 *                             same value when it is no token of WordPress.
	 */
	public static function verify_access_token(
		$claims,
		#[\SensitiveParameter]
		$token
	) {
		if ( null !== $claims || ! str_starts_with( $token, 'wpa_' ) ) {
			return $claims;
		}

		$found = wp_is_oauth_server_enabled() ? self::find_by_access_token( $token ) : null;
		if ( ! $found ) {
			return new WP_Error( 'invalid_token', __( 'The access token is not valid.' ), array( 'status' => 401 ) );
		}

		return self::get_claims( $found );
	}

	/**
	 * Returns what a connection may do now. It is the answer of WordPress in the filter
	 * {@see 'wp_verify_access_token_connection'}.
	 *
	 * @since 7.3.0
	 *
	 * @param array|WP_Error|null $now    What is known already.
	 * @param array               $claims The claims from earlier.
	 * @return array|WP_Error|null The claims, an error when the connection has ended, or the same value when it is not one
	 *                             of WordPress.
	 */
	public static function verify_connection( $now, $claims ) {
		if ( null !== $now || wp_get_oauth_issuer() !== ( $claims['issuer'] ?? null ) ) {
			return $now;
		}
		$found = wp_is_oauth_server_enabled() && is_int( $claims['connection'] ) ? self::read( $claims['connection'] ) : null;
		if ( ! $found || $found['is_pending'] || ( $claims['client'] ?? null ) !== $found['row']['client'] ) {
			return new WP_Error( 'invalid_token', __( 'The access token is not valid.' ), array( 'status' => 401 ) );
		}
		return self::get_claims( $found );
	}

	/**
	 * Returns what a token of a connection is for.
	 *
	 * @since 7.3.0
	 *
	 * @param array $found What WP_Connected_Apps::read() returned.
	 * @return array The claims, see {@see 'wp_verify_access_token'}.
	 */
	private static function get_claims( $found ) {
		return array(
			'issuer'      => wp_get_oauth_issuer(),
			'user_id'     => $found['user_id'],
			'resource'    => $found['row']['resource'],
			'scopes'      => $found['row']['scopes'],
			'client'      => $found['row']['client'],
			'client_name' => $found['row']['name'],
			'connection'  => $found['id'],
		);
	}

	/**
	 * Ends the connection of a token.
	 *
	 * @since 7.3.0
	 *
	 * @param string $token     An access token or a refresh token.
	 * @param string $client_id The ID of the app, or an empty string when the app has not sent it.
	 */
	public static function revoke_token(
		#[\SensitiveParameter]
		$token,
		$client_id
	) {
		$found = self::find_by_access_token( $token );
		$parts = $found ? null : self::parse_token( 'wpr', $token );
		if ( $parts ) {
			$found = self::read( $parts['id'] );
			if ( ! $found || $found['is_pending']
				|| ! wp_verify_fast_hash( $parts['family'], $found['row']['family'] )
				|| ! wp_verify_fast_hash( $parts['secret'], $found['row']['refresh'] )
			) {
				return;
			}
		}
		if ( $found && ( '' === $client_id || hash_equals( $found['row']['client'], self::hash_client_id( $client_id ) ) ) ) {
			self::delete_row( $found );
		}
	}

	/**
	 * Returns connections, the newest first.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param array $args {
	 *     Optional. Which ones.
	 *
	 *     @type int $user_id Only those of this user. Default 0, for all users of the site.
	 *     @type int $number  How many. Default 100.
	 *     @type int $offset  How many to skip. Default 0.
	 * }
	 * @return array[] {
	 *     The connections.
	 *
	 *     @type int      $id        The ID.
	 *     @type int      $user_id   The ID of the user.
	 *     @type string   $client    Stands for the app: the hash of its client ID. An app that registers itself has a new
	 *                               one each time.
	 *     @type string   $name      The name that the app has given itself.
	 *     @type string   $host      The host that the app belongs to. Empty when nothing has checked it.
	 *     @type string   $return_to The host where the app got its code. Empty for an app on the computer of the user.
	 *     @type string   $resource  The address of the resource.
	 *     @type string[] $scopes    What the app may do.
	 *     @type int      $created   When it was connected.
	 *     @type int      $used      When the app was active, up to an hour ago.
	 *     @type int      $expires   When the connection ends, if the app is not active until then.
	 *     @type int      $ends      When the connection ends at the latest.
	 * }
	 */
	public static function get_connections( $args = array() ) {
		global $wpdb;

		$user_id = (int) ( $args['user_id'] ?? 0 );
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT umeta_id, user_id, meta_value FROM $wpdb->usermeta WHERE meta_key = %s AND meta_value > %s AND ( 0 = %d OR user_id = %d ) ORDER BY umeta_id DESC LIMIT %d, %d",
				self::get_meta_key(),
				self::get_expiry_prefix( time() ),
				$user_id,
				$user_id,
				$args['offset'] ?? 0,
				$args['number'] ?? 100
			)
		);

		$connections = array();
		foreach ( $rows as $row ) {
			$data = json_decode( $row->meta_value, true );
			if ( is_array( $data ) ) {
				$connections[] = self::prepare( (int) $row->umeta_id, (int) $row->user_id, $data );
			}
		}
		return $connections;
	}

	/**
	 * Returns one connection.
	 *
	 * @since 7.3.0
	 *
	 * @param int $id The ID.
	 * @return array|null The connection, see WP_Connected_Apps::get_connections(), or null when this site has none with this ID.
	 */
	public static function get_connection( $id ) {
		$found = self::read( $id );
		return $found && ! $found['is_pending'] ? self::prepare( $found['id'], $found['user_id'], $found['row'] ) : null;
	}

	/**
	 * Returns how many connections the site has.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @return int The number.
	 */
	public static function count_connections() {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->usermeta WHERE meta_key = %s AND meta_value > %s", self::get_meta_key(), self::get_expiry_prefix( time() ) )
		);
	}

	/**
	 * Ends a connection.
	 *
	 * @since 7.3.0
	 *
	 * @param int $id      The ID of the connection.
	 * @param int $user_id Optional. Only if it belongs to this user. Default 0, for any user.
	 * @return bool Whether it existed.
	 */
	public static function end( $id, $user_id = 0 ) {
		$found = self::read( $id );
		if ( ! $found || $found['is_pending'] || ( $user_id && $user_id !== $found['user_id'] ) ) {
			return false;
		}
		return self::delete_row( $found );
	}

	/**
	 * Ends all connections of a user on this site.
	 *
	 * @since 7.3.0
	 *
	 * @param int $user_id The ID of the user.
	 */
	public static function end_all( $user_id ) {
		delete_user_meta( $user_id, self::get_meta_key( true ) );
		do {
			$connections = self::get_connections( array( 'user_id' => $user_id ) );
			foreach ( $connections as $connection ) {
				self::end( $connection['id'] );
			}
		} while ( count( $connections ) === 100 );
	}

	/**
	 * Ends all connections of a user on all sites of the network, for example because the password has changed.
	 *
	 * @since 7.3.0
	 *
	 * @param int $user_id The ID of the user.
	 */
	public static function end_everywhere( $user_id ) {
		self::end_all( $user_id );
		foreach ( self::get_keys_of_user( $user_id ) as $key ) {
			delete_user_meta( $user_id, $key );
		}
	}

	/**
	 * Checks if a user has a connection or a code on any site of the network.
	 *
	 * @since 7.3.0
	 *
	 * @param int $user_id The ID of the user.
	 * @return bool Whether there is one.
	 */
	public static function has_any( $user_id ) {
		return (bool) self::get_keys_of_user( $user_id );
	}

	/**
	 * Returns the names of the rows that a user has on all sites of the network.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int $user_id The ID of the user.
	 * @return string[] The meta keys.
	 */
	private static function get_keys_of_user( $user_id ) {
		global $wpdb;

		$prefix = $wpdb->esc_like( '_' . $wpdb->base_prefix ) . '%';
		return $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT meta_key FROM $wpdb->usermeta WHERE user_id = %d AND ( meta_key LIKE %s OR meta_key LIKE %s )",
				$user_id,
				$prefix . $wpdb->esc_like( 'connected_app' ),
				$prefix . $wpdb->esc_like( 'connecting_app' )
			)
		);
	}

	/**
	 * Deletes connections that were not used for a long time, and codes that nobody exchanged.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 */
	public static function delete_expired() {
		global $wpdb;
		foreach ( array( true, false ) as $is_pending ) {
			// The rows start with the time when they end, so this needs no look into each of them.
			$wpdb->query(
				$wpdb->prepare( "DELETE FROM $wpdb->usermeta WHERE meta_key = %s AND meta_value < %s", self::get_meta_key( $is_pending ), self::get_expiry_prefix( time() ) )
			);
		}
	}

	/**
	 * Returns a random secret with 256 bits.
	 *
	 * @since 7.3.0
	 *
	 * @return string The secret.
	 */
	private static function create_secret() {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * Returns the secret that comes after another one. Only this site can calculate it.
	 *
	 * @since 7.3.0
	 *
	 * @param string $purpose What the secret is for.
	 * @param int    $id      The ID of the connection.
	 * @param string $secret  The secret before.
	 * @return string The secret.
	 */
	private static function derive_secret(
		$purpose,
		$id,
		#[\SensitiveParameter]
		$secret
	) {
		return hash_hmac( 'sha256', "connected_app|$purpose|$id|$secret", wp_salt( 'secure_auth' ) );
	}

	/**
	 * Returns the code challenge of a verifier.
	 *
	 * @since 7.3.0
	 *
	 * @param string $verifier The code verifier.
	 * @return string The challenge.
	 */
	private static function get_challenge(
		#[\SensitiveParameter]
		$verifier
	) {
		if ( ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/D', $verifier ) ) {
			return '';
		}
		return rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
	}

	/**
	 * Returns what is stored for the ID of an app. The ID itself can be long.
	 *
	 * @since 7.3.0
	 *
	 * @param string $client_id The ID.
	 * @return string The hash.
	 */
	public static function hash_client_id( $client_id ) {
		return hash( 'sha256', $client_id );
	}

	/**
	 * Splits a token into its parts.
	 *
	 * @since 7.3.0
	 *
	 * @param string $type  'wpc' for a code, 'wpa' for an access token, 'wpr' for a refresh token.
	 * @param string $token The token.
	 * @return array|null The `id`, the `secret`, and for a refresh token the `family`.
	 */
	private static function parse_token(
		$type,
		#[\SensitiveParameter]
		$token
	) {
		$family = 'wpr' === $type ? '(?P<family>[0-9a-f]{64})_' : '';
		if ( ! preg_match( "/^{$type}_(?P<id>[1-9][0-9]{0,18})_{$family}(?P<secret>[0-9a-f]{64})$/D", $token, $matches ) ) {
			return null;
		}
		return array(
			'id'     => (int) $matches['id'],
			'secret' => $matches['secret'],
			'family' => $matches['family'] ?? '',
		);
	}

	/**
	 * Finds the connection of a valid access token.
	 *
	 * @since 7.3.0
	 *
	 * @param string $token The access token.
	 * @return array|null What WP_Connected_Apps::read() returns.
	 */
	private static function find_by_access_token(
		#[\SensitiveParameter]
		$token
	) {
		$parts = self::parse_token( 'wpa', $token );
		$found = $parts ? self::read( $parts['id'] ) : null;
		if ( ! $found || $found['is_pending'] ) {
			return null;
		}
		foreach ( array( 'access', 'old_access' ) as $name ) {
			$stored = $found['row'][ $name ] ?? null;
			if ( $stored && time() <= $stored['until'] && wp_verify_fast_hash( $parts['secret'], $stored['hash'] ) ) {
				return $found;
			}
		}
		return null;
	}

	/**
	 * Adds the hashes of new tokens to a row.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $row     The row.
	 * @param string $access  The secret of the access token.
	 * @param string $refresh The secret of the refresh token.
	 * @return array The row.
	 */
	private static function set_tokens(
		$row,
		#[\SensitiveParameter]
		$access,
		#[\SensitiveParameter]
		$refresh
	) {
		if ( isset( $row['code'] ) && time() > $row['code']['until'] ) {
			unset( $row['code'] );
		}
		$row['access']  = array(
			'hash'  => wp_fast_hash( $access ),
			'until' => min( time() + self::ACCESS_LIFETIME, self::get_end( $row ) ),
		);
		$row['refresh'] = wp_fast_hash( $refresh );
		$row['expires'] = min( time() + self::IDLE_LIFETIME, self::get_end( $row ) );
		return $row;
	}

	/**
	 * Returns when a connection ends, no matter how much the app uses it.
	 *
	 * @since 7.3.0
	 *
	 * @param array $row The row.
	 * @return int The time.
	 */
	private static function get_end( $row ) {
		return $row['created'] + ( in_array( 'manage', $row['scopes'], true ) ? self::MAX_LIFETIME_TO_MANAGE : self::MAX_LIFETIME );
	}

	/**
	 * Returns the tokens for the app.
	 *
	 * @since 7.3.0
	 *
	 * @param int    $id      The ID of the connection.
	 * @param array  $row     The row.
	 * @param string $family  The part of the refresh token that never changes.
	 * @param string $access  The secret of the access token.
	 * @param string $refresh The secret of the refresh token.
	 * @return array The answer of the token endpoint (RFC 6749, section 5.1).
	 */
	private static function get_tokens(
		$id,
		$row,
		#[\SensitiveParameter]
		$family,
		#[\SensitiveParameter]
		$access,
		#[\SensitiveParameter]
		$refresh
	) {
		return array(
			'access_token'  => "wpa_{$id}_{$access}",
			'token_type'    => 'Bearer',
			'expires_in'    => max( 0, $row['access']['until'] - time() ),
			'refresh_token' => "wpr_{$id}_{$family}_{$refresh}",
			'scope'         => implode( ' ', $row['scopes'] ),
		);
	}

	/**
	 * Reads a row from the database.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int $id The ID of the row.
	 * @return array|null The `row`, its `id`, the `user_id`, whether it `is_pending`, and the `stored` text, or null
	 *                    when this site has no such connection.
	 */
	private static function read( $id ) {
		global $wpdb;

		$stored = $wpdb->get_row( $wpdb->prepare( "SELECT user_id, meta_key, meta_value FROM $wpdb->usermeta WHERE umeta_id = %d", $id ) );
		if ( ! $stored || ! in_array( $stored->meta_key, array( self::get_meta_key(), self::get_meta_key( true ) ), true ) ) {
			return null;
		}
		$row = json_decode( $stored->meta_value, true );
		if ( ! is_array( $row ) || time() > $row['expires'] ) {
			return null;
		}
		return array(
			'id'         => (int) $id,
			'user_id'    => (int) $stored->user_id,
			'is_pending' => self::get_meta_key( true ) === $stored->meta_key,
			'row'        => $row,
			'stored'     => $stored->meta_value,
		);
	}

	/**
	 * Replaces a row, if it is still the one that was read.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param array       $found What WP_Connected_Apps::read() returned.
	 * @param array       $row   The new row.
	 * @param string|null $key   Optional. The new meta key. Default null, for the same one.
	 * @return bool Whether it was replaced. False when another request has changed it.
	 */
	private static function replace( $found, $row, $key = null ) {
		global $wpdb;

		// The number makes sure that two versions always differ, also where the database ignores case.
		$row['version'] = $found['row']['version'] + 1;
		$current_key    = self::get_meta_key( $found['is_pending'] );
		$count          = $wpdb->query(
			$wpdb->prepare(
				"UPDATE $wpdb->usermeta SET meta_key = %s, meta_value = %s WHERE umeta_id = %d AND meta_key = %s AND meta_value = %s",
				$key ?? $current_key,
				self::encode( $row ),
				$found['id'],
				$current_key,
				$found['stored']
			)
		);
		wp_cache_delete( $found['user_id'], 'user_meta' );
		return 1 === $count;
	}

	/**
	 * Deletes a row.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param array $found What WP_Connected_Apps::read() returned.
	 * @return bool Whether it was deleted.
	 */
	private static function delete_row( $found ) {
		global $wpdb;

		// Not delete_metadata_by_mid(), because plugins can stop that one with a filter.
		$is_deleted = (bool) $wpdb->delete( $wpdb->usermeta, array( 'umeta_id' => $found['id'] ), array( '%d' ) );
		wp_cache_delete( $found['user_id'], 'user_meta' );

		if ( $is_deleted && ! $found['is_pending'] ) {
			/**
			 * Fires when a connection with an app has ended.
			 *
			 * It does not run for connections that go away because nobody used them, or with their user.
			 *
			 * @since 7.3.0
			 *
			 * @param array $connection The connection, see WP_Connected_Apps::get_connections().
			 */
			do_action( 'wp_app_disconnected', self::prepare( $found['id'], $found['user_id'], $found['row'] ) );
		}
		return $is_deleted;
	}

	/**
	 * Ends the connections of a user that are too many.
	 *
	 * @since 7.3.0
	 *
	 * @param int $user_id The ID of the user.
	 */
	private static function end_oldest( $user_id ) {
		$connections = self::get_connections( array( 'user_id' => $user_id ) );
		if ( count( $connections ) <= self::MAX_CONNECTIONS ) {
			return;
		}
		$connections = wp_list_sort(
			$connections,
			array(
				'used' => 'DESC',
				'id'   => 'DESC',
			)
		);
		foreach ( array_slice( $connections, self::MAX_CONNECTIONS ) as $connection ) {
			self::end( $connection['id'] );
		}
	}

	/**
	 * Checks if a user can still have connections on this site.
	 *
	 * @since 7.3.0
	 *
	 * @param int $user_id The ID of the user.
	 * @return bool Whether they can.
	 */
	private static function is_user_allowed( $user_id ) {
		$user = get_userdata( $user_id );
		return $user && _wp_can_use_access_tokens( $user );
	}

	/**
	 * Returns a row as text. The time when it ends is at the start, so that the database can compare it.
	 *
	 * @since 7.3.0
	 *
	 * @param array $row The row.
	 * @return string The text.
	 */
	private static function encode( $row ) {
		return wp_json_encode( array( 'expires' => (int) $row['expires'] ) + $row, JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Returns the start of all rows that end at a time.
	 *
	 * @since 7.3.0
	 *
	 * @param int $time The time.
	 * @return string The start of the text.
	 */
	private static function get_expiry_prefix( $time ) {
		return '{"expires":' . $time;
	}

	/**
	 * Returns what others can know about a connection, without the hashes.
	 *
	 * @since 7.3.0
	 *
	 * @param int   $id      The ID.
	 * @param int   $user_id The ID of the user.
	 * @param array $row     The row.
	 * @return array The connection, see WP_Connected_Apps::get_connections().
	 */
	private static function prepare( $id, $user_id, $row ) {
		return array(
			'id'        => $id,
			'user_id'   => $user_id,
			'client'    => $row['client'],
			'name'      => $row['name'],
			'host'      => $row['host'],
			'return_to' => $row['return_to'],
			'resource'  => $row['resource'],
			'scopes'    => $row['scopes'],
			'created'   => $row['created'],
			'used'      => $row['used'],
			'expires'   => $row['expires'],
			'ends'      => self::get_end( $row ),
		);
	}
}
