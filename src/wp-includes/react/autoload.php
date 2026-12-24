<?php
/**
 * Loads the classes of the React server renderer. They need PHP 8.4, but nothing from WordPress.
 *
 * @package WordPress
 */

spl_autoload_register(
	static function ( string $class_name ): void {
		if ( str_starts_with( $class_name, 'WordPress\\React\\' ) ) {
			$file = __DIR__ . '/src/' . strtr( substr( $class_name, 16 ), '\\', '/' ) . '.php';
			if ( is_file( $file ) ) {
				require $file;
			}
		}
	}
);

require_once __DIR__ . '/src/functions.php';
