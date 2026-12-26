<?php
/**
 * Admin app: the functions that its screens call.
 *
 * A screen calls one with `callFunction()`. The request goes to the address of the screen, so the function runs
 * with the hooks and the checks of that screen, and the answer has its new version.
 *
 * Where the REST API can do the same, including what plugins do, a screen uses that.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Registers a function that a screen of the admin app can call. Do this on the `admin_init` hook.
 *
 * @global array[] $wp_admin_app_functions The functions, by their name.
 *
 * @param string $name The name, with the prefix of the plugin, such as 'my-plugin/add-note'.
 * @param array  $args {
 *     The function.
 *
 *     @type callable $callback            Gets the arguments of `callFunction()`. They are from the browser, so check them.
 *                                         What it returns has to work as JSON. A WP_Error shows as a message.
 *     @type callable $permission_callback Returns whether the current user can do this. It gets the same arguments. Being
 *                                         on the screen proves nothing, because anyone can send the request.
 *     @type bool     $is_readonly         Optional. Whether it changes nothing. Then the answer is only the result, and not
 *                                         the new version of the screen. Default false.
 * }
 */
function wp_register_admin_app_function( $name, $args ) {
	if ( ! isset( $args['callback'], $args['permission_callback'] ) ) {
		/* translators: 1: callback, 2: permission_callback */
		_doing_it_wrong( __FUNCTION__, sprintf( __( 'A function needs a %1$s and a %2$s.' ), '<code>callback</code>', '<code>permission_callback</code>' ), '7.2.0' );
		return;
	}
	$GLOBALS['wp_admin_app_functions'][ $name ] = $args + array( 'is_readonly' => false );
}

/**
 * Calls a registered function, when the user is allowed to.
 *
 * @global array[] $wp_admin_app_functions The functions, by their name.
 *
 * @param string $name The name.
 * @param array  $args Its arguments.
 * @return mixed What it returns, or a WP_Error.
 */
function wp_admin_app_call_function( $name, $args ) {
	$definition = $GLOBALS['wp_admin_app_functions'][ $name ] ?? null;
	if ( ! $definition ) {
		return new WP_Error( 'unknown_function', __( 'Something went wrong. Reload the page and try again.' ), array( 'status' => 404 ) );
	}
	$is_allowed = call_user_func_array( $definition['permission_callback'], $args );
	if ( is_wp_error( $is_allowed ) ) {
		return $is_allowed;
	}
	if ( ! $is_allowed ) {
		return new WP_Error( 'not_allowed', __( 'Sorry, you are not allowed to do that.' ), array( 'status' => 403 ) );
	}
	$errors = count( $GLOBALS['EZSQL_ERROR'] ?? array() );
	$result = call_user_func_array( $definition['callback'], $args );
	if ( ! $definition['is_readonly'] && ! is_wp_error( $result ) && _wp_admin_app_has_refused_write( $errors ) ) {
		return new WP_Error( 'not_saved', __( 'The database did not save this. Reload the page to see what changed, and try again.' ), array( 'status' => 500 ) );
	}
	return $result;
}

/**
 * Checks whether the database refused to write something, for example because its disk is full.
 *
 * Most functions of WordPress do not say so, and an app that was not disconnected must not look as if it was. Only the
 * tables of WordPress count, because a plugin can fail to write its log without a problem for the change.
 *
 * @access private
 *
 * @global wpdb    $wpdb        WordPress database abstraction object.
 * @global array[] $EZSQL_ERROR The errors of the database, each with its `query`.
 *
 * @param int $from How many errors there were before.
 * @return bool Whether it refused something.
 */
function _wp_admin_app_has_refused_write( $from ) {
	$tables = implode( '|', array_map( 'preg_quote', $GLOBALS['wpdb']->tables() ) );
	foreach ( array_slice( $GLOBALS['EZSQL_ERROR'] ?? array(), $from ) as $error ) {
		if ( preg_match( "/^\s*(?:INSERT|REPLACE|UPDATE|DELETE)\b[^'\"]*?\b(?:$tables)\b/i", $error['query'] ) && ! str_contains( $error['query'], '_transient_' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Runs the function that a request asks for, right before the file of the screen.
 *
 * That is after plugins have added their columns and actions. The function of a screen that the user can not
 * open does not run, because WordPress has stopped by then.
 *
 * @global string $hook_suffix The name of the screen's hook, which is its file or the page of a plugin.
 */
function wp_admin_app_prepare_function() {
	if ( isset( $_SERVER['HTTP_X_WP_ADMIN_APP_FUNCTION'] ) && 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		add_action( "load-{$GLOBALS['hook_suffix']}", 'wp_admin_app_run_function', PHP_INT_MAX );
	}
}

/**
 * Runs the function that the request asks for.
 *
 * @global array $wp_admin_app_result The result, as `result`, for the data of the screen.
 */
function wp_admin_app_run_function() {
	nocache_headers();
	$name = wp_unslash( $_SERVER['HTTP_X_WP_ADMIN_APP_FUNCTION'] );
	$args = json_decode( (string) file_get_contents( 'php://input' ), true );
	if ( ! wp_verify_nonce( $_SERVER['HTTP_X_WP_NONCE'] ?? '', 'admin-app' ) ) {
		// Nothing has run. With a current nonce, the next try works without a page load.
		wp_send_json(
			array(
				'message' => __( 'This page was out of date. Try again.' ),
				'nonce'   => wp_create_nonce( 'admin-app' ),
			),
			403
		);
	} elseif ( ! is_array( $args ) || ! array_is_list( $args ) ) {
		$result = new WP_Error( 'invalid_arguments', __( 'Something went wrong. Reload the page and try again.' ), array( 'status' => 400 ) );
	} else {
		$result = wp_admin_app_call_function( $name, $args );
	}
	if ( is_wp_error( $result ) ) {
		wp_send_json( array( 'message' => $result->get_error_message() ), $result->get_error_data()['status'] ?? 400 );
	}
	if ( $GLOBALS['wp_admin_app_functions'][ $name ]['is_readonly'] ) {
		wp_send_json( array( 'result' => $result ) );
	}
	$GLOBALS['wp_admin_app_result'] = array( 'result' => $result );
	// From here, this is a request for the screen.
	$_SERVER['REQUEST_METHOD'] = 'GET';
}
