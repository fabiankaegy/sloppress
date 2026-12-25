<?php
/**
 * Admin app: the navigation menus, next to the site.
 *
 * The screen is at `themes.php?page=navigation`. It has a menu as a tree, and finds what someone can
 * add to it. Changes stay in the browser and in the preview until someone saves them. See
 * `gutenberg/routes/admin-screen/navigation/`.
 *
 * `WP_Editable_Menu` has the menus. The screen works in the same way for menus of blocks and for
 * classic ones.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds the screen to the admin menu, in place of the one for classic menus.
 */
function wp_admin_app_add_navigation_page() {
	if ( ! wp_get_admin_app_screens() ) {
		return;
	}
	$has_classic_menus = current_theme_supports( 'menus' ) || current_theme_supports( 'widgets' );
	if ( ! wp_is_block_theme() && ! $has_classic_menus ) {
		return;
	}
	wp_register_admin_app_page(
		'navigation',
		array(
			'parent'     => 'themes.php',
			'title'      => __( 'Navigation' ),
			'capability' => 'edit_theme_options',
			// After "Templates" and "Patterns".
			'position'   => 6,
			'data'       => 'wp_admin_app_get_navigation_screen',
			'script'     => 'wp-admin-app-navigation',
		)
	);
	remove_submenu_page( 'themes.php', 'nav-menus.php' );
	add_action( 'admin_init', 'wp_admin_app_redirect_classic_menus' );
}
add_action( 'admin_menu', 'wp_admin_app_add_navigation_page', 11 );

/**
 * Opens the screen for links to `nav-menus.php`.
 *
 * The classic screen only shows for people who chose it with the `admin_screen` argument, as for the other
 * screens, or when the `admin_app_screens` filter turns the app off. It also handles everything that its own forms and
 * links send.
 *
 * @global string $pagenow The filename of the current screen.
 */
function wp_admin_app_redirect_classic_menus() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only picks what to show.
	if ( 'nav-menus.php' !== $GLOBALS['pagenow'] || 'GET' !== $_SERVER['REQUEST_METHOD'] || ! wp_get_admin_app_screens() ) {
		return;
	}
	if ( isset( $_GET['admin_screen'] ) && in_array( $_GET['admin_screen'], array( 'app', 'classic' ), true ) ) {
		set_user_setting( 'screen_nav_menus', $_GET['admin_screen'] );
	}
	if ( ! in_array( $_GET['action'] ?? 'edit', array( 'edit', 'locations' ), true ) ) {
		return;
	}
	if ( 'classic' === get_user_setting( 'screen_nav_menus' ) && ( current_theme_supports( 'menus' ) || current_theme_supports( 'widgets' ) ) ) {
		add_action( 'all_admin_notices', 'wp_admin_app_print_screen_link', PHP_INT_MAX );
		return;
	}
	$key = '';
	if ( isset( $_GET['menu'] ) && is_numeric( $_GET['menu'] ) ) {
		$id  = (int) $_GET['menu'];
		$key = $id ? "classic-$id" : 'new';
	}
	// phpcs:enable
	wp_safe_redirect( admin_url( wp_admin_app_get_navigation_url( $key ) ) );
	exit;
}

/**
 * Determines whether a plugin adds a box to the classic screen for menus.
 *
 * Their HTML and scripts are made for that screen. Most plugins add them just before it shows, so this also
 * looks for their callbacks.
 *
 * @global array     $wp_meta_boxes The boxes of all screens.
 * @global WP_Hook[] $wp_filter     The callbacks of all hooks.
 *
 * @return bool Whether there is one.
 */
function wp_admin_app_has_menu_boxes() {
	global $wp_meta_boxes, $wp_filter;
	if ( ! empty( $wp_meta_boxes['nav-menus'] ) || has_action( 'load-nav-menus.php' ) ) {
		return true;
	}
	$callbacks = array_merge( ...array_values( $wp_filter['admin_head-nav-menus.php']->callbacks ?? array() ) );
	unset( $callbacks['_wp_delete_orphaned_draft_menu_items'] );
	return (bool) $callbacks;
}

/**
 * Opens the menu "Appearance" on the list and in the editor of a navigation menu.
 *
 * @global string $submenu_file The current entry of the submenu.
 *
 * @param string $parent_file The parent of the current screen.
 * @return string The parent.
 */
function wp_admin_app_set_navigation_parent( $parent_file ) {
	if ( 'edit.php?post_type=wp_navigation' !== $parent_file ) {
		return $parent_file;
	}
	$GLOBALS['submenu_file'] = 'navigation'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- This is what the filter is for.
	return 'themes.php';
}
add_filter( 'parent_file', 'wp_admin_app_set_navigation_parent' );

/**
 * Opens the screen for a new menu instead of an empty editor.
 *
 * @global string $typenow The post type.
 */
function wp_admin_app_redirect_new_navigation() {
	if ( 'wp_navigation' === $GLOBALS['typenow'] ) {
		wp_safe_redirect( admin_url( wp_admin_app_get_navigation_url( 'new' ) ) );
		exit;
	}
}
add_action( 'load-post-new.php', 'wp_admin_app_redirect_new_navigation' );

/**
 * Returns the URL of the screen for a menu.
 *
 * @param string $key Optional. The key of the menu. See WP_Editable_Menu::get_key(). Default the main menu.
 * @return string The URL, without the path of the admin.
 */
function wp_admin_app_get_navigation_url( $key = '' ) {
	return 'themes.php?page=navigation' . ( $key ? '&menu=' . rawurlencode( $key ) : '' );
}

