<?php
/**
 * Admin app: the list of posts and pages as a single app.
 *
 * The app is the `admin-app` page of the Gutenberg build. Its screens keep the
 * URLs of the classic screens they replace, and render inside the classic admin,
 * so the admin menu, the toolbar, admin notices and everything a plugin hooks
 * into the screen keep working. A click in the admin menu that leads to another
 * screen of the app changes the content without a page load.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Determines whether the app lists the posts of a post type for the current user.
 *
 * @param string $post_type The post type.
 * @return bool Whether the app lists the posts.
 */
function wp_is_admin_app_post_type( $post_type ) {
	$post_type_object = get_post_type_object( $post_type );

	/*
	 * The app only gets the posts that the user can edit. The classic list also
	 * shows the others, so it stays for users who cannot edit all posts.
	 */
	$is_supported = $post_type_object
		&& $post_type_object->show_ui
		&& $post_type_object->get_rest_controller() instanceof WP_REST_Posts_Controller
		&& current_user_can( $post_type_object->cap->edit_posts )
		&& current_user_can( $post_type_object->cap->edit_others_posts )
		&& function_exists( 'wp_admin_app_wp_admin_render_page' );

	if ( ! $is_supported ) {
		return false;
	}

	$use = in_array( $post_type, array( 'post', 'page' ), true ) && 'classic' !== get_user_setting( 'posts_list' );

	/**
	 * Filters whether the admin app lists the posts of a post type.
	 *
	 * Return false to keep the classic list table.
	 *
	 * @param bool   $use       Whether to use the app. Default true for posts and
	 *                          pages, unless the user chose the classic list.
	 * @param string $post_type The post type.
	 */
	return (bool) apply_filters( 'use_admin_app_for_post_type', $use, $post_type );
}

/**
 * Returns the list table that finds what plugins add to the current screen.
 *
 * @return WP_Admin_App_Posts_List_Table The list table.
 */
function wp_admin_app_get_posts_list_table() {
	require_once ABSPATH . 'wp-admin/includes/class-wp-posts-list-table.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-posts-list-table.php';

	return new WP_Admin_App_Posts_List_Table( array( 'screen' => get_current_screen() ) );
}

/**
 * Determines whether the app shows the current request of the posts list.
 *
 * It also saves the choice between the app and the classic list, which the
 * `posts_list` query argument makes.
 *
 * @global WP $wp Current WordPress environment instance.
 *
 * @param string        $post_type     The post type.
 * @param WP_List_Table $wp_list_table The classic list table of the screen.
 * @return bool Whether the app shows the request.
 */
function wp_use_admin_app_post_list( $post_type, $wp_list_table ) {
	global $wp;

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Picks what to show, like the `mode` argument of the classic list.
	if ( isset( $_GET['posts_list'] ) && in_array( $_GET['posts_list'], array( 'app', 'classic' ), true ) ) {
		set_user_setting( 'posts_list', $_GET['posts_list'] );
	}

	// A plugin can replace the class of the list table.
	if ( ! wp_is_admin_app_post_type( $post_type ) || 'WP_Posts_List_Table' !== get_class( $wp_list_table ) ) {
		return false;
	}

	/*
	 * The classic list filters by the public query variables, such as a category,
	 * a month or the taxonomy of a plugin. The app has these filters, but does
	 * not read them from the URL yet.
	 */
	$unsupported = array_diff( $wp->public_query_vars, array( 'post_type', 's', 'paged', 'author' ) );
	$unsupported = array_merge( $unsupported, array( 'show_sticky' ) );
	if ( array_filter( array_intersect_key( $_GET, array_flip( $unsupported ) ) ) ) {
		return false;
	}

	return empty( $_GET['author'] ) || get_current_user_id() === (int) $_GET['author'];
	// phpcs:enable
}

/**
 * Prepares the posts list screen for the app.
 *
 * Requests with an `admin_app` query argument come from the app. They run this
 * screen like any other request, so the hooks of plugins see the usual context,
 * and answer with JSON:
 *
 * - `rows`: what plugins add to the posts in the `ids` argument.
 * - `screen`: what a page load of the screen would show, to open it from another
 *   screen of the app.
 *
 * @param string $post_type The post type.
 */
