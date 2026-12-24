<?php
/**
 * Tests that the import map of an admin page comes before all modules. Firefox ignores it otherwise.
 *
 * @package WordPress
 * @subpackage Script Modules
 *
 * @group script-modules
 * @group admin
 *
 * @covers WP_Script_Modules::hold_page_for_import_map
 * @covers WP_Script_Modules::print_import_map
 */
class Script_Modules_ImportMapOrder_Test extends WP_UnitTestCase {

	protected ?WP_Script_Modules $original_script_modules;
	protected ?WP_Scripts $original_scripts;

	public function set_up() {
		global $wp_script_modules, $wp_scripts;
		parent::set_up();
		// Other tests can have scripts with modules.
		$this->original_scripts        = $wp_scripts;
		$wp_scripts                    = null;
		$this->original_script_modules = $wp_script_modules;
		$wp_script_modules             = new WP_Script_Modules();
		wp_register_script_module( 'dependency', '/dependency.js' );
		wp_register_script_module( 'other', '/other.js' );
	}

	public function tear_down() {
		$GLOBALS['wp_script_modules'] = $this->original_script_modules;
		$GLOBALS['wp_scripts']        = $this->original_scripts;
		parent::tear_down();
	}

	/**
	 * Returns the import maps, the modules and the links to modules of a page, in their order.
	 *
	 * @param string $html The page.
	 * @return array[] The `type` of each, and the `imports` of an import map.
	 */
	private function get_modules( string $html ): array {
		$modules   = array();
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag() ) {
			$type = 'LINK' === $processor->get_tag() ? $processor->get_attribute( 'rel' ) : $processor->get_attribute( 'type' );
			if ( 'importmap' === $type ) {
				$modules[] = array( $type, array_keys( json_decode( $processor->get_modifiable_text(), true )['imports'] ) );
			} elseif ( 'module' === $type || 'modulepreload' === $type ) {
				$modules[] = array( $type );
			}
		}
		return $modules;
	}

	/**
	 * Runs a part of a page, and returns what the browser gets.
	 *
	 * @param callable $callback Prints the part.
	 * @return string The HTML.
	 */
	private function get_page( callable $callback ): string {
		$level = ob_get_level();
		ob_start();
		$callback();
		while ( ob_get_level() > $level + 1 ) {
			ob_end_flush();
		}
		return ob_get_clean();
	}

	/**
	 * It loads the file of a screen, so it needs a process of its own.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_an_admin_page_has_its_import_map_before_all_modules() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'tools_page_acme' );
		remove_all_actions( 'admin_print_footer_scripts' );
		wp_script_modules()->add_hooks();
		add_action(
			'admin_head',
			static function () {
				echo '<script type="module" src="/early.js"></script>';
			}
		);

		define( 'WP_ADMIN', true );
		$html = $this->get_page(
			static function () {
				global $title, $hook_suffix, $current_screen, $wp_locale, $pagenow, $update_title, $total_update_count, $parent_file, $typenow, $menu, $submenu, $_wp_submenu_nopriv, $_wp_real_parent_file, $_wp_menu_nopriv, $_registered_pages, $_parent_pages, $wp_version;
				$title       = 'Acme';
				$hook_suffix = 'tools_page_acme';
				$menu        = array();
				$submenu     = array();
				require ABSPATH . 'wp-admin/admin-header.php';
				// What React prints for the code of an app.
				echo '<link rel="modulepreload" href="/app.js"/>';
				// A widget that nobody knew of before.
				wp_enqueue_script_module( 'late', '/late.js', array( 'dependency' ) );
				require ABSPATH . 'wp-admin/admin-footer.php';
			}
		);

		$modules = $this->get_modules( $html );
		$this->assertSame( 'importmap', $modules[0][0] );
		$this->assertContains( 'dependency', $modules[0][1] );
		$this->assertSame( array( 'module', 'modulepreload' ), array_column( array_slice( $modules, 1, 2 ), 0 ) );
		$this->assertCount( 1, array_keys( array_column( $modules, 0 ), 'importmap', true ) );
		$this->assertStringStartsWith( '<!DOCTYPE html>', $html );
		$this->assertStringEndsWith( '</html>', trim( $html ) );
	}

	/**
	 * @dataProvider data_starts
	 *
	 * @param string $start What the page starts with.
	 * @param string $first What the browser gets first.
	 */
	public function test_a_page_shows_until_its_first_module( string $start, string $first ) {
		$chunks = array();
		ob_start(
			static function ( $chunk ) use ( &$chunks ) {
				$chunks[] = $chunk;
				return '';
			},
			1
		);
		wp_script_modules()->hold_page_for_import_map();
		echo $start;
		wp_script_modules()->show_page_until_first_module();
		wp_enqueue_script_module( 'late', '/late.js', array( 'dependency' ) );
		echo '<link rel="modulepreload" href="/app.js">';
		wp_script_modules()->print_import_map();
		ob_end_clean();

		$this->assertStringStartsWith( $first, $chunks[0] );
		$this->assertSame( array( 'importmap', array( 'dependency' ) ), $this->get_modules( implode( '', $chunks ) )[0] );
	}

	public static function data_starts(): array {
		return array(
			'without a module' => array( '<nav>Menu</nav>', '<nav>' ),
			'with a module'    => array( "<script src='/early.js' type='module'></script>", '<script id="wp-importmap"' ),
		);
	}

	public function test_a_page_that_shows_early_has_everything_that_is_registered() {
		$html = $this->get_page(
			static function () {
				wp_script_modules()->hold_page_for_import_map();
				echo '<p>Updating…</p>';
				ob_flush();
				wp_enqueue_script_module( 'late', '/late.js', array( 'dependency', 'unknown' ) );
				wp_register_script_module( 'unknown', '/unknown.js' );
				wp_script_modules()->print_import_map();
				echo '<p>Done</p>';
			}
		);

		$this->assertSame(
			array(
				array( 'importmap', array( 'dependency', 'other' ) ),
				// Most browsers add it to the first one.
				array( 'importmap', array( 'unknown' ) ),
			),
			$this->get_modules( $html )
		);
		$this->assertStringContainsString( '<p>Done</p>', $html );
	}

	public function test_the_buffer_of_a_plugin_stays_around_the_rest_of_the_page() {
		$html = $this->get_page(
			static function () {
				wp_script_modules()->hold_page_for_import_map();
				ob_start( static fn ( $part ) => strtoupper( $part ) );
				echo 'a<link rel="modulepreload" href="/app.js">';
				wp_enqueue_script_module( 'late', '/late.js', array( 'dependency' ) );
				wp_script_modules()->print_import_map();
				echo 'b';
			}
		);

		$this->assertStringContainsString( 'A<LINK REL="MODULEPRELOAD" HREF="/APP.JS">B', $html );
		$this->assertSame( array( 'importmap', array( 'dependency' ) ), $this->get_modules( $html )[0] );
	}

	public function test_the_import_map_of_a_plugin_is_in_the_first_one() {
		$html = $this->get_page(
			static function () {
				wp_script_modules()->hold_page_for_import_map();
				echo '<script type="importmap">{"imports":{"vue":"/vue.js","dependency":"/theirs.js"},"scopes":{"/a/":{"b":"/b.js"}}}</script>';
				wp_enqueue_script_module( 'late', '/late.js', array( 'dependency', 'other' ) );
				wp_script_modules()->print_import_map();
			}
		);

		$processor = new WP_HTML_Tag_Processor( $html );
		$processor->next_tag( 'SCRIPT' );
		$import_map = json_decode( $processor->get_modifiable_text(), true );
		$this->assertSame( array( 'dependency', 'other', 'vue' ), array_keys( $import_map['imports'] ) );
		$this->assertSame( '/theirs.js', $import_map['imports']['dependency'] );
		$this->assertSame( array( '/a/' => array( 'b' => '/b.js' ) ), $import_map['scopes'] );
	}

	public function test_a_page_that_is_thrown_away_has_a_normal_import_map() {
		$html = $this->get_page(
			static function () {
				wp_script_modules()->hold_page_for_import_map();
				echo 'Thrown away';
				ob_end_clean();
				wp_enqueue_script_module( 'late', '/late.js', array( 'dependency' ) );
				wp_script_modules()->print_import_map();
			}
		);

		$this->assertStringNotContainsString( 'Thrown away', $html );
		$this->assertSame( array( array( 'importmap', array( 'dependency' ) ) ), $this->get_modules( $html ) );
	}
}
