<?php
/**
 * React on the server.
 *
 * An app is a directory that `tools/slopfork/react/build.js` creates from React components. Its server
 * components run in PHP, and its client components start with the HTML that PHP renders from them.
 *
 * @package WordPress
 * @subpackage React
 */

/**
 * Tells whether the server can render React, which needs PHP 8.4 with `dom`, `intl`, `mbstring` and `zlib`.
 *
 * @return bool
 */
function wp_supports_react_server() {
	return PHP_VERSION_ID >= 80400 && extension_loaded( 'dom' ) && extension_loaded( 'intl' ) && extension_loaded( 'mbstring' ) && extension_loaded( 'zlib' );
}

if ( wp_supports_react_server() ) {
	require __DIR__ . '/react/autoload.php';
	add_action( 'wp_loaded', array( 'WordPress\React\Page', 'handle' ), PHP_INT_MAX );
}

/**
 * Registers a React app. Call this on the `init` action, so that its server functions work.
 *
 * If the app was built from a directory with `block.json` files, its components render these blocks from now on.
 * That includes blocks that someone else registers, before or after this.
 *
 * @param string $path The directory with the built files.
 * @return string|false The name of the app, or false if the server cannot render React, or if the app has to be built again.
 */
function wp_register_react_app( $path ) {
	return wp_supports_react_server() ? WordPress\React\Page::register( $path ) : false;
}

/**
 * Renders a React app, for example in the `render.php` of a block.
 *
 * The browser only loads JavaScript if the app has client components.
 *
 * @param string $name  The name of the app.
 * @param array  $props The props of its root component. They are part of the page, so they must not be secret.
 * @return string The HTML.
 */
function wp_render_react_app( $name, $props = array() ) {
	return wp_supports_react_server() ? WordPress\React\Page::render( $name, $props ) : '';
}

/**
 * Sends a React app that renders the whole document, from `<html>` on.
 *
 * What is in a `<Suspense>` follows when it is ready. The output of `wp_head()` and `wp_footer()`
 * goes to the ends of `<head>` and `<body>`.
 *
 * @param string $name  The name of the app.
 * @param array  $props The props of its root component. They are part of the page, so they must not be secret.
 */
function wp_stream_react_app( $name, $props = array() ) {
	if ( ! wp_supports_react_server() ) {
		wp_die( esc_html__( 'This page needs PHP 8.4 or newer, with the extensions dom, intl, mbstring and zlib.' ), '', array( 'response' => 500 ) );
	}
	WordPress\React\Page::stream( $name, $props );
}

/**
 * Registers the script that continues in the browser.
 *
 * @access private
 *
 * @param WP_Scripts $scripts
 */
function _wp_register_react_server_script( $scripts ) {
	$suffix = wp_scripts_get_suffix();
	$scripts->add( 'wp-react-server', "/wp-includes/js/dist/react-server$suffix.js", array( 'react', 'react-dom', 'react-jsx-runtime' ), false, 1 );
	$scripts->add_data( 'wp-react-server', 'strategy', 'defer' );
	// It only loads these when a component needs them.
	$scripts->add_data( 'wp-react-server', 'module_dependencies', array( '@wordpress/interactivity', '@wordpress/interactivity-router' ) );
}
add_action( 'wp_default_scripts', '_wp_register_react_server_script' );
