<?php

declare( strict_types=1 );

/**
 * Tests for the core/block-markup-create ability shipped with the Abilities API.
 *
 * @covers WP_Abilities_Block_Markup
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpRegisterCoreBlockMarkupCreateAbility extends WP_UnitTestCase {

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

	private function execute( string $role, array $blocks ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		return wp_get_ability( 'core/block-markup-create' )->execute( array( 'blocks' => $blocks ) );
	}

	public function test_returns_the_markup() {
		$result = $this->execute(
			'contributor',
			array(
				array(
					'name'        => 'core/list',
					'innerBlocks' => array(
						array(
							'name'       => 'core/list-item',
							'attributes' => array( 'content' => 'One' ),
						),
					),
				),
			)
		);

		$this->assertSame(
			array( 'content' => "<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li>One</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->" ),
			$result
		);
	}

	public function test_returns_an_error_for_an_invalid_block() {
		$result = $this->execute( 'contributor', array( array( 'name' => 'core/nope' ) ) );

		$this->assertWPError( $result );
		$this->assertSame( 'unknown_block', $result->get_error_code() );
		$this->assertSame( array( 'status' => 400 ), $result->get_error_data() );
	}

	public function test_returns_an_error_when_the_blocks_do_not_fit_the_site() {
		$result = $this->execute(
			'contributor',
			array(
				array(
					'name'        => 'core/columns',
					'innerBlocks' => array(
						array(
							'name'       => 'core/paragraph',
							'attributes' => array(
								'content'   => 'Hi',
								'textColor' => 'nope',
							),
						),
					),
				),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( array( 'wrong_nesting', 'unknown_value' ), $result->get_error_codes() );
		$this->assertSame(
			'blocks[0] (core/columns).innerBlocks[0] (core/paragraph): This block is not allowed directly inside core/columns. Allowed are: core/column.',
			$result->get_error_message()
		);
		$this->assertSame( array( 'status' => 400 ), $result->get_error_data() );
	}

	public function test_needs_a_user_who_can_edit_posts() {
		$result = $this->execute( 'subscriber', array( array( 'name' => 'core/separator' ) ) );

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
	}
}
