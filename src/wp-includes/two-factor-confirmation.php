<?php
/**
 * Asks for a second factor again, before someone gives another program access to their account.
 *
 * An application password and a connected app get around the second factor of the login. So somebody at an open computer
 * must not be able to create one. Without a second factor, they would get around the confirmation for a new password or
 * email address with it, so that needs one too.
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

	wp_safe_redirect( _wp_get_confirmation_url( $url ) );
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
	$url = add_query_arg( $args, admin_url( 'authorize-application.php' ) );
	if ( WP_Two_Factor::is_on( get_current_user_id() ) ) {
		_wp_ask_for_two_factor_before( $url );
	} elseif ( ! _wp_is_account_confirmed() ) {
		wp_safe_redirect( _wp_get_confirmation_url( $url, true ) );
		exit;
	}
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
 * Checks if the current user can create an application password, or has to show who they are first.
 *
 * It uses the code up, so it does not belong into a check of permissions, which WordPress runs more than once.
 *
 * A request without a session, such as one with an application password, always needs a code when the user has a second
 * factor.
 *
 * @access private
 *
 * @param WP_REST_Request $request The request. It can have a code of the app or a recovery code as `two_factor_code`, or the
 *                                 password as `account_confirmation` for someone without a second factor.
 * @return true|WP_Error
 */
