<?php
/**
 * Post Meta source for the block bindings.
 *
 * @since 6.5.0
 * @package WordPress
 * @subpackage Block Bindings
 */

/**
 * Gets value for Post Meta source.
 *
 * @since 6.5.0
 * @access private
 *
 * @param array    $source_args    Array containing source arguments used to look up the override value.
 *                                 Example: array( "key" => "foo" ).
 * @param WP_Block $block_instance The block instance.
 * @return mixed The value computed for the source.
 */
function _block_bindings_post_meta_get_value( array $source_args, $block_instance ) {
	if ( empty( $source_args['key'] ) ) {
		return null;
	}

	if ( empty( $block_instance->context['postId'] ) ) {
		return null;
	}
	$post_id = $block_instance->context['postId'];

	// If a post isn't public, we need to prevent unauthorized users from accessing the post meta.
	$post = get_post( $post_id );
	if ( ( ! is_post_publicly_viewable( $post ) && ! current_user_can( 'read_post', $post_id ) ) || post_password_required( $post ) ) {
		return null;
	}

	// Check if the meta field is protected.
	if ( is_protected_meta( $source_args['key'], 'post' ) ) {
		return null;
	}

	// Check if the meta field is registered to be shown in REST.
	$meta_keys = get_registered_meta_keys( 'post', $block_instance->context['postType'] );
	// Add fields registered for all subtypes.
	$meta_keys = array_merge( $meta_keys, get_registered_meta_keys( 'post', '' ) );
	if ( empty( $meta_keys[ $source_args['key'] ]['show_in_rest'] ) ) {
		return null;
	}

	return get_post_meta( $post_id, $source_args['key'], true );
}

/**
 * Gets the fields of the Post Meta source: the registered meta that is public.
 *
 * @since 7.3.0
 * @access private
 *
 * @return array[] The fields.
 */
function _block_bindings_post_meta_get_fields(): array {
	$fields = array();

	foreach ( array_merge( array( '' ), array_values( get_post_types() ) ) as $post_type ) {
		foreach ( get_registered_meta_keys( 'post', $post_type ) as $key => $meta ) {
			if ( empty( $meta['show_in_rest'] ) || 'object' === $meta['type'] || 'footnotes' === $key || is_protected_meta( $key, 'post' ) ) {
				continue;
			}

			$format   = $meta['show_in_rest']['schema']['format'] ?? '';
			$fields[] = array(
				'label'      => '' === $meta['label'] ? $key : $meta['label'],
				'args'       => array( 'key' => $key ),
				'type'       => array(
					'date'      => 'date',
					'date-time' => 'date',
					'uri'       => 'url',
				)[ $format ] ?? 'string',
				'post_types' => '' === $post_type ? null : array( $post_type ),
			);
		}
	}

	return $fields;
}

/**
 * Registers Post Meta source in the block bindings registry.
 *
 * @since 6.5.0
 * @access private
 */
function _register_block_bindings_post_meta_source() {
	register_block_bindings_source(
		'core/post-meta',
		array(
			'label'              => _x( 'Post Meta', 'block bindings source' ),
			'get_value_callback' => '_block_bindings_post_meta_get_value',
			'uses_context'       => array( 'postId', 'postType' ),
			'fields'             => '_block_bindings_post_meta_get_fields',
		)
	);
}

add_action( 'init', '_register_block_bindings_post_meta_source' );
