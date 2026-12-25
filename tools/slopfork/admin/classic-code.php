<?php
/**
 * Finds the code of classic screens in WordPress, and compares it with the list of what is known.
 *
 *     php tools/slopfork/admin/classic-code.php           Shows what is different.
 *     php tools/slopfork/admin/classic-code.php --update  Also updates the lists. Only for a sync.
 *
 * All screens that we add are screens of the admin app. What is in `classic-code.txt` comes from
 * upstream, and gets less with every screen that nobody needs in its classic form any more. A sync
 * adds what is new upstream, so that it does not wait for us, and the output says what to convert.
 *
 * @package WordPress
 */

const CLASSIC_CODE = array(
	'admin-header.php'     => '/(require|include)(_once)?\b[^;]*\badmin-header\.php/',
	'add_settings_field()' => '/\badd_settings_field\(/',
	'WP_List_Table'        => '/\bextends\s+WP_(\w+_)?List_Table\b/',
	'.form-table'          => '/\bform-table\b/',
);

/**
 * Counts the code of classic screens in each file.
 *
 * @param string $root The folder of the repository, or of WordPress when it has no `src`.
 * @return string[] Lines such as `src/wp-admin/term.php .form-table 1`.
 */
function slopfork_find_classic_code( $root ) {
	$source = is_dir( "$root/src/wp-admin" ) ? "$root/src" : $root;
	$lines  = array();
	foreach ( array( 'wp-admin', 'wp-includes' ) as $folder ) {
		$files = new RecursiveIteratorIterator(
			new RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator( "$source/$folder", FilesystemIterator::SKIP_DOTS ),
				static function ( $file ) {
					// Generated files, and the app, which reads these forms.
					return ! in_array( $file->getFilename(), array( 'js', 'css', 'build' ), true ) && ! str_contains( $file->getFilename(), 'admin-app' );
				}
			)
		);
		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			$code = file_get_contents( $file );
			foreach ( CLASSIC_CODE as $name => $pattern ) {
				$count = preg_match_all( $pattern, $code );
				if ( $count ) {
					$lines[] = 'src' . substr( $file, strlen( $source ) ) . " $name $count";
				}
			}
		}
	}
	sort( $lines );
	return $lines;
}

/**
 * Returns the files in the admin that are not in the table of `SCREENS.md`.
 *
 * @param string $root  The folder of WordPress.
 * @param string $table The content of `SCREENS.md`.
 * @return string[] The files, such as `network/sites.php`.
 */
function slopfork_find_new_screens( $root, $table ) {
	$files = array();
	foreach ( array( '', 'network/', 'user/' ) as $folder ) {
		foreach ( glob( "$root/wp-admin/$folder*.php" ) as $file ) {
			if ( ! str_contains( $table, "| `$folder" . basename( $file ) . '` |' ) ) {
				$files[] = $folder . basename( $file );
			}
		}
	}
	return $files;
}

if ( isset( $argv[0] ) && realpath( $argv[0] ) === __FILE__ ) {
	$root     = dirname( __DIR__, 3 );
	$found    = slopfork_find_classic_code( $root );
	$known    = file( __DIR__ . '/classic-code.txt', FILE_IGNORE_NEW_LINES );
	$table    = file_get_contents( __DIR__ . '/SCREENS.md' );
	$screens  = slopfork_find_new_screens( "$root/src", $table );
	$new_code = array_diff( $found, $known );
	if ( $new_code || $screens ) {
		echo "New or changed classic screens, to convert:\n  ", implode( "\n  ", array_merge( $screens, $new_code ) ), "\n";
	}
	if ( in_array( '--update', $argv, true ) ) {
		file_put_contents( __DIR__ . '/classic-code.txt', implode( "\n", $found ) . "\n" );
		foreach ( $screens as $screen ) {
			$table .= "| `$screen` | open | New in a sync |\n";
		}
		file_put_contents( __DIR__ . '/SCREENS.md', $table );
	} else {
		exit( $found === $known && ! $screens ? 0 : 1 );
	}
}