function _wp_check_two_factor_for_application_password( $request ) {
	$user = wp_get_current_user();
	$page = get_edit_user_link( (int) $request['user_id'] ) . '#application-passwords-section';
	if ( ! WP_Two_Factor::is_on( $user->ID ) ) {
		if ( _wp_is_account_confirmed() || _wp_is_program() ) {
			return true;
		}

		$proof  = $request['account_confirmation'];
		$result = is_string( $proof ) && '' !== trim( $proof )
			? _wp_confirm_identity( $proof, 'password' )
			: new WP_Error( 'two_factor_needed', __( 'Please confirm that it is you. An application password gives access to your account.' ) );
		if ( is_wp_error( $result ) ) {
			$result = new WP_Error(
				$result->get_error_code(),
				$result->get_error_message(),
				array(
					'status' => 403,
					'field'  => isset( _wp_get_identity_ways( $user )['password'] ) ? 'account_confirmation' : '',
					'url'    => _wp_get_confirmation_url( $page, true ),
				)
			);
		}
		return $result;
	}

	if ( WP_Two_Factor::is_confirmed( $user->ID ) ) {
		return true;
	}

	if ( ! WP_Two_Factor::get_ways( wp_get_current_user() ) ) {
		return new WP_Error( 'two_factor_no_code', WP_Two_Factor::get_text_without_ways(), array( 'status' => 403 ) );
	}

	// Without an app, the page has the passkey.
	$ways = WP_Two_Factor::get_ways( wp_get_current_user() );
	$data = array(
		'status' => 403,
		'field'  => 'two_factor_code',
	);
	if ( isset( $ways['passkey'] ) ) {
		$data['url'] = _wp_get_confirmation_url( $page );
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
 * Whether the current user has shown who they are, a short time ago: with their second factor, or without one with their
 * password, a code by email or a passkey.
 *
 * @access private
 *
 * @return bool
 */
function _wp_is_account_confirmed() {
	$user_id = get_current_user_id();

	return WP_Two_Factor::is_on( $user_id ) ? WP_Two_Factor::is_confirmed( $user_id ) : _wp_is_identity_confirmed();
}

/**
 * Whether a program makes this request, and not somebody with a browser, so that nobody can be asked who they are.
 *
 * No session is no sign of that: a browser has more than one cookie of a login, and without the one that has the session,
 * WordPress still knows the user from another one. So it takes a proof of a program.
 *
 * @access private
 *
 * @return bool
 */
function _wp_is_program() {
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		return true;
	}
	// Only people use the screens of the admin.
	if ( is_admin() ) {
		return false;
	}

	$uuid = rest_get_authenticated_app_password();
	if ( $uuid && WP_Application_Passwords::get_user_application_password( get_current_user_id(), $uuid ) ) {
		return true;
	}

	// With one of the cookies of a login, it is a browser, whatever a plugin says.
	foreach ( array( 'logged_in', 'auth', 'secure_auth' ) as $scheme ) {
		if ( wp_validate_auth_cookie( '', $scheme ) ) {
			return false;
		}
	}

	/**
	 * Filters whether a program makes this request. It can then change the passwords and email addresses of others, and
	 * create application passwords, without a confirmation of the person.
	 *
	 * It is for a plugin that logs programs in with something else than an application password. Never return true for a
	 * request of a browser: somebody with a stolen session could then take over the account. It does not run for a request
	 * with an application password, or with the cookies of a login.
	 *
	 * @since 7.3.0
	 *
	 * @param bool $is_program Whether it is a program. Default false.
	 */
	return (bool) apply_filters( 'wp_is_request_of_program', false );
}

/**
 * Checks if the current user can change the password or the email address of an account, or has to show who they are first.
 *
 * With a stolen session, or at an open computer, somebody could otherwise take over the account: with a new password, or
 * with a new address and the link for a new password.
 *
 * It is for the forms and for requests. A program with an application password can not be asked. It can change the accounts
 * of others, and never its own. The functions of PHP, WP-CLI and the link for a new password do not ask. Any other request without a session is
 * refused, also one of a connected app.
 *
 * @access private
 *
 * @param WP_User $account  The account.
 * @param mixed   $email    The new email address, or null when it stays.
 * @param mixed   $password The new password, or null when it stays.
 * @param mixed   $proof    Optional. The password of the current user, or a code when they have a second factor.
 *                          Default null.
 * @return true|WP_Error
 */
function _wp_check_account_change( WP_User $account, $email, #[\SensitiveParameter] $password, #[\SensitiveParameter] $proof = null ) {
	$has_new_email = is_string( $email ) && '' !== trim( $email ) && 0 !== strcasecmp( trim( $email ), $account->user_email );
	if ( ! $has_new_email && ( ! is_string( $password ) || '' === $password ) ) {
		return true;
	}

	if ( _wp_is_account_confirmed() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return true;
	}

	$user = wp_get_current_user();
	if ( _wp_is_program() ) {
		/**
		 * Filters whether a program, such as one with an application password, can change the password or the email
		 * address of an account.
		 *
		 * By default, it can not for the account that it belongs to: a stolen application password would otherwise take
		 * over that account. It can for others, when the user has the right to edit them. Refusing that would break
		 * scripts that manage users, and protect nothing, because the application password of an administrator can
		 * create another administrator anyway. Return false for a site that wants it strict.
		 *
		 * @since 7.3.0
		 *
		 * @param bool    $is_allowed Whether the program can change it.
		 * @param WP_User $account    The account.
		 */
		if ( apply_filters( 'wp_can_program_change_account', $account->ID !== $user->ID, $account ) ) {
			return true;
		}
		return new WP_Error(
			'account_not_for_programs',
			__( 'A program can not change the password or the email address of this account. Please do that in the profile, or with WP-CLI.' ),
			array( 'status' => 403 )
		);
	}

	$is_on = WP_Two_Factor::is_on( $user->ID );
	if ( ! is_string( $proof ) || '' === trim( $proof ) ) {
		$result = new WP_Error(
			'account_not_confirmed',
			$is_on
				? __( 'Please confirm that it is you before you change the password or the email address, with a code from your authenticator app or a recovery code.' )
				: __( 'Please confirm that it is you before you change the password or the email address, with your current password.' )
		);
	} else {
		$result = $is_on ? WP_Two_Factor::confirm( $user, $proof ) : _wp_confirm_identity( $proof, 'password' );
	}

	return is_wp_error( $result ) ? new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 403 ) ) : true;
}

/**
 * Checks whether someone can confirm who they are with something that they type into a form.
 *
 * @access private
 *
 * @param WP_User $user The user.
 * @return bool
 */
