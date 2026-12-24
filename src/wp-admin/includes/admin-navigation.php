<?php
/**
 * The navigation of the admin: a rail with an icon for each section, and next to it a column with the
 * pages of the current one. A section without pages has the names of all sections there.
 *
 * It only changes how the menu is printed. `$menu` and `$submenu` stay what WordPress and
 * plugins put into them, and so does the markup. The styles place it, see `admin-navigation.css`. The
 * script shows the pages of the other sections, see `admin-navigation.js`.
 *
 * @package WordPress
 */

/**
 * Checks whether the menu is a rail with a column. Otherwise, it is the classic menu, with the pages
 * below their section.
 *
 * @return bool Whether it has.
 */
function wp_has_admin_navigation() {
	/**
	 * Filters whether the admin has the new navigation. Without it, the menu is the classic one.
	 *
	 * @param bool $has_navigation Whether it has. False when the user prefers the classic menu, and on
	 *                             a site without the admin app.
	 */
	return (bool) apply_filters( 'admin_navigation', wp_get_admin_app_screens() && 'classic' !== get_user_option( 'admin_navigation' ) );
}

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
 * Marks the sections that have a column of their own.
 *
 * A page to add something does not count, because the header of the list has a button for it. So the
 * media library or the pages are sections without a column.
 *
 * @param array $menu    The menu.
 * @param array $submenu The pages below its items.
 * @return array[] The menu and the pages, with the classes `has-pages` and `is-add-page`.
 */
function wp_mark_admin_sections( $menu, $submenu ) {
	// The dashboard has no pages of its own then, and shows the names of all sections.
	$tools = &$submenu['tools.php'];
	foreach ( is_network_admin() || ! $tools ? array() : ( $submenu['index.php'] ?? array() ) as $index => $page ) {
		if ( 'update-core.php' === $page[2] ) {
			$tools[] = $page;
			unset( $submenu['index.php'][ $index ] );
		}
	}
	unset( $tools );

	foreach ( $menu as &$item ) {
		$count = 0;
		foreach ( $submenu[ $item[2] ] ?? array() as $index => $page ) {
			if ( preg_match( '~^(?:(?:post|user|media|site)-new|link-add|(?:plugin|theme)-install)\.php~', $page[2] ) ) {
				$submenu[ $item[2] ][ $index ][4] = trim( ( $page[4] ?? '' ) . ' is-add-page' );
			} elseif ( current_user_can( $page[1] ) && ! str_contains( $page[4] ?? '', 'hide-if-js' ) ) {
				++$count;
			}
		}
		if ( $count > 1 ) {
			$item[4] = trim( ( $item[4] ?? '' ) . ' has-pages' );
		}
	}
	return array( $menu, $submenu );
}

/**
 * Prints the admin menu, with its sections in groups.
 *
 * @param array $menu    The menu.
 * @param array $submenu The pages below its items.
 */
function wp_print_admin_navigation( $menu, $submenu ) {
	_wp_menu_output( ...wp_mark_admin_sections( wp_group_admin_menu( $menu ), $submenu ) );
}

/**
 * Marks "Tools" on the screen for updates, because the menu has it there.
 *
 * @param string $parent_file The parent of the current screen.
 * @return string The parent.
 */
function wp_set_parent_of_updates( $parent_file ) {
	return 'update-core.php' === $GLOBALS['pagenow'] && 'index.php' === $parent_file && ! is_network_admin() && ! empty( $GLOBALS['submenu']['tools.php'] ) && wp_has_admin_navigation() ? 'tools.php' : $parent_file;
}
add_filter( 'parent_file', 'wp_set_parent_of_updates' );

/**
 * Starts the script of the navigation right after the menu, before the first paint.
 */
function wp_start_admin_navigation() {
	if ( wp_has_admin_navigation() ) {
		wp_print_inline_script_tag( 'wpAdminNavigation.start();' );
	}
}

/**
 * Enqueues the script and the styles of the navigation.
 */
function wp_admin_navigation_enqueue() {
	if ( wp_has_admin_navigation() ) {
		// In the head, because the menu needs it before the first paint.
		wp_enqueue_script( 'admin-navigation', '/wp-admin/js/admin-navigation' . wp_scripts_get_suffix() . '.js', array(), false, false );
		wp_enqueue_style( 'admin-navigation', '/wp-admin/css/admin-navigation' . wp_scripts_get_suffix() . '.css', array( 'admin-design' ) );
	}
}
add_action( 'admin_enqueue_scripts', 'wp_admin_navigation_enqueue', 11 );

/**
 * Adds the classes that the styles of the navigation need.
 *
 * @param string $classes The classes of the body.
 * @return string The classes.
 */
function wp_admin_navigation_body_class( $classes ) {
	if ( ! wp_has_admin_navigation() ) {
		return $classes;
	}
	$classes .= ' has-admin-navigation';
	// A classic screen gets the frame that the screens of the app have. The editor of posts has the whole space.
	$has_sheet = ! has_action( 'in_admin_header', 'wp_admin_app_print_start_script' ) && ! get_current_screen()?->is_block_editor();
	return $has_sheet ? "$classes has-admin-sheet" : $classes;
}
add_filter( 'admin_body_class', 'wp_admin_navigation_body_class' );

/**
 * Prints the setting for the classic menu in the profile.
 *
 * @param WP_User $user The user.
 */
function wp_print_admin_navigation_option( $user ) {
	?>
	<tr class="user-admin-navigation-wrap">
		<th scope="row"><?php _e( 'Admin menu' ); ?></th>
		<td>
			<input type="hidden" name="admin_navigation" value="" />
			<label for="admin_navigation">
				<input name="admin_navigation" type="checkbox" id="admin_navigation" value="classic"<?php checked( get_user_option( 'admin_navigation', $user->ID ), 'classic' ); ?> />
				<?php _e( 'Use the classic menu, with the pages of a section below it' ); ?>
			</label>
		</td>
	</tr>
	<?php
}
add_action( 'personal_options', 'wp_print_admin_navigation_option' );

/**
 * Saves the setting for the classic menu.
 *
 * @param int $user_id The user.
 */
function wp_save_admin_navigation_option( $user_id ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- `user-edit.php` checks it.
	$value = $_POST['admin_navigation'] ?? null;
	if ( null !== $value && current_user_can( 'edit_user', $user_id ) ) {
		update_user_option( $user_id, 'admin_navigation', 'classic' === $value ? 'classic' : '' );
	}
}
add_action( 'personal_options_update', 'wp_save_admin_navigation_option' );
add_action( 'edit_user_profile_update', 'wp_save_admin_navigation_option' );
