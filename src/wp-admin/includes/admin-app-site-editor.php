<?php
/**
 * Admin app: what is left of the Site Editor.
 *
 * Its parts are screens of the admin now, so `site-editor.php` only leads to them. Its code only runs when
 * the `admin_app_screens` filter turns the app off, for example for upstream's own tests of it.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Removes the entry of the Site Editor from the menu "Appearance".
 */
function wp_admin_app_remove_site_editor_page() {
	if ( wp_get_admin_app_screens() ) {
		remove_submenu_page( 'themes.php', 'site-editor.php' );
		// What a classic theme without styles for the editor has.
		remove_submenu_page( 'themes.php', 'site-editor.php?p=/pattern' );
	}
}
// Before the screens add theirs, so that the positions are right.
add_action( 'admin_menu', 'wp_admin_app_remove_site_editor_page', 9 );

/**
 * Leads from an address of the Site Editor to the screen that has the same now.
 *
 * Only people who could open it get there, and the other screen checks what they can do again.
 *
 * @global string $pagenow The filename of the current screen.
 */
function wp_admin_app_redirect_site_editor() {
	if ( 'site-editor.php' !== $GLOBALS['pagenow'] || ! current_user_can( 'edit_theme_options' ) || ! wp_get_admin_app_screens() ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what to show.
	wp_safe_redirect( admin_url( wp_get_site_editor_replacement( wp_unslash( $_GET ) ) ) );
	exit;
}
add_action( 'admin_init', 'wp_admin_app_redirect_site_editor' );

/**
 * Leads the other way when a site turned the app off: from the address of a screen to the Site Editor or the
 * classic menus, because links and bookmarks can still have the new address.
 */
function wp_admin_app_redirect_to_site_editor() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only picks what to show.
	if ( 'themes.php' !== $GLOBALS['pagenow'] || empty( $_GET['page'] ) || wp_get_admin_app_screens() ) {
		return;
	}
	$url = wp_get_site_editor_screen_origin( wp_unslash( $_GET ) );
	// phpcs:enable
	if ( $url ) {
		wp_safe_redirect( admin_url( $url ) );
		exit;
	}
}
// Before WordPress says that the page does not exist.
add_action( 'admin_menu', 'wp_admin_app_redirect_to_site_editor', 0 );

/**
 * Returns the address that one of the screens had before.
 *
 * @param array $query The arguments of the new address.
 * @return string|null The old one, relative to the admin, or null for another screen.
 */
function wp_get_site_editor_screen_origin( $query ) {
	$is_block_theme = wp_is_block_theme();
	if ( 'styles' === $query['page'] && ! empty( $query['wp_theme_preview'] ) ) {
		return add_query_arg( 'wp_theme_preview', rawurlencode( $query['wp_theme_preview'] ), 'site-editor.php' );
	}
	// A part of the styles, such as `/revisions`.
	$section = empty( $query['section'] ) || ! is_string( $query['section'] ) ? '' : '&section=' . rawurlencode( $query['section'] );
	return match ( $query['page'] ) {
		'styles'     => $is_block_theme ? "site-editor.php?p=/styles$section" : 'site-editor.php?p=/stylebook',
		'templates'  => 'wp_template_part' === ( $query['type'] ?? '' ) || ! $is_block_theme ? 'site-editor.php?p=/pattern&postType=wp_template_part' : 'site-editor.php?p=/template',
		'patterns'   => 'site-editor.php?p=/pattern',
		'navigation' => $is_block_theme ? 'site-editor.php?p=/navigation' : 'nav-menus.php',
		default      => null,
	};
}

/**
 * Puts the screens that the Site Editor had after "Themes" and "Add Theme", in this order.
 */
