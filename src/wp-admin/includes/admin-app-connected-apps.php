<?php
/**
 * Admin app: the screen Users → Connected apps, and the row for it in the profile.
 *
 * Everyone sees the apps that they have connected with their own account. Administrators also see those of all
 * others, and turn the feature on and off. The connections are in `wp-includes/class-wp-connected-apps.php`,
 * and the component is in `gutenberg/routes/admin-screen/connected-apps/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/** How many connections the screen shows. */
const WP_ADMIN_APP_MAX_CONNECTIONS = 500;

/**
 * Adds the screen to the menu.
 */
function wp_admin_app_add_connected_apps_page() {
	if ( ! wp_is_oauth_server_enabled() && ! current_user_can( 'manage_options' ) ) {
		return;
	}
	wp_register_admin_app_page(
		'connected-apps',
		array(
			'parent'     => 'users.php',
			'title'      => __( 'Connected apps' ),
			'capability' => 'read',
			'script'     => 'wp-admin-app-connect',
			'data'       => 'wp_admin_app_get_connected_apps_screen',
		)
	);
}
add_action( 'admin_menu', 'wp_admin_app_add_connected_apps_page' );

/**
 * Registers what the screen can change.
 */
function wp_admin_app_register_connected_apps_functions() {
	wp_register_admin_app_function(
		'connected-apps/end',
		array(
			'callback'            => 'wp_admin_app_end_connections',
			// The function only ends connections that the user can see.
			'permission_callback' => static fn() => current_user_can( 'read' ),
		)
	);
	wp_register_admin_app_function(
		'connected-apps/stop',
		array(
			'callback'            => static function () {
				update_option( 'connected_apps_enabled', 0 );
			},
			'permission_callback' => static fn() => current_user_can( 'manage_options' ),
		)
	);
}
add_action( 'admin_init', 'wp_admin_app_register_connected_apps_functions' );

/**
 * Returns the data of the screen.
 *
 * @return array {
 *     The data.
 *
 *     @type bool    $isOn        Whether apps may connect.
 *     @type bool    $isSupported Whether the site has an encrypted connection.
 *     @type bool    $canManage   Whether the user can turn it on and off, and end the connections of others.
 *     @type string  $limitsUrl   The screen with what apps may do. Empty when the user can not open it.
 *     @type bool    $isEveryone  Whether these are the connections of everyone.
 *     @type int     $total       How many connections there are.
 *     @type int     $stopped     How many connections of everyone work again when it is turned on.
 *     @type string  $passwordUrl Where the user finds their application passwords. Empty when there are none.
 *     @type array[] $connections The newest connections.
 *     @type array   $guide       How to connect an app, while that is possible. See wp_admin_app_get_connect_app_guide().
 * }
 */
