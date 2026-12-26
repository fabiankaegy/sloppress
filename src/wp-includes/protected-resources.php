<?php
/**
 * Protected resources: routes of the REST API that accept an access token of OAuth.
 *
 * This is one of two parts that do not know each other. It finds out which resource a request is
 * for, asks who a token belongs to, and says where an app can get one. It never reads how tokens
 * are stored. The other part, in `oauth-server.php`, logs people in and creates tokens. A site can
 * use another authorization server in place of it, such as the login of a company.
 *
 * The only thing between the two is the filter {@see 'wp_verify_access_token'}.
 *
 * @link https://www.rfc-editor.org/rfc/rfc6750 Bearer tokens.
 * @link https://www.rfc-editor.org/rfc/rfc9728 Metadata of a protected resource.
 *
 * @package WordPress
 * @subpackage OAuth
 * @since 7.3.0
 */

/**
 * The namespace of the public routes of OAuth: metadata, and the endpoints of the authorization server.
 *
 * @since 7.3.0
 */
const WP_OAUTH_NAMESPACE = 'wp-oauth/v1';

/**
 * Registers a route that accepts access tokens. Call it on the {@see 'wp_protected_resources_init'} hook.
 *
 * A token is for one resource only. What the route does and who may use it stays with the route: the
 * token only says which user it is, and which of their capabilities do not count.
 *
 * WordPress asks `scope_callback` for each request to the route, also in a batch, for embedded items, and when the code
 * of another resource calls it with rest_do_request(). It can only judge the request. So code that runs something by its
 * name on behalf of an app, such as a tool, checks the scope for that with wp_current_access_token_allows().
 *
 * @since 7.3.0
 *
 * @global array[] $wp_protected_resources The resources, keyed by their route in lower case.
 *
 * @param string $route The route with its namespace and without placeholders, such as '/my-plugin/v1/app'.
 *                      '/' is every route of the REST API that is not a resource of its own.
 * @param array  $args {
 *     The resource.
 *
 *     @type string   $title          What people read before they allow an app to use it.
 *     @type callable $scope_callback Optional. Gets the `WP_REST_Request`, and returns the scope that it needs:
 *                                    'read', 'write' or 'manage'. Default 'read' for the methods GET, HEAD and
 *                                    OPTIONS, and 'write' for all others.
 * }
 * @return bool Whether the resource was registered.
 */
function wp_register_protected_resource( $route, $args ) {
	global $wp_protected_resources;

	$is_valid = is_string( $route ) && ( '/' === $route || preg_match( '#^(/[a-z0-9._~-]+)+$#iD', $route ) );
	if ( ! $is_valid || empty( $args['title'] ) ) {
		_doing_it_wrong( __FUNCTION__, __( 'A protected resource needs a route without placeholders, and a title.' ), '7.3.0' );
		return false;
	}

	$wp_protected_resources[ strtolower( $route ) ] = array(
		'route'          => $route,
		'title'          => $args['title'],
		'scope_callback' => $args['scope_callback'] ?? null,
	);
	return true;
}

/**
 * Returns the resources that accept access tokens.
 *
 * They are only registered when something asks for them, such as the REST API, so other requests do no work for this.
 *
 * @since 7.3.0
 *
 * @global array[]|null $wp_protected_resources The resources, keyed by their route in lower case.
 *
 * @return array[] The resources. See wp_register_protected_resource().
 */
function wp_get_protected_resources() {
	global $wp_protected_resources;

	if ( ! isset( $wp_protected_resources ) ) {
		$wp_protected_resources = array();

		/**
		 * Fires when WordPress needs to know which routes accept access tokens.
		 *
		 * @since 7.3.0
		 */
		do_action( 'wp_protected_resources_init' );
	}
	return $wp_protected_resources;
}

/**
 * Returns the resource that a route belongs to.
 *
 * Every route belongs to one resource at most: the one that is registered for exactly this route, or
 * else the REST API as a whole. So a token for the whole REST API does not work for a route that is a
 * resource of its own.
 *
 * @since 7.3.0
 *
 * @param string $route The route of a request, as it is dispatched.
 * @return array|null The resource, or null when the route does not accept tokens.
 */