function wp_admin_app_order_appearance_menu() {
	global $submenu;
	$items = array();
	foreach ( $submenu['themes.php'] ?? array() as $item ) {
		$place = array_search( $item[2], array( 'themes.php', 'theme-install.php', 'styles', 'templates', 'patterns', 'navigation' ), true );

		$items[ false === $place ? 9 : $place ][] = $item;
	}
	if ( $items ) {
		ksort( $items );
		$submenu['themes.php'] = array_merge( ...$items ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The API has no way to do this.
	}
}
// After all of them are there.
add_action( 'admin_menu', 'wp_admin_app_order_appearance_menu', 12 );

/**
 * Returns the address that replaces one of the Site Editor.
 *
 * `tools/slopfork/site-screens.md` has a table of them.
 *
 * @param array $query The arguments of the old address.
 * @return string The new one, relative to the admin. Arguments that only the Site Editor had are not in it. All
 *                others are, such as `wp_theme_preview` or one of a plugin.
 */
function wp_get_site_editor_replacement( $query ) {
	$own  = array_flip( array( 'p', 'path', 'postType', 'postId', 'canvas', 'categoryId', 'categoryType', 'search', 'pageNumber', 'section', 'preview', 'styles', 'activeView', 'layout', 'quickEdit' ) );
	$args = array_filter( array_intersect_key( $query, $own ), 'is_string' ) + array_fill_keys( array_keys( $own ), '' );

	list( $path, $id ) = _wp_get_site_editor_route( $args );

	$url = $id ? _wp_get_site_editor_item_replacement( $path, $id, $args ) : null;
	$url = $url ?? _wp_get_site_editor_screen_replacement( $path, $args, isset( $query['wp_theme_preview'] ) );

	// What the new address has already counts.
	wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $new );
	$others = array_diff_key( $query, $own, $new );
	return $others ? add_query_arg( urlencode_deep( $others ), $url ) : $url;
}

/**
 * Returns what an address of the Site Editor is for. Its form changed twice.
 *
 * @access private
 *
 * @param string[] $args The arguments of the Site Editor.
 * @return string[] The first part of the path, such as `wp_template`, and the ID of the item, if there is one.
 */
function _wp_get_site_editor_route( $args ) {
	$path = trim( strtok( $args['p'], '?' ), '/' );
	if ( '' !== $path ) {
		return explode( '/', $path, 2 ) + array( 1 => '' );
	}
	$lists = array(
		'wp_global_styles'     => 'styles',
		'wp_template'          => 'template',
		'wp_template_part/all' => 'parts',
		'wp_template_part'     => 'parts',
		'wp_block'             => 'pattern',
		'patterns'             => 'pattern',
		'wp_navigation'        => 'navigation',
	);
	if ( '' !== $args['postType'] ) {
		return array( $args['postId'] ? $args['postType'] : $lists[ $args['postType'] ] ?? $args['postType'], $args['postId'] );
	}
	$path = trim( $args['path'], '/' );
	return array( $lists[ $path ] ?? $path, '' );
}

/**
 * Returns the editor of an item.
 *
 * @access private
 *
 * @param string   $type The post type.
 * @param string   $id   The ID.
 * @param string[] $args The arguments of the Site Editor.
 * @return string|null The address, or null when the item does not exist. The list is better then.
 */
function _wp_get_site_editor_item_replacement( $type, $id, $args ) {
	if ( is_numeric( $id ) ) {
		$post = get_post( (int) $id );
		if ( ! $post || $post->post_type !== $type || 'trash' === $post->post_status ) {
			return null;
		}
		if ( 'wp_navigation' === $type && 'edit' !== $args['canvas'] ) {
			return wp_admin_app_get_navigation_url( (string) $post->ID );
		}
		return "post.php?post=$post->ID&action=edit";
	}
	$exists = match ( $type ) {
		'wp_template', 'wp_template_part' => get_block_template( $id, $type ),
		'wp_block' => wp_get_synced_pattern( $id ),
		default => null,
	};
	if ( $exists ) {
		return add_query_arg(
			array(
				'post_type' => $type,
				'template'  => rawurlencode( $id ),
				'action'    => 'edit',
			),
			'post.php'
		);
	}
	// A pattern from code that is not synced can not be edited, only looked at.
	if ( 'wp_block' === $type ) {
		return wp_admin_app_get_patterns_url( array( 'pattern' => $id ) );
	}
	return null;
}

