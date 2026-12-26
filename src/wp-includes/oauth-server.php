<?php
/**
 * The authorization server of WordPress: people log in as always, and allow an app to use their account.
 *
 * It is off until an administrator turns it on. It creates tokens for the resources in
 * `protected-resources.php`, and answers for them in the filter {@see 'wp_verify_access_token'}. That
 * is all that the two parts have in common.
 *
 * The code flow of OAuth 2.1 with PKCE is the only way to get a token. The page where people agree is in
 * `oauth-consent.php`, what is stored in `class-wp-connected-apps.php`, and the apps are in
 * `class-wp-oauth-clients.php`.
 *
 * @link https://datatracker.ietf.org/doc/draft-ietf-oauth-v2-1/
 * @link https://www.rfc-editor.org/rfc/rfc8414 Metadata of the server.
 *
 * @package WordPress
 * @subpackage OAuth
 * @since 7.3.0
 */

/**
 * Checks if the site can be an authorization server.
 *
 * Tokens need an encrypted connection. The exception is a site that runs on the computer of a developer.
 *
 * @since 7.3.0
 *
 * @return bool Whether it can.
 */
function wp_is_oauth_server_supported() {
	return 'https' === wp_parse_url( get_option( 'home' ), PHP_URL_SCHEME ) || 'local' === wp_get_environment_type();
}

/**
 * Checks if people can connect apps with the login of WordPress.
 *
 * @since 7.3.0
 *
 * @return bool Whether apps may connect, and the site supports it.
 */
function wp_is_oauth_server_enabled() {
	return wp_can_apps_connect() && wp_is_oauth_server_supported();
}

/**
 * Returns the issuer identifier of the authorization server.
 *
 * It is not the address of the site itself, because other plugins can have a server there. And as a route of the
 * REST API, it also works on a site in a folder, where WordPress does not get requests for `/.well-known/`.
 *
 * @since 7.3.0
 *
 * @return string The identifier, which is an address.
 */
function wp_get_oauth_issuer() {
	return untrailingslashit( get_option( 'home' ) ) . '/' . rest_get_url_prefix() . '/' . WP_OAUTH_NAMESPACE;
}

/**
 * Returns the metadata of the authorization server (RFC 8414).
 *
 * @since 7.3.0
 *
 * @return array The metadata.
 */
function wp_get_oauth_server_metadata() {
	$url = '/' . WP_OAUTH_NAMESPACE;
	return array(
		'issuer'                                         => wp_get_oauth_issuer(),
		'authorization_endpoint'                         => site_url( 'wp-login.php?action=authorize_app', 'login' ),
		'token_endpoint'                                 => wp_get_protected_resource_url( "$url/token" ),
		'registration_endpoint'                          => wp_get_protected_resource_url( "$url/register" ),
		'revocation_endpoint'                            => wp_get_protected_resource_url( "$url/revoke" ),
		'scopes_supported'                               => array_keys( wp_get_access_token_scopes() ),
		'response_types_supported'                       => array( 'code' ),
		'response_modes_supported'                       => array( 'query' ),
		'grant_types_supported'                          => array( 'authorization_code', 'refresh_token' ),
		'token_endpoint_auth_methods_supported'          => array( 'none' ),
		'revocation_endpoint_auth_methods_supported'     => array( 'none' ),
		'code_challenge_methods_supported'               => array( 'S256' ),
		'authorization_response_iss_parameter_supported' => true,
		'client_id_metadata_document_supported'          => WP_OAuth_Clients::can_read_documents(),
	);
}

/**
 * Returns the metadata in the format of OpenID Connect.
 *
 * It is for a site in a folder. WordPress gets no requests for `/.well-known/` at the start of the domain
 * there, and this format is the only one that apps also look for below the issuer. They refuse it
 * without these three fields, which are about ID tokens. WordPress never creates one, so there are no keys.
 *
 * @since 7.3.0
 * @access private
 *
 * @return array The metadata.
 */
function _wp_get_oauth_server_metadata_for_openid() {
	return wp_get_oauth_server_metadata() + array(
		'jwks_uri'                              => wp_get_protected_resource_url( '/' . WP_OAUTH_NAMESPACE . '/keys' ),
		'subject_types_supported'               => array( 'public' ),
		'id_token_signing_alg_values_supported' => array( 'RS256' ),
	);
}

/**
 * Adds the authorization server of WordPress to the resources of the site.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string[] $servers The issuer identifiers.
 * @return string[] The issuer identifiers.
 */
function _wp_add_oauth_server( $servers ) {
	if ( wp_is_oauth_server_enabled() ) {
		$servers[] = wp_get_oauth_issuer();
	}
	return $servers;
}

