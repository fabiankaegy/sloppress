<?php
/**
 * Navigation menus as trees of items, for the screen "Navigation" of the admin and its preview.
 *
 * An item is a block of the menu, so everything that the screen does not know about stays as it is. A
 * classic menu has items of the same form, see WP_Classic_Menu. The option `site_menu` says which menu
 * the Navigation blocks show that do not name one.
 *
 * @package WordPress
 */

/**
 * Returns the ID of the menu that visitors see in the header of a block theme.
 *
 * @return int The ID of the `wp_navigation` post, or 0 when the site has none.
 */
function wp_get_site_menu_id() {
	$ref = wp_get_header_navigation_id();
	return $ref ? $ref : wp_get_default_navigation_id();
}

/**
 * Returns the menu that a Navigation block shows when it does not name one.
 *
 * @return int The ID of the `wp_navigation` post, or 0 when there is none.
 */
function wp_get_default_navigation_id() {
	$id = (int) get_option( 'site_menu' );
	if ( $id && 'wp_navigation' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ) {
		return $id;
	}
	// The same as WP_Navigation_Fallback::get_most_recently_published_navigation().
	$menus = get_posts(
		array(
			'post_type'      => 'wp_navigation',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'order'          => 'DESC',
			'orderby'        => 'date',
			'fields'         => 'ids',
		)
	);
	return $menus ? $menus[0] : 0;
}

/**
 * Returns the menu that the first Navigation block in a header of the theme names.
 *
 * @return int The ID of the `wp_navigation` post, or 0 when the block does not name one.
 */
function wp_get_header_navigation_id() {
	if ( ! wp_is_block_theme() ) {
		return 0;
	}
	$headers = get_block_templates( array( 'area' => 'header' ), 'wp_template_part' );
	usort( $headers, static fn( $a, $b ) => ( 'header' === $b->slug ) <=> ( 'header' === $a->slug ) );
	foreach ( $headers as $header ) {
		$blocks = wp_find_blocks_in_template( $header->content, 'core/navigation' );
		if ( $blocks ) {
			$id = (int) ( $blocks[0]['attrs']['ref'] ?? 0 );
			return $id && 'publish' === get_post_status( $id ) ? $id : 0;
		}
	}
	return 0;
}

/**
 * Returns the blocks of a type in the content of a template, including those in patterns.
 *
 * @param string $content The content.
 * @param string $name    The name of a block of WordPress, such as `core/navigation`.
 * @return array[] Parsed blocks.
 */
function wp_find_blocks_in_template( $content, $name ) {
	if ( ! has_block( $name, $content ) && ! has_block( 'core/pattern', $content ) ) {
		return array();
	}
	$found  = array();
	$blocks = resolve_pattern_blocks( parse_blocks( $content ) );
	while ( $blocks ) {
		$block = array_shift( $blocks );
		if ( $name === $block['blockName'] ) {
			$found[] = $block;
		}
		$blocks = array_merge( $block['innerBlocks'], $blocks );
	}
	return $found;
}

/**
 * Returns where visitors see each menu of a block theme: in which template parts and templates.
 *
 * @return array[] {
 *     The ID of the menu is the key. Navigation blocks that do not name a menu have the key 0. Each entry
 *     is a list of the template parts that a template uses, and of the templates that have the menu on
 *     their own.
 *
 *     @type string   $label        The title.
 *     @type string   $url          The address of its editor.
 *     @type bool     $isEverywhere Whether all templates use the template part.
 *     @type string[] $templates    The titles of the templates that use the template part.
 * }
 */
