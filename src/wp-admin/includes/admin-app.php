<?php
/**
 * Admin app: the lists of posts, pages and other post types as a single app.
 *
 * The app is the `admin-app` page of the Gutenberg build. Its screens keep the
 * URLs of the classic screens they replace, and render inside the classic admin,
 * so the admin menu, the toolbar, admin notices and everything a plugin hooks
 * into the screen keep working.
 *
 * A click that leads to another screen of the app requests the document of that
 * screen, exactly as a page load would, and applies what is different: scripts,
 * styles, notices, the menu, the toolbar and the data at its end. The app only
 * loads the page when a script of a plugin could not work without that.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Determines whether the app can list the posts of a post type for the current user.
 *
 * That is the case for posts, pages, and every post type of a plugin with a screen in
 * the admin and the usual endpoint in the REST API. The other post types of core have
 * screens of their own, such as the media library.
 *
 * @param string $post_type The post type.
 * @return bool Whether the app can list the posts.
 */
function wp_admin_app_supports_post_type( $post_type ) {
	$post_type_object = get_post_type_object( $post_type );

	/*
	 * The app only gets the posts that the user can edit. The classic list also
	 * shows the others, so it stays for users who cannot edit all posts.
	 */
	return $post_type_object
		&& $post_type_object->show_ui
		&& ( ! $post_type_object->_builtin || in_array( $post_type, array( 'post', 'page' ), true ) )
		&& $post_type_object->get_rest_controller() instanceof WP_REST_Posts_Controller
		&& current_user_can( $post_type_object->cap->edit_posts )
		&& current_user_can( $post_type_object->cap->edit_others_posts )
		&& function_exists( 'wp_admin_app_wp_admin_render_page' );
}

/**
 * Determines whether the app lists the posts of a post type for the current user.
 *
 * @param string $post_type The post type.
 * @return bool Whether the app lists the posts.
 */
function wp_is_admin_app_post_type( $post_type ) {
	if ( ! wp_admin_app_supports_post_type( $post_type ) ) {
		return false;
	}

	$use = 'classic' !== get_user_setting( 'posts_list' );

	/**
	 * Filters whether the admin app lists the posts of a post type.
	 *
	 * Return false to keep the classic list table.
	 *
	 * @param bool   $use       Whether to use the app. Default true, unless the user
	 *                          chose the classic list.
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

	if ( ! wp_is_admin_app_post_type( $post_type ) ) {
		return false;
	}

	/*
	 * The classic list stays when a plugin made it its own: it replaced the class of
	 * the list table, or took out the title column. WooCommerce does the latter for
	 * products, whose filters, order and quick edit only work with its own columns.
	 */
	$screen_id = get_current_screen()->id;
	/** This filter is documented in wp-admin/includes/screen.php */
	$columns = apply_filters( "manage_{$screen_id}_columns", array() );
	if ( 'WP_Posts_List_Table' !== get_class( $wp_list_table ) || ! isset( $columns['title'] ) ) {
		return false;
	}

	/*
	 * The classic list filters by the public query variables, such as a category,
	 * a month or the taxonomy of a plugin. The app has these filters, but does
	 * not read them from the URL yet. The filters of plugins can have any name, but
	 * the form that has them also sends the name of its button.
	 */
	$unsupported = array_diff( $wp->public_query_vars, array( 'post_type', 's', 'paged', 'author' ) );
	$unsupported = array_merge( $unsupported, array( 'show_sticky', 'filter_action' ) );
	if ( array_filter( array_intersect_key( $_GET, array_flip( $unsupported ) ) ) ) {
		return false;
	}

	return empty( $_GET['author'] ) || get_current_user_id() === (int) $_GET['author'];
	// phpcs:enable
}

/**
 * Loads the app on the current screen.
 *
 * @param string $route_name The name of the route that shows the screen, which is
 *                           its folder in gutenberg/routes.
 */
function wp_admin_app_init( $route_name ) {
	add_filter( 'admin-app-wp-admin_is_current_page', '__return_true' );
	add_filter( 'admin-app-wp-admin_boot_dependencies', 'wp_admin_app_entity_modules' );
	add_filter( 'script_module_data_@wordpress/boot', 'wp_admin_app_boot_data' );
	add_action( 'admin_head', 'wp_admin_app_print_snapshot_styles' );
	wp_add_inline_script(
		'jquery-core',
		file_get_contents( ABSPATH . 'wp-admin/js/admin-app-listeners' . wp_scripts_get_suffix() . '.js' )
	);
	add_action( 'in_admin_header', 'wp_admin_app_print_body_class', PHP_INT_MIN );
	add_action( 'admin_print_footer_scripts', 'wp_admin_app_print_page_elements', PHP_INT_MIN );

	// The other routes load their scripts when they open. The list of posts needs
	// the whole editor, for example.
	add_filter(
		'wp_load_route_scripts',
		static function ( $load_scripts, $route ) use ( $route_name ) {
			return 'admin-app' === $route['page'] ? $route['name'] === $route_name : $load_scripts;
		},
		10,
		2
	);
}

