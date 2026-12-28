<?php
/**
 * Keeps the fields of a post in its revisions, autosaves and previews.
 *
 * The fields are registered meta with a label, see wp_get_post_meta_field(). Core has
 * revisions for meta with `revisions_enabled`, and this builds on the same functions.
 *
 * A revision from before a key was a field has no value for it. That is not the same as
 * an empty value, so each revision lists the keys that it has in `_wp_revision_fields`.
 *
 * @package WordPress
 */

/**
 * Returns the registered meta of a post type that is a field.
 *
 * @param string $post_type The post type.
 * @return array[] The arguments that the meta was registered with, by meta key.
 */
function _wp_get_post_field_meta( $post_type ) {
	if ( ! post_type_supports( $post_type, 'custom-fields' ) ) {
		return array();
	}

	return array_filter(
		get_registered_meta_keys( 'post', $post_type ) + get_registered_meta_keys( 'post' ),
		static fn( $args, $key ) => null !== wp_get_post_meta_field( $key, $args ),
		ARRAY_FILTER_USE_BOTH
	);
}

/**
 * Adds the fields of a post type to the meta that its revisions keep.
 *
 * @access private
 *
 * @param string[] $keys      The meta keys.
 * @param string   $post_type The post type.
 * @return string[] The meta keys with the fields.
 */
function _wp_add_fields_to_revisions( $keys, $post_type ) {
	return array_values( array_unique( array_merge( (array) $keys, array_keys( _wp_get_post_field_meta( $post_type ) ) ) ) );
}

/**
 * Returns the fields of a post type that its revisions keep.
 *
 * A plugin takes one out with the filter `wp_post_revision_meta_keys`.
 *
 * @access private
 *
 * @param string $post_type The post type.
 * @return array[] The arguments that the meta was registered with, by meta key.
 */
function _wp_get_revisioned_fields( $post_type ) {
	// The filter can return anything, so ignore what is not a meta key.
	$keys = array_filter( (array) wp_post_revision_meta_keys( $post_type ), 'is_string' );

	return array_intersect_key( _wp_get_post_field_meta( $post_type ), array_flip( $keys ) );
}

/**
 * Notes which fields a new revision has.
 *
 * @access private
 *
 * @param int $revision_id The revision.
 * @param int $post_id     The post.
 */
function _wp_note_fields_of_revision( $revision_id, $post_id = 0 ) {
	$post_id = $post_id ? $post_id : wp_is_post_revision( $revision_id );
	$keys    = array_keys( _wp_get_revisioned_fields( get_post_type( $post_id ) ) );
	if ( $keys ) {
		update_metadata( 'post', $revision_id, '_wp_revision_fields', wp_slash( $keys ) );
	}
}

/**
 * Returns the fields that a revision has no value for, because it is older than they are.
 *
 * @access private
 *
 * @param int    $revision_id The revision.
 * @param string $post_type   The type of its post.
 * @return string[] The meta keys.
 */
function _wp_get_fields_missing_in_revision( $revision_id, $post_type ) {
	$missing = array();
	$known   = (array) get_metadata_raw( 'post', $revision_id, '_wp_revision_fields', true );
	foreach ( _wp_get_revisioned_fields( $post_type ) as $key => $args ) {
		// Revisions always had the meta that a plugin wanted in them.
		if ( ! $args['revisions_enabled'] && ! in_array( $key, $known, true ) && ! metadata_exists( 'post', $revision_id, $key ) ) {
			$missing[] = $key;
		}
	}
	return $missing;
}

/**
 * Returns the fields that keep their value when someone restores a revision.
 *
 * @access private
 *
 * @param int $post_id     The post.
 * @param int $revision_id The revision.
 * @return string[] The meta keys.
 */
