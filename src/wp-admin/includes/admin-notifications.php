<?php
/**
 * Notifications: a tray in the toolbar for the notices of plugins and themes.
 *
 * A notice stays on the page when it is new right after the user did something, or on the
 * plugin's own screen. Everything else is in the tray, with its forms, links and scripts.
 *
 * The browser opens the tray, so that works without JavaScript. See `admin-notifications.js`
 * for the count, and for what the user has seen.
 *
 * @package WordPress
 */

require_once ABSPATH . 'wp-admin/includes/class-wp-admin-notifications.php';

/**
 * Checks whether the notices of plugins and themes are in a tray.
 *
 * @return bool Whether they are. Otherwise all of them are on the page.
 */
function wp_has_admin_notifications() {
	/**
	 * Filters whether the notices of plugins and themes are in a tray.
	 *
	 * @param bool $has_notifications Whether they are. False on a site without the admin app.
	 */
	return (bool) apply_filters( 'admin_notifications', (bool) wp_get_admin_app_screens() );
}

/**
 * Prepares the tray for a screen.
 */
function wp_admin_notifications_init() {
	if ( ! wp_has_admin_notifications() ) {
		return;
	}
	$notifications = new WP_Admin_Notifications();
	foreach ( array( 'admin_notices', 'network_admin_notices', 'user_admin_notices', 'all_admin_notices' ) as $hook ) {
		add_action( $hook, array( $notifications, 'sort_hook' ), PHP_INT_MIN, 0 );
	}
	// Before the app takes what the hooks printed.
	add_action( 'all_admin_notices', array( $notifications, 'print_problem' ), PHP_INT_MAX - 1 );
	// After the app.
	add_action( 'admin_content_end', array( $notifications, 'print_tray' ), 20 );
	// After the account, because the last item at the end of the toolbar is the first one from the left.
	add_action( 'admin_bar_menu', 'wp_admin_bar_notifications_item', 9993 );

	$suffix = wp_scripts_get_suffix();
	wp_enqueue_script( 'admin-notifications', "/wp-admin/js/admin-notifications$suffix.js", array( 'jquery', 'wp-a11y', 'wp-i18n' ), false, true );
	wp_set_script_translations( 'admin-notifications' );
	wp_enqueue_style( 'admin-notifications', "/wp-admin/css/admin-notifications$suffix.css", array( 'admin-design' ) );
}
add_action( 'admin_enqueue_scripts', 'wp_admin_notifications_init', 11 );

/**
 * Adds the button that opens the tray to the toolbar, before the account.
 *
 * @param WP_Admin_Bar $wp_admin_bar The toolbar.
 */
function wp_admin_bar_notifications_item( $wp_admin_bar ) {
	$wp_admin_bar->add_node(
		array(
			'id'     => 'notifications',
			'parent' => 'top-secondary',
			// The script fills in the count, because the toolbar comes before the notices.
			'title'  => '<button type="button" id="wp-admin-notifications-button" popovertarget="wp-admin-notifications" aria-expanded="false" aria-label="' . esc_attr__( 'Notifications' ) . '">'
				. _wp_admin_bar_icon( 'core-admin/bell' ) . '<span class="wp-admin-notifications__count" aria-hidden="true" hidden></span></button>',
		)
	);
}

/**
 * Remembers that a request changed something, for the notices of the screen that it leads to.
 *
 * @param string $location The URL of that screen.
 * @return string The URL.
 */
function wp_admin_notifications_expect_answer( $location ) {
	// phpcs:ignore WordPress.Security.NonceVerification -- Only looks whether there is one.
	$is_change = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) || isset( $_REQUEST['_wpnonce'] );
	if ( $location && $is_change && is_admin() && ! wp_doing_ajax() && ! headers_sent() ) {
		WP_Admin_Notifications::set_answer_cookie( time() + MINUTE_IN_SECONDS );
	}
	return $location;
}
add_filter( 'wp_redirect', 'wp_admin_notifications_expect_answer', PHP_INT_MAX );

/**
 * Saves which notifications the user has seen, or closed.
 */
function wp_ajax_admin_notifications() {
	check_ajax_referer( 'admin-notifications' );
	$keys = array_map( 'sanitize_key', array_filter( (array) ( $_POST['keys'] ?? array() ), 'is_string' ) );
	WP_Admin_Notifications::update_states( $keys, isset( $_POST['state'] ) && 'closed' === $_POST['state'] ? 'closed' : 'seen' );
	wp_send_json_success();
}
add_action( 'wp_ajax_admin-notifications', 'wp_ajax_admin_notifications' );

/**
 * Prints the notices that stay until they are solved, after one was created or removed on an open page.
 */
function wp_ajax_admin_notifications_stored() {
	check_ajax_referer( 'admin-notifications' );
	( new WP_Admin_Notifications() )->print_stored_items();
	wp_die();
}
add_action( 'wp_ajax_admin-notifications-stored', 'wp_ajax_admin_notifications_stored' );
