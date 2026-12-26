<?php
/**
 * The login with a passkey, and what the pages with one share.
 *
 * @package WordPress
 */

/**
 * Whether the login offers a passkey. When a site allows only one way to log in, no passkey gets around that.
 *
 * @access private
 */
function _wp_can_log_in_with_passkey(): bool {
	return WP_Passkeys::is_available() && get_site_option( 'passkeys_in_use' ) && null === wp_get_only_login_method();
}

/**
 * Answers the script of a page that needs a challenge. It is `wp-login.php?action=passkey_question`.
 *
 * The page does not have it from the start, because the browser also gets a cookie, and because a login can be open for
 * hours.
 *
 * @access private
 */
function _wp_send_passkey_question(): never {
	$purpose = 'POST' === $_SERVER['REQUEST_METHOD'] ? $_POST['purpose'] ?? '' : '';
	$login   = WP_Pending_Login::get_current();
	// Not before the steps that come first, such as the code by email.
	$step = $login?->get_step()['name'] ?? '';
	$user = match ( $purpose ) {
		'step'              => in_array( $step, array( 'core/two-factor', 'core/two-factor-setup' ), true ) ? $login->user : null,
		'setup'             => 'core/two-factor-setup' === $step ? $login->user : null,
		'create', 'confirm' => is_user_logged_in() ? wp_get_current_user() : null,
		default             => null,
	};
	if ( ! WP_Passkeys::is_available() || ( ! $user && ! ( 'login' === $purpose && _wp_can_log_in_with_passkey() ) ) ) {
		wp_send_json_error( null, 400 );
	}

	wp_send_json_success( WP_Passkeys::get_question( $purpose, $user ) );
}

/**
 * Reads the answer of a passkey from a form.
 *
 * @access private
 *
 * @return array The answer, or an empty array.
 */
function _wp_get_posted_passkey(): array {
	$json   = isset( $_POST['passkey'] ) && is_string( $_POST['passkey'] ) ? wp_unslash( $_POST['passkey'] ) : '';
	$answer = json_decode( $json, true );

	return is_array( $answer ) ? $answer : array();
}

/**
 * Logs someone in with a passkey and without a name or a password. It is `wp-login.php?action=passkey`.
 *
 * Returns only when they are logged in. wp-login.php then does what it does after every login.
 *
 * @access private
 *
 * @return WP_User The user.
 */
function _wp_handle_passkey_login(): WP_User {
	$args = array(
		'redirect_to'     => isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ? wp_unslash( $_REQUEST['redirect_to'] ) : '',
		'interim-login'   => isset( $_REQUEST['interim-login'] ) ? '1' : '',
		'customize-login' => isset( $_REQUEST['customize-login'] ) ? '1' : '',
	);

	$user = _wp_can_log_in_with_passkey()
		? WP_Passkeys::check( _wp_get_posted_passkey(), 'login' )
		: new WP_Error( 'passkey_off', __( 'You can not log in with a passkey here.' ) );
	if ( ! is_wp_error( $user ) ) {
		$user = wp_authenticate_spam_check( $user );
	}
	if ( ! is_wp_error( $user ) ) {
		/** This filter is documented in wp-includes/user.php */
		$user = apply_filters( 'wp_authenticate_user', $user, '' );
	}

	if ( ! $user instanceof WP_User ) {
		$message = is_wp_error( $user ) ? wp_strip_all_tags( $user->get_error_message() ) : __( 'That did not work. Please try again.' );
		$args   += array(
			'login_error'     => $message,
			'login_error_key' => wp_hash( 'login_error|' . $message, 'nonce' ),
		);
		wp_safe_redirect( add_query_arg( urlencode_deep( array_filter( $args ) ), site_url( 'wp-login.php', 'login' ) ) );
		exit;
	}

	// The device has checked the person, so this is both factors. The steps of plugins still show.
	WP_Pending_Login::set_method( $user->ID, 'core/passkey', true );
	wp_set_auth_cookie( $user->ID, ! empty( $_POST['rememberme'] ) );
	if ( WP_Pending_Login::is_held( $user->ID ) ) {
		wp_safe_redirect( _wp_get_login_step_url( $args ) );
		exit;
	}
	_wp_after_login( $user );

	return $user;
}

/**
 * Prints the button for the login. The script shows it when the browser has passkeys.
 *
 * @access private
 *
 * @param bool   $interim_login Whether this is the dialog for a session that has ended.
 * @param string $redirect_to   Where to go after the login, or an empty string.
 */
function _wp_print_passkey_login( $interim_login, $redirect_to ) {
	if ( ! _wp_can_log_in_with_passkey() ) {
		return;
	}
	wp_enqueue_script( 'wp-passkeys' );
	?>
	<form class="passkey-login" action="<?php echo esc_url( site_url( 'wp-login.php?action=passkey', 'login_post' ) ); ?>" method="post" hidden>
		<?php _wp_print_passkey_field( 'login' ); ?>
		<input type="hidden" name="rememberme" value="" />
		<?php if ( $interim_login ) : ?>
			<input type="hidden" name="interim-login" value="1" />
		<?php endif; ?>
		<?php if ( $redirect_to ) : ?>
			<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect_to ); ?>" />
		<?php endif; ?>
		<button type="submit" class="button button-large"><?php _e( 'Use a passkey' ); ?></button>
	</form>
	<?php
}