function wp_get_navigation_block_locations() {
	$locations = array();
	if ( ! wp_is_block_theme() ) {
		return $locations;
	}
	$templates = get_block_templates();
	$parts     = array_column( get_block_templates( array(), 'wp_template_part' ), null, 'slug' );
	$add       = static function ( $template, $used_in ) use ( &$locations, $templates ) {
		$ids = array();
		foreach ( wp_find_blocks_in_template( $template->content, 'core/navigation' ) as $block ) {
			$id = (int) ( $block['attrs']['ref'] ?? 0 );
			// Some blocks have their own links.
			if ( $id || ! array_filter( wp_list_pluck( $block['innerBlocks'], 'blockName' ) ) ) {
				$ids[ $id ] = true;
			}
		}
		foreach ( array_keys( $ids ) as $id ) {
			$locations[ $id ][] = array(
				'label'        => $template->title,
				'url'          => 'post.php?post_type=' . $template->type . '&template=' . rawurlencode( $template->id ) . '&action=edit',
				'isEverywhere' => count( $used_in ) === count( $templates ),
				'templates'    => $used_in,
			);
		}
	};

	$used_in = array();
	foreach ( $templates as $template ) {
		// A template part can have other ones.
		$found = array();
		$next  = array( $template );
		while ( $next ) {
			foreach ( wp_find_blocks_in_template( array_shift( $next )->content, 'core/template-part' ) as $block ) {
				$slug = $block['attrs']['slug'] ?? '';
				if ( isset( $parts[ $slug ] ) && ! isset( $found[ $slug ] ) ) {
					$found[ $slug ]     = true;
					$used_in[ $slug ][] = $template->title;
					$next[]             = $parts[ $slug ];
				}
			}
		}
	}
	foreach ( $used_in as $slug => $titles ) {
		$add( $parts[ $slug ], $titles );
	}
	foreach ( $templates as $template ) {
		$add( $template, array() );
	}
	return $locations;
}

/**
 * Converts the blocks of a navigation menu to items.
 *
 * @param array[] $blocks Parsed blocks.
 * @param string  $path   Optional. The start of the IDs. Default 'item'.
 * @return array[] {
 *     The items.
 *
 *     @type string  $uid      An ID that is unique in the menu.
 *     @type string  $name     The name of the block.
 *     @type array   $attrs    The attributes of the block.
 *     @type string  $content  The markup of a block that is not a link. Empty for a link.
 *     @type array[] $children The items of the submenu.
 * }
 */
function wp_get_menu_items( $blocks, $path = 'item' ) {
	$items = array();
	foreach ( array_values( $blocks ) as $index => $block ) {
		if ( null === $block['blockName'] ) {
			continue;
		}
		$uid     = "$path-$index";
		$is_link = in_array( $block['blockName'], array( 'core/navigation-link', 'core/navigation-submenu' ), true );
		$items[] = array(
			'uid'      => $uid,
			'name'     => $block['blockName'],
			'attrs'    => $block['attrs'],
			'content'  => $is_link ? '' : serialize_block( $block ),
			'children' => $is_link ? wp_get_menu_items( $block['innerBlocks'], $uid ) : array(),
		);
	}
	return $items;
}

/**
 * Returns what the block "Page List" shows as items of a menu, with the pages below them as submenus.
 *
 * @param int            $parent_id Optional. The page whose children to return. Default 0 for all pages.
 * @param WP_Post[]|null $pages     Optional. All pages.
 * @return array[] The items. See wp_get_menu_items().
 */
function wp_get_page_menu_items( $parent_id = 0, $pages = null ) {
	$pages ??= get_pages( array( 'sort_column' => 'menu_order,post_title' ) );
	$items   = array();
	foreach ( $pages as $page ) {
		if ( (int) $page->post_parent === $parent_id ) {
			$items[] = wp_get_post_menu_item( $page, wp_get_page_menu_items( $page->ID, $pages ) );
		}
	}
	return $items;
}

/**
 * Returns a link to a post as an item of a menu.
 *
 * @param WP_Post $post     The post.
 * @param array[] $children Optional. The items of its submenu.
 * @return array The item. See wp_get_menu_items().
 */
function wp_get_post_menu_item( $post, $children = array() ) {
	return array(
		'uid'      => "post-$post->ID",
		'name'     => 'core/navigation-link',
		'attrs'    => array(
			'label' => esc_html( get_the_title( $post ) ),
			'type'  => $post->post_type,
			'id'    => $post->ID,
			'url'   => get_permalink( $post ),
			'kind'  => 'post-type',
		),
		'content'  => '',
		'children' => $children,
	);
}

/**
 * Returns a link to the archive of a term as an item of a menu.
 *
 * @param WP_Term $term The term.
 * @return array The item. See wp_get_menu_items().
 */