/**
 * Returns what the screen shows.
 *
 * The argument `menu` of the URL has the key of a menu, or `new` for one that nobody saved. That can be a
 * copy of the menu in the argument `from`. So a new menu, a copy and a menu of blocks from a classic one all
 * start here, and nothing is on the site before someone saves it.
 *
 * @return array The data. See `NavigationData` in `gutenberg/routes/admin-screen/navigation/types.ts`.
 */
function wp_admin_app_get_navigation_screen() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads.
	$get = static fn( $name ) => isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? wp_unslash( $_GET[ $name ] ) : '';
	// phpcs:enable
	$key    = $get( 'menu' );
	$is_new = 'new' === $key;
	$source = WP_Editable_Menu::find( $get( 'from' ) );
	$menu   = $is_new ? WP_Editable_Menu::create() : WP_Editable_Menu::find( $key ) ?? WP_Editable_Menu::get_main();
	if ( $is_new ) {
		$items = $source ? wp_admin_app_copy_menu_items( $source->get_items(), $menu instanceof WP_Block_Menu ) : array();
		$name  = __( 'New menu' );
		if ( $source ) {
			/* translators: %s: Name of a menu. */
			$name = $source::class === $menu::class ? sprintf( __( 'Copy of %s' ), $source->get_name() ) : $source->get_name();
		}
	} else {
		$items = $menu->get_items();
		$name  = $menu->get_name();
		$name  = $name ? $name : __( 'Navigation' );
	}

	$identities = array();
	$items      = wp_admin_app_describe_menu_items( $items, $identities );
	$is_classic = $menu instanceof WP_Classic_Menu;
	$reach      = $is_new ? array() : wp_admin_app_get_menu_reach( $menu );
	$places     = $menu->get_locations();
	$classic    = $is_classic && ( current_theme_supports( 'menus' ) || current_theme_supports( 'widgets' ) ) ? "nav-menus.php?action=edit&menu=$menu->id&admin_screen=classic" : null;
	if ( $is_new ) {
		$locations = array();
	} elseif ( ! $menu->id ) {
		// The first menu of a site goes to the first place, which is for the main menu.
		$locations = array_slice( array_column( $places, 'name' ), 0, 1 );
	} else {
		$locations = array_column( array_filter( $places, static fn( $place ) => $place['menu'] === $menu->get_key() ), 'name' );
	}
	return array(
		'title'         => $name,
		'key'           => $is_new ? 'new' : $menu->get_key(),
		'isNew'         => $is_new,
		'isClassic'     => $is_classic,
		'version'       => $is_new ? '' : $menu->get_version(),
		'menus'         => wp_admin_app_get_menu_choices(),
		'menu'          => $items,
		'hasNewPages'   => $menu->has_new_pages(),
		'locations'     => $locations,
		'places'        => $places,
		'shownIn'       => $reach,
		// The editor for posts, with all settings of the blocks.
		'editUrl'       => ! $is_classic && $menu->id && current_user_can( 'edit_post', $menu->id ) ? get_edit_post_link( $menu->id, 'raw' ) : null,
		'classicUrl'    => $classic && wp_admin_app_has_menu_boxes() ? $classic : null,
		'classicLabel'  => __( 'Classic screen' ),
		'classicInfo'   => __( 'Has the boxes that your plugins add.' ),
		// For the fields of plugins that need the scripts of that screen.
		'fieldsUrl'     => $classic,
		'convertUrl'    => $is_classic && wp_is_block_theme() ? wp_admin_app_get_navigation_url( 'new' ) . "&from={$menu->get_key()}" : null,
		'previewNonce'  => wp_create_nonce( 'wp-menu-preview' ),
		'homeUrl'       => home_url( '/' ),
		'draft'         => wp_generate_uuid4(),
		'view'          => get_user_setting( 'site_menu_view', null ),
		'sources'       => wp_admin_app_get_menu_item_sources( ! $is_classic ),
		'suggestions'   => wp_admin_app_get_menu_item_suggestions( array_keys( $identities ), 1 ),
		'canCreatePage' => current_user_can( get_post_type_object( 'page' )->cap->create_posts ),
		'selected'      => $get( 'item' ),
	);
}

/**
 * Returns all menus for the menu that switches between them.
 *
 * @return array[] {
 *     The menus.
 *
 *     @type string $key       The key.
 *     @type string $name      The name.
 *     @type bool   $isClassic Whether it is a classic menu.
 *     @type string $url       The URL of the screen.
 * }
 */
function wp_admin_app_get_menu_choices() {
	return array_map(
		static fn( $menu ) => array(
			'key'       => $menu->get_key(),
			'name'      => $menu->get_name() ? $menu->get_name() : __( '(no title)' ),
			'isClassic' => $menu instanceof WP_Classic_Menu,
			'url'       => wp_admin_app_get_navigation_url( $menu->get_key() ),
		),
		WP_Editable_Menu::get_all()
	);
}

/**
 * Returns where visitors see a menu.
 *
 * @param WP_Editable_Menu $menu The menu.
 * @return array[] The template parts and templates, see wp_get_navigation_block_locations(), or the locations
 *                 of a classic theme, which only have a `label`.
 */
function wp_admin_app_get_menu_reach( $menu ) {
	if ( $menu instanceof WP_Classic_Menu ) {
		return array_map(
			static fn( $place ) => array(
				'label'        => $place['label'],
				'url'          => '',
				'isEverywhere' => false,
				'templates'    => array(),
			),
			array_values( array_filter( $menu->get_locations(), static fn( $place ) => $menu->id && $place['menu'] === $menu->get_key() ) )
		);
	}
	$locations = wp_get_navigation_block_locations();
	return array_merge(
		$menu->id ? $locations[ $menu->id ] ?? array() : array(),
		wp_get_default_navigation_id() === $menu->id ? $locations[0] ?? array() : array()
	);
}

