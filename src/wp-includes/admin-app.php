<?php
/**
 * Admin app: what its list screens need outside of the admin, such as from the
 * REST API.
 *
 * The screens themselves are set up in wp-admin/includes/admin-app.php.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Provides the view configuration for the `post` post type and the ones of plugins:
 * the status views of pages, and the columns and order of the classic list.
 *
 * @param WP_View_Config_Data $data      The view configuration container for the entity.
 * @param string              $post_type Optional. The post type. Default 'post'.
 * @return WP_View_Config_Data The updated view configuration container.
 */
function wp_admin_app_post_view_config( $data, $post_type = 'post' ) {
	$data            = _wp_get_entity_view_config_posttype_page( $data );
	$is_hierarchical = is_post_type_hierarchical( $post_type );
	$fields          = post_type_supports( $post_type, 'author' ) ? array( 'author' ) : array();
	foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
		if ( $taxonomy->show_admin_column && $taxonomy->show_in_rest ) {
			$fields[] = $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name;
		}
	}

	return $data->set(
		array(
			'default_view' => array(
				// The form fits next to a list, and a post without content is only its form.
				'type'       => wp_post_type_uses_form( $post_type ) ? 'list' : 'table',
				'filters'    => array(),
				'perPage'    => 20,
				'sort'       => array(
					'field'     => $is_hierarchical ? 'title' : 'date',
					'direction' => $is_hierarchical ? 'asc' : 'desc',
				),
				'showLevels' => $is_hierarchical,
				'titleField' => 'title',
				'mediaField' => 'featured_media',
				'fields'     => array_merge( $fields, array( 'status', 'date' ) ),
			),
		),
		1
	);
}
add_filter( 'get_entity_view_config_posttype_post', 'wp_admin_app_post_view_config', 5 );

/**
 * Returns the statuses of the posts in the view of all posts, also the ones that
 * plugins register.
 *
 * @return string[] The names of the statuses.
 */
function wp_admin_app_get_all_statuses() {
	$statuses = array_values( get_post_stati( array( 'show_in_admin_all_list' => true ) ) );
	sort( $statuses );
	return $statuses;
}

/**
 * Queries the posts that the current user, or everybody else, has in the view of all posts.
 *
 * @param string $post_type The post type.
 * @param array  $args      The arguments that say whose posts.
 * @return WP_Query The query.
 */