function wp_get_term_menu_item( $term ) {
	return array(
		'uid'      => "term-$term->term_id",
		'name'     => 'core/navigation-link',
		'attrs'    => array(
			'label' => esc_html( html_entity_decode( $term->name, ENT_QUOTES ) ),
			// The block has this name for it.
			'type'  => 'post_tag' === $term->taxonomy ? 'tag' : $term->taxonomy,
			'id'    => $term->term_id,
			'url'   => get_term_link( $term ),
			'kind'  => 'taxonomy',
		),
		'content'  => '',
		'children' => array(),
	);
}

/**
 * Returns a link to the archive of a post type as an item of a menu.
 *
 * @param WP_Post_Type $type The post type.
 * @return array The item. See wp_get_menu_items().
 */
function wp_get_archive_menu_item( $type ) {
	return array(
		'uid'      => "archive-$type->name",
		'name'     => 'core/navigation-link',
		'attrs'    => array(
			'label' => esc_html( $type->labels->name ),
			'type'  => $type->name,
			'url'   => get_post_type_archive_link( $type->name ),
			'kind'  => 'post-type-archive',
		),
		'content'  => '',
		'children' => array(),
	);
}

/**
 * Returns a link to the homepage as an item of a menu.
 *
 * @return array The item. See wp_get_menu_items().
 */
function wp_get_home_menu_item() {
	return array(
		'uid'      => 'front',
		'name'     => 'core/navigation-link',
		'attrs'    => array(
			'label' => __( 'Home' ),
			'url'   => home_url( '/' ),
			'kind'  => 'custom',
		),
		'content'  => '',
		'children' => array(),
	);
}

/**
 * Converts items to the blocks of a navigation menu.
 *
 * @param array[] $items      The items. See wp_get_menu_items().
 * @param bool    $is_preview Optional. Whether each block gets the ID of its item. Default false.
 * @return array[] The blocks.
 */
function wp_get_menu_item_blocks( $items, $is_preview = false ) {
	$blocks = array();
	foreach ( $items as $item ) {
		if ( ! is_array( $item ) || ! is_string( $item['name'] ?? null ) ) {
			continue;
		}
		$children = is_array( $item['children'] ?? null ) ? $item['children'] : array();
		if ( ! empty( $item['content'] ) && is_string( $item['content'] ) ) {
			$block = parse_blocks( $item['content'] )[0];
			// Its comment can have JSON that is not valid.
			$block['attrs'] ??= array();
			// Someone can change the settings that are only in the comment of the block. The rest stays as it is.
			$old = array_filter( $block['attrs'], 'is_scalar' );
			$new = array_filter( (array) ( $item['attrs'] ?? array() ), 'is_scalar' );
			if ( $old != $new ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- The order does not matter.
				$block['attrs'] = $new + array_diff_key( $block['attrs'], $old );
			}
		} else {
			$attrs        = is_array( $item['attrs'] ?? null ) ? $item['attrs'] : array();
			$inner_blocks = wp_get_menu_item_blocks( $children, $is_preview );
			$block        = array(
				// A label without a link only makes sense with a submenu.
				'blockName'    => $inner_blocks || empty( $attrs['url'] ) ? 'core/navigation-submenu' : 'core/navigation-link',
				'attrs'        => $attrs,
				'innerBlocks'  => $inner_blocks,
				'innerHTML'    => '',
				'innerContent' => array_fill( 0, count( $inner_blocks ), null ),
			);
		}
		if ( $is_preview ) {
			$block['attrs']['menuItem'] = (string) ( $item['uid'] ?? '' );
		}
		$blocks[] = $block;
	}
	return $blocks;
}

/**
 * Shows changes to a menu that nobody saved, in the preview next to the menu.
 *
 * The screen "Navigation" sends the items of the menu and where it shows to a page of the site, which
 * answers with that page. They stay in a transient of the user, so that the next page in the preview has
 * them too.
 */
