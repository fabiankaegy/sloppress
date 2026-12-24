<?php
/**
 * Admin app: the screens that the server renders.
 *
 * The file of such a screen runs as it always did, so its data, its permission
 * checks and the hooks of plugins stay the same. The browser hides what it prints,
 * and the app shows it with its own components: a list table as DataViews, the
 * table of a form as DataForm, and anything else as it is. Forms and actions send
 * the same requests as before, but without a page load.
 *
 * @see gutenberg/routes/admin-screen/
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Returns the screens that the app shows from what the server renders.
 *
 * The network admin and the user admin have files with the same names as the admin of a
 * site, and some of their own.
 *
 * @return array[] {
 *     The screens, keyed by the name of their file.
 *
 *     @type string[] $actions   Optional. The values of the `action` query argument
 *                               that only show something. The app opens links with
 *                               them, and never links with any other action.
 *     @type string   $post_type Optional. The only post type that the app has the screen
 *                               for.
 *     @type string   $route     Optional. The route that shows the screen, which is its
 *                               folder in gutenberg/routes. Default 'admin-screen'.
 * }
 */
function wp_get_admin_app_screens() {
	$screens = array(
		'about.php'                 => array(),
		'authorize-application.php' => array(),
		'comment.php'               => array( 'actions' => array( 'editcomment' ) ),
		'contribute.php'            => array(),
		'credits.php'               => array(),
		'edit-comments.php'         => array(),
		'edit-tags.php'             => array(),
		'erase-personal-data.php'   => array(),
		'export-personal-data.php'  => array(),
		'export.php'                => array(),
		'freedoms.php'              => array(),
		'import.php'                => array(),
		'index.php'                 => array(),
		'link-add.php'              => array(),
		'link-manager.php'          => array(),
		'link.php'                  => array( 'actions' => array( 'edit' ) ),
		'media-new.php'             => array(),
		'nav-menus.php'             => array( 'actions' => array( 'edit', 'locations' ) ),
		'options.php'               => array(),
		'options-discussion.php'    => array(),
		'options-general.php'       => array(),
		'options-media.php'         => array(),
		'options-permalink.php'     => array(),
		'options-privacy.php'       => array(),
		'options-reading.php'       => array(),
		'options-writing.php'       => array(),
		'plugin-editor.php'         => array(),
		'plugin-install.php'        => array(),
		'plugins.php'               => array(),
		'post.php'                  => array(
			'actions'   => array( 'edit' ),
			// The other ones have the block editor.
			'post_type' => 'attachment',
			'route'     => 'admin-media',
		),
		'privacy.php'               => array(),
		'profile.php'               => array(),
		'revision.php'              => array(),
		'site-health.php'           => array(),
		'term.php'                  => array( 'actions' => array( 'edit' ) ),
		'theme-editor.php'          => array(),
		'theme-install.php'         => array(),
		'themes.php'                => array(),
		'tools.php'                 => array(),
		'update-core.php'           => array(),
		'upload.php'                => array( 'route' => 'admin-media' ),
		'user-edit.php'             => array(),
		'user-new.php'              => array(),
		'users.php'                 => array(),
	);
	if ( is_network_admin() ) {
		$screens = array_intersect_key(
			$screens,
			array_flip( array( 'about.php', 'contribute.php', 'credits.php', 'freedoms.php', 'index.php', 'plugin-editor.php', 'plugin-install.php', 'plugins.php', 'privacy.php', 'profile.php', 'theme-editor.php', 'theme-install.php', 'themes.php', 'update-core.php', 'user-edit.php', 'user-new.php', 'users.php' ) )
		);
		$screens = array_merge(
			$screens,
			array_fill_keys( array( 'settings.php', 'setup.php', 'site-info.php', 'site-new.php', 'site-settings.php', 'site-themes.php', 'site-users.php', 'sites.php', 'upgrade.php' ), array() )
		);
	} elseif ( is_user_admin() ) {
		$screens = array_intersect_key(
			$screens,
			array_flip( array( 'about.php', 'contribute.php', 'credits.php', 'freedoms.php', 'index.php', 'privacy.php', 'profile.php', 'user-edit.php' ) )
		);
	} else {
		if ( is_multisite() ) {
			$screens['ms-delete-site.php'] = array();
			$screens['my-sites.php']       = array();
		} elseif ( defined( 'WP_ALLOW_MULTISITE' ) && WP_ALLOW_MULTISITE ) {
			$screens['network.php'] = array();
		}
		// Otherwise, the screen is the block editor.
		if ( ! wp_use_widgets_block_editor() ) {
			$screens['widgets.php'] = array();
		}
	}

	/**
	 * Filters the screens that the app shows from what the server renders.
	 *
	 * Remove a screen to always open the classic one.
	 *
	 * @param array[] $screens The screens, keyed by the name of their file.
	 */
	$screens = apply_filters( 'admin_app_screens', $screens );

	return function_exists( 'wp_admin_app_wp_admin_render_page' ) ? $screens : array();
}

/**
 * Returns the name of the user setting with the choice between the app and the
 * classic screen.
 *
 * @param string $file The name of the file.
 * @return string The name of the setting.
 */
function wp_get_admin_app_screen_setting( $file ) {
	return 'screen_' . str_replace( '-', '_', basename( $file, '.php' ) );
}

/**
 * Returns the files that the app shows for the current user.
 *
 * @return array[] The values of `action` that the app can open, keyed by the path of
 *                 the file.
 */