function _wp_get_fields_to_keep( $post_id, $revision_id ) {
	$post_type = get_post_type( $post_id );
	$keep      = _wp_get_fields_missing_in_revision( $revision_id, $post_type );
	if ( get_current_user_id() ) {
		foreach ( array_keys( _wp_get_revisioned_fields( $post_type ) ) as $key ) {
			if ( ! current_user_can( 'edit_post_meta', $post_id, $key ) ) {
				$keep[] = $key;
			}
		}
	}
	return $keep;
}

/**
 * Returns the name that a registered meta key has in the REST API.
 *
 * @access private
 *
 * @param string $key  The meta key.
 * @param array  $args The arguments the meta was registered with.
 * @return string The name.
 */
function _wp_get_rest_name_of_meta( $key, $args ) {
	return ! empty( $args['show_in_rest']['name'] ) ? $args['show_in_rest']['name'] : $key;
}

/**
 * Returns the changes of an autosave request to the fields of a post.
 *
 * The editor sends all fields. This leaves out what is the same, what the user cannot
 * edit, and what the schema does not allow, such as half of an email address.
 *
 * @access private
 *
 * @param WP_Post $post The post.
 * @param array   $meta The `meta` of the request.
 * @return array The changed values, by their name in the REST API. `null` resets a field.
 */
function _wp_get_autosaved_fields( $post, $meta ) {
	$fields = _wp_get_revisioned_fields( $post->post_type );
	if ( ! $fields || ! $meta ) {
		return array();
	}

	$rest_fields = new WP_REST_Post_Meta_Fields( $post->post_type );
	$schemas     = $rest_fields->get_field_schema()['properties'];
	$request     = new WP_REST_Request();
	$request->set_param( 'context', 'edit' );
	$saved = $rest_fields->get_value( $post->ID, $request );

	$changes = array();
	foreach ( $fields as $key => $args ) {
		$name = _wp_get_rest_name_of_meta( $key, $args );
		if (
			! array_key_exists( $name, $meta )
			|| ! isset( $schemas[ $name ] )
			|| ( array_key_exists( $name, $saved ) && rest_are_values_equal( $saved[ $name ], $meta[ $name ] ) )
			|| ! current_user_can( 'edit_post_meta', $post->ID, $key )
		) {
			continue;
		}

		$value = $meta[ $name ];
		if ( null !== $value ) {
			if ( is_wp_error( rest_validate_value_from_schema( $value, $schemas[ $name ], $name ) ) ) {
				continue;
			}
			$value = rest_sanitize_value_from_schema( $value, $schemas[ $name ], $name );
			if ( is_wp_error( $value ) ) {
				continue;
			}
		}
		$changes[ $name ] = $value;
	}
	return $changes;
}

/**
 * Stores the fields of a post in its autosave, with the changes that are not saved yet.
 *
 * @access private
 *
 * @param int     $autosave_id The autosave.
 * @param WP_Post $post        The post.
 * @param array   $changes     The changed values, by their name in the REST API.
 */
function _wp_save_fields_in_autosave( $autosave_id, $post, $changes ) {
	foreach ( _wp_get_revisioned_fields( $post->post_type ) as $key => $args ) {
		$name = _wp_get_rest_name_of_meta( $key, $args );
		delete_metadata( 'post', $autosave_id, $key );
		if ( ! array_key_exists( $name, $changes ) ) {
			_wp_copy_post_meta( $post->ID, $autosave_id, $key );
			continue;
		}
		$values = $args['single'] ? array( $changes[ $name ] ) : (array) $changes[ $name ];
		foreach ( null === $changes[ $name ] ? array() : $values as $value ) {
			// An autosave is a post of another type, so it does not have the callback of this one.
			add_metadata( 'post', $autosave_id, $key, wp_slash( sanitize_meta( $key, $value, 'post', $post->post_type ) ) );
		}
	}
	_wp_note_fields_of_revision( $autosave_id, $post->ID );
}

/**
 * Adds the fields to the comparison of two revisions.
 *
 * @access private
 *
 * @param array[]       $entries      The fields to show, each with an `id`, a `name` and a `diff`.
 * @param WP_Post|false $compare_from The older revision.
 * @param WP_Post       $compare_to   The newer revision, or the post.
 * @return array[] The fields to show.
 */
