<?php
/**
 * Tests for the tray with the notices of plugins and themes.
 *
 * @package WordPress
 * @group admin
 *
 * @covers WP_Admin_Notifications
 */
class Tests_Admin_WpAdminNotifications extends WP_UnitTestCase {

	const NOTICE = '<div class="notice notice-warning"><p>Finish the setup</p></div>';
	const ERROR  = '<div class="notice notice-error"><p>The key is wrong</p></div>';

	private $request_method;

	/** @var string[] */
	private $folders = array();

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		$this->request_method = $_SERVER['REQUEST_METHOD'] ?? null;

		$_SERVER['REQUEST_METHOD'] = 'GET';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		$_SERVER['REQUEST_METHOD'] = $this->request_method;
		unset( $_GET['settings-updated'], $_COOKIE[ WP_Admin_Notifications::ANSWER_COOKIE ], $GLOBALS['plugin_page'] );
		foreach ( $this->folders as $folder ) {
			array_map( 'unlink', glob( "$folder/*" ) );
			rmdir( $folder );
		}
		parent::tear_down();
	}

	/** Creates a plugin that prints notices, and returns its function. */
	private function create_plugin( $slug, $html ) {
		$folder          = WP_PLUGIN_DIR . "/$slug";
		$this->folders[] = $folder;
		mkdir( $folder );
		$name = 'print_' . str_replace( '-', '_', $slug );
		file_put_contents( "$folder/$slug.php", "<?php\n/* Plugin Name: The Shop – Sell things */\nfunction $name() { echo " . var_export( $html, true ) . '; }' );
		require_once "$folder/$slug.php";
		return $name;
	}

	/** Shows a screen with a notice, and returns the page and the tray. */
	private function show( $html, $source = 'plugins/shop' ) {
		$notifications = new WP_Admin_Notifications();
		$page          = $notifications->sort( $html, $source );
		return array(
			'page' => $page . get_echo( array( $notifications, 'print_problem' ) ),
			'tray' => get_echo( array( $notifications, 'print_tray' ) ),
		);
	}

	private function get_keys( $tray ) {
		preg_match_all( '/<li [^>]*data-key="(\w+)"/', $tray, $matches );
		return $matches[1];
	}

	public function test_a_notice_is_in_the_tray() {
		$screen = $this->show( self::NOTICE );
		$this->assertSame( '', $screen['page'] );
		$this->assertStringContainsString( self::NOTICE, $screen['tray'] );
		$this->assertStringContainsString( 'is-warning is-new', $screen['tray'] );
	}

	/** @dataProvider data_answers */
	public function test_the_answer_to_an_action_stays_on_the_page( $global_name, $key, $value ) {
		$this->show( self::NOTICE );
		$GLOBALS[ $global_name ][ $key ] = $value;

		$screen = $this->show( '<div class="notice notice-success"><p>Saved</p></div>' );
		$this->assertStringContainsString( 'Saved', $screen['page'] );
		$this->assertSame( array(), $this->get_keys( $screen['tray'] ) );

		// This one was there before.
		$this->assertSame( '', $this->show( self::NOTICE )['page'] );
	}

	public function data_answers() {
		return array(
			'a form'               => array( '_SERVER', 'REQUEST_METHOD', 'POST' ),
			'a known argument'     => array( '_GET', 'settings-updated', 'true' ),
			'a redirect after one' => array( '_COOKIE', WP_Admin_Notifications::ANSWER_COOKIE, '1' ),
		);
	}

	public function test_a_notice_that_stays_after_an_answer_moves_to_the_tray() {
		$_GET['settings-updated'] = 'true';
		$this->assertSame( self::NOTICE, $this->show( self::NOTICE )['page'] );
		unset( $_GET['settings-updated'] );
		$this->assertSame( '', $this->show( self::NOTICE )['page'] );
	}

	/** @dataProvider data_other_markup */
	public function test_other_markup_stays_as_it_is( $html ) {
		$this->assertSame( $html, $this->show( $html )['page'] );
	}

	public function data_other_markup() {
		return array(
			'nothing to read'               => array( "\n<div class=\"notice\"><span></span></div>" ),
			'hidden by a style'             => array( '<div class="error" style="display: none;"><p>Connection lost</p></div>' ),
			'hidden by a class'             => array( '<div class="notice hidden"><p>Connection lost</p></div>' ),
			'only for no JavaScript'        => array( '<div class="notice hide-if-js"><p>Turn on JavaScript</p></div>' ),
			'an element that ends later on' => array( '<div class="list"><div id="list__notices">' ),
			'a script'                      => array( '<script>if ( 1 < 2 ) { start(); }</script>' ),
		);
	}

	public function test_scripts_and_styles_go_with_their_notice() {
		$screen = $this->show( '<style>.shop{color:red}</style>' . self::NOTICE . '<script>if ( 1 < 2 ) { start(); }</script>' );
		$this->assertSame( '', $screen['page'] );
		$this->assertStringContainsString( 'if ( 1 < 2 ) { start(); }', $screen['tray'] );
		$this->assertStringContainsString( '.shop{color:red}', $screen['tray'] );
	}

	public function test_a_script_stays_with_what_stays() {
		$hidden = '<div class="notice" hidden><p>Lost</p></div>';
		$screen = $this->show( self::NOTICE . $hidden . '<script>start()</script>' );
		$this->assertStringContainsString( 'start()', $screen['page'] );
		$this->assertStringNotContainsString( 'start()', $screen['tray'] );
	}

	public function test_another_number_is_the_same_notice() {
		$text   = '<div class="notice"><p>%d orders</p></div>';
		$first  = $this->get_keys( $this->show( sprintf( $text, 3 ) )['tray'] );
		$second = $this->show( sprintf( $text, 12 ) );
		$this->assertSame( $first, $this->get_keys( $second['tray'] ) );
		$this->assertStringContainsString( '12 orders', $second['tray'] );
		$this->assertNotSame( $first, $this->get_keys( $this->show( sprintf( $text, 3 ), 'plugins/other' )['tray'] ) );
	}

	public function test_an_error_is_on_the_page_until_the_user_has_seen_it() {
		$screen = $this->show( self::ERROR . '<div class="error"><p>Another one</p></div>' );
		$this->assertSame( 1, substr_count( $screen['page'], 'wp-admin-notifications-problem' ) );
		$this->assertStringContainsString( 'The key is wrong', $screen['page'] );
		$this->assertStringContainsString( 'View 2 problems', $screen['page'] );

		WP_Admin_Notifications::update_states( $this->get_keys( $screen['tray'] ), 'seen' );
		$screen = $this->show( self::ERROR );
		$this->assertSame( '', $screen['page'] );
		$this->assertStringContainsString( 'The key is wrong', $screen['tray'] );
		$this->assertStringNotContainsString( 'is-new', $screen['tray'] );
	}

	public function test_a_closed_notice_stays_closed() {
		WP_Admin_Notifications::update_states( $this->get_keys( $this->show( self::ERROR )['tray'] ), 'closed' );
		$screen = $this->show( self::ERROR );
		$this->assertSame( '', $screen['page'] );
		$this->assertStringNotContainsString( 'The key is wrong', $screen['tray'] );
		$this->assertMatchesRegularExpression( '/__empty">Plugins have no messages/', $screen['tray'] );
	}

	public function test_a_closed_notice_is_new_again_after_30_days() {
		$keys = $this->get_keys( $this->show( self::ERROR . self::NOTICE )['tray'] );
		update_user_option(
			get_current_user_id(),
			WP_Admin_Notifications::OPTION,
			array(
				$keys[0] => time() - 31 * DAY_IN_SECONDS,
				$keys[1] => time() - 29 * DAY_IN_SECONDS,
			)
		);
		$screen = $this->show( self::ERROR . self::NOTICE );
		$this->assertStringContainsString( 'The key is wrong', $screen['page'] );
		$this->assertSame( array( $keys[0] ), $this->get_keys( $screen['tray'] ) );
		$this->assertSame( 'new', get_user_option( WP_Admin_Notifications::OPTION )[ $keys[0] ] );
	}

	public function test_seeing_a_closed_notice_does_not_open_it() {
		$keys = $this->get_keys( $this->show( self::ERROR )['tray'] );
		WP_Admin_Notifications::update_states( $keys, 'closed' );
		WP_Admin_Notifications::update_states( $keys, 'seen' );
		$this->assertIsInt( get_user_option( WP_Admin_Notifications::OPTION )[ $keys[0] ] );
	}

	public function test_only_notices_from_the_tray_are_remembered() {
		WP_Admin_Notifications::update_states( array( 'anything' ), 'seen' );
		$this->assertFalse( get_user_option( WP_Admin_Notifications::OPTION ) );
	}

	public function test_the_same_screen_again_needs_no_query() {
		$this->show( self::NOTICE );
		get_user_option( WP_Admin_Notifications::OPTION );
		$queries = get_num_queries();
		$this->show( self::NOTICE );
		$this->assertSame( 0, get_num_queries() - $queries );
	}

	public function test_hiding_the_notices_of_a_plugin_can_be_undone() {
		$keys = $this->get_keys( $this->show( self::NOTICE )['tray'] );
		WP_Admin_Notifications::update_states( $keys, 'closed' );
		$this->assertSame( array(), $this->get_keys( $this->show( self::NOTICE )['tray'] ) );
		WP_Admin_Notifications::update_states( $keys, 'open' );
		$this->assertSame( $keys, $this->get_keys( $this->show( self::NOTICE )['tray'] ) );
	}

	public function test_the_notices_of_a_plugin_are_together_and_problems_first() {
		$notifications = new WP_Admin_Notifications();
		$notifications->sort( self::NOTICE, 'plugins/one' );
		$notifications->sort( self::NOTICE . self::ERROR, 'plugins/two' );
		$notifications->sort( '<div class="notice"><p>Another one</p></div>', 'plugins/one' );
		$tray = get_echo( array( $notifications, 'print_tray' ) );
		preg_match_all( '/data-source="([^"]+)".*?__number"[^>]*>(\d*)</s', $tray, $matches );
		$this->assertSame( array( 'plugins/two', 'plugins/one' ), $matches[1] );
		$this->assertSame( array( '2', '2' ), $matches[2] );
	}

	public function test_a_notice_with_a_kind_is_only_a_notification() {
		wp_create_notice(
			'error',
			'It failed',
			array(
				'id'   => 'shop/failed',
				'kind' => 'core/failed-update',
			)
		);
		wp_create_notice( 'error', 'The key is wrong', array( 'id' => 'shop/key' ) );
		$screen = $this->show( '' );
		$this->assertStringNotContainsString( 'It failed', $screen['page'] . $screen['tray'] );
		$this->assertStringContainsString( 'The key is wrong', $screen['page'] );
	}

	public function test_a_filter_decides_the_place() {
		add_filter(
			'admin_notice_place',
			function ( $place, $notice ) {
				$this->assertSame( 'tray', $place );
				$this->assertSame(
					array(
						'source' => 'plugins/shop',
						'id'     => '',
						'text'   => 'Finish the setup',
						'status' => 'warning',
					),
					$notice
				);
				return 'page';
			},
			10,
			2
		);
		$this->assertSame( self::NOTICE, $this->show( self::NOTICE )['page'] );
	}

	public function test_sorts_what_the_hook_of_a_plugin_prints() {
		$plugin = $this->create_plugin( 'notice-shop', self::NOTICE );
		$other  = $this->create_plugin( 'notice-other', self::ERROR );
		$hook   = 'test_notices';
		add_action( $hook, static fn() => print( '<p>From WordPress</p>' ) );
		add_action( $hook, $plugin );
		add_action( $hook, $other );
		// Plugins do this to the notices of others.
		add_action( $hook, static fn() => remove_action( $hook, $other ), 5 );
		update_option( 'active_plugins', array( 'notice-shop/notice-shop.php' ) );

		$notifications = new WP_Admin_Notifications();
		add_action( $hook, array( $notifications, 'sort_hook' ), PHP_INT_MIN, 0 );
		$this->assertSame( '<p>From WordPress</p>', get_echo( 'do_action', array( $hook ) ) );
		$tray = get_echo( array( $notifications, 'print_tray' ) );
		$this->assertStringContainsString( 'Finish the setup', $tray );
		$this->assertStringContainsString( '<strong>The Shop</strong>', $tray );
		$this->assertStringNotContainsString( 'The key is wrong', $tray );
	}

	public function test_the_line_of_a_plugin_is_a_sentence_without_its_close_button() {
		$tray = $this->show( '<div class="notice"><a class="notice-dismiss" href="#">Dismiss</a><h3>First steps</h3><p>Read <a href="#">this</a>.</p><a class="button">Get started</a></div>' )['tray'];
		$this->assertStringContainsString( '__first">First steps Read this. Get started</span>', $tray );
	}

	/**
	 * @dataProvider data_icons
	 *
	 * @param string $icon     The icon in the menu.
	 * @param string $expected What the tray has.
	 */
	public function test_a_plugin_has_its_icon_from_the_menu( $icon, $expected ) {
		global $menu;
		$menu   = array();
		$slug   = 'notice-icon-' . md5( $icon );
		$plugin = $this->create_plugin( $slug, self::NOTICE );
		add_menu_page( 'Reports', 'Reports', 'read', "$slug-reports", $plugin, 'dashicons-chart-bar', 1 );
		add_menu_page( 'Shop', 'Shop', 'read', $slug, $plugin, $icon, 2 );

		$tray = $this->show( self::NOTICE, "plugins/$slug" )['tray'];
		unset( $GLOBALS['menu'] );
		$this->assertStringContainsString( $expected, $tray );
		$this->assertStringNotContainsString( 'onerror="', $tray );
	}

	public static function data_icons() {
		$general = '<span class="wp-admin-notifications__icon">' . wp_get_icon( 'core-admin/plugins' );
		return array(
			'an SVG'                   => array( 'data:image/svg+xml;base64,PHN2Zy8+', "is-mask\" style=\"--icon:url('data:image/svg+xml;base64,PHN2Zy8+')\"" ),
			'a wrong SVG'              => array( 'data:image/svg+xml;base64," onerror="x', '&quot; onerror=&quot;x' ),
			'a Dashicon'               => array( 'dashicons-carrot', '__icon dashicons dashicons-carrot"' ),
			'the address of a picture' => array( 'https://example.org/logo.png', $general ),
			'none'                     => array( 'none', $general ),
		);
	}

	public function test_a_plugin_keeps_its_notices_on_its_own_screen() {
		$plugin = $this->create_plugin( 'notice-screen', self::NOTICE );

		$GLOBALS['plugin_page'] = 'notice-screen';
		$GLOBALS['hook_suffix'] = 'toplevel_page_notice-screen';
		add_action( $GLOBALS['hook_suffix'], $plugin );

		$this->assertSame( self::NOTICE, $this->show( self::NOTICE, 'plugins/notice-screen' )['page'] );
		$this->assertSame( '', $this->show( self::NOTICE )['page'] );
	}
}
