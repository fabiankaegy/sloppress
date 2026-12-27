<?php
/**
 * Tests two-factor authentication: the app, the recovery codes and the QR code.
 *
 * @group auth
 * @group login
 *
 * @covers WP_Two_Factor
 * @covers WP_QR_Code
 */
class Tests_Login_TwoFactor extends WP_UnitTestCase {
	private static WP_User $user;

	/**
	 * The subjects of the emails.
	 *
	 * @var string[]
	 */
	private array $mails = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$user = $factory->user->create_and_get(
			array(
				'user_login' => 'two:factor',
				'user_pass'  => 'password',
				'role'       => 'editor',
			)
		);
	}

	public function set_up() {
		parent::set_up();
		add_filter(
			'pre_wp_mail',
			function ( $sent, $mail ) {
				$this->mails[] = $mail['subject'];
				return true;
			},
			10,
			2
		);
	}

	private function turn_on(): array {
		$secret = WP_Two_Factor::start_app( self::$user )['secret'];
		$codes  = WP_Two_Factor::confirm_app( self::$user, WP_Two_Factor::get_code( $secret, intdiv( time(), 30 ) - 1 ) );
		$this->assertIsArray( $codes );
		return array( $secret, $codes );
	}

	private function get_ways( array $login = array() ): array {
		return array_keys( wp_get_open_login_steps( self::$user, array(), $login ) );
	}

	/**
	 * The examples of RFC 6238, with 6 of their 8 digits. The secret is "12345678901234567890".
	 *
	 * @dataProvider data_codes
	 */
	public function test_codes( int $time, string $code ) {
		$this->assertSame( $code, WP_Two_Factor::get_code( 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', intdiv( $time, 30 ) ) );
	}

	public function data_codes(): array {
		return array(
			array( 59, '287082' ),
			array( 1111111109, '081804' ),
			array( 1111111111, '050471' ),
			array( 1234567890, '005924' ),
			array( 2000000000, '279037' ),
			array( 20000000000, '353130' ),
		);
	}

	public function test_set_up() {
		$app = WP_Two_Factor::start_app( self::$user );
		$this->assertMatchesRegularExpression( '/^[A-Z2-7]{32}$/', $app['secret'] );
		$this->assertStringStartsWith( 'otpauth://totp/' . rawurlencode( get_option( 'blogname' ) ) . ':twofactor?secret=' . $app['secret'], $app['uri'] );
		$this->assertFalse( WP_Two_Factor::is_on( self::$user->ID ) );
		$this->assertSame( array(), $this->get_ways() );

		$code  = WP_Two_Factor::get_code( $app['secret'], intdiv( time(), 30 ) );
		$wrong = '000000' === $code ? '000001' : '000000';
		$this->assertWPError( WP_Two_Factor::confirm_app( self::$user, $wrong ) );
		$this->assertFalse( WP_Two_Factor::is_on( self::$user->ID ) );

		list( $secret, $codes ) = $this->turn_on();
		$this->assertCount( 10, array_unique( $codes ) );
		$this->assertSame( array( 'core/two-factor' ), $this->get_ways() );
		$this->assertSame( array(), $this->get_ways( array( 'second_factor' => true ) ) );
		$this->assertCount( 1, $this->mails );

		// Nothing in the database can be used.
		$stored = wp_json_encode( get_user_meta( self::$user->ID ) );
		$this->assertStringNotContainsString( $secret, $stored );
		foreach ( $codes as $code ) {
			$this->assertStringNotContainsString( $code, $stored );
			$this->assertStringNotContainsString( str_replace( '-', '', $code ), $stored );
		}
	}

	public function test_a_code_of_the_app_works_once() {
		list( $secret ) = $this->turn_on();
		$now            = intdiv( time(), 30 );
		$this->assertFalse( WP_Two_Factor::check_app_code( self::$user, WP_Two_Factor::get_code( $secret, $now - 1 ) ), 'It was used for the setup.' );
		$this->assertTrue( WP_Two_Factor::check_app_code( self::$user, WP_Two_Factor::get_code( $secret, $now ) ) );
		$this->assertFalse( WP_Two_Factor::check_app_code( self::$user, WP_Two_Factor::get_code( $secret, $now ) ) );
		$this->assertFalse( WP_Two_Factor::check_app_code( self::$user, WP_Two_Factor::get_code( $secret, $now + 3 ) ) );
		$this->assertFalse( WP_Two_Factor::check_app_code( self::$user, '' ) );
	}

	public function test_a_recovery_code_works_once() {
		list( , $codes ) = $this->turn_on();
		$this->assertTrue( WP_Two_Factor::use_recovery_code( self::$user, ' ' . strtoupper( $codes[3] ) ) );
		$this->assertFalse( WP_Two_Factor::use_recovery_code( self::$user, $codes[3] ) );
		$this->assertTrue( WP_Two_Factor::use_recovery_code( self::$user, str_replace( '-', ' ', $codes[0] ) ) );
		$this->assertSame( 8, WP_Two_Factor::get_state( self::$user->ID )['recovery']['left'] );
		$this->assertFalse( WP_Two_Factor::use_recovery_code( self::$user, '' ) );

		$new = WP_Two_Factor::create_recovery_codes( self::$user->ID );
		$this->assertFalse( WP_Two_Factor::use_recovery_code( self::$user, $codes[1] ) );
		$this->assertTrue( WP_Two_Factor::use_recovery_code( self::$user, $new[1] ) );
	}

	/**
	 * When the salts change, nobody is locked out, and two-factor authentication does not go off.
	 */
	public function test_other_salts() {
		list( $secret, $codes ) = $this->turn_on();
		add_filter( 'salt', static fn( $salt ) => $salt . 'new' );

		$this->assertTrue( WP_Two_Factor::is_app_broken( self::$user->ID ) );
		$this->assertFalse( WP_Two_Factor::check_app_code( self::$user, WP_Two_Factor::get_code( $secret, intdiv( time(), 30 ) ) ) );
		$this->assertSame( array( 'core/two-factor' ), $this->get_ways() );
		$this->assertSame( array( 'recovery' ), array_keys( WP_Two_Factor::get_ways( self::$user ) ) );
		foreach ( $codes as $code ) {
			$this->assertTrue( WP_Two_Factor::use_recovery_code( self::$user, $code ) );
		}
		$this->assertSame( array( 'core/email-code' ), $this->get_ways() );
	}

	/**
	 * @dataProvider data_damaged
	 *
	 * @param mixed $value The value.
	 */
	public function test_damaged_data_does_not_turn_it_off( $value ) {
		$this->turn_on();
		update_user_meta( self::$user->ID, WP_Two_Factor::APP_KEY, $value );
		delete_user_meta( self::$user->ID, WP_Two_Factor::RECOVERY_KEY );
		$this->assertSame( array( 'core/email-code' ), $this->get_ways() );
	}

	public function data_damaged(): array {
		return array(
			array( array() ),
			array( 'text' ),
			array( array( 'secret' => null ) ),
			array( array( 'secret' => 'AAAA' ) ),
		);
	}

	public function test_confirming_a_session_has_the_limit_too() {
		list( , $codes ) = $this->turn_on();
		$this->mails     = array();
		$this->assertSame( 'two_factor_empty', WP_Two_Factor::confirm( self::$user, ' ' )->get_error_code() );
		for ( $i = 0; $i < WP_Login_Limit::TRIES; $i++ ) {
			$this->assertSame( 'two_factor_wrong_code', WP_Two_Factor::confirm( self::$user, 'abcdef' )->get_error_code() );
		}
		$this->assertSame( 'login_step_wait', WP_Two_Factor::confirm( self::$user, $codes[0] )->get_error_code() );
	}

	public function test_import() {
		$secret = 'jbsw y3dp ehpk 3pxp';
		$this->assertWPError( WP_Two_Factor::import( self::$user->ID, 'not a secret!' ) );
		$this->assertWPError( WP_Two_Factor::import( self::$user->ID, array() ) );
		$hashes = array( wp_hash_password( '12345678' ), wp_fast_hash( '87654321' ), 'plain', null );
		$this->assertSame( 2, WP_Two_Factor::import( self::$user->ID, $secret, $hashes, true ) );
		$this->assertFalse( WP_Two_Factor::is_on( self::$user->ID ) );

		$this->assertSame( 2, WP_Two_Factor::import( self::$user->ID, $secret, $hashes ) );
		$this->assertTrue( WP_Two_Factor::check_app_code( self::$user, WP_Two_Factor::get_code( 'JBSWY3DPEHPK3PXP', intdiv( time(), 30 ) ) ) );
		$this->assertTrue( WP_Two_Factor::use_recovery_code( self::$user, '1234 5678' ) );
		$this->assertTrue( WP_Two_Factor::use_recovery_code( self::$user, '87654321' ) );
		$this->assertFalse( WP_Two_Factor::use_recovery_code( self::$user, 'plain' ) );
		$this->assertWPError( WP_Two_Factor::import( self::$user->ID, $secret ), 'It does not replace anything.' );
	}

	public function test_a_session_is_confirmed_for_ten_minutes() {
		$this->assertTrue( WP_Two_Factor::is_confirmed( self::$user->ID ), 'Without a second factor, there is nothing to ask for.' );
		list( , $codes ) = $this->turn_on();
		$sessions        = WP_Session_Tokens::get_instance( self::$user->ID );
		$expiration      = time() + 1000;
		$token           = $sessions->create( $expiration );
		// The login has the step, so this session is only pending. Make one that is done.
		$this->assertNull( $sessions->get( $token ) );
		WP_Pending_Login::set_method( self::$user->ID, 'test', true );
		$token                       = $sessions->create( $expiration );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( self::$user->ID, $expiration, 'logged_in', $token );

		$this->assertFalse( WP_Two_Factor::is_confirmed( self::$user->ID ) );
		$this->assertWPError( WP_Two_Factor::confirm( self::$user, 'wrong' ) );
		$this->assertFalse( WP_Two_Factor::is_confirmed( self::$user->ID ) );
		$this->assertTrue( WP_Two_Factor::confirm( self::$user, $codes[0] ) );
		$this->assertTrue( WP_Two_Factor::is_confirmed( self::$user->ID ) );

		$sessions->update( $token, array( 'two_factor' => time() - 10 * MINUTE_IN_SECONDS - 1 ) + $sessions->get( $token ) );
		$this->assertFalse( WP_Two_Factor::is_confirmed( self::$user->ID ) );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
	}

	/**
	 * Gives the current user a session that has had no second factor for some time.
	 *
	 * @param array $values What the session has.
	 */
	private function log_in( array $values = array() ): void {
		wp_set_current_user( self::$user->ID );
		WP_Pending_Login::set_method( self::$user->ID, 'test', true );
		$sessions = WP_Session_Tokens::get_instance( self::$user->ID );
		$token    = $sessions->create( time() + 1000 );
		$sessions->update( $token, $values + $sessions->get( $token ) );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( self::$user->ID, time() + 1000, 'logged_in', $token );
	}

	private function create_application_password( array $values = array() ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/wp/v2/users/me/application-passwords' );
		$request->set_body_params( $values + array( 'name' => 'App ' . wp_generate_uuid4() ) );
		return rest_do_request( $request );
	}

	public function test_an_application_password_needs_a_code() {
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		$this->log_in();
		$this->assertSame( 201, $this->create_application_password( array( 'account_confirmation' => 'password' ) )->get_status(), 'Without a second factor.' );

		list( , $codes ) = $this->turn_on();
		$response        = $this->create_application_password();
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'two_factor_needed', $response->get_data()['code'] );
		$this->assertSame( 'two_factor_wrong_code', $this->create_application_password( array( 'two_factor_code' => 'abcdef' ) )->get_data()['code'] );
		$this->assertSame( 'two_factor_needed', $this->create_application_password( array( 'two_factor_code' => array( $codes[0] ) ) )->get_data()['code'] );
		$this->assertSame( 201, $this->create_application_password( array( 'two_factor_code' => $codes[0] ) )->get_status() );
		$this->assertSame( 201, $this->create_application_password()->get_status(), 'For ten minutes.' );

		// WordPress checks the permissions again for the headers of the answer.
		WP_Login_Limit::clear( self::$user );
		wp_set_current_user( self::$user->ID );
		$before = $_COOKIE[ LOGGED_IN_COOKIE ];
		$this->log_in();
		$request = new WP_REST_Request( 'POST', '/wp/v2/users/me/application-passwords' );
		$request->set_body_params(
			array(
				'name'            => 'App',
				'two_factor_code' => 'wrong',
			)
		);
		$response = rest_get_server()->dispatch( $request );
		apply_filters( 'rest_post_dispatch', $response, rest_get_server(), $request );
		$this->assertSame( 1, WP_Login_Limit::read( self::$user->ID )['count'], 'One wrong code counts once.' );
		$_COOKIE[ LOGGED_IN_COOKIE ] = $before;

		// With an application password, there is no session.
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$this->assertSame( 403, $this->create_application_password()->get_status() );
		$this->assertSame( 201, $this->create_application_password( array( 'two_factor_code' => $codes[1] ) )->get_status() );
		$this->assertSame( 403, $this->create_application_password()->get_status() );
		$this->assertCount( 4, WP_Application_Passwords::get_user_application_passwords( self::$user->ID ) );
	}

	public function test_a_code_by_email_confirms_only_when_there_is_nothing_else() {
		$this->turn_on();
		$this->log_in( array( 'login_steps' => array( 'core/email-code' => time() ) ) );
		$this->assertFalse( WP_Two_Factor::is_confirmed( self::$user->ID ) );
		add_filter( 'salt', static fn( $salt ) => $salt . 'new' );
		$this->log_in( array( 'login_steps' => array( 'core/email-code' => time() ) ) );
		$this->assertFalse( WP_Two_Factor::is_confirmed( self::$user->ID ), 'There are recovery codes.' );
		delete_user_meta( self::$user->ID, WP_Two_Factor::RECOVERY_KEY );
		$this->assertTrue( WP_Two_Factor::is_confirmed( self::$user->ID ) );
		$this->log_in( array( 'login_steps' => array( 'core/email-code' => time() - 10 * MINUTE_IN_SECONDS - 1 ) ) );
		$this->assertFalse( WP_Two_Factor::is_confirmed( self::$user->ID ) );
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		$this->assertSame( 'two_factor_no_code', $this->create_application_password()->get_data()['code'] );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
	}

	/**
	 * @dataProvider data_pages_for_apps
	 */
	public function test_the_pages_for_apps_ask_for_a_code( callable $open ) {
		$this->turn_on();
		$this->log_in();
		$stop = static function ( $location ) {
			throw new RuntimeException( $location );
		};
		add_filter( 'wp_redirect', $stop );
		$_REQUEST = array(
			'app_name'    => 'A & B',
			'success_url' => 'https://app.example/?a=1&b=2',
		);
		try {
			$open();
			$this->fail( 'It did not ask.' );
		} catch ( RuntimeException $error ) {
			wp_parse_str( wp_parse_url( $error->getMessage(), PHP_URL_QUERY ), $query );
			$this->assertSame( 'confirm_two_factor', $query['action'] );
			wp_parse_str( wp_parse_url( $query['redirect_to'], PHP_URL_QUERY ), $query );
			$this->assertSame( 'https://app.example/?a=1&b=2', $query['success_url'] );
		}

		WP_Two_Factor::confirm_session( self::$user );
		$open();
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
	}

	public static function data_pages_for_apps(): array {
		return array(
			// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- It has the name of the file.
			'a password'   => array( static fn() => do_action( 'load-authorize-application.php' ) ),
			'a connection' => array( static fn() => do_action( 'wp_before_oauth_consent', wp_get_current_user(), add_query_arg( 'success_url', rawurlencode( 'https://app.example/?a=1&b=2' ), site_url( 'wp-login.php?action=authorize_app' ) ) ) ),
		);
	}

	public function test_turning_it_on_needs_the_password_or_a_code_by_email() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$mails = array();
		add_filter(
			'pre_wp_mail',
			static function ( $sent, $mail ) use ( &$mails ) {
				$mails[] = $mail['message'];
				return true;
			},
			20,
			2
		);
		$set_up = static function () {
			$secret = WP_Two_Factor::start_app( self::$user )['secret'];
			return wp_admin_app_confirm_two_factor_app( WP_Two_Factor::get_code( $secret, intdiv( time(), 30 ) ) );
		};

		$this->log_in();
		$this->assertWPError( $set_up() );
		$this->assertWPError( wp_admin_app_confirm_two_factor( 'wrong' ) );
		$this->assertWPError( wp_admin_app_confirm_two_factor( '', 'email' ) );
		$this->assertWPError( wp_admin_app_confirm_two_factor( '000000', 'email' ), 'There is no code.' );
		$this->assertWPError( $set_up() );
		$this->assertTrue( wp_admin_app_confirm_two_factor( 'password' ) );
		$this->assertIsArray( $set_up() );
		WP_Two_Factor::turn_off( self::$user );

		// By email, in another session.
		$this->log_in();
		$this->assertWPError( $set_up() );
		$mails = array();
		$this->assertTrue( _wp_send_identity_code() );
		preg_match( '/^\d{6}$/m', $mails[0], $code );
		$first = $_COOKIE[ LOGGED_IN_COOKIE ];
		$this->log_in();
		$this->assertWPError( wp_admin_app_confirm_two_factor( $code[0], 'email' ), 'It belongs to one session.' );
		$_COOKIE[ LOGGED_IN_COOKIE ] = $first;
		$this->assertTrue( wp_admin_app_confirm_two_factor( $code[0], 'email' ) );
		$this->assertWPError( wp_admin_app_confirm_two_factor( $code[0], 'email' ), 'It works once.' );
		$this->assertIsArray( $set_up() );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
	}

	/**
	 * @dataProvider data_passwords
	 */
	public function test_every_password_can_confirm( string $password, bool $has_slashes ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		wp_set_password( $has_slashes ? wp_slash( $password ) : $password, self::$user->ID );
		$this->log_in();
		$this->assertWPError( wp_admin_app_confirm_two_factor( $password . 'x' ) );
		$this->assertTrue( wp_admin_app_confirm_two_factor( $password ) );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
	}

	public static function data_passwords(): array {
		return array(
			'from the profile' => array( 'it\'s "mine" \\o/', true ),
			'from WP-CLI'      => array( 'it\'s "mine" \\o/', false ),
		);
	}

	public function test_recovery_codes_are_too_long_to_find_them() {
		list( , $codes ) = $this->turn_on();
		$this->assertMatchesRegularExpression( '/^[a-z2-9]{4}(-[a-z2-9]{4}){3}$/', $codes[0] );
		$bits = WP_Two_Factor::RECOVERY_CODE_LENGTH * log( strlen( WP_Two_Factor::LETTERS ), 2 ) - log( WP_Two_Factor::RECOVERY_CODES, 2 );
		$this->assertGreaterThan( 75, $bits );
	}

	public function test_a_reset_needs_the_code_of_the_administrator() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$other = self::factory()->user->create();
		$this->turn_on();
		$this->log_in();
		$this->assertSame( 'two_factor_not_confirmed', wp_admin_app_reset_two_factor( $other )->get_error_code() );
		WP_Two_Factor::confirm_session( self::$user );
		$this->assertTrue( wp_admin_app_reset_two_factor( $other ) );
		$this->assertSame( 'user_unknown', wp_admin_app_reset_two_factor( 999999 )->get_error_code() );

		// Without a second factor, it is the password.
		WP_Two_Factor::turn_off( self::$user );
		$this->log_in();
		$this->assertSame( 'two_factor_not_confirmed', wp_admin_app_reset_two_factor( $other )->get_error_code() );
		$this->assertTrue( wp_admin_app_confirm_two_factor( 'password' ) );
		$this->assertTrue( wp_admin_app_reset_two_factor( $other ) );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
	}

	public function test_an_empty_row_does_not_turn_it_off() {
		update_user_meta( self::$user->ID, WP_Two_Factor::APP_KEY, '' );
		$this->assertSame( array( 'core/email-code' ), $this->get_ways() );
	}

	public function test_the_last_recovery_code_is_enough() {
		$this->turn_on();
		add_filter( 'salt', static fn( $salt ) => $salt . 'new' );
		delete_user_meta( self::$user->ID, WP_Two_Factor::RECOVERY_KEY );
		$this->assertSame( array(), array_keys( wp_get_open_login_steps( self::$user, array( 'core/two-factor' ) ) ) );
	}

	public function test_few_codes_are_a_notification() {
		wp_set_current_user( self::$user->ID );
		$get             = static fn() => array_column( wp_get_notifications( array( 'kinds' => array( 'core/two-factor' ) ) ), 'title', 'id' );
		$this->assertSame( array(), $get() );
		list( , $codes ) = $this->turn_on();
		for ( $i = 0; $i < 7; $i++ ) {
			WP_Two_Factor::use_recovery_code( self::$user, $codes[ $i ] );
		}
		$this->assertSame( array(), $get() );
		$this->assertArrayNotHasKey( 'core/two-factor', wp_get_notification_counts() );
		WP_Two_Factor::use_recovery_code( self::$user, $codes[7] );
		$this->assertSame( array( 'core/two-factor/codes' => 'You have only 2 recovery codes left' ), $get() );
		$this->assertSame( 1, wp_get_notification_counts()['core/two-factor'] );
		wp_postpone_notification( 'core/two-factor/codes' );
		$this->assertArrayNotHasKey( 'core/two-factor', wp_get_notification_counts() );

		// Another problem is another notification.
		add_filter( 'salt', static fn( $salt ) => $salt . 'new' );
		$this->assertSame( array( 'core/two-factor/app' ), array_keys( $get() ) );
		wp_set_current_user( 0 );
		$this->assertSame( array(), $get() );
	}

	public function test_turn_off() {
		$this->turn_on();
		WP_Two_Factor::turn_off( self::$user );
		$this->assertSame( array(), $this->get_ways() );
		$this->assertStringNotContainsString( 'two_factor', wp_json_encode( array_keys( get_user_meta( self::$user->ID ) ) ) );
	}

	/**
	 * Another generator made this one, with the same text and pattern.
	 */
	public function test_qr_code() {
		$rows = array_map( static fn( $row ) => implode( '', array_map( 'intval', $row ) ), WP_QR_Code::get_modules( 'https://example.com/', 3 ) );
		$this->assertCount( 25, $rows );
		$this->assertSame( '16dec115c83aa60ce70a31bf66f1cfd9', md5( implode( "\n", $rows ) ) );

		$this->assertSame( array(), WP_QR_Code::get_modules( str_repeat( 'x', 413 ) ) );
		$this->assertCount( 77, WP_QR_Code::get_modules( str_repeat( 'x', 412 ) ) );
		$this->assertStringContainsString( 'aria-label="A &quot;code&quot;"', WP_QR_Code::get_svg( 'x', 'A "code"' ) );
	}
}
