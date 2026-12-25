<?php
/**
 * HTTP API: WP_Public_Request class
 *
 * @package WordPress
 * @subpackage HTTP
 * @since 7.3.0
 */

/**
 * Asks another server for something, when the address comes from somebody who must not get into the network of the site.
 *
 * `wp_safe_remote_get()` looks up the host, checks it, and gives its name to cURL, which looks it up again. The second
 * answer can be another one, and WordPress never looks at the IPv6 addresses. Here, all addresses of the host have to
 * be public, and the request goes to one of these.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Public_Request {

	/**
	 * How long to wait for a connection, in seconds.
	 *
	 * @since 7.3.0
	 */
	private const CONNECT_TIMEOUT = 5;

	/**
	 * Checks if such a request is possible.
	 *
	 * It has to connect to exactly the address that it has checked. That needs cURL, and does not work with a
	 * proxy, which looks up the host again.
	 *
	 * @since 7.3.0
	 *
	 * @return bool Whether it is.
	 */
	public static function is_supported() {
		$proxy = new WP_HTTP_Proxy();
		// Without TLS in cURL, WordPress would use another way for the request, which looks up the host again.
		return function_exists( 'curl_init' ) && function_exists( 'curl_exec' ) && defined( 'CURLOPT_RESOLVE' )
			&& ( curl_version()['features'] & CURL_VERSION_SSL )
			&& ! $proxy->is_enabled()
			&& ! ( defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL );
	}

	/**
	 * Sends a request.
	 *
	 * @since 7.3.0
	 *
	 * @param string $url  The address.
	 * @param array  $args {
	 *     Optional. Arguments of `wp_safe_remote_get()`, with some differences.
	 *
	 *     @type float $timeout             How long all of it can take, also with redirects. Default 5.
	 *     @type int   $redirection         How many redirects to follow. Each one is checked like the address. Default 0.
	 *     @type int   $limit_response_size Size of the answer in bytes. The connection ends when there is more.
	 * }
	 * @return array|WP_Error The response, or an error. It says nothing about the network of the site.
	 */
	public static function get( $url, array $args = array() ) {
		$error = new WP_Error( 'request_failed', __( 'The address could not be loaded. It has to be public.' ) );
		if ( ! self::is_supported() ) {
			return new WP_Error( 'request_not_supported', __( 'This site can not load anything from other servers in a safe way.' ) );
		}

		$args += array(
			'timeout'     => 5,
			'redirection' => 0,
			'user-agent'  => 'WordPress',
		);
		$start   = microtime( true );
		$seconds = $args['timeout'];
		for ( $steps = (int) $args['redirection']; $steps >= 0; --$steps ) {
			$addresses = $seconds > 0 ? self::get_addresses_of_url( $url ) : array();
			if ( ! $addresses ) {
				return $error;
			}
			$response = self::send( $url, $addresses, compact( 'seconds' ) + $args );
			if ( is_wp_error( $response ) ) {
				return 'response_too_large' === $response->get_error_code() ? $response : $error;
			}
			$location = wp_remote_retrieve_header( $response, 'location' );
			if ( ! $args['redirection'] || ! is_string( $location ) || '' === $location || ! in_array( wp_remote_retrieve_response_code( $response ), array( 301, 302, 303, 307, 308 ), true ) ) {
				return $response;
			}
			$url     = WP_Http::make_absolute_url( $location, $url );
			$seconds = $args['timeout'] - ( microtime( true ) - $start );
		}
		return $error;
	}

	/**
	 * Returns where a request can go to.
	 *
	 * @since 7.3.0
	 *
	 * @param string $url The address.
	 * @return string[] The IP addresses. Empty if it can not be sent.
	 */
	private static function get_addresses_of_url( $url ) {
		$parts = preg_match( '/[^\x21-\x7E]/', $url ) ? false : wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) || 0 === ( $parts['port'] ?? null ) || ! wp_http_validate_url( $url ) ) {
			return array();
		}
		$host = strtolower( $parts['host'] );
		// cURL has to use exactly this name, or it looks it up again. So there is no dot at the end, and no IP address.
		if ( ! preg_match( '/^[a-z0-9.-]+\.[a-z][a-z0-9-]*$/D', $host ) ) {
			return array();
		}
		// A web server can show more to itself than to others. The same goes for the other sites of a network.
		$own = array_map( static fn( $url ) => strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ), array( home_url(), site_url() ) );
		if ( in_array( $host, $own, true ) || ( is_multisite() && ms_allowed_http_request_hosts( false, $host ) ) ) {
			return array();
		}
		return self::get_public_addresses( $host );
	}

	/**
	 * Sends a request to one of these IP addresses.
	 *
	 * @since 7.3.0
	 *
	 * @param string   $url       The address.
	 * @param string[] $addresses The IP addresses of its host.
	 * @param array    $args      Arguments, with the `seconds` that are left.
	 * @return array|WP_Error The response.
	 */
	private static function send( $url, array $addresses, array $args ) {
		$parts        = wp_parse_url( $url );
		$port         = $parts['port'] ?? ( 'https' === strtolower( $parts['scheme'] ) ? 443 : 80 );
		$limit        = (int) ( $args['limit_response_size'] ?? 0 );
		$is_too_large = false;
		$pin          = static function ( $handle ) use ( $parts, $port, $addresses, $limit, &$is_too_large ) {
			curl_setopt( $handle, CURLOPT_RESOLVE, array( "{$parts['host']}:$port:" . implode( ',', $addresses ) ) );
			// Without this, cURL uses a proxy from the environment of the server.
			curl_setopt( $handle, CURLOPT_PROXY, '' );
			curl_setopt( $handle, CURLOPT_CONNECTTIMEOUT, self::CONNECT_TIMEOUT );
			if ( $limit ) {
				// WordPress only stops writing at the limit, and an endless answer keeps PHP busy until the time is over.
				curl_setopt( $handle, CURLOPT_NOPROGRESS, false );
				curl_setopt(
					$handle,
					CURLOPT_PROGRESSFUNCTION,
					static function ( $handle, $expected, $loaded ) use ( $limit, &$is_too_large ) {
						$is_too_large = $loaded > $limit;
						return (int) $is_too_large;
					}
				);
			}
		};
		// A plugin can choose another way for all requests, where the IP addresses do not count.
		$use_curl = static function ( &$url, &$headers, &$data, &$type, &$options ) {
			$options['transport'] = WpOrg\Requests\Transport\Curl::class;
		};
		add_action( 'http_api_curl', $pin, PHP_INT_MAX );
		add_action( 'requests-requests.before_request', $use_curl, PHP_INT_MAX, 5 );
		try {
			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'     => $args['seconds'],
					'redirection' => 0,
				) + array_diff_key( $args, array( 'seconds' => true ) )
			);
		} finally {
			remove_action( 'http_api_curl', $pin, PHP_INT_MAX );
			remove_action( 'requests-requests.before_request', $use_curl, PHP_INT_MAX );
		}
		return $is_too_large ? new WP_Error( 'response_too_large', __( 'The answer of the other server is too large.' ) ) : $response;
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
		$addresses = array_merge( $ipv4, $ipv6 );
		return $addresses && self::has_own_address( $addresses ) ? array() : $addresses;
	}

	/**
	 * Checks if one of these IP addresses belongs to the site or its host, although it is public.
	 *
	 * A name of somebody else can lead to the server of the site, which can show more to itself than to others. Behind a
	 * load balancer, WordPress does not know all of its addresses.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $addresses The IP addresses.
	 * @return bool Whether there is one.
	 */
	private static function has_own_address( array $addresses ) {
		$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$ipv4    = gethostbynamel( $host );
		$records = function_exists( 'dns_get_record' ) ? @dns_get_record( $host, DNS_AAAA ) : array();
		$own     = array_merge(
			// Azure answers its virtual machines at the first one.
			array( '168.63.129.16', $_SERVER['SERVER_ADDR'] ?? '' ),
			$ipv4 ? $ipv4 : array(),
			array_column( $records ? $records : array(), 'ipv6' )
		);
		// The same IPv6 address can be written in several ways.
		$get_bytes = static function ( $address ) {
			$address = trim( $address, '[]' );
			return filter_var( $address, FILTER_VALIDATE_IP ) ? inet_pton( $address ) : '';
		};
		return (bool) array_intersect( array_map( $get_bytes, $addresses ), array_filter( array_map( $get_bytes, $own ) ) );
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
}