function wp_admin_app_get_files() {
	$files = array();
	foreach ( wp_get_admin_app_screens() as $file => $screen ) {
		if ( 'classic' !== get_user_setting( wp_get_admin_app_screen_setting( $file ) ) ) {
			$files[ "/$file" ] = $screen['actions'] ?? array();
		}
	}
	return $files;
}

/**
 * Shows the current screen in the app.
 *
 * It also saves the choice between the app and the classic screen, which the
 * `admin_screen` query argument makes.
 *
 * @global string $pagenow     The filename of the current screen.
 * @global string $plugin_page The page of a plugin.
 */
function wp_admin_app_show_screen() {
	global $pagenow, $plugin_page;

	if ( ! isset( $pagenow ) || isset( $plugin_page ) || defined( 'IFRAME_REQUEST' ) || wp_doing_ajax() || ! isset( wp_get_admin_app_screens()[ $pagenow ] ) ) {
		return;
	}

	$screen = wp_get_admin_app_screens()[ $pagenow ];
	if ( isset( $screen['post_type'] ) && get_current_screen()->post_type !== $screen['post_type'] ) {
		return;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Picks what to show.
	if ( in_array( $pagenow, array( 'update-core.php', 'upgrade.php' ), true ) && isset( $_GET['action'] ) && 'upgrade-core' !== $_GET['action'] && 'show' !== $_GET['action'] ) {
		// The browser shows the progress of an update while the server sends it.
		return;
	}
	if ( isset( $_GET['admin_screen'] ) && in_array( $_GET['admin_screen'], array( 'app', 'classic' ), true ) ) {
		set_user_setting( wp_get_admin_app_screen_setting( $pagenow ), $_GET['admin_screen'] );
	}
	// phpcs:enable

	if ( ! isset( wp_admin_app_get_files()[ "/$pagenow" ] ) ) {
		add_action( 'all_admin_notices', 'wp_admin_app_screen_link', PHP_INT_MAX );
		return;
	}

	if ( 'upload.php' === $pagenow ) {
		wp_admin_app_prepare_media_library();
	}
	wp_admin_app_init( $screen['route'] ?? 'admin-screen' );
	add_action( 'admin_head', 'wp_admin_app_print_screen_styles' );
	add_action( 'all_admin_notices', 'wp_admin_app_print_screen', PHP_INT_MAX );
	add_action( 'admin_footer', 'wp_admin_app_print_screen_data', PHP_INT_MAX );
}
add_action( 'current_screen', 'wp_admin_app_show_screen', PHP_INT_MAX, 0 );

/**
 * Lets the routes of the app show all of their screens. They also open from the list of
 * posts, which has a route of its own.
 */
function wp_admin_app_register_screen_routes() {
	foreach ( wp_get_admin_app_screens() as $file => $screen ) {
		// The build registers the first screen of each route.
		if ( 'users.php' !== $file && 'upload.php' !== $file ) {
			$route = 'wp/routes/' . ( $screen['route'] ?? 'admin-screen' );
			wp_register_admin_app_wp_admin_route( "/$file", "$route/content", "$route/route" );
		}
	}
}
add_action( 'admin-app-wp-admin_init', 'wp_admin_app_register_screen_routes', 20 );

/**
 * Prints the styles that hide the classic screen.
 *
 * It keeps its boxes, because scripts measure elements, and skip the ones without a
 * box. The one for passwords turns those off, so that the form does not send them.
 */
function wp_admin_app_print_screen_styles() {
	?>
	<style>
		body.js #wpbody-content > :is(.wrap, .wp-admin-app-content):not(#_):not(#_) {
			display: block;
			position: absolute;
			inset-block-start: 0;
			width: 100%;
			height: 0;
			margin: 0;
			overflow: hidden;
			visibility: hidden;
		}
	</style>
	<?php
}

/**
 * Prints the element that the app renders in.
 */
function wp_admin_app_print_screen() {
	global $pagenow;

	$args = array_filter(
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the name of the screen.
		array_intersect_key( $_GET, array_flip( array( 'taxonomy', 'post_type' ) ) ),
		'is_string'
	);
	wp_admin_app_print_snapshot( add_query_arg( array_map( 'urlencode', $args ), "/$pagenow" ) );
	echo '<div id="admin-app-wp-admin-app" class="boot-layout-container"></div>';
}

/**
 * Prints what the app needs to know about the screen.
 *
 * @global string $pagenow The filename of the current screen.
 * @global string $title   The title of the current screen.
 */
function wp_admin_app_print_screen_data() {
	global $pagenow, $title;

	wp_print_inline_script_tag(
		wp_json_encode(
			array(
				'file'          => $pagenow,
				'title'         => html_entity_decode( wp_strip_all_tags( (string) $title ), ENT_QUOTES, 'UTF-8' ),
				'classicUrl'    => add_query_arg( 'admin_screen', 'classic', remove_query_arg( wp_removable_query_args() ) ),
				'form'          => wp_get_admin_app_form_layout( $pagenow ),
				'items'         => (object) wp_admin_app_get_items( $pagenow ),
				'maxUploadSize' => wp_max_upload_size(),
			),
			JSON_HEX_TAG | JSON_UNESCAPED_SLASHES
		),
		array(
			'type' => 'application/json',
			'id'   => 'wp-admin-app-screen',
		)
	);
}

/**
 * Prints the link from the classic screen to the app, for users who left it.
 */
function wp_admin_app_screen_link() {
	printf(
		'<p><a href="%s">%s</a></p>',
		esc_url( add_query_arg( 'admin_screen', 'app' ) ),
		esc_html__( 'Switch to the new screen' )
	);
}
