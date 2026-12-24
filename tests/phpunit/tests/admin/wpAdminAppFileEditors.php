<?php
/**
 * Tests for the editors for files in the admin app.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 *
 * @requires PHP >= 8.4
 */
class Tests_Admin_WpAdminAppFileEditors extends WP_UnitTestCase {

	const SAVE = '<div class="editor-notices"></div><p class="submit"><input type="submit" name="submit" id="submit" class="button button-primary" value="Update File"></p>';

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-screen.php';
	}

	public function tear_down() {
		unset( $GLOBALS['file'], $GLOBALS['plugin'], $GLOBALS['wp_scripts'] );
		parent::tear_down();
	}

	private function read( $html ) {
		return wp_admin_app_read_tool(
			'plugin-editor.php',
			Dom\HTMLDocument::createFromString( "<!DOCTYPE html><body><div class=\"wrap\">$html</div>", LIBXML_NOERROR )->body
		);
	}

	/**
	 * Returns the screen for a file, with the functions of WordPress for the files.
	 *
	 * @param string $save    What is below the code.
	 * @param string $note    What is above the files.
	 * @param string $content The content of the file.
	 */
	private function get_screen( $save = self::SAVE, $note = '', $content = "<?php\necho '&lt;b&gt;';\n" ) {
		$GLOBALS['file']   = 'acme/includes/acme.php';
		$GLOBALS['plugin'] = 'acme/acme.php';
		$files             = get_echo(
			'wp_print_plugin_file_tree',
			array( wp_make_plugin_file_tree( array( 'acme/acme.php', 'acme/includes/acme.php', 'acme/includes/admin/page &.php' ) ) )
		);
		return '<div class="fileedit-sub"><div class="alignleft"><h2>Editing <strong>Acme</strong> (active)</h2> <span>File: acme/includes/acme.php</span></div>
			<div class="alignright"><form action="plugin-editor.php" method="get"><label for="plugin">Select plugin to edit: </label>
				<select name="plugin" id="plugin"><option value="hello.php">Hello &amp; Dolly</option><option value="acme/acme.php" selected="selected">Acme</option></select>
			</form></div></div>
			<div id="templateside"><h2>Plugin Files</h2><ul role="tree">' . $note . '<li role="treeitem"><ul role="group">' . $files . '</ul></li></ul></div>
			<form name="template" id="template" action="plugin-editor.php" method="post">
				<input type="hidden" id="nonce" name="nonce" value="abc">
				<div><label for="newcontent" id="theme-plugin-editor-label">Selected file content:</label>
				<textarea name="newcontent" id="newcontent">' . $content . '</textarea>
				<input type="hidden" name="file" value="acme/includes/acme.php"></div>
				<div id="documentation"><select id="docs-list"><option value="">Function Name…</option><option value="add_filter">add_filter()</option></select></div>'
				. $save . '</form>';
	}

	/**
	 * @covers ::wp_admin_app_read_file_editor
	 * @covers ::wp_admin_app_read_code_form
	 */
	public function test_reads_the_file_and_the_other_plugins() {
		$tool = $this->read( $this->get_screen() );

		$this->assertSame( 'Editing Acme (active)', $tool['description']['text'] );
		$this->assertSame( 'acme/acme.php', $tool['item'] );
		$this->assertSame( 'Select plugin to edit', $tool['picker']['label'] );
		$this->assertSame( 'Hello & Dolly', $tool['picker']['elements'][0]['label'] );
		$this->assertSame( 'acme/includes/acme.php', $tool['path'] );
		$this->assertSame( "<?php\necho '<b>';\n", $tool['editor']['content'] );
		$this->assertSame( array( array( 'nonce', 'abc' ), array( 'file', 'acme/includes/acme.php' ) ), $tool['editor']['fields'] );
		$this->assertSame( 'Update File', $tool['editor']['submit'] );
		$this->assertNull( $tool['editor']['readOnly'] );
		$this->assertSame( array( 'add_filter' ), $tool['editor']['functions'] );
		$this->assertNull( $tool['warning'] );
	}

	/**
	 * @covers ::wp_admin_app_read_file_tree
	 */
	public function test_reads_the_files_in_folders() {
		$this->assertSame(
			array(
				array(
					'name' => 'acme.php',
					'path' => 'acme/acme.php',
				),
				array(
					'name'  => 'includes',
					'files' => array(
						array(
							'name' => 'acme.php',
							'path' => 'acme/includes/acme.php',
						),
						array(
							'name'  => 'admin',
							'files' => array(
								array(
									'name' => 'page &.php',
									'path' => 'acme/includes/admin/page &.php',
								),
							),
						),
					),
				),
			),
			$this->read( $this->get_screen() )['files']
		);
	}

	/**
	 * @covers ::wp_admin_app_sort_file_tree
	 */
	public function test_sorts_the_files_of_a_plugin() {
		$to_files = static fn( ...$names ) => array_map( static fn( $name ) => array( 'name' => $name ), $names );
		$folder   = array(
			'name'  => 'includes',
			'files' => $to_files( 'part-10.php', 'part-9.php' ),
		);
		$sorted   = wp_admin_app_sort_file_tree( array( $folder, ...$to_files( 'uninstall.php', 'Acme.php' ) ) );

		$this->assertSame( array( 'Acme.php', 'uninstall.php', 'includes' ), array_column( $sorted, 'name' ) );
		$this->assertSame( array( 'part-9.php', 'part-10.php' ), array_column( $sorted[2]['files'], 'name' ) );
	}

	/**
	 * @covers ::wp_admin_app_read_code_form
	 */
	public function test_a_file_that_is_not_writable_says_so() {
		$editor = $this->read( $this->get_screen( '<p>You need to make this file writable. See <a href="https://example.org/">Permissions</a>.</p>' ) )['editor'];

		$this->assertNull( $editor['submit'] );
		$this->assertStringStartsWith( 'You need to make this file writable.', $editor['readOnly'] );
	}

	/**
	 * @covers ::wp_admin_app_read_file_warning
	 */
	public function test_has_the_warnings() {
		$tool = $this->read(
			$this->get_screen(
				'<div class="editor-notices"><div class="notice notice-warning"><p><strong>Warning:</strong> It is active.</p></div></div><p class="submit"><input type="submit" value="Update File"></p>',
				'<li class="howto">This child theme inherits from <a href="theme-editor.php?theme=parent">Parent</a>.</li>'
			) . '<div id="file-editor-warning"><div class="file-editor-warning-message"><h1>Heads up!</h1><p>Be careful.</p></div>
				<p><a class="file-editor-warning-go-back" href="https://example.org/wp-admin/">Go back</a><button class="file-editor-warning-dismiss">I understand</button></p></div>'
		);

		$this->assertSame( array( '<strong>Warning:</strong> It is active.' ), $tool['editor']['notices'] );
		$this->assertStringContainsString( 'This child theme inherits from <a', $tool['note'] );
		$this->assertSame(
			array(
				'title'   => 'Heads up!',
				'texts'   => array( 'Be careful.' ),
				'back'    => array(
					'label' => 'Go back',
					'url'   => 'https://example.org/wp-admin/',
				),
				'confirm' => 'I understand',
				'pointer' => 'plugin_editor_notice',
			),
			$tool['warning']
		);
	}

	/**
	 * @covers ::wp_admin_app_get_code_editor_settings
	 */
	public function test_has_the_settings_of_the_code_editor() {
		$this->assertNull( $this->read( $this->get_screen() )['editor']['codeEditor'] );

		// As in `plugin-editor.php`.
		$settings = array(
			'codeEditor' => array(
				'codemirror' => array(
					'mode'  => 'php',
					'extra' => array(),
				),
			),
		);
		wp_enqueue_script( 'wp-theme-plugin-editor' );
		wp_add_inline_script( 'wp-theme-plugin-editor', sprintf( 'jQuery( function( $ ) { wp.themePluginEditor.init( $( "#template" ), %s ); } )', wp_json_encode( $settings, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) ) );
		wp_add_inline_script( 'wp-theme-plugin-editor', 'wp.themePluginEditor.themeOrPlugin = "plugin";' );

		$this->assertSame( 'php', $this->read( $this->get_screen() )['editor']['codeEditor']->codemirror->mode );
	}

	/**
	 * @covers ::wp_admin_app_read_file_editor
	 */
	public function test_a_screen_without_plugins_keeps_its_markup() {
		$this->assertNull( $this->read( '<h1>Edit Plugins</h1><p>No plugins are currently available.</p>' ) );
	}
}