function wp_prepare_menu_preview() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads.
	$draft = isset( $_GET['wp-menu-preview'] ) && is_string( $_GET['wp-menu-preview'] ) ? sanitize_key( $_GET['wp-menu-preview'] ) : '';
	$key   = isset( $_GET['wp-menu'] ) && is_string( $_GET['wp-menu'] ) ? sanitize_key( $_GET['wp-menu'] ) : '';
	// phpcs:enable
	if ( ! $draft || is_admin() || ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}

	$name  = 'menu_preview_' . get_current_user_id() . '_' . $draft;
	$draft = get_transient( $name );
	if ( isset( $_POST['menu'], $_POST['nonce'] ) && wp_verify_nonce( $_POST['nonce'], 'wp-menu-preview' ) ) {
		$draft = json_decode( wp_unslash( $_POST['menu'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The blocks escape it.
		set_transient( $name, $draft, HOUR_IN_SECONDS );
	}

	add_filter( 'show_admin_bar', '__return_false' );
	add_action( 'wp_enqueue_scripts', 'wp_enqueue_menu_preview_script' );
	add_action(
		'init',
		static function () use ( $key, $draft ) {
			$menu = 'new' === $key ? WP_Editable_Menu::create() : ( $key ? WP_Editable_Menu::find( $key ) : WP_Editable_Menu::get_main() );
			if ( ! $menu ) {
				return;
			}
			$items = $draft['items'] ?? null;
			$items = is_array( $items ) ? $items : ( $menu->id || ! $key ? $menu->get_items() : array() );
			// Without a draft, the menu shows where it does on the site.
			$locations = $draft['locations'] ?? null;
			if ( ! is_array( $locations ) ) {
				$places    = array_filter( $menu->get_locations(), static fn( $place ) => $place['menu'] === $key || ! $key );
				$locations = array_column( $places, 'name' );
			}
			if ( $menu instanceof WP_Classic_Menu ) {
				wp_preview_classic_menu( $menu->id, $items, $locations );
			} else {
				wp_preview_block_menu( $menu->id, $items, in_array( WP_Block_Menu::DEFAULT_LOCATION, $locations, true ) );
			}
		},
		PHP_INT_MAX
	);
}
add_action( 'after_setup_theme', 'wp_prepare_menu_preview', PHP_INT_MAX );

/**
 * Gives the Navigation blocks that show a menu the items of the preview.
 *
 * @param int     $menu_id    The ID of the `wp_navigation` post, or 0 for one that nobody saved.
 * @param array[] $items      The items.
 * @param bool    $is_default Whether the blocks that do not name a menu show it.
 */
function wp_preview_block_menu( $menu_id, $items, $is_default ) {
	add_filter(
		'render_block_data',
		static function ( $block ) use ( $menu_id, $items, $is_default ) {
			if ( 'core/navigation' !== $block['blockName'] || isset( $block['attrs']['menuPreview'] ) ) {
				return $block;
			}
			$ref = (int) ( $block['attrs']['ref'] ?? 0 );
			if ( ! $ref && array_filter( wp_list_pluck( $block['innerBlocks'], 'blockName' ) ) ) {
				return $block;
			}
			if ( $ref ? $ref !== $menu_id : ! $is_default ) {
				return $block;
			}
			unset( $block['attrs']['ref'] );
			$block['attrs']['menuPreview'] = true;
			$block['innerBlocks']          = wp_get_menu_item_blocks( $items, true );
			$block['innerContent']         = array_fill( 0, count( $block['innerBlocks'] ), null );
			if ( ! $block['innerBlocks'] ) {
				// The block would show another menu when it is empty.
				add_filter( 'block_core_navigation_render_fallback', '__return_empty_array', PHP_INT_MAX );
			}
			return $block;
		}
	);
	add_filter(
		'render_block',
		static function ( $html, $block ) {
			if ( isset( $block['attrs']['menuPreview'] ) ) {
				return wp_mark_menu_in_preview( $html );
			}
			return isset( $block['attrs']['menuItem'] ) ? wp_mark_menu_item_in_preview( $html, $block['attrs']['menuItem'] ) : $html;
		},
		PHP_INT_MAX,
		2
	);
}

/**
 * Gives `wp_nav_menu()` the items of the preview when it shows a menu.
 *
 * @param int      $menu_id   The ID of the menu, or 0 for one that nobody saved.
 * @param array[]  $items     The items.
 * @param string[] $locations The names of the locations that show it.
 */
function wp_preview_classic_menu( $menu_id, $items, $locations ) {
	if ( ! $menu_id ) {
		$menu_id = PHP_INT_MAX;
		$new     = (object) array(
			'term_id'          => $menu_id,
			'term_taxonomy_id' => $menu_id,
			'name'             => '',
			'slug'             => 'new',
			'count'            => 1,
		);
		add_filter( 'wp_get_nav_menu_object', static fn( $found, $menu ) => $menu === $menu_id || $menu === $new ? $new : $found, PHP_INT_MAX, 2 );
	}
	add_filter(
		'theme_mod_nav_menu_locations',
		static fn( $menus ) => array_fill_keys( $locations, $menu_id )
			+ array_filter( (array) $menus, static fn( $menu ) => (int) $menu !== $menu_id ),
		PHP_INT_MAX
	);
	add_filter(
		'wp_get_nav_menu_items',
		static fn( $posts, $menu ) => $menu->term_id === $menu_id ? wp_get_preview_menu_posts( $items ) : $posts,
		PHP_INT_MAX,
		2
	);
	add_filter(
		'nav_menu_item_attributes',
		static function ( $attributes, $post ) {
			if ( isset( $post->preview_uid ) ) {
				$attributes['data-menu-item'] = $post->preview_uid;
			}
			return $attributes;
		},
		PHP_INT_MAX,
		2
	);
	add_filter(
		'wp_nav_menu',
		static function ( $html, $args ) use ( $menu_id ) {
			$menu = wp_get_nav_menu_object( $args->menu );
			return $menu && $menu->term_id === $menu_id ? wp_mark_menu_in_preview( $html, false ) : $html;
		},
		PHP_INT_MAX,
		2
	);
}

/**
 * Converts items to what `wp_get_nav_menu_items()` returns.
 *
 * @param array[] $items     The items. See wp_get_menu_items().
 * @param int     $parent_id Optional. The item that they are below. Default 0.
 * @param true[]  $used      Optional. The keys are the IDs of the items before them. By reference.
 * @return object[] The posts.
 */
function wp_get_preview_menu_posts( $items, $parent_id = 0, &$used = array() ) {
	$posts = array();
	foreach ( $items as $item ) {
		$attrs = (array) ( $item['attrs'] ?? array() ) + array( 'kind' => 'custom' );
		$id    = (int) ( $attrs['id'] ?? 0 );
		// The settings of plugins belong to the post that is saved. A copy of an item has none yet.
		$item_id = (int) ( $attrs['itemId'] ?? 0 );
		$post    = $item_id ? get_post( $item_id ) : null;
		$post    = $post && 'nav_menu_item' === $post->post_type ? wp_setup_nav_menu_item( clone $post ) : new stdClass();
		if ( ! isset( $post->ID ) || isset( $used[ $item_id ] ) ) {
			$item_id = PHP_INT_MAX - count( $used ) - 1;
		}
		$used[ $item_id ] = true;

		$label = (string) ( $attrs['label'] ?? '' );
		if ( '' === $label ) {
			$label = $post->title ?? '';
		}
		foreach (
			array(
				'ID'               => $item_id,
				'db_id'            => $item_id,
				'post_type'        => 'nav_menu_item',
				'post_parent'      => 'post-type' === $attrs['kind'] ? (int) wp_get_post_parent_id( $id ) : 0,
				'menu_order'       => count( $used ),
				'menu_item_parent' => (string) $parent_id,
				'type'             => str_replace( '-', '_', (string) $attrs['kind'] ),
				'object'           => (string) ( $attrs['type'] ?? 'custom' ),
				'object_id'        => (string) ( $id ? $id : $item_id ),
				'title'            => $label,
				'url'              => esc_url( $attrs['url'] ?? '' ),
				'target'           => empty( $attrs['opensInNewTab'] ) ? '' : '_blank',
				'attr_title'       => (string) ( $attrs['title'] ?? '' ),
				'description'      => (string) ( $attrs['description'] ?? '' ),
				'classes'          => explode( ' ', (string) ( $attrs['className'] ?? '' ) ),
				'xfn'              => (string) ( $attrs['rel'] ?? '' ),
				'preview_uid'      => (string) ( $item['uid'] ?? '' ),
			) as $name => $value
		) {
			$post->$name = $value;
		}
		array_push( $posts, $post, ...wp_get_preview_menu_posts( (array) ( $item['children'] ?? array() ), $item_id, $used ) );
	}
	return $posts;
}

/**
 * Marks the elements of an item, so that the preview can find them.
 *
 * @param string $html The HTML of a block.
 * @param string $uid  The ID of the item.
 * @return string The HTML.
 */
function wp_mark_menu_item_in_preview( $html, $uid ) {
	// The list of all pages has an element for each.
	$processor = WP_HTML_Processor::create_fragment( $html );
	$depth     = 0;
	while ( $processor->next_tag() ) {
		$depth = $depth ? $depth : $processor->get_current_depth();
		if ( $processor->get_current_depth() === $depth ) {
			$processor->set_attribute( 'data-menu-item', $uid );
		}
	}
	return $processor->get_updated_html();
}

/**
 * Marks the element of a menu, so that the screen can replace it.
 *
 * @param string $html          The HTML.
 * @param bool   $is_for_router Optional. Whether the router of the site replaces it, which keeps the scripts of
 *                              blocks working. It can not render the handlers in the HTML of themes. Default true.
 * @return string The HTML.
 */
function wp_mark_menu_in_preview( $html, $is_for_router = true ) {
	$processor = new WP_HTML_Tag_Processor( $html );
	if ( ! $processor->next_tag() ) {
		return $html;
	}
	static $number = 0;
	$processor->set_attribute( 'data-wp-router-region', 'site-menu-' . ++$number );
	if ( ! $is_for_router ) {
		return $processor->get_updated_html();
	}
	if ( null === $processor->get_attribute( 'data-wp-interactive' ) ) {
		$processor->set_attribute( 'data-wp-interactive', 'wp/menu-preview' );
	}
	$html = $processor->get_updated_html();

	// The browser moves elements before it has this HTML. New keys make the router replace them all,
	// because it would compare them with a page that is not there anymore.
	$processor = WP_HTML_Processor::create_fragment( $html );
	$depth     = $processor->next_tag() ? $processor->get_current_depth() + 1 : 0;
	$key       = wp_generate_uuid4();
	while ( $processor->next_tag() ) {
		if ( $processor->get_current_depth() === $depth ) {
			$processor->set_attribute( 'data-wp-key', wp_unique_id( "$key-" ) );
		}
	}
	return $processor->get_updated_html();
}

/**
 * Lets the screen "Navigation" replace the menu in the preview, with the router of the site.
 */
function wp_enqueue_menu_preview_script() {
	wp_register_script(
		'wp-menu-preview',
		false,
		array(),
		false,
		array(
			'in_footer'           => true,
			'module_dependencies' => array( '@wordpress/interactivity-router' ),
		)
	);
	wp_enqueue_script( 'wp-menu-preview' );
	wp_add_inline_script(
		'wp-menu-preview',
		'window.wpShowMenu = ( html ) => import( "@wordpress/interactivity-router" ).then( ( { actions } ) => actions.navigate( location.href, { html, force: true, replace: true, loadingAnimation: false, screenReaderAnnouncement: false } ) );'
	);
}

/**
 * Changes the items of all menus of blocks, for example after the title of a page changed.
 *
 * It does not depend on who is logged in, so filters for the content of users do not change the menu.
 *
 * @param callable $change Gets the items of a menu and the ID of its post, and returns the new items.
 */
function wp_update_block_menus( $change ) {
	$posts = get_posts(
		array(
			'post_type'      => 'wp_navigation',
			'post_status'    => 'publish',
			'posts_per_page' => 100,
		)
	);
	foreach ( $posts as $post ) {
		$items = wp_get_menu_items( parse_blocks( $post->post_content ) );
		$new   = $change( $items, $post->ID );
		if ( $new === $items ) {
			continue;
		}
		$is_filtered = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $is_filtered ) {
			kses_remove_filters();
		}
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $post->ID,
					'post_content' => serialize_blocks( wp_get_menu_item_blocks( $new ) ),
				)
			)
		);
		if ( $is_filtered ) {
			kses_init_filters();
		}
	}
}