function _wp_can_confirm_in_form( WP_User $user ) {
	$ways = WP_Two_Factor::is_on( $user->ID ) ? WP_Two_Factor::get_ways( $user ) : _wp_get_identity_ways( $user );
	return (bool) array_intersect_key( $ways, array_flip( array( 'app', 'recovery', 'password' ) ) );
}

/**
 * Prints a row in the form of a user where the person confirms a change. There is one below the email address and one
 * below the password, so that the question is where the person is. The script shows the one for what is different, and
 * asks WordPress before it sends the form, so that nobody loses what they have written.
 *
 * @access private
 *
 * @param WP_User $account The account that the form is about.
 * @param string  $field   Optional. What it is below: `email` or `password`. Default 'password'.
 */
function _wp_print_account_confirmation_row( $account, $field = 'password' ) {
	$user         = wp_get_current_user();
	$is_on        = WP_Two_Factor::is_on( $user->ID );
	$is_confirmed = _wp_is_account_confirmed();
	$link         = '<a href="' . esc_url( _wp_get_confirmation_url( get_edit_user_link( $account->ID ), true ) ) . '">' . __( 'Confirm in another way' ) . '</a>';
	$is_email     = 'email' === $field;
	$id           = $is_email ? 'account_confirmation_email' : 'account_confirmation';
	// Without JavaScript, there is only the first one, because the form sends one answer.
	?>
<tr class="user-confirm-wrap user-confirm-<?php echo $is_email ? 'email' : 'password'; ?>-wrap <?php echo $is_email && ! $is_confirmed ? 'hide-if-js' : 'hidden'; ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'confirm-account' ) ); ?>"<?php echo $is_confirmed ? ' data-confirmed' : ''; ?>>
	<?php if ( ! _wp_can_confirm_in_form( $user ) ) : ?>
	<th scope="row"><?php _e( 'Confirm that it is you' ); ?></th>
	<td>
		<p><?php echo esc_html( __( 'Please do this before you change the password or the email address.' ) ) . ' ' . str_replace( __( 'Confirm in another way' ), __( 'Confirm' ), $link ); ?></p>
	</td>
	<?php else : ?>
	<th scope="row"><label for="<?php echo $id; ?>"><?php echo esc_html( $is_on ? __( 'Authentication code' ) : __( 'Your current password' ) ); ?></label></th>
	<td>
		<input type="<?php echo $is_on ? 'text' : 'password'; ?>" name="account_confirmation" id="<?php echo $id; ?>" class="regular-text ltr" value="" autocomplete="<?php echo $is_on ? 'one-time-code' : 'current-password'; ?>" autocapitalize="off" spellcheck="false" aria-describedby="<?php echo $id; ?>-description"<?php disabled( ! $is_email ); ?> />
		<p class="description" id="<?php echo $id; ?>-description">
			<?php
			echo esc_html( $is_on ? __( 'To change the password or the email address. A recovery code works too.' ) : __( 'To change the password or the email address. So nobody else can do that at your computer.' ) ) . ' ' . $link;
			?>
		</p>
	</td>
	<?php endif; ?>
</tr>
	<?php
}

/**
 * Checks who the current user is, for the form of a user before it is sent. Without an answer, it only says whether
 * WordPress knows it already, for example because they have confirmed it in another tab.
 *
 * @access private
 */
function _wp_ajax_confirm_account(): never {
	if ( ! check_ajax_referer( 'confirm-account', false, false ) ) {
		// The page can be from before a new login. Another website can not read this.
		wp_send_json_error( array( 'nonce' => wp_create_nonce( 'confirm-account' ) ) );
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- A password can have any character.
	$proof = isset( $_POST['account_confirmation'] ) && is_string( $_POST['account_confirmation'] ) ? wp_unslash( $_POST['account_confirmation'] ) : '';
	if ( _wp_is_account_confirmed() ) {
		wp_send_json_success();
	}

	$user  = wp_get_current_user();
	$is_on = WP_Two_Factor::is_on( $user->ID );
	if ( ! _wp_can_confirm_in_form( $user ) ) {
		wp_send_json_error( array( 'message' => __( 'Please confirm that it is you before you change the password or the email address.' ) ) );
	}
	$result = '' === trim( $proof )
		? new WP_Error( 'account_not_confirmed', $is_on ? __( 'Please enter the code.' ) : __( 'Please enter your password.' ) )
		: ( $is_on ? WP_Two_Factor::confirm( $user, $proof ) : _wp_confirm_identity( $proof, 'password' ) );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}
	wp_send_json_success();
}

