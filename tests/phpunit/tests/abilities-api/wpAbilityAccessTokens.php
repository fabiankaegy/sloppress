<?php

declare( strict_types=1 );

require_once ABSPATH . 'wp-admin/includes/admin.php';

/**
 * Tests the limits of abilities for apps with an access token.
 *
 * @covers ::wp_get_ability_callers
 * @covers ::_wp_is_ability_caller_connected
 * @covers ::wp_admin_app_get_connected_apps
 *
 * @group abilities-api
 * @group oauth
 */
class Tests_Abilities_API_WpAbilityAccessTokens extends WP_UnitTestCase {

	/**
	 * What another authorization server says about the token `one`.
	 *
	 * @var array
	 */
	private $claims;

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
		unset( $GLOBALS['wp_protected_resources'] );
		add_action( 'wp_protected_resources_init', static fn() => wp_register_protected_resource( '/', array( 'title' => 'Everything' ) ) );
		add_filter( 'wp_protected_resource_authorization_servers', static fn() => array( 'https://login.example.com' ) );
		add_filter( 'wp_verify_access_token', fn( $claims, $token ) => 'one' === $token ? $this->claims : $claims, 10, 2 );
		update_option( 'connected_apps_enabled', 1 );
		$this->claims = array(
			'issuer'      => 'https://login.example.com',
			'user_id'     => self::factory()->user->create( array( 'role' => 'administrator' ) ),
			'resource'    => rest_url(),
			'scopes'      => array( 'read', 'write', 'manage' ),
			'client'      => 'abc',
			'client_name' => 'Desktop app',
			'connection'  => 7,
		);
	}

	public function tear_down(): void {
		WP_Access_Token_Guard::reset();
		unset( $GLOBALS['wp_protected_resources'] );
		parent::tear_down();
	}

	private function log_in(): void {
		$this->assertTrue( WP_Access_Token_Guard::authenticate( array( 'AUTHORIZATION' => 'Bearer one' ) ) );
	}

	private function get_access(): array {
		$ability = new WP_Ability(
			'test/act',
			array(
				'label'               => 'Act',
				'description'         => 'Act.',
				'category'            => 'test',
				'execute_callback'    => '__return_true',
				'permission_callback' => '__return_true',
				'access'              => array( 'effects' => array( 'change' ) ),
				'needs_person'        => false,
			)
		);
		$access  = wp_get_ability_access( $ability );
		return array( $access['access'], $access['level'] );
	}

	public function test_the_app_of_a_token_has_its_limits(): void {
		$this->log_in();
		$this->assertSame( 'Desktop app', wp_get_ability_callers()[0]['name'] );
		$this->assertSame( array( 'allow', '' ), $this->get_access() );
		wp_update_ability_access_settings( 'apps', 'abc', array( 'groups' => array( 'plugins' => 'read' ) ) );
		$this->assertSame( array( 'off', 'app' ), $this->get_access() );
	}

	public function test_a_token_that_does_not_say_which_app_it_is(): void {
		unset( $this->claims['client'], $this->claims['client_name'], $this->claims['connection'] );
		$this->log_in();
		$this->assertSame( array( 'allow', '' ), $this->get_access() );
		wp_update_ability_access_settings( 'apps', '*', array( 'groups' => array( 'plugins' => 'read' ) ) );
		$this->assertSame( array( 'off', 'app' ), $this->get_access() );
	}

	/**
	 * Without the scope to manage the site, the current user has no roles for the code that runs.
	 */
	public function test_the_limits_of_the_role_count_with_every_scope(): void {
		foreach ( array( array( 'read', 'write' ), array( 'read', 'write', 'manage' ) ) as $scopes ) {
			$this->claims['scopes'] = $scopes;
			$this->log_in();
			$this->assertSame( array( 'allow', '' ), $this->get_access() );
			wp_update_ability_access_settings( 'roles', 'administrator', array( 'groups' => array( 'plugins' => 'read' ) ) );
			$this->assertSame( array( 'off', 'role' ), $this->get_access(), implode( ' ', $scopes ) );
			wp_update_ability_access_settings( 'roles', 'administrator', array( 'groups' => array( 'plugins' => null ) ) );
			WP_Access_Token_Guard::reset();
		}
	}

	public function test_the_scopes_count_too(): void {
		$this->claims['scopes'] = array( 'read' );
		$this->log_in();
		$this->assertSame( array( 'off', 'app' ), $this->get_access() );
	}

	public function test_work_that_goes_on_ends_with_the_connection(): void {
		$this->log_in();
		$callers = json_decode( wp_json_encode( wp_get_ability_callers() ), true );
		WP_Access_Token_Guard::reset();
		wp_set_current_user( $this->claims['user_id'] );
		$get = fn() => wp_run_as_ability_caller( $callers, fn() => $this->get_access() );

		$this->assertSame( array( 'off', 'app' ), $get(), 'Nothing knows the connection.' );
		$now = $this->claims;
		add_filter(
			'wp_verify_access_token_connection',
			static function () use ( &$now ) {
				return $now;
			}
		);
		$this->assertSame( array( 'allow', '' ), $get() );
		$now['connection'] = 8;
		$this->assertSame( array( 'off', 'app' ), $get(), 'It is another connection.' );
		$now = new WP_Error( 'ended' );
		$this->assertSame( array( 'off', 'app' ), $get() );

		foreach ( array(
			'user_id'  => self::factory()->user->create( array( 'role' => 'administrator' ) ),
			'resource' => rest_url( 'other' ),
			'issuer'   => 'https://another.example.com',
		) as $name => $value ) {
			$now = array( $name => $value ) + $this->claims;
			$this->assertSame( array( 'off', 'app' ), $get(), $name );
		}
		$now = $this->claims;
		$this->assertSame( array( 'allow', '' ), $get() );
		$this->assertSame( $this->claims['user_id'], get_current_user_id(), 'The check does not change the user.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( array( 'off', 'app' ), $get(), 'It runs for somebody else.' );
		wp_set_current_user( $this->claims['user_id'] );

		add_filter( 'wp_can_use_access_tokens', '__return_false' );
		$this->assertSame( array( 'off', 'app' ), $get(), 'Somebody has blocked the user.' );
	}

	public function test_an_app_of_two_people_is_one_entry(): void {
		$verifier = str_repeat( 'a', 43 );
		foreach ( array( 'Ana', 'Ben' ) as $name ) {
			$code = WP_Connected_Apps::create_code(
				self::factory()->user->create( array( 'display_name' => $name ) ),
				array(
					'client'       => array(
						'id'   => 'https://app.example.com/app.json',
						'name' => 'Desktop app',
						'host' => 'app.example.com',
					),
					'redirect_uri' => 'https://app.example.com/',
					'challenge'    => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ),
					'resource'     => rest_url(),
					'scopes'       => array( 'read' ),
				)
			);
			$this->assertIsArray( WP_Connected_Apps::exchange_code( $code, 'https://app.example.com/app.json', 'https://app.example.com/', $verifier, '' ) );
		}
		$apps = wp_admin_app_get_connected_apps();
		$this->assertSame( array( hash( 'sha256', 'https://app.example.com/app.json' ) ), array_keys( $apps ) );
		$app = reset( $apps );
		$this->assertSame( 'Desktop app', $app['name'] );
		$this->assertEqualSets( array( 'Ana', 'Ben' ), $app['people'] );
	}

	/**
	 * Work of an app that continues with the token of an app, in both orders. Nothing in it can get rid of a limit.
	 */
	public function test_a_token_and_a_caller_inside_of_each_other(): void {
		wp_set_current_user( $this->claims['user_id'] );
		add_filter( 'wp_verify_access_token_connection', static fn( $now, $claims ) => $claims, 10, 2 );
		$limited = array( 'type' => 'ai' );
		$token   = $this->claims;
		// The token changes later.
		$in_token = static function ( callable $callback ) use ( &$token ) {
			return wp_run_with_access_token( $token, $callback );
		};
		$orders   = array(
			'the caller around the token' => fn() => wp_run_as_ability_caller( $limited, fn() => $in_token( fn() => $this->get_access() ) ),
			'the token around the caller' => fn() => $in_token( fn() => wp_run_as_ability_caller( $limited, fn() => $this->get_access() ) ),
		);
		$set      = static fn( string $app, ?string $choice ) => wp_update_ability_access_settings( 'apps', $app, array( 'groups' => array( 'plugins' => $choice ) ) );
		foreach ( $orders as $name => $run ) {
			$this->assertSame( array( 'allow', '' ), $run(), $name );
			foreach ( array( 'site-ai', 'abc' ) as $app ) {
				$set( $app, 'read' );
				$this->assertSame( array( 'off', 'app' ), $run(), "$name: the limit of $app" );
				$set( $app, null );
			}
			$token['scopes'] = array( 'read' );
			$this->assertSame( array( 'off', 'app' ), $run(), "$name: the scopes" );
			$token = $this->claims;
			$this->assertSame( array(), wp_get_ability_callers(), $name );
			$this->assertNull( wp_get_current_access_token(), $name );
		}
	}

	/**
	 * An AI feature that an app uses goes on with the token of another one. The scopes are the ones of that token, but the
	 * limits of the first app stay.
	 */
	public function test_the_app_around_a_caller_stays_with_another_token(): void {
		wp_set_current_user( $this->claims['user_id'] );
		add_filter( 'wp_verify_access_token_connection', static fn( $now, $claims ) => $claims, 10, 2 );
		$outer = array(
			'client'     => 'outer',
			'connection' => 8,
		) + $this->claims;
		$run   = fn() => wp_run_with_access_token(
			$outer,
			fn() => wp_run_as_ability_caller( array( 'type' => 'ai' ), fn() => wp_run_with_access_token( $this->claims, fn() => $this->get_access() ) )
		);
		$this->assertSame( array( 'allow', '' ), $run() );
		wp_update_ability_access_settings( 'apps', 'outer', array( 'groups' => array( 'plugins' => 'read' ) ) );
		$this->assertSame( array( 'off', 'app' ), $run() );
		$this->assertNull( wp_get_current_access_token() );
	}
}
