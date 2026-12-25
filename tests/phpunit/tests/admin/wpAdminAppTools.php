<?php
/**
 * Tests for the screens of the Tools menu in the admin app.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 *
 * @requires PHP >= 8.4
 */
class Tests_Admin_WpAdminAppTools extends WP_UnitTestCase {

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-screen.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-debug-data.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter(
			'pre_http_request',
			static function () {
				return array(
					'headers'  => array(),
					'body'     => '',
					'response' => array( 'code' => 503 ),
				);
			}
		);
	}

	public function tear_down() {
		unset( $_GET['tab'], $GLOBALS['submenu'], $GLOBALS['_parent_pages'], $GLOBALS['wp_scripts'], $GLOBALS['hook_suffix'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Has the menu of the tools, as `menu.php` creates it.
	 */
	private function add_menu() {
		$GLOBALS['submenu'] = array(
			'tools.php' => array(
				5  => array( 'Available Tools', 'edit_posts', 'tools.php' ),
				10 => array( 'Import', 'import', 'import.php' ),
				15 => array( 'Export', 'export', 'export.php' ),
				25 => array( 'Export Personal Data', 'export_others_personal_data', 'export-personal-data.php' ),
				30 => array( 'Erase Personal Data', 'erase_others_personal_data', 'erase-personal-data.php' ),
				40 => array( 'Acme', 'edit_posts', 'acme' ),
			),
		);
	}

	/**
	 * @covers ::wp_admin_app_join_tools
	 * @covers ::wp_admin_app_get_joined_tool
	 * @covers ::wp_admin_app_filter_tool_submenu
	 */
	public function test_two_tools_share_a_screen_and_an_item_of_the_menu() {
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		$this->add_menu();
		$this->assertNull( wp_admin_app_get_joined_tool( 'export.php' ) );

		wp_admin_app_join_tools();
		$items = $GLOBALS['submenu']['tools.php'];
		$this->assertSame( array( 'Available Tools', 'Import and export', 'Export', 'Personal data', 'Erase Personal Data', 'Acme' ), array_values( wp_list_pluck( $items, 0 ) ) );
		// Everything that reads the menu still finds the other one.
		$this->assertSame( 'hide-if-js', $items[15][4] );
		$this->assertSame( 'hide-if-js', $items[30][4] );
		$this->assertArrayNotHasKey( 4, $items[40] );

		$this->assertSame( array( 'import.php', 'export.php' ), array_keys( wp_admin_app_get_joined_tool( 'export.php' )['tabs'] ) );
		$this->assertNull( wp_admin_app_get_joined_tool( 'site-health.php' ) );
		$this->assertSame( 'import.php', apply_filters( 'submenu_file', 'export.php', 'tools.php' ) );
		$this->assertSame( 'acme', apply_filters( 'submenu_file', 'acme', 'tools.php' ) );
		$pagenow            = $GLOBALS['pagenow'] ?? null;
		$GLOBALS['pagenow'] = 'export.php';
		$marked             = array( apply_filters( 'submenu_file', null, 'tools.php' ), apply_filters( 'submenu_file', '', 'tools.php' ) );
		$GLOBALS['pagenow'] = $pagenow;
		$this->assertSame( array( 'import.php', 'import.php' ), $marked );

		$overview = wp_admin_app_read_tools( $this->parse( '<div class="wrap"></div>' ) );
		$this->assertSame( array( 'Import and export', 'Personal data', 'Acme' ), wp_list_pluck( $overview['items'], 'title' ) );
	}

	/**
	 * @covers ::wp_admin_app_join_tools
	 */
	public function test_a_tool_stays_alone_without_the_other_one() {
		// A user who can only export.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		wp_get_current_user()->add_cap( 'export' );
		$this->add_menu();
		$before = $GLOBALS['submenu'];
		wp_admin_app_join_tools();
		$this->assertSame( $before, $GLOBALS['submenu'] );
		$this->assertNull( wp_admin_app_get_joined_tool( 'export.php' ) );
	}

	/**
	 * @covers ::wp_admin_app_join_tools
	 */
	public function test_a_classic_screen_keeps_its_item() {
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		add_filter( 'admin_app_screens', static fn( $screens ) => array_diff_key( $screens, array( 'export.php' => true ) ) );
		$this->add_menu();
		wp_admin_app_join_tools();
		$this->assertSame( 'Import', $GLOBALS['submenu']['tools.php'][10][0] );
		$this->assertSame( 'Personal data', $GLOBALS['submenu']['tools.php'][25][0] );
	}

	private function parse( $html ) {
		return Dom\HTMLDocument::createFromString( "<!DOCTYPE html><body>$html", LIBXML_NOERROR )->body;
	}

	/**
	 * @covers ::wp_admin_app_read_tool
	 */
	public function test_only_the_tools_have_data() {
		$this->assertNull( wp_admin_app_read_tool( 'users.php', $this->parse( '' ) ) );
		$this->assertNull( wp_admin_app_read_tool( 'options-privacy.php', $this->parse( '' ) ) );

		// Only the plugin knows what is in its tab.
		$_GET['tab'] = 'acme';
		$this->assertNull( wp_admin_app_read_tool( 'site-health.php', $this->parse( '' ) ) );
		$this->assertSame( array(), wp_admin_app_get_tool_scripts( 'site-health.php' ) );
	}

	/**
	 * @covers ::wp_admin_app_read_tools
	 */
	public function test_the_tools_are_the_items_of_the_menu() {
		if ( is_multisite() ) {
			// Only they can see the health of a site.
			grant_super_admin( get_current_user_id() );
		}
		$GLOBALS['submenu'] = array(
			'tools.php' => array(
				array( 'Available Tools', 'edit_posts', 'tools.php' ),
				array( 'Site Health <span class="menu-counter">3</span>', 'view_site_health_checks', 'site-health.php' ),
				array( 'Secret', 'do_not_allow', 'secret.php' ),
				array( 'Acme &amp; Co', 'manage_options', 'acme' ),
			),
		);
		// This is what `add_management_page()` does.
		$GLOBALS['_parent_pages']['acme'] = 'tools.php';

		$tool = wp_admin_app_read_tool(
			'tools.php',
			$this->parse(
				'<div class="wrap">
					<div class="card"><h2 class="title">Categories and Tags Converter</h2><p>Use the <a href="import.php">converter</a>.</p></div>
					<p>No heading</p>
					<div class="card"><h2>Acme</h2><p>Text</p></div>
				</div>'
			)
		);

		$this->assertSame( array( 'Site Health', 'Acme & Co' ), wp_list_pluck( $tool['items'], 'title' ) );
		$this->assertSame(
			array( admin_url( 'site-health.php' ), admin_url( 'tools.php?page=acme' ) ),
			wp_list_pluck( $tool['items'], 'url' )
		);
		$this->assertSame( array( 'More tools', 'Acme' ), wp_list_pluck( $tool['sections'], 'title' ) );
		$this->assertSame( array( 'plugin-0', 'plugin-1' ), array_keys( $tool['parts'] ) );
		$this->assertStringContainsString( '<div class="card"><p>Text</p></div>', $tool['parts']['plugin-1'] );
	}

	/**
	 * @covers ::wp_admin_app_read_plugin_sections
	 */
	public function test_a_script_has_no_title() {
		$content = $this->parse( ' <input type="hidden" name="a"><script>run()</script>' );

		$result = wp_admin_app_read_plugin_sections( $content, 'More' );

		$this->assertSame( array( '' ), wp_list_pluck( $result['sections'], 'title' ) );
		$this->assertStringContainsString( '<script>run()</script>', $result['parts']['plugin-0'] );
		$this->assertSame( array(), wp_admin_app_read_plugin_sections( $this->parse( ' ' ), 'More' )['sections'] );
	}

	/**
	 * @covers ::wp_admin_app_read_importers
	 */
	public function test_the_state_of_an_importer_comes_from_its_link() {
		$row  = '<tr class="importer-item"><td class="import-system"><span class="importer-title">%s</span><span class="importer-action">%s</span></td><td class="desc"><span class="importer-desc">Text</span></td></tr>';
		$tool = wp_admin_app_read_tool(
			'import.php',
			$this->parse(
				'<div class="wrap"><p>Choose a system.</p><table class="widefat importers">' .
				sprintf( $row, 'A', '<a class="install-now" data-slug="a-importer" href="update.php?action=install-plugin&amp;plugin=a-importer&amp;_wpnonce=1">Install</a> | <a class="thickbox open-plugin-details-modal" href="plugin-install.php?tab=plugin-information">Details</a>' ) .
				sprintf( $row, 'B', '<a href="plugins.php?action=activate&amp;plugin=b/b.php&amp;from=import">Run Importer</a>' ) .
				sprintf( $row, 'C', '<a href="admin.php?import=c">Run Importer</a>' ) .
				sprintf( $row, 'D', 'Install it from <a href="https://main.example/wp-admin/import.php">the main site</a>.' ) .
				'</table><p>Not listed? <a href="plugin-install.php?tab=search&amp;s=importer">Search</a></p><p>From a plugin</p></div>'
			)
		);

		$importers = array_column( $tool['importers'], null, 'name' );
		$this->assertSame(
			array(
				'A' => 'install',
				'B' => 'activate',
				'C' => 'run',
				'D' => 'unavailable',
			),
			wp_list_pluck( $importers, 'state' )
		);
		$this->assertSame( 'a-importer', $importers['A']['slug'] );
		$this->assertSame( 'plugin-install.php?tab=plugin-information', $importers['A']['detailsUrl'] );
		$this->assertSame( 'c', $importers['C']['id'] );
		$this->assertNull( $importers['D']['url'] );
		$this->assertSame( 'https://main.example/wp-admin/import.php', $tool['mainSiteUrl'] );
		$this->assertSame( 'plugin-install.php?tab=search&s=importer', $tool['searchUrl'] );
		$this->assertSame( array( 'plugin-0' => '<p>From a plugin</p>' ), array_map( 'trim', $tool['parts'] ) );
	}

	/**
	 * @covers ::wp_admin_app_read_export
	 */
	public function test_the_export_has_the_filters_of_the_form() {
		$tool = wp_admin_app_read_tool(
			'export.php',
			$this->parse(
				'<form id="export-filters"><fieldset>
					<input type="hidden" name="download" value="true">
					<p><label><input type="radio" name="content" value="all" checked aria-describedby="all"> All content</label></p>
					<p id="all">Everything.</p>
					<p><label><input type="radio" name="content" value="posts"> Posts</label></p>
					<ul id="post-filters" class="export-filters">
						<li><label><span>Authors:</span> <select name="post_author" id="post_author"><option value="0">All</option><option value="2">Jo</option></select></label></li>
						<li><label for="post-start">Start date:</label> <select name="post_start_date" id="post-start"><option value="0">—</option></select></li>
					</ul>
				</fieldset>
				<h3>Acme</h3><p><input type="radio" name="content" value="acme"></p>
				<p class="submit"><input type="submit"></p></form>'
			)
		);

		$this->assertSame( array( 'All content', 'Posts' ), wp_list_pluck( $tool['contents'], 'label' ) );
		$this->assertSame( 'Everything.', $tool['contents'][0]['description'] );
		$filters = $tool['contents'][1]['filters'];
		// The file needs a category, even when there is nothing to choose.
		$this->assertSame( array( 'post_author', 'post_start_date', 'cat' ), wp_list_pluck( $filters, 'name' ) );
		$this->assertSame( array( 'Authors', 'Start date', '' ), wp_list_pluck( $filters, 'label' ) );
		$this->assertSame(
			array(
				'value' => '2',
				'label' => 'Jo',
			),
			$filters[0]['elements'][1]
		);
		$this->assertSame( array( 'Acme' ), wp_list_pluck( $tool['sections'], 'title' ) );
		$this->assertStringNotContainsString( 'submit', $tool['parts']['plugin-0'] );
	}

	/**
	 * @dataProvider data_request_types
	 *
	 * @covers ::wp_admin_app_prepare_request_row
	 * @covers ::wp_admin_app_read_list
	 *
	 * @param string $file   The file.
	 * @param string $class_name The class of the list table.
	 * @param string $action The type of the requests.
	 */
	public function test_a_request_has_what_its_buttons_need( $file, $class_name, $action ) {
		set_current_screen( str_replace( '.php', '', $file ) );
		$pending   = wp_create_user_request( 'pending@example.org', $action );
		$confirmed = wp_create_user_request( 'confirmed@example.org', $action, array(), 'confirmed' );
		$table     = _get_list_table(
			$class_name,
			array(
				'plural'   => 'privacy_requests',
				'singular' => 'privacy_request',
				'screen'   => str_replace( '.php', '', $file ),
			)
		);
		$table->prepare_items();

		$list = wp_admin_app_read_list( $file, $this->parse( '<form method="post">' . get_echo( array( $table, 'display' ) ) . '</form>' ) );

		$rows = array_column( $list['rows'], null, 'id' );
		$this->assertSame( 'pending@example.org', $rows[ $pending ]['title'] );
		$this->assertSame( 'request-pending', $rows[ $pending ]['request']['status'] );
		$this->assertSame( 'request-confirmed', $rows[ $confirmed ]['request']['status'] );
		$this->assertGreaterThan( 0, $rows[ $confirmed ]['request']['count'] );
		$this->assertSame(
			wp_create_nonce( ( 'export_personal_data' === $action ? 'wp-privacy-export-personal-data-' : 'wp-privacy-erase-personal-data-' ) . $confirmed ),
			$rows[ $confirmed ]['request']['nonce']
		);
		// The component has buttons for the others.
		$this->assertSame( array( 'complete', 'resend', 'delete' ), wp_list_pluck( $list['actions'], 'id' ) );
		$this->assertSame( array( true, true, true ), wp_list_pluck( $list['actions'], 'isRun' ) );
		$this->assertSame( 'request_id[]', $list['form']['name'] );
	}

	public static function data_request_types() {
		return array(
			array( 'export-personal-data.php', 'WP_Privacy_Data_Export_Requests_List_Table', 'export_personal_data' ),
			array( 'erase-personal-data.php', 'WP_Privacy_Data_Removal_Requests_List_Table', 'remove_personal_data' ),
		);
	}

	/**
	 * @covers ::wp_admin_app_read_site_health
	 */
	public function test_site_health_has_the_results_of_the_last_time() {
		add_filter(
			'site_status_tests',
			static function () {
				return array(
					'direct' => array(
						'acme' => array(
							'label' => 'Acme',
							'test'  => static function () {
								return array(
									'test'        => 'acme',
									'status'      => 'good',
									'label'       => 'Acme works',
									'description' => '</script>',
								);
							},
						),
					),
					'async'  => array(
						'slow' => array(
							'label' => 'Slow test',
							'test'  => 'slow_test',
						),
						'new'  => array(
							'label' => 'New test',
							'test'  => 'new_test',
						),
					),
				);
			}
		);
		WP_Site_Health::update_site_status_detail( array( 'slow' => array( 'status' => 'critical' ) ), null, false );
		set_current_screen( 'site-health' );
		$GLOBALS['hook_suffix'] = 'site-health.php';
		wp_enqueue_script( 'site-health' );
		$health = new WP_Site_Health();
		$health->enqueue_scripts();

		$tool = wp_admin_app_read_tool( 'site-health.php', $this->parse( '' ) );

		$this->assertSame( array( 'Acme works' ), wp_list_pluck( $tool['direct'], 'label' ) );
		$this->assertSame( '</script>', $tool['direct'][0]['description'] );
		$this->assertSame( array( 'Slow test', 'New test' ), wp_list_pluck( $tool['async'], 'label' ) );
		$this->assertSame( array( 'critical', null ), wp_list_pluck( $tool['async'], 'lastStatus' ) );
		$this->assertStringEndsWith( ' ago', $tool['lastRun'] );
		$this->assertSame( wp_create_nonce( 'health-check-site-status' ), $tool['nonces']['test'] );
	}

	/**
	 * A network does not have the sizes of its folders.
	 *
	 * @group ms-excluded
	 *
	 * @covers ::wp_admin_app_read_site_info
	 */
	public function test_the_details_about_the_site_are_groups_of_fields() {
		$_GET['tab'] = 'debug';
		add_filter(
			'debug_information',
			static function ( $info ) {
				return array(
					'wp-paths-sizes' => $info['wp-paths-sizes'],
					'acme'           => array(
						'label'       => 'Acme (new)',
						'description' => 'With a <a href="https://example.org/">link</a>.',
						'show_count'  => true,
						'fields'      => array(
							'list' => array(
								'label' => 'List',
								'value' => array( 'One', 'Two' ),
							),
						),
					),
				);
			}
		);

		$tool = wp_admin_app_read_tool(
			'site-health.php',
			$this->parse(
				get_echo(
					static function () {
						require ABSPATH . 'wp-admin/site-health-info.php';
					}
				) . '<h2>Leftover</h2><p>From a plugin</p>'
			)
		);

		list( $sizes, $acme ) = $tool['groups'];
		$this->assertSame( 'health-check-section-wp-paths-sizes', $sizes['id'] );
		$this->assertContains( 'uploads_size', wp_list_pluck( $sizes['fields'], 'size' ) );
		$this->assertSame( 'Acme (new)', $acme['label'] );
		$this->assertSame( 1, $acme['count'] );
		$this->assertSame( 'With a <a href="https://example.org/">link</a>.', $acme['description'] );
		$this->assertStringContainsString( 'One', $acme['fields'][0]['values'][0] );
		$this->assertCount( 2, $acme['fields'][0]['values'] );
		$this->assertStringContainsString( 'uploads_size: loading...', $tool['copyText'] );
		// There is also the notice for people without JavaScript.
		$this->assertSame( array( '', 'Leftover' ), wp_list_pluck( $tool['sections'], 'title' ) );
	}

	/**
	 * @covers ::wp_admin_app_read_policy_guide
	 */
	public function test_the_policy_guide_has_the_texts_of_plugins() {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'wp_page_for_privacy_policy', $page );
		$heading = '<h4 class="privacy-settings-accordion-heading"><button><span class="title">%s</span>%s</button></h4>';
		$panel   = '<div class="privacy-settings-accordion-panel"><div class="policy-text">%s</div></div>';

		$tool = wp_admin_app_read_tool(
			'privacy-policy-guide.php',
			$this->parse(
				'<div class="privacy-settings-body"><h2>Privacy Policy Guide</h2><h3>Introduction</h3><p>One</p><p>Two</p>
				<div class="privacy-settings-accordion"><h4 class="privacy-settings-accordion-heading"><button>Guide</button></h4>
				<div id="privacy-settings-accordion-block-privacy-policy-guide"><p>Template</p></div></div>
				<div class="privacy-settings-accordion wp-privacy-policy-guide">' .
				sprintf( $heading, 'Acme', '' ) .
				sprintf( $panel, '<div class="privacy-text-copy-content"><p>Text</p></div>' ) .
				sprintf( $heading, 'Old', '<span class="badge red"> Removed today.</span>' ) .
				sprintf( $panel, '<div class="privacy-text-copy-content"><div class="notice notice-error inline"><p>You deactivated this plugin.</p></div><p>Old text</p></div>' ) .
				'</div></div>'
			)
		);

		$this->assertSame( 'One', $tool['description']['text'] );
		$this->assertSame( array( 'Two' ), $tool['introduction'] );
		$this->assertSame( '<p>Template</p>', $tool['guide'] );
		$this->assertSame(
			array(
				array(
					'name'    => 'Acme',
					'badge'   => '',
					'removed' => '',
					'html'    => '<p>Text</p>',
				),
				array(
					'name'    => 'Old',
					'badge'   => 'Removed today.',
					'removed' => 'You deactivated this plugin.',
					'html'    => '<p>Old text</p>',
				),
			),
			$tool['policies']
		);
		$this->assertSame( get_edit_post_link( $page, 'raw' ), $tool['editUrl'] );
	}

	/**
	 * The markup of WordPress itself, in case that changes.
	 *
	 * @covers ::wp_admin_app_read_policy_guide
	 */
	public function test_the_policy_guide_of_wordpress_can_be_read() {
		WP_Privacy_Policy_Content::add( 'Acme', '<p>Text</p>' );

		$body = $this->parse( '<div class="privacy-settings-body"><p>One</p><div id="privacy-settings-accordion-block-privacy-policy-guide"></div><div class="wp-privacy-policy-guide">' . get_echo( array( 'WP_Privacy_Policy_Content', 'privacy_policy_guide' ) ) . '</div></div>' );

		$policies = array_column( wp_admin_app_read_policy_guide( $body )['policies'], 'html', 'name' );
		$this->assertSame( '<p>Text</p>', $policies['Acme'] );
	}
}
