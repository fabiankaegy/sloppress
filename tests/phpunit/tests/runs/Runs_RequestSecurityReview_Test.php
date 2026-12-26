<?php

/**
 * Tests from the security review of the page about a request. Each one asserts the safe behavior.
 *
 * @group runs
 *
 * @covers WP_Run_Record
 * @covers ::wp_get_request
 */
class Runs_RequestSecurityReview_Test extends WP_UnitTestCase {

	private static int $owner;

	/**
	 * What the run does.
	 *
	 * @var callable
	 */
	private $work;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		self::$owner = $factory->user->create(
			array(
				'role'         => 'administrator',
				'display_name' => 'Elena',
			)
		);
	}

	public function set_up() {
		parent::set_up();
		$this->login( self::$owner );
		$this->register();
	}

	public function tear_down() {
		wp_unregister_run_type( 'test/request' );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		parent::tear_down();
	}

	private function register( bool $is_request = true ): void {
		wp_register_run_type(
			'test/request',
			array(
				'label'               => 'Test',
				'is_request'          => $is_request,
				'permission_callback' => '__return_true',
				'callback'            => fn( WP_Run $run ) => ( $this->work )( $run ),
			)
		);
	}

	private function login( int $user_id ): void {
		wp_set_current_user( $user_id );
		$token                       = WP_Session_Tokens::get_instance( $user_id )->create( time() + HOUR_IN_SECONDS );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $user_id, time() + HOUR_IN_SECONDS, 'logged_in', $token );
	}

	private function start( callable $work ): WP_Run {
		$this->work = $work;
		return wp_work_on_run( wp_start_run( 'test/request', array( 'secret' => 'input' ), array( 'title' => 'Fix the opening hours' ) ) );
	}

	/**
	 * Changes a post like an ability does.
	 */
	private static function change( int $id, string $action = 'update' ): void {
		if ( 'trash' === $action ) {
			wp_trash_post( $id );
		} else {
			wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => 'New ' . wp_rand(),
				)
			);
		}
		WP_Abilities_Content_Blocks::report_change( $action, get_post( $id ) );
	}

	/**
	 * Moves the end of all runs into the past, and cleans up as WP-Cron does.
	 */
	private static function wait_a_week( int $seconds = 8 * DAY_IN_SECONDS ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET expires = CASE expires WHEN 0 THEN 0 ELSE expires - %d END, state_since = state_since - %d', $wpdb->runs, $seconds, $seconds ) );
		_wp_delete_old_runs();
	}

	private function request_of( array $posts ): WP_Run {
		return $this->start(
			static function ( WP_Run $run ) use ( $posts ) {
				foreach ( $posts as $post ) {
					$run->step( "change-$post", static fn() => self::change( $post ) );
				}
				return array( 'text' => 'A private answer.' );
			}
		);
	}

	private function both( WP_Run $run, callable $check ): void {
		$check( 'long' );
		wp_set_current_user( self::$owner );
		self::wait_a_week();
		$this->assertTrue( wp_get_request( $run->id )['is_short'] );
		$check( 'short' );
	}

	/** Titles of what they can not edit, the text and the title of the request stay hidden, before and after a week. */
	public function test_others_get_nothing_private() {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$own    = self::factory()->post->create(
			array(
				'post_author' => $author,
				'post_title'  => 'Their own',
			)
		);
		$hidden = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_title'  => 'Layoffs in May',
				'post_author' => self::$owner,
			)
		);
		$run    = $this->request_of( array( $own, $hidden ) );
		$this->both(
			$run,
			function ( $when ) use ( $run, $author ) {
				wp_set_current_user( $author );
				$json = wp_json_encode( wp_get_request( $run->id ) );
				$this->assertStringContainsString( 'Their own', $json, $when );
				foreach ( array( 'Layoffs', 'opening hours', 'private answer', 'secret' ) as $word ) {
					$this->assertStringNotContainsString( $word, $json, "$when: $word" );
				}
				$this->assertNull( wp_get_request( $run->id )['undo'] );
				foreach ( array( self::factory()->user->create( array( 'role' => 'subscriber' ) ), self::factory()->user->create( array( 'role' => 'contributor' ) ), 0 ) as $other ) {
					wp_set_current_user( $other );
					$this->assertNull( wp_get_request( $run->id ), $when );
				}
			}
		);
	}

	/** Only the owner can take it back, answer or read the run itself. */
	public function test_others_can_not_do_anything() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$post = self::factory()->post->create( array( 'post_content' => 'Old' ) );
		$run  = $this->request_of( array( $post ) );
		$new  = get_post( $post )->post_content;
		$this->login( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		is_multisite() && grant_super_admin( get_current_user_id() );
		$this->assertFalse( wp_get_request( $run->id )['is_mine'] );
		$this->assertWPError( wp_admin_app_undo_request( $run->id ) );
		$this->assertNull( wp_get_run( $run->id ) );
		$this->assertSame( $new, get_post( $post )->post_content );
		foreach ( array( null, array( $run->id ), '', "$run->id'", 5 ) as $id ) {
			$this->assertNull( wp_admin_app_get_request( $id ) );
		}
	}

	/** An app of the same person does not get the request of the person, and the other way around it works. */
	public function test_an_app_does_not_see_the_requests_of_the_person() {
		$post = self::factory()->post->create();
		$run  = $this->request_of( array( $post ) );
		update_option( 'connected_apps_enabled', 1 );
		update_option( 'home', 'https://example.org' );
		$this->set_permalink_structure( '/%postname%/' );
		unset( $GLOBALS['wp_protected_resources'] );
		remove_all_filters( 'wp_protected_resource_authorization_servers' );
		add_filter( 'wp_protected_resource_authorization_servers', '_wp_add_oauth_server' );
		add_action( 'wp_protected_resources_init', static fn() => wp_register_protected_resource( '/wp/v2/users/me', array( 'title' => 'Test' ) ) );
		$url    = wp_get_protected_resource_url( '/wp/v2/users/me' );
		$args   = array(
			'client'       => array(
				'id'   => 'https://app.example/client.json',
				'name' => 'App',
				'host' => 'app.example',
			),
			'redirect_uri' => 'https://app.example/callback',
			'challenge'    => 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
			'resource'     => $url,
			'scopes'       => array( 'read', 'write' ),
		);
		$code   = WP_Connected_Apps::create_code( self::$owner, $args );
		$tokens = WP_Connected_Apps::exchange_code( $code, $args['client']['id'], $args['redirect_uri'], 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk', $url );
		$this->assertIsArray( $tokens, is_wp_error( $tokens ) ? $tokens->get_error_message() : '' );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		WP_Access_Token_Guard::reset();
		wp_set_current_user( 0 );
		$this->assertTrue( WP_Access_Token_Guard::authenticate( array( 'AUTHORIZATION' => 'Bearer ' . $tokens['access_token'] ) ) );
		$this->assertNotNull( wp_get_current_access_token() );
		$seen = array( get_current_user_id(), wp_get_request( $run->id ), WP_Run_Store::find_requests( self::$owner ), _wp_count_request_notifications( array() ) );
		WP_Access_Token_Guard::reset();
		$this->assertSame( array( self::$owner, null, array(), 0 ), $seen );
	}

	/** Somebody who loses the rights to the post does not see the request anymore. */
	public function test_the_rights_are_the_ones_of_now() {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$run    = $this->request_of( array( self::factory()->post->create() ) );
		wp_set_current_user( $editor );
		$this->assertNotNull( wp_get_request( $run->id ) );
		get_userdata( $editor )->set_role( 'subscriber' );
		wp_set_current_user( 0 );
		wp_set_current_user( $editor );
		$this->assertNull( wp_get_request( $run->id ) );
	}

	/** Q1: a revision that a person made does not get the link, when the request changed something else about the post. */
	public function test_q1_the_revision_of_a_person_is_not_from_the_request() {
		$post = self::factory()->post->create( array( 'post_content' => 'First' ) );
		wp_update_post(
			array(
				'ID'           => $post,
				'post_content' => 'Written by a person',
			)
		);
		$revision = array_key_first( wp_get_post_revisions( $post ) );
		$this->start(
			static function ( WP_Run $run ) use ( $post ) {
				$run->step(
					'terms',
					static function () use ( $post ) {
						wp_set_object_terms( $post, 'news', 'post_tag' );
						WP_Abilities_Content_Blocks::report_change( 'update', get_post( $post ) );
					}
				);
			}
		);
		$this->assertSame( '', get_metadata( 'post', $revision, WP_Run_Record::REVISION_META, true ) );
	}

	/** Q2: what stays for good is in the export of a person, also what they had asked for. */
	public function test_q2_the_export_has_what_is_left() {
		$run = $this->request_of( array( self::factory()->post->create() ) );
		self::wait_a_week();
		$this->assertSame( 'Fix the opening hours', wp_get_request( $run->id )['title'] );
		$this->assertStringContainsString( 'Fix the opening hours', wp_json_encode( _wp_export_runs( get_userdata( self::$owner )->user_email ) ) );
	}

	/** Nothing of the input, the answer or the log is left after a week. */
	public function test_the_short_record_has_no_content() {
		global $wpdb;
		$run = $this->request_of( array( self::factory()->post->create() ) );
		self::wait_a_week();
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %s', $wpdb->runs, $run->id ), ARRAY_A );
		$text = wp_json_encode( $row ) . wp_json_encode( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE run_id = %s', $wpdb->run_events, $run->id ), ARRAY_A ) );
		$this->assertStringNotContainsString( 'private answer', $text );
		$this->assertStringNotContainsString( 'secret', $text );
		_wp_erase_runs( get_userdata( self::$owner )->user_email );
		$this->assertNull( wp_get_request( $run->id ) );
	}
}