function wp_get_protected_resource_for_route( $route ) {
	$resources = wp_get_protected_resources();
	foreach ( $resources as $resource ) {
		// The same comparison as in WP_REST_Server. It ignores case, and `$` also matches before a line break at the end.
		if ( '/' !== $resource['route'] && preg_match( '@^' . $resource['route'] . '$@i', $route ) ) {
			return $resource;
		}
	}
	return $resources['/'] ?? null;
}

/**
 * Returns the resource with an address.
 *
 * An address with and without pretty permalinks is the same resource.
 *
 * @since 7.3.0
 *
 * @param mixed $url The address from an app or a token.
 * @return array|null The resource, or null when there is none.
 */
function wp_get_protected_resource_for_url( $url ) {
	if ( ! is_string( $url ) || str_contains( $url, '#' ) ) {
		return null;
	}

	$parts = wp_parse_url( $url );
	$home  = wp_parse_url( get_option( 'home' ) );
	if ( ! $parts || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
		return null;
	}
	foreach ( array( 'scheme', 'host' ) as $part ) {
		if ( strtolower( $parts[ $part ] ?? '' ) !== strtolower( $home[ $part ] ?? '' ) ) {
			return null;
		}
	}
	$default_port = 'https' === strtolower( $home['scheme'] ) ? 443 : 80;
	if ( ( $parts['port'] ?? $default_port ) !== ( $home['port'] ?? $default_port ) ) {
		return null;
	}

	$home_path = untrailingslashit( $home['path'] ?? '' );
	$path      = $parts['path'] ?? '/';
	if ( '' !== $home_path && ! str_starts_with( $path, $home_path . '/' ) ) {
		return null;
	}
	$path = preg_replace( '#^/index\.php(?=/|$)#D', '', substr( $path, strlen( $home_path ) ) );

	if ( isset( $parts['query'] ) ) {
		// Only the route may be in the query. Anything else is another address.
		if ( '' !== trim( $path, '/' ) || ! preg_match( '#^rest_route=([^&;]*)$#D', $parts['query'], $matches ) ) {
			return null;
		}
		$route = rawurldecode( $matches[1] );
	} else {
		$prefix = '/' . trim( rest_get_url_prefix(), '/' );
		if ( $path !== $prefix && ! str_starts_with( $path, $prefix . '/' ) ) {
			return null;
		}
		$route = substr( $path, strlen( $prefix ) );
	}

	$route = '/' . trim( $route, '/' );
	foreach ( wp_get_protected_resources() as $resource ) {
		if ( $resource['route'] === $route ) {
			return $resource;
		}
	}
	return null;
}

/**
 * Returns the address of a route for OAuth.
 *
 * Unlike rest_url(), this only depends on the settings of the site, and neither on the current request
 * nor on a plugin for languages. Apps compare these addresses character by character.
 *
 * @since 7.3.0
 *
 * @global WP_Rewrite $wp_rewrite WordPress rewrite component.
 *
 * @param string $route The route, starting with a slash.
 * @return string The address.
 */
function wp_get_protected_resource_url( $route ) {
	global $wp_rewrite;

	$home = untrailingslashit( get_option( 'home' ) );
	if ( ! get_option( 'permalink_structure' ) ) {
		return $home . '/index.php?rest_route=' . $route;
	}
	$index = $wp_rewrite->using_index_permalinks() ? '/' . $wp_rewrite->index : '';
	return $home . $index . '/' . rest_get_url_prefix() . $route;
}

/**
 * Checks if apps may connect to this site.
 *
 * It is one switch for all of them, also for apps that log in at another authorization server. While it is off, no access
 * token works. A feature that is only for apps asks this too. Application passwords for the REST API do not depend on it.
 *
 * @since 7.3.0
 *
 * @return bool Whether an administrator has turned it on.
 */
function wp_can_apps_connect() {
	return (bool) get_option( 'connected_apps_enabled' );
}

/**
 * Returns the authorization servers whose tokens a resource accepts.
 *
 * @since 7.3.0
 *
 * @param array $resource The resource.
 * @return string[] The issuer identifiers of the servers. Empty while apps may not connect.
 */
