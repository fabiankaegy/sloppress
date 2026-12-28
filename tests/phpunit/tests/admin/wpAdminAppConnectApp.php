<?php
/**
 * Tests how the admin app says to connect an app. See `src/wp-admin/includes/admin-app-connect-app.php`.
 *
 * @package WordPress
 * @subpackage UnitTests
 *
 * @group admin
 * @group oauth
 */
class Tests_Admin_WpAdminAppConnectApp extends WP_UnitTestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		unset( $GLOBALS['wp_protected_resources'] );
		update_option( 'connected_apps_enabled', 1 );
		update_option( 'home', 'https://coffee.example.org' );
		update_option( 'siteurl', 'https://coffee.example.org' );
		update_option( 'blogname', 'Harbour &amp; Café' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
	}

	public function tear_down() {
		unset( $GLOBALS['wp_protected_resources'] );
		parent::tear_down();
	}

	private function get_apps() {
		return array_column( wp_admin_app_get_connect_app_guide()['apps'], null, 'id' );
	}

	public function test_the_steps_have_the_address_and_a_short_name() {
		$this->set_permalink_structure( '/%postname%/' );
		$apps = $this->get_apps();
		$url  = 'https://coffee.example.org/wp-json/wp/v2/mcp';
		$this->assertSame( array( 'claude', 'claude-code', 'chatgpt', 'codex', 'grok-build', 'vscode', 'other' ), array_keys( $apps ) );
		$this->assertSame( "claude mcp add --transport http --scope user harbour-cafe \"$url\"; claude mcp login harbour-cafe", $apps['claude-code']['steps'][0]['code'] );
		$this->assertSame( "codex mcp add harbour-cafe --url \"$url\"", $apps['codex']['steps'][0]['code'] );

		$get = static function ( $link ) {
			parse_str( wp_parse_url( $link, PHP_URL_QUERY ), $args );
			return $args;
		};
		$this->assertSame(
			array(
				'modal'         => 'add-custom-connector',
				'connectorName' => 'Harbour & Café',
				'connectorUrl'  => $url,
			),
			$get( $apps['claude']['steps'][0]['link']['url'] )
		);
		$this->assertSame( array( 'url' => $url ), json_decode( base64_decode( $get( $apps['grok-build']['steps'][0]['link']['url'] )['config'] ), true ) );
		$this->assertSame( $url, json_decode( rawurldecode( explode( '?', $apps['vscode']['steps'][0]['link']['url'], 2 )[1] ), true )['url'] );
		foreach ( $apps as $app ) {
			$this->assertLessThanOrEqual( 3, count( $app['steps'] ), $app['id'] );
			$this->assertSame( '', $app['problem'], $app['id'] );
		}
	}

	public function test_an_address_with_plain_permalinks_is_quoted() {
		$this->set_permalink_structure( '' );
		$this->assertMatchesRegularExpression( '#"https://coffee\.example\.org/(index\.php)?\?rest_route=/wp/v2/mcp"#', $this->get_apps()['codex']['steps'][0]['code'] );
	}

	public function test_a_long_name_ends_after_a_word() {
		update_option( 'blogname', 'The Association of Friends of the Historic Harbour' );
		$this->assertStringContainsString( 'mcp add the-association-of-friends-of --url', $this->get_apps()['codex']['steps'][0]['code'] );
		update_option( 'blogname', str_repeat( 'a', 50 ) );
		$this->assertStringContainsString( 'mcp add ' . str_repeat( 'a', 32 ) . ' --url', $this->get_apps()['codex']['steps'][0]['code'] );
	}

	/**
	 * @dataProvider data_unsafe_addresses
	 *
	 * @param string $home The address of the site.
	 */
	public function test_an_address_that_a_shell_could_run_is_in_no_command( $home ) {
		$this->set_permalink_structure( '/%postname%/' );
		add_filter( 'pre_option_home', static fn() => $home );
		$apps = $this->get_apps();
		$this->assertArrayNotHasKey( 'claude-code', $apps );
		$this->assertArrayNotHasKey( 'codex', $apps );
		$this->assertArrayHasKey( 'other', $apps );
	}

	public static function data_unsafe_addresses() {
		return array(
			array( 'https://coffee.example.org/$(touch$IFS$9here)' ),
			array( 'https://coffee.example.org/`id`' ),
			array( 'https://coffee.example.org/a;id' ),
			array( "https://coffee.example.org/a'b" ),
			array( 'https://coffee.example.org/a"b' ),
			array( "https://coffee.example.org/a\nid" ),
		);
	}

	public function test_a_name_without_latin_letters_has_another_one() {
		update_option( 'blogname', '港のコーヒー' );
		$this->assertStringContainsString( 'codex mcp add my-site --url', $this->get_apps()['codex']['steps'][0]['code'] );
	}

	/**
	 * @dataProvider data_addresses
	 *
	 * @param string $url     The address.
	 * @param string $problem Why an app on the internet can not get there.
	 */
	public function test_says_what_can_not_reach_the_site( $url, $problem ) {
		$this->assertSame( $problem, _wp_admin_app_get_reach_problem( $url ) );
	}

	public static function data_addresses() {
		return array(
			array( 'https://example.org/wp-json/', '' ),
			array( 'https://example.org:443/wp-json/', '' ),
			array( 'https://example.org:8443/wp-json/', 'port' ),
			array( 'http://example.org/wp-json/', 'insecure' ),
			array( 'https://8.8.8.8/', '' ),
			array( 'http://localhost:9596/', 'local' ),
			array( 'https://localhost/', 'local' ),
			array( 'https://coffee.test/', 'local' ),
			array( 'https://Coffee.LOCAL/', 'local' ),
			array( 'https://192.168.1.4/', 'local' ),
			array( 'https://127.0.0.1/', 'local' ),
			array( 'https://[::1]/', 'local' ),
		);
	}

	public function test_starts_with_an_app_that_can_reach_the_site() {
		$this->assertSame( 'claude', wp_admin_app_get_connect_app_guide()['current'] );
		update_option( 'home', 'https://coffee.test' );
		update_option( 'siteurl', 'https://coffee.test' );
		$guide = wp_admin_app_get_connect_app_guide();
		$this->assertSame( 'claude-code', $guide['current'] );
		$this->assertSame( array( 'claude', 'chatgpt' ), array_column( wp_list_filter( $guide['apps'], array( 'problem' => 'local' ) ), 'id' ) );
	}

	public function test_nothing_to_connect_with() {
		add_filter( 'wp_is_mcp_enabled', '__return_false' );
		$this->assertSame( array(), wp_admin_app_get_connect_app_guide()['apps'] );

		// A plugin has something else for apps.
		unset( $GLOBALS['wp_protected_resources'] );
		add_action( 'wp_protected_resources_init', static fn() => wp_register_protected_resource( '/tea/v1/app', array( 'title' => 'Orders of tea' ) ) );
		$apps = $this->get_apps();
		$this->assertSame( array( 'other' ), array_keys( $apps ) );
		$this->assertStringContainsString( '/tea/v1/app', $apps['other']['steps'][0]['code'] );
	}

	public function test_without_a_login_only_a_password_works() {
		add_filter( 'wp_protected_resource_authorization_servers', '__return_empty_array', 99 );
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		$apps = $this->get_apps();
		$this->assertSame( array( 'other' ), array_keys( $apps ) );
		$this->assertStringContainsString( 'application-passwords-section', $apps['other']['steps'][1]['link']['url'] );
	}

	public function test_a_plugin_changes_the_apps() {
		add_filter(
			'wp_connect_app_presets',
			static function ( $apps, $url, $name ) {
				return array(
					array(
						'id'       => 'tea',
						'name'     => 'Tea',
						'is_cloud' => true,
						'steps'    => array( array( 'text' => "$name $url" ) ),
					),
				);
			},
			10,
			3
		);
		update_option( 'home', 'https://coffee.test' );
		update_option( 'siteurl', 'https://coffee.test' );
		$guide = wp_admin_app_get_connect_app_guide();
		$this->assertSame( array( 'tea' ), array_column( $guide['apps'], 'id' ) );
		$this->assertSame( 'local', $guide['apps'][0]['problem'] );
		$this->assertSame( 'tea', $guide['current'] );
	}

	public function test_the_command_palette_finds_the_names() {
		$words = wp_admin_app_get_words_of_apps();
		$this->assertStringContainsString( 'Grok Build, Cursor', $words );
		update_option( 'connected_apps_enabled', 0 );
		$this->assertSame( '', wp_admin_app_get_words_of_apps() );
	}

	public function test_finds_only_a_new_connection_of_the_same_person() {
		$connect = static function ( $user_id ) {
			$url  = wp_get_protected_resource_url( '/wp/v2/mcp' );
			$args = array(
				'client'       => array(
					'id'   => 'https://app.example/client.json',
					'name' => 'App',
					'host' => 'app.example',
				),
				'redirect_uri' => 'https://app.example/callback',
				'challenge'    => 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
				'resource'     => $url,
				'scopes'       => array( 'read' ),
			);
			$code = WP_Connected_Apps::create_code( $user_id, $args );
			WP_Connected_Apps::exchange_code( $code, $args['client']['id'], $args['redirect_uri'], 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk', $url );
		};
		$last_id = wp_admin_app_get_connect_app_guide()['lastId'];
		$connect( self::factory()->user->create() );
		$this->assertNull( wp_admin_app_find_new_connection( $last_id ) );
		$connect( get_current_user_id() );
		$found = wp_admin_app_find_new_connection( $last_id );
		$this->assertSame( 'App', $found['name'] );
		$this->assertSame( array( wp_get_access_token_scopes()['read']['label'] ), $found['allowed'] );
		$this->assertNull( wp_admin_app_find_new_connection( $found['id'] ) );
	}
}
