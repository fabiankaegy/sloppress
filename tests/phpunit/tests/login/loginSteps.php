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
 * @covers WP_Login_Limit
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
	 * Someone with the password has put the cookie of their own login into the browser of the person.
	 */
	public function test_a_step_does_not_count_for_a_planted_login() {
		$this->add_step();
		$this->add_step( 'test/two', array( 'order' => 20 ) );
		$this->sign_on();
		$this->next_request();
		$planted = $_COOKIE[ PENDING_LOGIN_COOKIE ];
		$login   = $this->do_step();
		$this->next_request();
		$this->assertSame( 'test/two', WP_Pending_Login::get_current()->get_step()['name'] );
		$this->assertCount( 1, $this->get_raw_sessions() );

		$mine                            = $_COOKIE[ PENDING_LOGIN_COOKIE ];
		$_COOKIE[ PENDING_LOGIN_COOKIE ] = $planted;
		$this->assertNull( WP_Pending_Login::get_current() );
		$this->sign_on();
		$this->next_request();
		$this->assertSame( 'test/one', WP_Pending_Login::get_current()->get_step()['name'], 'The password does not take it over.' );

		// The receipt has a token of its own, too.
		$_COOKIE[ PENDING_LOGIN_COOKIE ] = $mine;
		$login                           = $this->do_step();
		$before                          = $_COOKIE[ PENDING_LOGIN_COOKIE ];
		$receipt                         = null;
		add_action(
			'wp_login',
			static function () use ( &$receipt ) {
				$receipt = $_COOKIE[ PENDING_LOGIN_COOKIE ];
			}
		);
		$this->assertTrue( $login->finish() );
		$this->assertNotNull( $receipt );
		$this->assertNotSame( $before, $receipt );
	}

	/**
	 * @dataProvider data_ends
	 *
	 * @param callable $end What happens while a step checks the answer, which can take a while.
	 */
	public function test_a_login_that_has_ended_does_not_finish( $end ) {
		$this->add_step(
			'test/one',
			array(
				'submit' => static function () use ( $end ) {
					$end();
					return true;
				},
			)
		);
		$this->sign_on();
		$this->next_request();
		$login = WP_Pending_Login::get_current();
		$this->assertWPError( $login->submit( $login->get_step() ) );
		$this->assertTrue( $login->has_ended() );
		$this->assertFalse( $login->finish() );
		$this->next_request();
		$this->assertFalse( is_user_logged_in() );
		$this->assertSame( '', get_user_meta( self::$user->ID, 'session_tokens', true ), 'Nothing comes back.' );
	}

	public function data_ends(): array {
		return array(
			'new password'       => array(
				static function () {
					wp_set_password( 'new', self::$user->ID );
					WP_Session_Tokens::get_instance( self::$user->ID )->destroy_all();
				},
			),
			'log out everywhere' => array( static fn() => WP_Session_Tokens::get_instance( self::$user->ID )->destroy_all() ),
			'canceled'           => array( static fn() => WP_Pending_Login::get_current()->cancel() ),
			'in another request' => array(
				static function () {
					global $wpdb;
					$wpdb->delete(
						$wpdb->usermeta,
						array(
							'user_id'  => self::$user->ID,
							'meta_key' => 'session_tokens',
						)
					);
				},
			),
		);
	}

	public function test_a_step_that_is_gone_is_not_done() {
		$this->add_step();
		$this->sign_on();
		$this->next_request();
		$this->remove_step( 'test/one' );
		$login = WP_Pending_Login::get_current();
		$this->assertNull( $login->get_step() );
		$this->assertSame( array( 'test/one' ), array_values( $login->get_missing_steps() ) );
		$this->assertFalse( $login->finish() );
	}

	/**
	 * A plugin logs someone in on `init`, before another one has added its callback.
	 */
	public function test_a_login_waits_for_steps_that_come_later() {
		$this->add_step( 'test/late' );
		_wp_store_login_step_names();
		$this->remove_step( 'test/late' );

		$init = $GLOBALS['wp_actions']['init'];
		unset( $GLOBALS['wp_actions']['init'] );
		wp_set_auth_cookie( self::$user->ID );
		$this->assertTrue( WP_Pending_Login::is_held() );
		$GLOBALS['wp_actions']['init'] = $init;

		$this->next_request();
		$this->assertFalse( is_user_logged_in() );
		$this->add_step( 'test/late' );
		$this->assertSame( 'test/late', WP_Pending_Login::get_current()->get_step()['name'] );

		// Who does not need it is logged in on that page.
		$this->add_step( 'test/late', array( 'is_needed' => '__return_false' ) );
		$this->assertTrue( WP_Pending_Login::get_current()->finish() );
	}

	public function test_a_callback_that_was_added_late_counts() {
		$this->assertSame( array(), wp_get_open_login_steps( self::$user ) );
		add_action(
			'login_steps_init',
			static function () {
				wp_register_login_step( 'test/late', array_fill_keys( array( 'is_needed', 'render', 'submit' ), '__return_true' ) );
			}
		);
		wp_set_auth_cookie( self::$user->ID );
		$this->assertTrue( WP_Pending_Login::is_held() );
	}

	public function test_a_user_who_was_set_before_the_cookie() {
		$this->add_step();
		wp_set_current_user( self::$user->ID );
		wp_set_auth_cookie( self::$user->ID );
		$this->assertFalse( current_user_can( 'read' ) );
	}

	public function test_a_place_for_sessions_that_drops_fields() {
		add_filter( 'session_token_manager', static fn() => 'Tests_Login_Sessions_With_Columns' );
		wp_set_auth_cookie( self::$user->ID );
		$this->assertCount( 1, $this->get_raw_sessions(), 'Without steps, it works.' );

		$this->add_step();
		try {
			wp_set_auth_cookie( self::$user->ID );
			$this->fail( 'It goes on.' );
		} catch ( WPDieException $error ) {
			$this->assertStringContainsString( 'Tests_Login_Sessions_With_Columns', $error->getMessage() );
		}
		$this->assertCount( 1, $this->get_raw_sessions() );
		$this->assertArrayNotHasKey( PENDING_LOGIN_COOKIE, $this->jar );
	}

	public function test_a_done_step_gets_old() {
		$this->add_step();
		$this->add_step( 'test/two', array( 'order' => 20 ) );
		$this->sign_on();
		$this->next_request();
		$this->do_step();
		$this->next_request();

		$sessions = $this->get_raw_sessions();
		$sessions[ array_key_first( $sessions ) ]['pending']['steps']['test/one'] -= WP_Pending_Login::LIFETIME;
		update_user_meta( self::$user->ID, 'session_tokens', $sessions );
		$this->sign_on();
		$this->next_request();
		$this->assertSame( 'test/one', WP_Pending_Login::get_current()->get_step()['name'] );
	}

	/**
	 * A plugin for Basic authentication asks before WordPress knows that it is a request of the REST API.
	 */
	public function test_a_password_in_the_headers() {
		$this->add_step();
		$result = null;
		add_filter(
			'determine_current_user',
			static function () use ( &$result ) {
				$result = wp_authenticate( 'steps', 'password' );
				return $result instanceof WP_User ? $result->ID : false;
			},
			30
		);
		$GLOBALS['current_user'] = null;
		$this->assertSame( 0, get_current_user_id() );
		$this->assertSame( 'login_steps_open', $result->get_error_code() );
	}

	public function test_wrong_answers_make_people_wait_over_all_logins() {
		$answers = array();
		$checks  = 0;
		$this->add_step(
			'test/one',
			array(
				'submit' => static function () use ( &$checks, &$answers ) {
					++$checks;
					return array_shift( $answers ) ?? new WP_Error( 'wrong', 'Wrong' );
				},
			)
		);
		$mails = array();
		add_filter(
			'pre_wp_mail',
			static function ( $sent, $mail ) use ( &$mails ) {
				$mails[] = $mail['to'];
				return true;
			},
			10,
			2
		);
		$answer = function () {
			if ( ! WP_Pending_Login::get_current() ) {
				$this->sign_on();
				$this->next_request();
			}
			$login = WP_Pending_Login::get_current();
			$code  = $login->submit( $login->get_step() );
			$this->next_request();
			return is_wp_error( $code ) ? $code->get_error_code() : $code;
		};
		$later  = static function ( int $seconds ) {
			global $wpdb;
			$state = WP_Login_Limit::read( self::$user->ID );
			$wpdb->update(
				$wpdb->options,
				array( 'option_value' => ( $state['from'] ? $state['from'] - $seconds : 0 ) . ":{$state['count']}:" . ( $state['last'] - $seconds ) ),
				array( 'option_name' => '_login_limit_' . self::$user->ID )
			);
		};

		for ( $i = 0; $i < 30; $i++ ) {
			$answer();
		}
		$this->assertSame( 5, $checks, 'After five, nothing is checked, also in a new login.' );
		$later( MINUTE_IN_SECONDS + 1 );
		for ( $i = 0; $i < 10; $i++ ) {
			$answer();
		}
		$this->assertSame( 10, $checks );
		$this->assertSame( array( self::$user->user_email ), $mails, 'The person hears about it.' );
		$later( MINUTE_IN_SECONDS + 1 );
		$this->assertSame( 'login_step_wait', $answer(), 'The second wait is longer.' );
		$later( MINUTE_IN_SECONDS + 1 );
		$this->assertSame( 'wrong', $answer() );

		// What is no answer does not count.
		$answers = array_fill( 0, 20, new WP_Error( 'sent', 'A new code is on its way', 'message' ) );
		for ( $i = 0; $i < 20; $i++ ) {
			$this->assertSame( 'sent', $answer() );
		}
		$this->assertSame( 11, WP_Login_Limit::read( self::$user->ID )['count'] );

		$answers = array( true );
		$this->assertTrue( $answer() );
		$this->assertSame( 11, WP_Login_Limit::read( self::$user->ID )['count'], 'They are not in yet.' );
		$this->assertTrue( WP_Pending_Login::get_current()->finish() );
		$this->assertSame( 0, WP_Login_Limit::read( self::$user->ID )['count'] );
	}

	/**
	 * Gives answers in a new login, until it ends or there were enough.
	 *
	 * @param int $number How many.
	 */
	private function give_answers( int $number ): void {
		$this->jar = array();
		unset( $_COOKIE[ PENDING_LOGIN_COOKIE ] );
		$this->sign_on();
		$this->next_request();
		for ( $i = 0; $i < $number; $i++ ) {
			$login = WP_Pending_Login::get_current();
			if ( ! $login ) {
				return;
			}
			$login->submit( $login->get_step() );
			$this->next_request();
		}
	}

	public function test_an_easy_step_gives_no_new_tries_for_the_code_after_it() {
		$checks = 0;
		$this->add_step( 'test/easy', array( 'order' => 5 ) );
		$this->add_step(
			'test/code',
			array(
				'submit' => static function () use ( &$checks ) {
					++$checks;
					return new WP_Error( 'wrong', 'Wrong' );
				},
			)
		);
		for ( $i = 0; $i < 10; $i++ ) {
			$this->give_answers( 5 );
		}
		$this->assertSame( 5, $checks );
	}

	public function test_the_email_about_wrong_answers_comes_once_a_day() {
		global $wpdb;
		$mails = 0;
		add_filter(
			'pre_wp_mail',
			static function () use ( &$mails ) {
				++$mails;
				return true;
			}
		);
		for ( $i = 0; $i < 9; $i++ ) {
			WP_Login_Limit::take( self::$user );
			$state = WP_Login_Limit::read( self::$user->ID );
			$wpdb->update( $wpdb->options, array( 'option_value' => "0:{$state['count']}:{$state['last']}" ), array( 'option_name' => '_login_limit_' . self::$user->ID ) );
		}
		$this->assertSame( 0, $mails );
		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertTrue( WP_Login_Limit::take( self::$user ) );
			WP_Login_Limit::give_back( self::$user );
		}
		$this->assertSame( 1, $mails );
	}

	/**
	 * @dataProvider data_new_passwords
	 */
	public function test_a_new_password_ends_the_wait_once_a_day( callable $change ) {
		$wait = static function () {
			do {
				$result = WP_Login_Limit::take( self::$user );
			} while ( true === $result );
		};
		$wait();
		$change( self::$user->ID, 'new-password' );
		$this->assertTrue( WP_Login_Limit::take( self::$user ) );
		$this->assertSame( 6, WP_Login_Limit::read( self::$user->ID )['count'], 'The wrong answers still count.' );
		$wait();
		$this->assertSame( 10, WP_Login_Limit::read( self::$user->ID )['count'] );
		$change( self::$user->ID, 'newer-password' );
		$this->assertWPError( WP_Login_Limit::take( self::$user ) );
	}

	public static function data_new_passwords(): array {
		return array(
			'with the link in an email' => array( static fn( $id, $password ) => reset_password( get_userdata( $id ), $password ) ),
			'from an administrator'     => array(
				static fn( $id, $password ) => wp_update_user(
					array(
						'ID'        => $id,
						'user_pass' => $password,
					)
				),
			),
		);
	}

	public function test_another_change_of_the_profile_does_not_end_the_wait() {
		for ( $i = 0; $i < 5; $i++ ) {
			WP_Login_Limit::take( self::$user );
		}
		wp_update_user(
			array(
				'ID'         => self::$user->ID,
				'first_name' => 'Mara',
			)
		);
		$this->assertWPError( WP_Login_Limit::take( self::$user ) );
	}

	public function test_a_wrong_password_does_not_count() {
		$this->add_step();
		for ( $i = 0; $i < 10; $i++ ) {
			$this->assertWPError( $this->sign_on( array( 'user_password' => 'wrong' ) ) );
		}
		$this->assertSame( 0, WP_Login_Limit::read( self::$user->ID )['count'] );
	}

	/**
	 * @group ms-required
	 */
	public function test_a_plugin_of_one_site_is_not_enough_in_a_network() {
		$this->assertTrue( _wp_is_from_whole_network( '__return_true' ) );
		$this->assertTrue( _wp_is_from_whole_network( 'strlen' ) );
		$folder = WP_PLUGIN_DIR . '/login-step-of-a-test';
		wp_mkdir_p( $folder );
		file_put_contents( "$folder/plugin.php", '<?php return static fn() => true;' );
		$callback = require "$folder/plugin.php";
		$this->assertFalse( _wp_is_from_whole_network( $callback ) );
		update_site_option( 'active_sitewide_plugins', array( 'login-step-of-a-test/plugin.php' => time() ) );
		$this->assertTrue( _wp_is_from_whole_network( $callback ) );
		unlink( "$folder/plugin.php" );
		rmdir( $folder );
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

/**
 * A place for sessions that only keeps the fields that it knows.
 */
class Tests_Login_Sessions_With_Columns extends WP_User_Meta_Session_Tokens {
 // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
	protected function update_session( $verifier, $session = null ) {
		parent::update_session( $verifier, $session ? array_intersect_key( $session, array_flip( array( 'expiration', 'ip', 'ua', 'login' ) ) ) : null );
	}
}