/**
 * Prints the field that the script fills in before it sends the form.
 *
 * @access private
 *
 * @param string $purpose See WP_Passkeys::get_question().
 */
function _wp_print_passkey_field( $purpose ) {
	wp_enqueue_script( 'wp-passkeys' );
	?>
	<input type="hidden" name="passkey" value="" data-passkey="<?php echo esc_attr( $purpose ); ?>" />
	<p class="passkey-message" role="alert" hidden></p>
	<?php
}

/**
 * Returns the warning for the address of the site: passkeys do not move to another one.
 *
 * @access private
 *
 * @return string The text, or an empty string when nobody has a passkey.
 */
function _wp_get_passkey_address_warning(): string {
	$number = WP_Passkeys::count_users();
	if ( ! $number['all'] ) {
		return '';
	}

	$text = sprintf(
		/* translators: 1: Number of people, 2: A domain, such as example.com. */
		_n( '%1$s person has a passkey for %2$s. It does not work with another domain.', '%1$s people have a passkey for %2$s. These do not work with another domain.', $number['all'] ),
		number_format_i18n( $number['all'] ),
		WP_Passkeys::get_domain()
	);
	if ( $number['second_step'] ) {
		$text .= ' ' . sprintf(
			/* translators: %s: Number of people. */
			_n( 'Be careful: %s person has nothing else as a second step after the password, and then needs a recovery code to log in.', 'Be careful: %s people have nothing else as a second step after the password, and then need a recovery code to log in.', $number['second_step'] ),
			number_format_i18n( $number['second_step'] )
		);
	}

	return $text;
}

/**
 * Asks on the page for a new password if the passkeys should go, because they work without the password.
 *
 * People come here when somebody else was in their account, and could have added one. With two-factor authentication,
 * nobody could do that with only a session, and somebody who can read the emails must not be able to take away the second
 * step here.
 *
 * @access private
 *
 * @param WP_User $user The user.
 */
function _wp_print_passkeys_to_remove( $user ) {
	$passkeys = WP_Two_Factor::is_on( $user->ID ) ? array() : WP_Passkeys::get_all( $user->ID );
	if ( ! $passkeys ) {
		return;
	}
	?>
	<div class="reset-pass-passkeys">
		<p><?php _e( 'Whoever has one of these passkeys can log in without your password:' ); ?></p>
		<ul>
			<?php foreach ( $passkeys as $passkey ) : ?>
				<li>
					<?php
					/* translators: 1: Name of a passkey, 2: Date. */
					echo esc_html( sprintf( __( '%1$s, added on %2$s' ), $passkey['name'], wp_date( get_option( 'date_format' ), $passkey['created'] ) ) );
					?>
				</li>
			<?php endforeach; ?>
		</ul>
		<p>
			<input type="checkbox" name="remove_passkeys" id="remove_passkeys" value="1" checked />
			<label for="remove_passkeys"><?php _e( 'Remove them' ); ?></label>
		</p>
	</div>
	<?php
}

/**
 * Removes the passkeys after a new password, when the person wants that. wp-login.php has checked the link.
 *
 * @access private
 *
 * @param WP_User $user The user.
 */
function _wp_remove_passkeys_after_new_password( $user ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The key of the link is the check.
	if ( ! empty( $_POST['remove_passkeys'] ) && ! WP_Two_Factor::is_on( $user->ID ) && WP_Passkeys::has_any( $user->ID ) ) {
		WP_Two_Factor::reset( $user );
	}
}

/**
 * Returns the sentence that says after a new password which passkeys still work, because people often change it when they
 * are worried.
 *
 * @access private
 *
 * @param WP_User $user The user.
 * @return string The HTML, or an empty string when nobody can log in with one.
 */
function _wp_get_passkeys_after_new_password( WP_User $user ): string {
	$passkeys = null === wp_get_only_login_method() ? WP_Passkeys::get_all( $user->ID ) : array();
	if ( ! $passkeys ) {
		return '';
	}

	return sprintf(
		/* translators: 1: Number of passkeys, 2: Their names. */
		esc_html( _n( '%1$s passkey can still log in: %2$s.', '%1$s passkeys can still log in: %2$s.', count( $passkeys ) ) ),
		number_format_i18n( count( $passkeys ) ),
		esc_html( wp_sprintf( '%l', array_column( $passkeys, 'name' ) ) )
	) . ' <a href="' . esc_url( WP_Two_Factor::get_url() ) . '">' . esc_html( _n( 'Check it', 'Check them', count( $passkeys ) ) ) . '</a>';
}
