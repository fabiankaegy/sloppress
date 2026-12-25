<?php
/**
 * Asks for a second factor again, before someone gives another program access to their account.
 *
 * An application password and a connected app get around the second factor of the login. So somebody at an open computer
 * must not be able to create one.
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

	$code   = $request['two_factor_code'];
	$result = is_string( $code ) && '' !== trim( $code )
		? WP_Two_Factor::confirm( wp_get_current_user(), $code )
		: new WP_Error( 'two_factor_needed', __( 'Please confirm that it is you, with a code from your authenticator app or a recovery code.' ) );
	if ( is_wp_error( $result ) ) {
		$result = new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 403 ) );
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
		$code   = $_POST[ 'recovery' === $way ? 'recovery_code' : 'two_factor_code' ] ?? '';
		$result = WP_Two_Factor::confirm( $user, is_string( $code ) ? wp_unslash( $code ) : '' );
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
			<?php WP_Two_Factor::render_step( $user, $way ); ?>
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