/**
 * Adds the modules with the fields and actions of posts to the import map of a screen.
 *
 * The lists of posts import them, and any screen can lead to a list. The browser only
 * takes the import map of the page that it loaded. WordPress adds the modules where the
 * editor is, which only the lists have.
 *
 * @param array[] $dependencies The modules that the page depends on.
 * @return array[] The updated modules.
 */
function wp_admin_app_entity_modules( $dependencies ) {
	$kinds = array( wp_get_all_registered_entity_field_modules(), wp_get_all_registered_entity_action_modules() );
	array_walk_recursive(
		$kinds,
		static function ( $id ) use ( &$dependencies ) {
			$dependencies[] = array(
				'import' => 'dynamic',
				'id'     => $id,
			);
		}
	);
	return $dependencies;
}

/**
 * Prepares the posts list screen for the app.
 *
 * Requests with `admin_app=rows` ask what plugins add to the posts in the `ids`
 * argument. They run this screen like any other request, so the hooks of plugins
 * see the usual context, and answer with JSON.
 *
 * @param string $post_type The post type.
 */
function wp_admin_app_post_list_init( $post_type ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads.
	if ( 'rows' === ( $_GET['admin_app'] ?? '' ) ) {
		$table = wp_admin_app_get_posts_list_table();
		wp_send_json( $table->get_rows( wp_parse_id_list( $_GET['ids'] ?? '' ) ) );
	}
	// phpcs:enable

	wp_admin_app_init( 'admin-post-list' );
	// The panel for the quick edit is the one of the editor.
	wp_enqueue_style( 'wp-editor' );
	add_filter( 'admin-app-wp-admin_boot_dependencies', 'wp_admin_app_post_list_modules' );

	// The form that opens over the list has images and rich text.
	if ( wp_post_type_uses_form( $post_type ) ) {
		wp_enqueue_media();
		wp_enqueue_script( 'wp-format-library' );
		wp_enqueue_style( 'wp-editor' );
	}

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
	wp_admin_app_print_snapshot( 'post' === $post_type ? '/edit.php' : "/edit.php?post_type=$post_type" );
	echo '<div id="admin-app-wp-admin-app" class="boot-layout-container"></div>';

	// The end of the page, because the preload has the posts of the list.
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
 * Keeps the body classes that WordPress and plugins print, before scripts add
 * theirs. The app replaces them when it opens another screen.
 */
function wp_admin_app_print_body_class() {
	wp_print_inline_script_tag(
		'window.wpAdminAppPage = { bodyClass: document.body.className };',
		array( 'id' => 'wp-admin-app-body-class' )
	);
}

/**
 * Keeps what WordPress and plugins print around the content, before scripts
 * change it. The app uses this when it opens another screen: it removes the loose
 * elements of this one, and updates the admin menu and the toolbar without
 * touching what scripts did to them.
 */
function wp_admin_app_print_page_elements() {
	wp_print_inline_script_tag(
		<<<'JS'
		wpAdminAppPage.looseIds = Array.from( document.querySelectorAll( ':is(body, #wpwrap) > [id]:not(script, style, link)' ), ( { id } ) => id )
			.filter( ( id ) => ! [ 'wpwrap', 'adminmenumain', 'wpcontent', 'wpfooter' ].includes( id ) );
		wpAdminAppPage.elements = new WeakMap(
			Array.from( document.querySelectorAll( '#adminmenu *, #wpadminbar *' ), ( element ) => [ element, element.cloneNode() ] )
		);
		JS,
		array( 'id' => 'wp-admin-app-elements' )
	);
}

/**
 * Prints the styles of the snapshot, and holds back the first paint for it.
 *
 * Otherwise the view transition of the admin shows an empty page first.
 */
function wp_admin_app_print_snapshot_styles() {
	?>
	<link rel="expect" href="#wp-admin-app-snapshot" blocking="render">
	<style id="wp-admin-app-snapshot-css">
		#wp-admin-app-snapshot {
			position: absolute;
			inset: 0;
			z-index: 10;
			display: block;
			pointer-events: none;
		}
		#wp-admin-app-snapshot.is-leaving {
			opacity: 0;
			transition: opacity 150ms ease-out;
		}
	</style>
	<?php
}

/**
 * Prints the element that shows how the screen looked before, until the app has
 * drawn it.
 *
 * The browser keeps these pictures. They have content that not everyone may see,
 * so they belong to a session of a user. They also belong to a version of the app,
 * because its class names change.
 *
 * @see src/js/_enqueues/admin/admin-app-snapshot.js
 *
 * @param string $screen The screen, such as `/edit.php?post_type=page`.
 */
