<?php
/**
 * Admin app: the patterns.
 *
 * The screen is at `themes.php?page=patterns`. It has the patterns of the theme, of plugins and of
 * WordPress, which are code, next to those that users created, which are posts. A synced pattern from
 * code is edited by its name, see `synced-patterns.php`. The changes go through the REST API, which has
 * the checks and the hooks for them. See `gutenberg/routes/admin-screen/patterns/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds the screen to the admin menu.
 */
function wp_admin_app_add_patterns_page() {
	if ( ! wp_get_admin_app_screens() ) {
		return;
	}
	$hook = wp_register_admin_app_page(
		'patterns',
		array(
			'parent'     => 'themes.php',
			'title'      => _x( 'Patterns', 'patterns menu item' ),
			'capability' => get_post_type_object( 'wp_block' )->cap->edit_posts,
			// After "Templates", and before "Navigation".
			'position'   => 4,
			'data'       => 'wp_admin_app_get_patterns_screen',
			'script'     => 'wp-admin-app-patterns',
		)
	);
	if ( $hook ) {
		add_action(
			"load-$hook",
			static function () {
				wp_admin_app_enqueue_plugin_modules( 'wp_block' );
			}
		);
	}
}
// After "Templates" and "Styles", so that the position is right.
add_action( 'admin_menu', 'wp_admin_app_add_patterns_page', 11 );

/**
 * Opens the menu "Appearance" in the editor of a pattern.
 *
 * @global string $submenu_file The current entry of the submenu.
 *
 * @param string $parent_file The parent of the current screen.
 * @return string The parent.
 */
function wp_admin_app_set_patterns_parent( $parent_file ) {
	if ( 'edit.php?post_type=wp_block' !== $parent_file ) {
		return $parent_file;
	}
	$GLOBALS['submenu_file'] = 'patterns'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- This is what the filter is for.
	return 'themes.php';
}
add_filter( 'parent_file', 'wp_admin_app_set_patterns_parent' );

/**
 * Opens the screen for links to the classic list of patterns.
 *
 * The classic list is still at `posts_list=classic`, and runs the actions that its links and forms send. It also shows
 * when the `admin_app_screens` filter turns the app off.
 */
function wp_admin_app_redirect_classic_patterns() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only picks what to show.
	if ( 'wp_block' !== $GLOBALS['typenow'] || 'GET' !== $_SERVER['REQUEST_METHOD'] || ! wp_get_admin_app_screens()
		|| 'classic' === ( $_GET['posts_list'] ?? '' ) || ! in_array( $_GET['action'] ?? '-1', array( '-1', '' ), true ) || isset( $_GET['delete_all'] ) ) {
		return;
	}
	$args = array();
	foreach ( array(
		's'                   => 's',
		'wp_pattern_category' => 'category',
	) as $name => $argument ) {
		if ( ! empty( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ) {
			$args[ $argument ] = wp_unslash( $_GET[ $name ] );
		}
	}
	// phpcs:enable
	wp_safe_redirect( admin_url( wp_admin_app_get_patterns_url( $args ) ) );
	exit;
}
add_action( 'load-edit.php', 'wp_admin_app_redirect_classic_patterns', PHP_INT_MIN );

/**
 * Returns the URL of the screen.
 *
 * @param array $args Optional. The arguments: a `group`, a `category`, a `source`, or `s` for a search.
 * @return string The URL, relative to the admin.
 */
function wp_admin_app_get_patterns_url( $args = array() ) {
	return add_query_arg( array_map( 'rawurlencode', $args ), 'themes.php?page=patterns' );
}

/**
 * Returns what the screen shows.
 *
 * @return array The data. See `PatternsData` in `gutenberg/routes/admin-screen/patterns/types.ts`.
 */
