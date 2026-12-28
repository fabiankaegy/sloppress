<?php

require_once ABSPATH . 'wp-admin/includes/admin.php';

/**
 * Tests for the data and the changes of the limits for apps in Settings → Connections.
 *
 * @group admin
 * @group abilities-api
 *
 * @covers ::wp_admin_app_get_app_limits
 * @covers ::wp_admin_app_save_app_permissions
 * @covers ::wp_admin_app_explain_app_permissions
 */
class Tests_Admin_WpAdminAppPermissions extends WP_UnitTestCase {

	public function set_up() {
		global $wp_current_filter;
		parent::set_up();
		foreach ( array(
			'wp_abilities_api_categories_init' => 'wp_register_core_ability_categories',
			'wp_abilities_api_init'            => 'wp_register_core_abilities',
		) as $action => $register ) {
			$wp_current_filter[] = $action;
			$register();
			array_pop( $wp_current_filter );
		}
		wp_admin_app_register_app_permissions_functions();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		foreach ( wp_get_abilities() as $ability ) {
			wp_unregister_ability( $ability->get_name() );
		}
		foreach ( wp_get_ability_categories() as $category ) {
			wp_unregister_ability_category( $category->get_slug() );
		}
		parent::tear_down();
	}

	private function get_person( $name ) {
		return array_column( wp_admin_app_get_app_limits()['people'], null, 'name' )[ $name ] ?? null;
	}

