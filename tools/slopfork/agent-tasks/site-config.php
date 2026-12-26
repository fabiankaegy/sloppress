<?php
/**
 * Configuration of the test site. Each request has its own database, so that several can run at the same time.
 */

$database = $_SERVER['HTTP_X_AGENT_TASKS_DATABASE'] ?? getenv( 'AGENT_TASKS_DATABASE' );
$url      = 'http://127.0.0.1:' . getenv( 'PORT' );

define( 'DB_DIR', getenv( 'AGENT_TASKS_FOLDER' ) . '/databases/' );
define( 'DB_FILE', preg_replace( '/[^a-z0-9-]/', '', $database ? $database : 'before' ) . '.sqlite' );
define( 'DB_NAME', 'wordpress' );
define( 'DB_USER', '' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', '' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'WP_HOME', $url );
define( 'WP_SITEURL', $url );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'DISABLE_WP_CRON', true );
define( 'WP_DEBUG', false );
foreach ( array( 'AUTH', 'SECURE_AUTH', 'LOGGED_IN', 'NONCE' ) as $name ) {
	define( $name . '_KEY', $name . '-key-for-tests' );
	define( $name . '_SALT', $name . '-salt-for-tests' );
}
$table_prefix = 'wp_';
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
