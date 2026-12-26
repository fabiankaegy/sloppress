<?php
/**
 * Admin app: screens that only exist in the app.
 *
 * WordPress has no classic version of them. They are in the admin menu like the pages of
 * plugins, at a URL such as `options-general.php?page=site-facts`, or they take the place of
 * what a file of the admin shows. The guide for adding one is in
 * `gutenberg/routes/admin-screen/README.md`.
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
 *     @type string   $parent     The file of the menu that it is in, such as 'options-general.php'. With 'admin.php', it is
 *                                in no menu, for a screen that only has a link.
 *     @type string   $file       Optional. A file of the admin that the screen takes the place of, such as
 *                                'font-library.php'. The address and the entry in the menu stay those of the file.
 *     @type string   $title      The title.
 *     @type string   $menu_title Optional. The text of the link in the menu. Default the title.
 *     @type string   $capability The capability that the user needs. The app checks it for every request, before it
 *                                calls `$data`.
 *     @type int      $position   Optional. The position in the menu. Default at the end.
 *     @type callable $data       Optional. Returns what the component gets as `screen`, on top of
 *                                wp_admin_app_get_screen(): a `list` for the list screen, or anything that the
 *                                component of the screen in `gutenberg/routes/admin-screen/pages.ts` needs.
 *     @type string   $script     Optional. The handle of a script with the component, which only this screen loads. It
 *                                calls `wp.adminApp.registerBundle( 'page-' + slug, Component )`. A stylesheet with the
 *                                same handle loads too.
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

	if ( isset( $args['file'] ) ) {
		add_action( "load-{$args['file']}", static fn() => wp_admin_app_replace_file( $slug ), PHP_INT_MAX );
		return current_user_can( $args['capability'] ) ? $args['file'] : false;
	}

	$end  = null;
	$hook = add_submenu_page(
		$args['parent'],
		$args['title'],
		$args['menu_title'],
		$args['capability'],
		$slug,
		static function () use ( &$end ) {
			wp_admin_app_print_page( $end );
		},
		$args['position']
	);
	if ( $hook ) {
		add_action(
			"load-$hook",
			static function () use ( $slug, $args, &$end ) {
				// WordPress does not find it when the parent has another address for the user, such as Users and Profile.
				$GLOBALS['title'] = $args['title'];

				$end = wp_admin_app_init( array( 'page' => $slug ) );
			}
		);
	}
	return $hook;
}

/**
 * Prints the rest of a screen, or a notice when the app can not show it.
 *
 * @access private
 *
 * @param Closure|null $end What wp_admin_app_init() returned.
 */
function wp_admin_app_print_page( $end ) {
	$rest = $end ? $end() : '';
	if ( $rest ) {
		echo $rest; // phpcs:ignore WordPress.Security.EscapeOutput -- It is escaped.
		return;
	}
	wp_admin_notice(
		__( 'This screen can not be shown. The error log of the server says why.' ),
		array( 'type' => 'error' )
	);
}

/**
 * Shows a screen of the app in place of what the current file prints. The file still checks what the
 * user can do, and prints the header and the footer.
 *
 * @access private
 *
 * @param string $slug The name of the screen.
 */
function wp_admin_app_replace_file( $slug ) {
	if ( ! current_user_can( wp_get_admin_app_pages()[ $slug ]['capability'] ) ) {
		return;
	}
	$end   = wp_admin_app_init( array( 'page' => $slug ) );
	$level = null;
	add_action(
		'all_admin_notices',
		static function () use ( &$level ) {
			$level = ob_get_level();
			ob_start();
		},
		PHP_INT_MAX
	);
	add_action(
		'admin_content_end',
		static function () use ( $end, &$level ) {
			if ( null !== $level && ob_get_level() > $level ) {
				ob_end_clean();
			}
			wp_admin_app_print_page( $end );
		}
	);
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
	if ( ! $page || ! current_user_can( $page['capability'] ) ) {
		throw new RuntimeException( 'The user is not allowed to see this screen.' );
	}
	return call_user_func( $page['data'] ) + array(
		'title' => $page['title'],
		'file'  => $page['file'] ?? $page['parent'],
		'list'  => null,
		'html'  => '',
		'tabs'  => array(),
	) + wp_admin_app_get_screen();
}
