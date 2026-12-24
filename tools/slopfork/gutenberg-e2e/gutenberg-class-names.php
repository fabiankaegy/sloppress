<?php
/**
 * Plugin Name: Gutenberg class names
 * Description: Gutenberg's test plugins use class names that only the Gutenberg plugin has. In core, they have no suffix.
 */

spl_autoload_register(
	static function ( $name ) {
		if ( str_ends_with( $name, '_Gutenberg' ) && class_exists( substr( $name, 0, -10 ) ) ) {
			class_alias( substr( $name, 0, -10 ), $name );
		}
	}
);