function wp_admin_app_print_snapshot( $screen ) {
	$versions = array( get_bloginfo( 'version' ) );
	foreach ( array( '@wordpress/boot', 'wp/routes/admin-media/content', 'wp/routes/admin-post-list/content', 'wp/routes/admin-screen/content' ) as $id ) {
		$versions[] = wp_script_modules()->get_registered( $id )['version'] ?? '';
	}
	$scope = array( $versions, get_current_user_id(), wp_get_session_token(), get_user_locale(), get_user_option( 'admin_color' ) );

	printf(
		'<wp-admin-app-snapshot id="wp-admin-app-snapshot" class="boot-layout-container" data-scope="%s" data-screen="%s" inert aria-hidden="true">%s</wp-admin-app-snapshot>',
		esc_attr( substr( wp_hash( wp_json_encode( $scope ) ), 0, 12 ) ),
		esc_attr( $screen ),
		wp_get_inline_script_tag(
			file_get_contents( ABSPATH . 'wp-admin/js/admin-app-snapshot' . wp_scripts_get_suffix() . '.js' ),
			array( 'id' => 'wp-admin-app-snapshot-js' )
		)
	);
}

/**
 * Prints the link from the classic list to the app, for users who left it.
 *
 * @param string $post_type The post type.
 */
function wp_admin_app_post_list_link( $post_type ) {
	if ( 'classic' !== get_user_setting( 'posts_list' ) || ! wp_admin_app_supports_post_type( $post_type ) ) {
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
		'basePath'      => untrailingslashit( wp_parse_url( self_admin_url(), PHP_URL_PATH ) ),
		'screens'       => is_blog_admin() ? $screens : array(),
		'files'         => (object) wp_admin_app_get_files(),
		'removableArgs' => wp_removable_query_args(),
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
		'views'         => $table->get_extra_views(),
		// What a plugin removes with the hooks of the classic list.
		'removed'       => array(
			'columns'     => $table->get_removed_columns(),
			'views'       => $table->get_removed_views(),
			'bulkActions' => $table->get_removed_bulk_actions(),
		),
		/** This filter is documented in wp-admin/includes/class-wp-posts-list-table.php */
		'hasQuickEdit'  => (bool) apply_filters( 'quick_edit_enabled_for_post_type', true, $post_type ),
		'bulkUrl'       => add_query_arg(
			'_wpnonce',
			wp_create_nonce( 'bulk-posts' ),
			wp_admin_app_post_list_url( $post_type )
		),
		'newUrl'        => admin_url( 'post' === $post_type ? 'post-new.php' : "post-new.php?post_type=$post_type" ),
		'classicUrl'    => wp_admin_app_post_list_url( $post_type, array( 'posts_list' => 'classic' ) ),
		'hasFilters'    => (bool) has_action( 'restrict_manage_posts' ),
		'statuses'      => implode( ',', wp_admin_app_get_all_statuses() ),
		'isLarge'       => array_sum( (array) wp_count_posts( $post_type ) ) > 100000,
		'filters'       => wp_admin_app_get_taxonomy_filters( $post_type ),
		'usesForm'      => wp_is_new_post_form( $post_type ),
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
 * Returns the taxonomies that the list can filter by.
 *
 * The filter lists all terms, which takes too long for a taxonomy with many. It
 * would also be hard to use.
 *
 * @param string $post_type The post type.
 * @return string[] The REST base of each taxonomy.
 */
function wp_admin_app_get_taxonomy_filters( $post_type ) {
	$filters = array();
	foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
		if ( $taxonomy->show_admin_column && $taxonomy->show_in_rest && (int) wp_count_terms( array( 'taxonomy' => $taxonomy->name ) ) <= 250 ) {
			$filters[] = $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name;
		}
	}
	return $filters;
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
 * @return string|null The path, or null when the user has filters of their own, or
 *                     opens a view that a plugin registers.
 */
function wp_admin_app_post_list_posts_path( $post_type ) {
	$config      = wp_get_entity_view_config( 'postType', $post_type );
	$preferences = get_user_meta( get_current_user_id(), $GLOBALS['wpdb']->get_blog_prefix() . 'persisted_preferences', true );
	$persisted   = $preferences['core/views'][ "dataviews-postType-$post_type-admin" ] ?? array();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
	if ( ! is_array( $persisted ) || ! empty( $persisted['filters'] ) || isset( $_GET['view'] ) ) {
		return null;
	}

	$view   = array_merge( $config['default_view'], $persisted );
	$status = implode( ',', wp_admin_app_get_all_statuses() );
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