function wp_admin_app_query_authors( $post_type, $args ) {
	return new WP_Query(
		$args + array(
			'post_type'              => $post_type,
			'post_status'            => wp_admin_app_get_all_statuses(),
			'perm'                   => 'readable',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
}

/**
 * Adds the views that the classic list screens have.
 *
 * It adds the posts of the current user when other people have posts too, and
 * the statuses that plugins register.
 *
 * @param WP_View_Config_Data $data      The view configuration container for the entity.
 * @param string              $post_type The post type.
 * @return WP_View_Config_Data The updated view configuration container.
 */
function wp_admin_app_add_views( $data, $post_type ) {
	$views   = array( array( 'slug' => 'all' ) );
	$user_id = get_current_user_id();
	$is_any  = static function ( $args ) use ( $post_type ) {
		return (bool) wp_admin_app_query_authors( $post_type, $args + array( 'no_found_rows' => true ) )->posts;
	};
	if ( $is_any( array( 'author' => $user_id ) ) && $is_any( array( 'author__not_in' => array( $user_id ) ) ) ) {
		$views[] = array(
			'title' => __( 'Mine' ),
			'slug'  => 'mine',
			'view'  => array(
				'filters' => array(
					array(
						'field'    => 'author',
						'operator' => 'isAny',
						'value'    => array( $user_id ),
						'isLocked' => true,
					),
				),
			),
		);
	}

	$slugs = array(
		'publish' => 'published',
		'draft'   => 'drafts',
	);
	foreach ( get_post_stati( array( 'show_in_admin_status_list' => true ), 'objects' ) as $status ) {
		$view = array( 'slug' => $slugs[ $status->name ] ?? $status->name );
		if ( ! $status->_builtin ) {
			$view['title'] = $status->label;
			$view['view']  = array(
				'filters' => array(
					array(
						'field'    => 'status',
						'operator' => 'isAny',
						'value'    => $status->name,
						'isLocked' => true,
					),
				),
			);
		}
		$views[] = $view;
	}

	return $data->merge( array( 'view_list' => $views ), 1 );
}

/**
 * Adds the number of posts to the views that WordPress does not count: the posts of
 * the current user, and all posts when a plugin has registered a status.
 *
 * @param WP_REST_Response|WP_HTTP_Response|WP_Error|mixed $response The response.
 * @param array                                            $handler  The route handler.
 * @param WP_REST_Request                                  $request  The request.
 * @return WP_REST_Response|WP_HTTP_Response|WP_Error|mixed The response.
 */
function wp_admin_app_count_views( $response, $handler, $request ) {
	if ( ! $response instanceof WP_REST_Response || '/wp/v2/view-config' !== $request->get_route() || 'postType' !== $request['kind'] ) {
		return $response;
	}
	$data = $response->get_data();
	foreach ( $data['view_list'] ?? array() as $index => $view ) {
		// The views have no counts when the request does not ask for them.
		if ( ! array_key_exists( 'count', $view ) ) {
			break;
		}
		if ( 'mine' === $view['slug'] && null === $view['count'] ) {
			$data['view_list'][ $index ]['count'] = wp_admin_app_query_authors( $request['name'], array( 'author' => get_current_user_id() ) )->found_posts;
		} elseif ( 'all' === $view['slug'] && null !== $view['count'] ) {
			$counts = (array) wp_count_posts( $request['name'], 'readable' );

			$data['view_list'][ $index ]['count'] = array_sum( array_intersect_key( $counts, array_flip( wp_admin_app_get_all_statuses() ) ) );
		}
	}
	$response->set_data( $data );
	return $response;
}
add_filter( 'rest_request_after_callbacks', 'wp_admin_app_count_views', 10, 3 );

/**
 * Adds the views of the `post` post type.
 *
 * @param WP_View_Config_Data $data The view configuration container for the entity.
 * @return WP_View_Config_Data The updated view configuration container.
 */
function wp_admin_app_add_post_views( $data ) {
	return wp_admin_app_add_views( $data, 'post' );
}
add_filter( 'get_entity_view_config_posttype_post', 'wp_admin_app_add_post_views', 6 );

/**
 * Adds the views of the `page` post type.
 *
 * @param WP_View_Config_Data $data The view configuration container for the entity.
 * @return WP_View_Config_Data The updated view configuration container.
 */
function wp_admin_app_add_page_views( $data ) {
	return wp_admin_app_add_views( $data, 'page' );
}
add_filter( 'get_entity_view_config_posttype_page', 'wp_admin_app_add_page_views', 6 );

/**
 * Gives a post type of a plugin what the list of posts and pages has: the views,
 * the columns, the order, and posts below their parent.
 *
 * @param string       $post_type        The post type.
 * @param WP_Post_Type $post_type_object The arguments of the post type.
 */
function wp_admin_app_register_post_type( $post_type, $post_type_object ) {
	if ( $post_type_object->_builtin || ! $post_type_object->show_ui || ! $post_type_object->show_in_rest ) {
		return;
	}
	// Plugins can register a post type again, to change it.
	if ( has_filter( "rest_{$post_type}_query", 'wp_admin_app_date_order' ) ) {
		return;
	}

	add_filter(
		wp_get_entity_view_config_hook_name( 'postType', $post_type ),
		static function ( $data ) use ( $post_type ) {
			return wp_admin_app_add_views( wp_admin_app_post_view_config( $data, $post_type ), $post_type );
		},
		5
	);
	add_filter( "rest_{$post_type}_query", 'wp_admin_app_date_order', 20, 2 );
	if ( $post_type_object->hierarchical ) {
		add_filter( "rest_{$post_type}_collection_params", 'wp_admin_app_page_collection_params' );
		add_filter( "rest_{$post_type}_query", 'wp_admin_app_page_query', 10, 2 );
	}
}
add_action( 'registered_post_type', 'wp_admin_app_register_post_type', 10, 2 );

/**
 * Registers the parameter that lists each page below its parent.
 *
 * @param array $params The collection parameters of the pages endpoint.
 * @return array The updated collection parameters.
 */
function wp_admin_app_page_collection_params( $params ) {
	$params['orderby_hierarchy'] = array(
		'description' => __( 'Whether to list each page below its parent, with its depth in the `level` property.' ),
		'type'        => 'boolean',
		'default'     => false,
	);
	return $params;
}
add_filter( 'rest_page_collection_params', 'wp_admin_app_page_collection_params' );

/**
 * Puts each post below its parent.
 *
 * Posts keep their order among their siblings. A post whose parent is not among
 * them is at the top level.
 *
 * @param object[] $posts The posts, with their `ID` and `post_parent`.
 * @return int[] The depth of each post by its ID, in the order of the tree.
 */
function wp_admin_app_get_post_levels( $posts ) {
	$parents  = wp_list_pluck( $posts, 'post_parent', 'ID' );
	$children = array();
	foreach ( $parents as $id => $parent_id ) {
		$children[ isset( $parents[ $parent_id ] ) ? $parent_id : 0 ][] = $id;
	}

	$levels = array();
	$add    = static function ( $parent_id, $level ) use ( &$add, &$levels, $children ) {
		foreach ( $children[ $parent_id ] ?? array() as $id ) {
			$levels[ $id ] = $level;
			$add( $id, $level + 1 );
		}
	};
	$add( 0, 0 );

	// Pages that are each other's ancestors are not below any top-level page.
	$levels += array_fill_keys( array_keys( $parents ), 0 );
	return $levels;
}

/**
 * Lists each page below its parent, when the request asks for it.
 *
 * Pages keep the requested order among their siblings. A page whose parent is
 * not in the results is listed at the top level. With more than 5,000 pages, the
 * list is flat.
 *
 * @param array           $args    The query arguments.
 * @param WP_REST_Request $request The request.
 * @return array The updated query arguments.
 */
function wp_admin_app_page_query( $args, $request ) {
	if ( empty( $request['orderby_hierarchy'] ) ) {
		return $args;
	}

	$query = new WP_Query(
		array_merge(
			$args,
			array(
				'fields'         => 'id=>parent',
				'posts_per_page' => 5001,
				'paged'          => 1,
				'offset'         => 0,
				'no_found_rows'  => true,
			)
		)
	);

	// The order of a tree needs all pages, which is too much for a site with many.
	if ( count( $query->posts ) > 5000 ) {
		return $args;
	}

	$levels = wp_admin_app_get_post_levels( $query->posts );

	if ( $levels ) {
		$args['post__in'] = array_keys( $levels );
		$args['orderby']  = 'post__in';
		unset( $args['s'], $args['search_columns'] );
	}

	add_filter(
		"rest_prepare_{$args['post_type']}",
		static function ( $response, $post, $prepared_request ) use ( $request, $levels ) {
			if ( $prepared_request === $request ) {
				$response->data['level'] = $levels[ $post->ID ] ?? 0;
			}
			return $response;
		},
		10,
		3
	);

	return $args;
}
add_filter( 'rest_page_query', 'wp_admin_app_page_query', 10, 2 );

/**
 * Gives posts with the same date a fixed order in the lists of the admin.
 *
 * Imported posts often share a date. Without a second column to order by, the
 * database can return such a post on two pages, and leave out another one.
 *
 * @param array           $args    The query arguments.
 * @param WP_REST_Request $request The request.
 * @return array The updated query arguments.
 */
function wp_admin_app_date_order( $args, $request ) {
	if ( 'edit' === $request['context'] && 'date' === ( $args['orderby'] ?? '' ) ) {
		$order           = $args['order'] ?? 'desc';
		$args['orderby'] = array(
			'date' => $order,
			'ID'   => $order,
		);
	}
	return $args;
}
add_filter( 'rest_post_query', 'wp_admin_app_date_order', 20, 2 );
add_filter( 'rest_page_query', 'wp_admin_app_date_order', 20, 2 );

/**
 * Runs the server functions of the admin on their screen.
 *
 * React runs them once WordPress has loaded. In the admin, that is too early: the
 * request could be from someone who can not open the screen, and plugins add their
 * columns and actions later. This is after both.
 *
 * @global string $hook_suffix The name of the screen's hook, which is its file or the page of a plugin.
 */
function wp_admin_app_run_server_functions_late() {
	if ( is_admin() && ! wp_doing_ajax() && wp_supports_react_server() ) {
		$handle = array( 'WordPress\React\Page', 'handle' );
		remove_action( 'wp_loaded', $handle, PHP_INT_MAX );
		add_action(
			'current_screen',
			static function () use ( $handle ) {
				add_action( "load-{$GLOBALS['hook_suffix']}", $handle, PHP_INT_MAX );
			}
		);
	}
}
add_action( 'wp_loaded', 'wp_admin_app_run_server_functions_late' );

/**
 * Hides the toolbar in the previews of posts, which are pages of the site in a frame.
 *
 * WordPress only does that for users who can change the theme.
 *
 * @param bool $show Whether to show the toolbar.
 * @return bool Whether to show the toolbar.
 */
function wp_admin_app_hide_preview_toolbar( $show ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
	return $show && empty( $_GET['wp_site_preview'] );
}
add_filter( 'show_admin_bar', 'wp_admin_app_hide_preview_toolbar' );

/**
 * Turns off the view transitions of the theme in the previews of posts.
 *
 * The next post replaces the last one at once. Chromium also crashes when pages in a
 * frame follow each other quickly with view transitions.
 */
function wp_admin_app_stop_preview_transitions() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
	if ( ! empty( $_GET['wp_site_preview'] ) ) {
		echo "<style>@view-transition { navigation: none; }</style>\n";
	}
}
// The last rule counts, so this comes after the styles of the theme.
add_action( 'wp_head', 'wp_admin_app_stop_preview_transitions', PHP_INT_MAX );

/**
 * Remembers that a page was the homepage or the posts page when it goes to the trash.
 *
 * WordPress changes the settings then, and restoring the page does not change them back.
 *
 * @param int $post_id The ID of the post.
 */
function wp_admin_app_remember_site_page( $post_id ) {
	foreach ( array( 'page_on_front', 'page_for_posts' ) as $option ) {
		// The posts page still counts when the homepage went to the trash right before it.
		$is_used = 'page_for_posts' === $option || 'page' === get_option( 'show_on_front' );
		if ( $is_used && (int) get_option( $option ) === (int) $post_id ) {
			update_post_meta( $post_id, '_wp_trash_meta_site_page', $option );
		}
	}
}
// Before _reset_front_page_settings_for_post().
add_action( 'wp_trash_post', 'wp_admin_app_remember_site_page', 9 );

/**
 * Makes a page the homepage or the posts page again when it comes back from the trash.
 *
 * That only happens when nobody chose another one, and the page is on the site again.
 *
 * @param int $post_id The ID of the post.
 */
function wp_admin_app_restore_site_page( $post_id ) {
	$option = get_post_meta( $post_id, '_wp_trash_meta_site_page', true );
	if ( ! $option ) {
		return;
	}
	delete_post_meta( $post_id, '_wp_trash_meta_site_page' );
	if ( ! in_array( $option, array( 'page_on_front', 'page_for_posts' ), true ) || get_option( $option ) || 'publish' !== get_post_status( $post_id ) ) {
		return;
	}
	update_option( $option, (int) $post_id );
	if ( 'page_on_front' === $option ) {
		update_option( 'show_on_front', 'page' );
	}
}
add_action( 'untrashed_post', 'wp_admin_app_restore_site_page' );

/**
 * Registers the React apps of the admin.
 */
function wp_admin_app_register() {
	if ( is_admin() && ! wp_doing_ajax() ) {
		wp_register_react_app( ABSPATH . WPINC . '/js/dist/react-apps/admin-app' );
	}
}
add_action( 'init', 'wp_admin_app_register' );
