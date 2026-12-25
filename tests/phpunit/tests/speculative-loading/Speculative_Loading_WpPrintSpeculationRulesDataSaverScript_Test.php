<?php
/**
 * Tests for the wp_print_speculation_rules_data_saver_script() function.
 *
 * @package WordPress
 * @subpackage Speculative Loading
 */

/**
 * @group speculative-loading
 * @covers ::wp_print_speculation_rules_data_saver_script
 */
class Speculative_Loading_WpPrintSpeculationRulesDataSaverScript_Test extends WP_UnitTestCase {

	public function test_it_comes_after_the_rules(): void {
		$this->assertGreaterThan(
			has_action( 'wp_footer', 'wp_print_speculation_rules' ),
			has_action( 'wp_footer', 'wp_print_speculation_rules_data_saver_script' )
		);
	}

	public function test_it_removes_the_rules(): void {
		$this->set_permalink_structure( '/%postname%/' );

		$output = get_echo( 'wp_print_speculation_rules_data_saver_script' );

		$this->assertStringContainsString( 'saveData', $output );
	}

	public function test_it_is_not_there_without_rules(): void {
		add_filter( 'wp_speculation_rules_configuration', '__return_null' );

		$this->assertSame( '', get_echo( 'wp_print_speculation_rules_data_saver_script' ) );
	}
}
