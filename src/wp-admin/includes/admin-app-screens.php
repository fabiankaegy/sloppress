<?php
/**
 * Admin app: the screens that WordPress and plugins print as HTML.
 *
 * The file of such a screen, such as `users.php`, runs as it always did. So its
 * data, its permission checks, its requests and the hooks of plugins stay the same.
 * This keeps what it prints, and React renders the finished screen from it, on the
 * server: a list table as DataViews, a form in sections, and anything else as it is.
 *
 * @see gutenberg/routes/admin-screen/
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Returns the screens that the app shows from what their files print.
 *
 * @return array[] {
 *     The screens, keyed by the name of their file.
 *
 *     @type string[] $actions   Optional. The values of the `action` query argument that only show
 *                               something. The app never opens a link with any other action itself.
 *     @type string   $post_type Optional. The post type that the screen is for.
 * }
 */
function wp_get_admin_app_screens() {
	$screens = array(
		'about.php'                => array(),
		'comment.php'              => array( 'actions' => array( 'editcomment' ) ),
		'contribute.php'           => array(),
		'credits.php'              => array(),
		// These two are pages of `themes.php`. See wp_admin_app_show_screen().
		'custom-background.php'    => array(),
		'custom-header.php'        => array(),
		'edit-comments.php'        => array(),
		'edit-tags.php'            => array(),
		'erase-personal-data.php'  => array(),
		'export-personal-data.php' => array(),
		'export.php'               => array(),
		'freedoms.php'             => array(),
		'import.php'               => array(),
		'index.php'                => array(),
		'link.php'                 => array( 'actions' => array( 'edit' ) ),
		'link-add.php'             => array(),
		'link-manager.php'         => array(),
		'media-new.php'            => array(),
		'ms-delete-site.php'       => array(),
		'my-sites.php'             => array(),
		'network.php'              => array(),
		'options-discussion.php'   => array(),
		'options-general.php'      => array(),
		'options-media.php'        => array(),
		'options-permalink.php'    => array(),
		'options-privacy.php'      => array(),
		'options-reading.php'      => array(),
		'options-writing.php'      => array(),
		'options.php'              => array(),
		'plugin-editor.php'        => array(),
		'plugin-install.php'       => array(),
		'plugins.php'              => array(),
		'post.php'                 => array(
			'actions'   => array( 'edit' ),
			'post_type' => 'attachment',
		),
		'privacy-policy-guide.php' => array(),
		'privacy.php'              => array(),
		'profile.php'              => array(),
		// The link that restores one only works once.
		'revision.php'             => array( 'actions' => array( 'view', 'edit' ) ),
		'site-health.php'          => array(),
		'term.php'                 => array( 'actions' => array( 'edit' ) ),
		'theme-editor.php'         => array(),
		'theme-install.php'        => array(),
		'themes.php'               => array(),
		'tools.php'                => array(),
		'update-core.php'          => array(),
		// Its links install something, so the app only sends them.
		'update.php'               => array( 'actions' => array() ),
		'upload.php'               => array(),
		'user-edit.php'            => array(),
		'user-new.php'             => array(),
		'users.php'                => array(),
	);
	// An application opens it, and its request only counts once.
	$screens['authorize-application.php'] = array( 'actions' => array() );
	if ( ! wp_use_widgets_block_editor() ) {
		// Otherwise, it is an app already.
		$screens['widgets.php'] = array();
	}
	$screens                              = wp_admin_app_get_current_admin_screens( $screens );

	/**
	 * Filters the screens that the app shows from what their files print, for the admin of a site,
	 * of the network or of a user.
	 *
	 * Remove a screen to always open the classic one.
	 *
	 * @param array[] $screens The screens, keyed by the name of their file. See wp_get_admin_app_screens().
	 */
	$screens = apply_filters( 'admin_app_screens', $screens );
	return wp_supports_react_server() ? $screens : array();
}

/**
 * Returns the name of the user setting with the choice between the app and the
 * classic screen.
 *
 * @param string $file The name of the file.
 * @return string The name of the setting.
 */
function wp_get_admin_app_screen_setting( $file ) {
	return 'screen_' . str_replace( array( '-', '/' ), '_', substr( wp_admin_app_get_file_path( $file ), 0, -strlen( '.php' ) ) );
}

/**
 * Determines whether the app shows a screen to the current user.
 *
 * @param string $file The name of the file.
 * @return bool Whether the app shows the screen.
 */