/**
 * Lets apps use the REST API with a token.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_rest_api_as_protected_resource() {
	if ( wp_is_oauth_server_enabled() ) {
		wp_register_protected_resource( '/', array( 'title' => __( 'REST API' ) ) );
	}
}

/**
 * Registers the endpoints of the authorization server.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_oauth_server_routes() {
	if ( ! wp_is_oauth_server_enabled() ) {
		return;
	}

	$routes = array(
		'/token'                             => array( 'POST', '_wp_oauth_token_endpoint' ),
		'/revoke'                            => array( 'POST', '_wp_oauth_revocation_endpoint' ),
		'/register'                          => array( 'POST', '_wp_oauth_registration_endpoint' ),
		// Apps look here when they do not find the document at the start of the domain.
		'/\.well-known/openid-configuration' => array( 'GET', '_wp_get_oauth_server_metadata_for_openid' ),
		'/keys'                              => array( 'GET', static fn() => array( 'keys' => array() ) ),
	);
	foreach ( $routes as $route => $args ) {
		register_rest_route(
			WP_OAUTH_NAMESPACE,
			$route,
			array(
				'methods'             => $args[0],
				'callback'            => $args[1],
				'permission_callback' => '__return_true',
				'show_in_index'       => false,
			)
		);
	}
}

/**
 * Returns a response in the format of OAuth, which no cache may keep.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array|WP_Error $data   The data, or an error whose code is one of OAuth.
 * @param int            $status Optional. The status for data. Default 200.
 * @return WP_REST_Response The response.
 */
function _wp_get_oauth_response( $data, $status = 200 ) {
	if ( is_wp_error( $data ) ) {
		$status = $data->get_error_data()['status'] ?? 400;
		$data   = array(
			'error'             => $data->get_error_code(),
			'error_description' => $data->get_error_message(),
		);
	}
	return new WP_REST_Response(
		$data,
		$status,
		array(
			'Cache-Control' => 'no-store',
			'Pragma'        => 'no-cache',
		)
	);
}

/**
 * Returns the parameters in the body of a request to an endpoint.
 *
 * The ones in the address do not count, because addresses end up in logs.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_REST_Request $request The request.
 * @param string[]        $names   The names of the parameters.
 * @return string[]|WP_Error The values, with an empty string for each that is missing.
 */
function _wp_get_oauth_params( $request, $names ) {
	$params = array();
	$body   = $request->get_body_params();
	if ( ! empty( $body['client_secret'] ) || ! empty( $body['client_assertion'] ) ) {
		return new WP_Error( 'invalid_client', 'Apps have no secret here.', array( 'status' => 401 ) );
	}
	foreach ( $names as $name ) {
		$value = $body[ $name ] ?? '';
		if ( ! is_string( $value ) ) {
			return new WP_Error( 'invalid_request', "The parameter $name is not valid." );
		}
		$params[ $name ] = $value;
	}
	return $params;
}

/**
 * Exchanges a code or a refresh token for new tokens.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_REST_Request $request The request.
 * @return WP_REST_Response The response.
 */
function _wp_oauth_token_endpoint( $request ) {
	$params = _wp_get_oauth_params( $request, array( 'grant_type', 'client_id', 'code', 'redirect_uri', 'code_verifier', 'refresh_token', 'resource', 'scope' ) );
	if ( is_wp_error( $params ) ) {
		return _wp_get_oauth_response( $params );
	}

	if ( '' === $params['grant_type'] ) {
		return _wp_get_oauth_response( new WP_Error( 'invalid_request', 'The parameter grant_type is missing.' ) );
	}

	$required = array(
		'authorization_code' => array( 'client_id', 'code', 'code_verifier' ),
		'refresh_token'      => array( 'client_id', 'refresh_token' ),
	);
	$type     = $params['grant_type'];
	if ( ! isset( $required[ $type ] ) ) {
		return _wp_get_oauth_response( new WP_Error( 'unsupported_grant_type', 'Use authorization_code or refresh_token.' ) );
	}
	foreach ( $required[ $type ] as $name ) {
		if ( '' === $params[ $name ] ) {
			return _wp_get_oauth_response( new WP_Error( 'invalid_request', "The parameter $name is missing." ) );
		}
	}

	$resource = '';
	if ( '' !== $params['resource'] ) {
		$found = wp_get_protected_resource_for_url( $params['resource'] );
		if ( ! $found ) {
			return _wp_get_oauth_response( new WP_Error( 'invalid_target', 'This site has no such resource.' ) );
		}
		$resource = wp_get_protected_resource_url( $found['route'] );
	}

	if ( 'refresh_token' === $type ) {
		return _wp_get_oauth_response( WP_Connected_Apps::refresh( $params['refresh_token'], $params['client_id'], $resource, $params['scope'] ) );
	}
	return _wp_get_oauth_response(
		WP_Connected_Apps::exchange_code( $params['code'], $params['client_id'], $params['redirect_uri'], $params['code_verifier'], $resource )
	);
}

/**
 * Ends the connection of a token (RFC 7009).
 *
 * The answer is always the same, so nobody can find out with it whether a token exists.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_REST_Request $request The request.
 * @return WP_REST_Response The response.
 */