/**
 * Changes the links of menus to something that has a new title or address.
 *
 * A link that had the old title gets the new one. One with a name of its own keeps it.
 *
 * @param string $kind      'post-type' or 'taxonomy'.
 * @param int    $id        The ID of the post or term.
 * @param string $old_title The title before, as HTML.
 * @param string $new_title The title now, as HTML.
 */
function wp_update_links_in_menus( $kind, $id, $old_title, $new_title ) {
	$to_text = static fn( $html ) => html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES );
	$update  = static function ( $items ) use ( &$update, $to_text, $kind, $id, $old_title, $new_title ) {
		foreach ( $items as &$item ) {
			$attrs = $item['attrs'];
			if ( ( $attrs['kind'] ?? '' ) === $kind && ! empty( $attrs['id'] ) ) {
				$url = 'taxonomy' === $kind ? get_term_link( (int) $attrs['id'] ) : get_permalink( (int) $attrs['id'] );
				if ( is_string( $url ) ) {
					$item['attrs']['url'] = $url;
				}
				if ( (int) $attrs['id'] === $id && $to_text( $attrs['label'] ?? '' ) === $to_text( $old_title ) ) {
					$item['attrs']['label'] = esc_html( $to_text( $new_title ) );
				}
			}
			$item['children'] = $update( $item['children'] );
		}
		return $items;
	};
	wp_update_block_menus( $update );
}