function wp_get_protected_resource_authorization_servers( $resource ) {
	if ( ! wp_can_apps_connect() ) {
		return array();
	}

	/**
	 * Filters the authorization servers whose tokens a resource accepts.
	 *
	 * To use the login of a company in place of the one of WordPress, return its issuer identifier,
	 * and answer for its tokens in the filter {@see 'wp_verify_access_token'}. The tokens of all other
	 * servers do not work for the resource then.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $servers The issuer identifiers. Empty when the site does not support the server of WordPress.
	 * @param string   $route   The route of the resource.
	 */
	$servers = apply_filters( 'wp_protected_resource_authorization_servers', array(), $resource['route'] );
	return array_values( array_filter( (array) $servers, 'is_string' ) );
}

/**
 * Returns what a token can allow, in the words that people read before they agree.
 *
 * A scope never gives a capability to anyone. It only takes away: what is not in a scope of the token
 * does not work, even if the user can do it.
 *
 * @since 7.3.0
 *
 * @return array[] The label and the description of each scope, keyed by its name.
 */
function wp_get_access_token_scopes() {
	return array(
		'read'   => array(
			'label'       => __( 'See your content' ),
			'description' => __( 'Everything that you can see on this site, also drafts and private posts.' ),
		),
		'write'  => array(
			'label'       => __( 'Change your content' ),
			'description' => __( 'Create, change, publish and delete what you can edit on this site, such as posts and media.' ),
		),
		'manage' => array(
			'label'       => __( 'Manage the site' ),
			'description' => __( 'Change settings, plugins, themes and users. An app with this can take over the site, for example with a new administrator.' ),
		),
	);
}

/**
 * Returns the access token of the current request.
 *
 * @since 7.3.0
 *
 * @return array|null What the authorization server says about the token, see {@see 'wp_verify_access_token'}, or
 *                    null when the request has no token.
 */
function wp_get_current_access_token() {
	$guard = WP_Access_Token_Guard::get_current();
	return $guard ? $guard->get_claims() : null;
}

/**
 * Calls a function with the limits of an access token from an earlier request.
 *
 * Work that an app starts can go on after its request, in the background. The token is not there then, and without its
 * limits, the work could do everything that the user can. So keep what wp_get_current_access_token() returns when the work
 * starts, which has no secret, and call the rest of the work with this:
 *
 *     $claims = wp_get_current_access_token();
 *     // Later:
 *     $result = wp_run_with_access_token( $claims, $callback );
 *
 * It asks each time if the connection still exists and what it may do. When someone has ended it, or it is not possible to
 * find out, the function does not run. The user and the limits from before are back after it, also after an exception.
 *
 * There is no value for work without a token. A record that is damaged or gone often reads as null or false, and that must
 * not become all rights of the user. So whoever stores such work has to store on its own that it had no token.
 *
 * @since 7.3.0
 *
 * @param mixed    $claims   What wp_get_current_access_token() returned when the work started. Anything else is refused.
 * @param callable $callback The function. It gets no arguments, and runs as the user of the token.
 * @return mixed What the function returned, or a `WP_Error` with the code 'access_token_ended'.
 */
function wp_run_with_access_token( $claims, $callback ) {
	return WP_Access_Token_Guard::run( $claims, $callback );
}

/**
 * Checks if the current request may do what a scope is for.
 *
 * Requests without an access token have no such limit, for example those of someone who is logged in.
 *
 * @since 7.3.0
 *
 * @param string $scope 'read', 'write' or 'manage'.
 * @return bool Whether the scope does not stop the request. The user still needs the capability.
 */
function wp_current_access_token_allows( $scope ) {
	$guard = WP_Access_Token_Guard::get_current();
	return ! $guard || $guard->allows( $scope );
}

/**
 * Checks if the tokens of a user count on this site.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_User $user The user.
 * @return bool Whether they do. In a network, the user needs to belong to the site.
 */