/**
 * Prepares the items of a menu for another one.
 *
 * @param array[] $items      The items. See wp_get_menu_items().
 * @param bool    $has_blocks Whether the other menu can have blocks. If not, pages take the place of their list.
 * @return array[] The items.
 */
function wp_admin_app_copy_menu_items( $items, $has_blocks ) {
	$copies = array();
	foreach ( $items as $item ) {
		if ( $item['content'] && ! $has_blocks ) {
			if ( 'core/page-list' === $item['name'] ) {
				array_push( $copies, ...wp_get_page_menu_items( (int) ( $item['attrs']['parentPageID'] ?? 0 ) ) );
			} elseif ( 'core/home-link' === $item['name'] ) {
				$copies[] = wp_get_home_menu_item();
			}
			continue;
		}
		if ( ! $item['content'] ) {
			// An item of a classic menu has no label when it has the title of its page.
			$item['attrs'] += array( 'label' => esc_html( wp_admin_app_describe_menu_item( $item )['label'] ) );
			if ( 'post_tag' === ( $item['attrs']['type'] ?? '' ) ) {
				$item['attrs']['type'] = 'tag';
			}
			unset( $item['attrs']['itemId'] );
		}
		$item['children'] = wp_admin_app_copy_menu_items( $item['children'], $has_blocks );
		$copies[]         = $item;
	}
	return $copies;
}

/**
 * Adds what the screen shows to the items of a menu.
 *
 * @param array[] $items      The items. See wp_get_menu_items().
 * @param true[]  $identities The keys are what is in the menu. By reference.
 * @return array[] The items, with an `info` each. See `ItemInfo` in `types.ts`.
 */
function wp_admin_app_describe_menu_items( $items, &$identities ) {
	foreach ( $items as &$item ) {
		$item['info'] = wp_admin_app_describe_menu_item( $item );
		if ( isset( $item['info']['identity'] ) ) {
			$identities[ $item['info']['identity'] ] = true;
		}
		$item['children'] = wp_admin_app_describe_menu_items( $item['children'], $identities );
	}
	return $items;
}

/**
 * Returns what the screen shows for an item of a menu.
 *
 * @param array $item The item. See wp_get_menu_items().
 * @return array The data. See `ItemInfo` in `types.ts`.
 */
function wp_admin_app_describe_menu_item( $item ) {
	$attrs = $item['attrs'];
	$label = html_entity_decode( wp_strip_all_tags( (string) ( $attrs['label'] ?? '' ) ), ENT_QUOTES );
	$kind  = $attrs['kind'] ?? '';
	$type  = $attrs['type'] ?? '';
	$id    = (int) ( $attrs['id'] ?? 0 );
	$url   = (string) ( $attrs['url'] ?? '' );
	$info  = null;

	if ( 'core/home-link' === $item['name'] || ( ! $id && $url && untrailingslashit( $url ) === untrailingslashit( home_url() ) ) ) {
		$info = wp_admin_app_describe_front_page();
	} elseif ( $item['content'] ) {
		return wp_admin_app_describe_menu_block( $item );
	} elseif ( $id && ( 'post-type' === $kind || post_type_exists( $type ) ) && get_post( $id ) ) {
		$info = wp_admin_app_describe_linked_post( get_post( $id ) );
	} elseif ( $id && 'taxonomy' === $kind ) {
		$term = get_term( $id );
		$info = $term instanceof WP_Term ? wp_admin_app_describe_linked_term( $term ) : null;
	} elseif ( 'post-type-archive' === $kind && post_type_exists( $type ) ) {
		$info = wp_admin_app_describe_linked_archive( get_post_type_object( $type ) );
	}

	if ( ! $info ) {
		// This is how people make a label without a link in a classic menu.
		$url  = '#' === $url ? '' : $url;
		$info = array(
			'kind'      => $url ? 'link' : 'folder',
			'kindLabel' => $url ? _x( 'Link', 'navigation item' ) : _x( 'Folder', 'navigation item' ),
			'label'     => $url ? $url : __( 'Folder' ),
			'viewUrl'   => $url,
			'status'    => $id ? _x( 'Deleted', 'navigation item' ) : null,
			'isGone'    => $id > 0,
		);
	}
	if ( isset( $info['identity'] ) ) {
		$info['original'] = $info['label'];
	}
	if ( $label ) {
		$info['label'] = $label;
	}
	return $info;
}

/**
 * Describes a block that is not a link, such as a search field.
 *
 * @param array $item The item. See wp_get_menu_items().
 * @return array The data. See `ItemInfo` in `types.ts`.
 */