function wp_admin_app_get_patterns_screen() {
	$type        = get_post_type_object( 'wp_block' );
	$config      = wp_get_entity_view_config( 'postType', 'wp_block' );
	$preferences = get_user_meta( get_current_user_id(), $GLOBALS['wpdb']->get_blog_prefix() . 'persisted_preferences', true );
	$modules     = wp_admin_app_get_plugin_modules( 'wp_block' );
	$has_plugins = (bool) array_filter( $modules );

	$fields = array();
	foreach ( wp_get_registered_entity_fields( 'postType', 'wp_block' ) as $field ) {
		$is_core     = 'core' === $field['origin']['registeredBy'];
		$has_plugins = $has_plugins || ! $is_core;
		// The other fields of core are for the editor.
		if ( ! $is_core || in_array( $field['id'], array( 'title', 'author', 'sync-status' ), true ) ) {
			$fields[] = array_merge(
				array_intersect_key( $field, array_flip( array( 'id', 'label', 'type', 'elements', 'enableHiding', 'enableSorting', 'enableGlobalSearch', 'filterBy' ) ) ),
				$is_core && ! isset( $modules['fields'][ $field['id'] ] ) ? array() : array( 'registered' => $modules['fields'][ $field['id'] ] ?? array() )
			);
		}
	}

	$actions = array();
	foreach ( wp_get_registered_entity_actions( 'postType', 'wp_block' ) as $action ) {
		if ( 'core' === $action['origin']['registeredBy'] ) {
			$actions[] = array(
				'id'           => $action['id'],
				'label'        => $action['label'],
				'supportsBulk' => ! empty( $action['supportsBulk'] ),
			);
		}
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads.
	$search = array_filter( wp_unslash( array_intersect_key( $_GET, array_flip( array( 's', 'paged', 'group', 'category', 'source', 'pattern' ) ) ) ), 'is_string' );
	// phpcs:enable
	$categories = wp_admin_app_get_pattern_categories();
	$sources    = explode( ',', $search['source'] ?? '' );
	return array(
		'url'            => wp_admin_app_get_patterns_url(),
		'itemWords'      => wp_admin_app_get_item_words( $type->labels ),
		'labels'         => array(
			'add'      => __( 'Add pattern' ),
			'search'   => __( 'Search patterns' ),
			'notFound' => $type->labels->not_found,
		),
		'search'         => (object) $search,
		'defaultView'    => $config['default_view'],
		'defaultLayouts' => $config['default_layouts'],
		'persistedView'  => $preferences['core/views']['dataviews-postType-wp_block-admin'] ?? null,
		'favorites'      => array_values( array_filter( (array) ( $preferences['core']['favoritePatterns'] ?? array() ), 'is_string' ) ),
		'fields'         => $fields,
		'actions'        => $actions,
		'pluginActions'  => wp_admin_app_get_plugin_actions( 'wp_block', $modules['actions'] ),
		'headerActions'  => wp_admin_app_get_header_actions( 'wp_block' ),
		'categories'     => $categories,
		'canCreate'      => current_user_can( $type->cap->create_posts ),
		'canManageTerms' => current_user_can( get_taxonomy( 'wp_pattern_category' )->cap->manage_terms ),
		// Those of the pattern directory come from another server, so nobody waits for them who does not want to see them.
		'hasDirectory'   => in_array( 'directory', $sources, true ),
		'items'          => wp_admin_app_get_pattern_items( $categories, $has_plugins, in_array( 'directory', $sources, true ) ),
	);
}

/**
 * Returns the categories: those from code, and those that users created.
 *
 * @return array[] {
 *     The categories, by their label.
 *
 *     @type string   $name        The name.
 *     @type string   $label       The label.
 *     @type string   $description The description.
 *     @type int|null $id          The ID of the term, for one that a user created.
 * }
 */
function wp_admin_app_get_pattern_categories() {
	$categories = array();
	foreach ( WP_Block_Pattern_Categories_Registry::get_instance()->get_all_registered() as $category ) {
		$categories[ $category['name'] ] = array(
			'name'        => $category['name'],
			'label'       => $category['label'],
			'description' => $category['description'] ?? '',
			'id'          => null,
		);
	}
	$terms = get_terms(
		array(
			'taxonomy'   => 'wp_pattern_category',
			'hide_empty' => false,
		)
	);
	foreach ( is_array( $terms ) ? $terms : array() as $term ) {
		// A user can add patterns to a category from code. It has a term then, but keeps its name.
		$categories[ $term->slug ] ??= array(
			'name'        => $term->slug,
			'label'       => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
			'description' => $term->description,
			'id'          => $term->term_id,
		);
	}
	// This is a group here, because it says what a pattern is, and not what it is about.
	unset( $categories['components'] );
	usort( $categories, static fn( $a, $b ) => strnatcasecmp( $a['label'], $b['label'] ) );
	return $categories;
}

/**
 * Returns all patterns for the list, in the order of the inserter: components, sections by their
 * category, whole pages, and parts of the site. In each of these, the ones of users are first.
 *
 * @param array[] $categories     The categories. See wp_admin_app_get_pattern_categories().
 * @param bool    $with_records   Whether a plugin needs the patterns as the REST API has them.
 * @param bool    $with_directory Whether to load the ones of the pattern directory.
 * @return array[] The patterns.
 */
function wp_admin_app_get_pattern_items( $categories, $with_records = false, $with_directory = false ) {
	if ( $with_directory ) {
		_load_remote_block_patterns();
		_load_remote_featured_patterns();
		_register_remote_theme_patterns();
	}
	$posts = get_posts(
		_wp_exclude_synced_pattern_copies(
			array(
				'post_type'   => 'wp_block',
				'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		)
	);
	$items = array_map(
		static fn( $post ) => wp_admin_app_get_user_pattern_item( $post, $with_records ),
		array_filter( $posts, static fn( $post ) => current_user_can( 'read_post', $post->ID ) )
	);

	$copies = array();
	foreach ( _wp_get_synced_pattern_copies() as $copy ) {
		if ( 'publish' === $copy->post_status && ! get_post_meta( $copy->ID, '_wp_pattern_is_stand_in', true ) ) {
			$copies[ get_post_meta( $copy->ID, '_wp_pattern_slug', true ) ] ??= $copy;
		}
	}
	foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
		if ( false !== ( $pattern['inserter'] ?? true ) ) {
			$items[] = wp_admin_app_get_registered_pattern_item( $pattern, $copies[ $pattern['name'] ] ?? null );
		}
	}

	$order  = array_flip( array_column( $categories, 'name' ) );
	$last   = count( $order );
	$places = array_map(
		static function ( $item ) use ( $order, $last ) {
			if ( $item['isSynced'] ) {
				return -1;
			}
			if ( $item['isPage'] ) {
				return $last + 1;
			}
			$place = min( array( $last, ...array_values( array_intersect_key( $order, array_flip( $item['categories'] ) ) ) ) );
			return $item['isSitePart'] ? $last + 2 + $place : $place;
		},
		$items
	);
	// Items in the same place keep their order.
	asort( $places );
	return array_map( static fn( $index ) => $items[ $index ], array_keys( $places ) );
}

/**
 * Returns a pattern that a user created.
 *
 * @access private
 *
 * @param WP_Post $post        The post.
 * @param bool    $with_record Whether a plugin needs it as the REST API has it.
 * @return array The pattern.
 */
function wp_admin_app_get_user_pattern_item( $post, $with_record = false ) {
	$record = null;
	if ( $with_record ) {
		$request = new WP_REST_Request( 'GET', "/wp/v2/blocks/$post->ID" );
		$request->set_param( 'context', 'edit' );
		$response = rest_do_request( $request );
		$record   = $response->is_error() ? null : $response->get_data();
	}
	$terms     = get_the_terms( $post, 'wp_pattern_category' );
	$revisions = wp_get_latest_revision_id_and_total_count( $post->ID );
	$revisions = is_array( $revisions ) && $revisions['count'] > 1 ? array(
		'count' => $revisions['count'],
		'id'    => $revisions['latest_id'],
	) : null;
	$can_edit  = current_user_can( 'edit_post', $post->ID );
	return wp_admin_app_describe_pattern(
		array(
			'id'          => "core/block/$post->ID",
			'title'       => html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ),
			'categories'  => is_array( $terms ) ? array_column( $terms, 'slug' ) : array(),
			'description' => $post->post_excerpt,
			'content'     => $post->post_content,
			'isSynced'    => 'unsynced' !== get_post_meta( $post->ID, 'wp_pattern_sync_status', true ),
			'author'      => get_the_author_meta( 'display_name', $post->post_author ),
			'isOwn'       => get_current_user_id() === (int) $post->post_author,
			'version'     => $post->post_modified_gmt,
			'editUrl'     => $can_edit ? "post.php?post=$post->ID&action=edit" : null,
			'revisions'   => $revisions,
			'record'      => $record,
			'actions'     => array(
				'view-post-revisions' => $can_edit && $revisions,
				'rename-post'         => $can_edit,
				'export-pattern'      => true,
				'add-to-category'     => $can_edit,
				'delete-post'         => current_user_can( 'delete_post', $post->ID ),
			),
		)
	);
}

/**
 * Returns a pattern from code.
 *
 * @access private
 *
 * @param array        $pattern The registered pattern.
 * @param WP_Post|null $copy    The changes of the site to it.
 * @return array The pattern.
 */
function wp_admin_app_get_registered_pattern_item( $pattern, $copy ) {
	$type      = get_post_type_object( 'wp_block' );
	$name      = $pattern['name'];
	$is_synced = ! empty( $pattern['synced'] );
	// The same rule as in WP_REST_Synced_Patterns_Controller::update_item_permissions_check().
	$can_edit = $is_synced && current_user_can( $type->cap->edit_others_posts ) && current_user_can( $type->cap->publish_posts ) && ( ! $copy || current_user_can( 'edit_post', $copy->ID ) );
	return wp_admin_app_describe_pattern(
		array(
			'id'           => $name,
			'title'        => html_entity_decode( $copy ? $copy->post_title : $pattern['title'], ENT_QUOTES, 'UTF-8' ),
			'description'  => $pattern['description'] ?? '',
			'categories'   => wp_admin_app_migrate_pattern_categories( $pattern['categories'] ?? array() ),
			'keywords'     => $pattern['keywords'] ?? array(),
			'content'      => $copy ? $copy->post_content : $pattern['content'],
			'blockTypes'   => $pattern['blockTypes'] ?? array(),
			'source'       => $pattern['source'] ?? '',
			'isSynced'     => $is_synced,
			'isCustomized' => (bool) $copy,
			'hasUpdate'    => $copy && wp_get_synced_pattern_update( $copy ),
			'version'      => $copy ? $copy->post_modified_gmt : '',
			'editUrl'      => $can_edit ? add_query_arg(
				array(
					'post_type' => 'wp_block',
					'template'  => rawurlencode( $name ),
					'action'    => 'edit',
				),
				'post.php'
			) : null,
			'actions'      => array( 'reset-post' => $copy && $can_edit ),
		)
	);
}

/**
 * Returns the current names of old categories.
 *
 * @access private
 *
 * @param string[] $categories The names.
 * @return string[] The names.
 */
function wp_admin_app_migrate_pattern_categories( $categories ) {
	// The same as in the REST API for patterns.
	$names = ( new ReflectionClass( 'WP_REST_Block_Patterns_Controller' ) )->getStaticPropertyValue( 'categories_migration' );
	return array_values( array_unique( array_map( static fn( $category ) => $names[ $category ] ?? $category, $categories ) ) );
}

/**
 * Adds what is in the content of a pattern to it.
 *
 * @access private
 *
 * @param array $pattern The pattern, with its `content`, `blockTypes`, `version` and the `actions` that are possible.
 * @return array The pattern for the list. See `Pattern` in `gutenberg/routes/admin-screen/patterns/types.ts`.
 */
function wp_admin_app_describe_pattern( $pattern ) {
	$pattern += array(
		'keywords'     => array(),
		'blockTypes'   => array(),
		'source'       => 'user',
		'author'       => null,
		'isOwn'        => false,
		'isCustomized' => false,
		'hasUpdate'    => false,
		'revisions'    => null,
		'record'       => null,
	);

	$blocks  = resolve_pattern_blocks( parse_blocks( $pattern['content'] ) );
	$names   = array();
	$slots   = array();
	$collect = static function ( $blocks ) use ( &$collect, &$names, &$slots ) {
		foreach ( $blocks as $block ) {
			if ( ! $block['blockName'] ) {
				continue;
			}
			$names[ $block['blockName'] ] = true;
			$slot                         = _wp_get_pattern_slot( $block );
			if ( $slot ) {
				$slots[] = wp_admin_app_describe_pattern_slot( $slot );
			}
			$collect( $block['innerBlocks'] );
		}
	};
	$collect( $blocks );

	$is_page = ! $pattern['isSynced'] && in_array( 'core/post-content', $pattern['blockTypes'], true );
	$actions = array(
		'duplicate-pattern' => current_user_can( get_post_type_object( 'wp_block' )->cap->create_posts ),
	) + $pattern['actions'];
	$titles  = array();
	foreach ( array_keys( $names ) as $name ) {
		$titles[] = WP_Block_Type_Registry::get_instance()->get_registered( $name )->title ?? $name;
	}
	return array_merge(
		array_diff_key( $pattern, array_flip( array( 'content', 'blockTypes', 'version' ) ) ),
		array(
			'isPage'       => $is_page,
			'isSitePart'   => (bool) array_filter( $pattern['blockTypes'], static fn( $name ) => str_starts_with( $name, 'core/template-part' ) ),
			'actions'      => array_keys( array_filter( $actions ) ),
			'preview'      => wp_get_pattern_preview_url( $pattern['id'], $pattern['version'] ),
			'blocks'       => array_values( array_unique( array_filter( $titles ) ) ),
			// People also search for what they remember of the text.
			'text'         => mb_substr( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( html_entity_decode( $pattern['content'], ENT_QUOTES, 'UTF-8' ) ) ) ), 0, 600 ),
			'options'      => $pattern['isSynced'] ? wp_admin_app_get_pattern_options( $blocks ) : array(),
			'slots'        => $pattern['isSynced'] ? $slots : array(),
			'outline'      => wp_admin_app_get_pattern_outline( $blocks ),
			'contentWidth' => $is_page ? null : wp_admin_app_get_pattern_width( $blocks ),
		)
	);
}