	public function test_only_people_who_can_manage_the_site() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'not_allowed', wp_admin_app_call_function( 'app-permissions/save', array( 'everyone', '', array() ) )->get_error_code() );
		$this->assertSame( 'not_allowed', wp_admin_app_call_function( 'app-permissions/explain', array( 'everyone', '', 'core/content-update' ) )->get_error_code() );
	}

	public function test_what_a_role_can_not_do_in_wordpress() {
		$this->assertContains( 'core/content-update:content', $this->get_person( 'Subscriber' )['cannot'] );
		$this->assertNotContains( 'core/content-query:content', $this->get_person( 'Subscriber' )['cannot'] );
		$this->assertContains( 'core/settings-update:settings', $this->get_person( 'Editor' )['cannot'] );
		$this->assertNotContains( 'core/content-update:content', $this->get_person( 'Editor' )['cannot'] );
		$this->assertSame( 'draft', $this->get_person( 'Editor' )['default'] );
		$this->assertSame( 'draft', $this->get_person( 'Administrator' )['default'] );
	}

	public function test_a_role_of_a_plugin_is_there() {
		add_role( 'shop_manager', 'Shop manager', array( 'read' => true ) );
		$person = $this->get_person( 'Shop manager' );
		remove_role( 'shop_manager' );
		$this->assertSame( 'draft', $person['default'] );
	}

	public function test_saving_for_a_role_and_an_app() {
		$user           = get_current_user_id();
		list( , $item ) = WP_Application_Passwords::create_new_application_password( $user, array( 'name' => 'Bot' ) );
		$this->assertSame( $item['uuid'], $this->get_person( 'Bot' )['id'] );

		wp_admin_app_save_app_permissions( 'apps', $item['uuid'], (object) array( 'groups' => (object) array( 'content' => 'read' ) ) );
		wp_admin_app_save_app_permissions( 'roles', 'editor', array( 'abilities' => array( 'core/content-delete' => 'off' ) ) );
		$this->assertSame( 'read', $this->get_person( 'Bot' )['settings']['groups']->content );
		$this->assertSame( 'off', ( (array) $this->get_person( 'Editor' )['settings']['abilities'] )['core/content-delete'] );
	}

	/**
	 * @dataProvider data_unknown
	 */
	public function test_saving_for_nobody( $scope, $id ) {
		$this->expectException( RuntimeException::class );
		wp_admin_app_save_app_permissions( $scope, $id, array( 'groups' => array( 'content' => 'all' ) ) );
	}

	public static function data_unknown() {
		return array(
			array( 'roles', 'nobody' ),
			array( 'roles', array( 'editor' ) ),
			array( 'apps', 'nobody' ),
			array( 'off', '' ),
			array( null, null ),
		);
	}

	public function test_an_ability_in_two_groups() {
		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_init';
		wp_register_ability(
			'test/blocks',
			array(
				'label'               => 'Blocks',
				'description'         => 'Blocks.',
				'category'            => 'content',
				'execute_callback'    => '__return_true',
				'permission_callback' => '__return_true',
				'needs_person'        => false,
				'access'              => array(
					'group'        => static fn( $input ) => $input['group'] ?? 'content',
					'effects'      => static fn() => array( 'change' ),
					'capabilities' => array(
						'content' => array( 'edit_posts' ),
						'design'  => array( 'edit_theme_options' ),
					),
				),
			)
		);
		array_pop( $wp_current_filter );

		$cannot = $this->get_person( 'Editor' )['cannot'];
		$this->assertContains( 'test/blocks:design', $cannot );
		$this->assertNotContains( 'test/blocks:content', $cannot );
		$answers = wp_admin_app_explain_app_permissions( 'roles', 'editor', 'test/blocks' );
		$this->assertSame( array( 'allow', 'ask', 'off' ), array_column( $answers, 'access' ) );
		$this->assertStringContainsString( 'edit_theme_options', $answers[2]['reason'] );
	}

	public function test_the_explanation_names_the_level() {
		$explain = static fn( ...$args ) => wp_admin_app_explain_app_permissions( ...$args );

		$this->assertStringContainsString( 'edit_posts', $explain( 'roles', 'subscriber', 'core/content-update' )[0]['reason'] );

		$answers = $explain( 'roles', 'editor', 'core/content-update' );
		$this->assertSame( array( 'allow', 'ask' ), array_column( $answers, 'access' ) );
		$this->assertStringContainsString( 'default', $answers[1]['reason'] );

		// A draft, and something that visitors see.
		$answers = $explain( 'roles', 'administrator', 'core/content-update' );
		$this->assertSame( array( 'allow', 'ask' ), array_column( $answers, 'access' ) );
		$this->assertSame( array( 'ask' ), array_column( $explain( 'roles', 'administrator', 'core/user-update' ), 'access' ) );

		wp_admin_app_save_app_permissions( 'roles', 'editor', array( 'groups' => array( 'content' => 'read' ) ) );
		$answers = $explain( 'roles', 'editor', 'core/content-update' );
		$this->assertSame( array( 'off', 'off' ), array_column( $answers, 'access' ) );
		$this->assertStringContainsString( 'Editor', $answers[0]['reason'] );

		// The answer does not depend on who asks.
		$this->assertSame( array( 'allow', 'ask' ), array_column( $explain( 'roles', 'administrator', 'core/content-update' ), 'access' ) );
		$this->assertSame( array(), $explain( 'roles', 'editor', 'no/ability' ) );
	}

	/**
	 * @covers ::wp_get_app_access_summary
	 */
	public function test_the_summary_counts_exceptions_that_allow_more() {
		$user  = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$level = static fn() => wp_get_app_access_summary( $user, array( 'type' => 'app' ) )['level'];
		$this->assertSame( 'draft', $level() );
		foreach ( array( 'read', 'ask' ) as $choice ) {
			delete_option( 'ability_access' );
			wp_admin_app_save_app_permissions( 'everyone', '', array( 'groups' => array( 'content' => $choice ) ) );
			$this->assertSame( $choice, $level() );
			wp_admin_app_save_app_permissions( 'everyone', '', array( 'abilities' => array( 'core/content-update' => 'allow' ) ) );
			$this->assertSame( 'live', $level() );
		}
	}

	/**
	 * @group ms-excluded
	 *
	 * @covers ::_wp_get_user_with_scopes
	 */
	public function test_an_administrator_can_edit_users() {
		$user = wp_get_current_user();
		$this->assertTrue( _wp_get_user_with_scopes( $user, array( 'read', 'write', 'manage' ) )->has_cap( 'edit_users' ) );
		$this->assertFalse( _wp_get_user_with_scopes( $user, array( 'read', 'write' ) )->has_cap( 'edit_users' ) );
		$this->assertTrue( wp_admin_app_get_user_of_role( 'administrator' )->has_cap( 'edit_users' ) );
		$this->assertFalse( wp_admin_app_get_user_of_role( 'editor' )->has_cap( 'edit_users' ) );
	}

	/**
	 * @group ms-required
	 *
	 * @covers ::_wp_get_user_with_scopes
	 * @covers ::_wp_get_roles_for_ability_limits
	 */
	public function test_the_administrator_of_a_network_without_a_role() {
		$user = self::factory()->user->create_and_get();
		grant_super_admin( $user->ID );
		remove_user_from_blog( $user->ID, get_current_blog_id() );
		$user = get_userdata( $user->ID );
		$can  = static fn( $scopes, $name, $group ) => _wp_can_use_ability( _wp_get_user_with_scopes( $user, $scopes ), wp_get_ability( $name ), $group );
		$this->assertTrue( $can( array( 'read', 'write', 'manage' ), 'core/user-create', 'users' ) );
		$this->assertFalse( $can( array( 'read', 'write' ), 'core/user-create', 'users' ) );
		$this->assertTrue( $can( array( 'read', 'write' ), 'core/content-update', 'content' ) );

		wp_admin_app_save_app_permissions( 'everyone', '', array( 'groups' => array( 'content' => 'read' ) ) );
		wp_admin_app_save_app_permissions( 'roles', 'administrator', array( 'groups' => array( 'content' => 'all' ) ) );
		$this->assertSame( 'live', wp_get_app_access_summary( $user, array( 'type' => 'app' ) )['level'] );
	}
}
