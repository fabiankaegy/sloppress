<?php
/**
 * Tests for the notices that stay until they are solved.
 *
 * @package WordPress
 * @group notices
 *
 * @covers ::wp_create_notice
 * @covers ::wp_remove_notice
 * @covers ::wp_get_notices
 */
class Tests_Notices_WpCreateNotice extends WP_UnitTestCase {

	private static $admin;
	private static $author;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin  = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$author = $factory->user->create( array( 'role' => 'author' ) );
		if ( is_multisite() ) {
			grant_super_admin( self::$admin );
		}
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		wp_cache_delete( 'site', 'notices' );
		wp_set_current_user( self::$admin );
	}

	private function create( $id = 'my-plugin/key', $options = array(), $status = 'warning', $content = 'The shop needs a key' ) {
		return wp_create_notice( $status, $content, array( 'id' => $id ) + $options );
	}

	private function get_loaded_options() {
		wp_cache_delete( 'alloptions', 'options' );
		return wp_load_alloptions();
	}

	public function test_creates_updates_and_removes_a_notice() {
		$this->assertTrue( $this->create() );
		$this->assertFalse( $this->create(), 'The same again changes nothing.' );
		$this->assertTrue( $this->create( content: 'Another text' ) );
		$this->assertSame( array( 'my-plugin/key' ), array_keys( wp_get_notices() ) );
		$this->assertSame( 'Another text', wp_get_notices()['my-plugin/key']['content'] );
		$this->assertTrue( wp_remove_notice( 'my-plugin/key' ) );
		$this->assertFalse( wp_remove_notice( 'my-plugin/key' ) );
		$this->assertSame( array(), wp_get_notices() );
	}

	public function test_only_an_error_can_not_be_closed() {
		$this->create( 'my-plugin/a' );
		$this->create( 'my-plugin/b', status: 'error' );
		$this->assertTrue( wp_get_notices()['my-plugin/a']['isDismissible'] );
		$this->assertFalse( wp_get_notices()['my-plugin/b']['isDismissible'] );
	}

	/** @expectedIncorrectUsage wp_create_notice */
	public function test_an_id_needs_a_prefix() {
		$this->assertFalse( $this->create( 'key' ) );
	}

	public function test_only_keeps_text_and_safe_addresses() {
		$this->create(
			options: array(
				'details' => 'One <script>alert( 1 )</script><b>two</b>',
				'actions' => array(
					array(
						'label' => '<i>Go</i>',
						'url'   => 'javascript:alert( 1 )',
					),
				),
			)
		);
		$notice = wp_get_notices()['my-plugin/key'];
		$this->assertSame( 'One two', $notice['details'] );
		$this->assertSame( 'Go', $notice['actions'][0]['label'] );
		$this->assertSame( '', $notice['actions'][0]['url'] );
	}

	public function test_a_capability_or_a_user_decides_who_sees_it() {
		$post = self::factory()->post->create( array( 'post_author' => self::$author ) );
		$this->create( 'my-plugin/options' );
		$this->create( 'my-plugin/post', array( 'capability' => array( 'edit_post', $post ) ) );
		$this->create( 'my-plugin/admin', array( 'user' => self::$admin ) );
		$this->create( 'my-plugin/author', array( 'user' => self::$author ) );

		$this->assertSameSets( array( 'my-plugin/options', 'my-plugin/post', 'my-plugin/admin' ), array_keys( wp_get_notices() ) );
		wp_set_current_user( self::$author );
		$this->assertSameSets( array( 'my-plugin/post', 'my-plugin/author' ), array_keys( wp_get_notices() ) );
		$this->assertTrue( wp_remove_notice( 'my-plugin/author', self::$author ) );
		$this->assertSame( array( 'my-plugin/post' ), array_keys( wp_get_notices() ) );
	}

	public function test_visitors_do_not_load_notices() {
		$this->create();
		$this->assertArrayNotHasKey( 'wp_notice_my-plugin/key', $this->get_loaded_options() );
	}

	public function test_ignores_other_options_with_such_a_name() {
		update_option( 'wp_notice_text', 'yes', false );
		update_option(
			'wp_notice_array',
			array(
				'id'         => 'a/b',
				'date'       => 1,
				'actions'    => array(),
				'capability' => 'read',
			),
			false
		);
		$this->assertSame( array(), wp_get_notices() );
	}

	public function test_a_problem_that_comes_back_is_new() {
		$get_key = function () {
			$notifications = new WP_Admin_Notifications();
			get_echo( array( $notifications, 'print_problem' ) );
			preg_match( '/<li [^>]*data-key="(\w+)"/', get_echo( array( $notifications, 'print_tray' ) ), $match );
			return $match[1];
		};
		$this->create();
		$key = $get_key();
		$this->assertSame( $key, $get_key() );
		wp_remove_notice( 'my-plugin/key' );
		$this->create();
		update_option( 'wp_notice_my-plugin/key', array( 'date' => time() + 5 ) + get_option( 'wp_notice_my-plugin/key' ) );
		wp_cache_delete( 'site', 'notices' );
		$this->assertNotSame( $key, $get_key() );
	}

	public function test_a_hundred_notices_need_one_query() {
		for ( $i = 1; $i <= 100; $i++ ) {
			$this->create( "my-plugin/$i" );
		}
		wp_cache_delete( 'site', 'notices' );
		get_user_meta( self::$admin );
		$queries = get_num_queries();
		$this->assertCount( 100, wp_get_notices() );
		$this->assertSame( 1, get_num_queries() - $queries );
		wp_get_notices();
		$this->assertSame( 1, get_num_queries() - $queries, 'After that, it is in the cache.' );
	}

	public function test_the_oldest_one_makes_room() {
		for ( $i = 1; $i <= 100; $i++ ) {
			$this->create( "my-plugin/$i", status: 1 === $i ? 'error' : 'info' );
		}
		foreach ( array( 1, 7 ) as $i ) {
			update_option( "wp_notice_my-plugin/$i", array( 'date' => 10 + $i ) + get_option( "wp_notice_my-plugin/$i" ) );
		}
		wp_cache_delete( 'site', 'notices' );
		$this->create( 'my-plugin/101' );
		$notices = wp_get_notices();
		$this->assertCount( 100, $notices );
		$this->assertArrayNotHasKey( 'my-plugin/7', $notices );
		$this->assertArrayHasKey( 'my-plugin/1', $notices, 'It is older, but nobody has solved it.' );
	}

	public function test_is_in_the_tray_until_it_is_solved() {
		$this->create(
			status: 'error',
			options: array(
				'actions' => array(
					array(
						'label' => 'Add the key',
						'url'   => 'https://example.org/key',
					),
				),
			)
		);
		$show                = static function () {
			$notifications = new WP_Admin_Notifications();
			$page          = get_echo( array( $notifications, 'print_problem' ) );
			return array( $page, get_echo( array( $notifications, 'print_tray' ) ) );
		};
		list( $page, $tray ) = $show();
		$this->assertStringContainsString( 'The shop needs a key', $page );
		$this->assertStringContainsString( '<a class="button" href="https://example.org/key">Add the key</a>', $tray );
		wp_remove_notice( 'my-plugin/key' );
		list( $page, $tray ) = $show();
		$this->assertSame( '', $page );
		$this->assertStringNotContainsString( 'The shop needs a key', $tray );
	}

	private function update_plugin( $result ) {
		$item = (object) array( 'plugin' => 'shop/shop.php' );
		do_action(
			'automatic_updates_complete',
			array(
				'plugin' => array(
					(object) array(
						'item'   => $item,
						'name'   => 'Shop',
						'result' => $result,
					),
				),
			)
		);
	}

	public function test_an_automatic_update_that_failed() {
		$this->update_plugin( new WP_Error( 'download_failed', 'The download failed.' ) );
		$notice = wp_get_notices()['core/update-failed/plugin/shop'];
		$this->assertSame( 'The automatic update of Shop failed', $notice['content'] );
		$this->assertSame( 'The download failed.', $notice['details'] );
		$this->update_plugin( true );
		$this->assertSame( array(), wp_get_notices() );
	}

	public function test_an_update_by_hand_solves_it() {
		$this->update_plugin( null );
		$this->assertCount( 1, wp_get_notices() );
		$extra = array(
			'action'  => 'update',
			'type'    => 'plugin',
			'plugins' => array( 'shop/shop.php' ),
		);
		_wp_notice_updated( (object) array( 'result' => new WP_Error() ), $extra );
		$this->assertCount( 1, wp_get_notices() );
		_wp_notice_updated( (object) array( 'result' => array( 'destination' => 'shop' ) ), $extra );
		$this->assertSame( array(), wp_get_notices() );
	}

	public function test_an_update_of_translations_solves_nothing() {
		$this->update_plugin( null );
		$translation = array(
			'language' => 'de_DE',
			'type'     => 'plugin',
			'slug'     => 'shop',
			'version'  => '1.0',
		);
		_wp_notice_updated(
			(object) array( 'result' => true ),
			array(
				'action'       => 'update',
				'type'         => 'translation',
				'bulk'         => true,
				'translations' => array( $translation ),
			)
		);
		$this->assertCount( 1, wp_get_notices() );
	}

	public function test_a_scheduled_post_that_was_not_published() {
		$post = self::factory()->post->create(
			array(
				'post_title'  => 'Launch',
				'post_author' => self::$author,
				'post_status' => 'future',
				'post_date'   => '2099-01-01 10:00:00',
			)
		);
		wp_clear_scheduled_hook( 'publish_future_post', array( $post ) );
		wp_schedule_single_event( time() - HOUR_IN_SECONDS, 'publish_future_post', array( $post ) );

		_wp_notice_missed_posts();
		$this->assertSame( array(), wp_get_notices(), 'The task can run right after this request.' );
		set_transient( 'wp_late_posts', time() - HOUR_IN_SECONDS );
		_wp_notice_missed_posts();
		wp_set_current_user( self::$author );
		$this->assertSame( '“Launch” was not published', wp_get_notices()[ "core/missed-schedule/$post" ]['content'] );

		wp_publish_post( $post );
		$this->assertSame( array(), wp_get_notices() );
	}

	private function request( $method, $params = array(), $id = 'my-plugin/key' ) {
		$request = new WP_REST_Request( $method, '/wp/v2/notices' . ( 'GET' === $method ? '' : "/$id" ) );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $params ) );
		return rest_get_server()->dispatch( $request );
	}

	public function test_rest_api() {
		$response = $this->request(
			'PUT',
			array(
				'id'         => 'my-plugin/key',
				'status'     => 'error',
				'content'    => 'No key',
				'capability' => 'edit_posts',
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'No key', $response->get_data()['content'] );

		wp_set_current_user( self::$author );
		$this->assertSame( array( 'my-plugin/key' ), wp_list_pluck( $this->request( 'GET' )->get_data(), 'id' ) );
		$this->assertSame( 403, $this->request( 'PUT', array( 'content' => 'For everyone' ) )->get_status() );
		$this->assertSame( 403, $this->request( 'DELETE' )->get_status() );

		$response = $this->request(
			'PUT',
			array(
				'content'  => 'For me',
				'personal' => true,
			),
			'my-plugin/me'
		);
		$this->assertTrue( $response->get_data()['personal'] );
		$this->assertCount( 2, $this->request( 'GET' )->get_data() );
		$this->assertTrue( $this->request( 'DELETE', array( 'personal' => true ), 'my-plugin/me' )->get_data()['deleted'] );

		wp_set_current_user( self::$admin );
		$this->assertTrue( $this->request( 'DELETE' )->get_data()['deleted'] );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->request( 'GET' )->get_status() );
	}
}
