<?php
/**
 * Asks for a second factor again, before someone gives another program access to their account.
 *
 * An application password and a connected app get around the second factor of the login. So somebody at an open computer
 * must not be able to create one.
 *
 * And before someone turns two-factor authentication on: with a stolen session, somebody could otherwise set it up with
 * their own phone, and the person could not log in anymore, also not with a new password.
 *
 * @package WordPress
 */

/**
 * Leads to the page that asks for a code, unless the session has had one a short time ago. It exits then.
 *
 * @access private
 *
 * @param string $url Where to go after that.
 */
function _wp_ask_for_two_factor_before( $url ) {
	if ( WP_Two_Factor::is_confirmed( get_current_user_id() ) ) {
		return;
	}

	wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( $url ), site_url( 'wp-login.php?action=confirm_two_factor', 'login' ) ) );
	exit;
}

/**
 * Asks before the page where someone gives an application a password.
 *
 * @access private
 */
function _wp_ask_for_two_factor_before_application() {
	$is_answer = 'POST' === $_SERVER['REQUEST_METHOD'];
	if ( $is_answer && isset( $_POST['reject'] ) ) {
		return;
	}

	$args = array();
	foreach ( array( 'app_name', 'app_id', 'success_url' ) as $name ) {
		if ( ! empty( $_REQUEST[ $name ] ) && is_string( $_REQUEST[ $name ] ) ) {
			$args[ $name ] = rawurlencode( wp_unslash( $_REQUEST[ $name ] ) );
		}
	}
	_wp_ask_for_two_factor_before( add_query_arg( $args, admin_url( 'authorize-application.php' ) ) );
}

/**
 * Asks before the page where someone connects an app.
 *
 * @access private
 *
 * @param WP_User $user The user.
 * @param string  $url  The address of the page.
 */
function _wp_ask_for_two_factor_before_oauth_consent( $user, $url ) {
	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || isset( $_POST['allow'] ) ) {
		_wp_ask_for_two_factor_before( $url );
	}
}

/**
 * Checks if the current user can create an application password, or has to enter a code first.
 *
 * It uses the code up, so it does not belong into a check of permissions, which WordPress runs more than once.
 *
 * A request without a session, such as one with an application password, always needs a code.
 *
 * @access private
 *
 * @param WP_REST_Request $request The request. It can have a code of the app or a recovery code as `two_factor_code`.
 * @return true|WP_Error
 */
function _wp_check_two_factor_for_application_password( $request ) {
	if ( WP_Two_Factor::is_confirmed( get_current_user_id() ) ) {
		return true;
	}

	if ( ! WP_Two_Factor::get_ways( wp_get_current_user() ) ) {
		return new WP_Error( 'two_factor_no_code', WP_Two_Factor::get_text_without_ways(), array( 'status' => 403 ) );
	}

	// Without an app, the page has the passkey.
	$ways = WP_Two_Factor::get_ways( wp_get_current_user() );
	$data = array( 'status' => 403 );
	if ( isset( $ways['passkey'] ) ) {
		$data['url'] = add_query_arg( 'redirect_to', rawurlencode( get_edit_user_link( (int) $request['user_id'] ) . '#application-passwords-section' ), site_url( 'wp-login.php?action=confirm_two_factor', 'login' ) );
	}

	$code   = $request['two_factor_code'];
	$result = is_string( $code ) && '' !== trim( $code )
		? WP_Two_Factor::confirm( wp_get_current_user(), $code )
		: new WP_Error( 'two_factor_needed', __( 'Please confirm that it is you, with a code from your authenticator app or a recovery code.' ) );
	if ( is_wp_error( $result ) ) {
		$result = new WP_Error( $result->get_error_code(), $result->get_error_message(), $data );
	}

	return $result;
}

/**
 * Shows the page that asks for a code, and checks it. It is `wp-login.php?action=confirm_two_factor`.
 *
 * @access private
 */
function _wp_handle_two_factor_confirmation(): never {
	$url = isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ? wp_unslash( $_REQUEST['redirect_to'] ) : '';
	$url = wp_validate_redirect( $url, admin_url() );
	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( wp_login_url( $url ) );
		exit;
	}

	$user = wp_get_current_user();
	if ( WP_Two_Factor::is_confirmed( $user->ID ) ) {
		wp_safe_redirect( $url );
		exit;
	}

	$ways   = WP_Two_Factor::get_ways( $user );
	$way    = isset( $_REQUEST['way'] ) && is_string( $_REQUEST['way'] ) && isset( $ways[ $_REQUEST['way'] ] ) ? $_REQUEST['way'] : array_key_first( $ways );
	$errors = new WP_Error();
	$nonce  = $_POST['_wpnonce'] ?? '';
	if ( $way && 'POST' === $_SERVER['REQUEST_METHOD'] && is_string( $nonce ) && wp_verify_nonce( $nonce, 'confirm_two_factor' ) ) {
		$result = WP_Two_Factor::confirm( $user, WP_Two_Factor::get_posted_code( $way ), 'passkey' === $way ? 'passkey' : '' );
		if ( true === $result ) {
			wp_safe_redirect( $url );
			exit;
		}
		$errors = $result;
	}

	$page = static fn( $way ) => add_query_arg(
		array(
			'way'         => $way,
			'redirect_to' => rawurlencode( $url ),
		),
		site_url( 'wp-login.php?action=confirm_two_factor', 'login' )
	);

	login_header( __( 'Confirm that it is you' ), '', $errors );
	?>

	<form name="loginstepform" id="loginstepform" action="<?php echo esc_url( site_url( 'wp-login.php?action=confirm_two_factor', 'login_post' ) ); ?>" method="post">
		<?php if ( $way ) : ?>
			<p class="login-step-description"><?php _e( 'You are about to give an app access to your account. It will not need your second factor.' ); ?></p>
			<?php WP_Two_Factor::render_step( $user, $way, 'confirm' ); ?>
			<?php wp_nonce_field( 'confirm_two_factor', '_wpnonce', false ); ?>
			<input type="hidden" name="way" value="<?php echo esc_attr( $way ); ?>" />
			<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $url ); ?>" />
			<p class="submit">
				<input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Continue' ); ?>" />
			</p>
		<?php else : ?>
			<p class="login-step-description"><?php echo esc_html( WP_Two_Factor::get_text_without_ways() ); ?></p>
			<p class="submit">
				<a class="button button-primary button-large" href="<?php echo esc_url( wp_logout_url( wp_login_url( $url ) ) ); ?>"><?php _e( 'Log out' ); ?></a>
			</p>
		<?php endif; ?>
	</form>

	<?php if ( count( $ways ) > 1 ) : ?>
		<p class="login-step-ways">
			<?php foreach ( array_diff_key( $ways, array( $way => true ) ) as $name => $other ) : ?>
				<a href="<?php echo esc_url( $page( $name ) ); ?>"><?php echo esc_html( $other['label'] ); ?></a>
			<?php endforeach; ?>
		</p>
	<?php endif; ?>

	<p id="nav">
		<a href="<?php echo esc_url( admin_url() ); ?>"><?php _e( 'Cancel' ); ?></a>
	</p>
	<?php
	login_footer();
	exit;
}

