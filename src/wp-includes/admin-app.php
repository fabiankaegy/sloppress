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
 * Provides the view configuration for the `post` post type: the status views of
 * pages, and the columns and order of the classic Posts screen.
 *
 * @param WP_View_Config_Data $data The view configuration container for the entity.
 * @return WP_View_Config_Data The updated view configuration container.
 */
function wp_admin_app_post_view_config( $data ) {
	$data   = _wp_get_entity_view_config_posttype_page( $data );
	$fields = array( 'author' );
	foreach ( get_object_taxonomies( 'post', 'objects' ) as $taxonomy ) {
		if ( $taxonomy->show_admin_column && $taxonomy->show_in_rest ) {
			$fields[] = $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name;
		}
	}

	return $data->set(
		array(
			'default_view' => array(
				'type'       => 'table',
				'filters'    => array(),
				'perPage'    => 20,
				'sort'       => array(
					'field'     => 'date',
					'direction' => 'desc',
				),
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
 * Adds the views that the classic list screens have, and the number of items in
 * each view.
 *
 * It adds the posts of the current user when other people have posts too, and
 * the statuses that plugins register.
 *
 * @param WP_View_Config_Data $data      The view configuration container for the entity.
 * @param string              $post_type The post type.
 * @return WP_View_Config_Data The updated view configuration container.
 */
function wp_admin_app_add_views( $data, $post_type ) {
	$counts = (array) wp_count_posts( $post_type, 'readable' );
	$all    = array( 'publish', 'future', 'draft', 'pending', 'private' );
	$total  = array_sum( array_intersect_key( $counts, array_flip( $all ) ) );

	$views = array(
		array(
			'slug'  => 'all',
			'count' => $total,
		),
	);

	$mine = new WP_Query(
		array(
			'post_type'              => $post_type,
			'post_status'            => $all,
			'author'                 => get_current_user_id(),
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	if ( $mine->found_posts && $mine->found_posts !== $total ) {
		$views[] = array(
			'title' => __( 'Mine' ),
			'slug'  => 'mine',
			'count' => $mine->found_posts,
			'view'  => array(
				'filters' => array(
					array(
						'field'    => 'author',
						'operator' => 'isAny',
						'value'    => array( get_current_user_id() ),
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
		$view = array(
			'slug'  => $slugs[ $status->name ] ?? $status->name,
			'count' => (int) ( $counts[ $status->name ] ?? 0 ),
		);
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
 * Gives a post type whose posts are edited in a form the views, columns and order
 * of the classic list.
 *
 * @param string $post_type The post type.
 */
function wp_admin_app_register_form_views( $post_type ) {
	add_filter(
		wp_get_entity_view_config_hook_name( 'postType', $post_type ),
		static function ( $data ) use ( $post_type ) {
			// A plugin can still change what the post type supports until here.
			if ( ! wp_post_type_uses_form( $post_type ) ) {
				return $data;
			}
			$data = wp_admin_app_add_views( wp_admin_app_post_view_config( $data ), $post_type );
			return $data->replace( array( 'default_view' => array( 'fields' => array( 'author', 'status', 'date' ) ) ), 1 );
		},
		5
	);
}
add_action( 'registered_post_type', 'wp_admin_app_register_form_views' );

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

	$parents  = wp_list_pluck( $query->posts, 'post_parent', 'ID' );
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

	if ( $levels ) {
		$args['post__in'] = array_keys( $levels );
		$args['orderby']  = 'post__in';
		unset( $args['s'], $args['search_columns'] );
	}

	add_filter(
		'rest_prepare_page',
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
 * Deletes the pictures of screens that the admin app keeps in the browser.
 *
 * Logging out leads to the login page, and so does the end of a session.
 *
 * @see wp_admin_app_print_snapshot()
 */
function wp_admin_app_delete_snapshots() {
	wp_print_inline_script_tag(
		"try { Object.keys( localStorage ).forEach( ( key ) => key.startsWith( 'wpAdminAppSnapshot:' ) && localStorage.removeItem( key ) ); } catch ( error ) {}"
	);
}
add_action( 'login_head', 'wp_admin_app_delete_snapshots' );
