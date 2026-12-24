<?php
/**
 * Item source for the block bindings: a part of the current item of a list.
 *
 * A source has a list when one of its fields has the type `list`. The block "List of Items" shows its
 * inner blocks once for each item, and those get the parts of the item from this source:
 *
 *     {"source":"core/item","args":{"property":"name"}}
 *
 * Without a `property`, it is the item itself. `selectItemPart()` in the editor does the same.
 *
 * @since 7.3.0
 * @package WordPress
 * @subpackage Block Bindings
 */

/**
 * Gets a part of the current item.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array    $source_args    The `property` to get.
 * @param WP_Block $block_instance The block instance.
 * @return mixed The value, or null outside of a list and for a part that the list does not have.
 */
function _block_bindings_item_get_value( array $source_args, $block_instance ) {
	$item = $block_instance->context['repeat/item'] ?? null;
	foreach ( $item['fields'] ?? array() as $field ) {
		if ( ( $field['args']['property'] ?? '' ) === ( $source_args['property'] ?? '' ) ) {
			// Nothing to show is empty. The saved text could be the one of another item.
			return _wp_get_item_part( $item['value'], $field ) ?? '';
		}
	}
	return null;
}

/**
 * Finds the parts that the items of a list have.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array    $binding The binding of the list: its `source` and `args`.
 * @param WP_Block $block   The block that shows the list.
 * @return array[]|null The parts, as fields. Null when the binding is not a list.
 */
function _wp_get_item_fields( array $binding, WP_Block $block ): ?array {
	$source = get_block_bindings_source( $binding['source'] ?? '' );
	$args   = $binding['args'] ?? array();
	foreach ( $source ? $block->get_block_bindings_source_fields( $source ) ?? array() : array() as $field ) {
		if (
			'list' === $field['type'] &&
			count( $args ) === count( $field['args'] ) &&
			array_all( $field['args'], static fn( $value, $name ) => ( $args[ $name ] ?? null ) === $value ) &&
			// Two post types can have different lists with the same name.
			( empty( $field['post_types'] ) || empty( $block->context['postType'] ) || in_array( $block->context['postType'], $field['post_types'], true ) )
		) {
			return $field['items'] ?? array();
		}
	}
	return null;
}

/**
 * Gets a part of an item.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed $item  The item: an array, or a single value.
 * @param array $field The part, from the `items` of the field with the list.
 * @return mixed HTML, a list of it, or null when there is nothing to show.
 */
function _wp_get_item_part( $item, array $field ) {
	$value = _wp_get_stored_item_part( $item, $field, $detail );
	if ( null === $detail ) {
		return 'url' === $field['type'] && is_string( $value ) ? esc_url( $value ) : $value;
	}

	$entity = $field['entity'] ?? array(
		'kind' => '',
		'name' => '',
	);
	$get    = static function ( $id ) use ( $field, $entity, $detail ) {
		$control = array( 'control' => 'relation' ) + $entity;
		if ( 'attachment' === $entity['name'] ) {
			$control['control'] = is_scalar( $id ) && wp_attachment_is_image( (int) $id ) ? 'image' : 'file';
		}
		return _wp_get_meta_detail( $id, $field, $control, $detail );
	};
	return is_array( $value ) ? array_values( array_filter( array_map( $get, $value ), 'is_string' ) ) : $get( $value );
}

/**
 * Gets what an item stores for a part, such as the ID of an image for its address.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed       $item   The item.
 * @param array       $field  The part.
 * @param string|null $detail Returns what to get for that value, such as `url`. Null when it is the value to show.
 * @return mixed The value, or null when the item does not have it.
 */
function _wp_get_stored_item_part( $item, array $field, ?string &$detail = null ) {
	$detail   = null;
	$property = $field['args']['property'] ?? '';
	// A source can give the parts by their name.
	if ( is_array( $item ) && array_key_exists( $property, $item ) ) {
		return $item[ $property ];
	}
	$path = '' === $property ? array() : explode( '.', $property );
	if ( isset( $field['entity'] ) || isset( $field['elements'] ) ) {
		$detail = (string) array_pop( $path );
	}
	foreach ( $path as $name ) {
		$item = is_array( $item ) ? ( $item[ $name ] ?? null ) : null;
	}
	return $item;
}

/**
 * Gets the parts of the current item, or of the items of all lists when there is none.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Block|null $block Optional. The block that shows a part. Default null.
 * @return array[] The fields.
 */
function _block_bindings_item_get_fields( $block = null ): array {
	if ( isset( $block->context['repeat/item'] ) ) {
		return $block->context['repeat/item']['fields'];
	}

	$fields = array();
	foreach ( get_all_registered_block_bindings_sources() as $source ) {
		if ( 'core/item' === $source->name ) {
			continue;
		}
		foreach ( $source->get_fields() ?? array() as $list ) {
			foreach ( 'list' === $list['type'] ? $list['items'] ?? array() : array() as $field ) {
				/* translators: 1: The label of a list, such as "Speakers". 2: The label of a part of an item, such as "Name". */
				$field['label']      = sprintf( __( '%1$s: %2$s' ), $list['label'], $field['label'] );
				$field['post_types'] = $list['post_types'];
				$fields[]            = $field;
			}
		}
	}
	return $fields;
}

/**
 * Registers the Item source in the block bindings registry.
 *
 * @since 7.3.0
 * @access private
 */
function _register_block_bindings_item_source() {
	register_block_bindings_source(
		'core/item',
		array(
			'label'              => _x( 'Item', 'block bindings source' ),
			'get_value_callback' => '_block_bindings_item_get_value',
			'uses_context'       => array( 'repeat/item' ),
			'fields'             => '_block_bindings_item_get_fields',
		)
	);
}

add_action( 'init', '_register_block_bindings_item_source' );