function wp_is_admin_app_screen( $file ) {
	return isset( wp_get_admin_app_screens()[ $file ] ) && ! wp_is_admin_app_off() && 'classic' !== get_user_setting( wp_get_admin_app_screen_setting( $file ) );
}

/**
 * Determines whether the app shows the terms of a taxonomy.
 *
 * It does, unless plugins keep the classic lists for all of its post types.
 *
 * @param string $taxonomy The taxonomy.
 * @return bool Whether the app shows the terms.
 */
function wp_use_admin_app_for_taxonomy( $taxonomy ) {
	$post_types = get_taxonomy( $taxonomy )->object_type ?? array();
	foreach ( $post_types as $post_type ) {
		/** This filter is documented in wp-admin/includes/admin-app.php */
		if ( apply_filters( 'use_admin_app_for_post_type', true, $post_type ) ) {
			return true;
		}
	}
	return ! $post_types;
}

/**
 * Shows the current screen in the app.
 *
 * It also saves the choice between the app and the classic screen, which the
 * `admin_screen` query argument makes.
 *
 * @global string              $pagenow             The filename of the current screen.
 * @global string              $plugin_page         The page of a plugin.
 * @global string              $taxnow              The taxonomy of the current screen.
 * @global WP_Admin_App_Screen $wp_admin_app_screen The screen.
 */
function wp_admin_app_show_screen() {
	global $pagenow, $plugin_page, $taxnow, $wp_admin_app_screen;

	$file = $pagenow;
	if ( 'themes.php' === $pagenow && in_array( $plugin_page, array( 'custom-background', 'custom-header' ), true ) ) {
		// WordPress adds them like the pages of a plugin.
		$file = "$plugin_page.php";
	} elseif ( isset( $plugin_page ) ) {
		return;
	}

	// Code outside of the admin can also set the current screen.
	if ( ! defined( 'WP_ADMIN' ) || ! WP_ADMIN || defined( 'IFRAME_REQUEST' ) || wp_doing_ajax() || ! isset( wp_get_admin_app_screens()[ $file ] ) || ( $taxnow && ! wp_use_admin_app_for_taxonomy( $taxnow ) ) ) {
		return;
	}

	$post_type = wp_get_admin_app_screens()[ $file ]['post_type'] ?? null;
	if ( $post_type && get_current_screen()->post_type !== $post_type ) {
		return;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Picks what to show, like the `mode` argument of the classic lists.
	if ( 'update-core.php' === $file && in_array( $_GET['action'] ?? '', array( 'do-core-upgrade', 'do-core-reinstall' ), true ) ) {
		// It replaces the files of the app.
		return;
	}
	if ( 'authorize-application.php' === $file && isset( $_POST['action'] ) ) {
		// The answer to the classic form, which only browsers without JavaScript send.
		return;
	}
	if ( isset( $_GET['admin_screen'] ) && in_array( $_GET['admin_screen'], array( 'app', 'classic' ), true ) ) {
		set_user_setting( wp_get_admin_app_screen_setting( $file ), $_GET['admin_screen'] );
	}
	// phpcs:enable

	if ( ! wp_is_admin_app_screen( $file ) ) {
		if ( ! wp_is_admin_app_off() ) {
			add_action( 'all_admin_notices', 'wp_admin_app_print_screen_link', PHP_INT_MAX );
		}
		return;
	}

	if ( 'upload.php' === $file ) {
		wp_admin_app_prepare_media_library();
	}
	require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-screen.php';
	$wp_admin_app_screen = new WP_Admin_App_Screen( $file );
}
add_action( 'current_screen', 'wp_admin_app_show_screen', PHP_INT_MAX, 0 );

/**
 * Prints the link from the classic screen to the app, for users who left it.
 */
function wp_admin_app_print_screen_link() {
	printf(
		'<p><a href="%s">%s</a></p>',
		esc_url( add_query_arg( 'admin_screen', 'app' ) ),
		esc_html__( 'Switch to the new screen' )
	);
}

/**
 * Returns what the app shows on the current screen, for the components.
 *
 * @global WP_Admin_App_Screen $wp_admin_app_screen The screen.
 *
 * @return array The data. See WP_Admin_App_Screen::get_data().
 */
function wp_admin_app_get_screen_data() {
	return $GLOBALS['wp_admin_app_screen']->get_data();
}
