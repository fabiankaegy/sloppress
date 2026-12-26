<?php
/**
 * Installs the test site, with its people.
 */

define( 'WP_INSTALLING', true );
$_SERVER['HTTP_HOST'] = '127.0.0.1:' . getenv( 'PORT' );
require getenv( 'AGENT_TASKS_FOLDER' ) . '/site/wp-load.php';
require ABSPATH . 'wp-admin/includes/upgrade.php';

wp_install( 'Kiln & Clay', 'admin', 'admin@example.org', true, '', 'password' );
update_option( 'blogdescription', 'Pottery courses and an open studio' );
update_option( 'timezone_string', 'Europe/Berlin' );
switch_theme( 'components-demo' );
foreach ( array(
	'editor' => 'Mara',
	'author' => 'Jonas',
) as $user_role => $name ) {
	wp_insert_user(
		array(
			'user_login'   => $user_role,
			'user_pass'    => 'password',
			'user_email'   => "{$user_role}@example.org",
			'role'         => $user_role,
			'display_name' => $name,
		)
	);
}
foreach ( get_posts(
	array(
		'post_type'   => array( 'post', 'page' ),
		'post_status' => 'any',
	)
) as $example ) {
	wp_delete_post( $example->ID, true );
}
