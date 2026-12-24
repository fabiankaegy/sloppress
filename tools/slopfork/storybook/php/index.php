<?php
/**
 * WordPress for Storybook: the files of core with a database of its own, and only the requests that stories need.
 *
 * The environment variable `WP_STORYBOOK` says where everything is, see `php.js`. Nothing is written to the folder
 * of core or to that of the project. `php -S` and WordPress Playground both run this file for each request.
 *
 * - `/@story/site`: a story as the visitors of a site see it. The body has the story as JSON.
 * - `/@story/editor`: the same story in the block editor.
 * - `/@story/markup`: its block markup.
 * - `/@story/styles`: the styles from the `theme.json`.
 * - `/@story/catalog`: the blocks, synced patterns and styles of the project.
 * - Everything else is a request to WordPress, such as `/wp-json/…`.
 */

$config = json_decode( getenv( 'WP_STORYBOOK' ), true );
require __DIR__ . '/errors.php';
WP_Storybook\watch_errors( $config['root'] );

if ( ! is_dir( $config['root'] ) || ! is_dir( $config['content'] ) ) {
	// Otherwise, WordPress would start without the project, and nothing would say why it is not there.
	http_response_code( 500 );
	error_log( "PHP cannot read {$config['root']} or {$config['content']}. If it runs in a container, it needs both folders." );
	exit;
}

$body   = file_get_contents( 'php://input' );
$path   = substr( strtok( $_SERVER['REQUEST_URI'], '?' ), strlen( $config['base'] ) );
$view   = preg_match( '#^/@story/(\w+)$#', $path, $matches ) ? $matches[1] : null;
$story  = $view ? json_decode( $body, true ) ?? array() : array();

if ( $view ) {
	// For WordPress, this is a visit of the page with the story.
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$_SERVER['REQUEST_URI']    = $config['base'] . '/?page_id=1';
	unset( $_SERVER['CONTENT_TYPE'], $_SERVER['HTTP_CONTENT_TYPE'], $_SERVER['CONTENT_LENGTH'] );
}
$_SERVER['SCRIPT_NAME'] = $config['base'] . '/index.php';
if ( 'editor' === $view ) {
	// Plugins ask for this when they load, for example to add styles or data for the editor.
	define( 'WP_ADMIN', true );
	$_SERVER['SCRIPT_NAME'] = $config['base'] . '/wp-admin/post.php';
}
$_SERVER['PHP_SELF']    = $_SERVER['SCRIPT_NAME'];

define( 'ABSPATH', $config['core'] . '/' );
define( 'WP_CONTENT_DIR', $config['content'] );
define( 'WP_HOME', 'http://' . $_SERVER['HTTP_HOST'] . $config['base'] );
define( 'WP_SITEURL', WP_HOME );
define( 'WP_CONTENT_URL', WP_HOME . '/wp-content' );
if ( is_dir( ABSPATH . 'wp-content/languages' ) ) {
	// The translations of WordPress itself.
	define( 'WP_LANG_DIR', ABSPATH . 'wp-content/languages' );
}
define( 'DB_NAME', 'storybook' );
define( 'DB_USER', '' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', '' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'WP_DEVELOPMENT_MODE', 'all' );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_DEBUG_LOG', $config['log'] );
define( 'SCRIPT_DEBUG', $config['debug'] ?? false );
define( 'DISABLE_WP_CRON', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
$table_prefix = 'wp_';

require __DIR__ . '/stories.php';
require __DIR__ . '/project.php';
if ( ! is_file( $config['installed'] ) ) {
	array_map( 'unlink', glob( "{$config['content']}/database/.ht.sqlite*" ) );
	define( 'WP_INSTALLING', true );
	require ABSPATH . 'wp-settings.php';
	require __DIR__ . '/fixtures.php';
	// Many plugins create their options or tables when someone activates them.
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	ob_start();
	foreach ( $config['plugins'] as $plugin ) {
		try {
			wp_register_plugin_realpath( WP_PLUGIN_DIR . "/$plugin" );
			include_once WP_PLUGIN_DIR . "/$plugin";
			do_action( "activate_$plugin", false );
		} catch ( Throwable $error ) {
			error_log( "$plugin cannot be activated: {$error->getMessage()}" );
		}
	}
	ob_end_clean();
	touch( $config['installed'] );
	header( 'Content-Type: application/json' );
	echo '{"installed":true}';
	exit;
}

define( 'WP_USE_THEMES', true );
require ABSPATH . 'wp-settings.php';
if ( $view ) {
	WP_Storybook\respond( $view, $story );
	exit;
}
wp();
require ABSPATH . WPINC . '/template-loader.php';
