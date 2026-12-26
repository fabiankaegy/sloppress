<?php
/**
 * Admin app: the connections to other services, such as AI providers, with their keys, and whether apps may connect to this site.
 *
 * The screen takes the place of the one in `options-connectors.php`. The keys are settings, and saving one
 * goes through the REST API for settings, which checks and masks them. See `src/wp-includes/connectors.php`
 * and `gutenberg/routes/admin-screen/connectors/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Shows the screen in place of the classic one.
 */
function wp_admin_app_add_connectors_page() {
	if ( ! wp_get_admin_app_screens() ) {
		return;
	}
	$hook = wp_register_admin_app_page(
		'connectors',
		array(
			'parent'     => 'options-general.php',
			'file'       => 'options-connectors.php',
			'title'      => __( 'Connectors' ),
			'capability' => 'manage_options',
			'data'       => 'wp_admin_app_get_connectors_screen',
			'script'     => 'wp-admin-app-connectors',
		)
	);
	if ( $hook ) {
		add_action( "load-$hook", 'wp_admin_app_load_connectors_screen' );
	}
}
add_action( 'admin_menu', 'wp_admin_app_add_connectors_page' );

/**
 * Prepares the scripts: the one that installs plugins, and what plugins need to draw their own connectors.
 */
function wp_admin_app_load_connectors_screen() {
	// The scripts of the classic one.
	remove_action( 'admin_enqueue_scripts', 'wp_options_connectors_wp_admin_enqueue_scripts' );

	add_action(
		'admin_enqueue_scripts',
		static function () {
			wp_enqueue_script( 'updates' );
			// Plugins add their connectors to the store of the module `@wordpress/connectors`. It is only in the page
			// when one of theirs needs it. The classic screen had these scripts for them too.
			wp_register_script( 'wp-admin-connectors', false, array( 'wp-components', 'wp-core-data', 'wp-data', 'wp-element', 'wp-i18n', 'wp-notices', 'wp-private-apis', 'wp-theme' ), false, array( 'in_footer' => true ) );
			wp_add_inline_script(
				'wp-admin-connectors',
				'import( "@wordpress/connectors" ).then( ( { privateApis } ) => {
					window.wpConnectors = privateApis;
					window.dispatchEvent( new Event( "wp-connectors" ) );
				}, () => {} );'
			);
			wp_enqueue_script( 'wp-admin-connectors' );
			wp_enqueue_style( 'wp-components' );
		}
	);
	add_action( 'admin_footer', 'wp_print_request_filesystem_credentials_modal' );
	add_action( 'admin_footer', 'wp_print_admin_notice_templates' );
}

/**
 * Returns what the screen shows.
 *
 * @return array The data. See `ConnectorsData` in `gutenberg/routes/admin-screen/connectors/types.ts`.
 */
