<?php
/**
 * Offers registered post statuses in the editor and the posts list.
 *
 * A status names the post types that offer it with the `post_types` argument of
 * register_post_status(). A status without that argument stays hidden, because many
 * plugins register statuses that nobody should pick by hand.
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Returns the registered post statuses that a post type offers.
 *
 * @since 7.3.0
 *
 * @param string $post_type The post type.
 * @return stdClass[] The post status objects, keyed by status name.
 */
function wp_get_post_type_statuses( $post_type ) {
	return array_filter(
		get_post_stati( array( '_builtin' => false ), 'objects' ),
		static function ( $status ) use ( $post_type ) {
			// Some plugins change the global list of statuses directly, without this property.
			return in_array( $post_type, (array) ( $status->post_types ?? array() ), true );
		}
	);
}

/**
 * Adds the statuses of each post type to its status field, after "Pending Review".
 *
 * @since 7.3.0
 * @access private
 */
function _wp_add_post_type_statuses_to_status_field() {
	foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $post_type ) {
		$statuses = wp_get_post_type_statuses( $post_type );
		$fields   = array_column( wp_get_registered_entity_fields( 'postType', $post_type ), null, 'id' );
		if ( ! $statuses || empty( $fields['status']['elements'] ) ) {
			continue;
		}

		$added = array();
		foreach ( $statuses as $status ) {
			$added[] = array_filter(
				array(
					'value'       => $status->name,
					'label'       => $status->label,
					'description' => $status->description,
				)
			);
		}

		$elements = $fields['status']['elements'];
		$pending  = array_search( 'pending', array_column( $elements, 'value' ), true );
		$position = false === $pending ? count( $elements ) : $pending + 1;
		array_splice( $elements, $position, 0, $added );

		wp_update_entity_fields(
			'core',
			'postType',
			$post_type,
			array(
				array(
					'id'       => 'status',
					'elements' => $elements,
				),
			)
		);
	}
}
// After core registers its fields, and before plugins change them.
add_action( 'wp_entity_fields_api_init', '_wp_add_post_type_statuses_to_status_field', 5 );

/**
 * Offers the statuses of a post type in Quick Edit and Bulk Edit.
 *
 * Without its status in the list, Quick Edit would move a post to another one.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array<string, string> $statuses  Status labels, keyed by status name.
 * @param string                $post_type The post type.
 * @return array<string, string> The status labels with those of the post type.
 */
function _wp_add_post_type_statuses_to_quick_edit( $statuses, $post_type ) {
	return $statuses + wp_list_pluck( wp_get_post_type_statuses( $post_type ), 'label' );
}
add_filter( 'quick_edit_statuses', '_wp_add_post_type_statuses_to_quick_edit', 10, 2 );

/**
 * Shows the status of a post next to its title in the posts list.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array<string, string> $states Post state labels, keyed by state.
 * @param WP_Post               $post   The post.
 * @return array<string, string> The states with the status of the post.
 */
function _wp_add_post_type_status_to_post_states( $states, $post ) {
	$statuses = wp_get_post_type_statuses( $post->post_type );
	if ( isset( $statuses[ $post->post_status ] ) && ( $_REQUEST['post_status'] ?? '' ) !== $post->post_status ) {
		$states[ $post->post_status ] = $statuses[ $post->post_status ]->label;
	}
	return $states;
}
add_filter( 'display_post_states', '_wp_add_post_type_status_to_post_states', 10, 2 );
