<?php
/**
 * The block editor in the admin app.
 *
 * The app opens the ordinary page of the editor in a frame over the current screen, so
 * plugins do not notice a difference. See `gutenberg/routes/admin-app/editor.ts`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Determines whether the current request is for an editor in a frame of the admin app.
 *
 * It may be there before the user opens it, so the request must not change anything about
 * the post, such as its lock.
 *
 * @return bool Whether it is.
 */
function wp_is_admin_app_editor() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only leaves something out.
	return isset( $_GET['wp_admin_app_editor'] );
}

/**
 * Returns the post types that have the block editor, so that the app can load it ahead.
 *
 * @return string[] The names of the post types.
 */
function wp_admin_app_get_editor_post_types() {
	return array_values( array_filter( get_post_types( array( 'show_ui' => true ) ), 'use_block_editor_for_post_type' ) );
}

/**
 * Stops the request when the post does not have the block editor. Without an answer
 * from the editor, the app loads the page.
 */
function wp_admin_app_check_editor() {
	if ( ! wp_is_admin_app_editor() ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads.
	$has_editor = isset( $_GET['post'] )
		? use_block_editor_for_post( (int) $_GET['post'] )
		: use_block_editor_for_post_type( isset( $_GET['post_type'] ) ? sanitize_key( $_GET['post_type'] ) : 'post' );
	// phpcs:enable
	if ( ! $has_editor ) {
		exit;
	}
	add_action( 'enqueue_block_editor_assets', 'wp_admin_app_editor_init' );
}
add_action( 'load-post.php', 'wp_admin_app_check_editor' );
add_action( 'load-post-new.php', 'wp_admin_app_check_editor' );

/**
 * Prepares the page of the editor for its frame.
 */
function wp_admin_app_editor_init() {
	// A copied address does not have the argument, and neither does a reload.
	add_filter(
		'removable_query_args',
		static function ( $args ) {
			$args[] = 'wp_admin_app_editor';
			return $args;
		}
	);

	$suffix = wp_scripts_get_suffix();
	wp_enqueue_style( 'admin-app-editor', "/wp-admin/css/admin-app-editor$suffix.css", array( 'wp-edit-post' ) );
	add_action(
		'admin_print_scripts',
		static function () use ( $suffix ) {
			wp_print_inline_script_tag( (string) file_get_contents( ABSPATH . "wp-admin/js/admin-app-editor$suffix.js" ), array( 'id' => 'wp-admin-app-editor-js' ) );
		},
		PHP_INT_MIN
	);
}
