<?php
/**
 * Tests for the dashboard in the admin app.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 *
 * @requires PHP >= 8.4
 *
 * @coversDefaultClass WP_Admin_App_Dashboard
 */
class Tests_Admin_WpAdminAppDashboard extends WP_UnitTestCase {

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-dashboard.php';
	}

	public function set_up() {
		parent::set_up();
		// Other tests leave boxes behind, also removed ones.
		unset( $GLOBALS['wp_meta_boxes'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
		// WordPress asks whether the version of PHP is up to date.
		add_filter(
			'pre_http_request',
			static function () {
				return new WP_Error( 'offline' );
			}
		);
	}

	public function tear_down() {
		unset(
			$GLOBALS['wp_meta_boxes'],
			$GLOBALS['wp_dashboard_control_callbacks'],
			$_GET['edit'],
			$_SERVER['HTTP_X_WP_REACT_ROWS']
		);
		parent::tear_down();
	}

	/**
	 * Prints the dashboard like its file does.
	 *
	 * @param callable|null $setup Adds and removes widgets.
	 * @return array {
	 *     @type WP_Admin_App_Dashboard $dashboard The dashboard.
	 *     @type array                  $data      What the app shows.
	 *     @type string[]               $parts     The markup for the app.
	 *     @type string                 $content   What the file printed.
	 * }
	 */
	private function print_dashboard( $setup = null ) {
		$dashboard = new WP_Admin_App_Dashboard();
		if ( $setup ) {
			add_action( 'wp_dashboard_setup', $setup );
		}
		wp_dashboard_setup();
		$dashboard->start();
		$content = get_echo( 'wp_dashboard' );
		return array(
			'dashboard' => $dashboard,
			'data'      => $dashboard->get_data( null ),
			'parts'     => $dashboard->get_parts( null ),
			'content'   => $content,
		);
	}

	/**
	 * @covers ::get_data
	 * @covers ::get_parts
	 */
	public function test_core_has_components_and_plugins_keep_their_markup() {
		list( 'data' => $data, 'parts' => $parts ) = $this->print_dashboard(
			static function () {
				wp_add_dashboard_widget(
					'acme',
					'Acme &amp; Co',
					static function ( $data_object, $box ) {
						echo '<p>' . $box['args']['text'] . '<div>Open';
					},
					null,
					array( 'text' => 'Hello' ),
					'side',
					'high'
				);
			}
		);

		$widgets = (array) $data['widgets'];
		$this->assertSame( 'Acme & Co', $widgets['acme']['title'] );
		$this->assertFalse( $widgets['acme']['hasComponent'] );
		$this->assertSame( '<p>Hello</p><div>Open</div>', $parts['acme'] );
		$this->assertSame( 'acme', $data['columns'][1][0] );

		foreach ( array( 'dashboard_right_now', 'dashboard_activity', 'dashboard_quick_press', 'dashboard_primary' ) as $id ) {
			$this->assertTrue( $widgets[ $id ]['hasComponent'], $id );
			$this->assertArrayNotHasKey( $id, $parts );
		}
		$this->assertSame( 'Quick draft', $widgets['dashboard_quick_press']['title'] );
	}

	/**
	 * @covers ::get_data
	 */
	public function test_a_plugin_can_replace_and_remove_widgets_of_core() {
		list( 'data' => $data, 'parts' => $parts ) = $this->print_dashboard(
			static function () {
				$GLOBALS['wp_meta_boxes']['dashboard']['normal']['core']['dashboard_activity']['callback'] = static function () {
					echo 'My activity';
				};
				remove_meta_box( 'dashboard_quick_press', 'dashboard', 'side' );
			}
		);

		$widgets = (array) $data['widgets'];
		$this->assertFalse( $widgets['dashboard_activity']['hasComponent'] );
		$this->assertSame( 'My activity', $parts['dashboard_activity'] );
		$this->assertArrayNotHasKey( 'dashboard_quick_press', $widgets );
	}

	/**
	 * `do_meta_boxes()` only reads the order once in a request.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @covers ::get_data
	 */
	public function test_the_layout_is_the_one_of_the_classic_screen() {
		$user = get_current_user_id();
		update_user_option(
			$user,
			'meta-box-order_dashboard',
			array(
				'normal'  => 'dashboard_quick_press',
				'side'    => 'dashboard_right_now,dashboard_activity',
				'column3' => 'dashboard_primary',
				'column4' => '',
			),
			true
		);
		update_user_option( $user, 'closedpostboxes_dashboard', array( 'dashboard_primary' ), true );
		update_user_option( $user, 'metaboxhidden_dashboard', array( 'dashboard_activity', 'gone' ), true );

		$data = $this->print_dashboard()['data'];
		$this->assertContains( 'dashboard_quick_press', $data['columns'][0] );
		$this->assertSame( array( 'dashboard_right_now', 'dashboard_activity' ), $data['columns'][1] );
		$this->assertSame( array( 'dashboard_primary' ), $data['columns'][2] );
		$this->assertSame( array( 'dashboard_primary' ), $data['closed'] );
		$this->assertSame( array( 'dashboard_activity' ), $data['hidden'] );
	}

	/**
	 * @covers ::get_parts
	 */
	public function test_the_settings_of_a_widget_are_next_to_its_content() {
		$_GET['edit'] = 'acme';

		list( 'data' => $data, 'parts' => $parts ) = $this->print_dashboard(
			static function () {
				wp_add_dashboard_widget(
					'acme',
					'Acme',
					static function () {
						echo 'Content';
					},
					static function () {
						echo '<input name="acme">';
					}
				);
			}
		);

		$widget = ( (array) $data['widgets'] )['acme'];
		$this->assertTrue( $widget['hasControl'] );
		$this->assertSame( 'Acme', $widget['title'] );
		$this->assertSame( 'acme', $data['configured'] );
		$this->assertSame( 'Content', $parts['acme'] );
		$this->assertStringContainsString( '<input name="acme">', $parts['acme-control'] );
		$this->assertStringContainsString( 'name="dashboard-widget-nonce"', $parts['acme-control'] );
	}

	/**
	 * @covers ::restore
	 */
	public function test_the_classic_screen_can_show_instead() {
		$setup = static function () {
			wp_add_dashboard_widget(
				'acme',
				'Acme',
				static function () {
					echo 'Hello from Acme';
				}
			);
		};

		list( 'dashboard' => $dashboard, 'content' => $content ) = $this->print_dashboard( $setup );
		$this->assertStringNotContainsString( 'Hello from Acme', $content );

		$content = $dashboard->restore( $content );
		$this->assertStringContainsString( 'Hello from Acme', $content );
		$this->assertStringContainsString( 'id="quick-press"', $content );
		$this->assertStringNotContainsString( 'admin-app-widget', $content );
	}

	/**
	 * @covers ::get_parts
	 * @covers ::print_late_widgets
	 */
	public function test_the_page_does_not_wait_for_a_widget_that_was_slow() {
		$setup = static function () {
			wp_add_dashboard_widget(
				'acme',
				'Acme',
				static function () {
					echo 'Hello from Acme';
				}
			);
		};
		set_transient( 'admin_app_slow_widgets', array( 'acme' => 5000 ) );

		list( 'dashboard' => $dashboard, 'parts' => $parts ) = $this->print_dashboard( $setup );
		$this->assertStringContainsString( 'admin-app__loading', $parts['acme'] );
		ob_start();
		$late = get_echo( array( $dashboard, 'print_late_widgets' ) );
		$late = ob_get_clean() . $late;
		$this->assertStringContainsString( '<div hidden>Hello from Acme</div>', $late );
		$this->assertStringContainsString( '"acme"', $late );
		// It is fast by now.
		$this->assertSame( array(), get_transient( 'admin_app_slow_widgets' ) );
	}

	/**
	 * @covers ::print_late_widgets
	 */
	public function test_the_app_asks_for_slow_widgets_when_it_opens_the_dashboard() {
		$setup = static function () {
			wp_add_dashboard_widget(
				'acme',
				'Acme',
				static function () {
					echo 'Hello from Acme';
				}
			);
		};
		set_transient( 'admin_app_slow_widgets', array( 'acme' => 5000 ) );

		$_SERVER['HTTP_X_WP_REACT_ROWS'] = '1';
		$dashboard                       = $this->print_dashboard( $setup )['dashboard'];
		$this->assertSame( '<div hidden id="wp-admin-app-partial"></div>', get_echo( array( $dashboard, 'print_late_widgets' ) ) );

		unset( $GLOBALS['wp_meta_boxes'] );
		$_SERVER['HTTP_X_WP_REACT_ROWS']                     = 'complete';
		list( 'dashboard' => $dashboard, 'parts' => $parts ) = $this->print_dashboard( $setup );
		$this->assertSame( 'Hello from Acme', $parts['acme'] );
		$this->assertSame( '', get_echo( array( $dashboard, 'print_late_widgets' ) ) );
	}

	/**
	 * @covers ::get_parts
	 */
	public function test_an_error_in_a_widget_only_stops_that_widget() {
		$log   = ini_set( 'error_log', '/dev/null' );
		$parts = $this->print_dashboard(
			static function () {
				wp_add_dashboard_widget(
					'acme',
					'Acme',
					static function () {
						ob_start();
						echo 'Half';
						throw new Error( 'Acme' );
					}
				);
			}
		)['parts'];
		ini_set( 'error_log', $log );

		$this->assertSame( '<p>This widget does not work right now.</p>', $parts['acme'] );
	}

	/**
	 * @covers ::get_data
	 */
	public function test_people_only_get_the_comments_and_actions_that_they_can_use() {
		$post     = self::factory()->post->create( array( 'post_author' => get_current_user_id() ) );
		$approved = self::factory()->comment->create( array( 'comment_post_ID' => $post ) );
		$pending  = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post,
				'comment_approved' => 0,
			)
		);
		add_filter(
			'comment_row_actions',
			static function ( $actions ) {
				unset( $actions['spam'] );
				return $actions + array( 'acme' => '<a href="#">Acme</a>' );
			}
		);

		$activity = ( (array) $this->print_dashboard()['data']['widgets'] )['dashboard_activity']['data'];
		$this->assertEqualSets( array( $approved, $pending ), wp_list_pluck( $activity['comments'], 'id' ) );
		$this->assertSame( array( 'approve', 'unapprove', 'reply', 'edit', 'trash', 'view' ), $activity['comments'][0]['actions'] );
		$this->assertSame( array( '<a href="#">Acme</a>' ), $activity['comments'][0]['extraActions'] );
		$this->assertSame( 1, $activity['counts']['moderated'] );

		unset( $GLOBALS['wp_meta_boxes'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$activity = ( (array) $this->print_dashboard()['data']['widgets'] )['dashboard_activity']['data'];
		$this->assertSame( array( $approved ), wp_list_pluck( $activity['comments'], 'id' ) );
		$this->assertSame( array(), $activity['comments'][0]['actions'] );
		$this->assertNull( $activity['comments'][0]['nonces'] );
		$this->assertNull( $activity['counts'] );
	}

	/**
	 * @covers ::get_data
	 */
	public function test_a_plugin_can_have_its_own_welcome_panel() {
		$panel = static function () {
			return Dom\HTMLDocument::createFromString( '<!DOCTYPE html><body><div id="welcome-panel" class="hidden"><input id="welcomepanelnonce"><p>Hi</p></div>' )->getElementById( 'welcome-panel' );
		};

		$dashboard = $this->print_dashboard()['dashboard'];
		$welcome   = $dashboard->get_data( $panel() )['welcome'];
		$this->assertFalse( $welcome['isShown'] );
		$this->assertArrayHasKey( 'version', $welcome['panel'] );
		$this->assertArrayNotHasKey( 'welcome-panel', $dashboard->get_parts( $panel() ) );

		add_action( 'welcome_panel', '__return_null' );
		$this->assertNull( $dashboard->get_data( $panel() )['welcome']['panel'] );
		$this->assertSame( '<p>Hi</p>', $dashboard->get_parts( $panel() )['welcome-panel'] );
	}

	/**
	 * @group ms-required
	 *
	 * @covers ::get_data
	 */
	public function test_the_network_has_a_dashboard() {
		set_current_screen( 'dashboard-network' );
		list( 'data' => $data ) = $this->print_dashboard();

		$this->assertSame( 'dashboard-network', $data['page'] );
		$this->assertSame( admin_url( '', 'relative' ), $data['adminUrl'] );
		$network = ( (array) $data['widgets'] )['network_dashboard_right_now'];
		$this->assertTrue( $network['hasComponent'] );
		$this->assertStringContainsString( number_format_i18n( get_user_count() ), wp_json_encode( $network['data'] ) );
		$this->assertArrayNotHasKey( 'dashboard_activity', (array) $data['widgets'] );
	}
}
