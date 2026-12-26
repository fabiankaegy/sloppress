<?php
/**
 * Admin app: the screen Settings → App permissions, with its data and changes.
 *
 * It says what apps and AIs may do for the people of this site. The rules are in `wp-includes/ability-access.php`, and
 * the component is in `gutenberg/routes/admin-screen/app-permissions/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds the screen to the menu.
 */
function wp_admin_app_add_app_permissions_page() {
	wp_register_admin_app_page(
		'app-permissions',
		array(
			'parent'     => 'options-general.php',
			'title'      => __( 'App permissions' ),
			'capability' => 'manage_options',
			'data'       => 'wp_admin_app_get_app_permissions_screen',
			'script'     => 'wp-admin-app-permissions',
			// After General, Site Facts and Connectors.
			'position'   => 3,
		)
	);
}
add_action( 'admin_menu', 'wp_admin_app_add_app_permissions_page', 11 );

/**
 * Says next to the application passwords what the limits of apps do not stop.
 *
 * @access private
 */
function wp_admin_app_print_password_hint() {
	$url = current_user_can( 'manage_options' ) ? menu_page_url( 'app-permissions', false ) : '';
	echo '<p class="description">';
	echo esc_html__( 'An app with an application password can do everything that this account can do over the REST API, and with an administrator even install plugins. Limits for apps do not stop it.' );
	if ( $url ) {
		printf( ' <a href="%s">%s</a>', esc_url( $url ), esc_html__( 'App permissions' ) );
	}
	echo '</p>';
}
add_action( 'wp_create_application_password_form', 'wp_admin_app_print_password_hint' );

/**
 * Registers what the screen can do.
 */
function wp_admin_app_register_app_permissions_functions() {
	foreach ( array( 'save', 'explain' ) as $action ) {
		wp_register_admin_app_function(
			"app-permissions/$action",
			array(
				'callback'            => "wp_admin_app_{$action}_app_permissions",
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
			)
		);
	}
}
add_action( 'admin_init', 'wp_admin_app_register_app_permissions_functions' );

/**
 * Returns the data of the screen.
 *
 * @return array The data. See `AppPermissionsData` in `gutenberg/routes/admin-screen/app-permissions/types.ts`.
 */
