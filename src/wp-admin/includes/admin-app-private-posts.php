<?php
/**
 * Admin app: posts and terms that are not in the REST API, in the form of a post.
 *
 * The form reads and saves every post with the controller of the REST API, so that there is
 * one way to save. For a post type that is not in the API, or has a controller of its own there,
 * it does that without a route that anybody could request.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Sends a request for a post to the controller of the REST API.
 *
 * @param WP_Post $post   The post.
 * @param string  $method The HTTP method.
 * @param array   $params The parameters.
 * @param string  $path   Optional. What follows the route of the post, such as `/autosaves`. Default empty.
 * @return WP_REST_Response The response, which can be an error.
 */
function wp_admin_app_request_post( $post, $method, $params, $path = '' ) {
	$server = rest_get_server();
	// The API can have a controller for the type that is not for posts.
	$route = get_post_type_object( $post->post_type )->get_rest_controller() instanceof WP_REST_Posts_Controller ? rest_get_route_for_post( $post ) : '';
	if ( ! $route ) {
		$server = _wp_admin_app_get_private_server( $post->post_type );
		$route  = "/wp/v2/{$post->post_type}/{$post->ID}";
	}

	$request = new WP_REST_Request( $method, $route . $path );
	if ( 'GET' === $method ) {
		$request->set_query_params( $params );
	} else {
		$request->set_body_params( $params );
	}
	return rest_ensure_response( $server->dispatch( $request ) );
}

/**
 * Returns a server with the routes that a form needs for a post type that is not in the REST API.
 *
 * Only this request has it, so nothing gets public. The checks of permissions and values are
 * the ones of the API.
 *
 * @access private
 *
 * @param string $post_type The post type.
 * @return WP_REST_Server The server.
 */
function _wp_admin_app_get_private_server( $post_type ) {
	$posts     = new class( $post_type ) extends WP_REST_Posts_Controller {
		protected function check_is_post_type_allowed( $post_type ) {
			return ( is_object( $post_type ) ? $post_type->name : $post_type ) === $this->post_type || parent::check_is_post_type_allowed( $post_type );
		}
	};
	$autosaves = new WP_REST_Autosaves_Controller( $post_type );
	$args      = $posts->get_endpoint_args_for_item_schema( WP_REST_Server::EDITABLE );
	$server    = new WP_REST_Server();
	$server->register_route(
		'wp/v2',
		"/wp/v2/$post_type/(?P<id>[\d]+)",
		array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $posts, 'get_item' ),
				// On the classic screen, too, it is enough that someone can edit the post.
				'permission_callback' => array( $posts, 'update_item_permissions_check' ),
				'args'                => array( 'context' => $posts->get_context_param( array( 'default' => 'view' ) ) ),
			),
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $posts, 'update_item' ),
				'permission_callback' => array( $posts, 'update_item_permissions_check' ),
				'args'                => $args,
			),
		)
	);
	$server->register_route(
		'wp/v2',
		"/wp/v2/$post_type/(?P<id>[\d]+)/autosaves",
		array(
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $autosaves, 'create_item' ),
				'permission_callback' => array( $posts, 'update_item_permissions_check' ),
				'args'                => $args,
			),
		)
	);
	return $server;
}

/**
 * Returns the taxonomies of a post type that the form has a field for, but the REST API does not have.
 *
 * With a callback of its own, a taxonomy has a meta box instead.
 *
 * @access private
 *
 * @param string $post_type The post type.
 * @return WP_Taxonomy[] The taxonomies that the user can assign, by the ID of their field.
 */
function _wp_admin_app_get_private_taxonomies( $post_type ) {
	$taxonomies = array();
	foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
		if ( $taxonomy->show_ui && ! $taxonomy->show_in_rest && in_array( $taxonomy->meta_box_cb, _wp_get_replaced_post_boxes(), true ) && current_user_can( $taxonomy->cap->assign_terms ) ) {
			$taxonomies[ wp_admin_app_get_taxonomy_field_id( $taxonomy ) ] = $taxonomy;
		}
	}
	return $taxonomies;
}

