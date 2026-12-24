<?php
/**
 * Plugin Name: Example: what a plugin can add to the sites of a user
 *
 * It uses what WordPress always had for this screen, and knows nothing about the app.
 */

add_filter(
	'myblogs_blog_actions',
	static fn( $links, $site ) => "$links | <a href='" . esc_url( get_home_url( $site->userblog_id, '/shop/' ) ) . "'>Shop</a>",
	10,
	2
);
add_filter(
	'myblogs_options',
	static function ( $settings, $site ) {
		if ( ! is_object( $site ) ) {
			return $settings;
		}
		$checked = in_array( (string) $site->userblog_id, (array) get_user_option( 'acme_news' ), true );
		return $settings . '<p><label><input type="checkbox" name="acme_news[]" value="' . (int) $site->userblog_id . '"' . checked( $checked, true, false ) . '> News from Acme</label></p>';
	},
	10,
	2
);
add_action(
	'myblogs_allblogs_options',
	static function () {
		echo '<h2>Acme</h2><p>Acme writes to you once a week.</p>';
	}
);
add_action(
	'load-my-sites.php',
	static function () {
		if ( 'updateblogsettings' === ( $_POST['action'] ?? '' ) ) {
			check_admin_referer( 'update-my-sites' );
			update_user_option( get_current_user_id(), 'acme_news', array_map( 'sanitize_text_field', $_POST['acme_news'] ?? array() ), true );
		}
	}
);

// The test looks at the email.
add_filter(
	'pre_wp_mail',
	static function ( $sent, $email ) {
		update_site_option( 'acme_last_email', $email );
		return true;
	},
	10,
	2
);
add_action( 'wp_ajax_e2e_email', static fn() => wp_send_json( get_site_option( 'acme_last_email' ) ) );

// For the test: two sites of the current user. Null when this is not a network.
add_action(
	'wp_ajax_e2e_sites',
	static function () {
		if ( ! is_multisite() ) {
			wp_send_json( null );
		}
		$ids = array();
		foreach ( array(
			'e2e-depot' => 'Depot',
			'e2e-stops' => 'Stops',
		) as $slug => $title ) {
			$old = get_id_from_blogname( $slug );
			if ( $old ) {
				wp_delete_site( $old );
			}
			$ids[ $slug ] = wpmu_create_blog( get_network()->domain, get_network()->path . "$slug/", $title, get_current_user_id(), array(), get_current_network_id() );
		}
		wp_send_json( $ids );
	}
);