function wp_admin_app_get_connectors_screen() {
	/** This filter is documented in wp-includes/class-wp-script-modules.php */
	$data        = apply_filters( 'script_module_data_options-connectors-wp-admin', array() ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- The name of the module.
	$can_install = current_user_can( 'install_plugins' ) && empty( $data['isFileModDisabled'] );
	$has_ai      = false;
	$connectors  = array();
	foreach ( $data['connectors'] ?? array() as $id => $connector ) {
		$plugin = $connector['plugin'] ?? null;
		// The classic screen also only has it when it is installed.
		if ( 'akismet' === $id && empty( $plugin['isInstalled'] ) ) {
			continue;
		}
		$has_ai       = $has_ai || 'ai_provider' === $connector['type'];
		$auth         = $connector['authentication'];
		$setting      = $auth['settingName'] ?? '';
		$connectors[] = array(
			'id'             => (string) $id,
			// The name in JavaScript.
			'slug'           => preg_replace( '/[^a-z0-9-_]/i', '-', $id ),
			'name'           => $connector['name'],
			'description'    => $connector['description'],
			'logoUrl'        => $connector['logoUrl'] ?? null,
			'plugin'         => $plugin ? wp_admin_app_get_connector_plugin( $plugin['file'], $connector['name'], ! empty( $plugin['isInstalled'] ), ! empty( $plugin['isActivated'] ) ) : null,
			'method'         => $auth['method'],
			'setting'        => $setting,
			'credentialsUrl' => $auth['credentialsUrl'] ?? null,
			'keySource'      => $auth['keySource'] ?? 'none',
			// Right after someone removed a key, the client for AI still has it.
			'isConnected'    => ! empty( $auth['isConnected'] ) && 'none' !== ( $auth['keySource'] ?? 'none' ),
			'value'          => 'database' === ( $auth['keySource'] ?? '' ) ? wp_admin_app_get_masked_connector_value( $auth['method'], $setting ) : '',
			// The rest is for the connectors that plugins draw.
			'type'           => $connector['type'],
			'authentication' => $auth,
		);
	}

	$ai_plugin = null;
	if ( $has_ai && ( ! is_plugin_active( 'ai/ai.php' ) || ! array_filter( $connectors, static fn( $connector ) => 'ai_provider' === $connector['type'] && $connector['isConnected'] ) ) ) {
		$ai_plugin = wp_admin_app_get_connector_plugin( 'ai/ai.php', __( 'AI' ), 0 === validate_plugin( 'ai/ai.php' ), is_plugin_active( 'ai/ai.php' ) );
	}
	return array(
		'description'    => array(
			'text' => __( 'The keys and passwords for other services. Plugins share them, so you only enter each one once.' ),
			'link' => null,
		),
		'mcp'            => wp_admin_app_get_mcp_settings(),
		'connectors'     => $connectors,
		'aiPlugin'       => $ai_plugin,
		'canInstall'     => $can_install,
		// Why the plugins that are missing have no button.
		'installProblem' => $can_install ? null : ( empty( $data['isFileModDisabled'] )
			? __( 'You do not have permission to install plugins. Please ask a site administrator to install them for you.' )
			: __( 'Plugins cannot be installed here due to your site configuration. Install them manually using your normal deployment workflow.' ) ),
		'searchUrl'      => $can_install ? 'plugin-install.php?s=connector&tab=search&type=tag' : null,
	);
}

/**
 * Returns whether apps may connect to this site, and what they need for that. See `wp-includes/mcp.php`.
 *
 * @access private
 *
 * @return array The data. See `McpData` in `gutenberg/routes/admin-screen/connectors/types.ts`.
 */
function wp_admin_app_get_mcp_settings() {
	// The login of WordPress, or the one of a company.
	$has_login     = wp_get_protected_resource_authorization_servers( array( 'route' => '/wp/v2/mcp' ) );
	$has_passwords = wp_is_application_passwords_available_for_user( get_current_user_id() );
	$passwords_url = admin_url( 'profile.php#application-passwords-section' );
	$apps_url      = menu_page_url( 'connected-apps', false );
	$limits_url    = menu_page_url( 'app-permissions', false );
	$is_on         = wp_is_mcp_enabled();
	$links         = array();
	if ( $apps_url ) {
		$apps_url = add_query_arg( 'view', 'everyone', $apps_url );
		$links[]  = array(
			'label' => __( 'See connected apps' ),
			'href'  => $apps_url,
		);
	}
	if ( $limits_url ) {
		$links[] = array(
			'label' => __( 'Choose what apps may do' ),
			'href'  => $limits_url,
		);
	}
	if ( ! $has_login && $has_passwords ) {
		$links[] = array(
			'label' => __( 'Create an application password' ),
			'href'  => $passwords_url,
		);
	}
	return array(
		'isOn'         => $is_on,
		'url'          => wp_get_mcp_url(),
		'isSecure'     => 'https' === wp_parse_url( wp_get_mcp_url(), PHP_URL_SCHEME ),
		'hasLogin'     => (bool) $has_login,
		'links'        => $links,
		// They work again when someone turns it on.
		'connections'  => ! $is_on ? WP_Connected_Apps::count_connections() : 0,
		'appsUrl'      => $apps_url,
		'passwordsUrl' => $has_passwords ? $passwords_url : '',
	);
}

/**
 * Lets apps connect to the site, or stops all of them.
 *
 * @param mixed $is_on Whether they may.
 */
function wp_admin_app_turn_on_connected_apps( $is_on ) {
	update_option( 'connected_apps_enabled', $is_on ? 1 : 0 );
}

/**
 * Returns the plugin that a connector needs.
 *
 * @access private
 *
 * @param string $file         The file of the plugin, relative to the folder of the plugins.
 * @param string $name         The name to show.
 * @param bool   $is_installed Whether it is installed.
 * @param bool   $is_active    Whether it is active.
 * @return array {
 *     The plugin.
 *
 *     @type string $file        The file.
 *     @type string $slug        The slug in the plugin directory.
 *     @type string $name        The name.
 *     @type string $state       'install', 'activate' or 'active'.
 *     @type bool   $canActivate Whether the user can activate it.
 * }
 */
function wp_admin_app_get_connector_plugin( $file, $name, $is_installed, $is_active ) {
	return array(
		'file'        => $file,
		'slug'        => strtok( basename( $file ) === $file ? basename( $file, '.php' ) : $file, '/' ),
		'name'        => $name,
		'state'       => $is_active ? 'active' : ( $is_installed ? 'activate' : 'install' ),
		'canActivate' => $is_installed ? current_user_can( 'activate_plugin', $file ) : current_user_can( 'activate_plugins' ),
	);
}

/**
 * Returns the stored key without most of it, or the username that belongs to a password.
 *
 * @access private
 *
 * @param string $method  How the connector signs in: 'api_key' or 'application_password'.
 * @param string $setting The name of the setting.
 * @return string The text.
 */
function wp_admin_app_get_masked_connector_value( $method, $setting ) {
	$value = get_option( $setting, '' );
	if ( 'application_password' === $method ) {
		return is_array( $value ) ? (string) ( $value['username'] ?? '' ) : '';
	}
	return is_string( $value ) ? _wp_connectors_mask_api_key( $value ) : '';
}

/**
 * Saves the key of a connector, or removes it.
 *
 * @param string       $id    The ID of the connector.
 * @param string|array $value The key, or the `username` and the `password`. Empty to remove it.
 * @return WP_Error|null An error when that did not work.
 */
function wp_admin_app_save_connector( $id, $value ) {
	$auth    = wp_get_connector( $id )['authentication'] ?? array();
	$setting = $auth['setting_name'] ?? '';
	if ( '' === $setting ) {
		return new WP_Error( 'no_key', __( 'This connector has no key.' ) );
	}
	$is_password = 'application_password' === $auth['method'];
	if ( $is_password ) {
		$value = array(
			'username' => (string) ( $value['username'] ?? '' ),
			'password' => (string) ( $value['password'] ?? '' ),
		);
	}
	$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
	$request->set_param( $setting, $is_password ? $value : (string) $value );
	$response = rest_do_request( $request );
	/** This filter is documented in wp-includes/rest-api/class-wp-rest-server.php */
	$response = apply_filters( 'rest_post_dispatch', $response, rest_get_server(), $request );
	if ( $response->is_error() ) {
		return $response->as_error();
	}
	$saved = $response->get_data()[ $setting ] ?? null;
	if ( null === $saved ) {
		return new WP_Error( 'no_setting', __( 'This connector has no setting for its key. Activate its plugin first.' ) );
	}
	// The API removes a key again when the service does not take it.
	return ! $is_password && '' !== $value && '' === $saved ? new WP_Error( 'invalid_key', __( 'The service did not accept this key.' ) ) : null;
}

/**
 * Registers the functions that the screen calls. See `gutenberg/routes/admin-screen/connectors/functions.ts`.
 */
function wp_admin_app_register_connector_functions() {
	wp_register_admin_app_function(
		'connectors/save',
		array(
			'callback'            => 'wp_admin_app_save_connector',
			'permission_callback' => static fn() => current_user_can( 'manage_options' ),
		)
	);
	wp_register_admin_app_function(
		'connectors/turn-on-apps',
		array(
			'callback'            => 'wp_admin_app_turn_on_connected_apps',
			'permission_callback' => static fn() => current_user_can( 'manage_options' ),
		)
	);
}
add_action( 'admin_init', 'wp_admin_app_register_connector_functions' );
