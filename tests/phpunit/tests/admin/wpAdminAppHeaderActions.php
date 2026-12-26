<?php

/**
 * Tests the actions of plugins in the header of a screen of the admin app.
 *
 * @group admin
 * @group entity-actions
 */
class Tests_Admin_WpAdminAppHeaderActions extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_action(
			'wp_entity_actions_api_init',
			static function () {
				$actions = array(
					array(
						'id'                => 'acme/automate',
						'label'             => 'Automate…',
						'icon'              => 'core/plus',
						'isPrimary'         => true,
						'modalFocusOnMount' => false,
					),
					array(
						'id'   => 'acme/link',
						'href' => 'tools.php',
					),
					array(
						'id'                  => 'acme/network',
						'permission_callback' => static fn() => current_user_can( 'acme' ),
					),
				);
				wp_register_screen_actions( 'acme', 'edit-page', $actions, 'acme/header' );
				wp_register_screen_actions( 'acme', 'users', array( array( 'id' => 'acme/no-script' ) ) );
				wp_register_screen_actions( 'acme', 'plugins', array( $actions[2] ), 'acme/secret' );
				wp_register_entity_actions(
					'acme',
					'postType',
					'page',
					array(
						array(
							'id'      => 'acme/pages',
							'context' => 'page-header',
						),
						array( 'id' => 'acme/item' ),
					),
					'acme/lists'
				);
			}
		);
		$this->reset_registry();
	}

	public function tear_down() {
		$this->reset_registry();
		wp_scripts()->remove( 'wp-admin-app-header-actions' );
		parent::tear_down();
	}

	private function reset_registry() {
		( new ReflectionClass( 'WP_Entity_Actions_Registry' ) )->setStaticPropertyValue( 'instance', null );
	}

	/**
	 * @covers ::wp_admin_app_get_header_actions
	 */
	public function test_a_list_has_the_actions_of_its_post_type_and_of_its_screen() {
		set_current_screen( 'edit-page' );
		$actions = array_column( wp_admin_app_get_screen()['headerActions'], null, 'id' );

		$this->assertSame( array( 'acme/pages', 'acme/automate', 'acme/link' ), array_keys( $actions ) );
		$this->assertStringContainsString( '<svg', $actions['acme/automate']['icon'] );
		$this->assertFalse( $actions['acme/automate']['modalFocusOnMount'] );
		$this->assertSame( array( 'acme/header' ), $actions['acme/automate']['modules'] );
		$this->assertArrayNotHasKey( 'modules', $actions['acme/link'], 'A link needs no script.' );
		$this->assertSame( array( 'acme/item' ), array_column( wp_admin_app_get_plugin_actions( 'page', wp_admin_app_get_plugin_modules( 'page' )['actions'] ), 'id' ) );
	}

	/**
	 * @covers ::wp_admin_app_get_header_actions
	 */
	public function test_an_action_that_nothing_can_run_does_not_show() {
		set_current_screen( 'users' );
		$this->assertSame( array(), wp_admin_app_get_header_actions() );
	}

	/**
	 * @covers ::wp_admin_app_enqueue_header_actions
	 */
	public function test_each_screen_can_load_the_modules_of_all_that_the_user_can_use() {
		set_current_screen( 'dashboard' );
		wp_admin_app_enqueue_header_actions();

		$this->assertSame( array( 'acme/header' ), wp_scripts()->get_data( 'wp-admin-app-header-actions', 'module_dependencies' ) );
	}
}