function _wp_oauth_revocation_endpoint( $request ) {
	$params = _wp_get_oauth_params( $request, array( 'token', 'client_id' ) );
	if ( is_wp_error( $params ) ) {
		return _wp_get_oauth_response( $params );
	}
	WP_Connected_Apps::revoke_token( $params['token'], $params['client_id'] );
	return _wp_get_oauth_response( array() );
}

/**
 * Registers an app (RFC 7591).
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_REST_Request $request The request.
 * @return WP_REST_Response The response.
 */
function _wp_oauth_registration_endpoint( $request ) {
	$metadata = $request->get_json_params();
	if ( ! is_array( $metadata ) ) {
		return _wp_get_oauth_response( new WP_Error( 'invalid_client_metadata', 'Send the metadata as JSON.' ) );
	}
	return _wp_get_oauth_response( WP_OAuth_Clients::register( $metadata ), 201 );
}

/**
 * Ends the connections of a user whose password has changed.
 *
 * Someone who changes it because of a break-in expects that nobody else is logged in after that.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string  $password      The new password.
 * @param int     $user_id       The ID of the user.
 * @param WP_User $old_user_data The user before the change.
 */
function _wp_end_connected_apps_after_password_change(
	#[\SensitiveParameter]
	$password,
	$user_id = 0,
	$old_user_data = null
) {
	if ( ! WP_Connected_Apps::has_any( $user_id ) ) {
		return;
	}
	// WordPress also saves the same password with a new kind of hash.
	if ( $old_user_data instanceof WP_User && wp_check_password( $password, $old_user_data->user_pass ) ) {
		return;
	}
	WP_Connected_Apps::end_everywhere( $user_id );
}

/**
 * Ends the connections of a user whose password a plugin has changed without wp_set_password().
 *
 * @since 7.3.0
 * @access private
 *
 * @param int          $user_id       The ID of the user.
 * @param WP_User|null $old_user_data Optional. The user before the change. Some plugins do the action without it.
 */
function _wp_end_connected_apps_after_profile_update( $user_id, $old_user_data = null ) {
	$user = get_userdata( $user_id );
	if ( $user && isset( $old_user_data->user_pass ) && $user->user_pass !== $old_user_data->user_pass ) {
		WP_Connected_Apps::end_everywhere( $user_id );
	}
}

/**
 * Ends the connections of a user who does not belong to a site anymore.
 *
 * It runs after WordPress has switched to the site.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int $user_id The ID of the user.
 */
function _wp_end_connected_apps_of_removed_user( $user_id ) {
	WP_Connected_Apps::end_all( $user_id );
}

/**
 * Tells a user by email that an app is connected with their account.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $connection The connection, see WP_Connected_Apps::get_connections().
 */
function _wp_send_connected_app_email( $connection ) {
	$user = get_userdata( $connection['user_id'] );
	if ( ! $user || ! is_email( $user->user_email ) ) {
		return;
	}

	$switched_locale = switch_to_user_locale( $user->ID );
	$site_name       = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
	$scopes          = wp_get_access_token_scopes();
	$allowed         = array();
	foreach ( $connection['scopes'] as $scope ) {
		$allowed[] = '- ' . $scopes[ $scope ]['label'];
	}

	$email = array(
		'to'      => $user->user_email,
		/* translators: Email subject. 1: The name of the site. 2: The name of an app. */
		'subject' => sprintf( __( '[%1$s] %2$s is connected with your account' ), $site_name, $connection['name'] ),
		'message' => sprintf(
			/* translators: 1: The name of a person. 2: The name of an app. 3: The name of the site. 4: A list of what the app may do. 5: An address. */
			__(
				'Hi %1$s,

%2$s can now use your account on %3$s. It can:

%4$s

If this was not you, end the connection and change your password:
%5$s'
			),
			$user->display_name,
			'' === $connection['host'] ? $connection['name'] : "{$connection['name']} ({$connection['host']})",
			$site_name,
			implode( "\n", $allowed ),
			admin_url( 'profile.php#connected-apps' )
		),
		'headers' => '',
	);

	/**
	 * Filters the email to a user who has connected an app.
	 *
	 * @since 7.3.0
	 *
	 * @param array|false $email      The arguments for wp_mail(): `to`, `subject`, `message` and `headers`.
	 *                                Return false to send none.
	 * @param array       $connection The connection, see WP_Connected_Apps::get_connections().
	 */
	$email = apply_filters( 'wp_connected_app_email', $email, $connection );
	if ( $email ) {
		wp_mail( $email['to'], $email['subject'], $email['message'], $email['headers'] );
	}

	if ( $switched_locale ) {
		restore_previous_locale();
	}
}

/**
 * Shows the page where someone allows an app to use their account.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_load_oauth_consent() {
	require_once ABSPATH . WPINC . '/oauth-consent.php';
	wp_handle_oauth_consent();
	exit;
}
