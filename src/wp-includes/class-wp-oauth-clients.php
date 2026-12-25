<?php
/**
 * WP_OAuth_Clients class
 *
 * @package WordPress
 * @subpackage OAuth
 * @since 7.3.0
 */

/**
 * Knows the apps that ask for access, without a list of them.
 *
 * An app says who it is in one of two ways:
 *
 * - **With an address,** where it publishes its name and where codes may go. So the owner of the host has written
 *   that, and the host is what people can trust.
 * - **By registration.** WordPress signs what the app says about itself, and that is its ID. Nothing is
 *   stored, so nobody can fill the database. Nothing has checked the name either.
 *
 * All apps are public clients: they have no secret, and prove with PKCE that a code is theirs.
 *
 * @since 7.3.0
 *
 * @link https://datatracker.ietf.org/doc/draft-ietf-oauth-client-id-metadata-document/
 * @link https://www.rfc-editor.org/rfc/rfc7591
 */
class WP_OAuth_Clients {

	/**
	 * How many bytes the document of an app can have.
	 */
	const MAX_DOCUMENT_SIZE = 5 * KB_IN_BYTES;

	/**
	 * How many addresses for codes an app can have.
	 */
	const MAX_REDIRECT_URIS = 10;

	/**
	 * How many documents the site asks for in five minutes, for each user. It does not count those that it has already.
	 *
	 * The page with the question needs it twice: when it opens, and for the answer.
	 */
	const MAX_REQUESTS = 20;

	/**
	 * How long the ID of a registered app can be. It is part of an address.
	 */
	const MAX_ID_LENGTH = 2048;

	/**
	 * Returns an app.
	 *
	 * Only call it for someone who is logged in, because it can send a request to the host of the app.
	 *
	 * @since 7.3.0
	 *
	 * @param string $client_id The ID.
	 * @return array|WP_Error {
	 *     The app, or why it can not connect.
	 *
	 *     @type string   $id            The ID.
	 *     @type string   $name          The name that it has given itself.
	 *     @type string   $host          The host that has published its details, or an empty string for an app
	 *                                   that has registered itself.
	 *     @type string[] $redirect_uris Where codes may go.
	 * }
	 */
	public static function get( $client_id ) {
		if ( str_starts_with( $client_id, 'https://' ) ) {
			$client = self::get_from_document( $client_id );
		} else {
			$client = self::get_from_registration( $client_id );
		}

		/**
		 * Filters an app that asks for access to the site.
		 *
		 * Return an error to refuse it, for example when a site only wants a few apps that it knows. People
		 * read the message.
		 *
		 * @since 7.3.0
		 *
		 * @param array|WP_Error $client    The app, see WP_OAuth_Clients::get().
		 * @param string         $client_id The ID.
		 */
		return apply_filters( 'wp_oauth_client', $client, $client_id );
	}

	/**
	 * Registers an app (RFC 7591).
	 *
	 * @since 7.3.0
	 *
	 * @param array $metadata What the app says about itself.
	 * @return array|WP_Error The answer for the app.
	 */
	public static function register( $metadata ) {
		$client = self::parse_metadata( $metadata, false );
		if ( is_wp_error( $client ) ) {
			return $client;
		}

		$data = self::encode(
			wp_json_encode(
				array(
					'n' => $client['name'],
					'r' => $client['redirect_uris'],
					't' => time(),
				),
				JSON_UNESCAPED_SLASHES
			)
		);
		$id   = "wp.$data." . self::sign( $data );
		if ( strlen( $id ) > self::MAX_ID_LENGTH ) {
			return new WP_Error( 'invalid_client_metadata', 'The name and the redirect URIs are too long.' );
		}

		return array(
			'client_id'                  => $id,
			'client_id_issued_at'        => time(),
			'client_name'                => $client['name'],
			'redirect_uris'              => $client['redirect_uris'],
			'grant_types'                => array( 'authorization_code', 'refresh_token' ),
			'response_types'             => array( 'code' ),
			'token_endpoint_auth_method' => 'none',
		);
	}

