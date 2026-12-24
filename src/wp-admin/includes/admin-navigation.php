<?php
/**
 * The navigation of the admin: the groups of the menu, the row with the pages of the current
 * section, and the favorite pages of a user.
 *
 * It only changes how the menu is printed. `$menu` and `$submenu` stay what WordPress and
 * plugins put into them. The browser makes the row and opens the other sections, see
 * `admin-navigation.js`.
 *
 * @package WordPress
 */

/**
 * Checks whether the menu has groups, and shows the pages of the current section above the screen.
 * Otherwise, it is the classic menu, with these pages below the section.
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
 * Returns the address of a page in the admin menu, as `_wp_menu_output()` prints it.
 *
 * @param string $slug        The slug of the page.
 * @param string $parent_slug The slug of the item that it is below.
 * @return string The address, relative to the admin.
 */
function wp_get_admin_submenu_url( $slug, $parent_slug ) {
	$file        = strtok( $slug, '?' );
	$parent_file = strtok( $parent_slug, '?' );
	$is_page     = get_plugin_page_hook( $slug, $parent_slug )
		|| ( file_exists( WP_PLUGIN_DIR . "/$file" ) && ! file_exists( ABSPATH . "wp-admin/$file" ) );

	return $is_page
		? esc_url_raw( add_query_arg( 'page', $slug, file_exists( ABSPATH . "wp-admin/$parent_file" ) ? $parent_slug : 'admin.php' ) )
		: str_replace( '&amp;', '&', $slug );
}

/**
 * Returns the favorite pages of the user, as items of the admin menu. Pages that do not exist now,
 * for example because their plugin is not active, are not in it.
 *
 * @param array $menu    The menu.
 * @param array $submenu The pages below its items.
 * @return array The items, in the order that the user added them.
 */
function wp_get_favorite_admin_menu_items( $menu, $submenu ) {
	$favorites = (array) get_user_option( 'admin_menu_favorites' );
	if ( ! array_filter( $favorites ) ) {
		return array();
	}

	$items = array_fill_keys( $favorites, null );
	foreach ( $menu as $parent_item ) {
		foreach ( $submenu[ $parent_item[2] ] ?? array() as $page ) {
			$url = wp_get_admin_submenu_url( $page[2], $parent_item[2] );
			if ( array_key_exists( $url, $items ) && current_user_can( $page[1] ) ) {
				$items[ $url ] ??= array( $page[0], $page[1], esc_url( $url ), $page[3] ?? '', 'menu-top menu-favorite', 'menu-favorite-' . md5( $url ), $parent_item[6] ?? '' );
			}
		}
	}
	return array_values( array_filter( $items ) );
}

/**
 * Prints the admin menu: the search, and the items in groups.
 *
 * @param array $menu    The menu.
 * @param array $submenu The pages below its items.
 */
function wp_print_admin_navigation( $menu, $submenu ) {
	if ( wp_script_is( 'wp-core-commands', 'enqueued' ) ) {
		printf(
			'<li id="menu-search" class="hide-if-no-js"><button type="button" aria-haspopup="dialog">%s<span class="wp-menu-name">%s</span><kbd>%s</kbd></button></li>',
			wp_get_icon( 'core-admin/search' ),
			esc_html__( 'Search' ),
			// As in the toolbar.
			preg_match( '/Macintosh|Mac OS X|Mac_PowerPC/i', $_SERVER['HTTP_USER_AGENT'] ?? '' )
				? esc_html_x( '⌘K', 'keyboard shortcut to open the command palette' )
				: esc_html_x( 'Ctrl+K', 'keyboard shortcut to open the command palette' )
		);
	}

	$menu  = wp_group_admin_menu( $menu );
	$start = 0;
	while ( isset( $menu[ $start ] ) && 'menu-dashboard' === ( $menu[ $start ][5] ?? '' ) ) {
		++$start;
	}
	array_splice( $menu, $start, 0, wp_get_favorite_admin_menu_items( $menu, $submenu ) );
	_wp_menu_output( $menu, $submenu );
}

/**
 * Prints the element for the pages of the current section. The browser fills it from the menu before
 * the first paint, so plugins only have to change the menu.
 */
function wp_print_admin_section() {
	if ( ! wp_has_admin_navigation() ) {
		return;
	}
	printf(
		'<nav id="wp-admin-section" class="hide-if-no-js" hidden data-nonce="%1$s" data-more="%2$s"><ul></ul><button type="button" class="wp-admin-section__favorite" data-add="%3$s" data-remove="%4$s">%5$s%6$s</button></nav>',
		esc_attr( wp_create_nonce( 'admin-menu-favorite' ) ),
		esc_attr__( 'More' ),
		esc_attr__( 'Add to favorites' ),
		esc_attr__( 'Remove from favorites' ),
		wp_get_icon( 'core-admin/heart', array( 'size' => 20 ) ),
		wp_get_icon( 'core-admin/heart-filled', array( 'size' => 20 ) )
	);
	wp_print_inline_script_tag( 'wpAdminNavigation.start();' );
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
 * Adds a page to the favorites in the admin menu, or removes it.
 */
function wp_ajax_admin_menu_favorite() {
	check_ajax_referer( 'admin-menu-favorite' );

	// It is only compared with the addresses in the menu, and `sanitize_text_field()` would remove encoded characters.
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$url       = is_string( $_POST['url'] ?? null ) ? wp_check_invalid_utf8( wp_unslash( $_POST['url'] ) ) : '';
	$favorites = array_diff( array_filter( (array) get_user_option( 'admin_menu_favorites' ) ), array( $url ) );
	if ( ! empty( $_POST['favorite'] ) && '' !== $url && strlen( $url ) <= 500 && count( $favorites ) < 50 ) {
		$favorites[] = $url;
	}
	update_user_option( get_current_user_id(), 'admin_menu_favorites', array_values( $favorites ) );
	wp_send_json_success();
}
add_action( 'wp_ajax_admin-menu-favorite', 'wp_ajax_admin_menu_favorite' );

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
