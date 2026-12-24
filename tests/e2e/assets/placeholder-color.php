<?php
/**
 * Plugin Name: Placeholder Color
 * Description: Shows the average color of an image until it has loaded.
 */

add_filter(
	'wp_generate_attachment_metadata',
	static function ( $metadata, $attachment_id ) {
		$editor = wp_get_image_editor( get_attached_file( $attachment_id ), array( 'methods' => array( 'get_pixel_color' ) ) );
		if ( ! is_wp_error( $editor ) && ! is_wp_error( $editor->resize( 1, 1, true ) ) ) {
			$color = $editor->get_pixel_color( 0, 0 );
			// The color would stay visible behind a transparent image.
			$metadata['placeholder_color'] = 1.0 === $color['alpha'] ? sprintf( '#%02x%02x%02x', $color['red'], $color['green'], $color['blue'] ) : '';
		}
		return $metadata;
	},
	10,
	2
);

add_filter(
	'wp_get_attachment_image_attributes',
	static function ( $attributes, $attachment ) {
		$color = wp_get_attachment_metadata( $attachment->ID )['placeholder_color'] ?? '';
		if ( $color ) {
			$attributes['style'] = "background-color:$color;" . ( $attributes['style'] ?? '' );
		}
		return $attributes;
	},
	10,
	2
);