/**
 * Returns the address of the page that asks who someone is.
 *
 * @access private
 *
 * @param string $url         Where to go after that.
 * @param bool   $for_account Optional. Whether it is about the account itself, so that someone without a second factor
 *                            has to show it too. Default false.
 * @param string $way         Optional. How. Default empty string.
 * @return string The address.
 */
function _wp_get_confirmation_url( $url, $for_account = false, $way = '' ) {
	return add_query_arg(
		array_filter(
			array(
				'for'         => $for_account ? 'account' : '',
				'way'         => $way,
				'redirect_to' => rawurlencode( $url ),
			)
		),
		site_url( 'wp-login.php?action=confirm_two_factor', 'login' )
	);
}

/**
 * Returns the ways to show who someone is without two-factor authentication.
 *
 * @access private
 *
 * @param WP_User $user The user.
 * @return array[] The ways, see WP_Two_Factor::get_ways().
 */
function _wp_get_identity_ways( WP_User $user ) {
	$ways = array(
		'password' => array( 'label' => __( 'Use your password' ) ),
		'email'    => array( 'label' => __( 'Send a code by email' ) ),
	);
	if ( WP_Two_Factor_Rule::is_required( $user ) ) {
		// Somebody who only has the password could otherwise set up their own phone, before the person does.
		unset( $ways['password'] );
	}
	if ( WP_Passkeys::get_usable( $user->ID ) ) {
		$ways['passkey'] = array( 'label' => __( 'Use a passkey' ) );
	}
	return $ways;
}

/**
 * Prints the field for one of these ways.
 *
 * @access private
 *
 * @param string $way The way.
 */
function _wp_print_identity_field( $way ) {
	if ( 'passkey' === $way ) {
		_wp_print_passkey_field( 'confirm' );
		return;
	}
	if ( 'password' === $way ) {
		?>
		<p>
			<label for="identity"><?php _e( 'Your current password' ); ?></label>
			<input type="password" name="identity" id="identity" class="input ltr" autocomplete="current-password" spellcheck="false" autofocus />
		</p>
		<?php
		return;
	}
	?>
	<p>
		<label for="identity"><?php _e( 'Code' ); ?></label>
		<input type="text" name="identity" id="identity" class="input ltr" inputmode="numeric" autocomplete="one-time-code" maxlength="8" data-digits="6" autofocus />
	</p>
	<?php
}

