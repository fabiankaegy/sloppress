<?php

/**
 * Tests that a run of an app has the limits of its token in every slice, and never those of the whole user.
 *
 * @group runs
 * @group oauth
 *
 * @covers ::_wp_register_default_run_limits
 * @covers ::_wp_check_runs_after_disconnect
 * @covers WP_Run_Owner
 */
class Runs_AccessToken_Test extends WP_UnitTestCase {

	private static int $admin;

	/**
	 * The connection of the last token.
	 *
	 * @var int|string
	 */
	private $connection;

	/**
	 * What each slice was allowed to do.
	 */
	private array $slices = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	public function set_up() {
		parent::set_up();
		update_option( 'home', 'https://example.org' );
		update_option( 'connected_apps_enabled', 1 );
		$this->set_permalink_structure( '/%postname%/' );
		unset( $GLOBALS['wp_protected_resources'] );
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no', 'timed out' ) );
		wp_register_run_type(
			'test/token',
			array(
				'show_in_rest'        => true,
				'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
				'callback'            => function ( WP_Run $run ) {
					$token          = wp_get_current_access_token();
					$this->slices[] = array(
						'user'       => get_current_user_id(),
						'content'    => current_user_can( 'edit_posts' ),
						'settings'   => current_user_can( 'manage_options' ),
						'scopes'     => $token['scopes'] ?? null,
						'connection' => $token['connection'] ?? null,
					);
					if ( count( $this->slices ) < 3 ) {
						$run->append( 'text', 'x' );
						$run->pause();
					}
					return true;
				},
			)
		);
	}

	public function tear_down() {
		$this->end_request();
		wp_unregister_run_type( 'test/token' );
		unset( $GLOBALS['wp_protected_resources'] );
		parent::tear_down();
	}

	private function end_request(): void {
		WP_Access_Token_Guard::reset();
		wp_set_current_user( 0 );
	}

