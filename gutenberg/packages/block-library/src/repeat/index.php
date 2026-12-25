<?php
/**
 * Server-side rendering of the `core/repeat` block.
 *
 * @package WordPress
 */

/**
 * Renders the `core/repeat` block on the server: the inner blocks once for each item of a list.
 *
 * The list comes from the source that the attribute `items` is bound to. The source `core/item`
 * gives the inner blocks the parts of the item.
 *
 * @since 7.3.0
 *
 * @param array    $attributes Block attributes.
 * @param string   $content    Block default content.
 * @param WP_Block $block      Block instance.
 *
 * @return string Returns the list, or nothing when it has no items.
 */
function render_block_core_repeat( $attributes, $content, $block ) {
	$fields = _wp_get_item_fields( $attributes['metadata']['bindings']['items'] ?? array(), $block );
	$items  = $attributes['items'] ?? null;
	if ( ! $fields || ! $items || ! is_array( $items ) ) {
		return '';
	}
	if ( ! empty( $attributes['maxItems'] ) ) {
		$items = array_slice( $items, 0, (int) $attributes['maxItems'] );
	}

	// No block has this name, so the inner instances have no block supports.
	$block_instance = array( 'blockName' => 'core/null' ) + $block->parsed_block;

	$content = '';
	foreach ( $items as $item ) {
		$filter_block_context = static function ( $context ) use ( $item, $fields ) {
			$context['repeat/item'] = array(
				'value'  => $item,
				'fields' => $fields,
			);
			return $context;
		};

		// Use an early priority so that other 'render_block_context' filters have access to the item.
		add_filter( 'render_block_context', $filter_block_context, 1 );
		$content .= '<li class="wp-block-repeat__item">' . ( new WP_Block( $block_instance ) )->render( array( 'dynamic' => false ) ) . '</li>';
		remove_filter( 'render_block_context', $filter_block_context, 1 );
	}

	$has_link_color     = isset( $attributes['style']['elements']['link']['color']['text'] );
	$wrapper_attributes = get_block_wrapper_attributes( array( 'class' => $has_link_color ? 'has-link-color' : '' ) );

	return sprintf( '<ul %s>%s</ul>', $wrapper_attributes, $content );
}

/**
 * Registers the `core/repeat` block on the server.
 *
 * @since 7.3.0
 */
function register_block_core_repeat() {
	register_block_type_from_metadata(
		__DIR__ . '/repeat',
		array(
			'render_callback'   => 'render_block_core_repeat',
			'skip_inner_blocks' => true,
		)
	);
}
add_action( 'init', 'register_block_core_repeat' );