function _wp_can_use_access_tokens( $user ) {
	$can_use = $user->exists();
	if ( $can_use && is_multisite() ) {
		$can_use = empty( $user->spam ) && empty( $user->deleted ) && ( is_user_member_of_blog( $user->ID ) || is_super_admin( $user->ID ) );
	}

	/**
	 * Filters whether apps can use the account of someone.
	 *
	 * It counts for each request with a token, for new tokens, and before someone connects an app. A plugin that blocks
	 * users from logging in returns false for them here.
	 *
	 * @since 7.3.0
	 *
	 * @param bool    $can_use Whether they can. False for someone who does not belong to the site.
	 * @param WP_User $user    The user.
	 */
	return (bool) apply_filters( 'wp_can_use_access_tokens', $can_use, $user );
}

/**
 * Logs in the user of an access token, for this request of the REST API.
 *
 * It runs when the REST server serves a request, and not when WordPress determines the current user.
 * So a token does nothing anywhere else, no matter what the address of the request looks like.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Error|null|true $result The result of other ways to authenticate.
 * @return WP_Error|null|true The result.
 */
function _wp_authenticate_access_token( $result ) {
	if ( ! empty( $result ) || ! wp_is_serving_rest_request() ) {
		return $result;
	}
	return WP_Access_Token_Guard::authenticate( rest_get_server()->get_headers( wp_unslash( $_SERVER ) ) );
}

/**
 * Keeps the public routes of OAuth open on sites that close the REST API for visitors.
 *
 * An app has to reach them before anyone can log in. They never use the current user, so there is none.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Error|null|true $result The result of other ways to authenticate.
 * @return WP_Error|null|true The result.
 */
