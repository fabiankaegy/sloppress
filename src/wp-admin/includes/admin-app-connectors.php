<?php
/**
 * Admin app: the services that this site uses, such as AI providers, with their keys, for Settings → Connections.
 *
 * The keys are settings, and saving one goes through the REST API for settings, which checks and masks them. See
 * `src/wp-includes/connectors.php` and `gutenberg/routes/admin-screen/connections/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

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
 * Returns the services.
 *
 * @return array The data. See `Services` in `gutenberg/routes/admin-screen/connections/types.ts`.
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
		$has_ai     = $has_ai || 'ai_provider' === $connector['type'];
		$auth       = $connector['authentication'];
		$setting    = $auth['settingName'] ?? '';
		$key_source = $auth['keySource'] ?? 'none';
		// Right after someone removed a key, the client for AI still has it.
		$is_connected = ! empty( $auth['isConnected'] ) && 'none' !== $key_source;
		// Only for these, WordPress asks the service.
		$is_checked   = 'ai_provider' === $connector['type'] && ! empty( $plugin['isActivated'] );
		$note         = 'database' === $key_source ? _wp_connectors_get_note( $setting, $is_checked ? $is_connected : null ) : array();
		$person       = ! empty( $note['user'] ) ? get_userdata( $note['user'] ) : false;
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
			'keySource'      => $key_source,
			'isConnected'    => $is_connected,
			// Both are empty for a key from before WordPress noted them.
			'person'         => $person ? wp_admin_app_get_person_of_connection( $person ) : null,
			'connected'      => empty( $note['time'] ) ? '' : wp_date( get_option( 'date_format' ), $note['time'] ),
			'failed'         => empty( $note['failed'] ) ? '' : wp_date( get_option( 'date_format' ), $note['failed'] ),
			'value'          => 'database' === $key_source ? wp_admin_app_get_masked_connector_value( $auth['method'], $setting ) : '',
			// The rest is for the connectors that plugins draw.
			'type'           => $connector['type'],
			'authentication' => $auth,
		);
	}

	$services   = wp_admin_app_get_service_connectors();
	$connectors = array_merge( $services, $connectors );

	$ai_plugin = null;
	if ( $has_ai && ( ! is_plugin_active( 'ai/ai.php' ) || ! array_filter( $connectors, static fn( $connector ) => 'ai_provider' === $connector['type'] && $connector['isConnected'] ) ) ) {
		$ai_plugin = wp_admin_app_get_connector_plugin( 'ai/ai.php', __( 'AI' ), 0 === validate_plugin( 'ai/ai.php' ), is_plugin_active( 'ai/ai.php' ) );
	}
	return array(
		'connectors'     => $connectors,
		'uses'           => wp_admin_app_get_connector_uses(),
		// After a login at a service.
		'open'           => sanitize_key( $_GET['connector'] ?? '' ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only opens a panel.
		'loginProblem'   => wp_get_connector_login_problem(),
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
 * Returns the connectors that answer for their service. WordPress keeps their key, see `wp-includes/connector-services.php`.
 *
 * @access private
 *
 * @return array[] The connectors. See `Connector` in `gutenberg/routes/admin-screen/connections/types.ts`.
 */
function wp_admin_app_get_service_connectors() {
	$connectors = array();
	$abilities  = wp_get_connector_abilities();
	$kinds      = wp_get_connector_kinds();
	foreach ( wp_get_connectors() as $id => $connector ) {
		if ( ! isset( $connector['provides'] ) ) {
			continue;
		}
		$id    = (string) $id;
		$auth  = $connector['authentication'];
		$state = wp_get_connector_state( $id );
		$names = array_unique( array_column( array_intersect_key( $abilities, $connector['provides'] ), 'kind' ) );

		$connectors[] = array(
			'id'             => $id,
			'slug'           => $id,
			'name'           => $connector['name'],
			'description'    => $connector['description'],
			'logoUrl'        => $connector['logo_url'] ?? null,
			'plugin'         => null,
			'method'         => $auth['method'],
			'setting'        => '',
			'credentialsUrl' => $auth['credentials_url'] ?? null,
			'keySource'      => $state['source'],
			'isConnected'    => 'connected' === $state['state'],
			'person'         => null,
			'connected'      => '',
			'failed'         => '',
			'value'          => '',
			'type'           => $connector['type'],
			'authentication' => array( 'method' => $auth['method'] ),
			'service'        => array(
				'state'    => $state['state'],
				'reason'   => $state['reason'],
				'account'  => $state['account'],
				/* translators: %s: Human-readable time difference. */
				'checked'  => $state['checked'] ? sprintf( __( '%s ago' ), human_time_diff( $state['checked'] ) ) : '',
				// The screen asks the service again by itself. One that belongs to another address waits for a person.
				'isOld'    => in_array( $state['state'], array( 'connected', 'unchecked' ), true ) && time() - $state['checked'] > DAY_IN_SECONDS,
				'keyLabel' => $auth['label'] ?? __( 'API key' ),
				'help'     => $auth['help'] ?? '',
				'isFile'   => ! empty( $auth['is_file'] ),
				'login'    => 'oauth' === $auth['method'] ? wp_admin_app_get_connector_login( $id ) : null,
				'warnings' => array_merge( array_values( array_filter( array_column( array_intersect_key( $kinds, array_flip( $names ) ), 'oauth' === $auth['method'] ? 'warning_for_login' : 'warning' ) ) ), array( __( 'AI and apps can search and read there without asking. The service sees what they search for.' ) ) ),
			),
		);
	}
	return $connectors;
}

