<?php
/**
 * REST API: WP_REST_Synced_Patterns_Controller class
 *
 * @package WordPress
 * @subpackage REST_API
 */

/**
 * Reads and edits registered patterns by slug, at `/wp/v2/blocks/<slug>`.
 *
 * It works like templates do: the response comes from the file until the first
 * change is saved, and updating with `source` set to `theme` goes back to the file.
 * The changes are then in the trash, and setting `source` to `custom` restores them.
 *
 * @see WP_REST_Blocks_Controller
 * @see WP_REST_Templates_Controller
 */
class WP_REST_Synced_Patterns_Controller extends WP_REST_Blocks_Controller {

	/**
	 * Matches pattern slugs. Slugs that start with a number and a slash are left
	 * out, because `/blocks/<id>/revisions` has that form.
	 */
	const SLUG_PATTERN = '(?P<id>(?!\d+(?:/|$))[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*)';

	/**
	 * Registers the routes.
	 *
	 * @see register_rest_route()
	 */
	public function register_routes() {
		$args = array(
			'id' => array(
				'description' => __( 'The pattern slug.' ),
				'type'        => 'string',
			),
		);

		// Registered first, because the slug pattern matches these too.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/' . self::SLUG_PATTERN . '/(?P<history>(?:revisions|autosaves)(?:/\d+)?)',
			array(
				'args' => $args,
				array(
					'methods'             => WP_REST_Server::ALLMETHODS,
					'callback'            => array( $this, 'get_history' ),
					'permission_callback' => array( $this, 'update_item_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/' . self::SLUG_PATTERN,
			array(
				'args'   => $args,
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
					'args'                => array(
						'context' => $this->get_context_param( array( 'default' => 'view' ) ),
						'source'  => array(
							'description' => __( 'Set to `theme` to read the file even if the pattern was edited.' ),
							'type'        => 'string',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'update_item_permissions_check' ),
					'args'                => array_merge(
						$this->get_endpoint_args_for_item_schema( WP_REST_Server::EDITABLE ),
						array(
							'source'         => array(
								'description' => __( 'Set to `theme` to go back to the file, or to `custom` to restore the changes that this removed.' ),
								'type'        => 'string',
							),
							'update_version' => array(
								'description' => __( 'The version of `update`, once someone decided what to take from it.' ),
								'type'        => 'string',
							),
						)
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Checks if the pattern can be read.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return true|WP_Error True if it can be read, WP_Error object otherwise.
	 */
	public function get_item_permissions_check( $request ) {
		if ( 'edit' === $request['context'] ) {
			return $this->update_item_permissions_check( $request );
		}

		if ( ! current_user_can( get_post_type_object( $this->post_type )->cap->read ) ) {
			return new WP_Error(
				'rest_cannot_view',
				__( 'Sorry, you are not allowed to view this pattern.' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return true;
	}

	/**
	 * Checks if the pattern can be edited.
	 *
	 * A pattern from a file has no author, so editing it takes the same
	 * capability as editing someone else's synced pattern.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return true|WP_Error True if it can be edited, WP_Error object otherwise.
	 */
	public function update_item_permissions_check( $request ) {
		$cap  = get_post_type_object( $this->post_type )->cap;
		$copy = wp_get_synced_pattern_copy( $request['id'] );

		if (
			! current_user_can( $cap->edit_others_posts ) ||
			! current_user_can( $cap->publish_posts ) ||
			( $copy && ! current_user_can( 'edit_post', $copy->ID ) )
		) {
			return new WP_Error(
				'rest_cannot_edit',
				__( 'Sorry, you are not allowed to edit this pattern.' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return $this->check_assign_terms_permission( $request ) ? true : new WP_Error(
			'rest_cannot_assign_term',
			__( 'Sorry, you are not allowed to assign the provided terms.' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Retrieves the pattern.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function get_item( $request ) {
		$post = $this->get_pattern( $request['id'], 'theme' === $request['source'] );

		return is_wp_error( $post ) ? $post : $this->prepare_item_for_response( $post, $request );
	}

	/**
	 * Saves changes to the pattern, or goes back to the file.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function update_item( $request ) {
		$slug = $request['id'];
		$post = $this->get_pattern( $slug );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( 'theme' === $request['source'] && WP_Block_Patterns_Registry::get_instance()->is_registered( $slug ) ) {
			if ( $post->ID && ! wp_trash_post( $post->ID ) ) {
				return new WP_Error( 'rest_cannot_delete', __( 'The pattern cannot be reset.' ), array( 'status' => 500 ) );
			}
			$request->set_param( 'context', 'edit' );
			return $this->prepare_item_for_response( wp_get_synced_pattern( $slug ), $request );
		}

		if ( 'custom' === $request['source'] && ! $post->ID ) {
			$trashed = wp_get_synced_pattern_copy( $slug, 'trash' );
			if ( $trashed && wp_untrash_post( $trashed->ID ) ) {
				$post = $this->get_pattern( $slug );
			} elseif ( ! isset( $request['content'] ) ) {
				return new WP_Error( 'rest_no_changes', __( 'The changes to this pattern are no longer in the trash.' ), array( 'status' => 404 ) );
			}
		}

		if ( isset( $request['update_version'] ) ) {
			$update = wp_get_synced_pattern_update( $post->ID ? $post : null );
			if ( ! $update ) {
				unset( $request['update_version'] );
			} elseif ( $update['version'] !== $request['update_version'] ) {
				return new WP_Error( 'rest_pattern_update_changed', __( 'The original of this pattern changed again. Reload the editor to review the latest version.' ), array( 'status' => 409 ) );
			}
		}

		$is_new  = ! $post->ID;
		$post_id = $is_new ? wp_save_synced_pattern_copy( $slug ) : $post->ID;
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// A copy only counts while it is published.
		unset( $request['status'], $request['password'], $request['date'], $request['date_gmt'] );
		$request->set_param( 'id', $post_id );

		$response = parent::update_item( $request );
		if ( $is_new && is_wp_error( $response ) ) {
			wp_delete_post( $post_id, true );
		}

		return $response;
	}

	/**
	 * Prepares the changes to a copy.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return stdClass|WP_Error Post object, or WP_Error object on failure.
	 */
	protected function prepare_item_for_database( $request ) {
		$prepared = parent::prepare_item_for_database( $request );

		if ( ! is_wp_error( $prepared ) && isset( $request['update_version'] ) ) {
			// Saved together with the content, so that the revision has both.
			$prepared->meta_input = array(
				'_wp_pattern_base' => wp_get_synced_pattern_file( get_post_meta( $prepared->ID, '_wp_pattern_slug', true ) ),
			);
		}

		return $prepared;
	}

	/**
	 * Passes requests for revisions and autosaves on to the copy.
	 *
	 * A pattern that was never edited has no history. Its autosaves stay in the browser.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function get_history( $request ) {
		$post = $this->get_pattern( $request['id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( ! $post->ID ) {
			return 'GET' === $request->get_method()
				? rest_ensure_response( array() )
				: new WP_Error( 'rest_no_history', __( 'The pattern has not been edited yet.' ), array( 'status' => 400 ) );
		}

		$history = new WP_REST_Request( $request->get_method(), sprintf( '/%s/%s/%d/%s', $this->namespace, $this->rest_base, $post->ID, $request['history'] ) );
		$history->set_query_params( $request->get_query_params() );
		$history->set_headers( $request->get_headers() );
		$history->set_body( $request->get_body() );
		$history->set_body_params( $request->get_body_params() );

		return rest_do_request( $history );
	}

	/**
	 * Prepares the pattern for the response.
	 *
	 * @param WP_Post         $item    The pattern, from `wp_get_synced_pattern()`.
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response Response object.
	 */
	public function prepare_item_for_response( $item, $request ) {
		$response = parent::prepare_item_for_response( $item, $request );
		$slug     = $item->ID ? get_post_meta( $item->ID, '_wp_pattern_slug', true ) : $item->post_name;
		$data     = $response->get_data();

		if ( ! $item->ID && isset( $data['content']['raw'] ) ) {
			// Resolve pattern blocks, as the other endpoints do.
			$data['content']['raw'] = serialize_blocks( resolve_pattern_blocks( parse_blocks( $data['content']['raw'] ) ) );
		}

		if ( ! $item->ID ) {
			// A file has no dates.
			$data = array_merge( $data, array_fill_keys( array_intersect( array( 'date', 'date_gmt', 'modified', 'modified_gmt' ), array_keys( $data ) ), null ) );
		}

		$fields = array(
			'id'             => $slug,
			'wp_id'          => $item->ID,
			'source'         => $item->ID ? 'custom' : 'theme',
			'has_theme_file' => WP_Block_Patterns_Registry::get_instance()->is_registered( $slug ),
		);
		if ( 'edit' === $request['context'] ) {
			$fields['update'] = $item->ID ? wp_get_synced_pattern_update( $item ) : null;
		}
		foreach ( $fields as $field => $value ) {
			if ( rest_is_field_included( $field, $this->get_fields_for_response( $request ) ) ) {
				$data[ $field ] = $value;
			}
		}
		$response->set_data( $data );

		// The editor reads what the user may do from the `self` link.
		$response->remove_link( 'self' );
		$response->add_link( 'self', rest_url( sprintf( '%s/%s/%s', $this->namespace, $this->rest_base, $slug ) ) );
		if ( ! $item->ID ) {
			$response->remove_link( 'version-history' );
			$response->remove_link( 'predecessor-version' );
		}

		return $response;
	}

	/**
	 * Retrieves the pattern's schema, conforming to JSON Schema.
	 *
	 * @return array Item schema data.
	 */
	public function get_item_schema() {
		if ( $this->schema ) {
			return $this->add_additional_fields_schema( $this->schema );
		}

		$schema                     = parent::get_item_schema();
		$schema['properties']['id'] = array(
			'description' => __( 'The pattern slug.' ),
			'type'        => 'string',
			'context'     => array( 'view', 'edit', 'embed' ),
			'readonly'    => true,
		);

		$schema['properties']['wp_id']          = array(
			'description' => __( 'ID of the post that stores the changes, or 0 if there are none.' ),
			'type'        => 'integer',
			'context'     => array( 'view', 'edit', 'embed' ),
			'readonly'    => true,
		);
		$schema['properties']['source']         = array(
			'description' => __( 'Where the content comes from: `theme` for the file, `custom` for saved changes.' ),
			'type'        => 'string',
			'context'     => array( 'view', 'edit', 'embed' ),
			'readonly'    => true,
		);
		$schema['properties']['has_theme_file'] = array(
			'description' => __( 'Whether a theme or a plugin provides the pattern.' ),
			'type'        => 'boolean',
			'context'     => array( 'view', 'edit', 'embed' ),
			'readonly'    => true,
		);

		$schema['properties']['update'] = array(
			'description' => __( 'How the file changed since the site made its own changes, or null.' ),
			'type'        => array( 'object', 'null' ),
			'context'     => array( 'edit' ),
			'readonly'    => true,
			'properties'  => array(
				'version'  => array(
					'description' => __( 'Identifies the update.' ),
					'type'        => 'string',
				),
				'previous' => array(
					'description' => __( 'What the file had before.' ),
					'type'        => 'string',
				),
				'content'  => array(
					'description' => __( 'What the file has now.' ),
					'type'        => 'string',
				),
			),
		);

		$this->schema = $schema;

		return $this->add_additional_fields_schema( $this->schema );
	}

	/**
	 * Retrieves the pattern, or an error if there is none.
	 *
	 * @param string $slug      Pattern slug.
	 * @param bool   $from_file Optional. Whether to ignore saved changes. Default false.
	 * @return WP_Post|WP_Error The pattern, or an error.
	 */
	private function get_pattern( $slug, $from_file = false ) {
		$post = wp_get_synced_pattern( $slug, $from_file );

		return $post ? $post : new WP_Error(
			'rest_pattern_not_found',
			__( 'The pattern is not available.' ),
			array( 'status' => 404 )
		);
	}
}
