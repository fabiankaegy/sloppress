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
 * With `server` in the registration of the connector, the login is for the MCP server of the service. The addresses for it come
 * from the service, and many of these services do not need a registered app: they accept a site that introduces itself.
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
	 *     @type string $source Where it is from: 'constant' (also for the environment), 'database', 'plugin', or 'service' (the
	 *                          site has introduced itself).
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
				'source' => $stored['source'] ?? 'database',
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
	 * @param string $source Optional. Where it is from, see get_app(). Default 'database'.
	 * @param string $issuer Optional. The login server that knows the app. Its secret goes nowhere else. Default empty string.
	 */
	public static function save_app( string $id, string $app_id, #[SensitiveParameter] string $secret, string $source = 'database', string $issuer = '' ): void {
		delete_option( "wp_connector.needs_app.$id" );
		if ( '' === $app_id ) {
			delete_option( "wp_connector.app.$id" );
			return;
		}
		update_option(
			"wp_connector.app.$id",
			array(
				'id'     => $app_id,
				'secret' => '' === $secret ? '' : _wp_encrypt_secret( $secret, "connector_app_$id" ),
				'source' => $source,
				'url'    => self::get_redirect_url( $id ),
				'issuer' => $issuer,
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
		$auth = self::get_addresses( $id );
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}
		$app = self::get_app( $id );
		if ( isset( $auth['resource'] ) && ( ! $app || 'service' === $app['source'] ) ) {
			$app = self::introduce_site( $id, $auth );
		} elseif ( isset( $auth['resource'] ) && 'database' === $app['source'] ) {
			$stored = get_option( "wp_connector.app.$id" );
			if ( '' === $stored['issuer'] ) {
				// An administrator has entered it for the login server of that time.
				update_option( "wp_connector.app.$id", array( 'issuer' => $auth['issuer'] ) + $stored, false );
			} elseif ( $stored['issuer'] !== $auth['issuer'] ) {
				/* translators: %s: Name of a service. */
				return new WP_Error( 'connector_no_app', sprintf( __( '%s has another login now. An administrator has to enter an app for it again, in Settings → Connections.' ), wp_get_connector( $id )['name'] ) );
			}
		}
		if ( ! $app ) {
			return new WP_Error( 'connector_no_app', __( 'An administrator has to enter an app for this service first, in Settings → Connections.' ) );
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
				// The service can say something else in the meantime.
				'addresses' => isset( $auth['resource'] ) ? array_intersect_key( $auth, array_flip( array( 'issuer', 'sends_issuer', 'token_url', 'revoke_url', 'resource', 'client_auth' ) ) ) : null,
			),
			self::MAX_TIME
		);
		$params = array_filter(
			array(
				'response_type'         => 'code',
				'client_id'             => $app['id'],
				'redirect_uri'          => self::get_redirect_url( $id ),
				'scope'                 => self::needs_writing( $id ) ? $auth['scope_for_writing'] ?? $auth['scope'] ?? '' : $auth['scope'] ?? '',
				'state'                 => $state,
				'code_challenge'        => self::encode( hash( 'sha256', $verifier, true ) ),
				'code_challenge_method' => 'S256',
				// The token is only for this server.
				'resource'              => $auth['resource'] ?? '',
			)
		) + ( $auth['authorize_params'] ?? array() );
		return $auth['authorize_url'] . ( str_contains( $auth['authorize_url'], '?' ) ? '&' : '?' ) . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Says if something on the site wants to write in the service. Otherwise, the login only asks for the right to read.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id The ID of the connector.
	 * @return bool Whether a use needs an ability that writes.
	 */
	public static function needs_writing( string $id ): bool {
		$writing = array_keys( array_filter( wp_get_connector_abilities(), static fn( $ability ) => ! empty( $ability['is_writing'] ) ) );
		foreach ( wp_get_connector_uses() as $name => $use ) {
			if ( array_intersect( $writing, array_merge( $use['needs'], $use['wants'] ) ) && in_array( $id, wp_get_connectors_for_use( $name ), true ) ) {
				return true;
			}
		}
		return false;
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
		// Another service has sent the person here (RFC 9207).
		$auth = $login['addresses'] ?? wp_get_connector( $id )['authentication'];
		$iss  = (string) ( $query['iss'] ?? '' );
		if ( isset( $auth['issuer'] ) && $iss !== $auth['issuer'] && ( '' !== $iss || $auth['sends_issuer'] ) ) {
			return new WP_Error( 'connector_login', __( 'This answer is from another service. Try again.' ), $data );
		}
		$app = self::get_app( $id );
		if ( ! $app || $app['id'] !== $login['app'] ) {
			return new WP_Error( 'connector_login', __( 'The app has changed during the login. Try again.' ), $data );
		}
		$tokens = self::request_tokens(
			$id,
			$auth,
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
			// They are from the same place as the first ones, also when the service says something else by now.
			$new = self::request_tokens(
				$id,
				$tokens + wp_get_connector( $id )['authentication'],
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
		$tokens = $tokens ?? self::read( $id );
		$auth   = (array) $tokens + wp_get_connector( $id )['authentication'];
		$url    = $auth['revoke_url'] ?? '';
		if ( '' !== $url && $tokens && self::get_app( $id ) ) {
			$is_refresh = '' !== $tokens['refresh'];
			self::send(
				$id,
				$auth,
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
	 * Returns the addresses for the login.
	 *
	 * @param string $id The ID of the connector.
	 * @return array|WP_Error `authorize_url`, `token_url`, `revoke_url` and more from the registration. With an MCP server also
	 *                        `resource`, `issuer`, `register_url`, and `accepts_document`, whether an address can be the ID.
	 */
	private static function get_addresses( string $id ) {
		$auth = wp_get_connector( $id )['authentication'];
		if ( ! isset( $auth['server'] ) ) {
			return $auth;
		}
		$name  = 'wp_connector_addresses_' . md5( $auth['server'] );
		$found = get_transient( $name );
		if ( ! is_array( $found ) ) {
			$found = self::find_addresses( $auth['server'] );
			if ( ! $found ) {
				return _wp_get_connector_error( $id, 'failed' );
			}
			set_transient( $name, $found, HOUR_IN_SECONDS );
		}
		return $found + $auth;
	}

	/**
	 * Asks an MCP server where people log in (RFC 9728 and RFC 8414).
	 *
	 * @param string $server The address of the server.
	 * @return array|null The addresses, see get_addresses(). Null when it does not say it in the way of the standards.
	 */
	private static function find_addresses( string $server ): ?array {
		$parts = wp_parse_url( $server );
		$get   = static function ( string $url ) {
			$response = str_starts_with( $url, 'https://' ) ? wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 10,
					'redirection'         => 0,
					'limit_response_size' => 100 * KB_IN_BYTES,
					'headers'             => array( 'Accept' => 'application/json' ),
				)
			) : null;
			$answer   = 200 === wp_remote_retrieve_response_code( $response ) ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
			return is_array( $answer ) ? $answer : array();
		};
		$split = static function ( string $url ) {
			$parts = wp_parse_url( $url );
			return array( ( $parts['scheme'] ?? '' ) . '://' . ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ":{$parts['port']}" : '' ), untrailingslashit( $parts['path'] ?? '' ) );
		};

		// A request without a token says where to look.
		$response  = wp_safe_remote_post(
			$server,
			array(
				'timeout'             => 10,
				'redirection'         => 0,
				'limit_response_size' => 100 * KB_IN_BYTES,
				'headers'             => array(
					'Accept'       => 'application/json, text/event-stream',
					'Content-Type' => 'application/json',
				),
				'body'                => '{"jsonrpc":"2.0","id":1,"method":"tools/list"}',
			)
		);
		$challenge = wp_remote_retrieve_header( $response, 'www-authenticate' );
		$challenge = is_array( $challenge ) ? implode( ', ', $challenge ) : (string) $challenge;

		list( $origin, $path ) = $split( $server );
		$places                = array( "$origin/.well-known/oauth-protected-resource$path", "$origin/.well-known/oauth-protected-resource" );
		if ( preg_match( '/resource_metadata="([^"]+)"/', $challenge, $match ) ) {
			array_unshift( $places, $match[1] );
		}
		$resource = array();
		foreach ( array_unique( $places ) as $place ) {
			$resource = $get( $place );
			// It has to be about this server, or about all of its host.
			$is_this = is_string( $resource['resource'] ?? null )
				&& ( untrailingslashit( $resource['resource'] ) === untrailingslashit( $server ) || untrailingslashit( $resource['resource'] ) === $origin );
			if ( $is_this && is_string( $resource['authorization_servers'][0] ?? null ) ) {
				break;
			}
			$resource = array();
		}
		$issuer = $resource['authorization_servers'][0] ?? $origin;

		list( $origin, $path ) = $split( $issuer );
		foreach ( array_unique( array( "$origin/.well-known/oauth-authorization-server$path", "$origin/.well-known/openid-configuration$path", "$origin$path/.well-known/openid-configuration" ) ) as $place ) {
			$found = $get( $place );
			if ( ! is_string( $found['issuer'] ?? null ) || untrailingslashit( $found['issuer'] ) !== untrailingslashit( $issuer ) || ! in_array( 'S256', (array) ( $found['code_challenge_methods_supported'] ?? array() ), true ) ) {
				continue;
			}
			$addresses = array(
				'authorize_url' => $found['authorization_endpoint'] ?? '',
				'token_url'     => $found['token_endpoint'] ?? '',
				'revoke_url'    => $found['revocation_endpoint'] ?? '',
				'register_url'  => $found['registration_endpoint'] ?? '',
			);
			foreach ( $addresses as $key => $url ) {
				$is_local = 'authorize_url' === $key && 'local' === wp_get_environment_type() && is_string( $url ) && preg_match( '#^http://localhost(:\d+)?/#', $url );
				if ( ! $is_local && ( ! is_string( $url ) || ! preg_match( '#^https://[^/@?\\#]+/[^\\#]*$#D', $url ) ) ) {
					$addresses[ $key ] = '';
				}
			}
			if ( '' === $addresses['authorize_url'] || '' === $addresses['token_url'] ) {
				return null;
			}
			$methods = (array) ( $found['token_endpoint_auth_methods_supported'] ?? array( 'client_secret_basic' ) );
			return $addresses + array(
				'resource'         => $resource['resource'] ?? $server,
				'issuer'           => $found['issuer'],
				'accepts_document' => ! empty( $found['client_id_metadata_document_supported'] ) && in_array( 'none', $methods, true ),
				'client_auth'      => in_array( 'client_secret_post', $methods, true ) ? 'post' : 'basic',
				'sends_issuer'     => ! empty( $found['authorization_response_iss_parameter_supported'] ),
				'accepts_none'     => in_array( 'none', $methods, true ),
			);
		}
		return null;
	}

	/**
	 * Introduces the site to a service, so that nobody has to register an app.
	 *
	 * @param string $id   The ID of the connector.
	 * @param array  $auth The addresses, see get_addresses().
	 * @return array|null The app, see get_app(). Null when the service does not accept that.
	 */
	private static function introduce_site( string $id, array $auth ): ?array {
		// Each service has its own document, with only the way back from this service. Otherwise, see get_redirect_url().
		$document = rest_url( "wp/v2/connector-client/$id" );
		$is_open  = $auth['accepts_document'] && str_starts_with( $document, 'https://' ) && ! str_contains( $document, '?' ) && 'local' !== wp_get_environment_type();
		if ( $is_open ) {
			// The service reads there who this is.
			self::save_app( $id, $document, '', 'service', $auth['issuer'] );
			return self::get_app( $id );
		}
		// It is registered already there, with this address.
		$stored = get_option( "wp_connector.app.$id" );
		if ( is_array( $stored ) && $stored['issuer'] === $auth['issuer'] && ( $stored['url'] ?? '' ) === self::get_redirect_url( $id ) && ! str_starts_with( $stored['id'], 'https://' ) && self::get_app( $id ) ) {
			return self::get_app( $id );
		}
		if ( '' !== $auth['register_url'] ) {
			$response = wp_safe_remote_post(
				$auth['register_url'],
				array(
					'timeout'             => 15,
					'redirection'         => 0,
					'limit_response_size' => 100 * KB_IN_BYTES,
					'headers'             => array(
						'Accept'       => 'application/json',
						'Content-Type' => 'application/json',
					),
					'body'                => wp_json_encode(
						array(
							'redirect_uris'              => array( self::get_redirect_url( $id ) ),
							'token_endpoint_auth_method' => $auth['accepts_none'] ? 'none' : ( 'post' === $auth['client_auth'] ? 'client_secret_post' : 'client_secret_basic' ),
						) + self::get_client()
					),
				)
			);
			$client   = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( in_array( wp_remote_retrieve_response_code( $response ), array( 200, 201 ), true ) && is_string( $client['client_id'] ?? null ) && '' !== $client['client_id'] ) {
				self::save_app( $id, $client['client_id'], is_string( $client['client_secret'] ?? null ) ? $client['client_secret'] : '', 'service', $auth['issuer'] );
				return self::get_app( $id );
			}
			if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) >= 500 ) {
				return null;
			}
		}
		// From now on, the screen asks for an app.
		update_option( "wp_connector.needs_app.$id", 1, false );
		return null;
	}

	/**
	 * Returns what the site says about itself to services.
	 *
	 * @since 7.3.0
	 *
	 * @return array The data of a client, without its ID and addresses (RFC 7591).
	 */
	public static function get_client(): array {
		return array(
			'client_name'                => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . ' (WordPress)',
			'client_uri'                 => home_url( '/' ),
			'grant_types'                => array( 'authorization_code', 'refresh_token' ),
			'response_types'             => array( 'code' ),
			'token_endpoint_auth_method' => 'none',
		);
	}

	/**
	 * Registers the documents where services read who the site is, one for each connector that needs it.
	 *
	 * @since 7.3.0
	 */
	public static function register_route(): void {
		if ( ! array_filter( wp_get_connectors(), static fn( $connector ) => isset( $connector['authentication']['server'] ) ) ) {
			return;
		}
		register_rest_route(
			'wp/v2',
			'/connector-client/(?P<id>[a-z0-9_-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => static fn( $request ) => isset( wp_get_connectors()[ $request['id'] ]['authentication']['server'] )
					? new WP_REST_Response(
						array(
							'client_id'     => rest_url( "wp/v2/connector-client/{$request['id']}" ),
							'redirect_uris' => array( self::get_redirect_url( $request['id'] ) ),
						) + self::get_client()
					)
					: new WP_Error( 'rest_no_connector', __( 'There is no such service.' ), array( 'status' => 404 ) ),
				// Services read it. It only has what everybody can see on the site, and the address for the way back.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Returns the stored tokens.
	 *
	 * @param string     $id     The ID of the connector.
	 * @param array|null $stored Optional. What was stored about the connection before. By default, the current one.
	 * @return array|null With `access`, `refresh` and `expires`, and for an MCP server also the addresses.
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
	 * @param array    $auth The addresses, see get_addresses().
	 * @param string[] $body The request.
	 * @return array|WP_Error With `access`, `refresh` and `expires`, or an error with a code of wp_ask_connector().
	 */
	private static function request_tokens( string $id, #[SensitiveParameter] array $auth, #[SensitiveParameter] array $body ) {
		if ( isset( $auth['resource'] ) ) {
			$body['resource'] = $auth['resource'];
		}
		$response = self::send( $id, $auth, $auth['token_url'], $body, 15 );
		$status   = (int) wp_remote_retrieve_response_code( $response );
		$answer   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 === $status && is_string( $answer['access_token'] ?? null ) && self::is_bearer( $answer['token_type'] ?? 'bearer' ) ) {
			return array(
				'access'  => $answer['access_token'],
				'refresh' => is_string( $answer['refresh_token'] ?? null ) ? $answer['refresh_token'] : '',
				'expires' => empty( $answer['expires_in'] ) ? 0 : time() + (int) $answer['expires_in'],
			) + ( isset( $auth['resource'] ) ? array( 'app' => self::get_app( $id )['id'] ) + array_intersect_key( $auth, array_flip( array( 'token_url', 'revoke_url', 'resource', 'client_auth' ) ) ) : array() );
		}
		if ( is_wp_error( $response ) && 'connector_no_app' === $response->get_error_code() ) {
			return _wp_get_connector_error( $id, 'refused' );
		}
		$error = is_string( $answer['error'] ?? null ) ? $answer['error'] : '';
		if ( 'invalid_client' === $error || 'unauthorized_client' === $error ) {
			$app = self::get_app( $id );
			if ( 'service' === ( $app['source'] ?? '' ) ) {
				// The service forgot the site, which introduces itself again with the next login.
				delete_option( "wp_connector.app.$id" );
				return _wp_get_connector_error( $id, 'refused' );
			}
			/* translators: %s: Name of a service. */
			return new WP_Error( 'connector_invalid', sprintf( __( '%s does not know the app, or its secret is wrong. An administrator can change that in Settings → Connections.' ), wp_get_connector( $id )['name'] ), array( 'status' => 409 ) );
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
	 * @param array    $auth    What is known about the login: `client_auth`, and the `app` that it was for.
	 * @param string   $url     The address.
	 * @param string[] $body    The request.
	 * @param int      $timeout How many seconds to wait.
	 * @return array|WP_Error The response.
	 */
	private static function send( string $id, #[SensitiveParameter] array $auth, string $url, #[SensitiveParameter] array $body, int $timeout ) {
		$app = self::get_app( $id );
		if ( ! $app ) {
			return new WP_Error( 'connector_no_app', __( 'There is no app for this service.' ) );
		}
		if ( isset( $auth['app'] ) && $auth['app'] !== $app['id'] ) {
			// The site has introduced itself at another login server since then. The secret is only for that one.
			return new WP_Error( 'connector_no_app', __( 'This login is from another app.' ) );
		}
		$headers = array( 'Accept' => 'application/json' );
		if ( 'basic' === ( $auth['client_auth'] ?? 'post' ) && '' !== $app['secret'] ) {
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
add_action( 'rest_api_init', array( 'WP_Connector_Login', 'register_route' ) );