/**
 * Returns what the screen needs for a service where people log in.
 *
 * @access private
 *
 * @param string $id The ID of the connector.
 * @return array The login. See `Connector` in `gutenberg/routes/admin-screen/connections/types.ts`.
 */
function wp_admin_app_get_connector_login( $id ) {
	$app = WP_Connector_Login::get_app( $id );
	// Many services do not need an app that somebody has registered. When this one does, the first login finds out.
	$can_introduce = isset( wp_get_connector( $id )['authentication']['server'] ) && ! get_option( "wp_connector.needs_app.$id" );
	return array(
		'url'         => $app || $can_introduce ? wp_get_connector_login_url( $id, false ) : '',
		'redirectUrl' => WP_Connector_Login::get_redirect_url( $id ),
		'appId'       => $app['id'] ?? '',
		'appSource'   => $app['source'] ?? ( $can_introduce ? 'service' : 'none' ),
		'isForPeople' => ! empty( wp_get_connector( $id )['authentication']['for_people'] ),
	);
}

/**
 * Stores the app for the login at a service.
 *
 * @param string $id     The ID of the connector.
 * @param string $app_id The ID of the app. Empty to forget it.
 * @param string $secret The secret of the app.
 * @return WP_Error|null An error when that is not possible.
 */
function wp_admin_app_save_connector_app( $id, $app_id, #[SensitiveParameter] $secret ) {
	if ( ! WP_Connector_Login::can_connect( (string) $id, 0 ) ) {
		return new WP_Error( 'no_app', __( 'This connector has no app.' ) );
	}
	WP_Connector_Login::save_app( $id, trim( (string) $app_id ), trim( (string) $secret ) );
	return null;
}

/**
 * Returns what the site does with other services, and which one it has for that.
 *
 * @access private
 *
 * @return array[] The features. See `ServiceUse` in `gutenberg/routes/admin-screen/connections/types.ts`.
 */
function wp_admin_app_get_connector_uses() {
	$uses      = array();
	$abilities = wp_get_connector_abilities();
	$kinds     = wp_get_connector_kinds();
	$choices   = get_option( 'wp_connector.choices', array() );
	foreach ( wp_get_connector_uses() as $name => $use ) {
		$possible = wp_get_connectors_for_use( $name );
		if ( ! $possible && $use['is_optional'] ) {
			continue;
		}
		$found = wp_get_connector_of_use( $name );
		if ( $use['asks_person'] && 'choose' === $found['problem'] ) {
			$found['problem'] = '';
		}
		$kind   = $abilities[ $use['needs'][0] ]['kind'] ?? '';
		$uses[] = array(
			'name'        => $name,
			'label'       => $use['label'],
			'description' => $use['description'],
			'needed'      => $kinds[ $kind ]['needed'] ?? __( 'Needs another service' ),
			'possible'    => $possible,
			'connector'   => $found['id'],
			// Also one that is not connected anymore.
			'chosen'      => $choices[ $name ] ?? '',
			'problem'     => $found['problem'],
			'asksPerson'  => $use['asks_person'],
		);
	}
	return $uses;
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
	$connector = wp_get_connector( $id );
	if ( isset( $connector['provides'] ) ) {
		$result = is_string( $value ) ? wp_connect_connector( $id, $value ) : new WP_Error( 'no_key', __( 'This connector has no key.' ) );
		return is_wp_error( $result ) ? $result : wp_get_connector_state( $id )['state'];
	}
	$auth    = $connector['authentication'] ?? array();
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
 * Registers the functions that the screen calls. See `gutenberg/routes/admin-screen/connections/functions.ts`.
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
		'connectors/check',
		array(
			'callback'            => 'wp_admin_app_check_connectors',
			'permission_callback' => static fn() => current_user_can( 'manage_options' ),
		)
	);
	wp_register_admin_app_function(
		'connectors/save-app',
		array(
			'callback'            => 'wp_admin_app_save_connector_app',
			'permission_callback' => static fn() => current_user_can( 'manage_options' ),
		)
	);
	wp_register_admin_app_function(
		'connectors/choose',
		array(
			'callback'            => 'wp_admin_app_choose_connector',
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

/**
 * Checks connectors again. What is wrong with one is in the data of the screen after that.
 *
 * @param string[] $ids The IDs of the connectors.
 */
function wp_admin_app_check_connectors( $ids ) {
	foreach ( array_slice( (array) $ids, 0, 20 ) as $id ) {
		if ( is_string( $id ) && wp_is_connector_registered( $id ) ) {
			wp_check_connector( $id );
		}
	}
}

/**
 * Chooses the connector for a feature.
 *
 * @param string $name The name of the feature.
 * @param string $id   The ID of the connector.
 * @return WP_Error|null An error when that is not possible.
 */
function wp_admin_app_choose_connector( $name, $id ) {
	return wp_choose_connector( (string) $name, (string) $id ) ? null : new WP_Error( 'no_choice', __( 'This service can not do that. Reload the page.' ) );
}
