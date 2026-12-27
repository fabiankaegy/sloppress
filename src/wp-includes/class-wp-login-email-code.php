<?php
/**
 * A code by email as a step of the login.
 *
 * @package WordPress
 */

/**
 * Asks for a code that WordPress sends by email.
 *
 * It is the weakest way to be sure who someone is, because who can read the email can often reset the password too.
 * So it is only for when nothing better is there: an administrator who uses a password on a site that allows only
 * another way to log in, and someone whose authenticator app does not work anymore because the salts in wp-config.php
 * have changed. The administrator of the site gets an email about it.
 *
 * A code belongs to one login in one browser, works once, and lasts as long as that login: 10 minutes. The limit for
 * wrong codes over all logins is in WP_Login_Limit.
 *
 * @access private
 */
final class WP_Login_Email_Code {
	const DIGITS = 6;

	/**
	 * Wrong codes until a new one is needed.
	 */
	const MAX_TRIES = 5;

	/**
	 * Whether someone needs the step.
	 *
	 * @param WP_User $user  The user.
	 * @param array   $login How they log in.
	 */
	public static function is_needed( WP_User $user, array $login ): bool {
		if ( $login['second_factor'] || WP_Two_Factor::is_step_needed( $user, $login ) ) {
			return false;
		}

		// The app does not work anymore, and there is no recovery code left. The last one can be the answer of this login.
		if ( WP_Two_Factor::is_on( $user->ID ) && ! in_array( 'core/two-factor', $login['steps'], true ) ) {
			return true;
		}

		// The password alone could be the one of a thief, who then sets up their own phone.
		if ( WP_Two_Factor_Rule::needs_setup( $user, $login ) ) {
			return true;
		}

		return '' === $login['method'] && null !== wp_get_only_login_method() && _wp_can_always_use_password( $user );
	}

	/**
	 * Prints the field, and sends the first code.
	 *
	 * @param WP_User $user The user.
	 */
	public static function render( WP_User $user ): void {
		$login  = WP_Pending_Login::get_current();
		$result = $login && ! $login->get_value( 'email_code' ) ? self::send( $login ) : true;
		?>
		<p class="login-step-description">
			<?php
			if ( is_wp_error( $result ) ) {
				echo esc_html( $result->get_error_message() );
			} else {
				/* translators: %s: An email address with most letters hidden. */
				echo esc_html( sprintf( __( 'Enter the code that was sent to %s. It works for 10 minutes.' ), self::hide( $user->user_email ) ) );
			}
			?>
		</p>
		<p>
			<label for="two_factor_code"><?php _e( 'Code' ); ?></label>
			<input type="text" name="two_factor_code" id="two_factor_code" class="input ltr" inputmode="numeric" autocomplete="one-time-code" maxlength="<?php echo self::DIGITS + 2; ?>" data-digits="<?php echo self::DIGITS; ?>" autofocus />
		</p>
		<p class="login-step-again">
			<button type="submit" class="button-link" name="two_factor_send" value="1"><?php _e( 'Send a new code' ); ?></button>
		</p>
		<?php
	}

	/**
	 * Checks a code.
	 *
	 * @param WP_User $user The user.
	 * @return true|WP_Error
	 */
	public static function submit( WP_User $user ): true|WP_Error {
		$login = WP_Pending_Login::get_current();
		if ( ! $login ) {
			return new WP_Error( 'login_code_expired', __( 'This code has expired.' ) );
		}

		if ( isset( $_POST['two_factor_send'] ) ) {
			$result = self::send( $login );
			// Without an email, this is no wrong answer either.
			return is_wp_error( $result ) ? new WP_Error( $result->get_error_code(), $result->get_error_message(), 'message' ) : new WP_Error( 'login_code_sent', __( 'A new code is on its way. The one before does not work anymore.' ), 'message' );
		}

		$code = $_POST['two_factor_code'] ?? '';
		$code = is_string( $code ) ? preg_replace( '/\D/', '', $code ) : '';
		if ( '' === $code ) {
			return new WP_Error( 'login_code_empty', __( 'Please enter the code.' ), 'message' );
		}

		$stored = $login->get_value( 'email_code' );
		if ( ! is_array( $stored ) || ! is_string( $stored['hash'] ?? null ) || (int) ( $stored['tries'] ?? self::MAX_TRIES ) >= self::MAX_TRIES ) {
			return new WP_Error( 'login_code_used', __( 'This code does not work anymore. Please get a new one.' ) );
		}

		if ( ! wp_verify_fast_hash( $code, $stored['hash'] ) ) {
			++$stored['tries'];
			$login->set_value( 'email_code', $stored );
			return new WP_Error( 'login_code_wrong', __( 'This code is not correct. Please check it, or get a new one.' ) );
		}

		$login->set_value( 'email_code', array() );
		// Many people set it up when a rule is new.
		if ( WP_Two_Factor::is_on( $user->ID ) || null !== wp_get_only_login_method() ) {
			self::tell_administrator( $user );
		}

		return true;
	}

	/**
	 * Sends a new code. The one before does not work anymore.
	 *
	 * @param WP_Pending_Login $login The login.
	 * @return true|WP_Error
	 */
	private static function send( WP_Pending_Login $login ): true|WP_Error {
		if ( ! WP_Login_Limit::take_email( $login->user ) ) {
			return new WP_Error( 'login_code_emails', __( 'There were too many emails with a code. Please try again in an hour.' ) );
		}

		$code = str_pad( (string) random_int( 0, 10 ** self::DIGITS - 1 ), self::DIGITS, '0', STR_PAD_LEFT );
		$login->set_value(
			'email_code',
			array(
				'hash'  => wp_fast_hash( $code ),
				'tries' => 0,
			)
		);

		$site    = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
		$message = sprintf(
			/* translators: 1: Name of the site, 2: A code. */
			__( "Someone has logged in to %1\$s with your password. If it was you, enter this code:\n\n%2\$s\n\nIf it was not you, someone else knows your password. Please change it now. Do not give the code to anybody." ),
			$site,
			$code
		);

		/* translators: %s: Name of the site. */
		if ( ! wp_mail( $login->user->user_email, sprintf( __( '[%s] Your code to log in' ), $site ), $message ) ) {
			return new WP_Error( 'login_code_not_sent', __( 'The email with the code could not be sent.' ) );
		}

		return true;
	}

	/**
	 * Tells the administrator of the site, and the person, that someone came in this way.
	 */
	private static function tell_administrator( WP_User $user ): void {
		$site = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );

		foreach ( array_unique( array( get_option( 'admin_email' ), $user->user_email ) ) as $address ) {
			wp_mail(
				$address,
				/* translators: %s: Name of the site. */
				sprintf( __( '[%s] Someone has logged in with a code by email' ), $site ),
				sprintf(
					/* translators: 1: Username, 2: Name of the site, 3: IP address. */
					__( "%1\$s has logged in to %2\$s with a password and a code by email, from the address %3\$s.\n\nWordPress only asks for this code when the usual way to log in does not work. If you do not know about this, please check it." ),
					$user->user_login,
					$site,
					$_SERVER['REMOTE_ADDR'] ?? ''
				)
			);
		}
	}

	/**
	 * Shows enough of an email address for the person who has it.
	 */
	private static function hide( string $email ): string {
		list( $name, $domain ) = array_pad( explode( '@', $email, 2 ), 2, '' );
		return mb_substr( $name, 0, 1 ) . '…@' . $domain;
	}
}
