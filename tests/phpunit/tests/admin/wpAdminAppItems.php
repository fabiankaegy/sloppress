<?php
/**
 * Tests for the header of the screens for one item in the admin app.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 *
 * @covers ::wp_admin_app_get_item
 */
class Tests_Admin_WpAdminAppItems extends WP_UnitTestCase {

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		grant_super_admin( $user );
		wp_set_current_user( $user );
	}

	public function tear_down() {
		$_GET = array();
		set_current_screen( 'front' );
		parent::tear_down();
	}

	public function test_a_term_leads_to_the_list_of_its_post_type() {
		register_taxonomy( 'color', 'page', array( 'labels' => array( 'name' => 'Colors' ) ) );
		$_GET['tag_ID'] = self::factory()->term->create(
			array(
				'taxonomy' => 'color',
				'name'     => 'Black & white',
			)
		);
		set_current_screen( 'term.php?taxonomy=color' );
		get_current_screen()->post_type = 'page';

		$this->assertSame(
			array(
				'title'  => 'Black & white',
				'parent' => array(
					'label' => 'Colors',
					'url'   => admin_url( 'edit-tags.php?taxonomy=color&post_type=page' ),
				),
			),
			wp_admin_app_get_item( 'term.php' )
		);
	}

	public function test_a_user_has_their_name() {
		$_GET['user_id'] = self::factory()->user->create( array( 'display_name' => 'Mara Lindqvist' ) );
		$item            = wp_admin_app_get_item( 'user-edit.php' );
		$this->assertSame( 'Mara Lindqvist', $item['title'] );
		$this->assertSame( 'Users', $item['parent']['label'] );
	}

	public function test_a_new_item_keeps_the_title_of_its_screen() {
		foreach ( array( 'user-new.php', 'link-add.php', 'media-new.php' ) as $file ) {
			add_filter( 'pre_option_link_manager_enabled', '__return_true' );
			$item = wp_admin_app_get_item( $file );
			$this->assertNull( $item['title'], $file );
			$this->assertNotEmpty( $item['parent']['url'], $file );
		}
	}

	public function test_a_comment_without_an_author_has_a_title() {
		$_GET['c'] = self::factory()->comment->create( array( 'comment_author' => '' ) );
		$this->assertSame( 'Anonymous', wp_admin_app_get_item( 'comment.php' )['title'] );
	}

	public function test_nobody_gets_a_link_to_a_list_that_they_can_not_open() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$_GET['user_id'] = get_current_user_id();
		$this->assertNull( wp_admin_app_get_item( 'user-edit.php' ) );
	}

	/**
	 * @covers ::wp_admin_app_get_screen_handle
	 */
	public function test_the_form_of_a_term_has_the_script_of_the_list_next_to_it() {
		$screen = array(
			'file'   => 'term.php',
			'parent' => array( 'label' => 'Tags' ),
		);
		$this->assertSame( 'wp-admin-app-list', wp_admin_app_get_screen_handle( array( 'screen' => $screen ) ) );
		$this->assertSame( '', wp_admin_app_get_screen_handle( array( 'screen' => array( 'parent' => null ) + $screen ) ) );
	}

	public function test_other_screens_have_no_item() {
		$this->assertNull( wp_admin_app_get_item( 'options-general.php' ) );
		$_GET['tag_ID'] = PHP_INT_MAX;
		$this->assertNull( wp_admin_app_get_item( 'term.php' ) );
	}
}
