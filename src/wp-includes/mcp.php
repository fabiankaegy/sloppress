<?php
/**
 * MCP: the site as a server for AI apps.
 *
 * The Model Context Protocol lets an app, such as an assistant, use the abilities of the site. This file only
 * has what other code can call. The server is in `mcp/`, and only loads for its own requests.
 *
 * @package WordPress
 * @subpackage MCP
 * @since 7.3.0
 */

/**
 * Whether AI apps can use the site through MCP. It is off until an administrator lets apps connect to the site.
 *
 * @since 7.3.0
 *
 * @return bool Whether it is on.
 */
function wp_is_mcp_enabled() {
	/**
	 * Filters whether AI apps can use the site through MCP.
	 *
	 * @since 7.3.0
	 *
	 * @param bool $is_enabled Whether they can. By default, whether apps may connect to the site at all.
	 */
	return (bool) apply_filters( 'wp_is_mcp_enabled', wp_can_apps_connect() );
}

/**
 * Returns the address that people give to their AI app.
 *
 * @since 7.3.0
 *
 * @return string The address.
 */
function wp_get_mcp_url() {
	return rest_url( 'wp/v2/mcp' );
}

/**
 * Registers the route of the server, when it is on.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_mcp_route() {
	if ( ! wp_is_mcp_enabled() ) {
		return;
	}
	require_once ABSPATH . WPINC . '/mcp/class-wp-mcp-abilities.php';
	require_once ABSPATH . WPINC . '/mcp/class-wp-mcp-exception.php';
	require_once ABSPATH . WPINC . '/mcp/class-wp-mcp-server.php';
	require_once ABSPATH . WPINC . '/mcp/class-wp-mcp-skills.php';
	require_once ABSPATH . WPINC . '/mcp/class-wp-mcp-tasks.php';
	require_once ABSPATH . WPINC . '/mcp/class-wp-mcp-views.php';
	require_once ABSPATH . WPINC . '/mcp/class-wp-rest-mcp-controller.php';
	$controller = new WP_REST_MCP_Controller();
	$controller->register_routes();
}

/**
 * Lets apps use the server with an access token, when it is on.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_mcp_as_protected_resource() {
	if ( wp_is_mcp_enabled() ) {
		wp_register_protected_resource(
			'/wp/v2/mcp',
			array(
				/* translators: %s: Name of the site. */
				'title'          => sprintf( __( 'The tools of %s for AI apps' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
				'scope_callback' => static fn( $request ) => WP_REST_MCP_Controller::get_scope( $request ),
			)
		);
	}
}
