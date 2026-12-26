<?php
/**
 * Connectors API: WP_Connector_Tools class.
 *
 * @package WordPress
 * @subpackage Connectors
 * @since 7.3.0
 */

/**
 * Calls tools of the MCP server that a service has.
 *
 * These servers are made for AI models, but they are often the only way to use a service without registering an app. So a
 * connector can use some of their tools, as if they were an API. It has to name each one, with what it sends. Nothing else of the
 * server is used: no agent sees its tools, and nobody reads its texts.
 *
 * A server changes without a version. So before a call, a tool has to be what the connector expects: it is there, it accepts
 * what the connector sends and wants nothing more, and a tool for reading still says that it only reads. Otherwise, it is
 * not called. For a tool that writes, WordPress asks the server right before the call. For the others, it does that once an hour.
 *
 * It speaks the version 2026-07-28 of the protocol, and 2025-11-25 with servers that do not know that one.
 *
 * @since 7.3.0
 * @access private
 */
final class WP_Connector_Tools {

	/**
	 * The version of the protocol without sessions.
	 *
	 * @since 7.3.0
	 */
	const VERSION = '2026-07-28';

	/**
	 * The version for older servers.
	 *
	 * @since 7.3.0
	 */
	const OLD_VERSION = '2025-11-25';

	/**
	 * Calls a tool.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id    The ID of the connector.
	 * @param string $name  The name of the tool.
	 * @param array  $input What to send.
	 * @return array|string|WP_Error The answer: an array, when it has data or is JSON, and otherwise its text.
	 */
	public static function call( string $id, string $name, array $input ) {
		$expected = wp_get_connector( $id )['tools'][ $name ] ?? null;
		if ( null === $expected || array_diff( array_keys( $input ), $expected['uses'] ) ) {
			_doing_it_wrong(
				'wp_call_connector_tool',
				/* translators: 1: Name of a tool, 2: ID of a connector. */
				sprintf( __( 'The tool "%1$s", and everything that is sent to it, has to be in "tools" of the connector "%2$s".' ), esc_html( $name ), esc_html( $id ) ),
				'7.3.0'
			);
			return new WP_Error( 'connector_invalid', __( 'The connector did not name this tool.' ) );
		}
		if ( $expected['is_writing'] && empty( $GLOBALS['wp_connector_is_writing'] ) ) {
			_doing_it_wrong( 'wp_call_connector_tool', __( 'Only an ability that writes can use a tool that writes.' ), '7.3.0' );
			return new WP_Error( 'connector_invalid', __( 'This can not change anything in the service.' ) );
		}
		$tools = self::get_all( $id, $expected['is_writing'] );
		if ( is_wp_error( $tools ) ) {
			return $tools;
		}
		$problem = self::get_problem( $id, $name, $expected, $tools[ $name ] ?? null );
		if ( $problem ) {
			return $problem;
		}
		$result = self::send(
			$id,
			'tools/call',
			array(
				'name'      => $name,
				'arguments' => (object) $input,
			),
			self::get_headers_for_input( $tools[ $name ]['inputSchema'], $input )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( 'complete' !== ( $result['resultType'] ?? 'complete' ) ) {
			// It wants to ask a person something, and there is nobody.
			return _wp_get_connector_error( $id, 'invalid' );
		}

		$texts  = array_column( array_filter( (array) ( $result['content'] ?? array() ), static fn( $part ) => 'text' === ( $part['type'] ?? '' ) && is_string( $part['text'] ?? null ) ), 'text' );
		$text   = implode( "\n", $texts );
		$answer = $result['structuredContent'] ?? json_decode( $text, true );
		$answer = is_array( $answer ) ? $answer : $text;
		if ( ! empty( $result['isError'] ) ) {
			return _wp_get_connector_error( $id, 'invalid', array( 'response' => $answer ) );
		}
		if ( $expected['is_writing'] ) {
			$GLOBALS['wp_connector_has_written'] = 1;
		}
		return $answer;
	}

	/**
	 * Checks all tools that a connector has named.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id The ID of the connector.
	 * @return true|WP_Error Whether all of them are as expected.
	 */
	public static function check( string $id ) {
		$tools = self::get_all( $id, true );
		if ( is_wp_error( $tools ) ) {
			return $tools;
		}
		foreach ( wp_get_connector( $id )['tools'] as $name => $expected ) {
			$problem = self::get_problem( $id, $name, $expected, $tools[ $name ] ?? null );
			if ( $problem ) {
				return $problem;
			}
		}
		return true;
	}

	/**
	 * Says why a tool can not be called.
	 *
	 * @param string     $id       The ID of the connector.
	 * @param string     $name     The name of the tool.
	 * @param array      $expected What the connector says about it: `uses` and `is_writing`.
	 * @param array|null $tool     What the server says about it. Null when it has no such tool.
	 * @return WP_Error|null The problem. Null when there is none.
	 */
	private static function get_problem( string $id, string $name, array $expected, ?array $tool ): ?WP_Error {
		$why = '';
		if ( ! $tool ) {
			$why = 'It is not there.';
		} elseif ( ! $expected['is_writing'] && true !== ( $tool['annotations']['readOnlyHint'] ?? null ) ) {
			$why = 'It does not say that it only reads.';
		} elseif ( $expected['is_writing'] && true === ( $tool['annotations']['destructiveHint'] ?? null ) ) {
			$why = 'It says that it can destroy something.';
		} else {
			$known = array_keys( $tool['inputSchema']['properties'] );
			$gone  = array_diff( $expected['uses'], $known );
			$new   = array_diff( $tool['inputSchema']['required'], $expected['uses'] );
			if ( $gone ) {
				$why = 'It does not know: ' . implode( ', ', $gone );
			} elseif ( $new ) {
				// These are texts of the server, and an agent could read them. So only what looks like a name.
				$names = array_filter( $new, static fn( $name ) => 1 === preg_match( '/^[A-Za-z0-9_.-]{1,64}$/D', $name ) );
				$why   = 'It also needs: ' . implode( ', ', $names ? $names : array( 'something without a proper name' ) );
			}
		}
		if ( '' === $why ) {
			return null;
		}
		return new WP_Error(
			'connector_changed',
			/* translators: %s: Name of a service. */
			sprintf( __( '%s works in another way now, so WordPress does not use it. Update the plugin for it.' ), wp_get_connector( $id )['name'] ),
			array(
				'status' => 409,
				// For the maker of the plugin. _wp_call_connector() takes it out, so that no agent gets it.
				'detail' => sanitize_text_field( "$name: $why" ),
			)
		);
	}

	/**
	 * Returns the tools of the server.
	 *
	 * @param string $id       The ID of the connector.
	 * @param bool   $is_fresh Optional. Whether to ask again. Default false.
	 * @return array[]|WP_Error The tools, by name.
	 */
	private static function get_all( string $id, bool $is_fresh = false ) {
		$cache = _wp_get_connector_cache_key( $id, 'tools', array() );
		$tools = $is_fresh ? false : get_transient( $cache );
		if ( is_array( $tools ) ) {
			return $tools;
		}
		$tools  = array();
		$named  = wp_get_connector( $id )['tools'];
		$cursor = null;
		$ttl    = HOUR_IN_SECONDS;
		for ( $page = 0; $page < 20; $page++ ) {
			$result = self::send( $id, 'tools/list', array_filter( array( 'cursor' => $cursor ) ) );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			foreach ( (array) ( $result['tools'] ?? array() ) as $tool ) {
				// Everything else of the server stays unknown.
				if ( is_string( $tool['name'] ?? null ) && isset( $named[ $tool['name'] ] ) ) {
					$properties             = $tool['inputSchema']['properties'] ?? null;
					$required               = $tool['inputSchema']['required'] ?? null;
					$tools[ $tool['name'] ] = array(
						'inputSchema' => array(
							'properties' => is_array( $properties ) ? $properties : array(),
							// What is no name can not be sent, so the tool is not called then.
							'required'   => array_map( static fn( $name ) => is_string( $name ) ? $name : '?', array_values( (array) $required ) ),
						),
						'annotations' => (array) ( $tool['annotations'] ?? array() ),
					);
				}
			}
			if ( is_numeric( $result['ttlMs'] ?? null ) ) {
				$ttl = min( $ttl, max( MINUTE_IN_SECONDS, (int) ( $result['ttlMs'] / 1000 ) ) );
			}
			$cursor = $result['nextCursor'] ?? null;
			if ( ! is_string( $cursor ) || '' === $cursor ) {
				break;
			}
		}
		set_transient( $cache, $tools, $ttl );
		return $tools;
	}

	/**
	 * Returns what the server wants to have in headers, too.
	 *
	 * @param array $schema The schema of the input.
	 * @param array $input  The input.
	 * @return string[] The headers.
	 */
	private static function get_headers_for_input( array $schema, array $input ): array {
		$headers = array();
		foreach ( (array) ( $schema['properties'] ?? array() ) as $name => $property ) {
			$value = $input[ $name ] ?? null;
			if ( is_array( $value ) && isset( $property['properties'] ) ) {
				$headers += self::get_headers_for_input( $property, $value );
			} elseif ( is_scalar( $value ) && is_string( $property['x-mcp-header'] ?? null ) && preg_match( '/^[A-Za-z0-9-]+$/D', $property['x-mcp-header'] ) ) {
				$headers[ 'Mcp-Param-' . $property['x-mcp-header'] ] = self::encode_header( is_bool( $value ) ? wp_json_encode( $value ) : (string) $value );
			}
		}
		return $headers;
	}

	/**
	 * Makes a text safe for a header, in the way of the protocol.
	 *
	 * @param string $value The text.
	 * @return string The value of the header.
	 */
	private static function encode_header( string $value ): string {
		return preg_match( '/^[\x21-\x7E]([\x20-\x7E]*[\x21-\x7E])?$/D', $value ) && ! str_starts_with( $value, '=?base64?' )
			? $value
			: '=?base64?' . base64_encode( $value ) . '?='; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The format of the protocol.
	}

	/**
	 * Sends a request to the server.
	 *
	 * @param string   $id      The ID of the connector.
	 * @param string   $method  The method of the protocol.
	 * @param array    $params  Its parameters.
	 * @param string[] $headers Optional. More headers. Default empty array.
	 * @return array|WP_Error The result.
	 */
	private static function send( string $id, string $method, array $params, array $headers = array() ) {
		$memory  = 'wp_connector_server_' . _wp_get_connection_name( $id );
		$session = get_transient( $memory );
		if ( ! is_array( $session ) ) {
			$response = self::post_new( $id, $method, $params, $headers );
			$status   = wp_remote_retrieve_response_code( $response );
			$error    = self::parse( $response )['error'] ?? null;
			// -32022: it does not know this version. Other errors of this version are not a reason to try the old one.
			$is_old = in_array( $status, array( 400, 404, 405, 406 ), true ) && ( ! $error || ! in_array( $error['code'] ?? 0, array( -32020, -32021 ), true ) );
			if ( false === $session && $is_old ) {
				$session = self::open_session( $id );
				if ( is_array( $session ) ) {
					set_transient( $memory, $session, DAY_IN_SECONDS );
				}
			} elseif ( false === $session && $status < 300 ) {
				set_transient( $memory, 'none', DAY_IN_SECONDS );
			}
			if ( ! is_array( $session ) ) {
				return self::read( $id, $response );
			}
		}

		$response = self::post_old( $id, $method, $params, $session );
		if ( 404 === wp_remote_retrieve_response_code( $response ) ) {
			// The session ended.
			$session = self::open_session( $id );
			if ( ! is_array( $session ) ) {
				delete_transient( $memory );
				return self::read( $id, $response );
			}
			set_transient( $memory, $session, DAY_IN_SECONDS );
			$response = self::post_old( $id, $method, $params, $session );
		}
		return self::read( $id, $response );
	}

	/**
	 * Sends a request in the version without sessions.
	 *
	 * @param string   $id      The ID of the connector.
	 * @param string   $method  The method of the protocol.
	 * @param array    $params  Its parameters.
	 * @param string[] $headers More headers.
	 * @return array|WP_Error The response.
	 */
	private static function post_new( string $id, string $method, array $params, array $headers ) {
		$params['_meta'] = array(
			'io.modelcontextprotocol/protocolVersion'    => self::VERSION,
			'io.modelcontextprotocol/clientCapabilities' => (object) array(),
			'io.modelcontextprotocol/clientInfo'         => self::get_info(),
		);
		$headers        += array(
			'MCP-Protocol-Version' => self::VERSION,
			'Mcp-Method'           => $method,
		) + ( isset( $params['name'] ) ? array( 'Mcp-Name' => self::encode_header( $params['name'] ) ) : array() );
		return self::post( $id, compact( 'method', 'params' ) + array( 'id' => 1 ), $headers );
	}

	/**
	 * Sends a request in the older version.
	 *
	 * @param string $id      The ID of the connector.
	 * @param string $method  The method of the protocol.
	 * @param array  $params  Its parameters.
	 * @param array  $session The session: `version` and `id`.
	 * @return array|WP_Error The response.
	 */
	private static function post_old( string $id, string $method, array $params, array $session ) {
		return self::post( $id, compact( 'method' ) + array( 'params' => (object) $params ) + array( 'id' => 1 ), self::get_headers_of_session( $session ) );
	}

	/**
	 * Starts a session in the older version.
	 *
	 * @param string $id The ID of the connector.
	 * @return array|null The session: `version` and `id`. Null when the server does not want one.
	 */
	private static function open_session( string $id ): ?array {
		$response = self::post(
			$id,
			array(
				'id'     => 1,
				'method' => 'initialize',
				'params' => array(
					'protocolVersion' => self::OLD_VERSION,
					'capabilities'    => (object) array(),
					'clientInfo'      => self::get_info(),
				),
			),
			array()
		);
		$version  = self::parse( $response )['result']['protocolVersion'] ?? null;
		if ( ! in_array( $version, array( self::OLD_VERSION, '2025-06-18', '2025-03-26' ), true ) ) {
			return null;
		}
		$session = array(
			'version' => $version,
			'id'      => (string) wp_remote_retrieve_header( $response, 'mcp-session-id' ),
		);
		self::post( $id, array( 'method' => 'notifications/initialized' ), self::get_headers_of_session( $session ) );
		return $session;
	}

	/**
	 * Returns the headers for a session.
	 *
	 * @param array $session The session.
	 * @return string[] The headers.
	 */
	private static function get_headers_of_session( array $session ): array {
		return array( 'MCP-Protocol-Version' => $session['version'] ) + ( '' === $session['id'] ? array() : array( 'Mcp-Session-Id' => $session['id'] ) );
	}

	/**
	 * Returns what WordPress says about itself. Nothing in it is about the site.
	 *
	 * @return string[] The name and the version.
	 */
	private static function get_info(): array {
		return array(
			'name'    => 'WordPress',
			'version' => '1',
		);
	}

	/**
	 * Sends a message.
	 *
	 * @param string   $id      The ID of the connector.
	 * @param array    $message The message.
	 * @param string[] $headers The headers.
	 * @return array|WP_Error The response.
	 */
	private static function post( string $id, array $message, array $headers ) {
		return _wp_send_connector_request(
			$id,
			wp_get_connector( $id )['authentication']['server'],
			array(
				'method'     => 'POST',
				// A tool that writes says it itself, see call().
				'is_reading' => true,
				'timeout'    => 30,
				'headers'    => $headers + array( 'Accept' => 'application/json, text/event-stream' ),
				'body'       => array( 'jsonrpc' => '2.0' ) + $message,
			)
		);
	}

	/**
	 * Returns the answer in a response, which can also be a stream of events that has ended.
	 *
	 * @param array|WP_Error $response The response.
	 * @return array|null The message with `result` or `error`.
	 */
	private static function parse( $response ): ?array {
		$body = wp_remote_retrieve_body( $response );
		if ( ! str_contains( (string) wp_remote_retrieve_header( $response, 'content-type' ), 'text/event-stream' ) ) {
			$message = json_decode( $body, true );
			return is_array( $message ) ? $message : null;
		}
		foreach ( preg_split( '/(\r\n|\r|\n){2}/', $body ) as $event ) {
			preg_match_all( '/^data:[ ]?(.*)$/m', str_replace( "\r", '', $event ), $lines );
			$message = json_decode( implode( "\n", $lines[1] ), true );
			// Before the answer, there can be others, such as how far it is.
			if ( isset( $message['id'] ) && ( isset( $message['result'] ) || isset( $message['error'] ) ) ) {
				return $message;
			}
		}
		return null;
	}

	/**
	 * Returns the result in a response, or an error with a code of wp_ask_connector().
	 *
	 * @param string         $id       The ID of the connector.
	 * @param array|WP_Error $response The response.
	 * @return array|WP_Error The result.
	 */
	private static function read( string $id, $response ) {
		$status = is_wp_error( $response ) ? 0 : wp_remote_retrieve_response_code( $response );
		if ( $status < 200 || $status >= 300 ) {
			$error = _wp_read_connector_response( $id, $response );
			return is_wp_error( $error ) ? $error : _wp_get_connector_error( $id, 'failed' );
		}
		$message = self::parse( $response );
		if ( isset( $message['result'] ) && is_array( $message['result'] ) ) {
			return $message['result'];
		}
		return _wp_get_connector_error( $id, isset( $message['error'] ) ? 'invalid' : 'failed', array( 'response' => $message['error'] ?? null ) );
	}
}
