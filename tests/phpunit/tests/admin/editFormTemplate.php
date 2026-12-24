<?php
/**
 * Tests for opening templates in the block editor.
 *
 * @group admin
 * @group block-templates
 */
class Tests_Admin_EditFormTemplate extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		switch_theme( 'block-theme' );
	}

	public function tear_down() {
		unset( $_GET['template'], $GLOBALS['typenow'], $GLOBALS['edited_block_template'], $GLOBALS['_wp_current_template_id'] );
		parent::tear_down();
	}

	/**
	 * @dataProvider data_refused
	 *
	 * @param string $role      The role of the user.
	 * @param string $post_type The post type in the address.
	 * @param mixed  $template  The template in the address.
	 * @param string $message   The message that the user gets.
	 */
	public function test_refuses( $role, $post_type, $template, $message ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		$GLOBALS['typenow'] = $post_type;
		$_GET['template']   = $template;

		$this->expectException( 'WPDieException' );
		$this->expectExceptionMessage( $message );
		require ABSPATH . 'wp-admin/edit-form-template.php';
	}

	public function data_refused() {
		return array(
			'someone who cannot edit the theme' => array( 'editor', 'wp_template', 'block-theme//index', 'You need a higher level of permission.' ),
			'a template that does not exist'    => array( 'administrator', 'wp_template', 'block-theme//nothing', 'You attempted to edit an item that does not exist.' ),
			'an ID without a theme'             => array( 'administrator', 'wp_template', 'index', 'You attempted to edit an item that does not exist.' ),
			'an ID that is not a text'          => array( 'administrator', 'wp_template', array( 'block-theme//index' ), 'Invalid post type.' ),
			'another post type'                 => array( 'administrator', 'post', 'block-theme//index', 'Invalid post type.' ),
		);
	}

	/**
	 * @dataProvider data_toolbar_links
	 *
	 * @param string|null $template The template that shows the page.
	 * @param string      $expected The address that "Edit Site" leads to.
	 */
	public function test_toolbar_leads_to_the_template_of_the_page( $template, $expected ) {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$GLOBALS['_wp_current_template_id'] = $template;

		$admin_bar = new WP_Admin_Bar();
		wp_admin_bar_edit_site_menu( $admin_bar );

		$this->assertSame( admin_url( $expected ), $admin_bar->get_node( 'site-editor' )->href );
	}

	public function data_toolbar_links() {
		return array(
			'a template'            => array( 'block-theme//page', 'post.php?post_type=wp_template&template=block-theme//page&action=edit' ),
			'a page without any'    => array( null, 'site-editor.php?p=/template' ),
		);
	}
}