/**
 * Shows the page that asks who someone is, and checks it. It is `wp-login.php?action=confirm_two_factor`.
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

	$user        = wp_get_current_user();
	$for_account = 'account' === ( $_REQUEST['for'] ?? '' );
	$is_on       = WP_Two_Factor::is_on( $user->ID );
	if ( $for_account ? _wp_is_account_confirmed() : WP_Two_Factor::is_confirmed( $user->ID ) ) {
		wp_safe_redirect( $url );
		exit;
	}

	$ways   = $is_on ? WP_Two_Factor::get_ways( $user ) : _wp_get_identity_ways( $user );
	$way    = isset( $_REQUEST['way'] ) && is_string( $_REQUEST['way'] ) && isset( $ways[ $_REQUEST['way'] ] ) ? $_REQUEST['way'] : array_key_first( $ways );
	$errors = new WP_Error();
	$nonce  = $_POST['_wpnonce'] ?? '';
	if ( $way && 'POST' === $_SERVER['REQUEST_METHOD'] && is_string( $nonce ) && wp_verify_nonce( $nonce, 'confirm_two_factor' ) ) {
		if ( $is_on ) {
			$result = WP_Two_Factor::confirm( $user, WP_Two_Factor::get_posted_code( $way ), 'passkey' === $way ? 'passkey' : '' );
		} elseif ( 'email' === $way && isset( $_POST['identity_send'] ) ) {
			$result = _wp_send_identity_code();
			$result = is_wp_error( $result ) ? $result : new WP_Error( 'login_code_sent', __( 'A new code is on its way. The one before does not work anymore.' ), 'message' );
		} else {
			$value  = $_POST[ 'passkey' === $way ? 'passkey' : 'identity' ] ?? '';
			$result = _wp_confirm_identity( is_string( $value ) ? wp_unslash( $value ) : '', $way );
		}
		if ( true === $result ) {
			wp_safe_redirect( $url );
			exit;
		}
		$errors = $result;
	} elseif ( 'email' === $way && 'GET' === $_SERVER['REQUEST_METHOD'] && ! _wp_has_identity_code() ) {
		$result = _wp_send_identity_code();
		$errors = is_wp_error( $result ) ? $result : $errors;
	}

	if ( ! $for_account ) {
		$description = __( 'You are about to give an app access to your account. It will not need your second factor.' );
	} elseif ( 'email' === $way ) {
		$description = __( 'Enter the code from the email that you just got. It works for 10 minutes.' );
	} else {
		$description = __( 'Before you change something important in an account, WordPress has to know that it is you.' );
	}

	login_header( __( 'Confirm that it is you' ), '', $errors );
	?>

	<form name="loginstepform" id="loginstepform" action="<?php echo esc_url( site_url( 'wp-login.php?action=confirm_two_factor', 'login_post' ) ); ?>" method="post">
		<?php if ( $way ) : ?>
			<p class="login-step-description"><?php echo esc_html( $description ); ?></p>
			<?php // For the Enter key, as in _wp_handle_login_step(). ?>
			<input type="submit" name="wp-submit" value="<?php esc_attr_e( 'Continue' ); ?>" style="display: none" />
			<?php $is_on ? WP_Two_Factor::render_step( $user, $way, 'confirm' ) : _wp_print_identity_field( $way ); ?>
			<?php wp_nonce_field( 'confirm_two_factor', '_wpnonce', false ); ?>
			<?php if ( $for_account ) : ?>
				<input type="hidden" name="for" value="account" />
			<?php endif; ?>
			<input type="hidden" name="way" value="<?php echo esc_attr( $way ); ?>" />
			<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $url ); ?>" />
			<p class="submit">
				<input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Continue' ); ?>" />
			</p>
			<?php if ( ! $is_on && 'email' === $way ) : ?>
				<p class="login-step-again">
					<button type="submit" class="button-link" name="identity_send" value="1"><?php _e( 'Send a new code' ); ?></button>
				</p>
			<?php endif; ?>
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
				<a href="<?php echo esc_url( _wp_get_confirmation_url( $url, $for_account, $name ) ); ?>"><?php echo esc_html( $other['label'] ); ?></a>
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
 * Whether the session has a code by email that still works.
 *
 * @access private
 *
 * @return bool
 */
function _wp_has_identity_code() {
	$session = WP_Session_Tokens::get_instance( get_current_user_id() )->get( wp_get_session_token() );

	return ( $session['identity_code']['expires'] ?? 0 ) > time();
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
		sprintf( __( "Someone wants to change something important on %1\$s with your account, such as the password or two-factor authentication. If it was you, enter this code:\n\n%2\$s\n\nIf it was not you, someone else is logged in to your account. Please change your password now. Do not give the code to anybody." ), $site, $code )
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

	if ( ! isset( _wp_get_identity_ways( $user )[ $way ] ) ) {
		return new WP_Error( 'identity_way', 'password' === $way ? __( 'Your password is not enough here. Please use a code by email.' ) : __( 'This way is not available.' ) );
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
