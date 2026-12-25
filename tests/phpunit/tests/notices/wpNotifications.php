<?php
/**
 * Tests for the notifications that wait for a user.
 *
 * @package WordPress
 * @group notices
 *
 * @covers ::wp_get_notifications
 * @covers ::wp_get_notification_counts
 * @covers ::wp_postpone_notification
 * @covers ::wp_register_notification_kind
 * @covers WP_REST_Notifications_Controller
 */
class Tests_Notices_WpNotifications extends WP_UnitTestCase {

	private static $users = array();
	private static $post;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		foreach ( array( 'administrator', 'editor', 'author', 'subscriber' ) as $role ) {
			self::$users[ $role ] = $factory->user->create(
				array(
					'role'         => $role,
					'display_name' => "The $role",
				)
			);
		}
		if ( is_multisite() ) {
			grant_super_admin( self::$users['administrator'] );
		}
		self::$post = $factory->post->create( array( 'post_title' => 'Tide &amp; tables' ) );
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		wp_cache_delete( 'site', 'notices' );
		delete_site_transient( 'update_plugins' );
		delete_site_transient( 'update_themes' );
		$this->be_role( 'administrator' );
	}

	public function tear_down() {
		unset( $GLOBALS['wp_notification_kinds']['test/order'] );
		parent::tear_down();
	}

	private function be_role( $role ) {
		wp_set_current_user( self::$users[ $role ] );
	}

	private function create_comment( $args = array() ) {
		return self::factory()->comment->create(
			$args + array(
				'comment_post_ID'    => self::$post,
				'comment_approved'   => '0',
				'comment_author'     => 'Sam Ito',
				'comment_author_url' => '',
				'comment_content'    => 'Nice',
			)
		);
	}

	private function request( $method, $path, $params = array() ) {
		$request = new WP_REST_Request( $method, $path );
		foreach ( $params as $name => $value ) {
			$request->set_param( $name, $value );
		}
		return rest_do_request( $request );
	}

	/** Runs the requests of an action, like the browser. */
	private function run_action( $action, $field = array() ) {
		foreach ( $action['requests'] ?? array( $action ) as $index => $request ) {
			$response = $this->request( 'POST', $request['path'], $request['data'] + ( $index ? array() : $field ) );
			$this->assertFalse( $response->is_error(), wp_json_encode( $response->get_data() ) );
		}
	}

	private function get_ids( $args = array() ) {
		return array_column( wp_get_notifications( $args ), 'id' );
	}

	public function test_a_comment_waits_until_it_is_approved() {
		$id   = $this->create_comment(
			array(
				'comment_content'      => "<p>Look</p>here <a href='https://www.example.net/x'>now</a>",
				'comment_author_email' => 'sam@example.net',
			)
		);
		$item = wp_get_notifications()[0];

		$this->assertSame( "core/comment/$id", $item['id'] );
		$this->assertSame( 'Sam Ito on “Tide & tables”', $item['title'] );
		$this->assertSame( "Look\nhere now", $item['text'] );
		$this->assertSame( 'The first comment of this person · links to example.net', $item['line'] );
		$this->assertSame( array( 'core/comment' => 1 ), wp_get_notification_counts() );

		$this->run_action( $item['actions'][0] );
		$this->assertSame( 'approved', wp_get_comment_status( $id ) );
		$this->assertSame( array(), wp_get_notifications() );
		$this->assertSame( array(), wp_get_notification_counts() );

		$this->run_action( $item['actions'][0]['undo'] );
		$this->assertSame( array( "core/comment/$id" ), $this->get_ids() );
	}

	public function test_a_comment_says_whether_the_person_is_known() {
		foreach ( array( '1', '1', 'spam', '0' ) as $status ) {
			$this->create_comment(
				array(
					'comment_approved'     => $status,
					'comment_author_email' => 'Sam@example.net',
				)
			);
		}
		$this->assertSame( '2 approved comments before', wp_get_notifications()[0]['line'] );
	}

	public function test_a_long_name_does_not_hide_the_end_of_the_sentence() {
		$name = 'What we learned from moving the whole workshop to the harbour';
		$this->create_comment( array( 'comment_post_ID' => self::factory()->post->create( array( 'post_title' => $name ) ) ) );
		$item = wp_get_notifications()[0];
		$this->assertSame( 'Sam Ito on “What we learned from moving the…”', $item['title'] );
		$this->assertSame( "Sam Ito on “{$name}”", $item['longTitle'] );
	}

	public function test_an_answer_also_approves_the_comment() {
		$id    = $this->create_comment();
		$reply = wp_get_notifications()[0]['actions'][1];

		$this->run_action( $reply, array( $reply['field']['name'] => 'Thank you' ) );
		$this->assertSame( 'approved', wp_get_comment_status( $id ) );
		$answers = get_comments( array( 'parent' => $id ) );
		$this->assertCount( 1, $answers );
		$this->assertSame( 'Thank you', $answers[0]->comment_content );
	}

	public function test_a_comment_can_be_spam_and_come_back() {
		$id   = $this->create_comment();
		$spam = wp_get_notifications()[0]['actions'][2];

		$this->run_action( $spam );
		$this->assertSame( 'spam', wp_get_comment_status( $id ) );
		$this->run_action( $spam['undo'] );
		$this->assertSame( 'unapproved', wp_get_comment_status( $id ) );
	}

	/**
	 * Notes of the editor are comments, too.
	 */
	public function test_a_note_does_not_wait_for_approval() {
		$this->create_comment( array( 'comment_type' => 'note' ) );
		$this->assertSame( array(), wp_get_notifications() );
		$this->assertSame( array(), wp_get_notification_counts() );
	}

	public function test_a_review_can_be_published_and_taken_back() {
		$id   = self::factory()->post->create(
			array(
				'post_status'  => 'pending',
				'post_author'  => self::$users['author'],
				'post_title'   => 'Harbour',
				'post_content' => '<!-- wp:paragraph --><p>It rained.</p><!-- /wp:paragraph -->',
			)
		);
		$item = wp_get_notifications()[0];

		$this->assertSame( 'The author wants to publish “Harbour”', $item['title'] );
		$this->assertSame( 'The first post of this person', $item['line'] );
		$this->assertSame( 'It rained.', $item['text'] );
		$this->run_action( $item['actions'][1] );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( array(), wp_get_notification_counts() );
		$this->run_action( $item['actions'][1]['undo'] );
		$this->assertSame( array( 'core/review' => 1 ), wp_get_notification_counts() );
	}

	public function test_only_someone_who_can_finish_it_has_it() {
		$this->create_comment();
		self::factory()->post->create( array( 'post_status' => 'pending' ) );
		$this->set_updates( array( 'akismet/akismet.php' ) );

		$expected = array(
			'administrator' => array( 'core/update', 'core/comment', 'core/review' ),
			'editor'        => array( 'core/comment', 'core/review' ),
			'author'        => array(),
			'subscriber'    => array(),
		);
		foreach ( $expected as $role => $kinds ) {
			$this->be_role( $role );
			$this->assertSameSets( $kinds, array_keys( wp_get_notification_counts() ), $role );
			$this->assertSameSets( $kinds, array_column( wp_get_notifications(), 'kind' ), $role );
		}
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->request( 'GET', '/wp/v2/notifications' )->get_status() );
	}

	public function test_every_kind_has_an_icon() {
		foreach ( wp_get_notification_kinds() as $name => $kind ) {
			$this->assertStringContainsString( '<svg', wp_get_icon( $kind['icon'] ), $name );
		}
	}

	private function set_updates( $files ) {
		set_site_transient(
			'update_plugins',
			(object) array(
				'response' => array_combine(
					$files,
					array_map(
						static fn( $file ) => (object) array(
							'slug'        => dirname( $file ),
							'plugin'      => $file,
							'new_version' => '99.0',
							'package'     => 'https://example.org/plugin.zip',
						),
						$files
					)
				),
			)
		);
	}

	public function test_all_updates_of_plugins_are_one() {
		add_filter( 'filesystem_method', static fn() => 'direct' );
		$this->set_updates( array( 'a/a.php', 'b/b.php', 'c/c.php' ) );
		update_site_option( 'auto_update_plugins', array( 'c/c.php' ) );

		$this->assertSame( array( 'core/update' => 1 ), wp_get_notification_counts() );
		$response = $this->request( 'GET', '/wp/v2/notifications' )->get_data();
		$item     = $response['items'][0];
		$this->assertSame( '2 plugins have an update', $item['title'] );
		$this->assertSame( 'Update 2 plugins?', $item['actions'][0]['question'] );
		$this->assertSame( array( 'a/a.php', 'b/b.php' ), array_column( array_column( $item['actions'][0]['requests'], 'data' ), 'plugin' ) );
		$this->assertSame( 1, wp_verify_nonce( $item['actions'][0]['requests'][0]['data']['_ajax_nonce'], 'updates' ) );

		// Nobody can type the credentials there.
		add_filter( 'filesystem_method', static fn() => 'ftpext', 20 );
		$this->assertSame( array( 'Choose' ), array_column( wp_get_notifications()[0]['actions'], 'label' ) );
	}

	public function test_critical_problems_of_site_health_are_one() {
		$this->assertSame( array(), wp_get_notification_counts() );
		set_transient(
			'health-check-site-status-result',
			wp_json_encode(
				array(
					'good'        => 3,
					'recommended' => 1,
					'critical'    => 2,
				)
			)
		);
		$this->assertSame( array( 'core/site-health' => 1 ), wp_get_notification_counts() );
		$this->assertSame( 'Site Health found 2 critical problems', wp_get_notifications()[0]['title'] );
	}

	public function test_a_request_for_personal_data_waits_when_it_is_confirmed() {
		$id = wp_create_user_request( 'lena@example.org', 'export_personal_data' );
		$this->assertSame( array(), wp_get_notification_counts() );

		_wp_privacy_account_request_confirmed( $id );
		$this->assertSame( array( 'core/privacy-request' => 1 ), wp_get_notification_counts() );
		$item = wp_get_notifications()[0];
		$this->assertSame( 'lena@example.org asks for their personal data', $item['title'] );
		$this->assertSame( 'wp-privacy-export-personal-data', $item['actions'][0]['requests'][0]['ajax'] );

		_wp_privacy_completed_request( $id );
		$this->assertSame( array(), wp_get_notification_counts() );
	}

	public function test_to_erase_data_is_only_on_its_screen() {
		$id = wp_create_user_request( 'lena@example.org', 'remove_personal_data' );
		_wp_privacy_account_request_confirmed( $id );
		$actions = wp_get_notifications()[0]['actions'];
		$this->assertCount( 1, $actions );
		$this->assertStringContainsString( 'erase-personal-data.php', $actions[0]['url'] );
	}

	public function test_a_missed_post_can_be_published() {
		$id = self::factory()->post->create(
			array(
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS ),
				'post_title'  => 'Winter',
			)
		);
		wp_clear_scheduled_hook( 'publish_future_post', array( $id ) );
		wp_schedule_single_event( time() - HOUR_IN_SECONDS, 'publish_future_post', array( $id ) );
		set_transient( 'wp_late_posts', time() - HOUR_IN_SECONDS, DAY_IN_SECONDS );
		_wp_notice_missed_posts();

		$this->create_comment();
		$items = wp_get_notifications();
		$this->assertSame( array( 'core/missed-schedule', 'core/comment' ), array_column( $items, 'kind' ) );
		$this->assertTrue( $items[0]['isBroken'] );
		$this->assertSame( get_post_timestamp( $id ), $items[0]['date'], 'It has the time when it was planned.' );
		$this->assertSame(
			array(
				'number'   => 2,
				'isBroken' => true,
			),
			wp_get_notification_summary()
		);
		$this->assertSame( array( 'core/comment' ), array_column( wp_get_notifications( array( 'kinds' => array( 'core/comment' ) ) ), 'kind' ) );
		$this->run_action( $items[0]['actions'][0] );
		$this->assertSame( array( 'core/comment' ), array_column( wp_get_notifications(), 'kind' ) );
	}

	public function test_a_failed_update_can_be_tried_again() {
		_wp_notice_automatic_updates(
			array(
				'plugin' => array(
					(object) array(
						'name'   => 'My Shop',
						'result' => new WP_Error( 'no_package', 'The download was not complete.' ),
						'item'   => (object) array(
							'plugin' => 'shop/shop.php',
							'slug'   => 'shop',
						),
					),
				),
			)
		);
		$item = $this->request( 'GET', '/wp/v2/notifications' )->get_data()['items'][0];
		$this->assertSame( 'core/failed-update', $item['kind'] );
		$this->assertSame( 'The download was not complete.', $item['text'] );
		$request = $item['actions'][0]['requests'][0];
		$this->assertSame( 'update-plugin', $request['ajax'] );
		$this->assertSame( 'shop/shop.php', $request['data']['plugin'] );
		// The option has no nonce.
		$this->assertArrayNotHasKey( '_ajax_nonce', wp_get_notices()['core/update-failed/plugin/shop']['actions'][0]['requests'][0]['data'] );
	}

	public function test_the_newest_is_first_and_the_next_ones_follow() {
		$dates = array( 5, 3, 3, 3, 1 );
		$ids   = array();
		foreach ( $dates as $day ) {
			$ids[] = 'core/comment/' . $this->create_comment( array( 'comment_date_gmt' => "2026-01-0$day 10:00:00" ) );
		}
		$expected = array( $ids[0], $ids[3], $ids[2], $ids[1], $ids[4] );
		$this->assertSame( $expected, $this->get_ids() );

		$first = $this->get_ids( array( 'number' => 2 ) );
		$this->assertSame( array( $ids[0], $ids[3] ), $first );
		$rest = $this->get_ids(
			array(
				'before'  => strtotime( '2026-01-03 10:00:00 UTC' ),
				'exclude' => array( $ids[3] ),
			)
		);
		$this->assertSame( array( $ids[2], $ids[1], $ids[4] ), $rest );
	}

	public function test_the_pages_have_each_one_once() {
		wp_create_notice(
			'error',
			'It broke',
			array(
				'id'   => 'core/broken',
				'kind' => 'core/failed-update',
			)
		);
		wp_create_notice(
			'error',
			'It broke, too',
			array(
				'id'   => 'core/broken-too',
				'kind' => 'core/failed-update',
			)
		);
		$this->set_updates( array( 'a/a.php' ) );
		foreach ( array( 5, 3, 3, 3, 3, 3, 1 ) as $day ) {
			$this->create_comment( array( 'comment_date_gmt' => "2026-01-0$day 10:00:00" ) );
		}
		$all = $this->get_ids();
		$this->assertCount( 10, $all );

		foreach ( array( 1, 2, 3, 4 ) as $size ) {
			$ids  = array();
			$next = array();
			while ( null !== $next ) {
				$data = $this->request( 'GET', '/wp/v2/notifications', $next + array( 'per_page' => $size ) )->get_data();
				$next = $data['next'];
				$ids  = array_merge( $ids, array_column( $data['items'], 'id' ) );
				$this->assertLessThanOrEqual( 10, count( $ids ) );
			}
			$this->assertSame( $all, $ids, "Pages of $size" );
		}
	}

	public function test_one_can_come_back_tomorrow() {
		$first  = 'core/comment/' . $this->create_comment();
		$second = 'core/comment/' . $this->create_comment();
		$data   = $this->request( 'POST', '/wp/v2/notifications/later', array( 'id' => $first ) )->get_data();

		$this->assertSame( '09:00', wp_date( 'H:i', $data['time'] ) );
		$this->assertSame( array( $second ), $this->get_ids() );
		$this->assertSame( 1, $this->request( 'GET', '/wp/v2/notifications' )->get_data()['later'] );
		$this->assertSame( array( 'core/comment' => 1 ), wp_get_notification_counts() );
		$this->assertSame( array( $first ), $this->get_ids( array( 'include' => array( $first ) ) ) );
		// Others still have it.
		$this->be_role( 'editor' );
		$this->assertSame( array( 'core/comment' => 2 ), wp_get_notification_counts() );

		// Someone else was faster.
		$this->be_role( 'administrator' );
		wp_set_comment_status( explode( '/', $first )[2], 'approve' );
		$this->assertSame( array( 'core/comment' => 1 ), wp_get_notification_counts() );
		$this->assertSame( array(), $this->get_ids( array( 'include' => array( $first ) ) ) );
		$this->assertSame( 0, $this->request( 'GET', '/wp/v2/notifications' )->get_data()['later'], 'Nobody waits for it anymore.' );

		$this->request(
			'POST',
			'/wp/v2/notifications/later',
			array(
				'id'      => $first,
				'isLater' => false,
			)
		);
		$this->assertSame( array(), wp_get_postponed_notifications() );

		$this->request( 'POST', '/wp/v2/notifications/later', array( 'id' => $second ) );
		$this->assertSame( array(), $this->get_ids() );
		$this->request( 'POST', '/wp/v2/notifications/later', array( 'isLater' => false ) );
		$this->assertSame( array( $second ), $this->get_ids(), 'All of them come back.' );
	}

	public function test_a_plugin_adds_a_kind_with_callbacks_or_notices() {
		wp_register_notification_kind( 'test/order', array( 'label' => 'Order' ) );
		wp_create_notice(
			'info',
			'Ana ordered for €10',
			array(
				'id'         => 'test/order-1',
				'kind'       => 'test/order',
				'person'     => 'Ana',
				'capability' => 'edit_posts',
			)
		);
		// Without a kind, it is only a message.
		wp_create_notice( 'info', 'Rate us', array( 'id' => 'test/rate' ) );

		$items = wp_get_notifications();
		$this->assertSame( array( 'test/order-1' ), array_column( $items, 'id' ) );
		$this->assertSame( 'Ana', $items[0]['person'] );
		$this->assertSame( array( 'test/order' => 1 ), wp_get_notification_counts() );
		$this->be_role( 'subscriber' );
		$this->assertSame( array(), wp_get_notifications() );
	}

	public function test_a_callback_can_return_all_that_it_has() {
		wp_register_notification_kind(
			'test/order',
			array(
				'label'          => 'Order',
				'items_callback' => static fn() => array(
					1 => array( 'title' => 'One' ),
					2 => array( 'title' => 'Two' ),
				),
			)
		);
		$this->assertCount( 2, wp_get_notifications() );
		$this->assertSame( array( 'test/order/2' ), $this->get_ids( array( 'include' => array( 'test/order/2' ) ) ) );
		wp_postpone_notification( 'test/order/2' );
		$this->assertSame( array( 'test/order/1' ), $this->get_ids() );
	}

	/**
	 * Otherwise, the administrator of a site could give the one of the network a button that does something.
	 */
	public function test_nobody_adds_a_request_with_the_rest_api() {
		$this->request(
			'POST',
			'/wp/v2/notices/test/order-1',
			array(
				'content' => 'Click here',
				'kind'    => 'core/failed-update',
				'actions' => array(
					array(
						'label'    => 'OK',
						'url'      => 'https://example.org/',
						'requests' => array( array( 'path' => '/wp/v2/users' ) ),
					),
				),
			)
		);
		$this->assertSame(
			array(
				array(
					'label' => 'OK',
					'url'   => 'https://example.org/',
				),
			),
			wp_get_notifications()[0]['actions']
		);
	}

	public function test_the_numbers_need_few_queries() {
		$this->create_comment();
		wp_count_comments();
		// The first time reads the notices, and the user.
		wp_get_notification_counts();
		$before = get_num_queries();
		wp_get_notification_counts();
		// One for the reviews, and one for the requests about personal data. The comments for this user are in the cache.
		$this->assertLessThanOrEqual( 2, get_num_queries() - $before );
	}
}
