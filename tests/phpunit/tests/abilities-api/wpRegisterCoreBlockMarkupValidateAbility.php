<?php

declare( strict_types=1 );

/**
 * Tests for the core/block-markup-validate ability shipped with the Abilities API.
 *
 * @covers WP_Abilities_Block_Markup
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpRegisterCoreBlockMarkupValidateAbility extends WP_UnitTestCase {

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

	private function execute( string $role, string $content ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		return wp_get_ability( 'core/block-markup-validate' )->execute( array( 'content' => $content ) );
	}

	public function test_returns_no_problems_for_valid_markup() {
		$this->assertSame(
			array( 'problems' => array() ),
			$this->execute( 'contributor', '<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->' )
		);
	}

	public function test_returns_the_problems() {
		$result = $this->execute( 'contributor', '<!-- wp:heading {"level":3} --><h2 class="wp-block-heading">Hi</h2><!-- /wp:heading -->' );

		$this->assertSame(
			array(
				'problems' => array(
					array(
						'path'     => 'blocks[0] (core/heading)',
						'code'     => 'invalid_markup',
						'message'  => 'Expected `<h3>`, but found `<h2>`.',
						'expected' => '<h3 class="wp-block-heading">Hi</h3>',
					),
				),
			),
			$result
		);
	}

	public function test_also_returns_the_problems_with_the_site() {
		$result = $this->execute( 'contributor', '<!-- wp:heading {"level":3,"className":"is-style-nope"} --><h2 class="wp-block-heading">Hi</h2><!-- /wp:heading -->' );

		$this->assertSame( array( 'invalid_markup', 'unknown_value' ), array_column( $result['problems'], 'code' ) );
	}

	public function test_needs_a_user_who_can_edit_posts() {
		$result = $this->execute( 'subscriber', '' );

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
	}
}