/**
 * Returns the blocks of a pattern with only what their height depends on.
 *
 * The component for the server estimates the height of the preview from this, and does not send it on.
 *
 * @access private
 *
 * @param array[] $blocks Parsed blocks.
 * @return array[] The blocks, in the shape that they have in JavaScript.
 */
function wp_admin_app_get_pattern_outline( $blocks ) {
	$outline = array();
	foreach ( $blocks as $block ) {
		// An image without a file has no height on the site.
		$is_empty = in_array( $block['blockName'], array( 'core/image', 'core/video' ), true ) && ! str_contains( $block['innerHTML'], ' src=' );
		if ( $block['blockName'] && ! $is_empty ) {
			$outline[] = array(
				'name'        => $block['blockName'],
				'attributes'  => array_diff_key( $block['attrs'], array( 'metadata' => true ) ) + ( $block['innerBlocks'] ? array() : array( 'content' => wp_strip_all_tags( $block['innerHTML'] ) ) ),
				'innerBlocks' => wp_admin_app_get_pattern_outline( $block['innerBlocks'] ),
			);
		}
	}
	return $outline;
}

/**
 * Returns how wide a pattern is on the site.
 *
 * @access private
 *
 * @param array[] $blocks Parsed blocks.
 * @return int|null The width of normal content in pixels, or null when the pattern is wider than that.
 */
