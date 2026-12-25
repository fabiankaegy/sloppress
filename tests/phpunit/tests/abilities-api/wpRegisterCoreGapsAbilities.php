<?php
/**
 * Tests for the abilities `core/gaps-query` and `core/gap-record`.
 *
 * @package WordPress
 * @subpackage Abilities_API
 *
 * @covers WP_Abilities_Gaps
 * @covers ::wp_get_gap
 * @covers ::wp_create_gap
 * @covers ::wp_describe_gap
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpRegisterCoreGapsAbilities extends WP_UnitTestCase {

	const CONTENT = "<!-- wp:paragraph -->\n<p>2024: 260</p>\n<!-- /wp:paragraph -->";

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		remove_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		remove_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		add_action( 'wp_abilities_api_categories_init', 'wp_register_core_ability_categories' );
		add_action( 'wp_abilities_api_init', 'wp_register_core_abilities' );
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	public static function tear_down_after_class(): void {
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

	public function set_up(): void {
		parent::set_up();
		_wp_register_gap_post_type();
		$this->log_in( 'editor' );
	}

	private function log_in( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	private function record( string $need, array $more = array() ) {
		return wp_get_ability( 'core/gap-record' )->execute( $more + compact( 'need' ) + array( 'kind' => 'block' ) );
	}

	private function query( array $input = array() ): array {
		return wp_get_ability( 'core/gaps-query' )->execute( $input )['items'];
	}

	private static function get_block( int $id ): array {
		return array(
			'type' => 'page',
			'id'   => $id,
			'ref'  => WP_Block_Markup::read( get_post( $id )->post_content )[0]['ref'],
		);
	}

	private static function create_page( array $more = array() ): int {
		return self::factory()->post->create(
			$more + array(
				'post_type'    => 'page',
				'post_content' => self::CONTENT,
			)
		);
	}

	/**
	 * Forty people with the same need are one record with forty places.
	 */
	public function test_the_same_need_is_one_gap_with_many_places() {
		$pages = array( self::create_page(), self::create_page() );
		$first = $this->record( 'Show numbers of several years as bars', array( 'block' => self::get_block( $pages[0] ) ) );
		$key   = $first['gap']['key'];

		$this->assertTrue( $first['recorded'] );
		$this->assertMatchesRegularExpression( '/^[a-z][a-z0-9]{7}$/', $key );
		$this->assertSame( "<!-- wp:paragraph {\"metadata\":{\"gap\":\"{$key}\"}} -->\n<p>2024: 260</p>\n<!-- /wp:paragraph -->", get_post( $pages[0] )->post_content );

		// The next one sees it first, and nothing is recorded until somebody compared them.
		$second = $this->record( 'A diagram for our statistics' );
		$this->assertFalse( $second['recorded'] );
		$this->assertSame( array( $key ), array_column( $second['others'], 'key' ) );
		$this->assertCount( 1, $this->query() );

		$again = $this->record(
			'A diagram for our statistics',
			array(
				'same_as' => $key,
				'block'   => self::get_block( $pages[1] ),
			)
		);
		$this->assertSame( 2, $again['gap']['places'] );
		$this->assertSame( array( 'A diagram for our statistics' ), $again['gap']['also_called'] );
		$this->assertSame( 'Show numbers of several years as bars', $again['gap']['need'] );

		// A client that sends the same again does not make another one.
		$repeated = $this->record( 'a diagram for our statistics', array( 'is_new' => true ) );
		$this->assertSame( $key, $repeated['gap']['key'] );
		$this->assertCount( 1, $this->query() );

		// The note is in the content, so nothing has to be kept up to date.
		self::factory()->post->create( array( 'post_content' => get_post( $pages[1] )->post_content ) );
		wp_delete_post( $pages[0], true );
		$this->assertSame( 2, $this->query()[0]['places'] );

		$new = $this->record( 'Sell tickets for an event', array( 'is_new' => true ) );
		$this->assertTrue( $new['recorded'] );
		$this->assertNotSame( $key, $new['gap']['key'] );
		$this->assertSame( array( 'Sell tickets for an event', 'Show numbers of several years as bars' ), array_column( $this->query( array( 'search' => 'event tickets' ) ), 'need' ) );
	}

	/**
	 * After an import or a copy to another site, an ID could mean another gap.
	 */
	public function test_a_note_that_this_site_does_not_know_means_nothing() {
		$this->record( 'Show numbers of several years as bars' );
		foreach ( array( '"zzzzzzzz"', '1', '"1"', '["a"]', '{"a":1}', 'true' ) as $value ) {
			self::create_page( array( 'post_content' => "<!-- wp:paragraph {\"metadata\":{\"gap\":{$value}}} --><p>A</p><!-- /wp:paragraph -->" ) );
		}

		$this->assertSame( 0, $this->query()[0]['places'] );
		$this->assertWPError( wp_get_uses( 'gap', 'zzzzzzzz' ) );
		$this->assertSame( 'gap_not_found', $this->record( 'Something', array( 'same_as' => 'zzzzzzzz' ) )->get_error_code() );
		$this->assertSame( array(), WP_Block_Markup::validate( '<!-- wp:paragraph {"metadata":{"gap":"zzzzzzzz"}} --><p>A</p><!-- /wp:paragraph -->' ) );
	}

	/**
	 * Most needs are not a new block.
	 */
	public function test_says_when_an_ability_can_do_it_now() {
		$result = $this->record( 'All links should be underlined', array( 'kind' => 'style' ) );

		$this->assertFalse( $result['recorded'] );
		$this->assertStringContainsString( '`core/styles-update` can do that now', $result['hint'] );
		foreach ( wp_get_gap_kinds() as $kind ) {
			$this->assertTrue( ! isset( $kind['ability'] ) || wp_has_ability( $kind['ability'] ) );
		}
	}

	/**
	 * Everybody sees the gaps, but only the names of items that they can read.
	 */
	public function test_people_do_not_learn_about_private_items() {
		$private = self::create_page( array( 'post_status' => 'private' ) );
		$this->record( 'Show numbers of several years as bars', array( 'block' => self::get_block( $private ) ) );
		$this->log_in( 'contributor' );
		$gap = $this->query()[0];

		$this->assertSame( 1, $gap['places'] );
		$this->assertSame( array(), $gap['items'] );

		// A contributor can record one, but not on a page of somebody else.
		$this->assertTrue( $this->record( 'Sell tickets for an event', array( 'is_new' => true ) )['recorded'] );
		$page = self::create_page( array( 'post_author' => 1 ) );
		$more = array(
			'is_new' => true,
			'block'  => self::get_block( $page ),
		);
		$this->assertSame( 'content_not_found', $this->record( 'Another need', $more )->get_error_code() );
		$this->assertCount( 2, $this->query() );
	}

	public function test_only_people_who_care_for_the_design_change_the_state() {
		$key = $this->record( 'Show numbers of several years as bars' )['gap']['key'];
		$set = array(
			'same_as' => $key,
			'status'  => 'closed',
		);

		$this->assertWPError( $this->record( 'Show numbers of several years as bars', $set ) );
		$this->log_in( 'administrator' );
		$this->assertSame( 'closed', $this->record( 'Show numbers of several years as bars', $set )['gap']['status'] );
		$this->assertCount( 1, $this->query( array( 'status' => 'closed' ) ) );
		$this->assertCount( 0, $this->query( array( 'status' => 'open' ) ) );

		$this->log_in( 'subscriber' );
		$this->assertWPError( wp_get_ability( 'core/gaps-query' )->execute( array() ) );
	}
}