function _wp_add_fields_to_revision_diff( $entries, $compare_from, $compare_to ) {
	$post_id   = $compare_to->post_parent && 'revision' === $compare_to->post_type ? $compare_to->post_parent : $compare_to->ID;
	$post_type = get_post_type( $post_id );
	$get_text  = static function ( $revision, $key, $args ) {
		$values = get_metadata_raw( 'post', $revision->ID, $key ) ?? array();
		return implode(
			"\n",
			array_map(
				static fn( $value ) => is_scalar( $value ) && 'boolean' !== $args['type']
					? (string) $value
					: wp_json_encode( 'boolean' === $args['type'] ? (bool) $value : $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
				$values
			)
		);
	};
	foreach ( _wp_get_revisioned_fields( $post_type ) as $key => $args ) {
		foreach ( array_filter( array( $compare_from, $compare_to ) ) as $revision ) {
			if ( 'revision' === $revision->post_type && in_array( $key, _wp_get_fields_missing_in_revision( $revision->ID, $post_type ), true ) ) {
				continue 2;
			}
		}
		if ( empty( $args['show_in_rest'] ) && ! current_user_can( 'edit_post_meta', $post_id, $key ) ) {
			continue;
		}
		$diff = wp_text_diff(
			$compare_from ? $get_text( $compare_from, $key, $args ) : '',
			$get_text( $compare_to, $key, $args ),
			array(
				'show_split_view' => true,
				'title_left'      => __( 'Removed' ),
				'title_right'     => __( 'Added' ),
			)
		);
		if ( $diff ) {
			$entries[] = array(
				'id'   => $key,
				'name' => $args['label'],
				'diff' => $diff,
			);
		}
	}
	return $entries;
}

/**
 * Adds the link that restores a revision to the REST API, when a request asks for `_links`.
 *
 * The editor follows it for a post with meta boxes, because plugins restore the values of
 * these on the action `wp_restore_post_revision`.
 *
 * @access private
 *
 * @param WP_REST_Response $response The revision.
 * @param WP_Post          $revision The revision.
 * @param WP_REST_Request  $request  The request.
 * @return WP_REST_Response The revision with the link, for users who can edit the post.
 */
function _wp_add_restore_link_to_revision( $response, $revision, $request ) {
	$is_requested = in_array( '_links', wp_parse_list( $request['_fields'] ?? '' ), true );
	if ( $is_requested && 'edit' === $request['context'] && current_user_can( 'edit_post', $revision->post_parent ) ) {
		$url = add_query_arg(
			array(
				'revision' => $revision->ID,
				'action'   => 'restore',
				'_wpnonce' => wp_create_nonce( "restore-post_$revision->ID" ),
			),
			admin_url( 'revision.php' )
		);
		$response->add_link( 'https://api.w.org/action-restore', $url );
	}
	return $response;
}

/**
 * Tells the editor that it opens after a revision was restored, so that it shows the post and not the revision in the URL.
 *
 * The URL has a message for that, but the admin removes it before the editor starts.
 *
 * @access private
 *
 * @param array $settings The settings of the editor.
 * @return array The settings.
 */
function _wp_add_restored_revision_setting( $settings ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- It only shows a message.
	if ( isset( $_GET['revision'] ) && '5' === ( $_GET['message'] ?? '' ) ) {
		$settings['isRevisionRestored'] = true;
	}
	return $settings;
}

add_filter( 'wp_post_revision_meta_keys', '_wp_add_fields_to_revisions', 5, 2 );
add_action( '_wp_put_post_revision', '_wp_note_fields_of_revision', 10, 2 );
add_filter( 'wp_get_revision_ui_diff', '_wp_add_fields_to_revision_diff', 10, 3 );
add_filter( 'rest_prepare_revision', '_wp_add_restore_link_to_revision', 10, 3 );
add_filter( 'block_editor_settings_all', '_wp_add_restored_revision_setting' );
