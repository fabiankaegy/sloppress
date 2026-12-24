<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use function in_array, is_array, is_string, sprintf;

/**
 * Connects `fetch()` to WordPress, so that the filters of its HTTP API also work for components.
 *
 * Without the curl extension, WordPress sends the request, one after the other.
 *
 * @phpstan-type Sent array{ url: string, method: string, headers: list<array{0: string, 1: string}>, body: ?string, options: array<int, mixed> }
 */
final class Http {
	public static function isActive(): bool {
		return function_exists( 'apply_filters' );
	}

	/** Returns the URL that relative URLs belong to. */
	public static function base(): string {
		return home_url( '/' );
	}

	/**
	 * Applies the filters and the settings of the site.
	 *
	 * @param array      $sent The request, see `Sent`.
	 * @param array|null $args The arguments of the request that redirects to this one, which the filters already changed.
	 * @return array The request with its `args`, an `error`, or a `response` with its `content`.
	 */
	public static function prepare( array $sent, ?array $args ): array {
		$url         = $sent['url'];
		$is_redirect = null !== $args;
		if ( $is_redirect ) {
			$args['method'] = $sent['method'];
			$args['body']   = $sent['body'];
		} else {
			$headers = array();
			foreach ( $sent['headers'] as [ $name, $value ] ) {
				$headers[ $name ] = isset( $headers[ $name ] ) ? "$headers[$name], $value" : $value;
			}
			/** This filter is documented in wp-includes/class-wp-http.php */
			$agent = apply_filters( 'http_headers_useragent', 'WordPress/' . get_bloginfo( 'version' ) . '; ' . get_bloginfo( 'url' ), $url );
			$args  = array(
				'method'              => $sent['method'],
				/** This filter is documented in wp-includes/class-wp-http.php */
				'timeout'             => apply_filters( 'http_request_timeout', 30, $url ),
				'redirection'         => 20,
				'httpversion'         => '1.1',
				'user-agent'          => $headers['user-agent'] ?? $agent,
				/** This filter is documented in wp-includes/class-wp-http.php */
				'reject_unsafe_urls'  => apply_filters( 'http_request_reject_unsafe_urls', false, $url ),
				'blocking'            => true,
				'headers'             => $headers,
				'cookies'             => array(),
				'body'                => $sent['body'],
				'compress'            => false,
				'decompress'          => true,
				'sslverify'           => true,
				'sslcertificates'     => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
				'stream'              => false,
				'filename'            => null,
				'limit_response_size' => null,
			);
			if ( ! function_exists( 'curl_multi_init' ) ) {
				return self::response( wp_remote_request( $url, $args ) );
			}
			/** This filter is documented in wp-includes/class-wp-http.php */
			$args = apply_filters( 'http_request_args', $args, $url );
			/** This filter is documented in wp-includes/class-wp-http.php */
			$response = apply_filters( 'pre_http_request', false, $args, $url );
			if ( false !== $response ) {
				return self::response( $response );
			}
		}

		$http = _wp_http_get_object();
		if ( $args['reject_unsafe_urls'] && ! wp_http_validate_url( $url ) ) {
			return array( 'error' => __( 'A valid URL was not provided.' ) );
		}
		if ( $http->block_request( $url ) ) {
			/* translators: %s: URL to which the HTTP request was blocked. */
			return array( 'error' => sprintf( __( 'User has blocked requests through HTTP to the URL: %s.' ), $url ) );
		}

		if ( ! $is_redirect ) {
			$sent['method']  = $args['method'];
			$sent['body']    = is_array( $args['body'] ) ? http_build_query( $args['body'], '', '&' ) : $args['body'];
			$sent['headers'] = array();
			foreach ( is_array( $args['headers'] ) ? $args['headers'] : \WP_Http::processHeaders( $args['headers'] )['headers'] as $name => $value ) {
				$sent['headers'][] = array( strtolower( $name ), (string) $value );
			}
		}
		if ( ! in_array( 'user-agent', array_column( $sent['headers'], 0 ), true ) ) {
			$sent['headers'][] = array( 'user-agent', $args['user-agent'] );
		}

		/** This filter is documented in wp-includes/class-wp-http.php */
		$verify = apply_filters( 'https_ssl_verify', $args['sslverify'] ? $args['sslcertificates'] : false, $url );

		$sent['options'] = array(
			CURLOPT_LOW_SPEED_TIME => (int) ceil( (float) $args['timeout'] ),
			CURLOPT_CONNECTTIMEOUT => (int) ceil( (float) $args['timeout'] ),
		) + match ( true ) {
			false === $verify => array(
				CURLOPT_SSL_VERIFYHOST => 0,
				CURLOPT_SSL_VERIFYPEER => false,
			),
			is_string( $verify ) => array( CURLOPT_CAINFO => $verify ),
			default => array(),
		};

		$proxy = new \WP_HTTP_Proxy();
		if ( $proxy->is_enabled() && $proxy->send_through_proxy( $url ) ) {
			$sent['options'] += array(
				CURLOPT_PROXYTYPE => CURLPROXY_HTTP,
				CURLOPT_PROXY     => $proxy->host(),
				CURLOPT_PROXYPORT => (int) $proxy->port(),
			) + ( $proxy->use_authentication() ? array(
				CURLOPT_PROXYAUTH    => CURLAUTH_ANY,
				CURLOPT_PROXYUSERPWD => $proxy->authentication(),
			) : array() );
		}

		$sent['configure'] = static function ( \CurlHandle $handle ) use ( $args, $url ): void {
			/** This action is documented in wp-includes/class-wp-http-requests-hooks.php */
			do_action_ref_array( 'http_api_curl', array( &$handle, $args, $url ) );
		};
		$sent['args'] = $args;
		return $sent;
	}

