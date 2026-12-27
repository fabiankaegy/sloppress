<?php
/**
 * Tests that somebody with only a session can not change the password or the email address of an account.
 *
 * @group auth
 * @group login
 *
 * @covers ::_wp_check_account_change
 */
class Tests_Login_AccountChanges extends WP_UnitTestCase {
	private static WP_User $user;
	private static WP_User $other;
	private array $mails = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$user  = $factory->user->create_and_get(
			array(
				'user_pass' => 'password',
				'role'      => 'administrator',
			)
		);
		self::$other = $factory->user->create_and_get();
		if ( is_multisite() ) {
			grant_super_admin( self::$user->ID );
		}
	}

	public function set_up() {
		parent::set_up();
		add_filter(
			'pre_wp_mail',
			function ( $sent, $mail ) {
				$this->mails[] = $mail;
				return true;
			},
			10,
			2
		);
		$this->log_in();
	}

	public function tear_down() {
		unset( $_COOKIE[ LOGGED_IN_COOKIE ], $GLOBALS['wp_rest_application_password_uuid'] );
		( new ReflectionProperty( WP_Pending_Login::class, 'method' ) )->setValue( null, null );
		parent::tear_down();
	}

	private function log_in(): void {
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		wp_set_current_user( self::$user->ID );
		WP_Pending_Login::set_method( self::$user->ID, 'test', true );
		$token                       = WP_Session_Tokens::get_instance( self::$user->ID )->create( time() + 1000 );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( self::$user->ID, time() + 1000, 'logged_in', $token );
	}

	private function request( array $values, string $id = 'me' ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', "/wp/v2/users/$id" );
		$request->set_body_params( $values );
		return rest_do_request( $request );
	}

	/**
	 * @dataProvider data_changes
	 */
	public function test_rest( array $change ) {
		foreach ( array( 'me', (string) self::$user->ID, (string) self::$other->ID ) as $id ) {
			$response = $this->request( $change, $id );
			$this->assertSame( 403, $response->get_status(), $id );
			$this->assertSame( 'account_not_confirmed', $response->get_data()['code'] );
		}
		$this->assertSame( 'identity_wrong', $this->request( $change + array( 'account_confirmation' => 'wrong' ) )->get_data()['code'] );
		$this->assertSame( 403, $this->request( $change + array( 'account_confirmation' => array( 'password' ) ) )->get_status() );
		$this->assertSame( 200, $this->request( $change + array( 'account_confirmation' => 'password' ) )->get_status() );
	}

	public static function data_changes(): array {
		return array(
			'email'    => array( array( 'email' => 'thief@example.org' ) ),
			'password' => array( array( 'password' => 'of-the-thief' ) ),
		);
	}

	public function test_other_changes_ask_for_nothing() {
		$this->assertSame( 200, $this->request( array( 'first_name' => 'Mara' ) )->get_status() );
		$this->assertSame( 200, $this->request( array( 'email' => strtoupper( self::$user->user_email ) ) )->get_status(), 'The same address.' );
	}

	public function test_it_counts_for_an_hour_in_one_session() {
		$this->assertTrue( _wp_confirm_identity( 'password', 'password' ) );
		$this->assertSame( 200, $this->request( array( 'email' => 'new@example.org' ) )->get_status() );
		$this->log_in();
		$this->assertSame( 403, $this->request( array( 'email' => 'other@example.org' ) )->get_status() );
	}

	public function test_the_code_goes_to_the_old_address() {
		$old = self::$user->user_email;
		$this->assertSame( 403, $this->request( array( 'email' => 'thief@example.org' ) )->get_status() );
		$this->assertTrue( _wp_send_identity_code() );
		$this->assertSame( array( $old ), array_column( $this->mails, 'to' ) );
		preg_match( '/^\d{6}$/m', $this->mails[0]['message'], $code );
		$this->assertTrue( _wp_confirm_identity( $code[0], 'email' ) );
		$this->assertSame( 200, $this->request( array( 'email' => 'new@example.org' ) )->get_status() );
	}

	public function test_a_program_can_only_change_others() {
		$use = static function ( WP_User $user ) {
			$GLOBALS['wp_rest_application_password_uuid'] = WP_Application_Passwords::create_new_application_password( $user->ID, array( 'name' => 'App' ) )[1]['uuid'];
		};
		$id  = (string) self::$other->ID;
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$this->assertSame( 'account_not_confirmed', $this->request( array( 'email' => 'new@example.org' ), $id )->get_data()['code'], 'No session is no sign of a program.' );
		$use( self::$other );
		$this->assertSame( 'account_not_confirmed', $this->request( array( 'email' => 'new@example.org' ), $id )->get_data()['code'], 'The one of somebody else.' );

		$use( self::$user );
		$this->assertSame( 200, $this->request( array( 'email' => 'new@example.org' ), $id )->get_status() );
		$this->assertSame( 200, $this->request( array( 'password' => 'new' ), $id )->get_status() );
		foreach ( array(
			array( 'email' => 'thief@example.org' ),
			array( 'password' => 'of-the-thief' ),
			array(
				'password'             => 'x',
				'account_confirmation' => 'password',
			),
		) as $change ) {
			$response = $this->request( $change );
			$this->assertSame( 403, $response->get_status() );
			$this->assertSame( 'account_not_for_programs', $response->get_data()['code'] );
			$this->assertStringContainsString( 'WP-CLI', $response->get_data()['message'] );
		}
		$this->assertSame( 200, $this->request( array( 'first_name' => 'Mara' ) )->get_status(), 'Everything else works.' );

		// A site that wants it strict.
		add_filter( 'wp_can_program_change_account', '__return_false' );
		$this->assertSame( 403, $this->request( array( 'email' => 'other@example.org' ), $id )->get_status() );

		// Never on a screen of the admin, whatever a plugin says.
		remove_all_filters( 'wp_can_program_change_account' );
		set_current_screen( 'profile' );
		$this->assertSame( 'account_not_confirmed', _wp_check_account_change( self::$other, 'other@example.org', null )->get_error_code() );
		set_current_screen( 'front' );
	}

	public function test_without_the_cookie_of_the_session_it_still_asks() {
		$token                  = wp_get_session_token();
		$_COOKIE[ AUTH_COOKIE ] = wp_generate_auth_cookie( self::$user->ID, time() + 1000, 'auth', $token );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$this->assertSame( self::$user->ID, apply_filters( 'determine_current_user', false ), 'WordPress still knows them.' );
		$this->assertWPError( _wp_check_account_change( self::$user, 'thief@example.org', null ) );
		$this->assertWPError( _wp_check_account_change( self::$user, null, 'of-the-thief', 'password' ) );
		$this->assertWPError( _wp_check_two_factor_for_application_password( new WP_REST_Request() ) );

		// Also with a plugin that says yes to everything.
		add_filter( 'wp_is_request_of_program', '__return_true' );
		$this->assertWPError( _wp_check_account_change( self::$user, 'thief@example.org', null ) );
		unset( $_COOKIE[ AUTH_COOKIE ] );
		$this->assertTrue( _wp_check_account_change( self::$other, 'new@example.org', null ), 'Without a cookie, the plugin decides.' );
	}

	public function test_an_application_password_needs_a_confirmation() {
		$create = static function ( array $values = array() ) {
			$request = new WP_REST_Request( 'POST', '/wp/v2/users/me/application-passwords' );
			$request->set_body_params( array( 'name' => wp_generate_uuid4() ) + $values );
			return rest_do_request( $request );
		};
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		$response = $create();
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'two_factor_needed', $response->get_data()['code'] );
		$this->assertSame( 'account_confirmation', $response->get_data()['data']['field'] );
		$this->assertSame( 403, $create( array( 'account_confirmation' => 'wrong' ) )->get_status() );
		$this->assertSame( array(), WP_Application_Passwords::get_user_application_passwords( self::$user->ID ) );
		$this->assertSame( 201, $create( array( 'account_confirmation' => 'password' ) )->get_status() );
		$this->assertSame( 201, $create()->get_status(), 'For an hour.' );
	}

	public function test_with_a_second_factor_the_password_is_not_enough() {
		$secret = WP_Two_Factor::start_app( self::$user )['secret'];
		$codes  = WP_Two_Factor::confirm_app( self::$user, WP_Two_Factor::get_code( $secret, intdiv( time(), 30 ) ) );
		$change = array( 'email' => 'new@example.org' );
		$this->assertSame( 403, $this->request( $change + array( 'account_confirmation' => 'password' ) )->get_status() );
		$this->assertSame( 200, $this->request( $change + array( 'account_confirmation' => $codes[0] ) )->get_status() );
	}

	public function test_the_ability() {
		$run = static fn() => wp_get_ability( 'core/user-update' )->execute(
			array(
				'where' => array( 'id' => self::$other->ID ),
				'data'  => array( 'email' => 'thief@example.org' ),
			)
		);
		if ( ! wp_get_ability( 'core/user-update' ) ) {
			$this->markTestSkipped( 'The ability is not here.' );
		}
		$error = $run();
		$this->assertSame( 'account_only_by_person', $error->get_error_code() );
		$this->assertStringContainsString( get_edit_user_link( self::$other->ID ), $error->get_error_message() );
		// An agent would ask for it in a chat.
		$this->assertDoesNotMatchRegularExpression( '/password|code/i', $error->get_error_message() );
		_wp_confirm_identity( 'password', 'password' );
		$this->assertIsArray( $run() );
	}

	public function test_the_rows_in_the_form() {
		$get = static function ( $field ) {
			ob_start();
			_wp_print_account_confirmation_row( self::$other, $field );
			return ob_get_clean();
		};
		foreach ( array( 'email', 'password' ) as $field ) {
			$this->assertStringContainsString( 'type="password"', $get( $field ) );
			$this->assertStringContainsString( 'for=account', $get( $field ) );
			$this->assertStringNotContainsString( 'data-confirmed', $get( $field ) );
		}
		$this->assertStringContainsString( 'disabled', $get( 'password' ), 'Without JavaScript, the form sends only one answer.' );
		$this->assertStringNotContainsString( 'disabled', $get( 'email' ) );
		_wp_confirm_identity( 'password', 'password' );
		// They are there, because the confirmation can be too old when someone saves.
		$this->assertStringContainsString( 'data-confirmed', $get( 'email' ) );
	}

	/** Sends the answer before the form. */
	private function ask( ?string $answer, bool $has_nonce = true ): array {
		$_POST                = array_filter( array( 'account_confirmation' => $answer ), 'is_string' );
		$_REQUEST['_wpnonce'] = $has_nonce ? wp_create_nonce( 'confirm-account' ) : 'wrong';
		$die                  = static fn() => static fn() => throw new WPDieException();
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', $die );
		ob_start();
		try {
			// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- The ajax actions of WordPress have dashes.
			do_action( 'wp_ajax_confirm-account' );
		} catch ( WPDieException ) {
			unset( $_POST['account_confirmation'], $_REQUEST['_wpnonce'] );
		}
		remove_filter( 'wp_doing_ajax', '__return_true' );
		return json_decode( ob_get_clean(), true );
	}

	public function test_the_answer_before_the_form() {
		$answer = $this->ask( 'password', false );
		$this->assertFalse( $answer['success'] );
		$this->assertSame( wp_create_nonce( 'confirm-account' ), $answer['data']['nonce'] );
		$this->assertFalse( _wp_is_account_confirmed() );

		for ( $i = 0; $i < 20; $i++ ) {
			$this->assertFalse( $this->ask( null )['success'], 'To ask is no attempt.' );
		}
		$this->assertSame( 'This password is not correct.', $this->ask( 'wrong' )['data']['message'] );
		$this->assertFalse( _wp_is_account_confirmed() );
		$this->assertTrue( $this->ask( 'password' )['success'] );
		$this->assertTrue( _wp_is_account_confirmed() );
		$this->assertTrue( $this->ask( null )['success'] );
	}

	public function test_wrong_answers_before_the_form_have_a_limit() {
		for ( $i = 0; $i < 20; $i++ ) {
			$this->assertFalse( $this->ask( 'wrong' )['success'] );
		}
		$this->assertFalse( $this->ask( 'password' )['success'] );
	}

	/** A plugin with a form of its own has to ask on its own, see FORK.md. */
	public function test_the_old_address_hears_of_a_change_by_a_plugin() {
		$old = self::$user->user_email;
		$this->assertSame(
			self::$user->ID,
			wp_update_user(
				array(
					'ID'         => self::$user->ID,
					'user_email' => 'new@example.org',
				)
			)
		);
		$this->assertContains( $old, array_column( $this->mails, 'to' ) );
	}
}
