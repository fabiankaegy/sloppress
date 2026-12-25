<?php
/**
 * Plugin Name: Post rows
 *
 * Adds `/e2e/v1/post-rows/<ID>`, which returns the rows of a post in the database, for tests
 * that do the same on the classic screen and in the form.
 */

// phpcs:disable WordPress.DB -- It reads what is stored, without a cache.

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'e2e/v1',
			'/post-rows/(?P<id>\d+)',
			array(
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				'callback'            => static function ( $request ) {
					global $wpdb;
					$get_rows = static function ( $id ) use ( $wpdb ) {
						return array(
							// WordPress does not count line breaks as a change either.
							'post' => str_replace( "\r\n", "\n", $wpdb->get_row( $wpdb->prepare( "SELECT post_title, post_content, post_excerpt, post_status, comment_status, ping_status, post_password, post_parent = 0 AS is_top, menu_order, post_type FROM $wpdb->posts WHERE ID = %d", $id ), ARRAY_A ) ),
							// These have the time, or the user, or go away when cron has run.
							'meta' => $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM $wpdb->postmeta WHERE post_id = %d AND meta_key NOT IN ( '_edit_lock', '_edit_last', '_encloseme', '_pingme' ) ORDER BY meta_key, meta_value", $id ) ),
						);
					};
					$rows              = $get_rows( $request['id'] );
					$rows['terms']     = wp_list_pluck( wp_get_object_terms( $request['id'], get_post_taxonomies( $request['id'] ) ), 'name' );
					$rows['is_sticky'] = is_sticky( $request['id'] );
					$rows['revisions'] = array_map( $get_rows, $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type = 'revision' AND post_parent = %d AND post_name NOT LIKE '%%autosave%%' ORDER BY ID", $request['id'] ) ) );
					return $rows;
				},
			)
		);
	}
);
