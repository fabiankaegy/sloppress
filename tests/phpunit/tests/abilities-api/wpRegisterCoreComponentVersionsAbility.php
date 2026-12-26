<?php

declare( strict_types=1 );

/**
 * Tests for the core/component-check ability.
 *
 * @covers WP_Abilities_Component_Versions
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpRegisterCoreComponentVersionsAbility extends WP_UnitTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		remove_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		remove_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		add_action( 'wp_abilities_api_categories_init', 'wp_register_core_ability_categories' );
		add_action( 'wp_abilities_api_init', 'wp_register_core_abilities' );
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	public static function tear_down_after_class(): void {
		add_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		add_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		foreach ( wp_get_abilities() as $ability ) {
			wp_unregister_ability( $ability->get_name() );
		}
		foreach ( wp_get_ability_categories() as $category ) {
			wp_unregister_ability_category( $category->get_slug() );
		}

		parent::tear_down_after_class();
	}

	private function get_ability(): WP_Ability {
		return wp_get_ability( 'core/component-check' );
	}

	private function log_in( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	public function test_needs_someone_who_can_edit_patterns(): void {
		$this->log_in( 'subscriber' );
		$this->assertNotTrue( $this->get_ability()->check_permissions( array( 'name' => 'tests/component' ) ) );
	}

	public function test_does_not_show_the_draft_of_someone_else(): void {
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'wp_block',
				'post_status' => 'draft',
				'post_author' => self::factory()->user->create( array( 'role' => 'editor' ) ),
			)
		);
		$this->log_in( 'author' );
		$this->assertNotTrue( $this->get_ability()->check_permissions( array( 'name' => "core/block/$id" ) ) );
	}

	public function test_a_request_does_not_start_a_browser_on_its_own(): void {
		$id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->',
			)
		);
		$this->log_in( 'author' );
		$result = $this->get_ability()->execute( array( 'name' => "core/block/$id" ) );

		$this->assertSame( array( 'Desktop', 'Tablet', 'Mobile' ), wp_list_pluck( $result['versions'], 'label' ) );
		$this->assertFalse( $result['checked'] );
		$this->assertSame( array(), $result['problems'] );
		$this->assertStringContainsString( 'wp-component-check=', $result['check_url'] );
	}

	public function test_says_when_the_pattern_does_not_exist(): void {
		$this->log_in( 'author' );
		$this->assertWPError( $this->get_ability()->execute( array( 'name' => 'tests/missing' ) ) );
	}
}
