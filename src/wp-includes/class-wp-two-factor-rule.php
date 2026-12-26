<?php
/**
 * WP_Two_Factor_Rule class.
 *
 * @package WordPress
 */

/**
 * The rule that some roles need two-factor authentication.
 *
 * People have some days to set it up. Until then, the login reminds them. After that, the setup is a part of the login,
 * and starts with a code by email, because the password alone could be the one of a thief.
 *
 * The days count from the moment when the role was added to the rule, or when the user was created, and not from the next
 * login. Otherwise, somebody who finds the password of an account that nobody uses has these days, too.
 *
 * In a network, only the network has a rule. It counts for the roles that someone has on any of the sites, because they
 * are logged in on all of them.
 *
 * @access private
 */
final class WP_Two_Factor_Rule {
	const OPTION = 'two_factor_required';

	const DAYS = 7;

	const LONGEST_DAYS = 90;

	/**
	 * Stands for the super admins of a network, who can have no role on any site.
	 */
	const SUPER_ADMIN = 'super_admin';

	/**
	 * Whether wp-config.php turns the rule off, for a site where nobody can get in anymore.
	 */
	public static function is_off_by_constant(): bool {
		return defined( 'WP_TWO_FACTOR_REQUIRED' ) && ! WP_TWO_FACTOR_REQUIRED;
	}

	/**
	 * Whether an option is not the one of the rule. The page with all options leaves that one out.
	 *
	 * The database can take other spellings for the same name, such as with capitals, accents, characters that nobody sees,
	 * or a space at the end. So whatever is not a plain character can stand for anything here.
	 *
	 * @param string $name The name of the option.
	 */
	public static function is_other_option( string $name ): bool {
		$parts = preg_split( '/[^!-~]+/u', trim( $name ) );
		if ( ! $parts ) {
			return false;
		}
		$pattern = implode( '.*', array_map( static fn( $part ) => preg_quote( $part, '/' ), $parts ) );
		// Only a clear no: when it can not be checked, it stays out.
		return 0 === preg_match( "/^$pattern$/iD", self::OPTION );
	}

	/**
	 * Returns the rule.
	 *
	 * @return array{roles: array<string, int>, days: int} The time since when each role is in the rule, and the days that
	 *                                                     people have.
	 */
	public static function get(): array {
		$rule = is_multisite() ? get_site_option( self::OPTION ) : get_option( self::OPTION );

		return array(
			// A time in the future would give people more days than anybody can choose.
			'roles' => array_map( static fn( $time ) => min( time(), (int) $time ), array_filter( (array) ( $rule['roles'] ?? array() ), 'is_scalar' ) ),
			'days'  => max( 0, min( self::LONGEST_DAYS, (int) ( $rule['days'] ?? self::DAYS ) ) ),
		);
	}

	/**
	 * Stores the rule. A role that was in it already keeps its time.
	 *
	 * @param string[] $roles The names of the roles.
	 * @param int      $days  How many days people have.
	 */
	public static function save( array $roles, int $days ): void {
		$old = self::get();
		$new = array();
		foreach ( array_intersect( array_keys( self::get_choices() ), $roles ) as $role ) {
			$new[ $role ] = $old['roles'][ $role ] ?? time();
		}
		$rule = array(
			'roles' => $new,
			'days'  => max( 0, min( self::LONGEST_DAYS, $days ) ),
		);

		if ( is_multisite() ) {
			update_site_option( self::OPTION, $rule );
		} else {
			update_option( self::OPTION, $rule );
		}
	}

	/**
	 * Returns the roles that can be in the rule, with their labels. In a network, these are the ones of its main site.
	 *
	 * @return array<string, string>
	 */
	public static function get_choices(): array {
		$is_other_site = is_multisite() && ! is_main_site();
		if ( $is_other_site ) {
			switch_to_blog( get_main_site_id() );
		}
		$roles = array_map( 'translate_user_role', wp_roles()->get_names() );
		if ( $is_other_site ) {
			restore_current_blog();
		}

		return ( is_multisite() ? array( self::SUPER_ADMIN => __( 'Super Admin' ) ) : array() ) + $roles;
	}

