<?php
/**
 * Plugin Name: Bay Blocks
 */

add_action(
	'init',
	static function () {
		wp_register_script( 'bay-blocks', plugins_url( 'editor.js', __FILE__ ), array( 'wp-block-editor', 'wp-blocks', 'wp-element', 'wp-server-side-render' ), '1', true );
		foreach ( glob( __DIR__ . '/blocks/*/block.json' ) as $file ) {
			register_block_type( $file );
		}
	}
);
