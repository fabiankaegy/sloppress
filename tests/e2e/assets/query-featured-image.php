<?php
/**
 * Plugin Name: Featured image filter for the Query Loop
 * Description: Adds a control to the Filters panel of the Query Loop block, to only show posts that have a featured image.
 */

add_action(
	'enqueue_block_editor_assets',
	static function () {
		wp_register_script( 'query-featured-image', false, array( 'wp-block-editor', 'wp-components', 'wp-element' ), '1.0', true );
		wp_enqueue_script( 'query-featured-image' );
		wp_add_inline_script(
			'query-featured-image',
			<<<'JS'
wp.blockEditor.registerInspectorControl( 'example/featured-image', {
	blockTypes: [ 'core/query' ],
	panel: 'filters',
	label: 'Featured image',
	hasValue: ( { query } ) => !! query.hasFeaturedImage,
	reset: ( { query } ) => ( { query: { ...query, hasFeaturedImage: undefined } } ),
	edit: ( { attributes: { query }, setAttributes } ) =>
		wp.element.createElement( wp.components.ToggleControl, {
			label: 'Only posts with a featured image',
			checked: !! query.hasFeaturedImage,
			onChange: ( hasFeaturedImage ) => setAttributes( { query: { ...query, hasFeaturedImage } } ),
		} ),
} );
JS
		);
	}
);

// Filters the posts on the site.
add_filter(
	'query_loop_block_query_vars',
	static function ( $query, $block ) {
		if ( ! empty( $block->context['query']['hasFeaturedImage'] ) ) {
			$query['meta_query'][] = array( 'key' => '_thumbnail_id' );
		}
		return $query;
	},
	10,
	2
);

// Filters the preview in the editor, which gets the unknown query arguments as request parameters.
add_filter(
	'rest_post_query',
	static function ( $args, $request ) {
		if ( rest_sanitize_boolean( $request['hasFeaturedImage'] ?? false ) ) {
			$args['meta_query'][] = array( 'key' => '_thumbnail_id' );
		}
		return $args;
	},
	10,
	2
);