function wp_admin_app_get_pattern_width( $blocks ) {
	foreach ( $blocks as $block ) {
		if ( in_array( $block['attrs']['align'] ?? '', array( 'wide', 'full' ), true ) ) {
			return null;
		}
	}
	$size = wp_get_global_settings( array( 'layout', 'contentSize' ) );
	if ( ! is_string( $size ) || ! preg_match( '/^([\d.]+)(px|r?em)$/', $size, $matches ) ) {
		return null;
	}
	return (int) round( (float) $matches[1] * ( 'px' === $matches[2] ? 1 : 16 ) );
}

/**
 * Returns the options of a synced pattern, with a color for each choice that has one.
 *
 * @access private
 *
 * @param array[] $blocks Parsed blocks.
 * @return array[] {
 *     The options.
 *
 *     @type string  $name    The name.
 *     @type string  $label   The label.
 *     @type string  $default The value of the first choice, or of the one that the pattern names.
 *     @type array[] $choices The `value`, `label` and `color` of each choice. The color can be null.
 * }
 */
function wp_admin_app_get_pattern_options( $blocks ) {
	$colors  = array();
	$collect = static function ( $blocks ) use ( &$collect, &$colors ) {
		foreach ( $blocks as $block ) {
			foreach ( _wp_get_block_pattern_options( $block ) as $name => $option ) {
				foreach ( $option['choices'] as $choice ) {
					$colors[ $name ][ $choice['value'] ] ??= wp_admin_app_get_background_color( ( $choice['attributes'] ?? array() ) + $block['attrs'] );
				}
			}
			$collect( $block['innerBlocks'] );
		}
	};
	$collect( $blocks );

	$options = array();
	foreach ( wp_get_pattern_options( $blocks ) as $name => $option ) {
		$choices = array();
		foreach ( $option['choices'] as $value => $label ) {
			$choices[] = array(
				'value' => (string) $value,
				'label' => $label,
				'color' => $colors[ $name ][ $value ] ?? null,
			);
		}
		$options[] = array(
			'name'    => (string) $name,
			'label'   => $option['label'],
			'default' => (string) ( $option['default'] ?? $choices[0]['value'] ?? '' ),
			'choices' => $choices,
		);
	}
	return $options;
}