	/**
	 * Returns the roles of a user. In a network, on all sites.
	 *
	 * @return string[]
	 */
	private static function get_roles( WP_User $user ): array {
		if ( ! is_multisite() ) {
			return array_values( $user->roles );
		}

		global $wpdb;
		$roles   = is_super_admin( $user->ID ) ? array( self::SUPER_ADMIN ) : array();
		$pattern = '/^' . preg_quote( $wpdb->base_prefix, '/' ) . '(\d+_)?capabilities$/';
		foreach ( (array) get_user_meta( $user->ID ) as $key => $values ) {
			$capabilities = preg_match( $pattern, (string) $key ) ? maybe_unserialize( $values[0] ) : array();
			$roles        = array_merge( $roles, array_keys( array_filter( is_array( $capabilities ) ? $capabilities : array() ) ) );
		}
		return array_map( 'strval', array_unique( $roles ) );
	}

	/**
	 * Returns the condition in SQL for the people with the rule. It has to find the same ones as get_deadline().
	 *
	 * @param bool $is_missing Whether only for those who have not set it up yet.
	 * @return string The condition, for a query of the table of the users.
	 */
	private static function get_condition( bool $is_missing ): string {
		global $wpdb;

		$roles = self::is_off_by_constant() ? array() : array_map( 'strval', array_keys( self::get()['roles'] ) );
		$parts = array( '1 = 0' );
		$keys  = is_multisite()
			? $wpdb->prepare( 'meta_key REGEXP %s', '^' . preg_quote( $wpdb->base_prefix ) . '([0-9]+_)?capabilities$' )
			: $wpdb->prepare( 'meta_key = %s', $wpdb->get_blog_prefix() . 'capabilities' );
		foreach ( $roles as $role ) {
			$parts[] = "$wpdb->users.ID IN ( SELECT user_id FROM $wpdb->usermeta WHERE $keys AND " . $wpdb->prepare( 'meta_value LIKE %s', '%' . $wpdb->esc_like( serialize( $role ) . 'b:1;' ) . '%' ) . ' )';
		}
		if ( is_multisite() && in_array( self::SUPER_ADMIN, $roles, true ) ) {
			foreach ( get_super_admins() as $login ) {
				$parts[] = $wpdb->prepare( "$wpdb->users.user_login = %s", $login );
			}
		}

		$condition = '( ' . implode( ' OR ', $parts ) . ' )';
		if ( $is_missing ) {
			$condition .= $wpdb->prepare( " AND $wpdb->users.ID NOT IN ( SELECT user_id FROM $wpdb->usermeta WHERE meta_key IN ( %s, %s ) )", WP_Two_Factor::APP_KEY, WP_Two_Factor::PASSKEYS_KEY );
		}
		return $condition;
	}

