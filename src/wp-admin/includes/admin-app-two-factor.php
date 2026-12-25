<?php
/**
 * Admin app: two-factor authentication of a user.
 *
 * The profile says whether it is on, and leads to a screen of its own. People set it up for themselves only. Others,
 * who can edit the user, can see what is set up and turn it off, for someone who has lost their phone.
 *
 * What it does is in `src/wp-includes/class-wp-two-factor.php`, and the screen in
 * `gutenberg/routes/admin-screen/two-factor/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds the screen. It is not in the menu, because the profile leads to it.
 */
function wp_admin_app_add_two_factor_page() {
	if ( ! wp_get_admin_app_screens() ) {
		return;
	}
	$parent = current_user_can( 'edit_users' ) ? 'users.php' : 'profile.php';
	wp_register_admin_app_page(
		'two-factor',
		array(
			'parent'     => $parent,
			'title'      => __( 'Two-factor authentication' ),
			'capability' => 'read',
			'data'       => 'wp_admin_app_get_two_factor_screen',
			// Few people open it, and the dashboard does not have to load it.
			'script'     => 'wp-admin-app-two-factor',
		)
	);
	add_action( 'admin_head', static fn() => remove_submenu_page( $parent, 'two-factor' ) );
	add_filter( 'submenu_file', static fn( $file ) => 'two-factor' !== ( $GLOBALS['plugin_page'] ?? '' ) ? $file : ( isset( $_GET['user_id'] ) ? 'users.php' : 'profile.php' ) );
}
add_action( 'admin_menu', 'wp_admin_app_add_two_factor_page' );

/**
 * Registers the functions of the screen.
 */
function wp_admin_app_register_two_factor_functions() {
	$functions = array(
		'start'        => 'wp_admin_app_start_two_factor_app',
		'confirm-app'  => 'wp_admin_app_confirm_two_factor_app',
		'create-codes' => 'wp_admin_app_create_recovery_codes',
		'turn-off'     => 'wp_admin_app_turn_two_factor_off',
		'confirm'      => 'wp_admin_app_confirm_two_factor',
		'send-code'    => '_wp_send_identity_code',
	);
	foreach ( $functions as $name => $callback ) {
		wp_register_admin_app_function(
			"two-factor/$name",
			array(
				'callback'            => $callback,
				'permission_callback' => 'is_user_logged_in',
			)
		);
	}

	wp_register_admin_app_function(
		'two-factor/reset',
		array(
			'callback'            => 'wp_admin_app_reset_two_factor',
			'permission_callback' => static fn( $user_id = 0 ) => is_int( $user_id ) && get_current_user_id() !== $user_id && current_user_can( 'edit_user', $user_id ),
		)
	);
}
add_action( 'admin_init', 'wp_admin_app_register_two_factor_functions' );

/**
 * Returns the user that the screen is about, or null when the current user can not see them.
 *
 * @return WP_User|null The user.
 */
function wp_admin_app_get_two_factor_user() {
	$user_id = isset( $_GET['user_id'] ) && is_string( $_GET['user_id'] ) ? (int) $_GET['user_id'] : get_current_user_id();
	$user    = get_userdata( $user_id );
	return $user && ( get_current_user_id() === $user_id || current_user_can( 'edit_user', $user_id ) ) ? $user : null;
}

/**
 * Returns what the screen shows.
 *
 * @return array The data. See `TwoFactorData` in `gutenberg/routes/admin-screen/two-factor/types.ts`.
 */
function wp_admin_app_get_two_factor_screen() {
	$user = wp_admin_app_get_two_factor_user();
	if ( ! $user ) {
		wp_die( __( 'Sorry, you are not allowed to edit this user.' ), 403 );
	}
	$is_self = get_current_user_id() === $user->ID;
	$state   = WP_Two_Factor::get_state( $user->ID );
	$date    = static fn( $time ) => $time ? wp_date( __( 'F j, Y' ), $time ) : '';

	return array(
		'title'       => __( 'Two-factor authentication' ),
		'parent'      => array(
			'label' => $is_self ? __( 'Profile' ) : $user->display_name,
			'url'   => $is_self ? self_admin_url( 'profile.php' ) : get_edit_user_link( $user->ID ),
		),
		'userId'      => $user->ID,
		'userName'    => $user->display_name,
		'isSelf'      => $is_self,
		'isConfirmed' => ! _wp_admin_app_check_two_factor_session( true ),
		// Someone who turns it on has no code yet.
		'hasFactor'   => WP_Two_Factor::is_on( get_current_user_id() ),
		// What to do when there is no code to confirm it with.
		'noCode'      => WP_Two_Factor::is_on( get_current_user_id() ) && ! WP_Two_Factor::get_ways( wp_get_current_user() ) ? array(
			'text' => WP_Two_Factor::get_text_without_ways(),
			'url'  => html_entity_decode( wp_logout_url( wp_login_url( self_admin_url( 'profile.php?page=two-factor' ) ) ) ),
		) : null,
		'problem'     => $is_self ? WP_Two_Factor::get_problem( $user->ID ) : '',
		'app'         => $state['app'] ? array(
			'created'  => $date( $state['app']['created'] ),
			// For others, this would be the time of the last login.
			'used'     => $is_self && $state['app']['used'] ? human_time_diff( $state['app']['used'] ) : '',
			'isBroken' => $state['app']['isBroken'],
		) : null,
		'recovery'    => $state['recovery'] ? array( 'created' => $date( $state['recovery']['created'] ) ) + $state['recovery'] : null,
	);
}