	/**
	 * Checks if a code may go to an address.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $client       The app.
	 * @param string $redirect_uri The address.
	 * @return bool Whether it is one of the app, character by character. Only the port of an app on the computer
	 *              of the user can be another one, because it takes a free one each time (RFC 8252, section 7.3).
	 */
	public static function is_redirect_uri_of( $client, $redirect_uri ) {
		if ( ! self::is_valid_redirect_uri( $redirect_uri ) ) {
			return false;
		}
		$without_port = self::remove_loopback_port( $redirect_uri );
		foreach ( $client['redirect_uris'] as $registered ) {
			if ( $registered === $redirect_uri
				|| ( null !== $without_port && self::remove_loopback_port( $registered ) === $without_port )
			) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Returns the host that gets a code.
	 *
	 * @since 7.3.0
	 *
	 * @param string $redirect_uri The address.
	 * @return string The host, or an empty string for an app on the device of the user.
	 */
	public static function get_redirect_host( $redirect_uri ) {
		return str_starts_with( $redirect_uri, 'https://' ) ? (string) wp_parse_url( $redirect_uri, PHP_URL_HOST ) : '';
	}

	/**
	 * Checks if WordPress can read the document of an app in a safe way.
	 *
	 * It has to connect to exactly the address that it has checked. That needs cURL, and does not work with a
	 * proxy, which looks up the host again. Apps then register themselves.
	 *
	 * @since 7.3.0
	 *
	 * @return bool Whether it can.
	 */
	public static function can_read_documents() {
		$proxy = new WP_HTTP_Proxy();
		// Without TLS in cURL, WordPress would use another way for the request, which looks up the host again.
		return function_exists( 'curl_init' ) && function_exists( 'curl_exec' ) && defined( 'CURLOPT_RESOLVE' )
			&& ( curl_version()['features'] & CURL_VERSION_SSL )
			&& ! $proxy->is_enabled()
			&& ! ( defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL );
	}

	/**
	 * Returns an app that has registered itself.
	 *
	 * @since 7.3.0
	 *
	 * @param string $client_id The ID.
	 * @return array|WP_Error The app.
	 */
	private static function get_from_registration( $client_id ) {
		$parts = explode( '.', $client_id );
		if ( strlen( $client_id ) > self::MAX_ID_LENGTH || 3 !== count( $parts ) || 'wp' !== $parts[0] || ! hash_equals( self::sign( $parts[1] ), $parts[2] ) ) {
			return new WP_Error( 'invalid_client', __( 'This site does not know the app. Remove the connection in the app, and add it again.' ) );
		}
		$data = json_decode( (string) base64_decode( strtr( $parts[1], '-_', '+/' ) ), true );
		return array(
			'id'            => $client_id,
			'name'          => $data['n'],
			'host'          => '',
			'redirect_uris' => $data['r'],
		);
	}

	/**
	 * Returns an app that publishes its details at its ID.
	 *
	 * @since 7.3.0
	 *
	 * @param string $url The ID.
	 * @return array|WP_Error The app.
	 */
	private static function get_from_document( $url ) {
		$unknown = new WP_Error( 'invalid_client', __( 'The address that the app has as its ID is not valid.' ) );
		$parts   = wp_parse_url( $url );
		if ( ! $parts || strlen( $url ) > 512 || preg_match( '/[^\x21-\x7E]/', $url )
			|| isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) || str_contains( $url, '#' )
			|| 443 !== ( $parts['port'] ?? 443 )
			|| '/' === ( $parts['path'] ?? '/' ) || preg_match( '#/(\.|%2e){1,2}(/|$)#i', $parts['path'] )
			|| ! preg_match( '/^[a-z0-9.-]+\.[a-z][a-z0-9-]*$/iD', $parts['host'] ?? '' )
		) {
			return $unknown;
		}
		if ( ! self::can_read_documents() ) {
			return new WP_Error( 'invalid_client', __( 'This site can not read the details of the app.' ) );
		}

		$key    = 'oauth_client_' . md5( $url );
		$client = get_transient( $key );
		if ( is_array( $client ) ) {
			return $client;
		}

		if ( ! self::count_request() ) {
			return new WP_Error( 'temporarily_unavailable', __( 'This site has asked for the details of the app too often. Try again in a few minutes.' ) );
		}
		$response = self::fetch( $url, $parts['host'] );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$body     = wp_remote_retrieve_body( $response );
		$metadata = strlen( $body ) <= self::MAX_DOCUMENT_SIZE ? json_decode( $body, true ) : null;
		if ( 200 !== wp_remote_retrieve_response_code( $response ) || ! is_array( $metadata ) || ( $metadata['client_id'] ?? null ) !== $url ) {
			return new WP_Error( 'invalid_client', __( 'The app has not published its details in the right way.' ) );
		}

		$client = self::parse_metadata( $metadata, true );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		$client = array(
			'id'            => $url,
			'name'          => $client['name'],
			'host'          => strtolower( $parts['host'] ),
			'redirect_uris' => $client['redirect_uris'],
		);

		$seconds = self::get_cache_time( wp_remote_retrieve_header( $response, 'cache-control' ) );
		if ( $seconds ) {
			set_transient( $key, $client, $seconds );
		}
		return $client;
	}

	/**
	 * Returns how long the site can keep a document.
	 *
	 * @since 7.3.0
	 *
	 * @param string|string[] $header The header `Cache-Control`.
	 * @return int Seconds, at most a day. An hour when the header says nothing, and 0 when the site has to ask again.
	 */
	private static function get_cache_time( $header ) {
		$header = strtolower( implode( ',', (array) $header ) );
		if ( preg_match( '/(^|[\s,])(no-store|no-cache)([\s,=]|$)/', $header ) ) {
			return 0;
		}
		if ( preg_match( '/(^|[\s,])max-age\s*=\s*"?(\d+)/', $header, $matches ) ) {
			return (int) min( DAY_IN_SECONDS, (float) $matches[2] );
		}
		return HOUR_IN_SECONDS;
	}

	/**
	 * Counts a request for a document.
	 *
	 * It is for the user and not for the address. An address can have any query, so everyone who can log in could
	 * otherwise fill the database, and one person could use up the requests for an app that others need too.
	 *
	 * @since 7.3.0
	 *
	 * @return bool Whether the site may ask. False after too many requests in the last five minutes.
	 */
	private static function count_request() {
		$key      = 'oauth_client_requests_' . get_current_user_id();
		$requests = get_transient( $key );
		if ( ! is_array( $requests ) || time() >= $requests['until'] ) {
			$requests = array(
				'count' => 0,
				'until' => time() + 5 * MINUTE_IN_SECONDS,
			);
		}
		if ( $requests['count'] >= self::MAX_REQUESTS ) {
			return false;
		}
		++$requests['count'];
		set_transient( $key, $requests, 5 * MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Reads the document of an app, without a way into the network of the site.
	 *
	 * All addresses of the host have to be public, and the request goes to one of these, and not to what another
	 * look at the DNS says. It follows no redirects.
	 *
	 * @since 7.3.0
	 *
	 * @param string $url  The address.
	 * @param string $host The host.
	 * @return array|WP_Error The response.
	 */
	private static function fetch( $url, $host ) {
		$error     = new WP_Error( 'temporarily_unavailable', __( 'The details of the app could not be loaded. Try again later.' ) );
		$addresses = self::get_public_addresses( $host );
		if ( ! $addresses ) {
			return $error;
		}

		$pin = static function ( $handle ) use ( $host, $addresses ) {
			curl_setopt( $handle, CURLOPT_RESOLVE, array( "$host:443:" . implode( ',', $addresses ) ) );
			// Without this, cURL uses a proxy from the environment of the server.
			curl_setopt( $handle, CURLOPT_PROXY, '' );
		};
		add_action( 'http_api_curl', $pin, PHP_INT_MAX );
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => self::MAX_DOCUMENT_SIZE + 1,
				'user-agent'          => 'WordPress',
				'headers'             => array( 'Accept' => 'application/json' ),
			)
		);
		remove_action( 'http_api_curl', $pin, PHP_INT_MAX );
		return is_wp_error( $response ) ? $error : $response;
	}

	/**
	 * Returns the IP addresses of a host, if all of them are public.
	 *
	 * @since 7.3.0
	 *
	 * @param string $host The host.
	 * @return string[] The addresses. Empty when there is none, or one that is not public.
	 */
	private static function get_public_addresses( $host ) {
		$ipv4 = gethostbynamel( $host );
		$ipv4 = $ipv4 ? $ipv4 : array();
		$ipv6 = array();
		foreach ( $ipv4 as $address ) {
			// This knows all special ranges, and has the filter for sites that need one of them.
			if ( ! wp_http_validate_url( "https://$address/" ) ) {
				return array();
			}
		}
		$records = function_exists( 'dns_get_record' ) ? @dns_get_record( $host, DNS_AAAA ) : array();
		foreach ( $records ? $records : array() as $record ) {
			if ( ! self::is_public_ipv6( $record['ipv6'] ?? '' ) ) {
				return array();
			}
			$ipv6[] = '[' . $record['ipv6'] . ']';
		}
		return array_merge( $ipv4, $ipv6 );
	}

	/**
	 * Checks if an IPv6 address is public.
	 *
	 * @since 7.3.0
	 *
	 * @param string $address The address.
	 * @return bool Whether it is in the range for the internet, and in none of its special parts.
	 */
	private static function is_public_ipv6( $address ) {
		$bytes = filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? inet_pton( $address ) : false;
		if ( ! $bytes ) {
			return false;
		}
		$hex = bin2hex( $bytes );
		// All public addresses are in 2000::/3. Not in 2001::/23 (Teredo and others), 2001:db8::/32 and 3fff::/20 (examples), and 2002::/16 (6to4).
		return in_array( $hex[0], array( '2', '3' ), true )
			&& ! preg_match( '/^(2001(0[01]|0db8)|2002|3fff0)/', $hex );
	}

	/**
	 * Checks and cleans what an app says about itself.
	 *
	 * @since 7.3.0
	 *
	 * @param array $metadata    The metadata of the client.
	 * @param bool  $is_document Whether the app has published it. Then nobody reads an answer, so it has to be right.
	 * @return array|WP_Error The `name` and the `redirect_uris`.
	 */
	private static function parse_metadata( $metadata, $is_document ) {
		$name = $metadata['client_name'] ?? '';
		$name = is_string( $name ) ? self::clean_name( $name ) : '';
		if ( '' === $name ) {
			return new WP_Error( 'invalid_client_metadata', __( 'The app does not say its name.' ) );
		}

		$required = array(
			'grant_types'    => 'authorization_code',
			'response_types' => 'code',
		);
		if ( $is_document ) {
			// A registration gets the method that counts in its answer. This one can only be right or wrong.
			$method   = isset( $metadata['token_endpoint_auth_methods_supported'] ) ? 'token_endpoint_auth_methods_supported' : 'token_endpoint_auth_method';
			$required = array( $method => 'none' ) + $required;
		}
		foreach ( $required as $field => $value ) {
			if ( isset( $metadata[ $field ] ) && ! in_array( $value, (array) $metadata[ $field ], true ) ) {
				return new WP_Error( 'invalid_client_metadata', __( 'The app needs a way to log in that this site does not have.' ) );
			}
		}

		$uris = $metadata['redirect_uris'] ?? null;
		$uris = is_array( $uris ) ? array_values( array_filter( $uris, array( __CLASS__, 'is_valid_redirect_uri' ) ) ) : array();
		if ( ! $uris || count( $uris ) > self::MAX_REDIRECT_URIS ) {
			return new WP_Error( 'invalid_redirect_uri', __( 'The app has no address that is safe for the answer.' ) );
		}
		return array(
			'name'          => $name,
			'redirect_uris' => $uris,
		);
	}

	/**
	 * Checks if an address is safe enough for a code.
	 *
	 * It is an https address, one on the computer of the user, or a scheme with the domain of the app, such as
	 * `com.example.app:/done`. Any app can take a scheme without a domain, such as `example://`.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $uri The address.
	 * @return bool Whether it is safe.
	 */
	private static function is_valid_redirect_uri( $uri ) {
		if ( ! is_string( $uri ) || strlen( $uri ) > 512 || preg_match( '/[^\x21-\x7E]|[\\\\"<>^`{|}#]/', $uri ) ) {
			return false;
		}
		if ( preg_match( '#^[a-z][a-z0-9-]*(\.[a-z0-9-]+)+:/#D', $uri ) ) {
			return true;
		}
		$parts = wp_parse_url( $uri );
		if ( ! $parts || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || str_contains( $parts['host'], '@' ) ) {
			return false;
		}
		return str_starts_with( $uri, 'https://' ) || null !== self::remove_loopback_port( $uri );
	}

	/**
	 * Returns an address on the computer of the user without its port.
	 *
	 * @since 7.3.0
	 *
	 * @param string $uri The address.
	 * @return string|null The address, or null when it is somewhere else.
	 */
	private static function remove_loopback_port( $uri ) {
		if ( ! preg_match( '#^(http://(?:127\.0\.0\.1|\[::1\]|localhost))(?::[0-9]{1,5})?((?:[/?].*)?)$#D', $uri, $matches ) ) {
			return null;
		}
		return $matches[1] . $matches[2];
	}

	/**
	 * Returns a name that can not pretend to be something else on the screen.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name The name from the app.
	 * @return string One line of at most 60 characters, without markup and invisible characters.
	 */
	private static function clean_name( $name ) {
		$name = wp_strip_all_tags( wp_check_invalid_utf8( $name ), true );
		// Control characters, and those that change the direction or have no width.
		$name = preg_replace( '/[\p{C}\p{Zl}\p{Zp}]+/u', '', $name );
		$name = trim( preg_replace( '/\s+/u', ' ', (string) $name ) );
		return mb_substr( $name, 0, 60 );
	}

	/**
	 * Signs the data of an app.
	 *
	 * @since 7.3.0
	 *
	 * @param string $data The data.
	 * @return string The signature.
	 */
	private static function sign( $data ) {
		return self::encode( hash_hmac( 'sha256', 'oauth_client|' . wp_get_oauth_issuer() . '|' . $data, wp_salt( 'auth' ), true ) );
	}

	/**
	 * Encodes data for an address.
	 *
	 * @since 7.3.0
	 *
	 * @param string $data The data.
	 * @return string The text.
	 */
	private static function encode( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}
}