/**
 * Determines whether people choose the terms of a taxonomy from a list, and do not write their names.
 *
 * @access private
 *
 * @param WP_Taxonomy $taxonomy The taxonomy.
 * @return bool Whether they do.
 */
function _wp_admin_app_has_term_list( $taxonomy ) {
	return 'post_categories_meta_box' === $taxonomy->meta_box_cb;
}

/**
 * Returns the fields for taxonomies that are not in the REST API.
 *
 * @access private
 *
 * @param string $post_type The post type.
 * @return array[] The fields, by ID.
 */
function _wp_admin_app_get_private_term_fields( $post_type ) {
	$fields = array();
	foreach ( _wp_admin_app_get_private_taxonomies( $post_type ) as $id => $taxonomy ) {
		$field = array(
			'id'    => $id,
			'label' => $taxonomy->labels->name,
			'type'  => 'array',
		);
		if ( _wp_admin_app_has_term_list( $taxonomy ) ) {
			$terms = wp_admin_app_get_terms( $taxonomy->name );
			if ( $terms ) {
				$fields[ $id ] = array( 'elements' => $terms ) + $field;
			}
			continue;
		}
		// Suggestions. Another name creates a term, as in the classic meta box.
		$names         = get_terms(
			array(
				'taxonomy'   => $taxonomy->name,
				'fields'     => 'names',
				'hide_empty' => false,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'number'     => 250,
			)
		);
		$fields[ $id ] = $field + array(
			'elements' => array_map(
				static fn( $name ) => array_fill_keys( array( 'value', 'label' ), html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) ),
				is_array( $names ) ? $names : array()
			),
		);
	}
	return $fields;
}

/**
 * Returns the terms of a post that are not in the REST API.
 *
 * @access private
 *
 * @param WP_Post $post The post.
 * @return array[] The IDs or the names of the terms, by the ID of their field.
 */
function _wp_admin_app_get_private_terms( $post ) {
	$values = array();
	foreach ( _wp_admin_app_get_private_taxonomies( $post->post_type ) as $id => $taxonomy ) {
		$has_list      = _wp_admin_app_has_term_list( $taxonomy );
		$terms         = get_the_terms( $post, $taxonomy->name );
		$values[ $id ] = array_map(
			static fn( $term ) => $has_list ? $term->term_id : html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
			is_array( $terms ) ? $terms : array()
		);
	}
	return $values;
}

/**
 * Adds terms that are not in the REST API to the next save of a post.
 *
 * They are saved together with the post, as on the classic screen: `save_post` has them, and
 * when the API refuses the post, they are not saved either.
 *
 * @access private
 *
 * @param WP_Post $post    The post.
 * @param array   $changes The changed values of the form. The terms are not in it after this.
 * @return Closure Stops that.
 */
function _wp_admin_app_add_private_terms( $post, &$changes ) {
	$terms = array();
	foreach ( _wp_admin_app_get_private_taxonomies( $post->post_type ) as $id => $taxonomy ) {
		if ( isset( $changes[ $id ] ) && is_array( $changes[ $id ] ) ) {
			$values                   = array_filter( $changes[ $id ], 'is_scalar' );
			$terms[ $taxonomy->name ] = call_user_func( $taxonomy->meta_box_sanitize_cb, $taxonomy->name, $values );
		}
		unset( $changes[ $id ] );
	}

	$add = static function ( $prepared_post ) use ( $post, $terms ) {
		if ( $terms && ! is_wp_error( $prepared_post ) && ( $prepared_post->ID ?? 0 ) === $post->ID ) {
			$prepared_post->tax_input = $terms;
		}
		return $prepared_post;
	};
	add_filter( "rest_pre_insert_{$post->post_type}", $add );
	return static fn() => remove_filter( "rest_pre_insert_{$post->post_type}", $add );
}
