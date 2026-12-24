<?php
/**
 * Tests that agents work in site drafts.
 *
 * @package WordPress
 *
 * @covers WP_Abilities_Site_Drafts
 * @covers WP_Site_Draft_Preview::run
 *
 * @group site-drafts
 * @group abilities-api
 */
class Tests_SiteDrafts_SiteDraftAbilities extends WP_UnitTestCase {

	private static int $page;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$page = $factory->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Hours',
				'post_content' => self::text( 'Monday' ) . "\n\n" . self::text( 'Sunday' ),
			)
		);
	}

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		remove_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		remove_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		add_action( 'wp_abilities_api_categories_init', 'wp_register_core_ability_categories' );
		add_action( 'wp_abilities_api_init', 'wp_register_core_abilities' );
		if ( ! wp_has_ability( 'core/site-draft-create' ) ) {
			do_action( 'wp_abilities_api_categories_init' );
			do_action( 'wp_abilities_api_init' );
		}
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

	public function set_up() {
		parent::set_up();
		_wp_register_site_draft_post_types();
		wp_set_current_user( 1 );
		add_filter( 'query', array( Tests_SiteDrafts_SiteDraft::class, 'use_savepoint' ) );
	}

	public function tear_down() {
		remove_filter( 'query', array( Tests_SiteDrafts_SiteDraft::class, 'use_savepoint' ) );
		parent::tear_down();
	}

	private static function text( string $text ): string {
		return "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->";
	}

	private function run_ability( string $name, array $input ) {
		return wp_get_ability( $name )->execute( $input );
	}

	private function update( array $data, array $input = array() ) {
		return $this->run_ability(
			'core/content-update',
			$input + array(
				'where' => array(
					'type' => 'page',
					'id'   => self::$page,
				),
				'data'  => $data,
			)
		);
	}

	public function test_refuses_to_change_something_live_without_being_told() {
		$error = $this->update( array( 'title' => 'New' ) );
		$this->assertWPError( $error );
		$this->assertSame( 'content_is_live', $error->get_error_code() );
		$this->assertStringContainsString( 'core/site-draft-create', $error->get_error_message() );
		$this->assertSame( 'Hours', get_post( self::$page )->post_title );

		$this->assertNotWPError( $this->update( array( 'title' => 'New' ), array( 'live' => true ) ) );
		$this->assertSame( 'New', get_post( self::$page )->post_title );
	}

	public function test_a_site_can_allow_it() {
		add_filter( 'wp_allow_live_changes_by_abilities', '__return_true' );
		$this->assertNotWPError( $this->update( array( 'title' => 'New' ) ) );
	}

	public function test_changes_what_is_not_published_as_before() {
		wp_update_post(
			array(
				'ID'          => self::$page,
				'post_status' => 'draft',
			)
		);
		$this->assertNotWPError( $this->update( array( 'title' => 'New' ) ) );
		$this->assertSame( 'New', get_post( self::$page )->post_title );
	}

	public function test_works_in_a_site_draft_and_leaves_the_live_site() {
		$draft  = $this->run_ability( 'core/site-draft-create', array( 'title' => 'Christmas' ) );
		$where  = array(
			'type' => 'page',
			'id'   => self::$page,
		);
		$blocks = $this->run_ability( 'core/content-blocks-get', array( 'where' => $where ) )['blocks'];
		$result = $this->run_ability(
			'core/content-blocks-update',
			array(
				'where'      => $where,
				'site_draft' => $draft['id'],
				'edits'      => array(
					array(
						'action'     => 'update',
						'ref'        => $blocks[1]['ref'],
						'attributes' => array( 'content' => 'Sunday, closed' ),
					),
				),
			)
		);
		$this->assertNotWPError( $result );
		$this->assertStringContainsString( 'page=site-drafts', $result['site_draft']['review_url'] );
		$this->assertArrayNotHasKey( 'revision', $result );

		// The live site, its cache, and its revisions are the same.
		$this->assertStringNotContainsString( 'closed', get_post( self::$page )->post_content );
		$this->assertSame( array(), wp_get_post_revisions( self::$page ) );
		$this->assertInstanceOf( WP_Object_Cache::class, $GLOBALS['wp_object_cache'] );

		// The next call sees what the last one did.
		$read = static fn( array $input ): string => wp_json_encode( wp_get_ability( 'core/content-blocks-get' )->execute( $input + array( 'where' => $where ) ) );
		$this->assertStringContainsString( 'closed', $read( array( 'site_draft' => $draft['id'] ) ) );
		$this->assertStringNotContainsString( 'closed', $read( array() ) );
	}

	public function test_an_error_leaves_the_site_draft_as_it_was() {
		$draft  = $this->run_ability( 'core/site-draft-create', array( 'title' => 'Christmas' ) );
		$result = WP_Site_Draft_Preview::run(
			new WP_Site_Draft( $draft['id'] ),
			static function () {
				wp_update_post(
					array(
						'ID'         => self::$page,
						'post_title' => 'New',
					)
				);
				return new WP_Error( 'too_bad' );
			}
		);
		$this->assertWPError( $result );
		$this->assertSame( array(), ( new WP_Site_Draft( $draft['id'] ) )->get_changes() );
		$this->assertNull( WP_Site_Draft_Preview::get_draft() );
		$this->assertSame( 'Hours', get_post( self::$page )->post_title );
	}

	public function test_new_content_waits_in_the_site_draft() {
		$draft  = $this->run_ability( 'core/site-draft-create', array( 'title' => 'Christmas' ) );
		$result = $this->run_ability(
			'core/content-create',
			array(
				'site_draft' => $draft['id'],
				'data'       => array(
					'type'   => 'page',
					'title'  => 'Gifts',
					'status' => 'publish',
				),
			)
		);
		$this->assertNotWPError( $result );
		$this->assertSame( 'draft', get_post_status( $result['id'] ) );
		$this->assertTrue( ( new WP_Site_Draft( $draft['id'] ) )->publish() );
		$this->assertSame( 'publish', get_post_status( $result['id'] ) );
	}

	public function test_an_agent_reads_the_reasons_and_tries_again() {
		$id = $this->run_ability( 'core/site-draft-create', array( 'title' => 'Christmas' ) )['id'];
		$this->update( array( 'title' => 'Hours!!!' ), array( 'site_draft' => $id ) );
		$this->assertSame( 'suggested', $this->run_ability( 'core/site-draft-suggest', array( 'id' => $id ) )['state'] );

		$draft = new WP_Site_Draft( $id );
		$draft->decide( self::$page, $draft->get_parts( self::$page )[0]['id'], 'rejected', 'No exclamation marks.' );
		$draft->send_back();

		$part = $this->run_ability( 'core/site-drafts-get', array( 'id' => $id ) )['changes'][0]['parts'][0];
		$this->assertSame( array( 'rejected', 'No exclamation marks.' ), array( $part['state'], $part['reason'] ) );

		$this->update( array( 'title' => 'Opening hours' ), array( 'site_draft' => $id ) );
		$part = $this->run_ability( 'core/site-drafts-get', array( 'id' => $id ) )['changes'][0]['parts'][0];
		$this->assertSame( array( 'open', 'Hours', 'Opening hours' ), array( $part['state'], $part['from'], $part['to'] ) );
	}

	public function test_a_contributor_can_only_suggest_changes_to_their_own_post() {
		$author = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$own    = self::factory()->post->create( array( 'post_author' => $author ) );
		$other  = self::factory()->post->create();
		wp_set_current_user( $author );
		$draft = WP_Site_Draft::create( 'Mine' );

		$this->assertFalse( current_user_can( 'edit_post', $own ) );
		$this->assertArrayHasKey( 'suggest_changes', _wp_add_suggest_action( array(), get_post( $own ) ) );
		$this->assertArrayNotHasKey( 'suggest_changes', _wp_add_suggest_action( array(), get_post( $other ) ) );
		$can = WP_Site_Draft_Preview::run( $draft, static fn() => array( current_user_can( 'edit_post', $own ), current_user_can( 'edit_post', $other ), current_user_can( 'delete_post', $own ) ) );
		$this->assertSame( array( true, false, false ), $can );
		$this->assertFalse( wp_can_use_site_draft( $draft, 'publish' ) || current_user_can( 'edit_post', $own ) );
	}
}