/**
 * Whether the current user has shown who they are, a short time ago, to turn two-factor authentication on, or to
 * reset it for someone else.
 *
 * It lasts an hour, because someone may have to install an app first.
 *
 * @access private
 *
 * @return bool
 */
function _wp_is_identity_confirmed() {
	$session = WP_Session_Tokens::get_instance( get_current_user_id() )->get( wp_get_session_token() );

	return ( $session['identity_confirmed'] ?? 0 ) > time() - HOUR_IN_SECONDS;
}

/**
 * Sends the current user a code by email, because not everybody knows their password.
 *
 * It is in the session, so it does not work in another browser.
 *
 * @access private
 *
 * @return true|WP_Error
 */
function _wp_send_identity_code() {
	$user     = wp_get_current_user();
	$sessions = WP_Session_Tokens::get_instance( $user->ID );
	$session  = $sessions->get( wp_get_session_token() );
	if ( ! $session || ! WP_Login_Limit::take_email( $user ) ) {
		return new WP_Error( 'login_code_emails', __( 'There were too many emails with a code. Please try again in an hour.' ) );
	}

	$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
	$sessions->update(
		wp_get_session_token(),
		array(
			'identity_code' => array(
				'hash'    => wp_fast_hash( $code ),
				'expires' => time() + 10 * MINUTE_IN_SECONDS,
			),
		) + $session
	);

	$site = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
	$sent = wp_mail(
		$user->user_email,
		/* translators: %s: Name of the site. */
		sprintf( __( '[%s] Your code' ), $site ),
		/* translators: 1: Name of the site, 2: A code. */
		sprintf( __( "Someone wants to change two-factor authentication on %1\$s with your account. If it was you, enter this code:\n\n%2\$s\n\nIf it was not you, someone else is logged in to your account. Please change your password now. Do not give the code to anybody." ), $site, $code )
	);

	return $sent ? true : new WP_Error( 'login_code_not_sent', __( 'The email with the code could not be sent.' ) );
}

/**
 * Checks the password of the current user, a code by email or a passkey, and remembers it for this session.
 *
 * @access private
 *
 * @param string $value The password, the code, or the answer of the passkey as JSON.
 * @param string $way   `password`, `email` or `passkey`.
 * @return true|WP_Error
 */
function _wp_confirm_identity( #[\SensitiveParameter] $value, $way ) {
	$value    = trim( $value );
	$user     = wp_get_current_user();
	$sessions = WP_Session_Tokens::get_instance( $user->ID );
	$session  = $sessions->get( wp_get_session_token() );
	if ( ! $session || '' === $value ) {
		return new WP_Error( 'identity_empty', 'email' === $way ? __( 'Please enter the code.' ) : __( 'Please enter your password.' ) );
	}

	$limit = WP_Login_Limit::take( $user );
	if ( is_wp_error( $limit ) ) {
		// The text has markup for the login.
		return new WP_Error( $limit->get_error_code(), wp_strip_all_tags( $limit->get_error_message() ) );
	}

	if ( 'passkey' === $way ) {
		$is_right = true === WP_Two_Factor::check( $user, $value, 'passkey', 'confirm' );
	} elseif ( 'email' === $way ) {
		$code     = $session['identity_code'] ?? array();
		$is_right = ( $code['expires'] ?? 0 ) > time() && wp_verify_fast_hash( preg_replace( '/\s/', '', $value ), $code['hash'] );
	} else {
		// WordPress stores and checks passwords with the slashes that `$_POST` has, but WP-CLI and some plugins do not.
		$is_right = wp_check_password( wp_slash( $value ), $user->user_pass, $user->ID ) || wp_check_password( $value, $user->user_pass, $user->ID );
	}
	if ( ! $is_right ) {
		$messages = array(
			'email'   => __( 'This code is not correct, or it has expired.' ),
			'passkey' => __( 'This passkey could not be checked. Please try again.' ),
		);
		return new WP_Error( 'identity_wrong', $messages[ $way ] ?? __( 'This password is not correct.' ) );
	}

	WP_Login_Limit::clear( $user );
	unset( $session['identity_code'] );
	$sessions->update( wp_get_session_token(), array( 'identity_confirmed' => time() ) + $session );
	return true;
}