function wp_admin_app_post_list_init( $post_type ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads.
	$request = $_GET['admin_app'] ?? '';

	if ( 'rows' === $request ) {
		$table = wp_admin_app_get_posts_list_table();
		wp_send_json( $table->get_rows( wp_parse_id_list( $_GET['ids'] ?? '' ) ) );
	}
	// phpcs:enable

	add_filter( 'admin-app-wp-admin_is_current_page', '__return_true' );
	add_filter( 'admin-app-wp-admin_boot_dependencies', 'wp_admin_app_post_list_modules' );
	add_filter( 'script_module_data_@wordpress/boot', 'wp_admin_app_boot_data' );

	// Finds the posts that the list shows first, to add what plugins add to them.
	$GLOBALS['wp_admin_app_ids'] = array();
	add_filter(
		"rest_prepare_{$post_type}",
		static function ( $response, $post ) {
			$GLOBALS['wp_admin_app_ids'][] = $post->ID;
			return $response;
		},
		10,
		2
	);

	if ( 'screen' === $request ) {
		// The page is rendered as usual and thrown away, except for its notices.
		add_filter( 'wp_admin_app_wp_admin_preload_paths', '__return_empty_array', 100 );
		ob_start();
		add_action( 'admin_notices', 'ob_start', PHP_INT_MIN, 0 );
		add_action(
			'all_admin_notices',
			static function () {
				$GLOBALS['wp_admin_app_notices'] = ob_get_clean();
			},
			PHP_INT_MAX
		);
		return;
	}

	add_filter(
		'wp_admin_app_wp_admin_preload_paths',
		static function ( $paths ) use ( $post_type ) {
			return array_merge( $paths, wp_admin_app_post_list_preload_paths( $post_type ) );
		}
	);
}

/**
 * Lets the browser load the modules of the list early.
 *
 * The app imports them when it starts, which is after all other scripts. The page
 * only gets a preload tag for the modules that are static dependencies.
 *
 * @param array[] $dependencies The modules that the page depends on.
 * @return array[] The updated modules.
 */
function wp_admin_app_post_list_modules( $dependencies ) {
	foreach ( array(
		'wp/routes/admin-post-list/content',
		'@wordpress/core-fields/post_type_supports',
		'@wordpress/core-actions/post_type_supports',
	) as $id ) {
		$dependencies[] = array(
			'import' => 'static',
			'id'     => $id,
		);
	}
	return $dependencies;
}

/**
 * Renders the app on the posts list screen, and ends the page.
 *
 * @param string $post_type The post type.
 */
function wp_admin_app_post_list_render( $post_type ) {
	global $hook_suffix;

	printf(
		'<noscript><meta http-equiv="refresh" content="0;url=%s"></noscript>',
		esc_url( wp_admin_app_post_list_url( $post_type, array( 'posts_list' => 'classic' ) ) )
	);
	echo '<div id="admin-app-wp-admin-app" class="boot-layout-container"></div>';

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
	if ( 'screen' === ( $_GET['admin_app'] ?? '' ) ) {
		require_once ABSPATH . 'wp-admin/admin-footer.php';
		ob_end_clean();
		$preload = array_reduce(
			wp_admin_app_post_list_preload_paths( $post_type ),
			'rest_preload_api_request',
			array()
		);
		wp_send_json(
			array(
				'notices' => $GLOBALS['wp_admin_app_notices'] ?? '',
				'preload' => $preload,
			) + wp_admin_app_post_list_data( $post_type )
		);
	}

	// Runs after every script is printed, so the data can list them.
	add_action(
		"admin_footer-{$hook_suffix}",
		static function () use ( $post_type ) {
			wp_print_inline_script_tag(
				wp_json_encode( wp_admin_app_post_list_data( $post_type ), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ),
				array(
					'type' => 'application/json',
					'id'   => 'wp-admin-app-screen',
				)
			);
		},
		PHP_INT_MAX
	);
	require_once ABSPATH . 'wp-admin/admin-footer.php';
}

/**
 * Prints the link from the classic list to the app, for users who left it.
 *
 * @param string $post_type The post type.
 */