function wp_admin_app_describe_menu_block( $item ) {
	if ( 'core/page-list' === $item['name'] ) {
		$parent = (int) ( $item['attrs']['parentPageID'] ?? 0 );
		return array(
			'kind'      => 'block',
			'kindLabel' => _x( 'Automatic', 'navigation item' ),
			'label'     => $parent
				/* translators: %s: Page title. */
				? sprintf( __( 'Pages below “%s”' ), html_entity_decode( get_the_title( $parent ), ENT_QUOTES ) )
				: __( 'All pages' ),
		);
	}
	$type   = WP_Block_Type_Registry::get_instance()->get_registered( $item['name'] );
	$labels = str_starts_with( $item['name'], 'core/' ) ? array(
		'label'              => __( 'Label' ),
		'placeholder'        => __( 'Placeholder' ),
		'buttonText'         => __( 'Button text' ),
		'isLink'             => __( 'Link to the homepage' ),
		'displayLoginAsForm' => __( 'Display login as form' ),
		'redirectToCurrent'  => __( 'Redirect to current URL' ),
	) : array();
	$fields = array();
	foreach ( $type ? $type->get_attributes() : array() as $name => $attribute ) {
		$label = $attribute['label'] ?? $labels[ $name ] ?? null;
		// What is in the HTML of the block can only change in the editor.
		if ( $label && ! isset( $attribute['source'] ) && ! isset( $attribute['enum'] ) && in_array( $attribute['type'] ?? '', array( 'string', 'boolean' ), true ) ) {
			$fields[] = array(
				'id'      => $name,
				'type'    => 'boolean' === $attribute['type'] ? 'boolean' : 'text',
				'label'   => $label,
				'default' => $attribute['default'] ?? null,
			);
		}
	}
	return array(
		'kind'      => 'block',
		'kindLabel' => __( 'Block' ),
		'label'     => $type ? $type->title : $item['name'],
		'fields'    => $fields,
	);
}

/**
 * Returns the blocks that a menu can have, apart from links.
 *
 * @return array[] The items. See wp_get_menu_items().
 */
function wp_admin_app_get_block_menu_items() {
	$registry = WP_Block_Type_Registry::get_instance();
	$names    = $registry->get_registered( 'core/navigation' )->allowed_blocks ?? array();
	foreach ( $registry->get_all_registered() as $name => $type ) {
		if ( in_array( 'core/navigation', array_merge( $type->parent ?? array(), $type->ancestor ?? array() ), true ) ) {
			$names[] = $name;
		}
	}
	// What the editor puts in it.
	$inner_blocks = array(
		'core/buttons' => array(
			array(
				'name'       => 'core/button',
				'attributes' => array(
					'text' => __( 'Button' ),
					'url'  => '#',
				),
			),
		),
	);
	$items        = array();
	foreach ( array_diff( array_unique( $names ), array( 'core/navigation-link', 'core/navigation-submenu', 'core/home-link' ) ) as $name ) {
		$content = $registry->is_registered( $name ) ? WP_Block_Markup::create(
			array(
				array(
					'name'        => $name,
					'innerBlocks' => $inner_blocks[ $name ] ?? array(),
				),
			)
		) : null;
		if ( is_string( $content ) ) {
			$items[] = array(
				'uid'      => "block-$name",
				'name'     => $name,
				'attrs'    => parse_blocks( $content )[0]['attrs'],
				'content'  => $content,
				'children' => array(),
			);
		}
	}
	return $items;
}

/**
 * Returns the pages that the block "Page List" shows, as links that someone can change.
 *
 * @param int    $parent_id The page whose children to return, or 0 for all pages.
 * @return array[] The items, with an `info` each.
 */
function wp_admin_app_get_page_list_items( $parent_id ) {
	$identities = array();
	return wp_admin_app_describe_menu_items( wp_get_page_menu_items( (int) $parent_id ), $identities );
}

/**
 * Describes the homepage, which is a page or the latest posts.
 *
 * @return array The data. See `ItemInfo` in `types.ts`.
 */
function wp_admin_app_describe_front_page() {
	$page = 'page' === get_option( 'show_on_front' ) ? get_post( (int) get_option( 'page_on_front' ) ) : null;
	if ( $page ) {
		return wp_admin_app_describe_linked_post( $page );
	}
	return array(
		'kind'        => 'homepage',
		'kindLabel'   => _x( 'Homepage', 'navigation item' ),
		'identity'    => 'front',
		'label'       => __( 'Home' ),
		'path'        => '/',
		'viewUrl'     => home_url( '/' ),
		'templateUrl' => wp_admin_app_get_template_edit_url( array( 'front-page', 'home', 'index' ) ),
	);
}

/**
 * Describes a post that a menu can link to.
 *
 * @param WP_Post $post The post.
 * @return array The data. See `ItemInfo` in `types.ts`.
 */
function wp_admin_app_describe_linked_post( $post ) {
	$is_front = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID;
	$is_posts = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_for_posts' ) === $post->ID;
	$is_page  = 'page' === $post->post_type;
	$status   = 'publish' === $post->post_status ? null : get_post_status_object( $post->post_status );
	$type     = get_post_type_object( $post->post_type );
	if ( $is_front ) {
		$kind_label = _x( 'Homepage', 'navigation item' );
	} elseif ( $is_posts ) {
		$kind_label = _x( 'Posts page', 'navigation item' );
	} else {
		$kind_label = $type->labels->singular_name;
	}
	$info = array(
		'kind'      => $is_front ? 'homepage' : ( $is_posts ? 'posts-page' : ( $is_page ? 'page' : 'post' ) ),
		'kindLabel' => $kind_label,
		'identity'  => $is_front ? 'front' : "post:$post->ID",
		'label'     => html_entity_decode( get_the_title( $post ), ENT_QUOTES ),
		'path'      => wp_admin_app_get_site_path( get_permalink( $post ) ),
		'viewUrl'   => $status ? get_preview_post_link( $post ) : get_permalink( $post ),
		'status'    => $status ? $status->label : null,
		'isGone'    => 'trash' === $post->post_status,
	);
	if ( '' === $info['label'] ) {
		$info['label'] = __( '(no title)' );
	}
	if ( $is_posts ) {
		// Nobody sees the content of this page.
		$info['templateUrl'] = wp_admin_app_get_template_edit_url( array( 'home', 'index' ) );
	} elseif ( current_user_can( 'edit_post', $post->ID ) ) {
		$info['editUrl'] = get_edit_post_link( $post, 'raw' );
	}
	return $info;
}

