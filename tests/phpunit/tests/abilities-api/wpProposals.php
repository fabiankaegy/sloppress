<?php

declare( strict_types=1 );

/**
 * Tests for proposals: changes to something published that wait for a person.
 *
 * @covers ::wp_create_proposal
 * @covers ::wp_publish_proposal
 * @covers ::wp_decline_proposal
 * @covers ::_wp_propose_with_ability
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpProposals extends WP_UnitTestCase {

	private static $editor;
	private static $other;

	private const BLOCKS = "<!-- wp:paragraph -->\n<p>Open from nine.</p>\n<!-- /wp:paragraph -->";

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		self::$editor = $factory->user->create( array( 'role' => 'editor' ) );
		self::$other  = $factory->user->create( array( 'role' => 'editor' ) );
	}

	public function set_up(): void {
		global $wp_current_filter;
		parent::set_up();
		foreach ( array(
			'wp_abilities_api_categories_init' => 'wp_register_core_ability_categories',
			'wp_abilities_api_init'            => 'wp_register_core_abilities',
		) as $action => $register ) {
			$wp_current_filter[] = $action;
			$register();
			array_pop( $wp_current_filter );
		}
		wp_set_current_user( self::$editor );
		wp_update_ability_access_settings( 'everyone', '', array( 'groups' => array( 'content' => 'review' ) ) );
	}

	public function tear_down(): void {
		unset( $_GET['proposal'], $GLOBALS['wp_rest_application_password_uuid'], $GLOBALS['wp_rest_server'] );
		foreach ( wp_get_abilities() as $ability ) {
			wp_unregister_ability( $ability->get_name() );
		}
		foreach ( wp_get_ability_categories() as $category ) {
			wp_unregister_ability_category( $category->get_slug() );
		}
		parent::tear_down();
	}

	private function create_page( string $status = 'publish' ): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => $status,
				'post_title'   => 'Hours',
				'post_content' => self::BLOCKS,
				'post_excerpt' => '',
			)
		);
	}

	private function run_ability( string $name, array $input ) {
		return wp_run_as_ability_caller(
			array(
				'type' => 'app',
				'name' => 'Bot',
			),
			static fn() => wp_get_ability( $name )->execute( $input )
		);
	}

	private function update( int $page, array $data ) {
		return $this->run_ability(
			'core/content-update',
			array(
				'where' => array(
					'type' => 'page',
					'id'   => $page,
				),
				'data'  => $data,
			)
		);
	}

	private function propose( int $page, array $data = array( 'title' => 'New hours' ) ): int {
		$result = $this->update( $page, $data );
		$this->assertWPError( $result );
		$this->assertSame( 'proposal_saved', $result->get_error_code(), $result->get_error_message() );
		return $result->get_error_data()['proposal'];
	}

	private function get_version( int $id ): string {
		return wp_get_proposal_changes( wp_get_proposal( $id ) )['version'];
	}

	public function test_a_change_waits_and_then_a_person_publishes_it(): void {
		$page   = $this->create_page();
		$before = get_post( $page )->to_array();
		$id     = $this->propose( $page, array( 'title' => 'New “hours” \ more' ) );

		clean_post_cache( $page );
		$this->assertSame( $before, get_post( $page )->to_array(), 'Nothing of the page changes.' );
		$this->assertSame( 'Bot', wp_get_proposal_changes( wp_get_proposal( $id ) )['app'] );

		$this->assertSame( $page, wp_publish_proposal( $id, $this->get_version( $id ) ) );
		$this->assertSame( wp_get_proposal( $id ), null );
		$this->assertSame( 'New “hours” \ more', get_post( $page )->post_title );
		$this->assertSame( self::BLOCKS, get_post( $page )->post_content );
	}

	public function test_blocks(): void {
		$page  = $this->create_page();
		$input = array(
			'where' => array(
				'type' => 'page',
				'id'   => $page,
			),
		);
		$ref   = wp_get_ability( 'core/content-blocks-get' )->execute( $input )['blocks'][0]['ref'];
		$edit  = array(
			'action'     => 'update',
			'ref'        => $ref,
			'attributes' => array( 'content' => 'Open from ten.' ),
		);
		$input = $input + array( 'edits' => array( $edit ) );
		$valid = wp_get_ability( 'core/content-blocks-update' )->prepare_input( $input );
		if ( is_wp_error( $valid ) ) {
			$this->fail( $valid->get_error_message() );
		}
		$result = $this->run_ability( 'core/content-blocks-update', $input );
		$this->assertSame( 'proposal_saved', $result->get_error_code(), $result->get_error_message() );
		$this->assertSame( self::BLOCKS, get_post( $page )->post_content );
		$id = $result->get_error_data()['proposal'];
		$this->assertStringContainsString( 'Open from ten.', wp_get_proposal( $id )->post_content );
	}

	public function test_it_is_no_revision(): void {
		$page  = $this->create_page();
		$count = count( wp_get_post_revisions( $page ) );
		$id    = $this->propose( $page );
		$this->assertCount( $count, wp_get_post_revisions( $page ) );
		add_filter( 'wp_revisions_to_keep', static fn() => 1 );
		foreach ( array( 'A', 'B', 'C' ) as $content ) {
			wp_update_post(
				array(
					'ID'           => $page,
					'post_content' => $content,
				)
			);
		}
		$this->assertNotNull( wp_get_proposal( $id ), 'It is not cleaned up with the revisions.' );
		wp_delete_post( $page, true );
		$this->assertNull( get_post( $id ), 'It goes away with the page.' );
	}

	public function test_nobody_can_read_it_from_outside(): void {
		$id = $this->propose( $this->create_page() );
		wp_set_current_user( 0 );
		$this->go_to( home_url( "?p=$id" ) );
		$this->assertFalse( have_posts() );
		$this->go_to( home_url( "?p=$id&preview=true" ) );
		$this->assertFalse( have_posts() );
	}

	public function test_the_page_changed_in_the_meantime(): void {
		$page    = $this->create_page();
		$id      = $this->propose( $page );
		$version = $this->get_version( $id );
		$this->assertFalse( wp_get_proposal_changes( wp_get_proposal( $id ) )['is_outdated'] );

		wp_update_post(
			array(
				'ID'         => $page,
				'post_title' => 'By hand',
			)
		);
		$this->assertTrue( wp_get_proposal_changes( wp_get_proposal( $id ) )['is_outdated'] );
		$result = wp_publish_proposal( $id, $version );
		$this->assertSame( 'proposal_outdated', $result->get_error_code() );
		$this->assertSame( 'By hand', get_post( $page )->post_title );

		$this->assertSame( $page, wp_publish_proposal( $id, $this->get_version( $id ) ), 'The person has seen the newer one.' );
	}

	public function test_a_change_to_another_field_stays(): void {
		$page = $this->create_page();
		$id   = $this->propose( $page );
		wp_update_post(
			array(
				'ID'           => $page,
				'post_content' => 'By hand',
			)
		);
		$this->assertFalse( wp_get_proposal_changes( wp_get_proposal( $id ) )['is_outdated'] );
		wp_publish_proposal( $id, $this->get_version( $id ) );
		$this->assertSame( 'By hand', get_post( $page )->post_content );
		$this->assertSame( 'New hours', get_post( $page )->post_title );
	}

	public function test_two_people(): void {
		$page  = $this->create_page();
		$first = $this->propose( $page );
		$again = $this->update( $page, array( 'title' => 'Another' ) );
		$this->assertSame( 'proposal_exists', $again->get_error_code() );
		$this->assertStringContainsString( "proposal=$first", $again->get_error_message() );

		wp_set_current_user( self::$other );
		$second = $this->propose( $page, array( 'title' => 'Of the other' ) );
		$this->assertFalse( wp_get_proposal_changes( wp_get_proposal( $second ) )['is_outdated'] );
		wp_publish_proposal( $first, $this->get_version( $first ) );
		$this->assertTrue( wp_get_proposal_changes( wp_get_proposal( $second ) )['is_outdated'], 'The second one says that the first one is there now.' );
	}

	public function test_an_agent_never_decides(): void {
		$id      = $this->propose( $this->create_page() );
		$version = $this->get_version( $id );
		$as_app  = static fn( $callback ) => wp_run_as_ability_caller( array( 'type' => 'app' ), $callback );
		$this->assertSame( 'proposal_not_allowed', $as_app( static fn() => wp_publish_proposal( $id, $version ) )->get_error_code() );
		$this->assertSame( 'proposal_not_allowed', $as_app( static fn() => wp_decline_proposal( $id ) )->get_error_code() );
	}

	public function test_only_people_who_can_publish_it(): void {
		$id = $this->propose( $this->create_page() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( 'proposal_not_allowed', wp_publish_proposal( $id, $this->get_version( $id ) )->get_error_code() );
		$this->assertSame( array(), _wp_get_proposals_to_decide() );
		wp_set_current_user( self::$other );
		$this->assertArrayHasKey( $id, _wp_get_proposals_to_decide() );
		$this->assertTrue( wp_decline_proposal( $id ) );
		$this->assertSame( 'proposal_not_found', wp_decline_proposal( $id )->get_error_code() );
	}

	/**
	 * @dataProvider data_not_possible
	 */
	public function test_what_can_not_be_proposed( string $status, array $data ): void {
		$page   = $this->create_page( $status );
		$before = get_post( $page )->to_array();
		$result = $this->update( $page, $data );
		$this->assertSame( 'proposal_not_possible', $result->get_error_code(), $result->get_error_message() );
		clean_post_cache( $page );
		$this->assertSame( $before, get_post( $page )->to_array() );
		$this->assertSame( array(), wp_get_proposals() );
	}

	public static function data_not_possible(): array {
		return array(
			'publishing a draft' => array( 'draft', array( 'status' => 'publish' ) ),
			'taking it offline'  => array( 'publish', array( 'status' => 'draft' ) ),
			'another address'    => array(
				'publish',
				array(
					'title' => 'New',
					'slug'  => 'new',
				),
			),
		);
	}

	public function test_a_new_page(): void {
		$create = fn( $status ) => $this->run_ability(
			'core/content-create',
			array(
				'data' => array(
					'type'   => 'page',
					'title'  => 'New',
					'status' => $status,
				),
			)
		);
		$count  = (int) wp_count_posts( 'page' )->publish;
		$this->assertSame( 'proposal_not_possible', $create( 'publish' )->get_error_code() );
		$this->assertSame( $count, (int) wp_count_posts( 'page' )->publish );
		$this->assertSame( 'pending', $create( 'pending' )['status'] );
	}

	public function test_an_error_of_the_ability_stays(): void {
		$result = $this->update( $this->create_page(), array( 'title' => 'Hours' ) );
		$this->assertSame( 'proposal_empty', $result->get_error_code() );
		$this->assertFalse( has_filter( 'wp_insert_post_empty_content' ) );
	}

	public function test_html_that_the_agent_may_not_use(): void {
		$page = $this->create_page();
		$user = get_userdata( self::$editor );
		$user->add_cap( 'unfiltered_html', false );
		wp_set_current_user( 0 );
		wp_set_current_user( self::$editor );
		$id = $this->propose( $page, array( 'content' => '<p>Hi</p><script>alert(1)</script>' ) );
		$user->remove_cap( 'unfiltered_html' );
		$this->assertStringNotContainsString( '<script', wp_get_proposal( $id )->post_content );
	}

	public function test_the_editor_gets_it_only_for_people_who_can_decide(): void {
		$page = $this->create_page();
		$id   = $this->propose( $page );
		$get  = static fn( $post ) => wp_add_proposal_editor_setting( array(), new WP_Block_Editor_Context( array( 'post' => get_post( $post ) ) ) );
		$this->assertSame( array(), $get( $page ) );

		$_GET['proposal'] = (string) $id;
		$proposal         = $get( $page )['proposal'];
		$this->assertSame( 'New hours', $proposal['title'] );
		$this->assertSame( self::BLOCKS, $proposal['content'], 'What it does not change is there too.' );
		$this->assertFalse( $get( $this->create_page() )['proposal'], 'It is for another page.' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertFalse( $get( $page )['proposal'] );
	}

	public function test_the_route_is_only_for_people(): void {
		$page           = $this->create_page();
		$id             = $this->propose( $page );
		$run            = static function ( string $action ) use ( $id ) {
			$request = new WP_REST_Request( 'POST', "/wp-block-editor/v1/proposals/$id/$action" );
			$request->set_param( 'version', wp_get_proposal( $id ) ? wp_get_proposal_changes( wp_get_proposal( $id ) )['version'] : '' );
			return rest_do_request( $request );
		};
		list( , $item ) = WP_Application_Passwords::create_new_application_password( self::$editor, array( 'name' => 'Bot' ) );

		$GLOBALS['wp_rest_application_password_uuid'] = $item['uuid'];
		$this->assertSame( 403, $run( 'publish' )->get_status() );
		$this->assertSame( 403, $run( 'decline' )->get_status() );
		unset( $GLOBALS['wp_rest_application_password_uuid'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( 403, $run( 'publish' )->get_status() );
		wp_set_current_user( self::$other );
		$this->assertStringContainsString( 'decided=publish', $run( 'publish' )->get_data()['url'] );
		$this->assertSame( 'New hours', get_post( $page )->post_title );
		$this->assertSame( 404, $run( 'publish' )->get_status() );
	}

	public function test_notifications(): void {
		$id   = $this->propose( $this->create_page() );
		$args = array(
			'number'  => 5,
			'before'  => null,
			'exclude' => array(),
			'include' => null,
		);
		$this->assertSame( array( $id ), array_keys( _wp_get_proposal_notifications( $args ) ) );
		$this->assertSame( 1, wp_get_notification_counts()['core/proposal'] );
		$this->assertStringContainsString( 'Bot', _wp_get_proposal_notifications( $args )[ $id ]['title'] );
		$this->assertSame( array(), _wp_get_proposal_notifications( array( 'exclude' => array( $id ) ) + $args ) );
	}
}
