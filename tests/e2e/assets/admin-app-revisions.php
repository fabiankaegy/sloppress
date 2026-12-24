<?php
/**
 * Plugin Name: Example: what a plugin can add to the revisions
 *
 * It uses what WordPress always had for this screen, and knows nothing about the app.
 */

add_filter( '_wp_post_revision_fields', static fn( $fields ) => $fields + array( 'acme_subtitle' => 'Subtitle' ) );
add_filter(
	'_wp_post_revision_field_acme_subtitle',
	static fn( $value, $field, $revision ) => 'Subtitle of ' . $revision->post_excerpt,
	10,
	3
);
add_filter(
	'wp_prepare_revision_for_js',
	static function ( $data ) {
		$data['timeAgo'] = 'long ago';
		return $data;
	}
);

// For the test: a post with revisions. Each one has its number in the text and in the excerpt.

add_action(
	'wp_ajax_e2e_revisions',
	static function () {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only for the test.
		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Night bus',
				'post_content' => 'Text 0',
				'post_excerpt' => '0',
				'post_status'  => 'publish',
			)
		);
		$count   = (int) $_GET['count'];
		for ( $i = 1; $i <= $count; $i++ ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => "Text $i",
					'post_excerpt' => (string) $i,
				)
			);
		}
		if ( isset( $_GET['autosave'] ) ) {
			wp_create_post_autosave(
				array(
					'post_ID'      => $post_id,
					'post_type'    => 'post',
					'post_title'   => 'Night bus',
					'post_content' => 'Text of the autosave',
					'post_excerpt' => 'autosave',
				)
			);
		}
		// phpcs:enable
		$ids = array_values(
			wp_get_post_revisions(
				$post_id,
				array(
					'fields'  => 'ids',
					'order'   => 'ASC',
					'orderby' => 'ID',
				)
			)
		);
		wp_send_json( compact( 'post_id', 'ids' ) );
	}
);
