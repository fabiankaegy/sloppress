<?php
/**
 * Turns the layers off again, and loads the CSS as one file.
 *
 * @package WordPress
 */

add_action( 'after_setup_theme', static fn() => remove_theme_support( 'css-layers' ), 20 );

add_action(
	'enqueue_block_assets',
	static function () {
		wp_dequeue_style( 'layers-demo' );
		wp_enqueue_style( 'layers-demo-before', get_stylesheet_directory_uri() . '/frontend.css', array(), wp_get_theme()->get( 'Version' ) );
	},
	20
);
