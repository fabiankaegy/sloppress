<?php
/**
 * Plugin Name: Example: files to edit
 *
 * It creates a plugin and a child theme, and deletes them again. No user has seen the warnings
 * of the editors, until this browser says so.
 */

$folders = array(
	WP_PLUGIN_DIR . '/e2e-files'               => array(
		'e2e-files.php'               => "<?php\n/**\n * Plugin Name: E2E Files\n * Version: 1.0\n */\nadd_filter( 'the_title', 'trim' );\n",
		'includes/admin/settings.php' => "<?php\n// The settings.\n",
		'includes/functions.php'      => "<?php\n// The functions.\n",
		'includes/read-only.php'      => "<?php\n// Nobody can change this.\n",
		'assets/script.js'            => "const color = 'red';\n",
		'assets/large.css'            => str_repeat( "a {\n\tcolor: red;\n}\n", 20000 ),
	),
	WP_CONTENT_DIR . '/themes/e2e-files-theme' => array(
		'style.css'     => "/*\nTheme Name: E2E Files Theme\nTemplate: twentytwentyone\n*/\n",
		'functions.php' => "<?php\n// The functions of the theme.\n",
	),
);

add_action(
	'admin_init',
	static function () use ( $folders ) {
		if ( ! isset( $_GET['e2e-files'] ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		foreach ( $folders as $folder => $files ) {
			$GLOBALS['wp_filesystem']->delete( $folder, true );
			if ( 'create' !== $_GET['e2e-files'] ) {
				continue;
			}
			foreach ( $files as $name => $content ) {
				wp_mkdir_p( dirname( "$folder/$name" ) );
				file_put_contents( "$folder/$name", $content );
				wp_opcache_invalidate( "$folder/$name", true );
			}
		}
		if ( 'create' === $_GET['e2e-files'] ) {
			chmod( WP_PLUGIN_DIR . '/e2e-files/includes/read-only.php', 0444 );
		}
		delete_transient( 'e2e_files_warnings' );
		wp_clean_plugins_cache( false );
		wp_clean_themes_cache( false );
		wp_die( 'Done.', '', array( 'response' => 200 ) );
	}
);

add_filter(
	'get_user_metadata',
	static fn( $value, $user, $key ) => 'dismissed_wp_pointers' === $key ? array( (string) get_transient( 'e2e_files_warnings' ) ) : $value,
	10,
	3
);

add_filter(
	'update_user_metadata',
	static function ( $check, $user, $key, $value ) {
		if ( 'dismissed_wp_pointers' !== $key ) {
			return $check;
		}
		set_transient( 'e2e_files_warnings', $value );
		return true;
	},
	10,
	4
);