/**
 * Returns the color behind a block as a CSS value that works outside of the site.
 *
 * @access private
 *
 * @param array $attributes The attributes of the block.
 * @return string|null The color, or null when it has none of its own.
 */
function wp_admin_app_get_background_color( $attributes ) {
	static $palette = null;
	if ( null === $palette ) {
		$palette = array();
		foreach ( wp_get_global_settings( array( 'color', 'palette' ) ) as $colors ) {
			$palette += array_column( (array) $colors, 'color', 'slug' );
		}
	}
	$color = $attributes['style']['color']['background'] ?? null;
	$slug  = $attributes['backgroundColor'] ?? null;
	if ( ! $slug && preg_match( '/\bis-style-([\w-]+)/', $attributes['className'] ?? '', $matches ) ) {
		// A section style of the theme.
		$styles = wp_get_global_styles( array( 'blocks', 'core/group', 'variations', $matches[1], 'color', 'background' ) );
		$color  = is_string( $styles ) ? $styles : $color;
	}
	if ( ! $slug && is_string( $color ) && preg_match( '/^var(?::preset\|color\||\(--wp--preset--color--)([\w-]+)\)?$/', $color, $matches ) ) {
		$slug = $matches[1];
	}
	$color = $slug ? $palette[ $slug ] ?? null : $color;
	return is_string( $color ) && ! str_contains( $color, 'var(' ) ? $color : null;
}

/**
 * Returns what someone can put into a slot, in words.
 *
 * @access private
 *
 * @param array $slot The slot. See _wp_get_pattern_slot().
 * @return array The `name` of the slot, and the names of what it `accepts`. An empty list means everything.
 */
