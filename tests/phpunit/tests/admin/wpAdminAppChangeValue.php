<?php
/**
 * Tests for the screen that changes a value everywhere.
 *
 * What finds and changes the places is tested in `abilities-api/wpRegisterCoreValueUpdateAbility.php`.
 *
 * @package WordPress
 *
 * @group admin
 * @group abilities-api
 */
class Admin_wpAdminAppChangeValue_Test extends WP_UnitTestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		remove_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		remove_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		add_action( 'wp_abilities_api_categories_init', 'wp_register_core_ability_categories' );
		add_action( 'wp_abilities_api_init', 'wp_register_core_abilities' );
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	public static function tear_down_after_class() {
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

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		// A run tells other sites to go on with it.
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no', 'timed out' ) );
	}

	private static function create( string $text, array $more = array() ): int {
		return self::factory()->post->create(
			$more + array(
				'post_content' => "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->",
				'post_status'  => 'publish',
			)
		);
	}

	/**
	 * @covers ::wp_admin_app_find_value
	 * @covers ::_wp_admin_app_prepare_value_item
	 * @covers ::wp_admin_app_preview_value
	 * @covers ::wp_admin_app_change_value
	 * @covers ::wp_admin_app_undo_value
	 */
	public function test_finds_changes_and_takes_back() {
		$page  = self::create(
			'A month is 240 €.',
			array(
				'post_type'  => 'page',
				'post_title' => 'Prices &amp; more',
			)
		);
		$post  = self::create( 'Only €240!' );
		$draft = self::create( 'It was 240 €.', array( 'post_status' => 'draft' ) );

		$found = wp_admin_app_find_value( '240 €' );
		$items = array_column( $found['items'], null, 'id' );
		$this->assertCount( 3, $items );
		$this->assertSame( 'Prices & more', $items[ $page ]['title'] );
		$this->assertSame( 'Page', $items[ $page ]['typeLabel'] );
		$this->assertSame( get_edit_post_link( $page, 'raw' ), $items[ $page ]['url'] );
		$this->assertSame( get_permalink( $page ), $items[ $page ]['viewUrl'] );
		$this->assertNull( $items[ $draft ]['viewUrl'], 'Visitors do not see a draft.' );
		$this->assertSame( 'Paragraph', $items[ $page ]['places'][0]['whereLabel'] );
		$this->assertSame( 'It is not published.', $items[ $draft ]['places'][0]['reason'] );

		$drafts = array_column( $items[ $draft ]['places'], 'id' );
		$forms  = (array) wp_admin_app_preview_value( $found['check'], '265 €', $drafts )['forms'];
		ksort( $forms );
		$this->assertSame(
			array(
				'240 €' => '265 €',
				'€240'  => '€265',
			),
			$forms
		);
		$this->assertStringContainsString( '240 €', get_post( $page )->post_content, 'The preview changes nothing.' );

		// A person at the screen is not asked again.
		$change = wp_admin_app_change_value(
			array(
				'check'     => $found['check'],
				'replace'   => '265 €',
				'also'      => array(),
				'leave_out' => array( $items[ $post ]['places'][0]['id'] ),
			)
		);
		$this->assertNotWPError( $change );
		$this->assertSame( 1, $change['count'] );
		$this->assertSame( 1, $change['itemCount'] );
		$this->assertSame( array(), $change['others'] );
		$this->assertStringContainsString( 'A month is 265 €.', get_post( $page )->post_content );
		$this->assertStringContainsString( '€240', get_post( $post )->post_content );
		$this->assertStringContainsString( '240 €', get_post( $draft )->post_content );

		// Somebody who comes back can still take it back.
		$_GET['change'] = $change['change'];
		$screen         = wp_admin_app_get_change_value_screen();
		$this->assertSame( $change['change'], $screen['change']['id'] );
		$this->assertSame( 1, $screen['change']['count'] );
		$this->assertFalse( $screen['change']['isUndone'] );

		$this->assertSame(
			array(
				'isDone' => true,
				'others' => array(),
			),
			wp_admin_app_undo_value( $change['change'] )
		);
		$this->assertStringContainsString( 'A month is 240 €.', get_post( $page )->post_content );
		$this->assertTrue( wp_admin_app_get_change_value_screen()['change']['isUndone'] );
	}

	/**
	 * The ability gives an agent 100 places at once.
	 *
	 * @covers ::wp_admin_app_find_value
	 */
	public function test_has_all_places() {
		$content = implode( "\n\n", array_fill( 0, 30, "<!-- wp:paragraph -->\n<p>It is 240 €.</p>\n<!-- /wp:paragraph -->" ) );
		for ( $i = 0; $i < 5; $i++ ) {
			self::factory()->post->create( array( 'post_content' => $content ) );
		}
		$found = wp_admin_app_find_value( '240 €' );
		$this->assertCount( 5, $found['items'] );
		$this->assertCount( 150, array_unique( array_merge( ...array_map( static fn( $item ) => array_column( $item['places'], 'id' ), $found['items'] ) ) ) );
	}

	/**
	 * @covers ::wp_admin_app_find_value
	 * @covers ::wp_admin_app_preview_value
	 * @covers ::wp_admin_app_change_value
	 * @covers ::wp_admin_app_undo_value
	 */
	public function test_says_what_is_wrong() {
		$this->assertWPError( wp_admin_app_find_value( '' ) );
		$this->assertWPError( wp_admin_app_find_value( array( 'x' ) ) );
		$this->assertWPError( wp_admin_app_undo_value( array() ) );
		$this->assertArrayHasKey( 'error', wp_admin_app_preview_value( 'x', '265 €', 'y' ) );
		$this->assertWPError( wp_admin_app_change_value( 'x' ) );

		self::create( 'A month is 240 €.' );
		$check = wp_admin_app_find_value( '240 €' )['check'];
		$this->assertArrayHasKey( 'error', wp_admin_app_preview_value( $check, '<b>', array() ) );
		$this->assertSame(
			'same_value',
			wp_admin_app_change_value(
				array(
					'check'   => $check,
					'replace' => '240 €',
				)
			)->get_error_code()
		);
	}

	/**
	 * The screen answers the question of the ability only for the change that somebody has seen.
	 *
	 * @covers ::wp_admin_app_change_value
	 */
	public function test_an_agent_still_has_to_ask() {
		$post  = self::create( 'A month is 240 €.' );
		$check = wp_admin_app_find_value( '240 €' )['check'];
		wp_admin_app_change_value(
			array(
				'check'   => $check,
				'replace' => '<',
			)
		);
		$this->assertFalse( has_filter( 'wp_ask_person_answer' ) );
		$answer = wp_get_ability( 'core/value-update' )->execute(
			array(
				'check'   => $check,
				'replace' => '265 €',
			)
		);
		$this->assertWPError( $answer );
		$this->assertStringContainsString( '240 €', get_post( $post )->post_content );
	}

	/**
	 * @covers ::wp_admin_app_register_change_value_functions
	 */
	public function test_needs_the_capability() {
		wp_admin_app_register_change_value_functions();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		foreach ( array( 'find', 'preview', 'change', 'undo' ) as $name ) {
			$this->assertSame( 'not_allowed', wp_admin_app_call_function( "change-value/$name", array( 'x', 'y', array() ) )->get_error_code(), $name );
		}
	}

	/**
	 * @covers ::wp_admin_app_find_value
	 */
	public function test_an_author_only_changes_their_own_posts() {
		self::create( 'A month is 240 €.' );
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$own    = self::create( 'A year is 240 €.', array( 'post_author' => $author ) );
		wp_set_current_user( $author );
		$found = wp_admin_app_find_value( '240 €' );
		$this->assertSame( array( $own ), array_column( $found['items'], 'id' ) );
		$this->assertCount( 1, $found['elsewhere'] );
	}

	/**
	 * @covers ::wp_admin_app_get_change_value_screen
	 */
	public function test_the_address_has_the_value() {
		$_GET['find'] = wp_slash( ' “24’0” € ' );
		$this->assertSame( '“24’0” €', wp_admin_app_get_change_value_screen()['find'] );
		$_GET['find']   = array( 'x' );
		$_GET['change'] = 'x';
		$this->assertSame(
			array(
				'find'   => '',
				'change' => null,
			),
			wp_admin_app_get_change_value_screen()
		);
	}
}
