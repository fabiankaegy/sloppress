<?php
/**
 * Tests passkeys: who has them, where they work, and what they are good for.
 *
 * @group auth
 * @group login
 *
 * @covers WP_Passkeys
 * @covers WP_Two_Factor
 */

require_once dirname( __DIR__, 2 ) . '/includes/class-passkey-device.php';

class Tests_Login_Passkeys extends WP_UnitTestCase {
	private static WP_User $user;
	private static WP_User $other;
	private array $mails = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$user  = $factory->user->create_and_get( array( 'role' => 'editor' ) );
		self::$other = $factory->user->create_and_get( array( 'role' => 'editor' ) );
	}

	public function set_up() {
		parent::set_up();
		$_SERVER['HTTPS'] = 'on';
		unset( $_COOKIE[ PASSKEY_COOKIE ] );
		add_filter( 'send_cookie', '__return_false' );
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

	public function tear_down() {
		unset( $_SERVER['HTTPS'], $_COOKIE[ PASSKEY_COOKIE ], $_COOKIE[ LOGGED_IN_COOKIE ] );
		foreach ( array( 'held', 'method' ) as $name ) {
			( new ReflectionProperty( WP_Pending_Login::class, $name ) )->setValue( null, null );
		}
		parent::tear_down();
	}

	private function get_device(): Passkey_Device {
		return new Passkey_Device( WP_Passkeys::get_domain(), 'https://' . wp_parse_url( site_url(), PHP_URL_HOST ) );
	}

	private function add( ?Passkey_Device $device = null, ?WP_User $user = null, string $name = 'Phone' ): Passkey_Device {
		$device = $device ?? $this->get_device();
		$user   = $user ?? self::$user;
		$result = WP_Two_Factor::add_passkey( $user, $device->create( WP_Passkeys::get_question( 'create', $user )['challenge'] ), $name );
		$this->assertTrue( $result );
		return $device;
	}

	private function get_handle( WP_User $user ): string {
		return WP_Passkeys::get_question( 'create', $user )['user'];
	}

	/** Uses a passkey, and returns the user or the code of the error. */
	private function use( Passkey_Device $device, string $purpose = 'login', ?WP_User $user = null, array $args = array() ) {
		$args  += array( 'user' => $this->get_handle( self::$user ) );
		$answer = $device->get( $args['challenge'] ?? WP_Passkeys::get_question( $purpose, $user )['challenge'], $args );
		$result = WP_Passkeys::check( $answer, $args['purpose'] ?? $purpose, $user );
		return is_wp_error( $result ) ? $result->get_error_code() : $result->ID;
	}

	/** Asks for a passkey after the password from now on, and returns the recovery codes. */
	private function turn_on(): array {
		$codes = WP_Two_Factor::turn_on_with_passkeys( self::$user );
		$this->assertIsArray( $codes );
		return $codes;
	}

	public function test_adding_one_changes_nothing_about_the_password() {
		$this->add( null, null, ' <b>My</b> phone ' );
		$this->assertFalse( WP_Two_Factor::is_on( self::$user->ID ) );
		$this->assertSame( array(), wp_get_open_login_steps( self::$user ) );
		$this->assertNull( WP_Two_Factor::get_state( self::$user->ID )['recovery'] );
		$this->assertSame( '', WP_Two_Factor::get_problem( self::$user->ID ) );
		$this->assertNotContains( self::$user->ID, WP_Two_Factor::get_user_ids() );
		$this->assertSame( array( 'My phone' ), array_values( array_column( WP_Passkeys::get_all( self::$user->ID ), 'name' ) ) );
		$this->assertStringContainsString( 'A passkey was added', $this->mails[0] );
		$this->assertSame(
			array(
				'all'         => 1,
				'second_step' => 0,
			),
			WP_Passkeys::count_users()
		);
		$this->assertStringNotContainsString( 'Be careful', _wp_get_passkey_address_warning() );

		// Without two-factor authentication, removing the last one is only that.
		$this->assertTrue( WP_Two_Factor::remove_passkey( self::$user, array_key_first( WP_Passkeys::get_all( self::$user->ID ) ) ) );
		$this->assertStringContainsString( 'A passkey was removed', $this->mails[1] );
		$this->assertCount( 2, $this->mails );
	}

	public function test_turning_it_on_gives_recovery_codes() {
		$this->assertWPError( WP_Two_Factor::turn_on_with_passkeys( self::$user ), 'There is no passkey.' );
		$this->assertFalse( WP_Two_Factor::is_on( self::$user->ID ) );
		$this->add();
		$this->assertCount( 10, $this->turn_on() );
		$this->assertTrue( WP_Two_Factor::is_on( self::$user->ID ) );
		$this->assertFalse( WP_Two_Factor::has_app( self::$user->ID ) );
		$this->assertSame( array( 'passkey', 'recovery' ), array_keys( WP_Two_Factor::get_ways( self::$user ) ) );
		$this->assertSame( array( 'core/two-factor' ), array_keys( wp_get_open_login_steps( self::$user ) ) );
		$this->assertContains( self::$user->ID, WP_Two_Factor::get_user_ids() );
		$this->assertSame( 1, WP_Passkeys::count_users()['second_step'] );
		$this->assertStringContainsString( 'Be careful', _wp_get_passkey_address_warning() );
		$this->assertSame( array(), $this->turn_on(), 'The codes stay the same.' );

		WP_Two_Factor::turn_off( self::$user );
		$this->assertFalse( WP_Two_Factor::is_on( self::$user->ID ) );
		$this->assertCount( 1, WP_Passkeys::get_all( self::$user->ID ), 'It is still a way to log in.' );
	}

	public function test_next_to_an_app_it_is_a_second_step() {
		$secret = WP_Two_Factor::start_app( self::$user )['secret'];
		WP_Two_Factor::confirm_app( self::$user, WP_Two_Factor::get_code( $secret, intdiv( time(), 30 ) ) );
		$this->add();
		$this->assertSame( array( 'passkey', 'app', 'recovery' ), array_keys( WP_Two_Factor::get_ways( self::$user ) ) );
		$this->assertSame( 0, WP_Passkeys::count_users()['second_step'] );
		WP_Two_Factor::remove_passkey( self::$user, array_key_first( WP_Passkeys::get_all( self::$user->ID ) ) );
		$this->assertTrue( WP_Two_Factor::is_on( self::$user->ID ) );
	}

	public function test_a_reset_removes_everything() {
		$this->assertFalse( WP_Two_Factor::reset( self::$user ) );
		$this->add();
		$this->assertTrue( WP_Two_Factor::reset( self::$user ), 'Also without two-factor authentication.' );
		$this->add();
		$this->turn_on();
		$this->assertTrue( WP_Two_Factor::reset( self::$user ) );
		$this->assertStringNotContainsString( 'two_factor', wp_json_encode( array_keys( get_user_meta( self::$user->ID ) ) ) );
	}

	public function test_turning_it_on_needs_to_know_who_it_is() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$device = $this->add();
		wp_set_current_user( self::$user->ID );
		$token                       = WP_Session_Tokens::get_instance( self::$user->ID )->create( time() + 1000 );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( self::$user->ID, time() + 1000, 'logged_in', $token );
		$this->assertWPError( wp_admin_app_turn_on_with_passkeys() );
		$this->assertWPError( wp_admin_app_add_passkey( array(), '' ) );

		// A passkey shows that, too.
		$answer = static fn( $purpose ) => wp_json_encode( $device->get( WP_Passkeys::get_question( $purpose, self::$user )['challenge'] ) );
		$this->assertWPError( wp_admin_app_confirm_two_factor( $answer( 'step' ), 'passkey' ) );
		$this->assertWPError( wp_admin_app_turn_on_with_passkeys() );
		$this->assertTrue( wp_admin_app_confirm_two_factor( $answer( 'confirm' ), 'passkey' ) );
		$this->assertCount( 10, wp_admin_app_turn_on_with_passkeys() );
		$this->assertTrue( WP_Two_Factor::is_confirmed( self::$user->ID ) );
	}

	public function test_it_finds_the_person() {
		$mine   = $this->add();
		$theirs = $this->add( null, self::$other );
		$this->assertSame( self::$user->ID, $this->use( $mine ) );
		$this->assertSame( self::$user->ID, $this->use( $mine ), 'More than once.' );
		$this->assertSame( self::$other->ID, $this->use( $theirs, 'login', null, array( 'user' => $this->get_handle( self::$other ) ) ) );
		$this->assertSame( 'passkey_unknown', $this->use( $theirs ), 'The device says another person.' );
		$this->assertSame( 'passkey_unknown', $this->use( $mine, 'login', null, array( 'user' => '' ) ) );
		$this->assertSame( 'passkey_unknown', $this->use( $this->get_device() ) );
		$this->assertGreaterThan( 0, array_values( WP_Passkeys::get_all( self::$user->ID ) )[0]['used'] );

		// As a second step, it has to be the same person. Not every device says who it is then.
		$this->assertSame( self::$user->ID, $this->use( $mine, 'step', self::$user, array( 'user' => '' ) ) );
		$this->assertSame( 'passkey_unknown', $this->use( $theirs, 'step', self::$user, array( 'user' => '' ) ) );
	}

	public function test_an_answer_works_once_for_one_purpose_and_one_browser() {
		$device    = $this->add();
		$challenge = WP_Passkeys::get_question( 'login' )['challenge'];
		foreach ( array( 'step', 'confirm' ) as $purpose ) {
			$this->assertSame( 'passkey_expired', $this->use( $device, 'login', null, compact( 'challenge', 'purpose' ) ) );
		}
		$this->assertSame( 'passkey_expired', $this->use( $device, 'login', self::$user, compact( 'challenge' ) ), 'It was for nobody.' );

		$cookie                    = $_COOKIE[ PASSKEY_COOKIE ];
		$_COOKIE[ PASSKEY_COOKIE ] = str_repeat( 'a', 40 );
		$this->assertSame( 'passkey_expired', $this->use( $device, 'login', null, compact( 'challenge' ) ) );
		unset( $_COOKIE[ PASSKEY_COOKIE ] );
		$this->assertSame( 'passkey_expired', WP_Passkeys::check( $device->get( $challenge, array( 'user' => $this->get_handle( self::$user ) ) ), 'step' )->get_error_code() );

		$_COOKIE[ PASSKEY_COOKIE ] = $cookie;
		$answer                    = $device->get( $challenge, array( 'user' => $this->get_handle( self::$user ) ) );
		$this->assertInstanceOf( WP_User::class, WP_Passkeys::check( $answer, 'login' ) );
		$this->assertWPError( WP_Passkeys::check( $answer, 'login' ), 'The same again.' );
		$this->assertSame( 'passkey_expired', $this->use( $device, 'login', null, compact( 'challenge' ) ) );
		$this->assertSame( 'passkey_expired', $this->use( $device, 'login', null, array( 'challenge' => WP_WebAuthn::encode( random_bytes( 52 ) ) ) ) );
	}

	public function test_a_question_gets_old() {
		$device = $this->add();
		$start  = pack( 'N', time() - WP_Passkeys::LASTS - 1 ) . random_bytes( 16 );
		$sign   = new ReflectionMethod( WP_Passkeys::class, 'sign' );
		WP_Passkeys::get_question( 'login' );
		$old = WP_WebAuthn::encode( $start . $sign->invoke( null, $start, 'login', null, $_COOKIE[ PASSKEY_COOKIE ] ) );
		$this->assertSame( 'passkey_expired', $this->use( $device, 'login', null, array( 'challenge' => $old ) ) );
	}

	/**
	 * @dataProvider data_damaged
	 *
	 * @param mixed $answer What someone sends.
	 */
	public function test_damaged_answers( $answer ) {
		$this->add();
		$this->assertWPError( WP_Passkeys::check( $answer, 'login' ) );
		$this->assertWPError( WP_Passkeys::check( $answer, 'step', self::$user ) );
		$this->assertWPError( WP_Passkeys::add( self::$user, $answer, '' ) );
	}

	public static function data_damaged(): array {
		return array(
			array( array() ),
			array( array( 'id' => array() ) ),
			array(
				array(
					'id'             => 'AAAA',
					'clientDataJSON' => 'bnVsbA',
				),
			),
			array( array( 'clientDataJSON' => array( 'x' ) ) ),
			array(
				array(
					'id'         => 'AAAA',
					'userHandle' => array(),
				),
			),
		);
	}

	public function test_without_a_check_of_the_person() {
		$this->assertSame( 'passkey_not_verified', $this->use( $this->add(), 'login', null, array( 'flags' => 0x01 ) ) );
	}

	public function test_the_same_passkey_for_two_people() {
		$device = $this->add();
		$result = WP_Passkeys::add( self::$other, $device->create( WP_Passkeys::get_question( 'create', self::$other )['challenge'] ), '' );
		$this->assertSame( 'passkey_exists', $result->get_error_code() );
	}

	public function test_another_address() {
		$device = $this->add();
		$this->turn_on();
		$move = static fn( $url ) => str_replace( '://' . WP_TESTS_DOMAIN, '://new.example', $url );
		add_filter( 'site_url', $move );
		$this->assertSame( 'new.example', WP_Passkeys::get_domain() );
		$this->assertSame( 'passkey_unknown', $this->use( $device ) );
		$this->assertSame( 'address', WP_Two_Factor::get_problem( self::$user->ID ) );
		$this->assertTrue( WP_Two_Factor::is_on( self::$user->ID ), 'It does not go off.' );
		$this->assertSame( array( 'recovery' ), array_keys( WP_Two_Factor::get_ways( self::$user ) ) );
		delete_user_meta( self::$user->ID, WP_Two_Factor::RECOVERY_KEY );
		$this->assertSame( array( 'core/email-code' ), array_keys( wp_get_open_login_steps( self::$user ) ) );
		wp_set_current_user( self::$user->ID );
		$this->assertSame( array( 'core/two-factor/address' ), array_column( wp_get_notifications( array( 'kinds' => array( 'core/two-factor' ) ) ), 'id' ) );
		remove_filter( 'site_url', $move );
		$this->assertSame( self::$user->ID, $this->use( $device ), 'It is back.' );
	}

	public function test_www_is_the_same_domain() {
		$device = $this->add();
		add_filter( 'site_url', static fn( $url ) => str_replace( '://' . WP_TESTS_DOMAIN, '://www.' . WP_TESTS_DOMAIN, $url ) );
		$this->assertSame( WP_TESTS_DOMAIN, WP_Passkeys::get_domain() );
		$this->assertSame( self::$user->ID, $this->use( $device, 'login', null, array( 'origin' => 'https://www.' . WP_TESTS_DOMAIN ) ) );
		$this->assertSame( 'passkey_wrong', $this->use( $device ), 'The page is another one.' );
	}

	/**
	 * @dataProvider data_addresses
	 */
	public function test_where_passkeys_are_available( string $address, bool $is_ssl, bool $expected ) {
		add_filter( 'site_url', static fn() => $address );
		$_SERVER['HTTPS'] = $is_ssl ? 'on' : 'off';
		$this->assertSame( $expected, WP_Passkeys::is_available() );
	}

	public static function data_addresses(): array {
		return array(
			array( 'https://example.com', true, true ),
			array( 'http://example.com', false, false ),
			array( 'http://localhost:8080', false, true ),
			array( 'http://localhost.example.com', false, false ),
			array( 'https://192.0.2.1', true, false ),
			array( 'https://[2001:db8::1]', true, false ),
		);
	}

	public function test_removing() {
		$this->add();
		$this->add( null, null, 'Key' );
		$this->turn_on();
		list( $first, $second ) = array_keys( WP_Passkeys::get_all( self::$user->ID ) );
		$this->assertFalse( WP_Two_Factor::remove_passkey( self::$other, $first ) );
		$this->assertFalse( WP_Two_Factor::remove_passkey( self::$user, WP_Two_Factor::RECOVERY_KEY ) );
		$this->assertTrue( WP_Passkeys::rename( self::$user->ID, $first, 'New' ) );
		$this->assertFalse( WP_Passkeys::rename( self::$other->ID, $first, 'New' ) );
		$this->assertSame( 'New', WP_Passkeys::get_all( self::$user->ID )[ $first ]['name'] );

		$this->assertTrue( WP_Two_Factor::remove_passkey( self::$user, $first ) );
		$this->assertTrue( WP_Two_Factor::is_on( self::$user->ID ) );
		$this->assertTrue( WP_Two_Factor::remove_passkey( self::$user, $second ) );
		$this->assertFalse( WP_Two_Factor::is_on( self::$user->ID ) );
		$this->assertNull( WP_Two_Factor::get_state( self::$user->ID )['recovery'] );
	}

	public function test_a_damaged_row_does_not_turn_it_off() {
		$this->add();
		$this->turn_on();
		$key = array_key_first( WP_Passkeys::get_all( self::$user->ID ) );
		update_user_meta( self::$user->ID, $key, 'x' );
		$this->assertTrue( WP_Two_Factor::is_on( self::$user->ID ) );
		$this->assertSame( array( 'recovery' ), array_keys( WP_Two_Factor::get_ways( self::$user ) ) );
	}

	public function test_the_login_with_it() {
		$device   = $this->add();
		$log_in   = function ( array $args = array() ) use ( $device ) {
			$answer           = $device->get( WP_Passkeys::get_question( 'login' )['challenge'], $args + array( 'user' => $this->get_handle( self::$user ) ) );
			$_POST['passkey'] = wp_slash( wp_json_encode( $answer ) );
			$stop             = static function ( $location ) {
				throw new RuntimeException( $location );
			};
			add_filter( 'wp_redirect', $stop );
			try {
				return _wp_handle_passkey_login()->ID;
			} catch ( RuntimeException $error ) {
				return urldecode( $error->getMessage() );
			} finally {
				remove_filter( 'wp_redirect', $stop );
				$_POST = array();
			}
		};
		$sessions = WP_Session_Tokens::get_instance( self::$user->ID );
		$this->assertSame( self::$user->ID, $log_in() );
		$this->assertFalse( WP_Pending_Login::is_held(), 'It is both factors.' );
		$this->assertSame(
			array(
				'method'        => 'core/passkey',
				'second_factor' => true,
			),
			array_values( $sessions->get_all() )[0]['login_method']
		);

		$sessions->destroy_all();
		$this->assertStringContainsString( 'login_error', $log_in( array( 'flags' => 0x01 ) ) );
		add_filter( 'wp_authenticate_user', static fn() => new WP_Error( 'blocked', 'You are blocked.' ) );
		$this->assertStringContainsString( 'You are blocked.', $log_in() );
		remove_all_filters( 'wp_authenticate_user' );

		// Nothing gets around "Only with …".
		update_option( 'login_only_with', 'test/acme' );
		$this->assertStringContainsString( 'can not log in with a passkey', $log_in() );
		$this->assertSame( array(), $sessions->get_all() );
	}

	public function test_it_confirms_a_session() {
		$device = $this->add();
		$this->turn_on();
		wp_set_current_user( self::$user->ID );
		WP_Pending_Login::set_method( self::$user->ID, 'test', true );
		$token                       = WP_Session_Tokens::get_instance( self::$user->ID )->create( time() + 1000 );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( self::$user->ID, time() + 1000, 'logged_in', $token );
		$this->assertFalse( WP_Two_Factor::is_confirmed( self::$user->ID ) );

		$answer = static fn( $purpose ) => wp_json_encode( $device->get( WP_Passkeys::get_question( $purpose, self::$user )['challenge'] ) );
		$this->assertWPError( WP_Two_Factor::confirm( self::$user, $answer( 'step' ), 'passkey' ) );
		$this->assertWPError( WP_Two_Factor::confirm( self::$user, $answer( 'create' ), 'passkey' ) );
		$this->assertWPError( WP_Two_Factor::confirm( self::$user, 'x', 'passkey' ) );
		$this->assertTrue( WP_Two_Factor::confirm( self::$user, $answer( 'confirm' ), 'passkey' ) );
		$this->assertTrue( WP_Two_Factor::is_confirmed( self::$user->ID ) );
	}

	/** Lets the database refuse to change the rows of users. */
	private function refuse( string $command, string $part = 'usermeta' ): Closure {
		$filter = static fn( $query ) => str_starts_with( ltrim( $query ), $command ) && str_contains( $query, $part ) ? '' : $query;
		add_filter( 'query', $filter );
		return static fn() => remove_filter( 'query', $filter );
	}

	public function test_nothing_says_that_it_worked_when_the_database_refuses() {
		$this->add();
		$this->turn_on();
		$key         = array_key_first( WP_Passkeys::get_all( self::$user->ID ) );
		$this->mails = array();

		$allow = $this->refuse( 'DELETE' );
		$this->assertWPError( WP_Two_Factor::remove_passkey( self::$user, $key ) );
		$this->assertWPError( WP_Two_Factor::turn_off( self::$user ) );

		// And what the screen gets.
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		wp_set_current_user( self::$user->ID );
		$token                       = WP_Session_Tokens::get_instance( self::$user->ID )->create( time() + 1000 );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( self::$user->ID, time() + 1000, 'logged_in', $token );
		WP_Two_Factor::confirm_session( self::$user );
		$this->assertWPError( wp_admin_app_remove_passkey( $key ) );
		$this->assertWPError( wp_admin_app_turn_two_factor_off() );
		$this->assertWPError( WP_Two_Factor::reset( self::$user ) );
		$allow();
		$this->assertTrue( WP_Two_Factor::is_on( self::$user->ID ) );
		$this->assertCount( 1, WP_Passkeys::get_all( self::$user->ID ) );
		$this->assertSame( 10, WP_Two_Factor::get_state( self::$user->ID )['recovery']['left'], 'Who still needs them has them.' );

		// Nobody knows if a row is gone when the database does not answer.
		$allow = $this->refuse( 'SELECT COUNT' );
		$this->assertWPError( WP_Two_Factor::remove_passkey( self::$user, $key ) );
		$allow();
		$this->assertSame( array(), $this->mails, 'There is no email about it.' );

		$this->assertTrue( WP_Two_Factor::reset( self::$user ) );
		$allow = $this->refuse( 'INSERT' );
		$this->assertWPError( $this->try_to_add() );
		$allow();
		$this->add();
		$allow = $this->refuse( 'INSERT' );
		$this->assertWPError( WP_Two_Factor::turn_on_with_passkeys( self::$user ) );
		$this->assertWPError( WP_Two_Factor::create_recovery_codes( self::$user->ID ) );
		$allow();
		$this->assertFalse( WP_Two_Factor::is_on( self::$user->ID ) );
	}

	public function test_the_last_one_is_gone_but_it_stays_on() {
		$this->add();
		$this->turn_on();
		$this->mails = array();
		$allow       = $this->refuse( 'DELETE', (string) $this->get_row_id( WP_Two_Factor::PASSKEYS_KEY ) );
		$error       = WP_Two_Factor::remove_passkey( self::$user, array_key_first( WP_Passkeys::get_all( self::$user->ID ) ) );
		$allow();
		$this->assertSame( 'two_factor_still_on', $error->get_error_code() );
		$this->assertSame( array(), WP_Passkeys::get_all( self::$user->ID ) );
		$this->assertTrue( WP_Two_Factor::is_on( self::$user->ID ) );
		$this->assertCount( 1, $this->mails );
		$this->assertStringContainsString( 'A passkey was removed', $this->mails[0] );
	}

	private function get_row_id( string $key ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT umeta_id FROM $wpdb->usermeta WHERE user_id = %d AND meta_key = %s", self::$user->ID, $key ) );
	}

	private function try_to_add() {
		$device = new Passkey_Device( WP_Passkeys::get_domain(), 'https://' . wp_parse_url( site_url(), PHP_URL_HOST ) );
		return WP_Two_Factor::add_passkey( self::$user, $device->create( WP_Passkeys::get_question( 'create', self::$user )['challenge'] ), '' );
	}

	public function test_a_database_without_an_answer_is_no_wrong_answer() {
		$allow = $this->refuse( 'INSERT', '_login_limit' );
		$error = WP_Login_Limit::take( self::$user );
		$allow();
		$this->assertSame( 'login_step_busy', $error->get_error_code(), 'And nobody can try without a count.' );
	}

	public function test_the_screen_of_nobody_is_an_error() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		is_multisite() && grant_super_admin( $admin );
		add_filter(
			'wp_die_handler',
			static fn() => static function ( $message, $title, $args ) {
				throw new WPDieException( $message, $args['response'] );
			}
		);
		foreach ( array( array( $admin, 999999, 404 ), array( self::$user->ID, $admin, 403 ), array( self::$user->ID, 999999, 403 ) ) as list( $current, $user_id, $status ) ) {
			wp_set_current_user( $current );
			$_GET['user_id'] = (string) $user_id;
			try {
				wp_admin_app_check_two_factor_user();
				$this->fail( 'It goes on.' );
			} catch ( WPDieException $exception ) {
				$this->assertSame( $status, $exception->getCode() );
			}
		}
		$_GET = array();
		wp_admin_app_check_two_factor_user();
	}

	public function test_a_removed_passkey_does_not_come_back() {
		$device = $this->add();
		$key    = array_key_first( WP_Passkeys::get_all( self::$user->ID ) );
		// Another request removes it at the last moment.
		$remove = static function ( $query ) use ( &$remove, $key ) {
			if ( str_starts_with( $query, 'UPDATE' ) && str_contains( $query, 'meta_value' ) ) {
				remove_filter( 'query', $remove );
				delete_user_meta( self::$user->ID, $key );
			}
			return $query;
		};
		add_filter( 'query', $remove );
		$this->assertSame( 'passkey_unknown', $this->use( $device ) );
		$this->assertSame( array(), WP_Passkeys::get_all( self::$user->ID ) );
	}

	public function test_two_answers_with_the_same_number() {
		$device = $this->add();
		$key    = array_key_first( WP_Passkeys::get_all( self::$user->ID ) );
		$this->assertSame( self::$user->ID, $this->use( $device, 'login', null, array( 'count' => 1 ) ) );
		$this->assertSame( 'passkey_copied', $this->use( $device, 'login', null, array( 'count' => 1 ) ) );
		$change = new ReflectionMethod( WP_Passkeys::class, 'change' );
		$this->assertTrue( $change->invoke( null, self::$user->ID, $key, array( 'count' => 2 ), 1 ) );
		$this->assertFalse( $change->invoke( null, self::$user->ID, $key, array( 'count' => 2 ), 1 ), 'The other one was faster.' );
	}

	/**
	 * @dataProvider data_origins
	 */
	public function test_addresses_as_browsers_write_them( string $address, string $domain, string $origin ) {
		add_filter( 'site_url', static fn() => $address );
		$device = $this->add( new Passkey_Device( $domain, $origin ) );
		$this->assertSame( $domain, WP_Passkeys::get_domain() );
		$this->assertSame( self::$user->ID, $this->use( $device ) );
	}

	public static function data_origins(): array {
		return array(
			array( 'https://example.net:443', 'example.net', 'https://example.net' ),
			array( 'https://example.net:8443', 'example.net', 'https://example.net:8443' ),
			array( 'https://münchen.example', 'xn--mnchen-3ya.example', 'https://xn--mnchen-3ya.example' ),
		);
	}

	public function test_without_https_there_is_no_code_by_email() {
		$this->add();
		$this->turn_on();
		delete_user_meta( self::$user->ID, WP_Two_Factor::RECOVERY_KEY );
		$_SERVER['HTTPS'] = 'off';
		$this->assertSame( array( 'core/two-factor' ), array_keys( wp_get_open_login_steps( self::$user ) ) );
		ob_start();
		WP_Two_Factor::render_step( self::$user, 'passkey' );
		$this->assertStringContainsString( 'href="https://', ob_get_clean() );
	}

	public function test_a_new_password_says_which_ones_still_work() {
		$this->assertSame( '', _wp_get_passkeys_after_new_password( self::$user ) );
		$this->add( null, null, 'Phone' );
		$this->assertStringStartsWith( '1 passkey can still log in: Phone.', _wp_get_passkeys_after_new_password( self::$user ) );
		$this->add( null, null, "Tom & Mara's key" );
		$text = _wp_get_passkeys_after_new_password( self::$user );
		$this->assertStringStartsWith( '2 passkeys can still log in: ', $text );
		$this->assertStringContainsString( 'Tom &amp; Mara&#039;s key', $text );
		$this->assertStringContainsString( 'page=two-factor', $text );

		// Nobody can log in with one then.
		add_filter( 'pre_option_login_only_with', static fn() => 'test/acme' );
		$this->assertSame( '', _wp_get_passkeys_after_new_password( self::$user ) );
	}

	public function test_a_new_password_can_remove_them() {
		$this->add( null, null, 'Of a thief' );
		$get = static function () {
			ob_start();
			_wp_print_passkeys_to_remove( self::$user );
			return ob_get_clean();
		};
		$this->assertStringContainsString( 'Of a thief', $get() );
		$_POST = array();
		_wp_remove_passkeys_after_new_password( self::$user );
		$this->assertCount( 1, WP_Passkeys::get_all( self::$user->ID ) );
		$_POST = array( 'remove_passkeys' => '1' );
		_wp_remove_passkeys_after_new_password( self::$user );
		$this->assertCount( 0, WP_Passkeys::get_all( self::$user->ID ) );

		// Somebody with the mailbox does not get rid of the second step.
		$this->add();
		$this->turn_on();
		$this->assertSame( '', $get() );
		_wp_remove_passkeys_after_new_password( self::$user );
		$this->assertTrue( WP_Two_Factor::is_on( self::$user->ID ) );
		$this->assertCount( 1, WP_Passkeys::get_all( self::$user->ID ) );
		$_POST = array();
	}

	public function test_there_is_a_highest_number() {
		$this->add();
		$passkey = array_values( WP_Passkeys::get_all( self::$user->ID ) )[0];
		for ( $i = 1; $i < WP_Passkeys::MAX_NUMBER; $i++ ) {
			add_user_meta( self::$user->ID, WP_Passkeys::KEY_PREFIX . $i, $passkey );
		}
		$result = WP_Passkeys::add( self::$user, $this->get_device()->create( WP_Passkeys::get_question( 'create', self::$user )['challenge'] ), '' );
		$this->assertSame( 'passkey_too_many', $result->get_error_code() );
	}
}
