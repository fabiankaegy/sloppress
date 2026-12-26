<?php
/**
 * Plugin Name: Example: actions in the header of a screen
 *
 * The data is registered here. admin-app-header-actions.js has what needs JavaScript, by the same name.
 */

add_action(
	'init',
	static function () {
		wp_register_script_module( 'acme/header', content_url( 'mu-plugins/' . basename( __FILE__, '.php' ) . '.js' ), array(), '1' );
	}
);

add_action(
	'wp_entity_actions_api_init',
	static function () {
		$actions = array(
			array(
				'id'    => 'acme/automate',
				'label' => 'Automate…',
			),
			array(
				'id'                  => 'acme/clean',
				'label'               => 'Clean up',
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
			),
			// A button next to the menu, and not in it.
			array(
				'id'        => 'acme/report',
				'label'     => 'Report',
				'icon'      => 'core/chart-bar',
				'href'      => 'tools.php?from=acme',
				'isPrimary' => true,
			),
			array(
				'id'                  => 'acme/forbidden',
				'label'               => 'Forbidden',
				'href'                => 'tools.php',
				'permission_callback' => '__return_false',
			),
			array(
				'id'    => 'acme/unsafe',
				'label' => 'Unsafe',
				'href'  => 'javascript:alert( 1 )',
			),
		);
		foreach ( array( 'dashboard', 'edit-comments', 'users', 'options-general', 'settings_page_site-facts' ) as $screen ) {
			wp_register_screen_actions( 'acme', $screen, $actions, 'acme/header' );
		}
	}
);

/*
 * Before there was a function for it, plugins printed a link with the class of WordPress, from any hook inside of a
 * screen. This one runs above and below the table.
 */
$print_link = static function () {
	echo '<a class="page-title-action" href="' . esc_url( admin_url( 'tools.php?from=link' ) ) . '">Old link</a>';
};
add_action( 'manage_comments_nav', $print_link );
add_action( 'manage_users_extra_tablenav', $print_link );
add_filter( 'views_plugins', static fn( $views ) => $views + array( 'acme' => '<a class="page-title-action" href="' . esc_url( admin_url( 'tools.php?from=link' ) ) . '">Old link</a>' ) );