function _wp_open_oauth_routes( $result ) {
	$route = $GLOBALS['wp']->query_vars['rest_route'] ?? '';
	if ( ! empty( $result ) || ! wp_is_serving_rest_request() || ! _wp_is_oauth_route( $route ) ) {
		return $result;
	}

	wp_set_current_user( 0 );
	// Nothing else is open, whatever a plugin does to the request after this.
	add_filter(
		'rest_pre_dispatch',
		static function ( $response, $server, $request ) {
			if ( _wp_is_oauth_route( $request->get_route() ) ) {
				return $response;
			}
			return rest_convert_error_to_response( new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.' ), array( 'status' => 401 ) ) );
		},
		PHP_INT_MAX,
		3
	);
	return true;
}

/**
 * Checks if a route is one of the public routes of OAuth.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed $route The route.
 * @return bool Whether it is.
 */
function _wp_is_oauth_route( $route ) {
	return is_string( $route ) && str_starts_with( $route, '/' . WP_OAUTH_NAMESPACE . '/' );
}

/**
 * Tells an app that is not logged in where it can get a token.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_REST_Response|WP_Error $response The response.
 * @param WP_REST_Server            $server   The server.
 * @param WP_REST_Request           $request  The request.
 * @return WP_REST_Response|WP_Error The response, with a header when the request needs a token.
 */
function _wp_add_access_token_challenge( $response, $server, $request ) {
	if ( ! $response instanceof WP_REST_Response || ! in_array( $response->get_status(), array( 401, 403 ), true ) ) {
		return $response;
	}
	if ( _wp_is_oauth_route( $request->get_route() ) || isset( $response->get_headers()['WWW-Authenticate'] ) ) {
		return $response;
	}

	$resource = wp_get_protected_resource_for_route( $request->get_route() );
	if ( ! $resource || ! wp_get_protected_resource_authorization_servers( $resource ) ) {
		return $response;
	}

	$data = $response->get_data();
	$code = is_array( $data ) ? ( $data['code'] ?? '' ) : '';
	$auth = array( 'resource_metadata' => wp_get_protected_resource_url( rtrim( '/' . WP_OAUTH_NAMESPACE . '/resource' . $resource['route'], '/' ) ) );

	if ( 403 === $response->get_status() ) {
		$guard = WP_Access_Token_Guard::get_current();
		$scope = $guard ? $guard->get_missing_scope() : null;
		if ( ! $scope ) {
			return $response;
		}
		$auth = array(
			'error' => 'insufficient_scope',
			'scope' => $scope,
		) + $auth;
	} else {
		$auth['scope'] = 'read write';
		if ( 'invalid_token' === $code ) {
			$auth = array( 'error' => 'invalid_token' ) + $auth;
		}
	}

	$values = array();
	foreach ( $auth as $name => $value ) {
		$values[] = $name . '="' . addcslashes( $value, '"\\' ) . '"';
	}
	$response->header( 'WWW-Authenticate', 'Bearer ' . implode( ', ', $values ) );
	$response->header( 'Cache-Control', 'no-store' );
	return $response;
}

/**
 * Lets apps in a browser read where they can get a token.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string[] $headers The headers that scripts of other sites can read.
 * @return string[] The headers.
 */
function _wp_expose_access_token_challenge( $headers ) {
	$headers[] = 'WWW-Authenticate';
	return $headers;
}

/**
 * Returns the metadata of a resource (RFC 9728).
 *
 * Apps ask for all scopes in it when nothing else says what they need. So `manage` is not in there, and only in the
 * metadata of the server and in the answer to a request that needs it. An app then has to ask for it on purpose.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $resource The resource.
 * @return array|null The metadata, or null when nothing can create tokens for the resource.
 */
function _wp_get_protected_resource_metadata( $resource ) {
	$servers = wp_get_protected_resource_authorization_servers( $resource );
	if ( ! $servers ) {
		return null;
	}
	return array(
		'resource'                 => wp_get_protected_resource_url( $resource['route'] ),
		'resource_name'            => $resource['title'],
		'authorization_servers'    => $servers,
		'scopes_supported'         => array( 'read', 'write' ),
		'bearer_methods_supported' => array( 'header' ),
	);
}

/**
 * Registers the route with the metadata of each resource.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_protected_resource_routes() {
	if ( ! wp_get_protected_resources() ) {
		return;
	}
	register_rest_route(
		WP_OAUTH_NAMESPACE,
		'/resource(?P<route>/.+)?',
		array(
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'show_in_index'       => false,
			'callback'            => static function ( $request ) {
				$resources = wp_get_protected_resources();
				$resource  = $resources[ strtolower( $request['route'] ?? '/' ) ] ?? null;
				$metadata  = $resource ? _wp_get_protected_resource_metadata( $resource ) : null;
				return $metadata ?? new WP_Error( 'rest_not_found', __( 'This resource does not accept access tokens.' ), array( 'status' => 404 ) );
			},
		)
	);
}

/**
 * Answers requests to `/.well-known/` that are about OAuth on this site.
 *
 * Other plugins can have servers and resources too. So this only answers when the rest of the address
 * is exactly one of ours, and leaves everything else alone.
 *
 * @since 7.3.0
 * @access private
 *
 * @param bool $parse Whether to parse the request.
 * @return bool The same value.
 */
function _wp_serve_oauth_well_known( $parse ) {
	$path = strtok( $_SERVER['REQUEST_URI'] ?? '', '?' );
	if ( ! $parse || ! is_string( $path ) || ! preg_match( '#^/\.well-known/(oauth-protected-resource|oauth-authorization-server|openid-configuration)(/.+)$#D', $path, $matches ) ) {
		return $parse;
	}

	$metadata = _wp_get_oauth_well_known( $matches[1], $matches[2] );
	if ( $metadata ) {
		header( 'Access-Control-Allow-Origin: *' );
		wp_send_json( $metadata, 200, JSON_UNESCAPED_SLASHES );
	}
	return $parse;
}

/**
 * Returns a document of `/.well-known/`.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $name The name of the document, such as 'oauth-protected-resource'.
 * @param string $path The path of the resource or of the issuer.
 * @return array|null The document, or null when it is not one of ours.
 */
function _wp_get_oauth_well_known( $name, $path ) {
	if ( 'oauth-protected-resource' === $name ) {
		foreach ( wp_get_protected_resources() as $resource ) {
			$url = wp_parse_url( wp_get_protected_resource_url( $resource['route'] ) );
			if ( ! isset( $url['query'] ) && untrailingslashit( $url['path'] ) === untrailingslashit( $path ) ) {
				return _wp_get_protected_resource_metadata( $resource );
			}
		}
		return null;
	}

	if ( ! wp_is_oauth_server_enabled() ) {
		return null;
	}
	return wp_parse_url( wp_get_oauth_issuer(), PHP_URL_PATH ) === $path ? wp_get_oauth_server_metadata() : null;
}