/**
 * Describes the archive of a term that a menu can link to.
 *
 * @param WP_Term $term The term.
 * @return array The data. See `ItemInfo` in `types.ts`.
 */
function wp_admin_app_describe_linked_term( $term ) {
	$taxonomy = $term->taxonomy;
	$name     = array(
		'category' => 'category',
		'post_tag' => 'tag',
	)[ $taxonomy ] ?? "taxonomy-$taxonomy";
	$url      = get_term_link( $term );
	return array(
		'kind'        => 'category' === $taxonomy ? 'category' : 'tag',
		'kindLabel'   => get_taxonomy( $taxonomy )->labels->singular_name,
		'identity'    => "term:$term->term_id",
		'label'       => html_entity_decode( $term->name, ENT_QUOTES ),
		'path'        => wp_admin_app_get_site_path( $url ),
		'viewUrl'     => $url,
		'templateUrl' => wp_admin_app_get_template_edit_url( array( "$name-$term->slug", "$name-$term->term_id", $name, 'taxonomy', 'archive', 'index' ) ),
	);
}

/**
 * Describes the archive of a post type that a menu can link to.
 *
 * @param WP_Post_Type $type The post type.
 * @return array The data. See `ItemInfo` in `types.ts`.
 */
function wp_admin_app_describe_linked_archive( $type ) {
	$url = (string) get_post_type_archive_link( $type->name );
	return array(
		'kind'        => 'archive',
		'kindLabel'   => _x( 'Archive', 'navigation item' ),
		'identity'    => "archive:$type->name",
		'label'       => $type->labels->name,
		'path'        => wp_admin_app_get_site_path( $url ),
		'viewUrl'     => $url,
		'templateUrl' => wp_admin_app_get_template_edit_url( array( "archive-$type->name", 'archive', 'index' ) ),
	);
}

/**
 * Returns the kinds of items that someone can add to a menu, apart from links and folders.
 *
 * @param bool $has_blocks Optional. Whether the menu can have blocks. Default false.
 * @return array[] {
 *     The kinds.
 *
 *     @type string $id    'archive', 'block', or 'post:' or 'term:' and the name of the post type or taxonomy.
 *                         A kind of a plugin has 'plugin:' and its number.
 *     @type string $label The label.
 * }
 */
function wp_admin_app_get_menu_item_sources( $has_blocks = false ) {
	// Core has a filter of its own in there.
	require_once ABSPATH . 'wp-admin/includes/nav-menu.php';
	$sources = array();
	foreach ( get_post_types( array( 'show_in_nav_menus' => true ), 'objects' ) as $type ) {
		/** This filter is documented in wp-admin/includes/nav-menu.php */
		$type = apply_filters( 'nav_menu_meta_box_object', $type );
		if ( $type ) {
			$sources[] = array(
				'id'    => "post:$type->name",
				'label' => $type->labels->name,
			);
		}
	}
	if ( wp_admin_app_get_archive_menu_items() ) {
		$sources[] = array(
			'id'    => 'archive',
			'label' => __( 'Archives' ),
		);
	}
	foreach ( get_taxonomies( array( 'show_in_nav_menus' => true ), 'objects' ) as $taxonomy ) {
		/** This filter is documented in wp-admin/includes/nav-menu.php */
		$taxonomy = apply_filters( 'nav_menu_meta_box_object', $taxonomy );
		if ( $taxonomy ) {
			$sources[] = array(
				'id'    => "term:$taxonomy->name",
				'label' => $taxonomy->labels->name,
			);
		}
	}
	foreach ( wp_admin_app_get_plugin_menu_item_types() as $number => $type ) {
		$sources[] = array(
			'id'    => "plugin:$number",
			'label' => $type['title'],
		);
	}
	if ( $has_blocks ) {
		$sources[] = array(
			'id'    => 'block',
			'label' => __( 'Blocks' ),
		);
	}
	// What most menus have comes first.
	$order    = array_flip( array( 'post:page', 'post:post', 'archive', 'term:category', 'term:post_tag', 'block' ) );
	$get_rank = static fn( $source ) => $order[ $source['id'] ] ?? count( $order );
	usort( $sources, static fn( $a, $b ) => $get_rank( $a ) <=> $get_rank( $b ) );
	return $sources;
}

/**
 * Returns the kinds of items that plugins add, such as the pages of an account.
 *
 * Plugins describe them for the Customizer. On the classic screen, they have boxes with their own HTML.
 *
 * @return array[] The kinds. See the filter `customize_nav_menu_available_item_types`.
 */
function wp_admin_app_get_plugin_menu_item_types() {
	/** This filter is documented in wp-includes/class-wp-customize-nav-menus.php */
	$types = apply_filters( 'customize_nav_menu_available_item_types', array() );
	return array_values( array_filter( (array) $types, static fn( $type ) => ! empty( $type['title'] ) && ! empty( $type['type'] ) ) );
}

/**
 * Returns the items that a plugin adds.
 *
 * @param array $type One of wp_admin_app_get_plugin_menu_item_types().
 * @param int   $page The page of the result, from 1.
 * @return array[] The items. See wp_get_menu_items().
 */
