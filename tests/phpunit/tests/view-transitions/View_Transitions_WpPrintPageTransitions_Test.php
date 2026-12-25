<?php
/**
 * Tests for the wp_print_page_transitions() function.
 *
 * @package WordPress
 * @subpackage View Transitions
 */

/**
 * @group view-transitions
 * @covers ::wp_print_page_transitions
 */
class View_Transitions_WpPrintPageTransitions_Test extends WP_UnitTestCase {

	public function tear_down(): void {
		wp_clean_theme_json_cache();
		parent::tear_down();
	}

	public function test_block_themes_have_them(): void {
		switch_theme( 'block-theme' );

		$processor = new WP_HTML_Tag_Processor( get_echo( 'wp_print_page_transitions' ) );

		$this->assertTrue( $processor->next_tag( 'STYLE' ), 'The styles are missing.' );
		$this->assertStringContainsString( '@view-transition', $processor->get_modifiable_text() );
		$this->assertStringContainsString( 'prefers-reduced-motion', $processor->get_modifiable_text() );
		$this->assertTrue( $processor->next_tag( 'SCRIPT' ), 'The script is missing.' );
		$this->assertStringContainsString( 'pagereveal', $processor->get_modifiable_text() );
	}

	public function test_themes_can_change_the_styles(): void {
		$this->assertLessThan(
			has_action( 'wp_head', 'wp_print_styles' ),
			has_action( 'wp_head', 'wp_print_page_transitions' )
		);
	}

	public function test_classic_themes_do_not_have_them(): void {
		switch_theme( 'default' );

		$this->assertSame( '', get_echo( 'wp_print_page_transitions' ) );
	}

	/**
	 * @dataProvider data_settings
	 *
	 * @param mixed $value      Value of `settings.pageTransitions`.
	 * @param bool  $is_enabled Whether pages move with it.
	 */
	public function test_theme_json_can_turn_them_off( $value, bool $is_enabled ): void {
		switch_theme( 'block-theme' );
		add_filter(
			'wp_theme_json_data_theme',
			static fn( $theme_json ) => $theme_json->update_with(
				array(
					'version'  => 3,
					'settings' => array( 'pageTransitions' => $value ),
				)
			)
		);
		wp_clean_theme_json_cache();

		$this->assertSame( $is_enabled, (bool) get_echo( 'wp_print_page_transitions' ) );
	}

	/**
	 * @return array<string, array{ 0: mixed, 1: bool }>
	 */
	public static function data_settings(): array {
		return array(
			'off'       => array( false, false ),
			'on'        => array( true, true ),
			'not valid' => array( 'no', true ),
		);
	}
}