/**
 * Returns the screen that has a list or a part of the Site Editor now.
 *
 * @access private
 *
 * @param string   $path       The first part of the path.
 * @param string[] $args       The arguments of the Site Editor.
 * @param bool     $is_preview Whether it is for a theme that is not active.
 * @return string The address.
 */
function _wp_get_site_editor_screen_replacement( $path, $args, $is_preview ) {
	$is_block_theme = wp_is_block_theme();
	$has_styles     = $is_block_theme || current_theme_supports( 'editor-styles' ) || wp_theme_has_theme_json();
	$has_parts      = $is_block_theme || current_theme_supports( 'block-template-parts' );
	$add            = static fn( $url, $values ) => add_query_arg( array_map( 'rawurlencode', array_filter( $values ) ), $url );
	$paged          = (int) $args['pageNumber'] > 1 ? $args['pageNumber'] : '';

	if ( 'pattern' === $path && 'wp_template_part' === $args['postType'] || 'wp_template_part' === $path ) {
		$path = 'parts';
	}
	switch ( $path ) {
		case 'styles':
		case 'stylebook':
			if ( $has_styles ) {
				return $add(
					wp_admin_app_get_styles_url(),
					array(
						'section' => $args['section'],
						'preview' => 'stylebook' === $path || 'stylebook' === $args['preview'] ? 'stylebook' : '',
					)
				);
			}
			break;
		case 'template':
		case 'wp_template':
			if ( $is_block_theme ) {
				return $add(
					wp_admin_app_get_templates_url(),
					array(
						's'      => $args['search'],
						'paged'  => $paged,
						// The views are "All", or an author by name.
						'author' => in_array( $args['activeView'], array( 'all', 'active', 'user' ), true ) ? '' : $args['activeView'],
					)
				);
			}
			break;
		case 'parts':
			if ( $has_parts ) {
				return $add(
					wp_admin_app_get_templates_url( 'wp_template_part' ),
					array(
						's'     => $args['search'],
						'paged' => $paged,
						'area'  => 'all-parts' === $args['categoryId'] ? '' : $args['categoryId'],
					)
				);
			}
			break;
		case 'pattern':
		case 'wp_block':
			$is_group = in_array( $args['categoryId'], array( 'my-patterns', 'core/favorites', 'components', 'core/starter-content' ), true );
			return wp_admin_app_get_patterns_url(
				array_filter(
					array(
						'group'    => $is_group ? $args['categoryId'] : '',
						'category' => $is_group || 'all-patterns' === $args['categoryId'] ? '' : $args['categoryId'],
						's'        => $args['search'],
						'paged'    => $paged,
					)
				)
			);
		case 'navigation':
		case 'wp_navigation':
			if ( $is_block_theme || current_theme_supports( 'menus' ) || current_theme_supports( 'widgets' ) ) {
				return wp_admin_app_get_navigation_url();
			}
			break;
		case 'identity':
			if ( current_user_can( 'manage_options' ) ) {
				return 'options-general.php';
			}
			break;
	}
	// The lists of pages, and of post types of plugins.
	$type = get_post_type_object( $path );
	if ( $type && $type->show_ui && 'wp_navigation' !== $path && current_user_can( $type->cap->edit_posts ) ) {
		$statuses = array(
			'published' => 'publish',
			'drafts'    => 'draft',
			'future'    => 'future',
			'pending'   => 'pending',
			'private'   => 'private',
			'trash'     => 'trash',
		);
		return $add(
			'post' === $path ? 'edit.php' : "edit.php?post_type=$path",
			array(
				'post_status' => $statuses[ $args['activeView'] ] ?? '',
				's'           => $args['search'],
				'paged'       => $paged,
			)
		);
	}
	// The start: the panel with the styles of a theme, or what comes first in the menu.
	if ( $has_styles && ( $is_preview || $args['styles'] || ! $is_block_theme ) ) {
		return wp_admin_app_get_styles_url();
	}
	return $is_block_theme ? wp_admin_app_get_templates_url() : wp_admin_app_get_patterns_url();
}