function wp_admin_app_get_plugin_menu_items( $type, $page ) {
	/** This filter is documented in wp-includes/class-wp-customize-nav-menus.php */
	$found = apply_filters( 'customize_nav_menu_available_items', array(), $type['type'], $type['object'] ?? '', $page - 1 );
	$items = array();
	foreach ( (array) $found as $item ) {
		if ( empty( $item['title'] ) || empty( $item['url'] ) ) {
			continue;
		}
		$items[] = array(
			'uid'      => 'plugin-' . md5( $item['title'] . $item['url'] ),
			'name'     => 'core/navigation-link',
			'attrs'    => array(
				'label' => esc_html( $item['title'] ),
				'url'   => sanitize_url( $item['url'] ),
				'kind'  => 'custom',
			),
			'content'  => '',
			'children' => array(),
		);
	}
	return $items;
}

/**
 * Finds what someone can add to a menu.
 *
 * @param string $search What someone typed, or an empty string for the most likely ones.
 * @param string $source One of wp_admin_app_get_menu_item_sources(), or an empty string for all.
 * @param int    $page   The page of the result, from 1.
 * @param array  $in_menu    The identities of what is in the menu, which the most likely ones leave out.
 * @param bool   $has_blocks Whether the menu can have blocks.
 * @return array {
 *     The result.
 *
 *     @type array[] $items   The items, with an `info` each.
 *     @type bool    $hasMore Whether there is another page.
 * }
 */
function wp_admin_app_find_menu_items( $search, $source, $page, $in_menu, $has_blocks ) {
	$search = trim( (string) $search );
	$page   = max( 1, (int) $page );
	if ( '' === $search && ! $source ) {
		return wp_admin_app_get_menu_item_suggestions( array_filter( (array) $in_menu, 'is_string' ), $page );
	}

	if ( preg_match( '#^(https?:/)?/#i', $search ) ) {
		$item = wp_admin_app_get_menu_item_by_url( WP_Http::make_absolute_url( $search, home_url( '/' ) ) );
		if ( $item ) {
			$identities = array();
			return array(
				'items'   => wp_admin_app_describe_menu_items( array( $item ), $identities ),
				'hasMore' => false,
			);
		}
	}

	$items        = array();
	$blocks       = array();
	$plugin_types = wp_admin_app_get_plugin_menu_item_types();
	$has_more     = false;
	$post_types   = array();
	$taxonomies   = array();
	foreach ( $source ? array( array( 'id' => (string) $source ) ) : wp_admin_app_get_menu_item_sources( $has_blocks ) as $candidate ) {
		list( $kind, $name ) = explode( ':', $candidate['id'], 2 ) + array( 1 => '' );
		if ( 'post' === $kind && get_post_type_object( $name )?->show_in_nav_menus ) {
			$post_types[] = $name;
		} elseif ( 'term' === $kind && get_taxonomy( $name )?->show_in_nav_menus ) {
			$taxonomies[] = $name;
		} elseif ( 'archive' === $kind && 1 === $page ) {
			$items = array_filter(
				wp_admin_app_get_archive_menu_items(),
				static fn( $item ) => '' === $search || false !== mb_stripos( $item['attrs']['label'], $search )
			);
		} elseif ( 'plugin' === $kind && isset( $plugin_types[ $name ] ) ) {
			$blocks = array_merge(
				$blocks,
				array_filter(
					wp_admin_app_get_plugin_menu_items( $plugin_types[ $name ], $page ),
					static fn( $item ) => '' === $search || false !== mb_stripos( $item['attrs']['label'], $search )
				)
			);
		} elseif ( 'block' === $kind && 1 === $page && $has_blocks ) {
			$blocks = array_merge(
				$blocks,
				array_filter(
					wp_admin_app_get_block_menu_items(),
					static fn( $item ) => '' === $search || false !== mb_stripos( wp_admin_app_describe_menu_block( $item )['label'], $search )
				)
			);
		}
	}
	if ( $post_types ) {
		list( $items_of_posts, $has_more ) = wp_admin_app_get_post_menu_items(
			array(
				'post_type'      => $post_types,
				's'              => $search,
				'search_columns' => array( 'post_title' ),
				'paged'          => $page,
			)
		);
		$items                             = array_merge( $items_of_posts, $items );
	}
	if ( $taxonomies ) {
		$terms    = get_terms(
			array(
				'taxonomy'   => $taxonomies,
				'hide_empty' => false,
				'name__like' => $search,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'number'     => 20,
				'offset'     => 20 * ( $page - 1 ),
			)
		);
		$has_more = $has_more || 20 === count( $terms );
		$items    = array_merge( $items, array_map( 'wp_get_term_menu_item', $terms ) );
	}

	$identities = array();
	$items      = wp_admin_app_describe_menu_items( array_merge( array_values( $items ), array_values( $blocks ) ), $identities );
	if ( '' !== $search && 1 === $page ) {
		// What starts with the search is most likely what someone looks for.
		$get_rank = static function ( $item ) use ( $search ) {
			$position = mb_stripos( $item['info']['label'], $search );
			return 0 === $position ? ( mb_strlen( $item['info']['label'] ) === mb_strlen( $search ) ? 0 : 1 ) : 2;
		};
		usort( $items, static fn( $a, $b ) => $get_rank( $a ) <=> $get_rank( $b ) );
	}
	return array(
		'items'   => $items,
		'hasMore' => $has_more,
	);
}

/**
 * Returns a link to the page or post that has an address, so that it has a name.
 *
 * @param string $url The address.
 * @return array|null The item, or null when nothing has that address. See wp_get_menu_items().
 */