	/**
	 * Counts the people with the rule.
	 *
	 * @return array{all: int, missing: int} All, and those who have not set it up yet.
	 */
	public static function count_users(): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL -- get_condition() has prepared it.
		return array(
			'all'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->users WHERE " . self::get_condition( false ) ),
			'missing' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->users WHERE " . self::get_condition( true ) ),
		);
		// phpcs:enable
	}

	/**
	 * Returns the address of the list of those who have not set it up yet.
	 */
	public static function get_missing_url(): string {
		return add_query_arg( 'two_factor', 'missing', is_multisite() ? network_admin_url( 'users.php' ) : admin_url( 'users.php' ) );
	}

	/**
	 * Whether the list of users only has those who have not set it up yet.
	 *
	 * Only for who can edit all of these people, because they see that on the screen of each one too.
	 */
	private static function is_missing_list(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- It only filters a list.
		return 'missing' === ( $_GET['two_factor'] ?? '' ) && is_multisite() === is_network_admin() && current_user_can( 'edit_users' );
	}

	/**
	 * Marks the query of the list of users.
	 *
	 * @param array $args The arguments of the query.
	 * @return array The arguments.
	 */
	public static function filter_list( $args ) {
		if ( self::is_missing_list() ) {
			$args['two_factor'] = 'missing';
		}
		return $args;
	}

	/**
	 * Adds the condition to that query. The IDs are not in it, because there can be many.
	 *
	 * @param WP_User_Query $query The query.
	 */
	public static function filter_query( $query ): void {
		if ( 'missing' === ( $query->query_vars['two_factor'] ?? '' ) ) {
			$query->query_where .= ' AND ' . self::get_condition( true );
		}
	}

	/**
	 * Adds the view to the list while it shows, so that people see why somebody is not there.
	 *
	 * @param string[] $views The links, by name.
	 * @return string[] The links.
	 */
	public static function add_view( $views ) {
		if ( ! self::is_missing_list() ) {
			return $views;
		}
		$views               = str_replace( array( ' class="current"', ' aria-current="page"' ), '', $views );
		$views['two_factor'] = sprintf(
			'<a href="%s" class="current" aria-current="page">%s <span class="count">(%s)</span></a>',
			esc_url( self::get_missing_url() ),
			esc_html__( 'Without two-factor' ),
			number_format_i18n( self::count_users()['missing'] )
		);
		return $views;
	}

	/**
	 * Returns until when someone has to set it up, or null when they do not have to.
	 *
	 * @param WP_User $user The user.
	 * @return int|null The time.
	 */
	public static function get_deadline( WP_User $user ): ?int {
		$rule  = self::is_off_by_constant() ? array( 'roles' => array() ) : self::get();
		$times = $rule['roles'] ? array_intersect_key( $rule['roles'], array_flip( self::get_roles( $user ) ) ) : array();

		// PHP takes many other texts for now.
		$registered = preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/D', $user->user_registered ) ? (int) strtotime( $user->user_registered . ' UTC' ) : 0;

		return $times ? max( min( $times ), $registered ) + $rule['days'] * DAY_IN_SECONDS : null;
	}

	/**
	 * Whether someone needs two-factor authentication.
	 *
	 * @param WP_User $user The user.
	 */
	public static function is_required( WP_User $user ): bool {
		return null !== self::get_deadline( $user );
	}

	/**
	 * Returns the deadline of someone who logs in with a password and has not set it up, or null.
	 *
	 * Another way to log in, such as the account of a company, has rules of its own.
	 */
	private static function get_open_deadline( WP_User $user, array $login ): ?int {
		return '' === $login['method'] && ! $login['second_factor'] && ! WP_Two_Factor::is_on( $user->ID ) ? self::get_deadline( $user ) : null;
	}

	/**
	 * Whether someone has to set it up now, in the login.
	 *
	 * @param WP_User $user  The user.
	 * @param array   $login How they log in.
	 */
	public static function needs_setup( WP_User $user, array $login ): bool {
		$deadline = self::get_open_deadline( $user, $login );

		return null !== $deadline && $deadline <= time();
	}

	/**
	 * Whether the login has to remind someone.
	 *
	 * @param WP_User $user  The user.
	 * @param array   $login How they log in.
	 */
	public static function needs_reminder( WP_User $user, array $login ): bool {
		// An app that uses the password can not show it, and still works until the deadline.
		$is_api   = doing_filter( 'determine_current_user' ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || wp_is_serving_rest_request();
		$deadline = $is_api ? null : self::get_open_deadline( $user, $login );

		return null !== $deadline && $deadline > time();
	}

	/**
	 * Whether someone sees their new recovery codes, right after the setup in the login.
	 *
	 * @param WP_User $user  The user.
	 * @param array   $login How they log in.
	 */
	public static function needs_codes( WP_User $user, array $login ): bool {
		return in_array( 'core/two-factor-setup', $login['steps'], true ) && WP_Two_Factor::is_on( $user->ID );
	}

	/**
	 * Prints the reminder.
	 *
	 * @param WP_User $user The user.
	 */
	public static function render_reminder( WP_User $user ): void {
		?>
		<p class="login-step-description">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: Date. */
					__( 'From %s on, you need a second step after your password, so that a stolen password is not enough to get into your account. It takes about two minutes.' ),
					wp_date( get_option( 'date_format' ), self::get_deadline( $user ) )
				)
			);
			?>
		</p>
		<p class="login-step-again">
			<button type="submit" class="button-link" name="two_factor_later" value="1"><?php _e( 'Later' ); ?></button>
		</p>
		<?php
	}

	/**
	 * Goes on to the setup, or to where the person wanted to go.
	 */
	public static function submit_reminder(): bool {
		if ( ! isset( $_POST['two_factor_later'] ) ) {
			$_REQUEST['redirect_to'] = self_admin_url( 'profile.php?page=two-factor' );
		}
		return true;
	}

	/**
	 * Returns what someone can set up in the login.
	 *
	 * @return array[] The ways, see WP_Two_Factor::get_ways().
	 */
	public static function get_setup_ways( WP_User $user ): array {
		$ways = array(
			'app' => array(
				'label'       => __( 'Use an authenticator app' ),
				'title'       => __( 'Set up an authenticator app' ),
				'description' => __( 'You need a second step after your password. Scan this with the authenticator app on your phone, and enter the code that it shows.' ),
			),
		);
		if ( WP_Passkeys::is_available() ) {
			$ways['passkey'] = array(
				'label'       => __( 'Use a passkey' ),
				'title'       => WP_Passkeys::get_usable( $user->ID ) ? __( 'Use your passkey' ) : __( 'Add a passkey' ),
				'description' => __( 'You need a second step after your password. Your device asks for your finger, your face or your PIN.' ),
			);
		}
		return $ways;
	}

	/**
	 * Prints the setup.
	 *
	 * @param WP_User $user The user.
	 * @param string  $way  The way.
	 */
	public static function render_setup( WP_User $user, string $way ): void {
		if ( 'passkey' === $way ) {
			_wp_print_passkey_field( WP_Passkeys::get_usable( $user->ID ) ? 'step' : 'setup' );
			return;
		}

		$login = WP_Pending_Login::get_current();
		$app   = WP_Two_Factor::start_app( $user, (string) $login?->get_value( 'new_app' ) );
		$login?->set_value( 'new_app', $app['id'] );
		?>
		<div class="login-qr-code"><?php echo WP_QR_Code::get_svg( $app['uri'], __( 'QR code for your authenticator app' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- It is made of numbers. ?></div>
		<p>
			<a href="<?php echo esc_url( $app['uri'], array( 'otpauth' ) ); ?>"><?php _e( 'Open in an app on this phone' ); ?></a>
		</p>
		<p>
			<?php _e( 'Or enter this key in your app:' ); ?><br />
			<code class="login-key"><?php echo esc_html( implode( ' ', str_split( $app['secret'], 4 ) ) ); ?></code>
		</p>
		<?php
		WP_Two_Factor::render_step( $user, 'app' );
	}

	/**
	 * Checks the setup, and turns two-factor authentication on.
	 *
	 * @param WP_User $user The user.
	 * @param string  $way  The way.
	 * @return true|WP_Error
	 */
	public static function submit_setup( WP_User $user, string $way ): true|WP_Error {
		$code = WP_Two_Factor::get_posted_code( $way );
		if ( '' === trim( $code ) ) {
			return new WP_Error( 'two_factor_empty', 'passkey' === $way ? __( 'Please use your passkey.' ) : __( 'Please enter the code.' ), 'message' );
		}

		// The next page creates the recovery codes. Otherwise, someone who closes the browser here would have some that
		// they have never seen, and nobody would tell them.
		if ( 'app' === $way ) {
			$result = WP_Two_Factor::confirm_app( $user, $code, false );
		} else {
			$result = WP_Passkeys::get_usable( $user->ID )
				? WP_Two_Factor::check( $user, $code, 'passkey' )
				: WP_Two_Factor::add_passkey( $user, _wp_get_posted_passkey(), '', 'setup' );
			if ( ! is_wp_error( $result ) ) {
				$result = WP_Two_Factor::turn_on_with_passkeys( $user, false );
			}
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// As in the settings: whoever else is logged in needs the second step, too.
		WP_Pending_Login::get_current()?->destroy_other_sessions();
		return true;
	}

	/**
	 * Prints new recovery codes. They are new ones each time, so that they are nowhere as text.
	 *
	 * @param WP_User $user The user.
	 */
	public static function render_codes( WP_User $user ): void {
		$codes = WP_Two_Factor::create_recovery_codes( $user->ID );
		if ( is_wp_error( $codes ) ) {
			// They are in. The bell says that they have no codes.
			echo '<p>' . esc_html__( 'The codes could not be saved. Please create new ones in your profile.' ) . '</p>';
			return;
		}
		?>
		<ol class="login-codes">
			<?php foreach ( $codes as $code ) : ?>
				<li><code><?php echo esc_html( $code ); ?></code></li>
			<?php endforeach; ?>
		</ol>
		<?php
	}

	/**
	 * Whether the current user can turn the rule on.
	 *
	 * They have to have gone through the second step on this site. So it is certain that the step shows here, although a
	 * plugin can lead away from the login, and that at least one person gets in when the emails of the site do not arrive.
	 *
	 * @return true|WP_Error
	 */
	public static function can_turn_on(): true|WP_Error {
		$user_id = get_current_user_id();
		if ( ! WP_Two_Factor::is_on( $user_id ) ) {
			return new WP_Error( 'two_factor_rule_self', __( 'Turn on two-factor authentication for yourself first. So at least one person can always log in.' ) );
		}

		$session = WP_Session_Tokens::get_instance( $user_id )->get( wp_get_session_token() );
		if ( empty( $session['login_steps']['core/two-factor'] ) ) {
			return new WP_Error( 'two_factor_rule_untested', __( 'Log out, and log in again with your password and your second step first. So it is certain that this works on your site.' ) );
		}
		return true;
	}
}
