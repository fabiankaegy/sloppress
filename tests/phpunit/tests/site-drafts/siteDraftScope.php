<?php
/**
 * Tests which requests show a site draft, and what they can write.
 *
 * @package WordPress
 *
 * @covers WP_Site_Draft_Preview
 * @covers WP_Site_Draft_Sandbox
 *
 * @group site-drafts
 */
class Tests_SiteDrafts_SiteDraftScope extends WP_UnitTestCase {

	private array $server;

	public function set_up() {
		parent::set_up();
		$this->server = $_SERVER;
	}

	public function tear_down() {
		$_SERVER = $this->server;
		$_GET    = array();
		parent::tear_down();
	}

	/**
	 * @dataProvider data_requests
	 */
	public function test_only_pages_and_routes_for_content_show_a_site_draft( bool $expected, string $method, string $uri ) {
		$_SERVER['REQUEST_URI'] = $uri;
		$_SERVER['SCRIPT_NAME'] = str_starts_with( $uri, '/wp-login.php' ) ? '/wp-login.php' : '/index.php';
		parse_str( (string) wp_parse_url( $uri, PHP_URL_QUERY ), $_GET );
		$is_covered = new ReflectionMethod( WP_Site_Draft_Preview::class, 'is_covered' );
		$this->assertSame( $expected, $is_covered->invoke( null, 'GET' !== $method, WP_Site_Draft::get_rest_bases() ) );
	}

	public static function data_requests(): array {
		return array(
			'a page'                    => array( true, 'GET', '/hours/' ),
			'a form on a page'          => array( false, 'POST', '/hours/' ),
			'the login'                 => array( false, 'GET', '/wp-login.php' ),
			'reading a page'            => array( true, 'GET', '/wp-json/wp/v2/pages/5' ),
			'saving a page'             => array( true, 'POST', '/wp-json/wp/v2/pages/5' ),
			'without pretty permalinks' => array( true, 'POST', '/index.php?rest_route=/wp/v2/template-parts/a//header' ),
			'a menu'                    => array( true, 'PUT', '/blog/wp-json/wp/v2/navigation/5?_locale=user' ),
			'settings'                  => array( false, 'POST', '/wp-json/wp/v2/settings' ),
			'an upload'                 => array( false, 'POST', '/wp-json/wp/v2/media' ),
			'a user'                    => array( false, 'PUT', '/wp-json/wp/v2/users/me' ),
			'several at once'           => array( false, 'POST', '/wp-json/batch/v1' ),
			'reading from a plugin'     => array( false, 'GET', '/wp-json/shop/v1/orders' ),
			'saving in a plugin'        => array( false, 'POST', '/wp-json/shop/v1/orders' ),
			'publishing'                => array( false, 'POST', '/wp-json/wp/v2/site-drafts/5/publish' ),
		);
	}

	public function test_only_types_of_the_block_editor_are_supported() {
		register_post_type(
			'event',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor' ),
			)
		);
		register_post_type(
			'ware',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor' ),
			)
		);
		// The plugin of this type has its own screen, and its data in its own tables.
		add_filter( 'use_block_editor_for_post_type', static fn( $is_used, $type ) => $is_used && 'ware' !== $type, 10, 2 );
		$bases = WP_Site_Draft::get_rest_bases();
		$this->assertContains( 'event', $bases );
		$this->assertNotContains( 'ware', $bases );
		$this->assertNotContains( 'media', $bases );
	}

	/**
	 * @dataProvider data_queries
	 */
	public function test_leaves_out_queries_that_would_save_everything( bool $runs, string $query ) {
		$this->assertSame( $runs ? $query : 'DO 0', WP_Site_Draft_Sandbox::filter( $query ) );
	}

	public static function data_queries(): array {
		return array(
			array( true, 'SELECT 1' ),
			array( true, "INSERT INTO plugin_index VALUES (1, 'COMMIT')" ),
			array( true, 'SAVEPOINT a' ),
			array( true, 'ROLLBACK TO SAVEPOINT a' ),
			array( true, 'SET SESSION sql_mode = ""' ),
			array( true, 'CREATE TEMPORARY TABLE a (id int)' ),
			array( false, 'COMMIT' ),
			array( false, 'commit work' ),
			array( false, "/* a plugin */\n-- comment\nCOMMIT" ),
			array( false, 'ROLLBACK' ),
			array( false, 'START TRANSACTION' ),
			array( false, 'BEGIN' ),
			array( false, 'SET autocommit = 1' ),
			array( false, 'CREATE TABLE IF NOT EXISTS a (id int)' ),
			array( false, 'ALTER TABLE a ADD b int' ),
			array( false, 'DROP TABLE a' ),
			array( false, 'TRUNCATE a' ),
			array( false, 'LOCK TABLES a WRITE' ),
		);
	}

	public function test_a_closed_site_draft_refuses_to_save_on_the_live_site() {
		$requested = new ReflectionProperty( WP_Site_Draft_Preview::class, 'requested' );
		$requested->setValue( null, 99 );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$ask  = static fn( string $method, string $route ) => WP_Site_Draft_Preview::refuse_live_write( null, array(), new WP_REST_Request( $method, $route ) );

		$this->assertSame( 'site_draft_not_open', $ask( 'PUT', "/wp/v2/pages/$page" )->get_error_code() );
		$this->assertNull( $ask( 'GET', "/wp/v2/pages/$page" ) );
		$this->assertNull( $ask( 'POST', '/wp/v2/media' ) );
		$requested->setValue( null, 0 );
	}
}
