<?php
/**
 * Tests for the updates in the admin app.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 *
 * @requires PHP >= 8.4
 */
class Tests_Admin_WpAdminAppUpdates extends WP_UnitTestCase {

	const CHECKED = '<p class="update-last-checked">Last checked on Monday. <a href="update-core.php?force-check=1">Check again.</a></p>';

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-screen.php';
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		wp_cache_delete( 'plugins', 'plugins' );
		parent::tear_down();
	}

	private function read( $content ) {
		$html = '<div class="wrap"><p>Updates may take several minutes.</p><h2 class="wp-current-version">Current version: 7.3</h2>' . self::CHECKED . $content . '</div>';
		return wp_admin_app_read_tool(
			'update-core.php',
			Dom\HTMLDocument::createFromString( "<!DOCTYPE html><body>$html", LIBXML_NOERROR )->body
		);
	}

	/**
	 * Adds a plugin with an update.
	 *
	 * @param array $update What is different about the update.
	 */
	private function add_plugin_update( $update = array() ) {
		$plugin = array_fill_keys( array( 'PluginURI', 'Description', 'Author', 'AuthorURI', 'TextDomain', 'DomainPath', 'RequiresWP', 'RequiresPHP', 'UpdateURI', 'Title', 'AuthorName' ), '' );
		wp_cache_set(
			'plugins',
			array(
				'' => array(
					'acme/acme.php' => array(
						'Name'    => 'Acme &amp; Co',
						'Version' => '1.0',
						'Network' => false,
					) + $plugin,
				),
			),
			'plugins'
		);
		add_filter(
			'site_transient_update_plugins',
			static fn() => (object) array(
				'response' => array(
					'acme/acme.php' => (object) ( $update + array(
						'slug'        => 'acme',
						'plugin'      => 'acme/acme.php',
						'new_version' => '2.0',
					) ),
				),
			)
		);
	}

	private function get_plugins_form( $row ) {
		return '<h2>Plugins</h2><p>The following plugins have new versions available.</p>
			<form method="post" action="update-core.php?action=do-plugin-upgrade" name="upgrade-plugins" class="upgrade">
				<input type="hidden" name="_wpnonce" value="abc">
				<table class="widefat updates-table"><thead><tr><td></td></tr></thead><tbody class="plugins"><tr>' . $row . '</tr></tbody></table>
			</form>';
	}

	/**
	 * @covers ::wp_admin_app_read_updates_screen
	 */
	public function test_other_pages_keep_their_markup() {
		$body = Dom\HTMLDocument::createFromString( '<!DOCTYPE html><body><div class="wrap"><h1>Update Plugins</h1><iframe></iframe></div>', LIBXML_NOERROR )->body;

		$this->assertNull( wp_admin_app_read_tool( 'update-core.php', $body ) );
		$this->assertNotNull( $body->querySelector( 'iframe' ) );
	}

	/**
	 * @covers ::wp_admin_app_read_updates_screen
	 * @covers ::wp_admin_app_read_updates
	 */
	public function test_lists_without_updates_are_empty() {
		$tool = $this->read( '<h2>Plugins</h2><p>Your plugins are all up to date.</p><h2>Acme</h2><p>Two add-ons.</p>' );

		$this->assertSame( 'Current version: 7.3', $tool['version'] );
		$this->assertSame( 'update-core.php?force-check=1', $tool['checkUrl'] );
		$this->assertStringStartsWith( 'Last checked on Monday.', $tool['description']['text'] );
		$this->assertSame( array(), $tool['plugins']['items'] );
		$this->assertNull( $tool['themes'], 'The user can not update themes.' );
		$this->assertNull( $tool['core'], 'The user can not update WordPress.' );
		$this->assertSame( array( 'Acme' ), wp_list_pluck( $tool['sections'], 'title' ) );
	}

	/**
	 * @covers ::wp_admin_app_read_core_updates
	 * @covers ::wp_admin_app_read_core_update
	 */
	public function test_reads_the_updates_of_wordpress() {
		$tool = $this->read(
			'<p class="auto-update-status">This site updates itself. <a href="update-core.php?core-major-auto-updates-saved=disabled" class="core-auto-update-settings-link">Switch it off.</a></p>
			<p>From a plugin</p>
			<h2 class="response">An updated version of WordPress is available.</h2>
			<div class="notice notice-warning inline"><p>Make a <a href="#">backup</a>.</p></div>
			<ul class="core-updates"><li><p>You can update.</p>
				<form method="post" action="update-core.php?action=do-core-upgrade" name="upgrade" class="upgrade">
					<input type="hidden" name="_wpnonce" value="abc"><input name="version" value="99.0" type="hidden"><input name="locale" value="en_US" type="hidden">
					<p><input type="submit" name="upgrade" id="upgrade" class="button button-primary" value="Update to version 99.0">&nbsp;<input type="submit" name="dismiss" class="button" value="Hide this update"></p>
				</form></li></ul>
			<p>Your site will be in maintenance mode.</p>'
		);
		$core = $tool['core'];

		$this->assertSame( 'An updated version of WordPress is available.', $core['title'] );
		$this->assertSame( 'Make a <a href="#">backup</a>.', $core['warning'] );
		$this->assertSame( 'Your site will be in maintenance mode.', $core['note'] );
		$this->assertSame( 'This site updates itself.', $core['autoUpdates']['status'] );
		$this->assertSame( 'Switch it off.', $core['autoUpdates']['change']['label'] );
		$this->assertTrue( $core['autoUpdates']['isMore'] );
		$this->assertStringContainsString( 'From a plugin', $tool['parts']['auto-updates'] );
		$this->assertCount( 1, $core['offers'] );
		$this->assertSame( array( 'You can update.' ), $core['offers'][0]['texts'] );
		$this->assertSame( 'Update to version 99.0', $core['offers'][0]['submit'] );
		$this->assertTrue( $core['offers'][0]['isMain'] );
		$this->assertContains( array( 'version', '99.0' ), $core['offers'][0]['fields'] );
		$this->assertSame( 'dismiss', $core['offers'][0]['toggle']['name'] );
		$this->assertSame( '99.0 en_US', $core['offers'][0]['id'], 'It is the same after the next request.' );
		$this->assertSame( array(), $tool['sections'], 'Nothing is left for a plugin.' );
	}

	/**
	 * @covers ::wp_admin_app_read_updates
	 * @covers ::wp_admin_app_get_updates
	 * @covers ::wp_admin_app_read_update_notes
	 */
	public function test_reads_the_update_of_a_plugin() {
		$this->add_plugin_update( array( 'upgrade_notice' => '<p>New &amp; fast</p>' ) );

		$tool = $this->read(
			$this->get_plugins_form(
				'<td class="check-column"><input type="checkbox" name="checked[]" value="acme/acme.php"></td>
				<td class="plugin-title"><p><strong>Acme &amp; Co</strong> You have version 1.0 installed. Update to 2.0. <a href="#">View version 2.0 details</a>.<br>Compatibility with WordPress 7.3: Yes<br>Compatibility with WordPress 7.4: Not tested | Automatic update scheduled in 2 hours.<br>New &amp; fast</p></td>'
			)
		);
		$item = $tool['plugins']['items'][0];

		$this->assertSame( array( array( '_wpnonce', 'abc' ) ), $tool['plugins']['fields'] );
		$this->assertSame( 'acme/acme.php', $item['id'] );
		$this->assertSame( 'Acme & Co', $item['name'] );
		$this->assertSame( array( '1.0', '2.0' ), array( $item['version'], $item['newVersion'] ) );
		$this->assertTrue( $item['canUpdate'] );
		$this->assertNull( $item['problem'] );
		$this->assertSame( 'New & fast', $item['notice'] );
		$this->assertSame( 'Automatic update scheduled in 2 hours.', $item['autoUpdate'] );
		$this->assertSame( array( 'Compatibility with WordPress 7.3: Yes', 'Compatibility with WordPress 7.4: Not tested' ), $item['notes'] );
		$this->assertNull( $item['part'] );
		$this->assertArrayNotHasKey( 'message', $item );
	}

	/**
	 * @covers ::wp_admin_app_read_update_notes
	 */
	public function test_an_update_that_does_not_work_here_says_why() {
		$this->add_plugin_update();

		$tool = $this->read(
			$this->get_plugins_form(
				'<td class="check-column"></td>
				<td class="plugin-title"><p><strong>Acme</strong> You have version 1.0 installed.<br>Compatibility with WordPress 7.3: Yes<br>This update does not work with your version of PHP. <a href="#">Learn more</a>.</p></td>'
			)
		);
		$item = $tool['plugins']['items'][0];

		$this->assertFalse( $item['canUpdate'] );
		$this->assertSame( 'This update does not work with your version of PHP. <a href="#">Learn more</a>.', $item['problem'] );
		$this->assertSame( array( 'Compatibility with WordPress 7.3: Yes' ), $item['notes'] );
	}

	/**
	 * Plugins close the paragraph around their message, to start their own.
	 *
	 * @covers ::wp_admin_app_get_plugin_update_message
	 */
	public function test_shows_what_a_plugin_says_about_its_update() {
		$this->add_plugin_update();
		$args = array();
		add_action(
			'in_plugin_update_message-acme/acme.php',
			static function ( $plugin, $update ) use ( &$args ) {
				$args = array( $plugin['Version'], $plugin['new_version'], $update->new_version );
				echo '</p><p class="acme">Renew your license.';
			},
			10,
			2
		);

		$tool = $this->read(
			$this->get_plugins_form( '<td><input type="checkbox"></td><td class="plugin-title"><p><strong>Acme</strong> You have version 1.0 installed.</p></td>' )
		);

		$this->assertSame( array( '1.0', '2.0', '2.0' ), $args );
		$this->assertSame( 'plugin-update-acme/acme.php', $tool['plugins']['items'][0]['part'] );
		$this->assertSame( '<p class="acme">Renew your license.</p>', $tool['parts']['plugin-update-acme/acme.php'] );
	}

	/**
	 * The script of WordPress needs the dialog for the credentials.
	 *
	 * @covers ::wp_admin_app_read_updates_screen
	 */
	public function test_has_the_dialog_for_credentials() {
		$this->assertArrayNotHasKey( 'credentials', $this->read( '' )['parts'] );
		add_filter( 'filesystem_method', static fn() => 'ftpext' );
		$tool = $this->read( '' );

		$this->assertStringContainsString( 'request-filesystem-credentials-dialog', $tool['parts']['credentials'] );
	}

	/**
	 * Reads what `update.php` printed.
	 *
	 * @param string $content The content after the title.
	 * @param mixed  $result  What the installation returned.
	 * @return array|null The data for the component.
	 */
	private function read_installation( $content, $result ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		$GLOBALS['upgrader']               = new Theme_Upgrader( new Theme_Installer_Skin() );
		$GLOBALS['upgrader']->skin->result = $result;
		$tool                              = wp_admin_app_read_tool(
			'update.php',
			Dom\HTMLDocument::createFromString( "<!DOCTYPE html><meta charset=\"utf-8\"><body><div class=\"wrap\">$content</div>", LIBXML_NOERROR )->body
		);
		unset( $GLOBALS['upgrader'] );
		return $tool;
	}

	/**
	 * @covers ::wp_admin_app_read_installation
	 * @covers ::wp_admin_app_read_installation_actions
	 */
	public function test_says_that_an_installation_worked() {
		$tool = $this->read_installation(
			'<p>Unpacking the package&#8230;</p>
			<p>Theme installed successfully.</p>
			<script>wp.updates.decrementCount( "theme" );</script>
			<p>
				<a href="customize.php?theme=acme" class="load-customize"><span aria-hidden="true">Live Preview</span><span class="screen-reader-text">Live Preview “Acme”</span></a> |
				<a href="themes.php?action=activate&amp;_wpnonce=1" class="activatelink"><span aria-hidden="true">Activate</span><span class="screen-reader-text">Activate “Acme”</span></a>
			</p>',
			array( 'destination_name' => 'acme' )
		);
		$this->assertSame( 'done', $tool['status'] );
		$this->assertSame( 'Theme installed successfully.', $tool['title'] );
		$this->assertSame( array( 'Unpacking the package…' ), $tool['steps'] );
		$this->assertSame(
			array(
				'label'       => 'Activate',
				'name'        => 'Activate “Acme”',
				'url'         => 'themes.php?action=activate&_wpnonce=1',
				'isPrimary'   => true,
				'isChange'    => true,
				'isReplacing' => false,
			),
			$tool['actions'][0]
		);
		$this->assertSame( 'Live Preview', $tool['actions'][1]['label'] );
		$this->assertFalse( $tool['actions'][1]['isChange'] );
		// The script still runs, but there is nothing to see.
		$this->assertSame( array( 'rest' ), array_keys( $tool['parts'] ) );
	}

	/**
	 * @covers ::wp_admin_app_read_installation
	 */
	public function test_says_why_an_installation_failed() {
		$tool = $this->read_installation(
			'<p>The package could not be installed.</p><p>Theme installation failed.</p><p><a href="themes.php">Go to Themes page</a></p>',
			new WP_Error( 'no' )
		);
		$this->assertSame( 'failed', $tool['status'] );
		$this->assertSame( 'Theme installation failed.', $tool['title'] );
		$this->assertSame( array( 'The package could not be installed.' ), $tool['steps'] );
	}

	/**
	 * @covers ::wp_admin_app_read_installation
	 */
	public function test_asks_before_an_upload_replaces_a_theme() {
		$tool = $this->read_installation(
			'<p>Unpacking the package&#8230;</p>
			<h2 class="update-from-upload-heading">This theme is already installed.</h2>
			<table class="update-from-upload-comparison"><tbody><tr><td>Version</td><td>1.0</td><td>2.0</td></tr></tbody></table>
			<p class="update-from-upload-notice">Be sure to <a href="https://example.com">back up</a> first.</p>
			<p class="update-from-upload-expired hidden">The uploaded file has expired.</p>
			<p class="update-from-upload-actions"><a class="button button-primary update-from-upload-overwrite" href="update.php?overwrite=update-theme&amp;_wpnonce=1">Replace</a> <a class="button" href="update.php?_wpnonce=2">Cancel</a></p>',
			new WP_Error( 'folder_exists' )
		);
		$this->assertSame( 'question', $tool['status'] );
		$this->assertSame( 'This theme is already installed.', $tool['title'] );
		$this->assertSame( 'The uploaded file has expired.', $tool['expired'] );
		$this->assertSame( array( true, false ), array_column( $tool['actions'], 'isReplacing' ) );
		$this->assertStringContainsString( '<table', $tool['parts']['content'] );
		$this->assertStringContainsString( 'back up', $tool['parts']['content'] );
	}

	/**
	 * @covers ::wp_admin_app_read_installation
	 */
	public function test_leaves_the_form_for_credentials_as_it_is() {
		$this->assertNull( $this->read_installation( '<form><input name="hostname"></form>', false ) );
	}
}
