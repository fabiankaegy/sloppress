<?php
/**
 * The menu of the admin: its groups, and the frame around classic screens.
 *
 * It only changes how the menu is printed. `$menu` and `$submenu` stay what WordPress and
 * plugins put into them. The script opens the pages of the sections that are not the current one,
 * see `admin-navigation.js`.
 *
 * @package WordPress
 */

/**
 * Returns the group of an item in the admin menu.
 *
 * @param array $item An item of `$menu`.
 * @return string `start` for the dashboard, `content`, `site` for what is about the site itself, or
 *                `plugins` for everything that plugins add.
 */
function wp_get_admin_menu_item_group( $item ) {
	$id    = $item[5] ?? '';
	$group = array(
		'menu-dashboard'  => 'start',
		'menu-posts'      => 'content',
		'menu-media'      => 'content',
		'menu-links'      => 'content',
		'menu-pages'      => 'content',
		'menu-comments'   => 'content',
		'menu-site'       => 'content',
		'menu-appearance' => 'site',
		'menu-plugins'    => 'site',
		'menu-users'      => 'site',
		'menu-tools'      => 'site',
		'menu-settings'   => 'site',
	)[ $id ] ?? 'plugins';

	if ( 'plugins' === $group && str_starts_with( $id, 'menu-posts-' ) ) {
		// Those that are not public are data of a plugin, and have no page on the site.
		$types = array_map( 'sanitize_html_class', get_post_types( array( 'public' => true ) ) );
		$group = in_array( substr( $id, strlen( 'menu-posts-' ) ), $types, true ) ? 'content' : 'plugins';
	}

	return $group;
}

/**
 * Puts the items of the admin menu into groups. The order in a group stays what plugins and the
 * site decided.
 *
 * @param array $menu The menu, in its final order.
 * @return array The menu, with a separator between the groups.
 */
function wp_group_admin_menu( $menu ) {
	// Items between two separators. A plugin can have several, such as an online shop.
	$sections = array( array() );
	foreach ( $menu as $item ) {
		if ( str_contains( $item[4] ?? '', 'wp-menu-separator' ) ) {
			$sections[] = array();
		} else {
			$sections[ array_key_last( $sections ) ][] = $item;
		}
	}

	// Those of plugins come last, so a new plugin moves nothing that people know the place of.
	$groups = array_fill_keys( array( 'start', 'content', 'site', 'plugins' ), array() );
	foreach ( $sections as $items ) {
		$defaults = array_map( 'wp_get_admin_menu_item_group', $items );
		// What a plugin put below its own item stays there.
		$is_plugin = 'plugins' === reset( $defaults ) && ! preg_grep( '/^menu-(?!posts-)/', array_column( $items, 5 ) );
		foreach ( $items as $index => $item ) {
			/**
			 * Filters the group of an item in the admin menu.
			 *
			 * @param string $group `start`, `content`, `site` or `plugins`.
			 * @param array  $item  The item, as in the global `$menu`. The slug is at index 2.
			 */
			$group = apply_filters( 'admin_menu_item_group', $is_plugin ? 'plugins' : $defaults[ $index ], $item );

			$groups[ isset( $groups[ $group ] ) ? $group : 'plugins' ][] = $item;
		}
	}

	$grouped = array();
	foreach ( array_filter( $groups ) as $group => $items ) {
		if ( $grouped ) {
			$grouped[] = array( '', 'read', "separator-$group", '', 'wp-menu-separator' );
		}
		$grouped = array_merge( $grouped, $items );
	}
	return $grouped;
}

/**
 * Starts the script of the menu right after it, before the first paint.
 */
function wp_start_admin_navigation() {
	wp_print_inline_script_tag( 'wpAdminNavigation.start();' );
}

/**
 * Enqueues the script and the styles of the menu.
 */
function wp_admin_navigation_enqueue() {
	// In the head, because the menu needs it before the first paint.
	wp_enqueue_script( 'admin-navigation', '/wp-admin/js/admin-navigation' . wp_scripts_get_suffix() . '.js', array(), false, false );
	wp_enqueue_style( 'admin-navigation', '/wp-admin/css/admin-navigation' . wp_scripts_get_suffix() . '.css', array( 'admin-design' ) );
}
add_action( 'admin_enqueue_scripts', 'wp_admin_navigation_enqueue', 11 );

/**
 * Gives a classic screen the frame that the screens of the app have. The editor of posts has the whole space.
 *
 * @param string $classes The classes of the body.
 * @return string The classes.
 */
function wp_admin_navigation_body_class( $classes ) {
	$has_sheet = ! has_action( 'in_admin_header', 'wp_admin_app_print_start_script' ) && ! get_current_screen()?->is_block_editor();
	return $has_sheet ? "$classes has-admin-sheet" : $classes;
}
add_filter( 'admin_body_class', 'wp_admin_navigation_body_class' );
