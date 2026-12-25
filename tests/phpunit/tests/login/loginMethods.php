<?php
/**
 * Tests other ways to log in, and the code by email.
 *
 * @group auth
 * @group login
 *
 * @covers ::wp_register_login_method
 * @covers ::wp_get_only_login_method
 * @covers ::_wp_refuse_password_login
 * @covers ::_wp_count_login_attempt
 * @covers WP_Login_Email_Code
 */
class Tests_Login_LoginMethods extends WP_UnitTestCase {
	private static WP_User $admin;
	private static WP_User $editor;

	/**
	 * The emails, as `subject` and `message`.
	 *
	 * @var array[]
	 */
	private array $mails = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		foreach ( array(
			'admin'  => 'administrator',
			'editor' => 'editor',
		) as $name => $role ) {
			self::${$name} = $factory->user->create_and_get(
				array(
					'user_login' => "methods_$name",
					'user_pass'  => 'password',
					'user_email' => "methods-$name@example.org",
					'role'       => $role,
				)
			);
		}
	}

	public function set_up() {
		parent::set_up();
		$this->forget();
		wp_set_current_user( 0 );
		add_filter(
			'send_cookie',
			static function ( $send, $name, $value ) {
				if ( PENDING_LOGIN_COOKIE === $name ) {
					$_COOKIE[ $name ] = trim( $value );
				}
				return false;
			},
			10,
			3
		);
		add_filter(
			'pre_wp_mail',
			function ( $sent, $mail ) {
				$this->mails[] = $mail;
				return true;
			},
			10,
			2
		);
	}

	public function tear_down() {
		$this->forget();
		unset( $_POST['two_factor_code'], $_POST['two_factor_send'] );
		parent::tear_down();
	}

	private function forget(): void {
		$GLOBALS['wp_login_methods'] = null;
		$GLOBALS['wp_login_steps']   = null;
		unset( $_COOKIE[ PENDING_LOGIN_COOKIE ], $_COOKIE[ LOGGED_IN_COOKIE ] );
		foreach ( array( 'held', 'method' ) as $name ) {
			( new ReflectionProperty( WP_Pending_Login::class, $name ) )->setValue( null, null );
		}
	}

	private function allow_only_acme(): void {
		add_action(
			'login_methods_init',
			static function () {
				wp_register_login_method(
					'test/acme',
					array(
						'label' => 'Acme',
						'url'   => '__return_empty_string',
					)
				);
			}
		);
		$GLOBALS['wp_login_methods'] = null;
		update_option( 'login_only_with', 'test/acme' );
	}

	private function start_login_with_code(): WP_Pending_Login {
		$this->allow_only_acme();
		$this->assertInstanceOf(
			WP_User::class,
			wp_signon(
				array(
					'user_login'    => 'methods_admin',
					'user_password' => 'password',
				)
			)
		);
		$login = WP_Pending_Login::get_current();
		$this->assertSame( 'core/email-code', $login->get_step()['name'] );
		ob_start();
		WP_Login_Email_Code::render( self::$admin );
		$this->assertStringNotContainsString( 'methods-admin@example.org', ob_get_clean() );
		return $login;
	}

	private function get_code(): string {
		$this->assertSame( 1, preg_match( '/^\d{6}$/m', end( $this->mails )['message'], $matches ) );
		return $matches[0];
	}

	private function answer( $code ) {
		$_POST['two_factor_code'] = $code;
		return WP_Login_Email_Code::submit( self::$admin );
	}

	public function test_registration() {
		add_action(
			'login_methods_init',
			static function () {
				foreach ( array(
					'b' => 20,
					'a' => 5,
				) as $name => $order ) {
					wp_register_login_method(
						"test/$name",
						array(
							'label' => $name,
							'url'   => '__return_empty_string',
							'order' => $order,
						)
					);
				}
			}
		);
		$this->assertSame( array( 'test/a', 'test/b' ), array_keys( wp_get_login_methods() ) );

		$this->setExpectedIncorrectUsage( 'wp_register_login_method' );
		$this->assertFalse( wp_register_login_method( 'test/c', array() ) );
	}

	public function test_the_rule_needs_an_active_plugin() {
		update_option( 'login_only_with', 'test/acme' );
		$this->assertNull( wp_get_only_login_method() );
		$this->assertInstanceOf( WP_User::class, wp_authenticate( 'methods_editor', 'password' ) );

		$this->allow_only_acme();
		$this->assertSame( 'test/acme', wp_get_only_login_method() );
	}

	public function test_passwords_are_refused_and_say_nothing() {
		$this->allow_only_acme();
		$messages = array();
		foreach (
			array(
				array( 'methods_editor', 'password' ),
				array( 'methods_editor', 'wrong' ),
				array( 'methods_admin', 'wrong' ),
				array( 'nobody', 'password' ),
			) as $credentials
		) {
			$result = wp_authenticate( ...$credentials );
			$this->assertWPError( $result );
			$messages[] = $result->get_error_code() . $result->get_error_message();
		}
		$this->assertCount( 1, array_unique( $messages ) );

		$this->assertInstanceOf( WP_User::class, wp_authenticate( 'methods_admin', 'password' ) );

		// A plugin that finds out who someone is on `authenticate`, without a password.
		add_filter( 'authenticate', static fn() => self::$editor, 50 );
		$this->assertInstanceOf( WP_User::class, wp_authenticate( '', '' ) );
	}

	/**
	 * @group ms-required
	 */
	public function test_only_who_can_change_the_rule_has_the_way_back() {
		$this->allow_only_acme();
		$super = self::factory()->user->create_and_get( array( 'user_pass' => 'password' ) );
		grant_super_admin( $super->ID );
		$this->assertInstanceOf( WP_User::class, wp_authenticate( 'methods_admin', 'password' ), 'The site has decided it.' );

		update_option( 'login_only_with', '' );
		update_site_option( 'login_only_with', 'test/acme' );
		$this->assertSame( 'test/acme', wp_get_only_login_method(), 'It counts for every site.' );
		$this->assertWPError( wp_authenticate( 'methods_admin', 'password' ), 'The network has decided it.' );
		$this->assertInstanceOf( WP_User::class, wp_authenticate( $super->user_login, 'password' ) );
	}

	public function test_code_by_email() {
		$login = $this->start_login_with_code();
		$this->assertCount( 1, $this->mails );
		$this->assertSame( 'methods-admin@example.org', $this->mails[0]['to'] );
		$code = $this->get_code();

		// Showing the page again does not send another one.
		ob_start();
		WP_Login_Email_Code::render( self::$admin );
		ob_end_clean();
		$this->assertCount( 1, $this->mails );

		$this->assertStringNotContainsString( $code, wp_json_encode( get_user_meta( self::$admin->ID ) ) );
		$this->assertWPError( $this->answer( '' ) );
		$this->assertWPError( $this->answer( array( $code ) ) );
		$this->assertWPError( $this->answer( str_pad( (string) ( ( (int) $code + 1 ) % 1000000 ), 6, '0', STR_PAD_LEFT ) ) );
		$this->assertTrue( $this->answer( substr( $code, 0, 3 ) . ' ' . substr( $code, 3 ) ) );
		$this->assertWPError( $this->answer( $code ), 'It works once.' );
		$this->assertContains( get_option( 'admin_email' ), array_column( $this->mails, 'to' ), 'The administrator hears about it.' );
	}

	public function test_code_is_for_one_login() {
		$this->start_login_with_code();
		$code = $this->get_code();
		unset( $_COOKIE[ PENDING_LOGIN_COOKIE ] );
		$this->start_login_with_code();
		$this->assertNotSame( $code, $this->get_code() );
		$this->assertWPError( $this->answer( $code ) );
	}

	public function test_new_code_replaces_the_old_one() {
		$this->start_login_with_code();
		$code                     = $this->get_code();
		$_POST['two_factor_send'] = '1';
		$this->assertSame( 'login_code_sent', WP_Login_Email_Code::submit( self::$admin )->get_error_code() );
		unset( $_POST['two_factor_send'] );
		$this->assertWPError( $this->answer( $code ) );
		$this->assertTrue( $this->answer( $this->get_code() ) );
	}

	public function test_limits() {
		$login = $this->start_login_with_code();
		$code  = $this->get_code();
		$wrong = '000000' === $code ? '000001' : '000000';
		for ( $i = 0; $i < WP_Login_Email_Code::MAX_TRIES; $i++ ) {
			$this->assertSame( 'login_code_wrong', $this->answer( $wrong )->get_error_code() );
		}
		$this->assertSame( 'login_code_used', $this->answer( $code )->get_error_code(), 'The right one does not work anymore.' );

		$_POST['two_factor_send'] = '1';
		for ( $i = 1; $i < WP_Login_Email_Code::MAX_EMAILS; $i++ ) {
			$this->assertSame( 'login_code_sent', WP_Login_Email_Code::submit( self::$admin )->get_error_code() );
		}
		$this->assertSame( 'login_code_emails', WP_Login_Email_Code::submit( self::$admin )->get_error_code() );
		unset( $_POST['two_factor_send'] );

		for ( $i = 0; $i < WP_Login_Email_Code::MAX_TRIES_PER_HOUR; $i++ ) {
			$last = $this->answer( $wrong );
		}
		$this->assertSame( 'login_code_limit', $last->get_error_code() );
	}

	public function test_an_hour_starts_at_one() {
		global $wpdb;
		$this->assertSame( 1, _wp_count_login_attempt( 'test' ) );
		$this->assertSame( 2, _wp_count_login_attempt( 'test' ) );
		$this->assertSame( 1, _wp_count_login_attempt( 'other' ) );
		$wpdb->query( "UPDATE $wpdb->options SET option_value = option_value - 100000 WHERE option_name = '_login_attempts_test'" );
		$this->assertSame( 1, _wp_count_login_attempt( 'test' ) );
	}

	public function test_the_session_knows_the_way() {
		$this->allow_only_acme();
		WP_Pending_Login::set_method( self::$admin->ID, 'test/acme', true );
		add_filter( 'attach_session_information', static fn( $values ) => array( 'login_method' => 'mine' ) + $values );
		$token = WP_Session_Tokens::get_instance( self::$admin->ID )->create( time() + 100 );
		$this->assertSame(
			array(
				'method'        => 'test/acme',
				'second_factor' => true,
			),
			WP_Session_Tokens::get_instance( self::$admin->ID )->get( $token )['login_method']
		);

		// Not for someone else.
		$token = WP_Session_Tokens::get_instance( self::$editor->ID )->create( time() + 100 );
		$this->assertArrayNotHasKey( 'login_method', WP_Session_Tokens::get_instance( self::$editor->ID )->get( $token ) );
	}
}
