<?php
/**
 * Tests for site drafts.
 *
 * @package WordPress
 *
 * @covers WP_Site_Draft
 * @covers WP_Site_Draft_Lens
 *
 * @group site-drafts
 */
class Tests_SiteDrafts_SiteDraft extends WP_UnitTestCase {

	private static int $page;
	private static int $new;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$page = $factory->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Hours',
				'post_name'    => 'hours',
				'post_content' => self::text( 'Monday' ) . "\n\n" . self::text( 'Sunday' ),
			)
		);
		self::$new  = $factory->post->create(
			array(
				'post_title'  => 'News',
				'post_status' => 'draft',
			)
		);
	}

	public function set_up() {
		parent::set_up();
		// Each test starts with the first post types only.
		_wp_register_site_draft_post_types();
		wp_set_current_user( 1 );
		// Each test already runs in a transaction.
		add_filter( 'query', array( self::class, 'use_savepoint' ) );
	}

	public static function use_savepoint( $query ) {
		return array(
			'START TRANSACTION' => 'SAVEPOINT site_draft',
			'COMMIT'            => 'RELEASE SAVEPOINT site_draft',
			'ROLLBACK'          => 'ROLLBACK TO SAVEPOINT site_draft',
		)[ $query ] ?? $query;
	}

	public function tear_down() {
		remove_filter( 'query', array( self::class, 'use_savepoint' ) );
		WP_Site_Draft_Lens::show( array() );
		parent::tear_down();
	}

	private static function text( string $text ): string {
		return "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->";
	}

	private function create( array $changes ): WP_Site_Draft {
		$draft = WP_Site_Draft::create( 'Christmas' );
		foreach ( $changes as $post_id => $values ) {
			$draft->add( $post_id, $values );
		}
		return $draft;
	}

	private function show( WP_Site_Draft $draft ): void {
		WP_Site_Draft_Lens::show( WP_Site_Draft::get_new_values( $draft->get_changes() ) );
		wp_cache_flush();
	}

	/**
	 * @dataProvider data_queries
	 */
	public function test_every_query_sees_the_changes( string $query ) {
		global $wpdb;
		$title = "It's 100% \"new\" \\ FROM $wpdb->posts";
		$this->show(
			$this->create(
				array(
					self::$page => array(
						'fields' => array(
							'post_title' => $title,
							'post_name'  => 'times',
						),
						'meta'   => array( 'color' => array( 'red', 'blue' ) ),
						'terms'  => array( 'category' => array( 1 ) ),
					),
				)
			)
		);
		$query = strtr(
			$query,
			array(
				'{posts}' => $wpdb->posts,
				'{meta}'  => $wpdb->postmeta,
				'{terms}' => $wpdb->term_relationships,
				'{id}'    => self::$page,
			)
		);
		$this->assertSame( $title, $wpdb->get_var( $query ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The queries are the ones of the data provider.
	}

	public static function data_queries(): array {
		return array(
			array( 'SELECT post_title FROM {posts} WHERE ID = {id}' ),
			array( "select post_title from {posts}\nwhere post_name = 'times'" ),
			array( 'SELECT p.post_title FROM {posts} p WHERE p.ID = {id}' ),
			array( 'SELECT post_title FROM `{posts}` AS `x` WHERE ID = {id}' ),
			array( 'SELECT a.post_title FROM {meta} m, {posts} a WHERE a.ID = {id} LIMIT 1' ),
			array( 'SELECT {posts}.post_title FROM {posts} FORCE INDEX (PRIMARY) WHERE {posts}.ID = {id}' ),
			array( "(SELECT post_title FROM {posts} WHERE ID = {id}) UNION (SELECT 'a' FROM {posts} WHERE 1 = 0)" ),
			array( "SELECT p.post_title FROM {posts} p JOIN {meta} m ON m.post_id = p.ID WHERE m.meta_value = 'blue'" ),
			array( 'SELECT p.post_title FROM {posts} p JOIN {terms} t ON t.object_id = p.ID WHERE t.term_taxonomy_id = 1 AND p.ID = {id}' ),
			array( "SELECT post_title FROM {posts} WHERE ID IN (SELECT ID FROM {posts} WHERE post_title LIKE 'It\\'s 100%')" ),
			array( "SELECT post_title FROM {posts} /* {posts} it's */ WHERE ID = {id} AND '{posts}' = '{posts}'" ),
		);
	}

	public function test_functions_see_the_changes_and_the_live_site_stays() {
		global $wpdb;
		$draft = $this->create(
			array(
				self::$page => array(
					'fields' => array( 'post_name' => 'times' ),
					'meta'   => array( '_thumbnail_id' => array( '77' ) ),
				),
				self::$new  => array( 'fields' => array( 'post_status' => 'publish' ) ),
			)
		);
		$this->assertNull( get_page_by_path( 'times' ) );

		$this->show( $draft );
		$this->assertSame( self::$page, get_page_by_path( 'times' )->ID );
		$this->assertSame( 77, get_post_thumbnail_id( self::$page ) );
		$this->assertContains( self::$new, get_posts( array( 'fields' => 'ids' ) ) );

		$name = static fn() => $wpdb->get_var( $wpdb->prepare( "SELECT post_name FROM $wpdb->posts WHERE ID = %d", self::$page ) );
		$this->assertSame( 'hours', WP_Site_Draft_Lens::live( $name ) );
	}

	public function test_publishes_everything_and_undoes_it() {
		$draft = $this->create(
			array(
				self::$page => array(
					'fields' => array( 'post_title' => "Christmas \\ 'hours'" ),
					'meta'   => array( 'days' => array( serialize( array( 24, 25 ) ) ) ),
					'terms'  => array( 'category' => array( 1 ) ),
				),
				self::$new  => array( 'fields' => array( 'post_status' => 'publish' ) ),
			)
		);
		$this->assertTrue( $draft->publish() );
		$this->assertSame( "Christmas \\ 'hours'", get_post( self::$page )->post_title );
		$this->assertSame( array( 24, 25 ), get_post_meta( self::$page, 'days', true ) );
		$this->assertSame( array( 1 ), wp_get_object_terms( self::$page, 'category', array( 'fields' => 'ids' ) ) );
		$this->assertSame( 'publish', get_post_status( self::$new ) );
		$this->assertSame( 'site_draft_not_open', $draft->publish()->get_error_code() );

		$this->assertInstanceOf( WP_Site_Draft::class, $draft->undo() );
		$this->assertSame( 'Hours', get_post( self::$page )->post_title );
		$this->assertSame( array(), get_post_meta( self::$page, 'days' ) );
		$this->assertSame( array(), wp_get_object_terms( self::$page, 'category' ) );
		$this->assertSame( 'draft', get_post_status( self::$new ) );
	}

	public function test_keeps_a_change_of_another_block_on_the_live_site() {
		$draft = $this->create(
			array( self::$page => array( 'fields' => array( 'post_content' => self::text( 'Monday, short' ) . "\n\n" . self::text( 'Sunday' ) ) ) )
		);
		wp_update_post(
			array(
				'ID'           => self::$page,
				'post_content' => self::text( 'Monday' ) . "\n\n" . self::text( 'Sunday, long' ),
			)
		);
		$expected = self::text( 'Monday, short' ) . "\n\n" . self::text( 'Sunday, long' );
		$this->assertSame( $expected, $draft->get_changes()[ self::$page ]['fields']['post_content']['to'], 'The preview has it right away.' );
		$this->assertTrue( $draft->publish() );
		$this->assertSame( $expected, get_post( self::$page )->post_content );

		$draft->undo();
		$this->assertSame( self::text( 'Monday' ) . "\n\n" . self::text( 'Sunday, long' ), get_post( self::$page )->post_content );
	}

	public function test_a_conflict_publishes_nothing() {
		$draft = $this->create(
			array(
				self::$new  => array( 'fields' => array( 'post_status' => 'publish' ) ),
				self::$page => array( 'fields' => array( 'post_title' => 'Ours' ) ),
			)
		);
		wp_update_post(
			array(
				'ID'         => self::$page,
				'post_title' => 'Live',
			)
		);
		$error = $draft->publish();
		$this->assertSame( 'site_draft_conflict', $error->get_error_code() );
		$this->assertSame( 'Live', $error->get_error_data()['conflicts'][0]['live'] );
		$this->assertSame( 'Live', get_post( self::$page )->post_title );
		$this->assertSame( 'draft', get_post_status( self::$new ) );
		$this->assertSame( 'draft', get_post_status( $draft->id ) );
	}

	/**
	 * @dataProvider data_versions
	 */
	public function test_someone_can_choose_a_version( string $version, string $expected ) {
		$draft = $this->create(
			array(
				self::$page => array(
					'fields' => array(
						'post_title'   => 'Ours',
						'post_excerpt' => 'Also in the site draft',
					),
				),
			)
		);
		wp_update_post(
			array(
				'ID'         => self::$page,
				'post_title' => 'Live',
			)
		);
		$draft->resolve( self::$page, $draft->get_conflicts()[0]['id'], $version );
		$this->assertSame( array(), $draft->get_conflicts() );
		$this->assertTrue( $draft->publish() );
		$this->assertSame( $expected, get_post( self::$page )->post_title );
		$this->assertSame( 'Also in the site draft', get_post( self::$page )->post_excerpt );
	}

	public static function data_versions(): array {
		return array( array( 'ours', 'Ours' ), array( 'live', 'Live' ) );
	}

	public function test_publishes_only_what_is_accepted() {
		$draft = $this->create(
			array(
				self::$page => array(
					'fields' => array(
						'post_title'   => 'New title',
						'post_content' => self::text( 'Monday, short' ) . "\n\n" . self::text( 'Sunday, long' ),
					),
				),
			)
		);
		$this->assertTrue( $draft->suggest() );
		$this->assertSame( 'site_draft_nothing_accepted', $draft->publish_accepted()->get_error_code() );

		$parts = $draft->get_parts( self::$page );
		$this->assertSame( array( 'post_title', 'post_content', 'post_content' ), array_column( $parts, 'name' ) );
		$draft->decide( self::$page, $parts[0]['id'], 'accepted' );
		$draft->decide( self::$page, $parts[2]['id'], 'accepted' );
		$draft->decide( self::$page, $parts[1]['id'], 'rejected', 'We stay open.' );
		$published = $draft->publish_accepted();

		$this->assertSame( 'New title', get_post( self::$page )->post_title );
		$this->assertSame( self::text( 'Monday' ) . "\n\n" . self::text( 'Sunday, long' ), get_post( self::$page )->post_content );

		// The rest waits with its reason, which is a note at the block.
		$rest = $draft->get_parts( self::$page );
		$this->assertCount( 1, $rest );
		$this->assertSame( 'rejected', $rest[0]['state'] );
		$this->assertSame( 'We stay open.', get_comment( $rest[0]['note'] )->comment_content );
		$this->assertStringContainsString( '"noteId":' . $rest[0]['note'], $rest[0]['to'] );
		$this->assertStringNotContainsString( 'noteId', get_post( self::$page )->post_content );

		$published->undo();
		$this->assertSame( 'Hours', get_post( self::$page )->post_title );
		$this->assertSame( self::text( 'Monday' ) . "\n\n" . self::text( 'Sunday' ), get_post( self::$page )->post_content );
	}

	public function test_the_same_change_twice_has_two_decisions() {
		$draft = $this->create(
			array(
				self::$page => array(
					'fields' => array( 'post_content' => implode( "\n\n", array( self::text( 'New' ), self::text( 'Monday' ), self::text( 'New' ), self::text( 'Sunday' ) ) ) ),
				),
			)
		);
		$parts = $draft->get_parts( self::$page );
		$this->assertCount( 2, array_unique( array_column( $parts, 'id' ) ) );
		$draft->decide( self::$page, $parts[0]['id'], 'accepted' );
		$draft->decide( self::$page, $parts[1]['id'], 'rejected', 'Once is enough.' );

		// The note is at the second one.
		$content = $draft->get_changes()[ self::$page ]['fields']['post_content']['to'];
		$this->assertGreaterThan( strpos( $content, 'Monday' ), strpos( $content, 'noteId' ) );

		$draft->publish_accepted();
		$this->assertSame( self::text( 'New' ) . "\n\n" . self::text( 'Monday' ) . "\n\n" . self::text( 'Sunday' ), get_post( self::$page )->post_content );
		$rest = $draft->get_parts( self::$page );
		$this->assertSame( array( 'rejected' ), array_column( $rest, 'state' ) );
		$this->assertSame( 'Once is enough.', get_comment( $rest[0]['note'] )->comment_content );
		$this->assertSame( 'site_draft_nothing_accepted', $draft->publish_accepted()->get_error_code() );
	}

	public function test_the_review_marks_the_same_change_twice() {
		$draft = $this->create(
			array(
				self::$page => array(
					'fields' => array( 'post_content' => self::text( 'New' ) . "\n\n" . self::text( 'Monday' ) . "\n\n" . self::text( 'New' ) . "\n\n" . self::text( 'Sunday' ) ),
				),
			)
		);
		require_once ABSPATH . WPINC . '/class-wp-site-draft-review.php';
		$find = new ReflectionMethod( WP_Site_Draft_Review::class, 'find_changes' );
		$find->invoke( null, $draft, self::$page, false );
		add_filter( 'render_block', array( WP_Site_Draft_Review::class, 'mark' ), PHP_INT_MAX, 3 );
		$html = do_blocks( $draft->get_changes()[ self::$page ]['fields']['post_content']['to'] );
		foreach ( array_column( $draft->get_parts( self::$page ), 'id' ) as $id ) {
			$this->assertSame( 1, substr_count( $html, $id ) );
		}
	}

	public function test_a_decision_ends_when_the_author_changes_the_part() {
		$draft = $this->create( array( self::$page => array( 'fields' => array( 'post_title' => 'New title' ) ) ) );
		$part  = $draft->get_parts( self::$page )[0];
		$draft->decide( self::$page, $part['id'], 'rejected', 'Too short.' );
		$this->assertSame( 'rejected', $draft->get_parts( self::$page )[0]['state'] );
		$draft->add( self::$page, array( 'fields' => array( 'post_title' => 'A longer title' ) ) );
		$this->assertArrayNotHasKey( 'state', $draft->get_parts( self::$page )[0] );
		$this->assertSame( 'site_draft_missing_part', $draft->decide( self::$page, $part['id'], 'accepted' )->get_error_code() );
	}

	public function test_one_notification_for_a_suggestion_and_one_when_it_comes_back() {
		$author = self::factory()->user->create( array( 'role' => 'editor' ) );
		$get    = static fn() => array_column( wp_get_notices(), 'id' );
		wp_set_current_user( $author );
		$draft  = $this->create( array( self::$page => array( 'fields' => array( 'post_title' => 'New title' ) ) ) );
		$draft->suggest();
		wp_set_current_user( 1 );
		$this->assertContains( "core/site-draft-suggestion/$draft->id", $get() );
		$draft->send_back();
		$this->assertNotContains( "core/site-draft-suggestion/$draft->id", $get() );
		wp_set_current_user( $author );
		$this->assertContains( "core/site-draft-back/$draft->id", $get() );
		$draft->suggest();
		$this->assertNotContains( "core/site-draft-back/$draft->id", $get() );
	}

	public function test_a_failure_in_the_middle_publishes_nothing() {
		$draft = $this->create(
			array(
				self::$page => array( 'fields' => array( 'post_title' => 'Ours' ) ),
				self::$new  => array( 'fields' => array( 'post_status' => 'publish' ) ),
			)
		);
		wp_delete_post( self::$new, true );
		$this->assertSame( 'site_draft_missing_post', $draft->publish()->get_error_code() );
		$this->assertSame( 'Hours', get_post( self::$page )->post_title );
	}

	public function test_a_scheduled_one_keeps_html_that_its_author_was_allowed_to_use() {
		$html  = "<!-- wp:html -->\n<iframe src=\"https://example.com\"></iframe>\n<!-- /wp:html -->";
		$draft = $this->create( array( self::$page => array( 'fields' => array( 'post_content' => $html ) ) ) );
		$time  = time() + HOUR_IN_SECONDS;
		$this->assertTrue( $draft->schedule( $time ) );
		$this->assertSame( 'future', get_post_status( $draft->id ) );
		$this->assertSame( $time, wp_next_scheduled( 'wp_publish_site_draft', array( $draft->id ) ) );

		wp_set_current_user( 0 );
		kses_init();
		do_action( 'wp_publish_site_draft', $draft->id );
		$this->assertSame( $html, get_post( self::$page )->post_content );
	}

	public function test_a_scheduled_one_with_a_conflict_waits_for_someone() {
		$draft = $this->create( array( self::$page => array( 'fields' => array( 'post_title' => 'Ours' ) ) ) );
		$draft->schedule( time() + HOUR_IN_SECONDS );
		wp_update_post(
			array(
				'ID'         => self::$page,
				'post_title' => 'Live',
			)
		);
		do_action( 'wp_publish_site_draft', $draft->id );
		$this->assertSame( 'Live', get_post( self::$page )->post_title );
		$this->assertSame( 'draft', get_post_status( $draft->id ) );
		$this->assertNotEmpty( get_post_meta( $draft->id, '_wp_site_draft_problem', true ) );
		$this->assertContains( "core/site-draft/$draft->id", array_column( wp_get_notices(), 'id' ), 'People hear of it.' );
	}

	public function test_a_template_that_someone_else_created_is_a_conflict() {
		switch_theme( 'twentytwentyfive' );
		$create = static function ( string $status, string $content ): int {
			$id = self::factory()->post->create(
				array(
					'post_type'    => 'wp_template_part',
					'post_name'    => 'header',
					'post_status'  => $status,
					'post_content' => $content,
				)
			);
			wp_set_object_terms( $id, 'twentytwentyfive', 'wp_theme' );
			return $id;
		};
		$ours   = $create( 'site-draft', self::text( 'ours' ) );
		$draft  = $this->create( array( $ours => array( 'fields' => array( 'post_status' => 'publish' ) ) ) );
		$this->assertSame( 'theme', get_block_template( 'twentytwentyfive//header', 'wp_template_part' )->source, 'The live site has the file.' );
		$this->assertSame( array(), $draft->get_conflicts() );

		$create( 'publish', self::text( 'live' ) );
		$this->assertSame( self::text( 'live' ), $draft->publish()->get_error_data()['conflicts'][0]['live'] );
	}

	public function test_a_value_that_is_live_again_is_no_change() {
		$draft = $this->create( array( self::$page => array( 'fields' => array( 'post_title' => 'New' ) ) ) );
		$draft->add( self::$page, array( 'fields' => array( 'post_title' => 'Hours' ) ) );
		$this->assertSame( array(), $draft->get_changes() );
	}

	public function test_publishing_needs_the_permission_for_each_thing() {
		$draft  = $this->create( array( self::$page => array( 'fields' => array( 'post_title' => 'New' ) ) ) );
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->assertTrue( wp_can_use_site_draft( $draft, 'publish' ) );
		wp_set_current_user( $author );
		$this->assertFalse( wp_can_use_site_draft( $draft, 'read' ) );
		$this->assertFalse( wp_can_use_site_draft( $draft, 'publish' ) );
	}
}
