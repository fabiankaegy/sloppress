<?php
/**
 * REST API: WP_REST_Content_States_Controller class
 *
 * @package WordPress
 * @subpackage REST_API
 * @since 7.3.0
 */

/**
 * Controller which tells the block editor which states posts are in, such as an event that is over.
 *
 * @since 7.3.0
 *
 * @see wp_register_content_state()
 * @see WP_REST_Controller
 */
class WP_REST_Content_States_Controller extends WP_REST_Controller {

	/**
	 * Constructs the controller.
	 *
	 * @since 7.3.0
	 */
	public function __construct() {
		$this->namespace = 'wp-block-editor/v1';
		$this->rest_base = 'content-states';
	}

	/**
	 * Registers the routes.
	 *
	 * @since 7.3.0
	 *
	 * @see register_rest_route()
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
					'args'                => array(
						'include' => array(
							'description' => __( 'The IDs of the posts.' ),
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'maxItems'    => 100,
							'required'    => true,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/example',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_example' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
					'args'                => array(
						'post_type' => array(
							'description' => __( 'The post type.' ),
							'type'        => 'string',
							'required'    => true,
						),
						'state'     => array(
							'description' => __( 'The name of the state in the attributes of blocks.' ),
							'type'        => 'string',
							'required'    => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Checks if a given request has access to the states of posts.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return true|WP_Error True if the request has access, WP_Error object otherwise.
	 */
	public function get_items_permissions_check( $request ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error(
				'rest_cannot_read_content_states',
				__( 'Sorry, you are not allowed to read this value.' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return true;
	}

	/**
	 * Gets the states of posts. Posts that the user can not read are left out.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response Response object.
	 */
	public function get_items( $request ) {
		_prime_post_caches( $request['include'] );

		$items = array();
		foreach ( array_unique( $request['include'] ) as $id ) {
			$post = $id > 0 ? get_post( $id ) : null;
			if ( ! $post || ! current_user_can( 'read_post', $id ) ) {
				continue;
			}
			$states = array();
			foreach ( array_keys( wp_get_content_states( $post->post_type ) ) as $key ) {
				$states[ $key ] = wp_get_content_state_value( $key, $post );
			}
			foreach ( array_intersect( get_object_taxonomies( $post ), _wp_get_taxonomies_with_content_states() ) as $taxonomy ) {
				$terms = get_the_terms( $post, $taxonomy );
				foreach ( is_array( $terms ) ? $terms : array() as $term ) {
					$states[ '-' . str_replace( '_', '-', $taxonomy ) . '-' . _wp_get_term_in_content_state( $term ) ] = true;
				}
			}
			$items[] = array(
				'id'     => $id,
				'states' => (object) $states,
			);
		}

		return rest_ensure_response( $items );
	}

	/**
	 * Finds a post that is in a state, so that people see it while they design the state.
	 *
	 * It looks at the newest posts only, because a state can be a function, which the database can not
	 * search for.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response Response object.
	 */
	public function get_example( $request ) {
		$type = get_post_type_object( $request['post_type'] );
		$id   = null;
		if ( $type && $type->show_in_rest && _wp_get_content_state( $request['state'] ) ) {
			$query = new WP_Query(
				array(
					'post_type'           => $type->name,
					'post_status'         => 'publish',
					'posts_per_page'      => 100,
					'no_found_rows'       => true,
					'ignore_sticky_posts' => true,
				)
			);
			foreach ( $query->posts as $post ) {
				if ( _wp_is_in_content_state( wp_get_content_state_value( $request['state'], $post ) ) && current_user_can( 'read_post', $post->ID ) ) {
					$id = $post->ID;
					break;
				}
			}
		}

		return rest_ensure_response( array( 'id' => $id ) );
	}

	/**
	 * Retrieves the schema, conforming to JSON Schema.
	 *
	 * @since 7.3.0
	 *
	 * @return array Item schema data.
	 */
	public function get_item_schema() {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'content-states',
			'type'       => 'object',
			'properties' => array(
				'id'     => array(
					'description' => __( 'Unique identifier for the post.' ),
					'type'        => 'integer',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
				'states' => array(
					'description' => __( 'The states by their name in the attributes of blocks: whether the post is in it, or the times when that changes.' ),
					'type'        => 'object',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
			),
		);
	}
}