function wp_admin_app_post_list_link( $post_type ) {
	if ( 'classic' !== get_user_setting( 'posts_list' ) || ! in_array( $post_type, array( 'post', 'page' ), true ) ) {
		return;
	}

	printf(
		'<p><a href="%s">%s</a></p>',
		esc_url( wp_admin_app_post_list_url( $post_type, array( 'posts_list' => 'app' ) ) ),
		esc_html__( 'Switch to the new list' )
	);
}

/**
 * Returns the URL of the posts list screen.
 *
 * @param string $post_type The post type.
 * @param array  $args      Optional. More query arguments. Default empty array.
 * @return string The URL.
 */
function wp_admin_app_post_list_url( $post_type, $args = array() ) {
	if ( 'post' !== $post_type ) {
		$args = array( 'post_type' => $post_type ) + $args;
	}
	return add_query_arg( $args, admin_url( 'edit.php' ) );
}

/**
 * Returns what the app needs to know to navigate between its screens.
 *
 * @param array $data The data of the boot module.
 * @return array The updated data.
 */
function wp_admin_app_boot_data( $data ) {
	$screens = array();
	foreach ( get_post_types( array( 'show_ui' => true ) ) as $post_type ) {
		if ( wp_is_admin_app_post_type( $post_type ) ) {
			$screens[] = 'post' === $post_type ? '/edit.php' : "/edit.php?post_type=$post_type";
		}
	}

	$data['adminApp'] = array(
		'basePath' => untrailingslashit( wp_parse_url( admin_url(), PHP_URL_PATH ) ),
		'screens'  => $screens,
	);
	return $data;
}

/**
 * Returns the data of the posts list screen that the REST API does not have.
 *
 * @param string $post_type The post type.
 * @return array The data.
 */
function wp_admin_app_post_list_data( $post_type ) {
	$table = wp_admin_app_get_posts_list_table();

	return array(
		'postType'      => $post_type,
		'userId'        => get_current_user_id(),
		'columns'       => $table->get_extra_columns(),
		'hasRowActions' => $table->has_row_actions(),
		'bulkActions'   => $table->get_extra_bulk_actions(),
		'bulkUrl'       => add_query_arg(
			'_wpnonce',
			wp_create_nonce( 'bulk-posts' ),
			wp_admin_app_post_list_url( $post_type )
		),
		'newUrl'        => admin_url( 'post' === $post_type ? 'post-new.php' : "post-new.php?post_type=$post_type" ),
		'classicUrl'    => wp_admin_app_post_list_url( $post_type, array( 'posts_list' => 'classic' ) ),
		'hasFilters'    => (bool) has_action( 'restrict_manage_posts' ),
		'assets'        => wp_admin_app_get_plugin_assets(),
		'rows'          => (object) ( $table->has_rows() ? $table->get_rows( $GLOBALS['wp_admin_app_ids'] ) : array() ),
		'terms'         => (object) wp_admin_app_get_term_names( $post_type, $GLOBALS['wp_admin_app_ids'] ),
	);
}

/**
 * Returns the names of the posts' terms, for the taxonomies that have a column.
 *
 * @param string $post_type The post type.
 * @param int[]  $ids       The IDs of the posts.
 * @return object[] The names keyed by term ID, for the REST base of each taxonomy.
 */
function wp_admin_app_get_term_names( $post_type, $ids ) {
	$names = array();
	foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
		if ( ! $taxonomy->show_admin_column || ! $taxonomy->show_in_rest ) {
			continue;
		}

		$terms = array();
		foreach ( $ids as $id ) {
			$post_terms = get_the_terms( $id, $taxonomy->name );
			if ( is_array( $post_terms ) ) {
				$terms += wp_list_pluck( $post_terms, 'name', 'term_id' );
			}
		}
		$names[ $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name ] = (object) $terms;
	}
	return $names;
}

/**
 * Lists the scripts and styles on the page that are not part of core.
 *
 * The app compares the lists of two screens. It loads the page when the next
 * screen needs a script or a style, or data for one, that this page does not have.
 *
 * @return string[] An identifier for each script and style, with its data.
 */
