<?php
/**
 * Tests the rule that some roles need two-factor authentication.
 *
 * @group auth
 * @group login
 *
 * @covers WP_Two_Factor_Rule
 */

require_once dirname( __DIR__, 2 ) . '/includes/class-passkey-device.php';

class Tests_Login_TwoFactorRule extends WP_UnitTestCase {
	private static WP_User $editor;
	private static WP_User $author;
	private array $mails = array();
	private array $jar   = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		$date         = array( 'user_registered' => '2020-01-01 00:00:00' );
		self::$editor = $factory->user->create_and_get(
			$date + array(
				'user_login' => 'rule_editor',
				'user_pass'  => 'password',
				'role'       => 'editor',
			)
		);
		self::$author = $factory->user->create_and_get( $date + array( 'role' => 'author' ) );
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		$this->end_request();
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
		add_filter(
			'pre_wp_mail',
			function ( $sent, $mail ) {
				$this->mails[] = $mail['message'];
				return true;
			},
			10,
			2
		);
	}

	public function tear_down() {
		$this->end_request();
		$_COOKIE  = array();
		$_POST    = array();
		$_REQUEST = array();
		unset( $_SERVER['HTTPS'] );
		parent::tear_down();
	}

	private function end_request(): void {
		foreach ( array(
			'held'          => null,
			'finishing'     => null,
			'method'        => null,
			'keeps_receipt' => false,
		) as $name => $value ) {
			( new ReflectionProperty( WP_Pending_Login::class, $name ) )->setValue( null, $value );
		}
		foreach ( $this->jar as $name => $value ) {
			$_COOKIE[ $name ] = $value;
			if ( '' === $value ) {
				unset( $_COOKIE[ $name ] );
			}
		}
		$this->jar = array();
	}

	/** Stores a rule from some days ago. */
	private function set_rule( int $days_ago, array $roles = array( 'editor' ), int $days = 7 ): void {
		$rule = array(
			'roles' => array_fill_keys( $roles, time() - $days_ago * DAY_IN_SECONDS ),
			'days'  => $days,
		);
		is_multisite() ? update_site_option( WP_Two_Factor_Rule::OPTION, $rule ) : update_option( WP_Two_Factor_Rule::OPTION, $rule );
	}

	private function get_steps( ?WP_User $user = null, array $login = array() ): array {
		return array_keys( wp_get_open_login_steps( $user ?? self::$editor, array(), $login ) );
	}

	public function test_a_reminder_and_then_the_setup() {
		$this->assertSame( array(), $this->get_steps() );
		$this->set_rule( 1 );
		$this->assertSame( array( 'core/two-factor-reminder' ), $this->get_steps() );
		$this->assertSame( array(), $this->get_steps( self::$author ) );
		$this->set_rule( 8 );
		$this->assertSame( array( 'core/email-code', 'core/two-factor-setup' ), $this->get_steps() );

		// Another way to log in, or a second factor, needs nothing.
		$this->assertSame( array(), $this->get_steps( null, array( 'method' => 'test/acme' ) ) );
		$this->assertSame( array(), $this->get_steps( null, array( 'second_factor' => true ) ) );

		$this->set_rule( 0, array( 'editor' ), 0 );
		$this->assertContains( 'core/two-factor-setup', $this->get_steps(), 'Without days, it is now.' );
	}

	public function test_a_new_user_has_the_days_too() {
		$this->set_rule( 100 );
		$user = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$this->assertSame( array( 'core/two-factor-reminder' ), $this->get_steps( $user ) );
		self::$author->add_role( 'editor' );
		$this->assertContains( 'core/two-factor-setup', $this->get_steps( self::$author ), 'An old account with a new role has not.' );
	}

	public function test_an_app_with_the_password_works_until_the_deadline() {
		$this->set_rule( 1 );
		add_filter( 'wp_is_serving_rest_request', '__return_true' );
		$GLOBALS['wp']->query_vars['rest_route'] = '/';
		$this->assertTrue( _wp_refuse_password_with_login_steps( self::$editor ) instanceof WP_User || ! wp_is_serving_rest_request() );
		unset( $GLOBALS['wp']->query_vars['rest_route'] );

		$results = array();
		foreach ( array( 1, 8 ) as $days ) {
			$this->set_rule( $days );
			$check = static function ( $user_id ) use ( &$results ) {
				$results[] = is_wp_error( _wp_refuse_password_with_login_steps( self::$editor ) );
				return $user_id;
			};
			add_filter( 'determine_current_user', $check );
			apply_filters( 'determine_current_user', false );
			remove_filter( 'determine_current_user', $check );
		}
		$this->assertSame( array( false, true ), $results );
	}

	public function test_saving_keeps_the_time_of_a_role() {
		$this->set_rule( 5 );
		$time = WP_Two_Factor_Rule::get()['roles']['editor'];
		WP_Two_Factor_Rule::save( array( 'editor', 'author', 'nobody' ), 500 );
		$rule = WP_Two_Factor_Rule::get();
		$this->assertSame( $time, $rule['roles']['editor'] );
		$this->assertEqualsWithDelta( time(), $rule['roles']['author'], 5 );
		$this->assertArrayNotHasKey( 'nobody', $rule['roles'] );
		$this->assertSame( WP_Two_Factor_Rule::LONGEST_DAYS, $rule['days'] );
	}

	/**
	 * @dataProvider data_damaged
	 *
	 * @param mixed $value The option.
	 */
	public function test_a_damaged_rule_is_no_error( $value ) {
		is_multisite() ? update_site_option( WP_Two_Factor_Rule::OPTION, $value ) : update_option( WP_Two_Factor_Rule::OPTION, $value );
		$this->assertIsInt( WP_Two_Factor_Rule::get()['days'] );
		$this->assertIsArray( $this->get_steps() );
	}

	public static function data_damaged(): array {
		return array( array( 'x' ), array( array( 'roles' => 'editor' ) ), array( array( 'roles' => array( 'editor' => array() ) ) ), array( 7 ) );
	}

	/** Sends an answer to the open step, which has to have a name. */
	private function answer( string $name, array $post, string $way = '' ) {
		$login = WP_Pending_Login::get_current();
		$this->assertNotNull( $login );
		$step = $login->get_step();
		$this->assertSame( $name, $step['name'] );
		$_REQUEST['way'] = $way;
		$_POST           = $post;
		$result          = $login->submit( $step );
		$_POST           = array();
		$this->end_request();
		return $result;
	}

	private function render( string $way = '' ): string {
		$login           = WP_Pending_Login::get_current();
		$_REQUEST['way'] = $way;
		$step            = $login->get_step();
		ob_start();
		call_user_func( $step['render'], $login->user, $login->get_way( $step ) );
		$this->end_request();
		return ob_get_clean();
	}

	private function start(): void {
		wp_signon(
			array(
				'user_login'    => 'rule_editor',
				'user_password' => 'password',
			)
		);
		$this->assertTrue( WP_Pending_Login::is_held() );
		$this->end_request();
		$this->assertStringContainsString( 'sent to', $this->render() );
		preg_match( '/^\d{6}$/m', end( $this->mails ), $code );
		$this->assertTrue( $this->answer( 'core/email-code', array( 'two_factor_code' => $code[0] ) ) );
	}

	private static function get_secret( string $html ): string {
		preg_match( '#<code class="login-key">([A-Z2-7 ]+)</code>#', $html, $match );
		return str_replace( ' ', '', $match[1] );
	}

	public function test_the_setup_in_the_login() {
		$this->set_rule( 8 );
		$sessions = WP_Session_Tokens::get_instance( self::$editor->ID );
		WP_Pending_Login::set_method( self::$editor->ID, 'test', true );
		$sessions->create( time() + 1000 );
		$this->end_request();
		$this->assertCount( 1, $sessions->get_all() );

		$this->start();
		// Somebody with a stolen session has started an app before, and knows its secret.
		$stolen = WP_Two_Factor::start_app( self::$editor )['secret'];
		$secret = self::get_secret( $this->render() );
		$this->assertNotSame( $stolen, $secret );
		$code = static fn( $secret ) => WP_Two_Factor::get_code( $secret, intdiv( time(), 30 ) );
		$this->assertWPError( $this->answer( 'core/two-factor-setup', array( 'two_factor_code' => $code( $stolen ) ) ) );
		$this->assertSame( $secret, self::get_secret( $this->render() ), 'After a wrong code, it is the same.' );
		$this->assertTrue( $this->answer( 'core/two-factor-setup', array( 'two_factor_code' => $code( $secret ) ) ) );
		$this->assertSame( array(), $sessions->get_all(), 'Everybody else is logged out.' );

		preg_match_all( '#<code>([^<]+)</code>#', $this->render(), $first );
		preg_match_all( '#<code>([^<]+)</code>#', $this->render(), $codes );
		$this->assertCount( 10, $codes[1] );
		$this->assertFalse( WP_Two_Factor::use_recovery_code( self::$editor, $first[1][0] ), 'Only the last ones count.' );
		$this->assertTrue( $this->answer( 'core/recovery-codes', array() ) );
		$this->assertTrue( WP_Pending_Login::get_current()->finish() );
		$this->assertCount( 1, $sessions->get_all() );
		$this->assertSame( array( 'core/two-factor' ), $this->get_steps() );
		$this->assertTrue( WP_Two_Factor::use_recovery_code( self::$editor, $codes[1][0] ) );
	}

	public function test_the_setup_with_a_passkey() {
		$_SERVER['HTTPS'] = 'on';
		$this->set_rule( 8 );
		$this->start();
		$this->assertStringContainsString( 'data-passkey="setup"', $this->render( 'passkey' ) );
		$device = new Passkey_Device( WP_Passkeys::get_domain(), 'https://' . wp_parse_url( site_url(), PHP_URL_HOST ) );
		$new    = static fn( $purpose ) => array( 'passkey' => wp_slash( wp_json_encode( $device->create( WP_Passkeys::get_question( $purpose, self::$editor )['challenge'] ) ) ) );
		$this->assertWPError( $this->answer( 'core/two-factor-setup', $new( 'create' ), 'passkey' ) );
		$this->assertTrue( $this->answer( 'core/two-factor-setup', $new( 'setup' ), 'passkey' ) );
		$this->assertTrue( WP_Two_Factor::is_on( self::$editor->ID ) );
		$this->assertSame( 'core/recovery-codes', WP_Pending_Login::get_current()->get_step()['name'] );
	}

	public function test_with_a_passkey_that_is_there_already() {
		$_SERVER['HTTPS'] = 'on';
		$device           = new Passkey_Device( WP_Passkeys::get_domain(), 'https://' . wp_parse_url( site_url(), PHP_URL_HOST ) );
		$this->assertTrue( WP_Two_Factor::add_passkey( self::$editor, $device->create( WP_Passkeys::get_question( 'create', self::$editor )['challenge'] ), '' ) );
		$this->set_rule( 8 );
		$this->start();
		$this->assertStringContainsString( 'data-passkey="step"', $this->render( 'passkey' ) );
		$answer = $device->get( WP_Passkeys::get_question( 'step', self::$editor )['challenge'] );
		$this->assertTrue( $this->answer( 'core/two-factor-setup', array( 'passkey' => wp_slash( wp_json_encode( $answer ) ) ), 'passkey' ) );
		$this->assertTrue( WP_Two_Factor::is_on( self::$editor->ID ) );
	}

	public function test_the_reminder_leads_on() {
		$this->set_rule( 1 );
		foreach ( array( array( 'two_factor_later' => '1' ), array() ) as $post ) {
			wp_signon(
				array(
					'user_login'    => 'rule_editor',
					'user_password' => 'password',
				)
			);
			$this->end_request();
			unset( $_REQUEST['redirect_to'] );
			$this->assertTrue( $this->answer( 'core/two-factor-reminder', $post ) );
			$this->assertSame( ! $post, isset( $_REQUEST['redirect_to'] ) );
			$this->assertTrue( WP_Pending_Login::get_current()->finish() );
			$this->end_request();
			$_COOKIE = array();
		}
	}

	private function log_in( array $values = array() ): void {
		// Another browser: someone who is logged in is not asked again.
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		wp_set_current_user( self::$editor->ID );
		WP_Pending_Login::set_method( self::$editor->ID, 'test', true );
		$sessions = WP_Session_Tokens::get_instance( self::$editor->ID );
		$token    = $sessions->create( time() + 1000 );
		$sessions->update( $token, $values + $sessions->get( $token ) );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( self::$editor->ID, time() + 1000, 'logged_in', $token );
	}

	private function turn_on(): void {
		$secret = WP_Two_Factor::start_app( self::$editor )['secret'];
		$this->assertIsArray( WP_Two_Factor::confirm_app( self::$editor, WP_Two_Factor::get_code( $secret, intdiv( time(), 30 ) ) ) );
	}

	public function test_who_can_turn_the_rule_on() {
		$this->log_in();
		$this->assertSame( 'two_factor_rule_self', WP_Two_Factor_Rule::can_turn_on()->get_error_code() );
		$this->turn_on();
		$this->log_in();
		$this->assertSame( 'two_factor_rule_untested', WP_Two_Factor_Rule::can_turn_on()->get_error_code() );

		if ( is_multisite() ) {
			set_current_screen( 'settings-network' );
		}
		$_POST = array(
			'two_factor_rule'  => '1',
			'two_factor_roles' => array( 'author', array() ),
			'two_factor_days'  => '3',
		);
		wp_save_two_factor_rule();
		$this->assertSame( array(), WP_Two_Factor_Rule::get()['roles'] );
		$this->log_in( array( 'login_steps' => array( 'core/two-factor' => time() ) ) );
		$this->assertTrue( WP_Two_Factor_Rule::can_turn_on() );
		wp_save_two_factor_rule();
		$this->assertSame( array( 'author' ), array_keys( WP_Two_Factor_Rule::get()['roles'] ) );
		$this->assertSame( 3, WP_Two_Factor_Rule::get()['days'] );

		// Everybody who can change the settings can take a role out, and not make it stricter.
		$this->log_in();
		$_POST['two_factor_days']  = '0';
		$_POST['two_factor_roles'] = array( 'author', 'editor' );
		wp_save_two_factor_rule();
		$this->assertSame( array( 'author' ), array_keys( WP_Two_Factor_Rule::get()['roles'] ) );
		$this->assertSame( 3, WP_Two_Factor_Rule::get()['days'] );
		unset( $_POST['two_factor_roles'] );
		wp_save_two_factor_rule();
		$this->assertSame( array(), WP_Two_Factor_Rule::get()['roles'] );
		set_current_screen( 'front' );
	}

	public function test_nobody_with_the_rule_can_turn_it_off() {
		$this->turn_on();
		$this->set_rule( 1 );
		$this->log_in( array( 'two_factor' => time() ) );
		$this->assertSame( 'two_factor_required', wp_admin_app_turn_two_factor_off()->get_error_code() );
		$this->assertTrue( WP_Two_Factor::is_on( self::$editor->ID ) );
		$this->set_rule( 1, array( 'author' ) );
		$this->assertTrue( wp_admin_app_turn_two_factor_off() );
	}

	public function test_the_password_alone_sets_nothing_up_in_the_profile() {
		$this->log_in();
		$this->assertTrue( wp_admin_app_confirm_two_factor( 'password' ), 'Without the rule.' );
		foreach ( array( 1, 8 ) as $days ) {
			$this->set_rule( $days );
			$this->log_in();
			$this->assertSame( 'identity_way', wp_admin_app_confirm_two_factor( 'password' )->get_error_code() );
			$this->assertTrue( _wp_send_identity_code() );
			preg_match( '/^\d{6}$/m', end( $this->mails ), $code );
			$this->assertTrue( wp_admin_app_confirm_two_factor( $code[0], 'email' ) );
		}

		// Also not for a new email address, which would get the code then.
		$this->log_in();
		$this->assertWPError( _wp_check_account_change( self::$editor, 'thief@example.org', null, 'password' ) );
		ob_start();
		_wp_print_account_confirmation_row( self::$editor );
		$this->assertStringNotContainsString( '<input', ob_get_clean() );
	}

	public function test_nobody_has_codes_that_they_have_never_seen() {
		$this->set_rule( 8 );
		$this->start();
		$secret = self::get_secret( $this->render() );
		$this->assertTrue( $this->answer( 'core/two-factor-setup', array( 'two_factor_code' => WP_Two_Factor::get_code( $secret, intdiv( time(), 30 ) ) ) ) );
		// They close the browser here.
		$this->assertNull( WP_Two_Factor::get_state( self::$editor->ID )['recovery'] );
		$this->assertSame( 'codes', WP_Two_Factor::get_problem( self::$editor->ID ) );
	}

	/**
	 * @dataProvider data_dates
	 */
	public function test_a_strange_date_gives_no_new_days( string $date ) {
		$this->set_rule( 8 );
		$user                  = clone self::$editor;
		$user->user_registered = $date;
		$this->assertContains( 'core/two-factor-setup', $this->get_steps( $user ) );
	}

	public static function data_dates(): array {
		return array( array( '' ), array( 'x' ), array( '0000-00-00 00:00:00' ), array( 'tomorrow' ) );
	}

	/** Returns the people of the list that the setting leads to. */
	private function get_missing(): array {
		$_GET['two_factor'] = 'missing';
		set_current_screen( is_multisite() ? 'users-network' : 'users' );
		$query = new WP_User_Query(
			apply_filters(
				'users_list_table_query_args',
				array(
					'fields'  => 'ID',
					'blog_id' => 0,
				)
			)
		);
		unset( $_GET['two_factor'] );
		return array_map( 'intval', $query->get_results() );
	}

	public function test_who_has_not_set_it_up_yet() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$other = self::factory()->user->create( array( 'role' => 'editor' ) );
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}
		wp_set_current_user( $admin );
		$this->assertSame(
			array(
				'all'     => 0,
				'missing' => 0,
			),
			WP_Two_Factor_Rule::count_users(),
			'Without a rule.'
		);

		$this->set_rule( 1 );
		$this->assertSame(
			array(
				'all'     => 2,
				'missing' => 2,
			),
			WP_Two_Factor_Rule::count_users()
		);
		$this->assertEqualsCanonicalizing( array( self::$editor->ID, $other ), $this->get_missing() );

		// The same people as in the login.
		get_userdata( self::$author->ID )->add_role( 'editor' );
		$this->turn_on();
		$this->assertSame(
			array(
				'all'     => 3,
				'missing' => 2,
			),
			WP_Two_Factor_Rule::count_users()
		);
		$found = $this->get_missing();
		foreach ( get_users( array( 'blog_id' => 0 ) ) as $user ) {
			$is_missing = WP_Two_Factor_Rule::is_required( $user ) && ! WP_Two_Factor::is_on( $user->ID );
			$this->assertSame( $is_missing, in_array( $user->ID, $found, true ), $user->user_login );
		}

		// Nobody else can ask for that list.
		wp_set_current_user( $other );
		$this->assertContains( self::$editor->ID, $this->get_missing() );
		set_current_screen( 'front' );
	}

	/**
	 * @group ms-required
	 */
	public function test_who_has_not_set_it_up_yet_in_a_network() {
		$site  = self::factory()->blog->create();
		$admin = self::factory()->user->create();
		$user  = self::factory()->user->create();
		add_user_to_blog( $site, $user, 'editor' );
		grant_super_admin( $admin );
		wp_set_current_user( $admin );
		$this->set_rule( 1, array( 'editor' ) );
		$this->assertContains( $user, $this->get_missing(), 'A role on another site.' );
		$this->assertNotContains( $admin, $this->get_missing() );
		$this->set_rule( 1, array( WP_Two_Factor_Rule::SUPER_ADMIN ) );
		$this->assertContains( $admin, $this->get_missing() );
		$this->assertNotContains( $user, $this->get_missing() );
		revoke_super_admin( $admin );
		set_current_screen( 'front' );
	}

	public function test_a_time_in_the_future_gives_no_more_days() {
		$this->set_rule( -400 );
		$this->assertLessThanOrEqual( time() + 7 * DAY_IN_SECONDS, WP_Two_Factor_Rule::get_deadline( self::$editor ) );
	}

	public function test_other_spellings_of_the_option() {
		foreach ( array( 'two_factor_required', ' TWO_Factor_required ', 'two_fáctor_required', "two_\u{200B}factor_required", "two_factor\u{AD}_required", "two\x01_factor_required", "\u{FF54}wo_factor_required", "two_factor_required\xFF", 'two_factor_required' . str_repeat( "\u{200B}", 5000 ), implode( "\u{200B}", str_split( 'two_factor_required' ) ) ) as $name ) {
			$this->assertFalse( WP_Two_Factor_Rule::is_other_option( $name ), $name );
		}
		foreach ( array( 'blogname', 'two_factor_required_by', 'größe', 'my-plugin/two_factor' ) as $name ) {
			$this->assertTrue( WP_Two_Factor_Rule::is_other_option( $name ), $name );
		}
	}

	public function test_an_application_password_needs_more_than_the_password() {
		$this->set_rule( 1 );
		$this->log_in();
		$request                         = new WP_REST_Request( 'POST' );
		$request['account_confirmation'] = 'password';
		$error                           = _wp_check_two_factor_for_application_password( $request );
		$this->assertSame( 'identity_way', $error->get_error_code() );
		$this->assertSame( '', $error->get_error_data()['field'], 'The page has the code by email.' );
	}

	public function test_the_bell_says_it() {
		$this->set_rule( 1 );
		wp_set_current_user( self::$editor->ID );
		$get = static fn() => array_column( wp_get_notifications( array( 'kinds' => array( 'core/two-factor' ) ) ), 'id' );
		$this->assertSame( array( 'core/two-factor/required' ), $get() );
		$this->turn_on();
		$this->assertSame( array(), $get() );
	}

	/**
	 * @group ms-required
	 */
	public function test_roles_on_other_sites_of_a_network_count() {
		$site = self::factory()->blog->create();
		$user = self::factory()->user->create_and_get( array( 'user_registered' => '2020-01-01 00:00:00' ) );
		$this->set_rule( 8 );
		$this->assertSame( array(), $this->get_steps( $user ) );
		add_user_to_blog( $site, $user->ID, 'editor' );
		clean_user_cache( $user );
		$this->assertContains( 'core/two-factor-setup', $this->get_steps( get_userdata( $user->ID ) ) );

		$this->set_rule( 8, array( WP_Two_Factor_Rule::SUPER_ADMIN ) );
		$this->assertSame( array(), $this->get_steps( $user ) );
		grant_super_admin( $user->ID );
		$this->assertContains( 'core/two-factor-setup', $this->get_steps( $user ) );
		revoke_super_admin( $user->ID );
	}
}