	/**
	 * Starts a request of a new app with these scopes.
	 */
	private function connect( array $scopes ): string {
		$client   = 'app-' . wp_rand();
		$verifier = str_repeat( 'a', 43 );
		$code     = WP_Connected_Apps::create_code(
			self::$admin,
			array(
				'client'       => array(
					'id'   => $client,
					'name' => 'App',
					'host' => '',
				),
				'redirect_uri' => 'https://app.example.com/',
				'challenge'    => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ),
				'resource'     => 'https://example.org/wp-json/',
				'scopes'       => $scopes,
			)
		);
		$tokens   = WP_Connected_Apps::exchange_code( $code, $client, 'https://app.example.com/', $verifier, '' );
		$this->assertIsArray( $tokens );
		$this->use_token( $tokens['access_token'] );
		$this->connection = wp_get_current_access_token()['connection'];
		return $tokens['access_token'];
	}

	private function use_token( string $token ): void {
		$this->end_request();
		$this->assertTrue( WP_Access_Token_Guard::authenticate( array( 'AUTHORIZATION' => "Bearer $token" ) ) );
	}

	/**
	 * Works on it in a request without a token, such as one of the site to itself.
	 */
	private function work_later( WP_Run $run ): void {
		$this->end_request();
		WP_Run_Worker::work( $run->id, 5 );
		$run->refresh();
	}

	public function test_every_slice_has_the_scopes_and_the_connection_of_the_token() {
		$this->connect( array( 'read', 'write' ) );
		$run = wp_work_on_run( wp_start_run( 'test/token' ) );
		$this->work_later( $run );
		$this->work_later( $run );

		$this->assertSame( 'completed', $run->state );
		$this->assertCount( 3, $this->slices );
		foreach ( $this->slices as $slice ) {
			$this->assertSame(
				array(
					'user'       => self::$admin,
					'content'    => true,
					'settings'   => false,
					'scopes'     => array( 'read', 'write' ),
					'connection' => $this->connection,
				),
				$slice
			);
		}
		$this->assertNull( wp_get_current_access_token() );
		$this->assertSame( 0, get_current_user_id() );
	}

	/**
	 * @dataProvider data_ends
	 */
	public function test_it_stops_when_the_app_may_not_go_on( callable $end ) {
		$this->connect( array( 'read', 'write' ) );
		$run = wp_work_on_run( wp_start_run( 'test/token' ) );
		$this->end_request();
		$end( $this->connection );
		$this->work_later( $run );
		$this->assertSame( 'failed', $run->state );
		$this->assertCount( 1, $this->slices, 'It must not go on as the whole user.' );
	}

	public function data_ends(): array {
		return array(
			'disconnected' => array( static fn( $connection ) => WP_Connected_Apps::end( $connection ) ),
			'switched off' => array( static fn() => update_option( 'connected_apps_enabled', 0 ) ),
			'nobody knows' => array( static fn() => remove_all_filters( 'wp_verify_access_token_connection' ) ),
			'user is gone' => array( static fn() => get_userdata( self::$admin )->set_role( '' ) ),
		);
	}

	/**
	 * The login of a company does not know about the switch of WordPress, so it still says that the app is connected.
	 */
	public function test_stopping_all_apps_ends_the_run_of_an_app_from_another_server() {
		$this->use_other_server();
		$this->use_token( 'token' );
		$run = wp_work_on_run( wp_start_run( 'test/token' ) );
		$this->end_request();
		$this->assertCount( 1, $this->slices );
		$this->assertFalse( $run->is_over() );

		update_option( 'connected_apps_enabled', 0 );
		$run->refresh();
		$this->assertSame( 'failed', $run->state, 'It ends at once, and not only with the next slice.' );

		update_option( 'connected_apps_enabled', 1 );
		$this->work_later( $run );
		$this->assertSame( 'failed', $run->state );
		$this->assertCount( 1, $this->slices );
	}

	public function test_a_run_of_an_app_from_another_server_goes_on_otherwise() {
		$this->use_other_server();
		$this->use_token( 'token' );
		$run = wp_work_on_run( wp_start_run( 'test/token' ) );
		$this->work_later( $run );
		$this->work_later( $run );
		$this->assertSame( 'completed', $run->state );
		$this->assertSame( array( false, false, false ), array_column( $this->slices, 'settings' ) );
	}

	/**
	 * Uses another server in place of the one of WordPress. All of its tokens are valid.
	 */
	private function use_other_server(): void {
		$claims = array(
			'issuer'     => 'https://login.example.com',
			'user_id'    => self::$admin,
			'resource'   => 'https://example.org/wp-json/',
			'scopes'     => array( 'read', 'write' ),
			'connection' => 'abc',
		);
		add_filter( 'wp_protected_resource_authorization_servers', static fn() => array( $claims['issuer'] ) );
		add_filter( 'wp_verify_access_token', static fn() => $claims );
		add_filter( 'wp_verify_access_token_connection', static fn() => $claims );
	}

	public function test_disconnecting_ends_it_at_once() {
		$this->connect( array( 'read', 'write' ) );
		$run = wp_start_run( 'test/token' );
		$this->end_request();
		WP_Connected_Apps::end( $this->connection );
		$run->refresh();
		$this->assertSame( 'failed', $run->state );
	}

	public function test_a_token_does_not_touch_the_run_of_a_browser() {
		wp_set_current_user( self::$admin );
		$run = wp_start_run( 'test/token' );
		$this->connect( array( 'read', 'write', 'manage' ) );
		$this->assertNull( wp_get_run( $run->id ) );
		$this->assertFalse( WP_Run_Worker::work( $run->id, 5 ) );
		$this->assertWPError( $run->cancel() );

		$this->work_later( $run );
		$this->assertNull( $this->slices[0]['scopes'] );
		$this->assertTrue( $this->slices[0]['settings'] );
	}

	public function test_only_the_same_connection_with_the_same_scopes_is_the_same_app() {
		$first = $this->connect( array( 'read', 'write' ) );
		$run   = wp_start_run( 'test/token' );
		$this->assertInstanceOf( WP_Run::class, wp_get_run( $run->id ) );

		$this->connect( array( 'read', 'write' ) );
		$this->assertNull( wp_get_run( $run->id ), 'Another connection.' );

		$this->use_token( $first );
		$this->assertInstanceOf( WP_Run::class, wp_get_run( $run->id ) );

		$is_same = ( new ReflectionProperty( WP_Run_Owner::class, 'limits' ) )->getValue()['access-token']['is_same'];
		$claims  = wp_get_current_access_token();
		$this->assertTrue( $is_same( array( 'scopes' => array( 'write', 'read' ) ) + $claims, $claims ), 'The order does not matter.' );
		$this->assertFalse( $is_same( array( 'scopes' => array( 'read' ) ) + $claims, $claims ), 'Fewer scopes.' );
		$this->assertFalse( $is_same( $claims, array( 'scopes' => array( 'read' ) ) + $claims ), 'More scopes.' );
		$this->assertFalse( $is_same( array( 'connection' => null ) + $claims, array( 'connection' => null ) + $claims ), 'No connection.' );
	}

	/**
	 * @dataProvider data_damaged
	 */
	public function test_a_damaged_limit_is_never_all_rights( $limit ) {
		$this->connect( array( 'read', 'write' ) );
		$run     = wp_start_run( 'test/token' );
		$context = json_decode( WP_Run_Store::get( $run->id )['context'], true );
		if ( 'missing' === $limit ) {
			unset( $context['origin']['limits']['access-token'] );
		} else {
			$context['origin']['limits']['access-token'] = is_callable( $limit ) ? $limit( $context['origin']['limits']['access-token'] ) : $limit;
		}
		WP_Run_Store::set_context( $run->id, wp_json_encode( $context ) );
		$this->work_later( $run );
		$this->assertSame( 'failed', $run->state );
		$this->assertSame( array(), $this->slices );
	}

	public function data_damaged(): array {
		return array(
			'missing'       => array( 'missing' ),
			'null'          => array( null ),
			'false'         => array( false ),
			'empty'         => array( array() ),
			'another word'  => array( 'None' ),
			'another user'  => array( static fn( $claims ) => array( 'user_id' => 1 ) + $claims ),
			'no connection' => array( static fn( $claims ) => array( 'connection' => null ) + $claims ),
			'another one'   => array( static fn( $claims ) => array( 'connection' => 999999 ) + $claims ),
		);
	}
}
