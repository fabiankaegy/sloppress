<?php
/**
 * Loads the CSS of the theme.
 *
 * @package WordPress
 */

add_action(
	'after_setup_theme',
	static function () {
		// All CSS of WordPress moves into layers. Files such as `blocks/core/image.css` load with their block.
		add_theme_support( 'css-layers', array( 'block_styles' => 'assets/css/blocks' ) );
	}
);

// For the site and for the editor. The file says itself what belongs to which layer.
add_action(
	'enqueue_block_assets',
	static function () {
		wp_enqueue_style( 'layers-demo', get_template_directory_uri() . '/assets/css/frontend.css', array(), wp_get_theme()->get( 'Version' ) );
	}
);
