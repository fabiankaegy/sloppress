<?php
/**
 * Tests that nobody is logged in before the last step of a login.
 *
 * @group auth
 * @group login
 *
 * @covers ::wp_register_login_step
 * @covers ::wp_get_open_login_steps
 * @covers WP_Pending_Login
 * @covers WP_Session_Tokens
 */
class Tests_Login_LoginSteps extends WP_UnitTestCase {
	private static WP_User $user;
	private static WP_User $other;

	/**
	 * The cookies that WordPress sent.
	 *
	 * @var array<string, string>
	 */
	private array $jar = array();

	/**
	 * What registers each step, by its name.
	 *
	 * @var array<string, Closure>
	 */
	private array $steps = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$user  = $factory->user->create_and_get(
			array(
				'user_login' => 'steps',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		self::$other = $factory->user->create_and_get();
	}

	public function set_up() {
		parent::set_up();
		$this->end_request();
		unset( $_COOKIE[ LOGGED_IN_COOKIE ], $_COOKIE[ AUTH_COOKIE ], $_COOKIE[ PENDING_LOGIN_COOKIE ] );
		wp_set_current_user( 0 );

		add_filter(
			'send_cookie',
			function ( $send, $name, $value ) {
				$this->jar[ $name ] = trim( $value );
				return false;
			},
			10,
			3
		);
	}

	public function tear_down() {
		$this->end_request();
		unset( $_COOKIE[ LOGGED_IN_COOKIE ], $_COOKIE[ AUTH_COOKIE ], $_COOKIE[ PENDING_LOGIN_COOKIE ] );
		parent::tear_down();
	}

	/**
	 * Forgets what one request knows.
	 */
	private function end_request(): void {
		foreach ( array(
			'held'          => null,
			'finishing'     => null,
			'keeps_receipt' => false,
		) as $name => $value ) {
			( new ReflectionProperty( WP_Pending_Login::class, $name ) )->setValue( null, $value );
		}
		_wp_note_application_password( false );
		$GLOBALS['wp_login_steps'] = null;
	}

	/**
	 * Starts the next request of the same browser.
	 */
	private function next_request(): void {
		$this->end_request();
		foreach ( $this->jar as $name => $value ) {
			if ( '' === $value ) {
				unset( $_COOKIE[ $name ] );
			} else {
				$_COOKIE[ $name ] = $value;
			}
		}
		$this->jar               = array();
		$GLOBALS['current_user'] = null;
	}

	private function add_step( string $name = 'test/one', array $args = array() ): void {
		$this->remove_step( $name );
		$this->steps[ $name ] = static function () use ( $name, $args ) {
			wp_register_login_step(
				$name,
				$args + array(
					'is_needed' => static fn( $user ) => self::$user->ID === $user->ID,
					'render'    => '__return_null',
					'submit'    => '__return_true',
				)
			);
		};
		add_action( 'login_steps_init', $this->steps[ $name ] );
	}

	private function remove_step( string $name ): void {
		if ( isset( $this->steps[ $name ] ) ) {
			remove_action( 'login_steps_init', $this->steps[ $name ] );
		}
		$GLOBALS['wp_login_steps'] = null;
	}

	private function sign_on( array $credentials = array() ) {
		return wp_signon(
			$credentials + array(
				'user_login'    => 'steps',
				'user_password' => 'password',
			)
		);
	}

	private function do_step(): WP_Pending_Login {
		$login = WP_Pending_Login::get_current();
		$this->assertTrue( $login->submit( $login->get_step() ) );
		return $login;
	}

	private function get_raw_sessions(): array {
		return (array) get_user_meta( self::$user->ID, 'session_tokens', true );
	}

	public function test_nothing_changes_without_a_step() {
		$action = new MockAction();
		add_action( 'wp_login', array( $action, 'action' ) );

		$this->assertInstanceOf( WP_User::class, $this->sign_on() );
		$this->assertSame( 1, $action->get_call_count() );
		$this->assertArrayNotHasKey( PENDING_LOGIN_COOKIE, $this->jar );

		$this->next_request();
		$this->assertSame( self::$user->ID, get_current_user_id() );
		$this->assertArrayNotHasKey( 'login_steps', current( $this->get_raw_sessions() ) );
	}

	public function test_someone_who_does_not_need_the_step_is_logged_in() {
		$this->add_step();
		wp_set_auth_cookie( self::$other->ID );
		$this->next_request();
		$this->assertSame( self::$other->ID, get_current_user_id() );
	}

	public function test_password_alone_does_not_log_in() {
		$this->add_step();
		$action = new MockAction();
		add_action( 'wp_login', array( $action, 'action' ) );
		add_action( 'set_auth_cookie', array( $action, 'action' ) );
		add_action( 'set_logged_in_cookie', array( $action, 'action' ) );

		$this->assertInstanceOf( WP_User::class, $this->sign_on() );

		$this->assertSame( 0, $action->get_call_count(), 'No hook says that someone is logged in.' );
		$this->assertSame( array( PENDING_LOGIN_COOKIE ), array_keys( $this->jar ), 'A page cache sees no login.' );
		$this->assertStringStartsNotWith( 'wordpress_logged_in', PENDING_LOGIN_COOKIE );

		$this->next_request();
		$this->assertFalse( is_user_logged_in() );
		$this->assertSame( '', wp_get_session_token() );
		$this->assertSame( array(), WP_Session_Tokens::get_instance( self::$user->ID )->get_all() );
		$this->assertInstanceOf( WP_Pending_Login::class, WP_Pending_Login::get_current() );
	}

	/**
	 * A plugin can replace wp_set_auth_cookie(), or make a cookie on its own.
	 */
	public function test_cookies_with_the_token_are_refused() {
		$this->add_step();
		$token = WP_Session_Tokens::get_instance( self::$user->ID )->create( time() + DAY_IN_SECONDS );

		foreach ( array( 'auth', 'secure_auth', 'logged_in' ) as $scheme ) {
			$cookie = wp_generate_auth_cookie( self::$user->ID, time() + DAY_IN_SECONDS, $scheme, $token );
			$this->assertFalse( wp_validate_auth_cookie( $cookie, $scheme ), $scheme );
			$cookie = wp_generate_auth_cookie( self::$user->ID, time() + DAY_IN_SECONDS, $scheme );
			$this->assertFalse( wp_validate_auth_cookie( $cookie, $scheme ), $scheme );
		}

		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( self::$user->ID, time() + DAY_IN_SECONDS, 'logged_in', $token );
		$GLOBALS['current_user']     = null;
		$this->assertFalse( is_user_logged_in() );
		$nonce = wp_create_nonce( 'wp_rest' );
		wp_set_current_user( self::$user->ID );
		$this->assertFalse( wp_verify_nonce( $nonce, 'wp_rest' ), 'A nonce of a visitor is not one of the user.' );
	}

	public function test_a_token_that_a_plugin_created_itself() {
		$this->add_step();
		$token = WP_Session_Tokens::get_instance( self::$user->ID )->create( time() + DAY_IN_SECONDS );
		wp_set_auth_cookie( self::$user->ID, false, '', $token );

		$this->assertSame( array( PENDING_LOGIN_COOKIE ), array_keys( $this->jar ) );
	}

	/**
	 * @dataProvider data_damaged_states
	 *
	 * @param mixed $pending The state.
	 */
	public function test_a_damaged_state_is_a_refusal( $pending ) {
		$this->add_step();
		$this->sign_on();
		$this->next_request();
		$token = explode( '|', $_COOKIE[ PENDING_LOGIN_COOKIE ] )[1];

		$sessions                         = $this->get_raw_sessions();
		$verifier                         = array_key_first( $sessions );
		$sessions[ $verifier ]['pending'] = is_array( $pending ) ? $pending + $sessions[ $verifier ]['pending'] : $pending;
		update_user_meta( self::$user->ID, 'session_tokens', $sessions );
		$this->remove_step( 'test/one' );

		$this->assertFalse( WP_Session_Tokens::get_instance( self::$user->ID )->verify( $token ) );
		$this->assertNull( WP_Pending_Login::get_current() );
	}

	public function data_damaged_states(): array {
		return array(
			'null'            => array( null ),
			'false'           => array( false ),
			'empty text'      => array( '' ),
			'no steps'        => array( array( 'steps' => null ) ),
			'steps as text'   => array( array( 'steps' => 'test/one' ) ),
			'no password'     => array( array( 'password' => null ) ),
			'wrong password'  => array( array( 'password' => 'x' ) ),
			'failures broken' => array( array( 'failures' => 'none' ) ),
		);
	}

	/**
	 * @dataProvider data_wrong_cookies
	 *
	 * @param mixed $cookie The cookie. `%d` and `%s` are the user and the token.
	 */
	public function test_a_wrong_cookie_is_no_login( $cookie ) {
		$this->add_step();
		$this->sign_on();
		$this->next_request();
		list( $id, $token ) = explode( '|', $_COOKIE[ PENDING_LOGIN_COOKIE ] );

		$_COOKIE[ PENDING_LOGIN_COOKIE ] = is_string( $cookie )
			? strtr(
				$cookie,
				array(
					'%d' => $id,
					'%o' => self::$other->ID,
					'%s' => $token,
				)
			)
			: $cookie;
		$this->assertNull( WP_Pending_Login::get_current() );
	}

	public function data_wrong_cookies(): array {
		return array(
			array( '' ),
			array( array( 'x' ) ),
			array( '%d' ),
			array( '%d|' ),
			array( '%o|%s' ),
			array( '0%d|%s' ),
			array( "%d|%s\n" ),
			array( '%d|' . str_repeat( 'a', 43 ) ),
		);
	}

	public function test_last_step_logs_in_with_a_new_session() {
		$this->add_step( 'test/two', array( 'order' => 20 ) );
		$this->add_step( 'test/one' );
		$action = new MockAction();
		$this->sign_on( array( 'remember' => true ) );
		add_action( 'wp_login', array( $action, 'action' ), 10, 2 );
		$this->next_request();
		$token = explode( '|', $_COOKIE[ PENDING_LOGIN_COOKIE ] )[1];

		$login = WP_Pending_Login::get_current();
		$this->assertSame( 'test/one', $login->get_step()['name'] );
		$this->assertFalse( $login->finish(), 'It does not finish before the last step.' );
		$login = $this->do_step();
		$this->assertSame( 'test/two', $login->get_step()['name'] );
		$this->assertFalse( $login->finish() );
		$this->next_request();
		$this->assertFalse( is_user_logged_in() );

		$login = $this->do_step();
		$this->assertTrue( $login->finish() );
		$this->assertSame( 1, $action->get_call_count() );
		$this->assertSame( '', $this->jar[ PENDING_LOGIN_COOKIE ] );

		$this->next_request();
		$this->assertSame( self::$user->ID, get_current_user_id() );
		$this->assertNotSame( $token, wp_get_session_token() );
		$sessions = $this->get_raw_sessions();
		$this->assertCount( 1, $sessions );
		$session = current( $sessions );
		$this->assertSameSets( array( 'test/one', 'test/two' ), array_keys( $session['login_steps'] ) );
		$this->assertArrayNotHasKey( 'pending', $session );
		$this->assertEqualsWithDelta( time() + 14 * DAY_IN_SECONDS, $session['expiration'], 10 );
	}

	public function test_step_that_opens_later_is_asked() {
		$this->add_step();
		$this->sign_on();
		$this->next_request();
		$login = $this->do_step();

		// It is not open yet when finish() looks, but when the new session starts.
		$calls = 0;
		$this->add_step(
			'test/two',
			array(
				'is_needed' => static function () use ( &$calls ) {
					return ++$calls > 1;
				},
			)
		);
		$this->assertFalse( $login->finish() );
		$this->next_request();
		$this->assertFalse( is_user_logged_in() );
		$this->assertSame( 'test/two', WP_Pending_Login::get_current()->get_step()['name'] );
	}

	public function test_no_one_else_can_finish_it() {
		$this->add_step();
		add_filter(
			'attach_session_information',
			static fn( $session ) => $session + array(
				'login_steps' => array( 'test/one' => 1 ),
				'mine'        => 'kept',
			)
		);
		$this->sign_on();
		$this->next_request();

		$token   = explode( '|', $_COOKIE[ PENDING_LOGIN_COOKIE ] )[1];
		$manager = WP_Session_Tokens::get_instance( self::$user->ID );
		$manager->update(
			$token,
			array(
				'expiration' => time() + YEAR_IN_SECONDS,
				'mine'       => 'new',
			)
		);
		$this->assertFalse( $manager->verify( $token ) );
		$this->assertNull( $manager->get( $token ) );
		$this->assertLessThanOrEqual( time() + WP_Pending_Login::LIFETIME, $manager->get_pending_session( $token )['expiration'] );

		remove_all_filters( 'attach_session_information' );
		$this->assertTrue( $this->do_step()->finish() );
		$this->next_request();
		$this->assertSame( 'new', $manager->get( wp_get_session_token() )['mine'], 'What a plugin stored moves to the new session.' );
	}

	public function test_only_wordpress_says_which_steps_are_done() {
		add_filter( 'attach_session_information', static fn( $session ) => $session + array( 'login_steps' => array( 'test/one' => 1 ) ) );
		$this->sign_on();
		$this->next_request();
		$this->assertSame( self::$user->ID, get_current_user_id() );

		$this->add_step();
		wp_set_auth_cookie( self::$user->ID );
		$this->assertTrue( WP_Pending_Login::is_held() );
	}

	public function test_it_ends_after_ten_minutes() {
		$this->add_step();
		$this->sign_on();
		$this->next_request();
		$sessions = $this->get_raw_sessions();
		$this->assertEqualsWithDelta( time() + 10 * MINUTE_IN_SECONDS, current( $sessions )['expiration'], 5 );

		$sessions[ array_key_first( $sessions ) ]['expiration'] = time() - 1;
		update_user_meta( self::$user->ID, 'session_tokens', $sessions );
		$this->assertNull( WP_Pending_Login::get_current() );
	}

	public function test_it_ends_with_a_new_password_and_with_log_out_everywhere() {
		$this->add_step();
		$this->sign_on();
		$this->next_request();
		wp_set_password( 'password', self::$user->ID );
		$this->assertNull( WP_Pending_Login::get_current() );

		$this->sign_on();
		$this->next_request();
		$this->assertNotNull( WP_Pending_Login::get_current() );
		$this->remove_step( 'test/one' );
		$manager = WP_Session_Tokens::get_instance( self::$user->ID );
		$manager->destroy_others( $manager->create( time() + 100 ) );
		$this->assertNull( WP_Pending_Login::get_current() );
	}

	public function test_wrong_answers_end_it() {
		$this->add_step( 'test/one', array( 'submit' => '__return_false' ) );
		$this->sign_on();
		$this->next_request();
		for ( $i = 1; $i <= WP_Pending_Login::MAX_FAILURES; $i++ ) {
			$login = WP_Pending_Login::get_current();
			$this->assertNotNull( $login, "Answer $i" );
			$this->assertWPError( $login->submit( $login->get_step() ) );
		}
		$this->assertTrue( $login->is_over() );
		$this->assertNull( WP_Pending_Login::get_current() );
	}

	public function test_only_true_is_an_answer() {
		foreach ( array( 1, 'yes', null, array() ) as $value ) {
			$this->add_step( 'test/one', array( 'submit' => static fn() => $value ) );
			$this->sign_on();
			$this->next_request();
			$login = WP_Pending_Login::get_current();
			$login->mark_as_shown();
			$this->assertWPError( $login->submit( $login->get_step() ) );
			$this->assertFalse( $login->finish() );
		}
	}

	/**
	 * What most plugins for single sign-on do.
	 */
	public function test_plugin_that_logs_in_on_its_own() {
		$this->add_step();
		$action = new MockAction();
		add_action( 'wp_login', array( $action, 'action' ), PHP_INT_MIN + 1 );

		wp_set_current_user( self::$user->ID );
		wp_set_auth_cookie( self::$user->ID, true );
		do_action( 'wp_login', self::$user->user_login ); // Some leave out the user.

		$this->assertSame( 0, $action->get_call_count() );
		$this->assertSame( 0, get_current_user_id() );
		wp_set_current_user( self::$user->ID );
		$this->assertSame( 0, get_current_user_id() );
		wp_set_current_user( self::$other->ID );
		$this->assertSame( self::$other->ID, get_current_user_id() );

		$url = apply_filters( 'wp_redirect', admin_url( 'edit.php?a=1&b=2' ), 302 );
		$this->assertStringContainsString( 'action=login_step', $url );
		parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$this->assertSame( admin_url( 'edit.php?a=1&b=2' ), $query['redirect_to'] );
		$this->assertStringNotContainsString( 'evil', apply_filters( 'wp_redirect', 'https://evil.example/', 302 ) );
	}

	public function test_someone_who_is_logged_in_is_not_asked_again() {
		$this->add_step();
		$this->sign_on();
		$this->next_request();
		$this->do_step()->finish();
		$this->next_request();

		wp_set_auth_cookie( self::$user->ID );
		$this->assertFalse( WP_Pending_Login::is_held() );
		$this->next_request();
		$this->assertSame( self::$user->ID, get_current_user_id() );
	}

	public function test_a_login_replaces_the_one_before_it() {
		wp_set_auth_cookie( self::$other->ID );
		$this->next_request();
		$this->add_step();
		$this->sign_on();
		$this->next_request();
		$this->assertFalse( is_user_logged_in() );

		$this->sign_on();
		$this->next_request();
		$this->assertCount( 1, $this->get_raw_sessions(), 'The first one is gone.' );

		wp_set_auth_cookie( self::$other->ID );
		$this->next_request();
		$this->assertSame( self::$other->ID, get_current_user_id() );
		$this->assertArrayNotHasKey( PENDING_LOGIN_COOKIE, $_COOKIE );
	}

	/**
	 * What plugins for a second factor do: they end the session on `wp_login`, print a page and exit.
	 */
	public function test_plugin_with_a_step_of_its_own_on_wp_login() {
		$this->add_step();
		$this->sign_on();
		$this->next_request();
		$login = $this->do_step();

		$tokens = array();
		add_action(
			'set_logged_in_cookie',
			static function ( $cookie, $expire, $expiration, $user_id, $scheme, $token ) use ( &$tokens ) {
				$tokens[] = $token;
			},
			10,
			6
		);
		$stop = static function () use ( &$tokens ) {
			WP_Session_Tokens::get_instance( self::$user->ID )->destroy( end( $tokens ) );
			wp_clear_auth_cookie();
			throw new RuntimeException( 'This stands for exit.' );
		};
		add_action( 'wp_login', $stop );
		try {
			$login->finish();
			$this->fail( 'The plugin did not stop it.' );
		} catch ( RuntimeException $error ) {
			remove_action( 'wp_login', $stop );
		}
		$this->next_request();
		$this->assertFalse( is_user_logged_in() );
		$this->assertNull( WP_Pending_Login::get_current(), 'WordPress has no step to show.' );

		// It is for this person only.
		$this->assertSame( array(), WP_Pending_Login::get_session_values( self::$other->ID ) );

		wp_set_auth_cookie( self::$user->ID );
		$this->assertFalse( WP_Pending_Login::is_held() );
		$this->next_request();
		$this->assertSame( self::$user->ID, get_current_user_id() );
		$this->assertArrayNotHasKey( PENDING_LOGIN_COOKIE, $_COOKIE );
		$this->assertCount( 1, $this->get_raw_sessions(), 'It counts once.' );
	}

	public function test_after_logging_out_the_steps_are_open_again() {
		$this->add_step();
		$this->sign_on();
		$this->next_request();
		$this->do_step()->finish();
		$this->next_request();
		$this->assertSame( self::$user->ID, get_current_user_id() );
		wp_logout();
		$this->next_request();

		$this->sign_on();
		$this->assertTrue( WP_Pending_Login::is_held() );
	}

	/**
	 * A plugin can send every visit of the login to its provider, which sends people back at once.
	 */
	public function test_a_loop_ends() {
		$this->add_step();
		for ( $i = 0; $i < WP_Pending_Login::MAX_UNSEEN; $i++ ) {
			wp_set_auth_cookie( self::$user->ID );
			$this->next_request();
			$this->assertSame( $i > 0, WP_Pending_Login::get_current()->was_led_away() );
		}
		try {
			wp_set_auth_cookie( self::$user->ID );
			$this->fail( 'It goes on.' );
		} catch ( WPDieException $error ) {
			$this->assertStringContainsString( 'leads away', $error->getMessage() );
		}
		$this->assertSame( '', get_user_meta( self::$user->ID, 'session_tokens', true ) );
		$this->next_request();
		$this->assertFalse( is_user_logged_in() );
	}

	public function test_a_new_password_keeps_the_session() {
		$this->add_step();
		$this->sign_on();
		$this->next_request();
		$this->do_step()->finish();
		$this->next_request();
		$this->assertSame( self::$user->ID, get_current_user_id() );

		wp_update_user(
			array(
				'ID'        => self::$user->ID,
				'user_pass' => 'another',
			)
		);
		$this->next_request();
		$this->assertSame( self::$user->ID, get_current_user_id() );
	}

	public function test_the_key_of_a_form_is_for_one_step_of_one_login() {
		$this->add_step();
		$this->sign_on();
		$this->next_request();
		$first = WP_Pending_Login::get_current();
		$this->sign_on();
		$this->next_request();
		$second = WP_Pending_Login::get_current();

		$this->assertSame( $second->get_key( 'a' ), $second->get_key( 'a' ) );
		$this->assertNotSame( $second->get_key( 'a' ), $second->get_key( 'b' ) );
		$this->assertNotSame( $second->get_key( 'a' ), $first->get_key( 'a' ) );
	}

	public function test_a_step_without_callbacks_is_refused() {
		$this->setExpectedIncorrectUsage( 'wp_register_login_step' );
		$result = null;
		add_action(
			'login_steps_init',
			static function () use ( &$result ) {
				$result = wp_register_login_step( 'test/one', array( 'is_needed' => '__return_true' ) );
			}
		);
		$this->assertSame( array(), wp_get_open_login_steps( self::$user ) );
		$this->assertFalse( $result );
	}

	public function test_a_step_belongs_on_its_action() {
		$this->setExpectedIncorrectUsage( 'wp_register_login_step' );
		$callbacks = array_fill_keys( array( 'is_needed', 'render', 'submit' ), '__return_true' );
		$this->assertFalse( wp_register_login_step( 'test/one', $callbacks ) );
		$this->assertSame( array(), wp_get_open_login_steps( self::$user ) );
	}

	public function test_a_step_can_be_removed() {
		$this->add_step();
		add_action( 'login_steps_init', static fn() => wp_unregister_login_step( 'test/one' ), 100 );
		$this->assertSame( array(), wp_get_open_login_steps( self::$user ) );
	}

	public function test_steps_that_are_done_count_for_the_next_login_of_this_browser() {
		$this->add_step();
		$this->add_step( 'test/two', array( 'order' => 20 ) );
		$this->sign_on();
		$this->next_request();
		$this->assertFalse( WP_Pending_Login::get_current()->was_led_away() );
		$this->do_step();

		// Something leads away, and the person comes back with a new login.
		wp_set_auth_cookie( self::$user->ID );
		$cookie = $this->jar;
		$this->next_request();
		$login = WP_Pending_Login::get_current();
		$this->assertTrue( $login->was_led_away() );
		$this->assertSame( 'test/two', $login->get_step()['name'] );
		$this->do_step();
		wp_set_auth_cookie( self::$user->ID );
		$this->next_request();
		$this->assertSame( self::$user->ID, get_current_user_id() );

		// Not for another browser, and not for another person.
		unset( $_COOKIE[ LOGGED_IN_COOKIE ], $_COOKIE[ PENDING_LOGIN_COOKIE ] );
		wp_set_auth_cookie( self::$user->ID );
		$this->assertTrue( WP_Pending_Login::is_held() );
		$this->assertNotSame( $cookie, $this->jar );
	}
}