function wp_admin_app_get_app_permissions_screen() {
	$settings  = wp_get_ability_access_settings();
	$get_part  = static fn( $part ) => array_map( static fn( $values ) => (object) $values, $part ?? array( 'groups' => array(), 'abilities' => array() ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
	$abilities = array();
	foreach ( wp_get_abilities() as $name => $ability ) {
		$category    = wp_get_ability_category( $ability->get_category() );
		$abilities[] = array(
			'name'       => $name,
			'label'      => $ability->get_label(),
			'group'      => wp_get_ability_group( $ability ),
			'category'   => $category ? $category->get_label() : '',
			'cases'      => _wp_get_ability_cases( $ability ),
			'isDeclared' => $ability->declares_effects(),
		);
	}

	$people = array(
		array(
			'scope'       => 'everyone',
			'id'          => '',
			'name'        => __( 'Everyone' ),
			'section'     => __( 'Default' ),
			'hasPassword' => false,
			'about'       => __( 'All roles that have no choice of their own' ),
			'settings'    => $get_part( $settings['everyone'] ),
			'default'     => WP_ABILITY_DEFAULT_CHOICE,
			'cannot'      => array(),
		),
	);
	foreach ( wp_roles()->roles as $id => $role ) {
		$user   = wp_admin_app_get_user_of_role( $id );
		$cannot = array();
		foreach ( wp_get_abilities() as $name => $ability ) {
			foreach ( _wp_get_possible_ability_groups( $ability ) as $group ) {
				if ( ! _wp_can_use_ability( $user, $ability, $group ) ) {
					$cannot[] = "$name:$group";
				}
			}
		}
		$people[] = array(
			'scope'       => 'roles',
			'id'          => (string) $id,
			'name'        => translate_user_role( $role['name'] ),
			'section'     => __( 'Roles' ),
			'hasPassword' => false,
			'about'       => '',
			'settings'    => $get_part( $settings['roles'][ $id ] ?? null ),
			'default'     => WP_ABILITY_DEFAULT_CHOICE,
			'cannot'      => $cannot,
		);
	}
	$people[] = array(
		'scope'       => 'apps',
		'id'          => WP_ABILITY_SITE_AI,
		'name'        => __( 'AI features of this site' ),
		'section'     => __( 'Apps' ),
		'hasPassword' => false,
		'about'       => __( 'Such as an assistant in the admin' ),
		'settings'    => $get_part( $settings['apps'][ WP_ABILITY_SITE_AI ] ?? null ),
		'default'     => '',
		'cannot'      => array(),
	);
	$people[] = array(
		'scope'       => 'apps',
		'id'          => WP_ABILITY_OTHER_APPS,
		'name'        => __( 'All other apps' ),
		'section'     => __( 'Apps' ),
		'hasPassword' => false,
		'about'       => __( 'Also those that connect later' ),
		'settings'    => $get_part( $settings['apps'][ WP_ABILITY_OTHER_APPS ] ?? null ),
		'default'     => '',
		'cannot'      => array(),
	);
	foreach ( wp_admin_app_get_connected_apps() as $id => $app ) {
		$people[] = array(
			'scope'       => 'apps',
			'id'          => (string) $id,
			'name'        => '' === $app['name'] ? __( 'Unknown app' ) : $app['name'],
			'section'     => __( 'Apps' ),
			'hasPassword' => ! empty( $app['has_password'] ),
			'about'       => implode( ', ', array_slice( $app['people'], 0, 3 ) ) . ( count( $app['people'] ) > 3 ? '…' : '' ),
			'settings'    => $get_part( $settings['apps'][ $id ] ?? null ),
			'default'     => '',
			'cannot'      => array(),
		);
	}

	$choices = array();
	foreach ( wp_get_ability_access_choices() as $id => $choice ) {
		$choices[] = array( 'id' => $id ) + $choice;
	}
	$groups = array();
	foreach ( wp_get_ability_groups() as $id => $label ) {
		$groups[] = compact( 'id', 'label' );
	}

	// One switch for both ways to connect an app.
	$has_switch = function_exists( 'wp_get_mcp_url' ) || function_exists( 'wp_is_oauth_server_enabled' );

	return array(
		'people'     => $people,
		'choices'    => $choices,
		'groups'     => $groups,
		'abilities'  => $abilities,
		// It lists the connections and ends them. This screen only has their limits.
		'appsUrl'    => isset( wp_get_admin_app_pages()['connected-apps'] ) ? menu_page_url( 'connected-apps', false ) : '',
		'switchUrl'  => $has_switch ? admin_url( 'options-connectors.php' ) : '',
		'areAppsOff' => $has_switch && ! get_option( 'connected_apps_enabled' ),
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what is open.
		'open'       => isset( $_GET['who'] ) && is_string( $_GET['who'] ) ? wp_unslash( $_GET['who'] ) : null,
	);
}

/**
 * Returns a user that has nothing but one role, to find out what the role can do.
 *
 * @access private
 *
 * @param string $role The name of the role.
 * @return WP_User The user, who does not exist.
 */
function wp_admin_app_get_user_of_role( $role ) {
	$user = new WP_User();
	// Not 0, because WordPress takes that for the current user when it looks for a super admin.
	$user->ID      = -1;
	$user->roles   = array( $role );
	$user->allcaps = get_role( $role )->capabilities;
	return $user;
}

/**
 * Returns the apps that people of this site have connected.
 *
 * @access private
 *
 * @return array[] The apps, by the ID that their settings have, each with a `name` and its `people`.
 */
function wp_admin_app_get_connected_apps() {
	$apps  = array();
	$users = get_users(
		array(
			'meta_key'     => WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS,
			'meta_compare' => 'EXISTS',
			'number'       => 200,
		)
	);
	foreach ( $users as $user ) {
		foreach ( WP_Application_Passwords::get_user_application_passwords( $user->ID ) as $password ) {
			$id                                 = $password['uuid'];
			$apps[ $id ]['name']                = $apps[ $id ]['name'] ?? $password['name'];
			$apps[ $id ]['has_password']        = true;
			$apps[ $id ]['people'][ $user->ID ] = $user->display_name;
		}
	}

	foreach ( WP_Connected_Apps::get_connections( array( 'number' => 1000 ) ) as $connection ) {
		$user = get_userdata( $connection['user_id'] );
		if ( $user ) {
			$id                                 = $connection['client'];
			$apps[ $id ]['name']                = $apps[ $id ]['name'] ?? $connection['name'];
			$apps[ $id ]['people'][ $user->ID ] = $user->display_name;
		}
	}

	/**
	 * Filters the apps that can have limits of their own.
	 *
	 * @param array[] $apps The apps, by the `id` that wp_get_ability_callers() has for them. Each has a `name`, and the
	 *                      names of its `people`.
	 */
	return apply_filters( 'wp_connected_apps', $apps );
}

/**
 * Saves the choices for somebody.
 *
 * @param mixed $scope    'everyone', 'roles' or 'apps'.
 * @param mixed $id       The role or the app. An empty string for everyone.
 * @param mixed $settings The `groups` and `abilities` that changed.
 * @throws RuntimeException When there is no such role or app.
 */
function wp_admin_app_save_app_permissions( $scope, $id, $settings ) {
	$exists = 'everyone' === $scope
		|| ( 'roles' === $scope && is_string( $id ) && wp_roles()->is_role( $id ) )
		|| ( 'apps' === $scope && is_string( $id ) && ( in_array( $id, array( WP_ABILITY_OTHER_APPS, WP_ABILITY_SITE_AI ), true ) || isset( wp_admin_app_get_connected_apps()[ $id ] ) ) );
	if ( ! $exists ) {
		throw new RuntimeException( 'There is no such role or app.' );
	}
	$settings = array_map( static fn( $values ) => (array) $values, array_intersect_key( (array) $settings, array_flip( array( 'groups', 'abilities' ) ) ) );
	wp_update_ability_access_settings( $scope, 'everyone' === $scope ? '' : $id, $settings );
}

/**
 * Says why apps of somebody can or can not use an ability.
 *
 * @param mixed $scope 'everyone', 'roles' or 'apps'.
 * @param mixed $id    The role or the app.
 * @param mixed $name  The name of the ability.
 * @return array[] The answer for each case, with its `label`, `access`, and the `reason`.
 */
function wp_admin_app_explain_app_permissions( $scope, $id, $name ) {
	$ability = is_string( $name ) && wp_has_ability( $name ) ? wp_get_ability( $name ) : null;
	if ( ! $ability ) {
		return array();
	}
	$is_role = 'roles' === $scope && is_string( $id ) && wp_roles()->is_role( $id );
	$caller  = array( 'type' => WP_ABILITY_SITE_AI === $id ? 'ai' : 'app' );
	if ( 'app' === $caller['type'] && 'apps' === $scope && is_string( $id ) ) {
		$caller += array(
			'id'   => $id,
			'name' => WP_ABILITY_OTHER_APPS === $id ? __( 'All other apps' ) : ( wp_admin_app_get_connected_apps()[ $id ]['name'] ?? '' ),
		);
	}
	$user = $is_role ? wp_admin_app_get_user_of_role( $id ) : null;
	return array_map(
		static function ( $case ) use ( $ability, $user, $caller, $scope ) {
			$group = $case['group'];
			if ( $user && ! _wp_can_use_ability( $user, $ability, $group ) ) {
				$capabilities = array_merge( $ability->get_required_capabilities(), _wp_get_ability_capabilities( $ability, $group ) );
				return array(
					'label'  => $case['label'],
					'access' => 'off',
					'reason' => sprintf(
						/* translators: %s: Names of capabilities, such as "edit_posts". */
						__( 'The role does not have the rights in WordPress. It needs: %s.' ),
						implode( ', ', $capabilities )
					),
				);
			}
			return array( 'label' => $case['label'] ) + _wp_get_ability_limit(
				$ability,
				null,
				array(
					'roles'   => $user ? $user->roles : array(),
					'callers' => array( $caller ),
					'effects' => $case['effects'],
					'group'   => $group,
					'level'   => 'apps' === $scope ? 'app' : '',
				)
			);
		},
		_wp_get_ability_cases( $ability )
	);
}