function wp_admin_app_get_menu_item_by_url( $url ) {
	if ( untrailingslashit( $url ) === untrailingslashit( home_url() ) ) {
		return wp_get_home_menu_item();
	}
	$id   = url_to_postid( $url );
	$post = $id ? get_post( $id ) : null;
	return $post && ( 'publish' === $post->post_status || current_user_can( 'edit_post', $post->ID ) ) ? wp_get_post_menu_item( $post ) : null;
}

/**
 * Returns what a menu most likely lacks: the newest published pages that are not in it, and archives.
 *
 * @param string[] $in_menu The identities of what is in the menu.
 * @param int      $page    The page of the result, from 1. The first one has fewer pages, so that the archives
 *                          are not far down.
 * @return array See wp_admin_app_find_menu_items().
 */
function wp_admin_app_get_menu_item_suggestions( $in_menu, $page ) {
	$ids = array( (int) get_option( 'page_on_front' ) );
	foreach ( $in_menu as $identity ) {
		if ( str_starts_with( $identity, 'post:' ) ) {
			$ids[] = (int) substr( $identity, 5 );
		}
	}
	list( $items, $has_more ) = wp_admin_app_get_post_menu_items(
		array(
			'post_type'      => array( 'page' ),
			'post_status'    => 'publish',
			'post__not_in'   => $ids, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- As many as a menu has.
			'posts_per_page' => 1 === $page ? 6 : 20,
			'offset'         => 1 === $page ? 0 : 6 + 20 * ( $page - 2 ),
		)
	);
	if ( 1 === $page ) {
		array_unshift( $items, wp_get_home_menu_item() );
		array_push( $items, ...wp_admin_app_get_archive_menu_items() );
	}
	$identities = array();
	$items      = wp_admin_app_describe_menu_items( $items, $identities );
	return array(
		'items'   => array_values( array_filter( $items, static fn( $item ) => ! in_array( $item['info']['identity'], $in_menu, true ) ) ),
		'hasMore' => $has_more,
	);
}

/**
 * Returns links to posts, with the newest or the best match first.
 *
 * @param array $query Arguments for WP_Query.
 * @return array The items, and whether there are more. See wp_get_menu_items().
 */
function wp_admin_app_get_post_menu_items( $query ) {
	$query += array(
		'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private' ),
		'posts_per_page'   => 20,
		'orderby'          => empty( $query['s'] ) ? 'date' : 'relevance',
		'suppress_filters' => false,
	);
	$posts  = get_posts( $query );
	$items  = array();
	foreach ( $posts as $post ) {
		if ( 'publish' === $post->post_status || current_user_can( 'edit_post', $post->ID ) ) {
			$items[] = wp_get_post_menu_item( $post );
		}
	}
	return array( $items, count( $posts ) === $query['posts_per_page'] );
}

/**
 * Returns links to the archives of post types.
 *
 * @return array[] The items. See wp_get_menu_items().
 */
function wp_admin_app_get_archive_menu_items() {
	$items = array();
	foreach ( get_post_types( array( 'show_in_nav_menus' => true ), 'objects' ) as $type ) {
		if ( $type->has_archive ) {
			$items[] = wp_get_archive_menu_item( $type );
		}
	}
	return $items;
}

/**
 * Creates a page for a menu. It is a draft, so visitors do not see it in the menu until someone publishes it.
 *
 * @param string $title The title.
 * @return array|null The item, with its `info`, or null when it did not work.
 */
function wp_admin_app_create_menu_page( $title ) {
	$id = wp_insert_post(
		wp_slash(
			array(
				'post_type'  => 'page',
				'post_title' => (string) $title,
			)
		)
	);
	if ( ! $id ) {
		return null;
	}
	$identities = array();
	return wp_admin_app_describe_menu_items( array( wp_get_post_menu_item( get_post( $id ) ) ), $identities )[0];
}

/**
 * Returns the URL of the editor for the first template that the theme has.
 *
 * @param string[] $slugs The slugs of templates, with the most specific one first.
 * @return string|null The URL, or null when the theme has none of them.
 */
function wp_admin_app_get_template_edit_url( $slugs ) {
	static $templates = null;
	$templates      ??= wp_list_pluck( get_block_templates(), 'id', 'slug' );
	foreach ( $slugs as $slug ) {
		if ( isset( $templates[ $slug ] ) ) {
			return 'post.php?post_type=wp_template&template=' . rawurlencode( $templates[ $slug ] ) . '&action=edit';
		}
	}
	return null;
}

/**
 * Returns the part of an address after the site.
 *
 * @param string $url A URL of the site.
 * @return string The path, such as '/about/'.
 */
function wp_admin_app_get_site_path( $url ) {
	$home = untrailingslashit( home_url() );
	return str_starts_with( $url, $home ) ? rawurldecode( substr( $url, strlen( $home ) ) ) : $url;
}

/**
 * Saves a menu.
 *
 * @param string $key     The key of the menu, or `new`.
 * @param string $version The version that the screen has. See WP_Editable_Menu::get_version().
 * @param array  $data    The menu. See WP_Editable_Menu::save().
 * @param string $draft   Optional. What identifies the screen that sends this, so that it can save again when
 *                        the answer got lost, for example because of an error in a plugin. Default empty.
 * @return string|WP_Error The key of the menu, or an error.
 */
