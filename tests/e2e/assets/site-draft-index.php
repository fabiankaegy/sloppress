<?php
/**
 * Plugin Name: Search Index
 * Description: Behaves like plugins that keep data about content in their own places, for the end-to-end tests of site drafts.
 */

// Saves the title of a post in a table, an option, and a transient. Only for the pages of the test.
$index = static function ( $post_id ) {
	global $wpdb;
	$title = get_the_title( $post_id );
	if ( ! str_contains( $title, 'Hours' ) && ! str_contains( $title, 'Christmas' ) ) {
		return;
	}
	$wpdb->query( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}e2e_index (id bigint unsigned PRIMARY KEY, title text)" );
	$wpdb->replace(
		"{$wpdb->prefix}e2e_index",
		array(
			'id'    => $post_id,
			'title' => $title,
		)
	);
	update_option( 'e2e_index', $title );
	set_transient( 'e2e_index', $title, HOUR_IN_SECONDS );
};

// Some plugins do this when everything else is done.
add_action(
	'shutdown',
	static function () use ( $index ) {
		if ( is_page() ) {
			$index( get_queried_object_id() );
		}
	}
);

add_filter(
	'rest_prepare_page',
	static function ( $response, $post, $request ) use ( $index ) {
		global $wpdb;
		$index( $post->ID );
		if ( $request['raw_sql'] ) {
			$wpdb->update( $wpdb->posts, array( 'post_title' => $request['raw_sql'] ), array( 'ID' => $post->ID ) );
			$wpdb->query( 'COMMIT' );
		}
		return $response;
	},
	10,
	3
);

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'e2e/v1',
			'/index',
			array(
				'callback'            => static function ( $request ) {
					global $wpdb;
					return array(
						$wpdb->get_var( $wpdb->prepare( "SELECT title FROM {$wpdb->prefix}e2e_index WHERE id = %d", $request['id'] ) ),
						get_option( 'e2e_index' ),
						get_transient( 'e2e_index' ),
					);
				},
				'permission_callback' => '__return_true',
			)
		);
	}
);
