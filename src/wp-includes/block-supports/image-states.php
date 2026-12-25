<?php
/**
 * Other crops of an image for other sizes.
 *
 * An Image, Featured Image or Cover block has a focal point in its styles for a size, next to
 * the aspect ratio, which was there before:
 *
 *     "style": { "@mobile": {
 *         "dimensions": { "aspectRatio": "3/4", "objectFit": "cover" },
 *         "focalPoint": { "x": 0.2, "y": 0.5 }
 *     } }
 *
 * This works for a screen size and for the space of a block, because it is only CSS. The page
 * still loads one file.
 *
 * The editor does the same in `packages/editor/src/hooks/image-in-states.tsx`.
 *
 * @package WordPress
 */

/**
 * Adds the focal points for other sizes to a block with an image.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $block_content Rendered block.
 * @param array  $block         The block.
 * @return string The block.
 */
function _wp_render_image_states( $block_content, $block ) {
	$style = $block['attrs']['style'] ?? null;
	if ( ! is_array( $style ) || ! preg_grep( '/^@/', array_keys( $style ) ) ) {
		return $block_content;
	}

	$positions = array();
	foreach ( WP_Theme_JSON::get_viewport_media_queries( wp_get_global_settings( array( 'viewport' ) ) ) as $size => $query ) {
		$point = $style[ $size ]['focalPoint'] ?? null;
		if ( is_array( $point ) && is_numeric( $point['x'] ?? null ) && is_numeric( $point['y'] ?? null ) ) {
			$positions[ $query ] = sprintf( '%d%% %d%%', round( 100 * min( 1, max( 0, $point['x'] ) ) ), round( 100 * min( 1, max( 0, $point['y'] ) ) ) );
		}
	}
	if ( ! $positions ) {
		return $block_content;
	}

	$processor = new WP_HTML_Tag_Processor( $block_content );
	$target    = array( 'tag_name' => 'IMG' ) + ( 'core/cover' === $block['blockName'] ? array( 'class_name' => 'wp-block-cover__image-background' ) : array() );
	// A cover can have a video or a fixed background instead of an image.
	if ( ! $processor->next_tag( $target ) ) {
		return $block_content;
	}

	$class_name = 'wp-crop-' . substr( md5( wp_json_encode( $positions ) ), 0, 8 );
	$processor->add_class( $class_name );
	$rules = array();
	foreach ( $positions as $query => $position ) {
		$rules[] = array(
			'selector'     => ".{$class_name}",
			'declarations' => array( 'object-position' => "{$position} !important" ),
			'rules_group'  => $query,
		);
	}
	wp_style_engine_get_stylesheet_from_css_rules(
		$rules,
		array(
			'context'  => 'block-supports',
			'prettify' => false,
		)
	);
	return $processor->get_updated_html();
}
add_filter( 'render_block_core/image', '_wp_render_image_states', 10, 2 );
add_filter( 'render_block_core/cover', '_wp_render_image_states', 10, 2 );
add_filter( 'render_block_core/post-featured-image', '_wp_render_image_states', 10, 2 );