/**
 * Starts to set up an app.
 *
 * @return array The secret, and the QR code as an SVG image.
 */
function wp_admin_app_start_two_factor_app() {
	$app = WP_Two_Factor::start_app( wp_get_current_user() );

	return array(
		'secret' => $app['secret'],
		'uri'    => $app['uri'],
		'image'  => WP_QR_Code::get_svg( $app['uri'], __( 'QR code for your authenticator app' ) ),
	);
}

/**
 * Returns an error when the session has had no second factor for some time.
 *
 * @param bool $is_setup Optional. Whether someone without a second factor has to show who they are in another way: before
 *                       they turn it on, or reset it for someone else. Default false.
 * @return WP_Error|null
 */
function _wp_admin_app_check_two_factor_session( $is_setup = false ) {
	$user_id = get_current_user_id();

	return WP_Two_Factor::is_confirmed( $user_id ) && ( ! $is_setup || WP_Two_Factor::is_on( $user_id ) || _wp_is_identity_confirmed() )
		? null
		: new WP_Error( 'two_factor_not_confirmed', __( 'Please confirm that it is you first. Reload the page.' ) );
}

/**
 * Turns the app on. Everywhere else, the user has to log in again.
 *
 * @param string $code A code of the app.
 * @return string[]|WP_Error New recovery codes, when there were none.
 */
function wp_admin_app_confirm_two_factor_app( $code ) {
	$error = _wp_admin_app_check_two_factor_session( true );
	if ( $error ) {
		return $error;
	}

	$user   = wp_get_current_user();
	$result = WP_Two_Factor::confirm_app( $user, is_string( $code ) ? $code : '' );
	if ( ! is_wp_error( $result ) ) {
		WP_Two_Factor::confirm_session( $user );
		wp_destroy_other_sessions();
	}
	return $result;
}

/**
 * Creates new recovery codes.
 *
 * @return string[]|WP_Error The codes.
 */
function wp_admin_app_create_recovery_codes() {
	$user_id = get_current_user_id();
	if ( ! WP_Two_Factor::is_on( $user_id ) ) {
		return new WP_Error( 'two_factor_off', __( 'Please set up an authenticator app first.' ) );
	}
	$error = _wp_admin_app_check_two_factor_session();
	return $error ? $error : WP_Two_Factor::create_recovery_codes( $user_id );
}

/**
 * Turns two-factor authentication off for the current user.
 *
 * @return bool|WP_Error
 */
function wp_admin_app_turn_two_factor_off() {
	$error = _wp_admin_app_check_two_factor_session();
	if ( $error ) {
		return $error;
	}
	WP_Two_Factor::turn_off( wp_get_current_user() );
	return true;
}

/**
 * Confirms that it is the user, with a code. Someone without a second factor uses their password or a code by email.
 *
 * @param string $value A code of the app, a recovery code, the password, or the code by email.
 * @param string $way   Optional. `password` or `email`, for someone without a second factor. Default 'password'.
 * @return bool|WP_Error
 */
function wp_admin_app_confirm_two_factor( #[\SensitiveParameter] $value, $way = 'password' ) {
	$value = is_string( $value ) ? $value : '';

	return WP_Two_Factor::is_on( get_current_user_id() )
		? WP_Two_Factor::confirm( wp_get_current_user(), $value )
		: _wp_confirm_identity( $value, 'email' === $way ? 'email' : 'password' );
}

/**
 * Turns two-factor authentication off for another user.
 *
 * @param int $user_id The user.
 * @return bool|WP_Error
 */
function wp_admin_app_reset_two_factor( $user_id ) {
	$user  = get_userdata( $user_id );
	$error = $user ? _wp_admin_app_check_two_factor_session( true ) : new WP_Error( 'user_unknown', __( 'This user does not exist anymore.' ) );
	if ( $error ) {
		return $error;
	}
	WP_Two_Factor::turn_off( $user );
	return true;
}

/**
 * Prints the row in the form of a user that says whether it is on.
 *
 * @param WP_User $user The user.
 */
function wp_two_factor_setting_row( $user ) {
	// The screen is only in the app.
	if ( ! wp_get_admin_app_screens() ) {
		return;
	}
	$is_self = get_current_user_id() === $user->ID;
	$is_on   = WP_Two_Factor::is_on( $user->ID );
	$url     = WP_Two_Factor::get_url( $is_self ? 0 : $user->ID );
	?>
<tr class="user-two-factor-wrap">
	<th scope="row"><?php _e( 'Two-factor authentication' ); ?></th>
	<td>
		<p><span class="admin-app__badge"><?php echo esc_html( $is_on ? __( 'Enabled' ) : __( 'Disabled' ) ); ?></span></p>
		<a class="button" href="<?php echo esc_url( $url ); ?>">
			<?php
			if ( ! $is_self ) {
				_e( 'View' );
			} else {
				echo esc_html( $is_on ? __( 'Manage' ) : __( 'Set up' ) );
			}
			?>
		</a>
		<p class="description">
			<?php echo esc_html( $is_self ? __( 'Asks for a code from your phone after the password, so that a stolen password is not enough.' ) : __( 'Asks for a code from their phone after the password.' ) ); ?>
		</p>
	</td>
</tr>
	<?php
}
