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
 * @covers ::wp_finish_login
 * @covers WP_Login_Limit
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
		unset( $_COOKIE[ PENDING_LOGIN_COOKIE ], $_COOKIE[ LOGGED_IN_COOKIE ], $_COOKIE[ LOGIN_RETURN_COOKIE ] );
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

	public function test_the_rule_stays_without_its_plugin() {
		update_option( 'login_only_with', 'test/gone' );
		$this->assertSame( 'test/gone', wp_get_only_login_method() );
		$this->assertWPError( wp_authenticate( 'methods_editor', 'password' ) );
		$this->assertInstanceOf( WP_User::class, wp_authenticate( 'methods_admin', 'password' ) );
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
		$this->start_login_with_code();
		$code  = $this->get_code();
		$wrong = '000000' === $code ? '000001' : '000000';
		for ( $i = 0; $i < WP_Login_Email_Code::MAX_TRIES; $i++ ) {
			$this->assertSame( 'login_code_wrong', $this->answer( $wrong )->get_error_code() );
		}
		$this->assertSame( 'login_code_used', $this->answer( $code )->get_error_code(), 'The right one does not work anymore.' );

		$_POST['two_factor_send'] = '1';
		for ( $i = 1; $i < WP_Login_Limit::EMAILS_PER_ADDRESS; $i++ ) {
			$this->assertSame( 'login_code_sent', WP_Login_Email_Code::submit( self::$admin )->get_error_code() );
		}
		$this->assertSame( 'login_code_emails', WP_Login_Email_Code::submit( self::$admin )->get_error_code() );

		// Someone else does not use up the emails of the administrator.
		$_SERVER['REMOTE_ADDR'] = '192.0.2.7';
		$this->assertSame( 'login_code_sent', WP_Login_Email_Code::submit( self::$admin )->get_error_code() );
		for ( $i = 0; $i < 100; $i++ ) {
			$_SERVER['REMOTE_ADDR'] = "192.0.2.$i";
			WP_Login_Email_Code::submit( self::$admin );
		}
		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
		$this->assertCount( WP_Login_Limit::EMAILS, $this->mails );
	}

	/**
	 * The database does not take the count, for example because it is read-only.
	 */
	public function test_without_a_count_there_are_no_tries() {
		$login = $this->start_login_with_code();
		add_filter( 'query', static fn( $sql ) => str_contains( $sql, '_login_limit_' ) && ! str_starts_with( $sql, 'SELECT' ) ? 'SELECT 1 WHERE 1 = 0' : $sql );
		$_POST['two_factor_code'] = $this->get_code();
		$this->assertSame( 'login_step_wait', $login->submit( $login->get_step() )->get_error_code() );
	}

	/**
	 * @group ms-required
	 */
	public function test_answers_count_for_the_whole_network() {
		WP_Login_Limit::take( self::$admin );
		switch_to_blog( self::factory()->blog->create() );
		WP_Login_Limit::take( self::$admin );
		restore_current_blog();
		$this->assertSame( 2, WP_Login_Limit::read( self::$admin->ID )['count'] );
	}

	/**
	 * A plugin that has a form of its own and checks the password, or that logs people in after a new one.
	 */
	public function test_a_plugin_does_not_get_around_the_rule() {
		$this->allow_only_acme();
		wp_set_auth_cookie( self::$editor->ID );
		$this->assertTrue( WP_Pending_Login::is_held() );
		$login = WP_Pending_Login::get_current();
		$step  = $login->get_step();
		$this->assertSame( 'core/only-method', $step['name'] );
		$this->assertWPError( $login->submit( $step ) );
		$this->assertFalse( $login->finish() );
		ob_start();
		call_user_func( $step['render'], self::$editor );
		$this->assertStringContainsString( 'action=login_with', ob_get_clean() );

		// The way through Acme does not have the step.
		( new ReflectionProperty( WP_Pending_Login::class, 'held' ) )->setValue( null, null );
		$this->assertStringNotContainsString( 'login_step', $this->finish( self::$editor, array( 'state' => $this->start() ) ) );
		$this->assertFalse( WP_Pending_Login::is_held() );
	}

	/**
	 * A plugin for Basic authentication, which asks while WordPress finds out who the current user is.
	 */
	public function test_a_password_in_the_headers() {
		$this->allow_only_acme();
		$calls = 0;
		add_filter(
			'determine_current_user',
			static function () use ( &$calls ) {
				// Without the exception, a mistake here would never end.
				if ( ++$calls > 3 ) {
					throw new RuntimeException( 'It asks itself.' );
				}
				$user = wp_authenticate( 'methods_admin', 'password' );
				return $user instanceof WP_User ? $user->ID : false;
			},
			30
		);
		$GLOBALS['current_user'] = null;
		$this->assertSame( 0, get_current_user_id() );
		$this->assertSame( 1, $calls );
	}

	/**
	 * Finishes a login, and returns the address that it leads to.
	 */
	private function finish( $user, array $args = array() ): string {
		$stop = static function ( $location ) {
			throw new RuntimeException( $location );
		};
		add_filter( 'wp_redirect', $stop, PHP_INT_MAX );
		try {
			wp_finish_login( $user, $args + array( 'method' => 'test/acme' ) );
		} catch ( RuntimeException $error ) {
			return urldecode( $error->getMessage() );
		} finally {
			remove_filter( 'wp_redirect', $stop, PHP_INT_MAX );
		}
	}

	/**
	 * Starts a login with Acme, and returns the state that Acme gets.
	 *
	 * @param string $redirect_to Where to go after it.
	 */
	private function start( string $redirect_to = '' ): string {
		$state = '';
		add_action(
			'login_methods_init',
			static function () use ( &$state ) {
				wp_register_login_method(
					'test/acme',
					array(
						'label' => 'Acme',
						'url'   => static function ( $value ) use ( &$state ) {
							$state = $value;
							return 'https://acme.example/';
						},
					)
				);
			},
			20
		);
		$GLOBALS['wp_login_methods'] = null;

		$keep = static function ( $send, $name, $value ) {
			if ( LOGIN_RETURN_COOKIE === $name ) {
				$_COOKIE[ $name ] = wp_slash( $value );
			}
			return $send;
		};
		$stop = static function ( $location ) {
			throw new RuntimeException( $location );
		};
		add_filter( 'send_cookie', $keep, 5, 3 );
		add_filter( 'wp_redirect', $stop, PHP_INT_MAX );
		$_GET = array(
			'method'      => 'test/acme',
			'redirect_to' => $redirect_to,
		);
		try {
			_wp_start_login_method();
		} catch ( RuntimeException $error ) {
			$this->assertSame( 'https://acme.example/', $error->getMessage() );
		} finally {
			$_GET = array();
			remove_filter( 'send_cookie', $keep, 5 );
			remove_filter( 'wp_redirect', $stop, PHP_INT_MAX );
		}
		return $state;
	}

	public function test_the_state_belongs_to_one_browser_and_one_way() {
		$this->allow_only_acme();
		$first = $this->start();
		$this->assertStringNotContainsString( $first, $_COOKIE[ LOGIN_RETURN_COOKIE ] );
		$this->assertSame( $first, $this->start(), 'Another tab does not end the first one.' );
		$this->assertTrue( _wp_is_login_state( 'test/acme', $first ) );
		$this->assertFalse( _wp_is_login_state( 'test/other', $first ) );
		$this->assertFalse( _wp_is_login_state( 'test/acme', array( $first ) ) );

		// Another website has started the login here, and sends an answer for its own account.
		unset( $_COOKIE[ LOGIN_RETURN_COOKIE ] );
		$mine = $this->start();
		$this->assertNotSame( $first, $mine );
		$this->assertStringContainsString( 'not started in this browser', $this->finish( self::$editor, array( 'state' => $first ) ) );
		$this->assertFalse( _wp_is_login_state( 'test/acme', $first ) );

		// After an hour.
		$old = array( 'time' => time() - HOUR_IN_SECONDS - 1 ) + _wp_get_login_return();

		$_COOKIE[ LOGIN_RETURN_COOKIE ] = wp_slash( wp_json_encode( $old ) );
		$this->assertFalse( _wp_is_login_state( 'test/acme', $mine ) );
		unset( $_COOKIE[ LOGIN_RETURN_COOKIE ] );
		$this->assertFalse( _wp_is_login_state( 'test/acme', _wp_get_login_state( 'test/acme', '' ) ) );
	}

	/**
	 * @expectedIncorrectUsage wp_finish_login
	 */
	public function test_a_plugin_that_forgets_the_state() {
		$this->allow_only_acme();
		$this->start();
		$this->assertStringContainsString( 'not started in this browser', $this->finish( self::$editor ) );
	}

	public function test_a_new_password_gives_new_emails() {
		$take = static function () {
			$number = 0;
			while ( WP_Login_Limit::take_email( self::$admin ) ) {
				++$number;
			}
			return $number;
		};
		$this->assertSame( WP_Login_Limit::EMAILS_PER_ADDRESS, $take() );
		reset_password( get_userdata( self::$admin->ID ), 'password' );
		$this->assertSame( WP_Login_Limit::EMAILS_PER_ADDRESS, $take() );
		reset_password( get_userdata( self::$admin->ID ), 'password' );
		$this->assertSame( 0, $take(), 'Once a day.' );
	}

	public function test_the_end_of_a_login() {
		$this->allow_only_acme();
		$this->assertStringContainsString( 'not started in this browser', $this->finish( self::$editor, array( 'state' => '' ) ) );
		$this->assertSame( admin_url(), $this->finish( self::$editor, array( 'is_unasked' => true ) ) );
		$this->assertSame( admin_url( 'edit.php' ), $this->finish( self::$editor, array( 'state' => $this->start( admin_url( 'edit.php' ) ) ) ) );

		add_filter( 'wp_authenticate_user', static fn( $user ) => self::$editor->ID === $user->ID ? new WP_Error( 'blocked', 'This account is blocked.' ) : $user );
		$this->assertStringContainsString( 'This account is blocked.', $this->finish( self::$editor, array( 'is_unasked' => true ) ) );
		$this->assertStringContainsString( 'No.', $this->finish( new WP_Error( 'x', '<b>No.</b>' ) ) );
	}

	public function test_only_the_one_way_counts() {
		$this->allow_only_acme();
		add_action(
			'login_methods_init',
			static function () {
				wp_register_login_method(
					'test/other',
					array(
						'label' => 'Other',
						'url'   => '__return_empty_string',
					)
				);
				wp_register_login_method(
					'test/look',
					array(
						'label'     => 'Look at the site as someone else',
						'is_hidden' => true,
					)
				);
			}
		);
		$GLOBALS['wp_login_methods'] = null;
		$this->assertStringContainsString(
			'people log in with Acme',
			$this->finish(
				self::$editor,
				array(
					'method'     => 'test/other',
					'is_unasked' => true,
				)
			)
		);
		$this->assertSame(
			admin_url(),
			$this->finish(
				self::$editor,
				array(
					'method'     => 'test/look',
					'is_unasked' => true,
				)
			)
		);

		update_option( 'login_only_with', '' );
		ob_start();
		_wp_print_login_methods( false, false, '' );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Continue with Other', $html );
		$this->assertStringNotContainsString( 'someone else', $html );
	}

	public function test_the_command_palette_only_has_the_setting_when_it_is_there() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$this->assertEmpty( wp_get_setting_words()['login_only_with']['is_available'] );
		$this->allow_only_acme();
		$this->assertNotEmpty( wp_get_setting_words()['login_only_with']['is_available'] );
	}

	public function test_the_session_knows_the_way() {
		$this->allow_only_acme();
		update_option( 'login_only_with', '' );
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