function wp_admin_app_get_plugin_assets() {
	$assets = array_diff( wp_script_modules()->get_queue(), array( 'admin-app-wp-admin' ) );

	foreach ( array( wp_scripts(), wp_styles() ) as $dependencies ) {
		foreach ( array_unique( $dependencies->done ) as $handle ) {
			$asset = $dependencies->registered[ $handle ] ?? null;
			if ( ! $asset || preg_match( '#^/wp-(admin|includes)/#', (string) $asset->src ) || 'admin-app-wp-admin-prerequisites' === $handle ) {
				continue;
			}
			$assets[] = $handle . ':' . md5( wp_json_encode( array( $asset->src, $asset->ver, $asset->extra ) ) );
		}
	}

	return array_values( $assets );
}

/**
 * Returns the REST API requests that the posts list makes when it opens.
 *
 * The paths must match the requests of gutenberg/routes/admin-post-list. When
 * they do not, the list still works, but it opens slower.
 *
 * @param string $post_type The post type.
 * @return array The paths to preload.
 */
function wp_admin_app_post_list_preload_paths( $post_type ) {
	$paths = array(
		array( rest_get_route_for_post_type_items( $post_type ), 'OPTIONS' ),
		'/wp/v2/types?context=view',
		"/wp/v2/types/$post_type?context=edit",
		"/wp/v2/view-config?kind=postType&name=$post_type",
		"/wp/v2/entity-fields?kind=postType&name=$post_type",
		"/wp/v2/entity-actions?kind=postType&name=$post_type",
	);

	if ( get_object_taxonomies( $post_type ) ) {
		$paths[] = "/wp/v2/taxonomies?context=edit&type=$post_type";
	}
	if ( 'page' === $post_type ) {
		// The actions that set the homepage.
		$paths[] = '/wp/v2/settings';
	}

	$posts_path = wp_admin_app_post_list_posts_path( $post_type );
	if ( $posts_path ) {
		$paths[] = $posts_path;
	}

	return $paths;
}

/**
 * Returns the REST API request for the posts that the list shows first.
 *
 * It mirrors `viewToQuery()` in gutenberg/routes/post-list/view-utils.ts.
 *
 * @param string $post_type The post type.
 * @return string|null The path, or null when the user has filters of their own.
 */
function wp_admin_app_post_list_posts_path( $post_type ) {
	$config      = wp_get_entity_view_config( 'postType', $post_type );
	$preferences = get_user_meta( get_current_user_id(), $GLOBALS['wpdb']->get_blog_prefix() . 'persisted_preferences', true );
	$persisted   = $preferences['core/views'][ "dataviews-postType-$post_type-admin" ] ?? array();
	if ( ! is_array( $persisted ) || ! empty( $persisted['filters'] ) ) {
		return null;
	}

	$view   = array_merge( $config['default_view'], $persisted );
	$status = 'draft,future,pending,private,publish';
	$author = null;

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads.
	if ( ! empty( $_GET['post_status'] ) ) {
		foreach ( $config['view_list'] as $entry ) {
			$filter = $entry['view']['filters'][0] ?? null;
			if ( 'status' === ( $filter['field'] ?? '' ) && $filter['value'] === $_GET['post_status'] ) {
				$status = $filter['value'];
			}
		}
	} elseif ( ! empty( $_GET['author'] ) ) {
		$author = get_current_user_id();
	}

	$args = array(
		'context'  => 'edit',
		'_embed'   => 'author,wp:featuredmedia',
		'per_page' => $view['perPage'],
		'page'     => max( 1, absint( $_GET['paged'] ?? 1 ) ),
		'orderby'  => $view['sort']['field'],
		'order'    => $view['sort']['direction'],
		'status'   => $status,
	);
	if ( isset( $_GET['s'] ) && is_string( $_GET['s'] ) && '' !== $_GET['s'] ) {
		$args['search'] = wp_unslash( $_GET['s'] );
		if ( empty( $view['showLevels'] ) && $view['sort'] === $config['default_view']['sort'] ) {
			$args['orderby'] = 'relevance';
		}
	}
	// phpcs:enable
	if ( ! empty( $view['showLevels'] ) ) {
		$args['orderby_hierarchy'] = 'true';
	}
	if ( $author ) {
		$args['author'] = $author;
	}

	return add_query_arg( urlencode_deep( $args ), rest_get_route_for_post_type_items( $post_type ) );
}