	/** Tells whether something in WordPress needs the complete response, which cannot arrive in parts then. */
	public static function needsAll(): bool {
		return has_filter( 'http_response' ) || has_action( 'http_api_debug' );
	}

	/**
	 * Lets plugins see and change a complete response.
	 *
	 * @param array                                   $args     The arguments of the request.
	 * @param array{0: int, 1: string, 2: list<array>} $response The status, its text and the headers.
	 * @return array An `error`, or a `response` with its `content`.
	 */
	public static function finish( string $url, array $args, array $response, string $content ): array {
		$headers = array();
		$cookies = array();
		foreach ( $response[2] as [ $name, $value ] ) {
			$headers[ $name ] = isset( $headers[ $name ] ) ? array( ...(array) $headers[ $name ], $value ) : $value;
			if ( 'set-cookie' === $name ) {
				$cookies[] = new \WP_Http_Cookie( $value, $url );
			}
		}
		$result = array(
			'headers'  => new \WpOrg\Requests\Utility\CaseInsensitiveDictionary( $headers ),
			'body'     => $content,
			'response' => array(
				'code'    => $response[0],
				'message' => $response[1],
			),
			'cookies'  => $cookies,
			'filename' => null,
		);
		self::debug( $result, $args, $url );
		/** This filter is documented in wp-includes/class-wp-http.php */
		return self::response( apply_filters( 'http_response', $result, $args, $url ) );
	}

	/** Tells plugins that a request failed. */
	public static function fail( string $url, array $args, string $message ): void {
		self::debug( new \WP_Error( 'http_request_failed', $message ), $args, $url );
	}

	private static function debug( array|\WP_Error $response, array $args, string $url ): void {
		/** This action is documented in wp-includes/class-wp-http.php */
		do_action( 'http_api_debug', $response, 'response', 'WpOrg\Requests\Requests', $args, $url );
	}

	/** Converts a response of WordPress. */
	private static function response( mixed $response ): array {
		if ( is_wp_error( $response ) ) {
			return array( 'error' => $response->get_error_message() );
		}
		$headers = array();
		foreach ( wp_remote_retrieve_headers( $response ) as $name => $values ) {
			foreach ( (array) $values as $value ) {
				$headers[] = array( strtolower( $name ), (string) $value );
			}
		}
		return array(
			'response' => array( (int) wp_remote_retrieve_response_code( $response ), (string) wp_remote_retrieve_response_message( $response ), $headers ),
			'content'  => wp_remote_retrieve_body( $response ),
		);
	}
}
