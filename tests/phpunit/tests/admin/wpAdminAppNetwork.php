<?php
/**
 * Tests for the screens of the network admin in the admin app.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group ms-required
 */
class Tests_Admin_WpAdminAppNetwork extends WP_UnitTestCase {

	/**
	 * The user who runs the network.
	 *
	 * @var int
	 */
	private $admin_id;

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		grant_super_admin( $this->admin_id );
		wp_set_current_user( $this->admin_id );
	}

	/**
	 * Parses HTML like the screens do.
	 *
	 * @param string $html The HTML.
	 * @return Dom\Element The body.
	 */
	private function parse( $html ) {
		return Dom\HTMLDocument::createFromString( "<!DOCTYPE html><meta charset=\"utf-8\"><body>$html", LIBXML_NOERROR )->body;
	}

	/**
	 * Reads the table of a screen.
	 *
	 * @param string $file        The path of the file.
	 * @param string $class_name  The class of the table.
	 * @param string $screen_id   The ID of the screen.
	 * @return array The list, with the rows keyed by their ID.
	 */
	private function read_list( $file, $class_name, $screen_id ) {
		set_current_screen( $screen_id );
		$table = _get_list_table( $class_name, array( 'screen' => $screen_id ) );
		$table->prepare_items();
		$list         = wp_admin_app_read_list( $file, $this->parse( '<form method="post">' . get_echo( array( $table, 'display' ) ) . '</form>' ) );
		$list['rows'] = array_column( $list['rows'], null, 'id' );
		return $list;
	}

	/**
	 * @covers ::wp_admin_app_get_current_admin_screens
	 * @covers ::wp_admin_app_get_file_path
	 */
	public function test_the_network_and_the_user_admin_have_their_own_screens() {
		set_current_screen( 'users-network' );
		$screens = wp_get_admin_app_screens();
		foreach ( array( 'sites.php', 'users.php', 'settings.php', 'setup.php', 'plugins.php' ) as $file ) {
			$this->assertArrayHasKey( $file, $screens );
		}
		$this->assertArrayNotHasKey( 'options-general.php', $screens );
		foreach ( array_keys( $screens ) as $file ) {
			$this->assertFileExists( ABSPATH . "wp-admin/network/$file" );
			$this->assertFileExists( ABSPATH . 'wp-admin/' . wp_admin_app_get_file_path( $file ) );
		}
		$this->assertSame( 'network/users.php', wp_admin_app_get_file_path( 'users.php' ) );
		$this->assertSame( 'plugins.php', wp_admin_app_get_file_path( 'plugins.php' ) );

		set_current_screen( 'profile-user' );
		foreach ( array_keys( wp_get_admin_app_screens() ) as $file ) {
			$this->assertFileExists( ABSPATH . "wp-admin/user/$file" );
		}

		set_current_screen( 'users' );
		$this->assertSame( 'users.php', wp_admin_app_get_file_path( 'users.php' ) );
	}

	/**
	 * @covers ::wp_admin_app_prepare_site_row
	 * @covers ::wp_admin_app_get_row_states
	 */
	public function test_a_site_has_its_name_its_states_and_actions_that_ask_in_the_app() {
		$id = self::factory()->blog->create(
			array(
				'title' => 'Tea Shop',
				'path'  => '/tea-shop/',
			)
		);
		update_blog_status( $id, 'archived', '1' );
		$list = $this->read_list( 'network/sites.php', 'WP_MS_Sites_List_Table', 'sites-network' );
		$row  = $list['rows'][ $id ];

		$this->assertSame( 'Tea Shop', $row['title'] );
		$this->assertStringContainsString( 'tea-shop', $row['detail'] );
		$this->assertSame( array( 'archived' ), wp_list_pluck( $row['states'], 'id' ) );
		$this->assertArrayHasKey( 'unarchive', $row['actions'] );
		foreach ( $row['actions'] as $action ) {
			$this->assertStringNotContainsString( 'action=confirm', $action['href'] );
		}
		$this->assertSame( array( 'main' ), wp_list_pluck( $list['rows'][ get_main_site_id() ]['states'], 'id' ) );

		$actions = array_column( $list['actions'], null, 'id' );
		$this->assertNotEmpty( $actions['delete']['confirm'] );
		$this->assertSame( 'notspam', $actions['unspam']['bulkId'] );
		$this->assertTrue( $actions['unspam']['isInRow'], 'It is not for sites that are no spam.' );
	}

	/**
	 * @covers ::wp_admin_app_prepare_network_user_row
	 */
	public function test_a_user_can_only_be_marked_as_what_they_are_not() {
		$spammer_id = self::factory()->user->create( array( 'user_login' => 'spammer' ) );
		$reader_id  = self::factory()->user->create( array( 'user_login' => 'reader' ) );
		wp_update_user(
			array(
				'ID'   => $spammer_id,
				'spam' => '1',
			)
		);
		$list = $this->read_list( 'network/users.php', 'WP_MS_Users_List_Table', 'users-network' );
		$rows = $list['rows'];

		$this->assertSame( array( 'spam' ), wp_list_pluck( $rows[ $spammer_id ]['states'], 'id' ) );
		$this->assertArrayHasKey( 'unspam', $rows[ $spammer_id ]['actions'] );
		$this->assertArrayNotHasKey( 'spam', $rows[ $spammer_id ]['actions'] );
		$this->assertArrayHasKey( 'spam', $rows[ $reader_id ]['actions'] );
		$this->assertArrayNotHasKey( 'unspam', $rows[ $reader_id ]['actions'] );
		$this->assertSame( array( 'super' ), wp_list_pluck( $rows[ $this->admin_id ]['states'], 'id' ) );
		$this->assertArrayNotHasKey( 'spam', $rows[ $this->admin_id ]['actions'], 'WordPress refuses that.' );
	}

	/**
	 * @covers ::wp_admin_app_read_user_deletion
	 */
	public function test_the_users_to_delete_have_the_sites_with_their_content() {
		$blog_id = self::factory()->blog->create( array( 'title' => 'Tea Shop' ) );
		$ada_id  = self::factory()->user->create( array( 'user_login' => 'ada' ) );
		$tim_id  = self::factory()->user->create( array( 'user_login' => 'tim' ) );
		foreach ( array( get_main_site_id(), $blog_id ) as $id ) {
			// Otherwise, nobody could get the content.
			add_user_to_blog( $id, $this->admin_id, 'administrator' );
			add_user_to_blog( $id, $ada_id, 'author' );
			switch_to_blog( $id );
			self::factory()->post->create( array( 'post_author' => $ada_id ) );
			restore_current_blog();
		}
		remove_user_from_blog( $tim_id, get_main_site_id() );

		set_current_screen( 'users-network' );
		$data = wp_admin_app_read_user_deletion( $this->parse( get_echo( 'confirm_delete_users', array( array( $ada_id, $tim_id ) ) ) ) );

		$this->assertCount( 2, $data['users'], 'The sites are no users.' );
		$this->assertSame( array( 'ada', 'tim' ), array_map( static fn( $user ) => $user['detail'] ? $user['detail'] : $user['name'], $data['users'] ) );
		$this->assertSame( 'Tea Shop', $data['users'][0]['contents'][1]['site'] );
		$this->assertNotEmpty( $data['users'][0]['contents'][0]['users'], 'Somebody can get the content.' );
		$this->assertSame( array(), $data['users'][1]['contents'] );
		$this->assertContains( array( 'user[]', (string) $tim_id ), $data['fields'] );
	}

	/**
	 * @covers ::wp_admin_app_remove_user_change
	 */
	public function test_the_address_does_not_keep_what_changed() {
		$GLOBALS['pagenow'] = 'users.php';
		set_current_screen( 'users-network' );
		$_GET = array(
			'updated' => 'true',
			'action'  => 'all_spam',
		);
		$this->assertContains( 'action', wp_removable_query_args() );

		$_GET = array( 'action' => 'deleteuser' );
		$this->assertNotContains( 'action', wp_removable_query_args() );
	}
}