function wp_admin_app_describe_pattern_slot( $slot ) {
	$accepts = array();
	foreach ( (array) ( $slot['allowedBlocks'] ?? array() ) as $name ) {
		$accepts[] = is_string( $name ) ? WP_Block_Type_Registry::get_instance()->get_registered( $name )->title ?? $name : '';
	}
	foreach ( (array) ( $slot['allowedPatterns'] ?? array() ) as $name ) {
		$post      = is_string( $name ) && preg_match( '#^core/block/(\d+)$#', $name, $matches ) ? get_post( (int) $matches[1] ) : null;
		$accepts[] = $post ? $post->post_title : ( is_string( $name ) ? WP_Block_Patterns_Registry::get_instance()->get_registered( $name )['title'] ?? $name : '' );
	}
	foreach ( (array) ( $slot['allowedPatternCategories'] ?? array() ) as $name ) {
		$accepts[] = is_string( $name ) ? WP_Block_Pattern_Categories_Registry::get_instance()->get_registered( $name )['label'] ?? $name : '';
	}
	return array(
		'name'    => (string) $slot['name'],
		'accepts' => array_values( array_filter( $accepts ) ),
	);
}

/**
 * Returns a pattern of the list by its ID.
 *
 * @access private
 *
 * @param mixed $id The ID.
 * @return array|null The pattern, or null if there is none that the user can see.
 */
function wp_admin_app_find_pattern( $id ) {
	if ( ! is_string( $id ) ) {
		return null;
	}
	if ( preg_match( '#^core/block/(\d+)$#', $id, $matches ) ) {
		$post = get_post( (int) $matches[1] );
		return $post && 'wp_block' === $post->post_type && 'trash' !== $post->post_status && current_user_can( 'read_post', $post->ID ) ? array( 'postId' => $post->ID ) + wp_admin_app_get_user_pattern_item( $post ) : null;
	}
	$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $id );
	return $pattern ? array( 'postId' => 0 ) + wp_admin_app_get_registered_pattern_item( $pattern, wp_get_synced_pattern_copy( $id ) ) : null;
}

/**
 * Returns the content of a pattern, with the patterns in it.
 *
 * @access private
 *
 * @param string $id The ID in the list.
 * @return string Block markup.
 */
function wp_admin_app_get_pattern_content( $id ) {
	$pattern = preg_match( '#^core/block/(\d+)$#', $id, $matches ) ? get_post( (int) $matches[1] ) : wp_get_synced_pattern( $id );
	return $pattern ? serialize_blocks( resolve_pattern_blocks( parse_blocks( $pattern->post_content ) ) ) : '';
}

/**
 * Sends a request for patterns to the REST API, which checks and does everything else.
 *
 * @access private
 *
 * @param string $method The method.
 * @param string $path   The path below `/wp/v2/`.
 * @param array  $params The parameters.
 * @return array|WP_Error The answer.
 */
function wp_admin_app_request_pattern( $method, $path, $params = array() ) {
	$request = new WP_REST_Request( $method, "/wp/v2/$path" );
	if ( 'POST' === $method ) {
		$request->set_body_params( $params );
	} else {
		$request->set_query_params( $params );
	}
	$response = rest_do_request( $request );
	return $response->is_error() ? $response->as_error() : $response->get_data();
}

/**
 * Runs an action on patterns.
 *
 * @param string   $action The ID of the action.
 * @param string[] $ids    The IDs of the patterns.
 * @param mixed    $value  The new name, or the names of categories.
 * @return array The number of patterns that were `done`, and the messages in `errors`.
 */
function wp_admin_app_run_pattern_action( $action, $ids, $value = null ) {
	$done   = 0;
	$errors = array();
	$terms  = 'add-to-category' === $action ? wp_admin_app_get_pattern_category_ids( $value ) : array();
	if ( is_wp_error( $terms ) ) {
		return array(
			'done'   => 0,
			'errors' => array( $terms->get_error_message() ),
		);
	}
	foreach ( (array) $ids as $id ) {
		$pattern = wp_admin_app_find_pattern( $id );
		// Someone can take back a reset, which is not an action of the list.
		$is_undo = 'restore-changes' === $action && $pattern && $pattern['editUrl'];
		if ( ! $pattern || ( ! $is_undo && ! in_array( $action, $pattern['actions'], true ) ) ) {
			$errors[] = __( 'Sorry, you are not allowed to do that.' );
			continue;
		}
		$path = 'blocks/' . ( $pattern['postId'] ? $pattern['postId'] : $id );
		switch ( $action ) {
			case 'rename-post':
				$result = wp_admin_app_request_pattern( 'POST', $path, array( 'title' => (string) $value ) );
				break;
			case 'delete-post':
				$result = wp_admin_app_request_pattern( 'DELETE', $path, array( 'force' => true ) );
				break;
			case 'reset-post':
				$result = wp_admin_app_request_pattern( 'POST', $path, array( 'source' => 'theme' ) );
				break;
			case 'restore-changes':
				$result = wp_admin_app_request_pattern( 'POST', $path, array( 'source' => 'custom' ) );
				break;
			case 'add-to-category':
				$current = wp_get_object_terms( $pattern['postId'], 'wp_pattern_category', array( 'fields' => 'ids' ) );
				$result  = wp_admin_app_request_pattern( 'POST', $path, array( 'wp_pattern_category' => array_values( array_unique( array_merge( is_array( $current ) ? $current : array(), $terms ) ) ) ) );
				break;
			default:
				$result = new WP_Error( 'unknown_action', __( 'An error occurred. Please try again.' ) );
		}
		if ( is_wp_error( $result ) ) {
			$errors[] = $result->get_error_message();
		} else {
			++$done;
		}
	}
	return array(
		'done'   => $done,
		'errors' => array_values( array_unique( $errors ) ),
	);
}

