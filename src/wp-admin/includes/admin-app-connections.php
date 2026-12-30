<?php
/**
 * Admin app: the screen Settings → Connections. It has everything that is connected with this site: the apps that use the
 * site, with what they may do, and the services that the site uses, with their keys.
 *
 * The screen has the address of the classic one for connectors, `options-connectors.php`, because plugins look for that
 * screen to add their own connectors. People who can not manage the site only have the apps that use their account, next to
 * their profile. The parts are in `admin-app-connected-apps.php`, `admin-app-permissions.php` and
 * `admin-app-connectors.php`, and the components in `gutenberg/routes/admin-screen/connections/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds the screen.
 *
 * @global array[] $submenu The items of the admin menu.
 */
function wp_admin_app_add_connections_page() {
	global $submenu;

	$args = array(
		'title'  => __( 'Connections' ),
		'data'   => 'wp_admin_app_get_connections_screen',
		'script' => 'wp-admin-app-connections',
	);
	if ( ! current_user_can( 'manage_options' ) ) {
		if ( wp_is_oauth_server_enabled() ) {
			wp_register_admin_app_page(
				'connections',
				array(
					'parent'     => 'users.php',
					'title'      => __( 'Connected apps' ),
					'capability' => 'read',
				) + $args
			);
		}
		return;
	}

	if ( ! wp_get_admin_app_screens() ) {
		// The classic screen for connectors is there then. It knows nothing about apps.
		wp_register_admin_app_page(
			'connections',
			array(
				'parent'     => 'options-general.php',
				'title'      => __( 'Connected apps' ),
				'capability' => 'manage_options',
				'position'   => 3,
			) + $args
		);
		return;
	}
	$hook = wp_register_admin_app_page(
		'connectors',
		array(
			'parent'     => 'options-general.php',
			'file'       => 'options-connectors.php',
			'capability' => 'manage_options',
		) + $args
	);
	foreach ( $submenu['options-general.php'] ?? array() as $index => $item ) {
		if ( 'options-connectors.php' === $item[2] ) {
			$submenu['options-general.php'][ $index ][0] = $args['title']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The menu of WordPress has no function for this.
		}
	}
	add_action( "load-$hook", 'wp_admin_app_load_connectors_screen' );
}
add_action( 'admin_menu', 'wp_admin_app_add_connections_page', 11 );

/**
 * Leads from the addresses that parts of the screen had before: the list of apps, and what they may do.
 *
 * WordPress checks right after this action if there is such a page.
 *
 * @global string $pagenow     The file of the current screen.
 * @global string $plugin_page The slug of the current page.
 */
function wp_admin_app_redirect_to_connections() {
	global $pagenow, $plugin_page;

	$is_old = array(
		'options-general.php' => 'app-permissions',
		'users.php'           => 'connected-apps',
		'profile.php'         => 'connected-apps',
	);
	if ( ! $plugin_page || ( $is_old[ $pagenow ] ?? '' ) !== $plugin_page || isset( wp_get_admin_app_pages()[ $plugin_page ] ) ) {
		return;
	}
	$args = array();
	if ( 'app-permissions' === $plugin_page && current_user_can( 'manage_options' ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what is open.
		$who  = isset( $_GET['who'] ) && is_string( $_GET['who'] ) ? wp_unslash( $_GET['who'] ) : '';
		$args = array( 'open' => '' === $who ? 'everyone' : $who );
	}
	wp_safe_redirect( wp_get_connections_url( $args ) );
	exit;
}
add_action( 'admin_menu', 'wp_admin_app_redirect_to_connections', PHP_INT_MAX );

/**
 * Returns the data of the screen.
 *
 * @return array The data. See `ConnectionsData` in `gutenberg/routes/admin-screen/connections/types.ts`.
 */
function wp_admin_app_get_connections_screen() {
	$can_manage = current_user_can( 'manage_options' );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only picks what is open.
	$open   = isset( $_GET['open'] ) && is_string( $_GET['open'] ) ? wp_unslash( $_GET['open'] ) : '';
	$app_id = isset( $_GET['app'] ) && is_string( $_GET['app'] ) ? (int) $_GET['app'] : 0;
	// phpcs:enable
	$url    = wp_get_connections_url();
	$screen = array(
		'canManage' => $can_manage,
		'url'       => $url,
		'open'      => $open,
		'app'       => $app_id,
		'apps'      => wp_admin_app_get_apps_of_connections(),
		// Only administrators change these, so nobody else gets them.
		'limits'    => $can_manage ? wp_admin_app_get_app_limits() : null,
		'services'  => $can_manage && ! $app_id && wp_get_admin_app_screens() ? wp_admin_app_get_connectors_screen() : null,
	);
	if ( $app_id ) {
		$name    = array_column( $screen['apps']['connections'], 'name', 'id' )[ $app_id ] ?? __( 'Not connected anymore' );
		$changes = wp_admin_app_get_changes_of_connection( $app_id );
		$screen += array(
			'title'   => $name,
			'parent'  => array(
				'label' => $can_manage ? __( 'Connections' ) : __( 'Connected apps' ),
				'url'   => $url,
			),
			'changes' => is_wp_error( $changes ) ? null : $changes,
		);
	}
	return $screen;
}