function wp_admin_app_get_connected_apps_screen() {
	$can_manage = current_user_can( 'manage_options' );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what is shown.
	$is_everyone = $can_manage && 'everyone' === ( $_GET['view'] ?? '' );
	$found       = WP_Connected_Apps::get_connections(
		array(
			'user_id' => $is_everyone ? 0 : get_current_user_id(),
			'number'  => WP_ADMIN_APP_MAX_CONNECTIONS,
		)
	);
	cache_users( wp_list_pluck( $found, 'user_id' ) );

	$connections = array();
	// A feature can be missing only while connected apps are off.
	$missing = wp_can_apps_connect() ? __( 'Not available anymore' ) : __( 'Not available now' );
	foreach ( $found as $connection ) {
		$user     = get_userdata( $connection['user_id'] );
		$resource = wp_get_protected_resource_for_url( $connection['resource'] );
		if ( '' !== $connection['host'] ) {
			$origin = $connection['host'];
		} elseif ( '' !== $connection['return_to'] ) {
			/* translators: %s: A host, such as example.com. */
			$origin = sprintf( __( '%s, name not checked' ), $connection['return_to'] );
		} else {
			$origin = __( 'App on a device, name not checked' );
		}
		$app           = array(
			'type' => 'app',
			'id'   => $connection['client'],
			'name' => $connection['name'],
		);
		$access        = wp_get_app_access_summary( $user ? $user : new WP_User(), $app, $connection['scopes'] );
		$connections[] = array(
			'id'          => $connection['id'],
			'client'      => $connection['client'],
			'name'        => $connection['name'],
			'origin'      => $origin,
			'person'      => $user ? $user->display_name : '',
			'allowed'     => $access['can'],
			'asks'        => $access['asks'],
			'limits'      => $access['reasons'],
			'uses'        => $resource ? $resource['title'] : $missing,
			'used'        => $connection['used'],
			/* translators: %s: Time since the app was active, such as "2 hours". */
			'usedText'    => time() - $connection['used'] < HOUR_IN_SECONDS ? __( 'Within the last hour' ) : sprintf( __( '%s ago' ), human_time_diff( $connection['used'] ) ),
			'created'     => $connection['created'],
			'createdText' => wp_date( get_option( 'date_format' ), $connection['created'] ),
			'ends'        => $connection['ends'],
			'endsText'    => wp_date( get_option( 'date_format' ), $connection['ends'] ),
		);
	}

	$total       = $is_everyone ? WP_Connected_Apps::count_connections() : count( $connections );
	$description = __( 'Apps that use this site with your account.' );
	if ( $is_everyone ) {
		$description = __( 'Apps that use this site with the account of a person.' );
	}
	// The other direction is on another screen, and people look for it here.
	$link = $can_manage ? array(
		'text'     => __( 'See the services that this site uses' ),
		'url'      => 'options-connectors.php',
		'isScreen' => true,
	) : null;
	if ( ! wp_can_apps_connect() && $total ) {
		$description = __( 'Connected apps are off. These connections work again when they are turned on, unless you end them.' );
		$link        = null;
		if ( $can_manage ) {
			$link = array(
				'text'     => __( 'Turn on' ),
				'url'      => 'options-connectors.php',
				'isScreen' => true,
			);
		}
	} elseif ( $total > WP_ADMIN_APP_MAX_CONNECTIONS ) {
		$link = null;
		/* translators: %s: Number of connections. */
		$description = sprintf( __( 'These are the newest %s connections. The others are in the profile of each person.' ), number_format_i18n( WP_ADMIN_APP_MAX_CONNECTIONS ) );
	}

	return array(
		'description' => array(
			'text' => $description,
			'link' => $link,
		),
		'isOn'        => wp_can_apps_connect(),
		// Some apps look for the login at an address that only exists with another structure.
		'permalinks'  => $can_manage && wp_can_apps_connect() && ! get_option( 'permalink_structure' ) ? admin_url( 'options-permalink.php' ) : '',
		'isSupported' => wp_is_oauth_server_supported(),
		'canManage'   => $can_manage,
		'limitsUrl'   => $can_manage && isset( wp_get_admin_app_pages()['app-permissions'] ) ? menu_page_url( 'app-permissions', false ) : '',
		'isEveryone'  => $is_everyone,
		'total'       => $total,
		'stopped'     => $can_manage && ! wp_can_apps_connect() ? WP_Connected_Apps::count_connections() : 0,
		'passwordUrl' => wp_is_application_passwords_available_for_user( get_current_user_id() ) ? admin_url( 'profile.php#application-passwords-section' ) : '',
		'connections' => $connections,
		'guide'       => wp_can_apps_connect() ? wp_admin_app_get_connect_app_guide() : null,
	);
}

/**
 * Ends connections: own ones, or for administrators those of anyone on this site.
 *
 * @param mixed $ids The IDs.
 * @return true|WP_Error True, or an error when one of them is still there.
 */
function wp_admin_app_end_connections( $ids ) {
	$user_id = current_user_can( 'manage_options' ) ? 0 : get_current_user_id();
	$is_ended = true;
	foreach ( array_filter( (array) $ids, 'is_int' ) as $id ) {
		// It is also gone when someone else was faster.
		$is_ended = ( WP_Connected_Apps::end( $id, $user_id ) || ! get_metadata_by_mid( 'user', $id ) ) && $is_ended;
	}
	// Such as when somebody is not an administrator anymore. The app still works then.
	return $is_ended ? true : new WP_Error( 'connection_not_ended', __( 'Reload the page to see which apps are still connected.' ), array( 'status' => 403 ) );
}

/**
 * Prints the row of the profile that leads to the screen.
 *
 * @param WP_User $user The user.
 */
function wp_admin_app_print_connected_apps_row( $user ) {
	if ( ! wp_is_oauth_server_enabled() ) {
		return;
	}
	$is_own = get_current_user_id() === $user->ID;
	if ( ! $is_own && ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$names = array_unique( wp_list_pluck( WP_Connected_Apps::get_connections( array( 'user_id' => $user->ID ) ), 'name' ) );
	$url   = add_query_arg( $is_own ? array() : array( 'view' => 'everyone' ), menu_page_url( 'connected-apps', false ) );
	?>
	<tr class="user-connected-apps-wrap" id="connected-apps">
		<th><?php esc_html_e( 'Connected apps' ); ?></th>
		<td>
			<p><?php echo $names ? esc_html( wp_sprintf( '%l', $names ) ) : esc_html__( 'No app uses this account.' ); ?></p>
			<p><a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Manage connected apps' ); ?></a></p>
		</td>
	</tr>
	<?php
}
