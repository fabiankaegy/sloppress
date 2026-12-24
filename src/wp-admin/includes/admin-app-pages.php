<?php
/**
 * Admin app: screens that only exist in the app.
 *
 * WordPress has no classic version of them. They are in the admin menu like the pages of
 * plugins, at a URL such as `options-general.php?page=site-facts`. The guide for adding one
 * is in `gutenberg/routes/admin-screen/README.md`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds a screen of the app to the admin menu. Call it on the `admin_menu` hook.
 *
 * @global array[] $wp_admin_app_pages The screens, keyed by their slug.
 *
 * @param string $slug The name of the screen, which is the `page` argument of its URL.
 * @param array  $args {
 *     The screen.
 *
 *     @type string   $parent     The file of the menu that it is in, such as 'options-general.php'.
 *     @type string   $title      The title.
 *     @type string   $menu_title Optional. The text of the link in the menu. Default the title.
 *     @type string   $capability The capability that the user needs. The app checks it for every request, before it
 *                                calls `$data`.
 *     @type int      $position   Optional. The position in the menu. Default at the end.
 *     @type callable $data       Optional. Returns what the component gets as `screen`, on top of
 *                                wp_admin_app_get_screen(): a `list` for the list screen, or anything that the
 *                                component of the screen in `gutenberg/routes/admin-screen/pages.ts` needs.
 * }
 * @return string|false The name of the hook of the screen, or false when the user can not see it.
 */
function wp_register_admin_app_page( $slug, $args ) {
	$args += array(
		'menu_title' => $args['title'],
		'position'   => null,
		'data'       => '__return_empty_array',
	);

	$GLOBALS['wp_admin_app_pages'][ $slug ] = $args;

	$end  = null;
	$hook = add_submenu_page(
		$args['parent'],
		$args['title'],
		$args['menu_title'],
		$args['capability'],
		$slug,
		static function () use ( &$end ) {
			$rest = $end ? $end() : '';
			if ( $rest ) {
				echo $rest; // phpcs:ignore WordPress.Security.EscapeOutput -- React escapes it.
			} else {
				wp_admin_notice(
					wp_supports_react_server() ? __( 'This screen can not be shown. The error log of the server says why.' ) : __( 'This screen needs PHP 8.4 or newer.' ),
					array( 'type' => 'error' )
				);
			}
		},
		$args['position']
	);
	if ( $hook && wp_supports_react_server() ) {
		add_action(
			"load-$hook",
			static function () use ( $slug, &$end ) {
				$end = wp_admin_app_init( array( 'page' => $slug ) );
			}
		);
	}
	return $hook;
}

/**
 * Returns the screens that only exist in the app.
 *
 * @global array[] $wp_admin_app_pages The screens, keyed by their slug.
 *
 * @return array[] The screens. See wp_register_admin_app_page().
 */
function wp_get_admin_app_pages() {
	return $GLOBALS['wp_admin_app_pages'] ?? array();
}

/**
 * Returns what a screen shows, for its component.
 *
 * @param string $slug The name of the screen.
 * @return array The data.
 * @throws RuntimeException When the user can not see the screen.
 */
function wp_admin_app_get_page_data( $slug ) {
	$page = wp_get_admin_app_pages()[ $slug ] ?? null;
	// A server function can render the screen again, without the checks of the screen.
	if ( ! $page || ! current_user_can( $page['capability'] ) ) {
		throw new RuntimeException( 'The user is not allowed to see this screen.' );
	}
	return call_user_func( $page['data'] ) + array(
		'title' => $page['title'],
		'file'  => $page['parent'],
		'list'  => null,
		'html'  => '',
		'tabs'  => array(),
	) + wp_admin_app_get_screen();
}