/**
 * Returns the IDs of categories, and creates those that do not exist yet.
 *
 * @access private
 *
 * @param mixed $names The names or labels.
 * @return int[]|WP_Error The IDs, or an error.
 */
function wp_admin_app_get_pattern_category_ids( $names ) {
	$labels = array_column( wp_admin_app_get_pattern_categories(), 'label', 'name' );
	$ids    = array();
	foreach ( array_filter( (array) $names, 'is_string' ) as $name ) {
		$name = trim( $name );
		if ( '' === $name ) {
			continue;
		}
		// People see and type the labels.
		$slug = array_search( $name, $labels, true );
		$slug = false === $slug && isset( $labels[ $name ] ) ? $name : $slug;
		$term = $slug ? get_term_by( 'slug', $slug, 'wp_pattern_category' ) : null;
		if ( ! $term ) {
			$term = wp_admin_app_request_pattern(
				'POST',
				'wp_pattern_category',
				array_filter(
					array(
						'name' => $slug ? $labels[ $slug ] : $name,
						'slug' => $slug,
					)
				)
			);
			if ( is_wp_error( $term ) ) {
				return $term;
			}
			$ids[] = $term['id'];
		} else {
			$ids[] = $term->term_id;
		}
	}
	return $ids;
}

/**
 * Creates a pattern: a new one, a copy, or one from a file.
 *
 * @param array  $pattern {
 *     The pattern.
 *
 *     @type string   $title      The title.
 *     @type string[] $categories Optional. The names of its categories.
 *     @type bool     $isSynced   Optional. Whether changes show up everywhere it is used. Default true.
 *     @type string   $content    Optional. The content, from a file.
 *     @type string   $copy       Optional. The ID of the pattern to copy.
 * }
 * @return array|WP_Error The `title` and the `editUrl` of the new pattern, or an error.
 */
function wp_admin_app_create_pattern( $pattern ) {
	$pattern = (array) $pattern;
	$content = $pattern['content'] ?? '';
	if ( isset( $pattern['copy'] ) ) {
		$content = wp_admin_app_find_pattern( $pattern['copy'] ) ? wp_admin_app_get_pattern_content( $pattern['copy'] ) : '';
	}
	$terms = wp_admin_app_get_pattern_category_ids( $pattern['categories'] ?? array() );
	if ( is_wp_error( $terms ) ) {
		return $terms;
	}
	$result = wp_admin_app_request_pattern(
		'POST',
		'blocks',
		array(
			'title'               => is_string( $pattern['title'] ?? null ) ? trim( $pattern['title'] ) : '',
			'content'             => is_string( $content ) ? $content : '',
			'status'              => 'publish',
			'wp_pattern_category' => $terms,
			// Patterns are synced when they have no value.
			'meta'                => empty( $pattern['isSynced'] ) && isset( $pattern['isSynced'] ) ? array( 'wp_pattern_sync_status' => 'unsynced' ) : array(),
		)
	);
	return is_wp_error( $result ) ? $result : array(
		'title'   => $result['title']['raw'],
		'editUrl' => "post.php?post={$result['id']}&action=edit",
	);
}

/**
 * Returns patterns as the files that someone can import on another site.
 *
 * @param string[] $ids   The IDs of the patterns.
 * @return array[] The `name`, the `type` and the `data` of each file, in Base64. Several patterns are one
 *                 ZIP file, if PHP can create one.
 */
