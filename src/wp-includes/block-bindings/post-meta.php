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
 * @param string   $attribute_name Optional. The attribute that gets the value. Default empty.
 * @return mixed The value computed for the source.
 */
function _block_bindings_post_meta_get_value( array $source_args, $block_instance, string $attribute_name = '' ) {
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

	if ( ! empty( $source_args['property'] ) && is_string( $source_args['property'] ) ) {
		$args  = $meta_keys[ $source_args['key'] ];
		$value = get_post_meta( $post_id, $source_args['key'], ! empty( $args['single'] ) );
		// Nothing to show is empty, like a text that nobody entered, and not the placeholder in the template.
		return _wp_get_meta_part( $value, _wp_get_shown_meta_field( $source_args['key'], $args ), $source_args['property'] ) ?? '';
	}

	// A list can be in several rows.
	$is_list = empty( $meta_keys[ $source_args['key'] ]['single'] ) && 'array' === ( $block_instance->block_type->attributes[ $attribute_name ]['type'] ?? '' );
	return get_post_meta( $post_id, $source_args['key'], ! $is_list );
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
			// A list of numbers, for example, has no control.
			$field = _wp_get_shown_meta_field( $key, $meta ) ?? ( 'object' === $meta['type'] ? null : array( 'label' => '' === $meta['label'] ? $key : $meta['label'] ) );
			if ( ! $field || empty( $meta['show_in_rest'] ) || 'footnotes' === $key || is_protected_meta( $key, 'post' ) ) {
				continue;
			}

			foreach ( _wp_get_meta_parts( $key, $field, $field['label'] ) as $part ) {
				$part['post_types'] = '' === $post_type ? null : array( $post_type );
				$fields[]           = $part;
			}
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
