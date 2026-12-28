<?php
/**
 * Tests the connected apps in the screen Connections, and their row in the profile.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group oauth
 */
class Tests_Admin_wpAdminAppConnectedApps extends WP_UnitTestCase {

	/**
	 * @var int[]
	 */
	private $users;

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		update_option( 'home', 'https://example.org' );
		update_option( 'connected_apps_enabled', 1 );
		$this->set_permalink_structure( '/%postname%/' );
		unset( $GLOBALS['wp_protected_resources'] );
		$this->users = array(
			'admin'      => self::factory()->user->create( array( 'role' => 'administrator' ) ),
			'editor'     => self::factory()->user->create( array( 'role' => 'editor' ) ),
			'subscriber' => self::factory()->user->create( array( 'role' => 'subscriber' ) ),
		);
		foreach ( $this->users as $name => $user_id ) {
			$this->connect( $user_id, "App of $name" );
		}
		wp_admin_app_register_connected_apps_functions();
	}

	public function tear_down() {
		unset( $_GET['open'], $_GET['app'], $_GET['who'], $GLOBALS['wp_protected_resources'] );
		parent::tear_down();
	}

	private function connect( $user_id, $name ) {
		$verifier = str_repeat( 'a', 43 );
		$code     = WP_Connected_Apps::create_code(
			$user_id,
			array(
				'client'       => array(
					'id'   => $name,
					'name' => $name,
					'host' => '',
				),
				'redirect_uri' => 'https://app.example.com/',
				'challenge'    => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ),
				'resource'     => 'https://example.org/wp-json/',
				'scopes'       => array( 'read' ),
			)
		);
		$this->assertIsArray( WP_Connected_Apps::exchange_code( $code, $name, 'https://app.example.com/', $verifier, '' ) );
	}

	private function get_names() {
		return wp_list_pluck( wp_admin_app_get_connections_screen()['apps']['connections'], 'name' );
	}

	/**
	 * @covers ::wp_admin_app_get_apps_of_connections
	 */
	public function test_people_see_their_own_apps_and_administrators_all() {
		wp_set_current_user( $this->users['editor'] );
		$this->assertSame( array( 'App of editor' ), $this->get_names() );
		$screen = wp_admin_app_get_connections_screen();
		$this->assertFalse( $screen['canManage'] );
		$this->assertNull( $screen['limits'] );
		$this->assertNull( $screen['services'] );
		$this->assertSame( array(), (array) $screen['apps']['profiles'] );

		wp_set_current_user( $this->users['admin'] );
		$this->assertCount( 3, $this->get_names() );
	}

	/**
	 * @covers ::wp_admin_app_get_apps_of_connections
	 */
	public function test_screen_says_that_a_name_is_not_checked() {
		wp_set_current_user( $this->users['editor'] );
		$connection = wp_admin_app_get_apps_of_connections()['connections'][0];
		$this->assertSame( 'app.example.com, name not checked', $connection['origin'] );
		// The abilities of WordPress are not there in the tests.
		$this->assertSame( array( array(), array(), array() ), array( $connection['allowed'], $connection['asks'], $connection['limits'] ) );
	}

	/**
	 * @covers ::wp_admin_app_end_connections
	 */
	public function test_people_can_only_end_their_own_connections() {
		$ids = wp_list_pluck( WP_Connected_Apps::get_connections(), 'id' );

		wp_set_current_user( $this->users['subscriber'] );
		$this->assertWPError( wp_admin_app_call_function( 'connected-apps/end', array( $ids ) ), 'The apps still work, so nothing may say that they are gone.' );
		$this->assertSame( array( $this->users['editor'], $this->users['admin'] ), wp_list_pluck( WP_Connected_Apps::get_connections(), 'user_id' ) );

		wp_set_current_user( $this->users['admin'] );
		$this->assertTrue( wp_admin_app_call_function( 'connected-apps/end', array( $ids ) ) );
		$this->assertSame( array(), WP_Connected_Apps::get_connections() );
		$this->assertTrue( wp_admin_app_call_function( 'connected-apps/end', array( $ids ) ), 'Someone else was faster.' );
	}

	/**
	 * @covers ::wp_admin_app_call_function
	 * @covers ::_wp_admin_app_has_refused_write
	 */
	public function test_an_app_does_not_look_stopped_when_the_database_refuses_it() {
		global $wpdb;

		wp_admin_app_register_connector_functions();
		wp_set_current_user( $this->users['admin'] );
		$ids      = wp_list_pluck( WP_Connected_Apps::get_connections(), 'id' );
		$refuse   = static fn( $query ) => preg_match( '/^\s*(DELETE|UPDATE)/', $query ) ? "$query SOMETHING WRONG" : $query;
		add_filter( 'query', $refuse );
		$suppress = $wpdb->suppress_errors();
		$ended    = wp_admin_app_call_function( 'connected-apps/end', array( $ids ) );
		$stopped  = wp_admin_app_call_function( 'connectors/turn-on-apps', array( false ) );
		$wpdb->suppress_errors( $suppress );
		remove_filter( 'query', $refuse );

		$this->assertWPError( $ended );
		$this->assertWPError( $stopped );
		$this->assertSame( 'not_saved', $stopped->get_error_code() );
		$this->assertCount( count( $ids ), WP_Connected_Apps::get_connections() );
	}

	/**
	 * @covers ::_wp_admin_app_has_refused_write
	 */
	public function test_the_table_of_a_plugin_does_not_count() {
		global $wpdb;

		$suppress = $wpdb->suppress_errors();
		$errors   = count( $GLOBALS['EZSQL_ERROR'] ?? array() );
		$wpdb->query( "INSERT INTO {$wpdb->prefix}plugin_log ( text ) VALUES ( '{$wpdb->options}' )" );
		$this->assertCount( $errors + 1, $GLOBALS['EZSQL_ERROR'] );
		$this->assertFalse( _wp_admin_app_has_refused_write( $errors ) );
		$wpdb->query( "UPDATE {$wpdb->options} SET missing = 1" );
		$this->assertTrue( _wp_admin_app_has_refused_write( $errors ) );
		$wpdb->suppress_errors( $suppress );
	}

	/**
	 * @covers ::wp_admin_app_register_connected_apps_functions
	 */
	public function test_only_administrators_can_turn_it_off() {
		wp_set_current_user( $this->users['editor'] );
		$this->assertWPError( wp_admin_app_call_function( 'connected-apps/stop', array() ) );
		$this->assertTrue( wp_is_oauth_server_enabled() );

		wp_set_current_user( $this->users['admin'] );
		wp_admin_app_call_function( 'connected-apps/stop', array() );
		$this->assertFalse( wp_is_oauth_server_enabled() );
	}

	/**
	 * Turning it on brings the connections from before back, so an administrator sees them first.
	 *
	 * @covers ::wp_admin_app_get_apps_of_connections
	 */
	public function test_stopped_connections_are_in_the_screen() {
		update_option( 'connected_apps_enabled', 0 );
		wp_set_current_user( $this->users['admin'] );
		$apps = wp_admin_app_get_apps_of_connections();
		$this->assertFalse( $apps['isOn'] );
		$this->assertNull( $apps['guide'] );
		$this->assertSame( 3, $apps['total'] );
		$this->assertCount( 3, $apps['connections'] );

		// Ending works too, before it is on again.
		wp_admin_app_call_function( 'connected-apps/end', array( wp_list_pluck( WP_Connected_Apps::get_connections(), 'id' ) ) );
		$this->assertSame( 0, wp_admin_app_get_apps_of_connections()['total'] );
	}

	/**
	 * Runs something for an app, like the REST API does.
	 */
	private function run_as_app( $name, $callback ) {
		$user   = $this->users[ $name ];
		$client = WP_Connected_Apps::get_connections( array( 'user_id' => $user ) )[0]['client'];
		$old    = get_current_user_id();
		wp_set_current_user( $user );
		$id     = wp_generate_uuid4();
		$caller = array(
			'type' => 'app',
			'id'   => $client,
			'name' => "App of $name",
		);
		$result = wp_run_as_change( $id, static fn() => wp_run_as_ability_caller( $caller, $callback ) );
		wp_set_current_user( $old );
		$this->assertNotWPError( $result );
		return $id;
	}

	private function get_app( $name ) {
		return array_column( wp_admin_app_get_apps_of_connections()['connections'], null, 'name' )[ "App of $name" ];
	}

	/**
	 * @covers WP_Change_Log::get_last_of_apps
	 * @covers ::wp_admin_app_describe_last_change
	 */
	public function test_what_each_app_did_last() {
		WP_Change_Log::init();
		$post = self::factory()->post->create( array( 'post_title' => 'Summer menu', 'post_author' => $this->users['editor'] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->run_as_app( 'editor', static fn() => wp_insert_term( 'First', 'post_tag' ) );
		$this->run_as_app( 'editor', static fn() => wp_update_post( array( 'ID' => $post, 'post_content' => 'New' ), true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing

		wp_set_current_user( $this->users['admin'] );
		$this->assertSame( 'Changed “Summer menu”', $this->get_app( 'editor' )['last']['text'] );
		$this->assertNull( $this->get_app( 'admin' )['last'] );

		wp_delete_post( $post, true );
		$this->assertStringNotContainsString( 'Summer', $this->get_app( 'editor' )['last']['text'], 'Nobody knows anymore who could read it.' );
		wp_set_current_user( $this->users['editor'] );
		$this->assertSame( 'Changed “Summer menu”', $this->get_app( 'editor' )['last']['text'] );
	}

	/**
	 * @covers ::wp_admin_app_get_apps_of_connections
	 */
	public function test_more_apps_need_no_more_queries() {
		WP_Change_Log::init();
		wp_set_current_user( $this->users['admin'] );
		$change = function ( $name ) {
			$this->run_as_app( $name, static fn() => wp_insert_post( array( 'post_title' => "Post of $name", 'post_status' => 'draft' ), true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		};
		array_map( $change, array( 'admin', 'editor', 'subscriber' ) );
		$count                               = function () {
			wp_cache_flush();
			wp_get_current_user();
			$before = get_num_queries();
			$apps   = wp_admin_app_get_apps_of_connections()['connections'];
			return array( count( $apps ), count( array_filter( array_column( $apps, 'last' ) ) ), get_num_queries() - $before );
		};
		list( $few, $few_changes, $queries ) = $count();
		for ( $number = 4; $number <= 30; $number++ ) {
			$this->users[ "user$number" ] = self::factory()->user->create( array( 'role' => 'author' ) );
			$this->connect( $this->users[ "user$number" ], "App of user$number" );
			$change( "user$number" );
		}
		list( $many, $many_changes, $more_queries ) = $count();
		$this->assertSame( array( 3, 3, 30, 30 ), array( $few, $few_changes, $many, $many_changes ) );
		$this->assertSame( $queries, $more_queries );
	}

	/**
	 * @covers ::wp_admin_app_get_changes_of_connection
	 * @covers ::wp_admin_app_undo_change_of_app
	 */
	public function test_who_sees_and_undoes_changes() {
		WP_Change_Log::init();
		$post   = self::factory()->post->create( array( 'post_title' => 'Before', 'post_author' => $this->users['editor'] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$change = $this->run_as_app( 'editor', static fn() => wp_update_post( array( 'ID' => $post, 'post_title' => 'After' ), true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$id     = WP_Connected_Apps::get_connections( array( 'user_id' => $this->users['editor'] ) )[0]['id'];

		wp_set_current_user( $this->users['subscriber'] );
		$this->assertSame( 'connection_not_found', wp_admin_app_call_function( 'connected-apps/changes', array( $id ) )->get_error_code() );
		$this->assertWPError( wp_admin_app_call_function( 'connected-apps/undo', array( $change ) ) );

		// An administrator sees it, but WordPress only lets the person take it back.
		wp_set_current_user( $this->users['admin'] );
		$found = wp_admin_app_call_function( 'connected-apps/changes', array( $id ) );
		$this->assertSame( array( $change ), array_column( $found['changes'], 'id' ) );
		$this->assertFalse( $found['changes'][0]['canUndo'] );
		$this->assertWPError( wp_admin_app_call_function( 'connected-apps/undo', array( $change ) ) );
		$this->assertSame( 'After', get_post( $post )->post_title );

		wp_set_current_user( $this->users['editor'] );
		$found = wp_admin_app_call_function( 'connected-apps/changes', array( $id ) );
		$this->assertTrue( $found['changes'][0]['canUndo'] );
		$this->assertSame( 'After', $found['changes'][0]['items'][0]['title'] );
		$this->assertFalse( $found['hasMore'] );
		$this->assertTrue( wp_admin_app_call_function( 'connected-apps/undo', array( $change ) )['isDone'] );
		$this->assertSame( 'Before', get_post( $post )->post_title );
		$this->assertTrue( wp_admin_app_call_function( 'connected-apps/changes', array( $id ) )['changes'][0]['isUndone'] );
	}

	/**
	 * The log has the titles of deleted posts and the subjects of emails. They are only for the person whom the app worked for.
	 *
	 * @covers ::wp_admin_app_get_changes_of_connection
	 * @covers ::wp_admin_app_describe_last_change
	 */
	public function test_nobody_else_sees_what_they_can_not_read() {
		WP_Change_Log::init();
		register_post_type( 'contract', array( 'show_ui' => true ) );
		add_role(
			'client',
			'Client',
			array(
				'read'           => true,
				'manage_options' => true,
			)
		);
		$posts = array();
		foreach ( array( 'gone', 'back', 'contract' ) as $name ) {
			$posts[ $name ] = array(
				'post_title'  => 'Takeover',
				'post_status' => 'private',
				'post_author' => $this->users['editor'],
				'post_type'   => 'contract' === $name ? 'contract' : 'post',
			);
			$id             = self::factory()->post->create( $posts[ $name ] );
			$this->run_as_app( 'editor', static fn() => wp_delete_post( $id, true ) );
			if ( 'back' === $name ) {
				wp_insert_post( array( 'import_id' => $id ) + $posts[ $name ] );
			}
		}
		$this->run_as_app( 'editor', static fn() => do_action( 'wp_mail_succeeded', array( 'subject' => 'Takeover' ) ) );
		unregister_post_type( 'contract' );
		$id  = WP_Connected_Apps::get_connections( array( 'user_id' => $this->users['editor'] ) )[0]['id'];
		$get = static fn() => wp_json_encode( array( wp_admin_app_get_changes_of_connection( $id ), wp_admin_app_get_apps_of_connections()['connections'] ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'client' ) ) );
		$this->assertCount( 4, wp_admin_app_get_changes_of_connection( $id )['changes'] );
		$this->assertStringNotContainsString( 'Takeover', $get() );

		wp_set_current_user( $this->users['editor'] );
		$this->assertStringContainsString( 'Takeover', $get() );
		remove_role( 'client' );
	}

	/**
	 * @covers ::wp_admin_app_undo_change_of_app
	 */
	public function test_undo_asks_before_visitors_see_something_again() {
		WP_Change_Log::init();
		$post   = self::factory()->post->create( array( 'post_title' => 'Prices', 'post_author' => $this->users['editor'] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$change = $this->run_as_app( 'editor', static fn() => wp_update_post( array( 'ID' => $post, 'post_status' => 'draft' ), true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		wp_set_current_user( $this->users['editor'] );
		$this->assertSame( array( 'publishes' => array( 'Prices' ) ), wp_admin_app_call_function( 'connected-apps/undo', array( $change ) ) );
		$this->assertSame( 'draft', get_post_status( $post ) );
		$this->assertTrue( wp_admin_app_call_function( 'connected-apps/undo', array( $change, true ) )['isDone'] );
		$this->assertSame( 'publish', get_post_status( $post ) );
	}

	/**
	 * @covers ::wp_get_connections_url
	 */
	public function test_the_address_depends_on_the_person() {
		wp_set_current_user( $this->users['admin'] );
		$this->assertSame( admin_url( 'options-connectors.php?open=roles%3Aeditor' ), wp_get_connections_url( array( 'open' => 'roles:editor' ) ) );
		$this->assertSame( admin_url( 'profile.php?page=connections' ), wp_get_connections_url( array(), get_userdata( $this->users['editor'] ) ) );
	}

	/**
	 * @covers ::wp_admin_app_get_connections_screen
	 */
	public function test_the_page_of_an_app_is_only_for_who_can_see_it() {
		$_GET['app'] = (string) WP_Connected_Apps::get_connections( array( 'user_id' => $this->users['admin'] ) )[0]['id'];
		wp_set_current_user( $this->users['admin'] );
		$this->assertSame( 'App of admin', wp_admin_app_get_connections_screen()['title'] );
		wp_set_current_user( $this->users['editor'] );
		$screen = wp_admin_app_get_connections_screen();
		$this->assertSame( 'Not connected anymore', $screen['title'] );
		$this->assertNull( $screen['changes'] );
		$this->assertStringNotContainsString( 'App of admin', wp_json_encode( $screen ) );
	}

	/**
	 * @covers ::wp_admin_app_print_connected_apps_row
	 */
	public function test_profile_has_a_row_for_the_own_apps() {
		$editor = get_userdata( $this->users['editor'] );
		wp_set_current_user( $editor->ID );
		$this->assertStringContainsString( 'App of editor', get_echo( 'wp_admin_app_print_connected_apps_row', array( $editor ) ) );
		$this->assertSame( '', get_echo( 'wp_admin_app_print_connected_apps_row', array( get_userdata( $this->users['admin'] ) ) ) );

		update_option( 'connected_apps_enabled', 0 );
		$this->assertSame( '', get_echo( 'wp_admin_app_print_connected_apps_row', array( $editor ) ) );
	}
}
