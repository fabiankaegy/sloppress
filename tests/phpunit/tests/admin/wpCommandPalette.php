<?php
/**
 * Tests for the command palette on the screens of the admin app.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 */
class Tests_Admin_WpCommandPalette extends WP_UnitTestCase {

	public static function wpSetUpBeforeClass() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	/**
	 * Returns what the end of a screen has: the scripts of the page, and those that wait with the palette.
	 *
	 * @param callable $enqueue Adds the scripts of a plugin.
	 * @return string[] The HTML of both.
	 */
	private function get_footer( $enqueue ) {
		$wp_scripts            = $GLOBALS['wp_scripts'] ?? null;
		$GLOBALS['wp_scripts'] = null;
		remove_all_actions( 'admin_print_footer_scripts' );
		add_action( 'admin_print_footer_scripts', '_wp_footer_scripts' );
		wp_enqueue_command_palette_assets();
		$enqueue();
		get_echo( 'wp_print_command_palette_loader' );
		$html                  = get_echo( 'do_action', array( 'admin_print_footer_scripts' ) );
		$GLOBALS['wp_scripts'] = $wp_scripts;
		return explode( '<template class="wp-command-palette-scripts">', $html ) + array( '', '' );
	}

	/**
	 * @covers ::wp_print_command_palette_loader
	 * @covers ::wp_print_command_palette_scripts
	 */
	public function test_its_scripts_do_not_run_with_the_page() {
		list( $page, $palette ) = $this->get_footer(
			static function () {
				wp_enqueue_script( 'wp-data' );
				wp_add_inline_script( 'wp-commands', 'inlineOfAPlugin();' );
			}
		);

		$this->assertStringContainsString( 'id="wp-data-js"', $page );
		$this->assertStringNotContainsString( 'id="wp-core-data-js"', $page );
		$this->assertStringNotContainsString( 'id="wp-data-js"', $palette, 'The page has it already.' );
		$this->assertStringContainsString( 'id="wp-core-data-js"', $palette );
		$this->assertStringContainsString( 'inlineOfAPlugin();', $palette );
		$this->assertStringContainsString( 'wp.coreCommands.initializeCommandPalette(', $palette );
	}

	/**
	 * @covers ::wp_print_command_palette_scripts
	 * @covers ::_wp_script_adds_commands
	 */
	public function test_scripts_that_add_commands_wait_too() {
		list( $page, $palette ) = $this->get_footer(
			static function () {
				wp_register_script( 'acme-library', '/library.js', array( 'wp-commands' ), '1', true );
				wp_enqueue_script( 'acme-commands', '/commands.js', array( 'acme-library' ), '1', true );
				wp_localize_script( 'acme-commands', 'acme', array( 'a' => 'b' ) );
				// It does something on the screen.
				wp_enqueue_script( 'acme-screen', '/screen.js', array( 'wp-core-data' ), '1', true );
			}
		);

		$this->assertMatchesRegularExpression( '/id="wp-core-data-js".*id="acme-screen-js"/s', $page );
		$this->assertStringNotContainsString( 'id="wp-commands-js"', $page );
		$this->assertStringNotContainsString( 'acme-commands', $page );
		$this->assertStringNotContainsString( 'id="wp-core-data-js"', $palette );
		$this->assertMatchesRegularExpression( '/id="wp-commands-js".*id="acme-library-js".*id="acme-commands-js-extra".*id="acme-commands-js"/s', $palette );
	}

	/**
	 * @covers ::wp_print_command_palette_scripts
	 */
	public function test_a_script_gets_what_it_depends_on() {
		list( $page, $palette ) = $this->get_footer(
			static function () {
				// The editor of core depends on the palette.
				wp_enqueue_script( 'acme-editor', '/editor.js', array( 'wp-editor' ), '1', true );
			}
		);
		$this->assertMatchesRegularExpression( '/id="wp-commands-js".*id="acme-editor-js"/s', $page );
		$this->assertStringContainsString( 'id="wp-core-commands-js"', $palette );

		list( , $palette ) = $this->get_footer(
			static function () {
				wp_register_script( 'acme-last', '/last.js', array( 'wp-core-data' ), '1', true );
				add_action( 'admin_print_footer_scripts', static fn() => wp_print_scripts( 'acme-last' ), 99 );
			}
		);
		$this->assertMatchesRegularExpression( '/<\/template>.*id="wp-core-data-js".*id="acme-last-js"/s', $palette );
	}

	/**
	 * @covers ::wp_print_command_palette_loader
	 */
	public function test_a_plugin_can_remove_the_palette() {
		list( $page, $palette ) = $this->get_footer( static fn() => wp_dequeue_script( 'wp-core-commands' ) );
		$this->assertStringNotContainsString( 'wp-core-commands-js', $page . $palette );
	}
}