function wp_admin_app_export_patterns( $ids ) {
	$files  = array();
	$counts = array();
	foreach ( (array) $ids as $id ) {
		$pattern = wp_admin_app_find_pattern( $id );
		if ( ! $pattern || ! $pattern['postId'] ) {
			continue;
		}
		$name            = sanitize_title( remove_accents( $pattern['title'] ), 'pattern' );
		$counts[ $name ] = ( $counts[ $name ] ?? 0 ) + 1;
		// The same format as in `core-actions/src/wp_block/export-pattern/`.
		$files[ $name . ( $counts[ $name ] > 1 ? '-' . ( $counts[ $name ] - 1 ) : '' ) . '.json' ] = wp_json_encode(
			array(
				'__file'     => 'wp_block',
				'title'      => $pattern['title'],
				'content'    => get_post( $pattern['postId'] )->post_content,
				'syncStatus' => $pattern['isSynced'] ? '' : 'unsynced',
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
	}

	$type = 'application/json';
	if ( count( $files ) > 1 && class_exists( 'ZipArchive' ) ) {
		$path = wp_tempnam( 'patterns' );
		$zip  = new ZipArchive();
		if ( true === $zip->open( $path, ZipArchive::OVERWRITE ) ) {
			array_map( array( $zip, 'addFromString' ), array_keys( $files ), $files );
			$zip->close();
			$type  = 'application/zip';
			$files = array( __( 'patterns-export' ) . '.zip' => file_get_contents( $path ) );
		}
		wp_delete_file( $path );
	}
	return array_map(
		static fn( $name, $data ) => array(
			'name' => $name,
			'type' => $type,
			'data' => base64_encode( $data ),
		),
		array_keys( $files ),
		$files
	);
}

/**
 * Renames or deletes a category that a user created.
 *
 * @param int         $id    The ID of the term.
 * @param string|null $label The new name, or null to delete it. Its patterns stay.
 * @return WP_Error|null An error when that did not work.
 */
function wp_admin_app_change_pattern_category( $id, $label ) {
	$path   = 'wp_pattern_category/' . (int) $id;
	$result = is_string( $label )
		? wp_admin_app_request_pattern( 'POST', $path, array( 'name' => $label ) )
		: wp_admin_app_request_pattern( 'DELETE', $path, array( 'force' => true ) );
	return is_wp_error( $result ) ? $result : null;
}

/**
 * Adds a pattern to the favorites of the user, or removes it. The inserter has the same list.
 *
 * @param string $id          The ID of the pattern.
 * @param bool   $is_favorite Whether it is a favorite.
 */
function wp_admin_app_set_favorite_pattern( $id, $is_favorite ) {
	if ( ! is_string( $id ) ) {
		return;
	}

	$key         = $GLOBALS['wpdb']->get_blog_prefix() . 'persisted_preferences';
	$preferences = get_user_meta( get_current_user_id(), $key, true );
	$preferences = is_array( $preferences ) ? $preferences : array();
	$favorites   = array_diff( (array) ( $preferences['core']['favoritePatterns'] ?? array() ), array( $id ) );

	$preferences['core']['favoritePatterns'] = array_values( $is_favorite ? array( ...$favorites, $id ) : $favorites );
	// The editor keeps a copy in the browser, and uses the one that is newer.
	$preferences['_modified'] = gmdate( 'Y-m-d\TH:i:s.v\Z' );
	update_user_meta( get_current_user_id(), $key, wp_slash( $preferences ) );
}

/**
 * Returns the patterns together with those of the pattern directory, which someone asked for.
 *
 * @return array[] The patterns.
 */
function wp_admin_app_get_all_pattern_items() {
	return wp_admin_app_get_pattern_items( wp_admin_app_get_pattern_categories(), false, true );
}

/**
 * Registers the functions that the screen calls. See `gutenberg/routes/admin-screen/patterns/functions.ts`.
 */
function wp_admin_app_register_pattern_functions() {
	wp_register_admin_app_function(
		'patterns/run-action',
		array(
			'callback'            => 'wp_admin_app_run_pattern_action',
			'permission_callback' => static fn() => current_user_can( get_post_type_object( 'wp_block' )->cap->edit_posts ),
		)
	);
	wp_register_admin_app_function(
		'patterns/create',
		array(
			'callback'            => 'wp_admin_app_create_pattern',
			'permission_callback' => static fn() => current_user_can( get_post_type_object( 'wp_block' )->cap->edit_posts ),
		)
	);
	wp_register_admin_app_function(
		'patterns/export',
		array(
			'callback'            => 'wp_admin_app_export_patterns',
			'permission_callback' => static fn() => current_user_can( get_post_type_object( 'wp_block' )->cap->edit_posts ),
			'is_readonly'         => true,
		)
	);
	wp_register_admin_app_function(
		'patterns/change-category',
		array(
			'callback'            => 'wp_admin_app_change_pattern_category',
			'permission_callback' => static fn() => current_user_can( get_post_type_object( 'wp_block' )->cap->edit_posts ),
		)
	);
	wp_register_admin_app_function(
		'patterns/set-favorite',
		array(
			'callback'            => 'wp_admin_app_set_favorite_pattern',
			'permission_callback' => static fn() => current_user_can( get_post_type_object( 'wp_block' )->cap->edit_posts ),
		)
	);
	wp_register_admin_app_function(
		'patterns/get-all',
		array(
			'callback'            => 'wp_admin_app_get_all_pattern_items',
			'permission_callback' => static fn() => current_user_can( get_post_type_object( 'wp_block' )->cap->edit_posts ),
			'is_readonly'         => true,
		)
	);
}
add_action( 'admin_init', 'wp_admin_app_register_pattern_functions' );
