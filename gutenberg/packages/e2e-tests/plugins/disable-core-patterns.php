<?php
/**
 * Plugin Name: Gutenberg Test Disable Core Patterns
 * Plugin URI: https://github.com/WordPress/gutenberg
 * Author: Gutenberg Team
 *
 * @package gutenberg-test-disable-core-patterns
 */

add_action(
	'after_setup_theme',
	static function () {
		remove_theme_support( 'core-block-patterns' );
	},
	20
);

// The theme of the tests names patterns that WordPress.org has.
add_filter( 'should_load_remote_block_patterns', '__return_false' );