function wp_admin_app_save_menu( $key, $version, $data, $draft = '' ) {
	$saves = 'saved_menu_' . get_current_user_id() . '_' . sanitize_key( $draft );
	$last  = $draft ? get_transient( $saves ) : false;
	if ( 'new' === $key && ! empty( $last['key'] ) && WP_Editable_Menu::find( $last['key'] ) ) {
		// The last try has created it already.
		$key = $last['key'];
	}
	// A new menu gets its key while it is saved.
	$find = static function () use ( &$key ) {
		return $key ? WP_Editable_Menu::find( $key ) : WP_Editable_Menu::get_main();
	};
	$menu = 'new' === $key ? WP_Editable_Menu::create() : $find();
	if ( ! $menu ) {
		return new WP_Error( 'menu_not_found', __( 'This menu no longer exists.' ) );
	}
	$current = 'new' === $key ? '' : $menu->get_version();
	if ( 'new' !== $key && $current !== $version && ( $last['version'] ?? null ) !== $current ) {
		return new WP_Error( 'menu_changed', __( 'Someone else changed this menu. Reload the screen to see their version.' ) );
	}
	if ( 'new' === $key ) {
		// These run before the hooks of plugins, which can stop the request.
		add_action(
			'transition_post_status',
			static function ( $new_status, $old_status, $post ) use ( &$key ) {
				$key = 'new' === $key && 'wp_navigation' === $post->post_type ? (string) $post->ID : $key;
			},
			PHP_INT_MIN,
			3
		);
		add_action(
			'create_nav_menu',
			static function ( $id ) use ( &$key ) {
				$key = 'new' === $key ? "classic-$id" : $key;
			},
			PHP_INT_MIN
		);
	}
	if ( $draft ) {
		// This also runs after a fatal error or `wp_die()` in a hook.
		add_action(
			'shutdown',
			static function () use ( $saves, $find, &$key ) {
				$version = $find()?->get_version();
				if ( $version ) {
					set_transient( $saves, compact( 'key', 'version' ), HOUR_IN_SECONDS );
				}
			}
		);
	}
	$name = trim( (string) $data['name'] );
	try {
		$saved = $menu->save(
			array(
				'name'        => '' === $name ? __( 'Navigation' ) : $name,
				'items'       => (array) $data['items'],
				'hasNewPages' => ! empty( $data['hasNewPages'] ),
				'locations'   => array_filter( (array) $data['locations'], 'is_string' ),
			)
		);
	} catch ( Throwable $error ) {
		error_log( (string) $error );
		return new WP_Error(
			'menu_save_error',
			( $find()?->get_version() ?? '' ) === $current
				? __( 'The navigation could not be saved, because a plugin or the theme caused an error.' )
				: __( 'A plugin or the theme caused an error while the menu was saved. Some changes may be missing, so check your site.' ),
			array( 'status' => 500 )
		);
	}
	return is_wp_error( $saved )
		? new WP_Error( $saved->get_error_code(), wp_strip_all_tags( $saved->get_error_message() ) )
		: $saved->get_key();
}

/**
 * Deletes a menu.
 *
 * @param string $key   The key of the menu.
 * @return WP_Error|null An error when that did not work.
 */
function wp_admin_app_delete_menu( $key ) {
	return WP_Editable_Menu::find( (string) $key )?->delete()
		? null
		: new WP_Error( 'menu_not_deleted', __( 'Reload the page and try again.' ) );
}

/**
 * Returns what plugins add to the settings of an item of a classic menu.
 *
 * @param int    $item_id The ID of the `nav_menu_item` post.
 * @return string The HTML.
 */
function wp_admin_app_get_menu_item_fields( $item_id ) {
	return WP_Classic_Menu::get_custom_fields( (int) $item_id );
}

/**
 * Registers the functions that the screen calls. See `gutenberg/routes/admin-screen/navigation/functions.ts`.
 */
function wp_admin_app_register_navigation_functions() {
	wp_register_admin_app_function(
		'navigation/save',
		array(
			'callback'            => 'wp_admin_app_save_menu',
			'permission_callback' => static fn() => current_user_can( 'edit_theme_options' ),
		)
	);
	// Another screen opens after these, so the answer does not need the current one.
	wp_register_admin_app_function(
		'navigation/create',
		array(
			'callback'            => static fn( $menu, $draft = '' ) => wp_admin_app_save_menu( 'new', '', $menu, $draft ),
			'permission_callback' => static fn() => current_user_can( 'edit_theme_options' ),
			'is_readonly'         => true,
		)
	);
	wp_register_admin_app_function(
		'navigation/delete',
		array(
			'callback'            => 'wp_admin_app_delete_menu',
			'permission_callback' => static fn() => current_user_can( 'edit_theme_options' ),
			'is_readonly'         => true,
		)
	);
	wp_register_admin_app_function(
		'navigation/get-item-fields',
		array(
			'callback'            => 'wp_admin_app_get_menu_item_fields',
			'permission_callback' => static fn() => current_user_can( 'edit_theme_options' ),
			'is_readonly'         => true,
		)
	);
	wp_register_admin_app_function(
		'navigation/find-items',
		array(
			'callback'            => 'wp_admin_app_find_menu_items',
			'permission_callback' => static fn() => current_user_can( 'edit_theme_options' ),
			'is_readonly'         => true,
		)
	);
	wp_register_admin_app_function(
		'navigation/get-page-items',
		array(
			'callback'            => 'wp_admin_app_get_page_list_items',
			'permission_callback' => static fn() => current_user_can( 'edit_theme_options' ),
			'is_readonly'         => true,
		)
	);
	// The menu with the page is only saved later.
	wp_register_admin_app_function(
		'navigation/create-page',
		array(
			'callback'            => 'wp_admin_app_create_menu_page',
			'permission_callback' => static fn() => current_user_can( 'edit_theme_options' ) && current_user_can( get_post_type_object( 'page' )->cap->create_posts ),
			'is_readonly'         => true,
		)
	);
}
add_action( 'admin_init', 'wp_admin_app_register_navigation_functions' );
