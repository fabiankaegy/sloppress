<?php

declare( strict_types=1 );

/**
 * Tests for the core/uses-get ability.
 *
 * @covers WP_Abilities_Uses
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpRegisterCoreUsesAbility extends WP_UnitTestCase {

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

	private function log_in( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	private function execute( string $type, $id ) {
		return wp_get_ability( 'core/uses-get' )->execute(
			array(
				'type' => $type,
				'id'   => $id,
			)
		);
	}

	public function test_returns_the_places(): void {
		$pattern = self::factory()->post->create( array( 'post_type' => 'wp_block' ) );
		$page    = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'About',
				'post_content' => "<!-- wp:block {\"ref\":$pattern} /-->",
			)
		);
		while ( ! WP_Uses_Index::count_next() ) {
			continue;
		}
		$this->log_in( 'editor' );

		$uses = $this->execute( 'wp_block', $pattern );
		$this->assertSame( 'Used by: 1 page.', $uses['message'] );
		$this->assertSame( '1 page', $uses['where'] );
		$this->assertSame(
			array(
				array(
					'type'  => 'page',
					'id'    => $page,
					'title' => 'About',
					'url'   => admin_url( "post.php?post=$page&action=edit" ),
				),
			),
			$uses['items']
		);
	}

	public function test_needs_permission(): void {
		$image = self::factory()->attachment->create_object( 'a.jpg', 0, array( 'post_mime_type' => 'image/jpeg' ) );

		$this->log_in( 'subscriber' );
		$this->assertWPError( $this->execute( 'attachment', $image ) );

		$this->log_in( 'author' );
		$this->assertIsArray( $this->execute( 'attachment', $image ) );
		$this->assertWPError( $this->execute( 'wp_template', 'default//index' ) );
	}

	public function test_unknown_id(): void {
		$this->log_in( 'administrator' );
		$this->assertSame( 'uses_not_found', $this->execute( 'wp_block', 999999 )->get_error_code() );
	}
}