/**
 * Updates menus of blocks after a post has a new title or address. Classic menus always show the current ones.
 *
 * @param int     $post_id The ID of the post.
 * @param WP_Post $after   The post now.
 * @param WP_Post $before  The post before.
 */
function wp_update_post_in_menus( $post_id, $after = null, $before = null ) {
	if ( ! $after || ! $before ) {
		return;
	}
	$has_changed = $after->post_title !== $before->post_title || $after->post_name !== $before->post_name || $after->post_parent !== $before->post_parent;
	// A post that nobody published has no address that a menu could show.
	if ( $has_changed && 'auto-draft' !== $before->post_status && get_post_type_object( $after->post_type )?->show_in_nav_menus ) {
		wp_update_links_in_menus( 'post-type', $post_id, $before->post_title, $after->post_title );
	}
}
add_action( 'post_updated', 'wp_update_post_in_menus', 10, 3 );

/**
 * Updates menus of blocks after a term has a new name or address.
 *
 * @param int    $term_id  The ID of the term.
 * @param string $taxonomy The taxonomy.
 */
function wp_update_term_in_menus( $term_id, $taxonomy = '' ) {
	if ( empty( wp_count_posts( 'wp_navigation' )->publish ) ) {
		return;
	}
	$before   = get_term( $term_id, $taxonomy );
	$taxonomy = $before->taxonomy ?? $taxonomy;
	if ( ! $before instanceof WP_Term || ! get_taxonomy( $taxonomy )->show_in_nav_menus ) {
		return;
	}
	add_action(
		'edited_term',
		static function ( $id ) use ( $term_id, $taxonomy, $before ) {
			$after = get_term( $term_id, $taxonomy );
			if ( $id === $term_id && $after instanceof WP_Term && ( $after->name !== $before->name || $after->slug !== $before->slug || $after->parent !== $before->parent ) ) {
				wp_update_links_in_menus( 'taxonomy', $term_id, $before->name, $after->name );
			}
		}
	);
}
add_action( 'edit_terms', 'wp_update_term_in_menus', 10, 2 );

