<?php
/**
 * Tests the block editor in a frame of the admin app.
 *
 * @package WordPress
 * @subpackage UnitTests
 *
 * @group admin
 */
class Tests_Admin_wpAdminAppEditor extends WP_UnitTestCase {

	public function tear_down() {
		unset( $_GET['wp_admin_app_editor'], $_GET['post'], $_GET['post_type'] );
		$GLOBALS['wp_styles']  = null;
		$GLOBALS['wp_scripts'] = null;
		parent::tear_down();
	}

	/**
	 * @covers ::wp_admin_app_get_editor_post_types
	 */
	public function test_only_knows_post_types_with_the_block_editor() {
		register_post_type(
			'book',
			array(
				'show_ui'      => true,
				'show_in_rest' => true,
				'supports'     => array( 'title' ),
			)
		);
		$post_types = wp_admin_app_get_editor_post_types();
		unregister_post_type( 'book' );

		$this->assertContains( 'post', $post_types );
		$this->assertContains( 'page', $post_types );
		$this->assertNotContains( 'book', $post_types );
	}

	/**
	 * @covers ::wp_admin_app_get_editor_post_types
	 */
	public function test_plugins_can_turn_off_the_editor() {
		add_filter( 'use_block_editor_for_post_type', '__return_false' );

		$this->assertSame( array(), wp_admin_app_get_editor_post_types() );
	}

	/**
	 * @dataProvider data_requests
	 *
	 * @covers ::wp_is_admin_app_editor
	 * @covers ::wp_admin_app_check_editor
	 *
	 * @param bool $is_frame Whether the request is for a frame.
	 */
	public function test_only_changes_the_page_in_a_frame( $is_frame ) {
		$_GET['post'] = (string) self::factory()->post->create();
		if ( $is_frame ) {
			$_GET['wp_admin_app_editor'] = '1';
		}

		wp_admin_app_check_editor();

		$this->assertSame( $is_frame, wp_is_admin_app_editor() );
		$this->assertSame( $is_frame, (bool) has_action( 'enqueue_block_editor_assets', 'wp_admin_app_editor_init' ) );
	}

	public function data_requests() {
		return array(
			'a page of its own' => array( false ),
			'a frame'           => array( true ),
		);
	}

	/**
	 * @covers ::wp_admin_app_editor_init
	 */
	public function test_the_address_does_not_have_the_argument() {
		$_SERVER['REQUEST_URI'] = '/wp-admin/post.php?post=1&action=edit&wp_admin_app_editor=1';

		wp_admin_app_editor_init();

		$this->assertStringContainsString( 'post.php?post=1&#038;action=edit"', get_echo( 'wp_admin_canonical_url' ) );
	}

	/**
	 * @covers ::wp_admin_app_editor_init
	 */
	public function test_its_script_is_before_those_of_plugins() {
		add_action( 'admin_print_scripts', static fn () => print( 'plugin' ), 0 );

		wp_admin_app_editor_init();
		$html = get_echo( 'do_action', array( 'admin_print_scripts' ) );

		$this->assertTrue( wp_style_is( 'admin-app-editor' ) );
		$this->assertLessThan( strpos( $html, 'plugin' ), strpos( $html, 'id="wp-admin-app-editor-js"' ) );
	}
}
