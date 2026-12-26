<?php
/**
 * Plugin Name: OAuth resource
 * Description: Two routes that accept access tokens. The first one speaks enough of MCP for a real client.
 *
 * It is for `tests/e2e/specs/oauth.test.js`, and to try the authorization server with an app.
 */

add_action(
	'wp_protected_resources_init',
	static function () {
		wp_register_protected_resource(
			'/oauth-test/v1/a',
			array(
				'title'          => 'Assistant tools',
				'scope_callback' => static fn( $request ) => 'change' === ( $request->get_json_params()['params']['name'] ?? '' ) ? 'write' : 'read',
			)
		);
		wp_register_protected_resource( '/oauth-test/v1/b', array( 'title' => 'Something else' ) );
	}
);

// Something that is not the REST API, and says who is logged in.
add_action( 'wp_ajax_nopriv_oauth_test', static fn() => wp_send_json( array( 'user' => '' ) ) );
add_action( 'wp_ajax_oauth_test', static fn() => wp_send_json( array( 'user' => wp_get_current_user()->user_login ) ) );
add_action( 'send_headers', static fn() => header( 'X-Test-User: ' . wp_get_current_user()->user_login ) );

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'oauth-test/v1',
			'/b',
			array(
				'methods'             => array( 'GET', 'POST' ),
				'permission_callback' => 'is_user_logged_in',
				'callback'            => static fn() => array(
					'route' => 'b',
					'user'  => wp_get_current_user()->user_login,
				),
			)
		);
		register_rest_route(
			'oauth-test/v1',
			'/a',
			array(
				'methods'             => array( 'GET', 'POST' ),
				'permission_callback' => 'is_user_logged_in',
				'callback'            => static function ( $request ) {
					$user    = wp_get_current_user()->user_login;
					$message = $request->get_json_params();
					if ( ! isset( $message['method'] ) ) {
						return 'GET' === $_SERVER['REQUEST_METHOD'] && str_contains( $request->get_header( 'accept' ) ?? '', 'event-stream' )
							? new WP_REST_Response( null, 405 )
							: array(
								'route' => 'a',
								'user'  => $user,
							);
					}
					if ( ! isset( $message['id'] ) ) {
						return new WP_REST_Response( null, 202 );
					}
					$tool    = static fn( $name ) => array(
						'name'        => $name,
						'description' => $name,
						'inputSchema' => array( 'type' => 'object' ),
					);
					$results = array(
						'initialize' => static fn() => array(
							'protocolVersion' => $message['params']['protocolVersion'],
							'capabilities'    => array( 'tools' => new stdClass() ),
							'serverInfo'      => array(
								'name'    => 'WordPress',
								'version' => '1',
							),
						),
						'tools/list' => static fn() => array( 'tools' => array( $tool( 'whoami' ), $tool( 'change' ) ) ),
						'tools/call' => static fn() => array(
							'content' => array(
								array(
									'type' => 'text',
									'text' => "{$message['params']['name']}: $user",
								),
							),
						),
					);
					$method  = $results[ $message['method'] ] ?? null;
					$answer  = array(
						'jsonrpc' => '2.0',
						'id'      => $message['id'],
					);
					return $answer + ( $method ? array( 'result' => $method() ) : array(
						'error' => array(
							'code'    => -32601,
							'message' => 'Unknown method',
						),
					) );
				},
			)
		);
	}
);