/**
 * Adds a new page at the top level to the menus of blocks that want it. Classic menus have
 * `_wp_auto_add_pages_to_menu()`.
 *
 * @param string  $new_status The status now.
 * @param string  $old_status The status before.
 * @param WP_Post $post       The post.
 */
function wp_add_new_page_to_menus( $new_status, $old_status = '', $post = null ) {
	if ( ! $post || 'publish' !== $new_status || 'publish' === $old_status || 'page' !== $post->post_type || $post->post_parent ) {
		return;
	}
	$has_page = static function ( $items ) use ( &$has_page, $post ) {
		foreach ( $items as $item ) {
			if ( ( 'post-type' === ( $item['attrs']['kind'] ?? '' ) && (int) ( $item['attrs']['id'] ?? 0 ) === $post->ID ) || $has_page( $item['children'] ) ) {
				return true;
			}
		}
		return false;
	};
	wp_update_block_menus(
		static function ( $items, $menu_id ) use ( $has_page, $post ) {
			if ( get_post_meta( $menu_id, WP_Block_Menu::NEW_PAGES_META, true ) && ! $has_page( $items ) ) {
				$items[] = wp_get_post_menu_item( $post );
			}
			return $items;
		}
	);
}
add_action( 'transition_post_status', 'wp_add_new_page_to_menus', 10, 3 );
