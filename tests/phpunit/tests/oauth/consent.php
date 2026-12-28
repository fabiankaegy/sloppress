<?php
/**
 * Tests the question if an app can use an account.
 *
 * @package WordPress
 * @subpackage OAuth
 *
 * @group oauth
 */
class Tests_OAuth_Consent extends WP_UnitTestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . WPINC . '/login-page.php';
		require_once ABSPATH . WPINC . '/oauth-consent.php';
	}

	public function set_up() {
		global $wp_current_filter;
		parent::set_up();
		foreach ( array(
			'wp_abilities_api_categories_init' => 'wp_register_core_ability_categories',
			'wp_abilities_api_init'            => 'wp_register_core_abilities',
		) as $action => $register ) {
			$wp_current_filter[] = $action;
			$register();
			array_pop( $wp_current_filter );
		}
	}

	public function tear_down() {
		foreach ( wp_get_abilities() as $ability ) {
			wp_unregister_ability( $ability->get_name() );
		}
		foreach ( wp_get_ability_categories() as $category ) {
			wp_unregister_ability_category( $category->get_slug() );
		}
		parent::tear_down();
	}

	private function get_request( $args = array() ) {
		return $args + array(
			'client'       => array(
				'id'   => 'https://app.example/client.json',
				'name' => 'Test app',
				'host' => 'app.example',
			),
			'redirect_uri' => 'https://app.example/back',
			'resource'     => array(
				'route' => '/wp/v2/mcp',
				'title' => 'The tools',
			),
			'scopes'       => array( 'read', 'write', 'manage' ),
		);
	}

	private function get_page( $args = array() ) {
		$user = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user->ID );
		// It asks WordPress.org for the languages.
		add_filter( 'login_display_language_dropdown', '__return_false' );
		return get_echo( 'wp_print_oauth_consent_form', array( $this->get_request( $args ), array(), $user, 'https://example.org/' ) );
	}

	/**
	 * @covers ::wp_get_oauth_consent_scope_text
	 */
	public function test_the_lines_come_from_the_limits_of_the_site() {
		$user = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$get  = function ( $scope ) use ( &$user ) {
			return wp_get_oauth_consent_scope_text( $scope, $this->get_request(), $user );
		};

		$all  = 'Create, change, publish and delete what you can edit on this site, such as posts and media.';
		$save = static function ( $choice, $abilities = array() ) {
			// What is not in a change stays.
			delete_option( 'ability_access' );
			$groups = array_fill_keys( array_keys( wp_get_ability_groups() ), $choice );
			wp_update_ability_access_settings( 'everyone', '', compact( 'groups', 'abilities' ) );
		};

		// Only the app asks these questions, so they are no reason to say less.
		$this->assertSame( $all, $get( 'write' ) );
		$save( 'ask' );
		$this->assertSame( $all, $get( 'write' ) );
		$save( 'all' );
		$this->assertSame( $all, $get( 'write' ) );

		$save( 'read' );
		$this->assertSame( "$all At the moment, the limits of this site allow no changes.", $get( 'write' ) );
		$this->assertStringContainsString( 'can take over the site', $get( 'manage' ), 'The limit can change, and the connection stays.' );

		$save( 'read', array( 'core/content-update' => 'allow' ) );
		$this->assertSame( "$all At the moment, the limits of this site only allow: Edit drafts, Change what visitors see.", $get( 'write' ) );

		// Without any limit, nobody blames one.
		delete_option( 'ability_access' );
		$user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$this->assertSame( $all, $get( 'write' ) );
	}

	/**
	 * The limits are only for abilities. An app with the REST API does the same without any of them.
	 *
	 * @covers ::wp_get_oauth_consent_scope_text
	 */
	public function test_other_resources_have_no_limits() {
		wp_update_ability_access_settings( 'everyone', '', array( 'groups' => array( 'content' => 'read' ) ) );
		$resource = array(
			'route' => '/',
			'title' => 'REST API',
		);
		$this->assertStringContainsString( 'the limits of this site', $this->get_page() );
		$this->assertStringNotContainsString( 'the limits of this site', $this->get_page( compact( 'resource' ) ) );
	}

	/**
	 * @covers ::wp_print_oauth_consent_form
	 */
	public function test_where_the_app_is_from_and_where_the_answer_goes() {
		$page = $this->get_page();
		$this->assertStringContainsString( 'From <strong>app.example</strong>, which you go back to', $page );
		$this->assertStringNotContainsString( 'Sends you back to', $page );

		$page = $this->get_page( array( 'redirect_uri' => 'https://other.example/back' ) );
		$this->assertStringContainsString( 'From app.example', $page );
		$this->assertMatchesRegularExpression( '#Sends you back to</dt>\s*<dd><strong>other.example</strong>#', $page );

		$client = array(
			'id'   => 'x',
			'name' => '<b>Claude</b>',
			'host' => '',
		);
		$page   = $this->get_page( array( 'client' => $client ) );
		$this->assertStringContainsString( 'chosen this name itself', $page );
		$this->assertStringContainsString( '<strong>app.example</strong>', $page );
		$this->assertStringNotContainsString( '<b>Claude', $page );
		$this->assertStringNotContainsString( 'Did you start this yourself?', $page );

		$page = $this->get_page(
			array(
				'client'       => $client,
				'redirect_uri' => 'http://127.0.0.1:1234/back',
			)
		);
		$this->assertStringContainsString( 'An app on this device', $page );
		$this->assertStringContainsString( 'Did you start this yourself?', $page );
	}

	/**
	 * @covers ::wp_get_oauth_consent_initials
	 */
	public function test_initials() {
		$this->assertSame( array( 'TA', 'CL', 'ÄÖ', '' ), array_map( 'wp_get_oauth_consent_initials', array( 'Test app of us', 'Claude', 'äpfel öl', '<>' ) ) );
	}
}
