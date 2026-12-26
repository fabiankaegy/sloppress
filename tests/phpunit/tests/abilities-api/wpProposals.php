<?php

declare( strict_types=1 );

require_once ABSPATH . 'wp-admin/includes/admin.php';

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
		remove_post_type_support( 'page', 'excerpt' );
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
		$page = $this->create_page();
		$id   = $this->propose( $page );
		$this->assertArrayNotHasKey( $id, wp_get_post_revisions( $page ) );
		$this->assertSame( array( 'Hours' ), array_values( wp_list_pluck( wp_get_post_revisions( $page ), 'post_title' ) ), 'Only the page as it was.' );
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

	/**
	 * Proposes a new title for somebody who has several apps.
	 */
	private function propose_from( int $page, array $callers, array $data ) {
		return wp_run_as_ability_caller(
			$callers + array( 'type' => 'app' ),
			static fn() => wp_get_ability( 'core/content-update' )->execute(
				array(
					'where' => array(
						'type' => 'page',
						'id'   => $page,
					),
					'data'  => $data,
				)
			)
		);
	}

	public function test_each_app_has_one_proposal(): void {
		$page = $this->create_page();
		$get  = fn( string $id, array $data ) => $this->propose_from( $page, array( 'id' => $id ), $data )->get_error_data();

		$one = $get( 'one', array( 'title' => 'From one' ) );
		$two = $get( 'two', array( 'title' => 'From two' ) );
		$this->assertFalse( $one['replaced'] );
		$this->assertFalse( $two['replaced'] );
		$this->assertCount( 2, _wp_get_proposals_to_decide() );
		$unknown = $this->propose( $page, array( 'title' => 'From nobody knows' ) );
		$this->assertSame( 'proposal_exists', $this->update( $page, array( 'title' => 'Again' ) )->get_error_code(), 'It could be another app.' );

		$this->assertNotWPError( wp_publish_proposal( $two['proposal'], $this->get_version( $two['proposal'] ) ) );
		$this->assertSame( 'From two', get_post( $page )->post_title );
		foreach ( array( $one['proposal'], $unknown ) as $id ) {
			$this->assertTrue( wp_get_proposal_changes( wp_get_proposal( $id ) )['is_outdated'] );
		}
	}

	public function test_proposals_for_the_same_page_are_together_and_say_so(): void {
		$page  = $this->create_page();
		$other = $this->create_page();
		$get   = fn( int $post, string $app ) => $this->propose_from( $post, array( 'id' => $app, 'name' => $app ), array( 'title' => "From $app" ) )->get_error_data()['proposal']; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$one   = $get( $page, 'One' );
		$apart = $get( $other, 'One' );
		$two   = $get( $page, 'Two' );
		$this->assertSame( array( $two, $one, $apart ), array_column( wp_admin_app_get_changes_screen()['changes'], 'proposal' ) );

		$this->assertStringContainsString( 'by Two for the same page', _wp_describe_other_proposals( $page, $one ) );
		$this->assertSame( '', _wp_describe_other_proposals( $other, $apart ) );
		wp_publish_proposal( $one, $this->get_version( $one ) );
		$this->assertStringContainsString( 'by Two for the same page still waits', _wp_describe_other_proposals( $page, 0, true ) );
	}

	public function test_the_next_one_of_the_same_app_takes_the_place(): void {
		$page  = $this->create_page();
		$first = $this->propose_from( $page, array( 'id' => 'one' ), array( 'title' => 'First' ) )->get_error_data();
		$seen  = $this->get_version( $first['proposal'] );

		$next = $this->propose_from( $page, array( 'id' => 'one' ), array( 'content' => 'Second' ) );
		$this->assertTrue( $next->get_error_data()['replaced'] );
		$this->assertStringContainsString( 'took the place', $next->get_error_message() );
		$this->assertSame( $first['url'], $next->get_error_data()['url'], 'The person may have the link already.' );
		$proposal = wp_get_proposal( $first['proposal'] );
		$this->assertSame( array( 'post_content' ), array_keys( wp_get_proposal_changes( $proposal )['fields'] ) );
		$this->assertSame( 'Hours', $proposal->post_title );

		// The person has seen the first one, and decides nothing about the second one.
		$this->assertSame( 'proposal_outdated', wp_publish_proposal( $first['proposal'], $seen )->get_error_code() );
		$this->assertSame( 'proposal_outdated', wp_decline_proposal( $first['proposal'], $seen )->get_error_code() );
		$this->assertSame( self::BLOCKS, get_post( $page )->post_content );
		$this->assertNotNull( wp_get_proposal( $first['proposal'] ) );

		$seen = $this->get_version( $first['proposal'] );
		wp_update_post(
			array(
				'ID'           => $page,
				'post_content' => 'By hand',
			)
		);
		$this->assertTrue( wp_decline_proposal( $first['proposal'], $seen ), 'Declining does not depend on the post.' );
	}

	public function test_a_new_reason_is_another_proposal(): void {
		$page = $this->create_page();
		$get  = fn( string $reason ) => wp_run_as_ability_caller(
			array(
				'type' => 'app',
				'id'   => 'one',
			),
			static fn() => wp_create_proposal( $page, array( 'post_title' => 'New' ), 'One', $reason )
		);
		$id   = $get( 'A typo.' );
		$seen = $this->get_version( $id );
		$this->assertSame( $id, $get( 'The boss wants it.' ) );
		$this->assertNotSame( $seen, $this->get_version( $id ) );
	}

	public function test_nobody_replaces_the_proposal_of_somebody_else(): void {
		$page  = $this->create_page();
		$app   = array( 'id' => 'one' );
		$first = $this->propose_from( $page, $app, array( 'title' => 'Mine' ) )->get_error_data()['proposal'];

		// The same app for another person.
		wp_set_current_user( self::$other );
		$second = $this->propose_from( $page, $app, array( 'title' => 'Of the other' ) )->get_error_data()['proposal'];
		$this->assertNotSame( $first, $second );

		// Another app that runs an ability for it, or that it runs one for.
		wp_set_current_user( self::$editor );
		$inside = wp_run_as_ability_caller( array( 'type' => 'ai', 'id' => 'automation:12' ), fn() => $this->propose_from( $page, $app, array( 'title' => 'Inside' ) ) )->get_error_data(); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertFalse( $inside['replaced'] );
		$ai = $this->propose_from( $page, array( 'type' => 'ai' ) + $app, array( 'title' => 'AI' ) )->get_error_data();
		$this->assertFalse( $ai['replaced'] );
		$this->assertSame( 'Mine', wp_get_proposal( $first )->post_title );
	}

	public function test_an_app_with_many_names_can_not_fill_the_list(): void {
		$page = $this->create_page();
		for ( $i = 0; $i < WP_PROPOSALS_PER_PERSON; $i++ ) {
			$this->assertSame( 'proposal_saved', $this->propose_from( $page, array( 'id' => "app-$i" ), array( 'title' => "Title $i" ) )->get_error_code() );
		}
		$this->assertSame( 'too_many_proposals', $this->propose_from( $page, array( 'id' => 'more' ), array( 'title' => 'x' ) )->get_error_code() );
		$this->assertTrue( $this->propose_from( $page, array( 'id' => 'app-1' ), array( 'title' => 'y' ) )->get_error_data()['replaced'], 'Its own can still change.' );
	}

	public function test_a_second_person_sees_who_has_decided(): void {
		$page = $this->create_page();
		$one  = $this->propose( $page );
		$seen = $this->get_version( $one );
		wp_update_user(
			array(
				'ID'           => self::$other,
				'display_name' => 'Mara',
			)
		);
		wp_set_current_user( self::$other );
		$this->assertNotWPError( wp_publish_proposal( $one, $seen ) );

		wp_set_current_user( self::$editor );
		foreach ( array( wp_publish_proposal( $one, $seen ), wp_decline_proposal( $one, $seen ) ) as $error ) {
			$this->assertSame( 'proposal_not_found', $error->get_error_code() );
			$this->assertStringContainsString( 'Published by Mara', $error->get_error_message() );
		}
		$_GET['proposal'] = (string) $one;
		$this->assertStringContainsString( 'Published by Mara', wp_admin_app_get_changes_screen()['gone'] );
		$settings = wp_add_proposal_editor_setting( array(), new WP_Block_Editor_Context( array( 'post' => get_post( $page ) ) ) );
		$this->assertStringContainsString( 'Published by Mara', $settings['proposal'] );

		$row = wp_admin_app_get_changes_screen()['changes'][0];
		$this->assertFalse( $row['isWaiting'] );
		$this->assertStringContainsString( 'Published by Mara', $row['state'] );
		$this->assertSame( array(), $row['undo'], 'Only Mara can take back what Mara did.' );

		// Who can not publish the page does not get to know anything.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$this->assertStringNotContainsString( 'Mara', wp_publish_proposal( $one, $seen )->get_error_message() );
		$this->assertStringNotContainsString( 'Mara', wp_admin_app_get_changes_screen()['gone'] );
		$this->assertSame( array(), wp_admin_app_get_changes_screen()['changes'] );
	}

	public function test_two_people_click_at_the_same_moment(): void {
		$page   = $this->create_page();
		$id     = $this->propose( $page );
		$seen   = $this->get_version( $id );
		$second = null;
		$saves  = 0;
		// The second one comes while the first one is saved, with everything checked.
		add_filter(
			'wp_insert_post_empty_content',
			function ( $is_empty, $postarr ) use ( $id, $seen, $page, &$second, &$saves ) {
				if ( (int) ( $postarr['ID'] ?? 0 ) === $page ) {
					++$saves;
					$second = $second ?? wp_decline_proposal( $id, $seen );
				}
				return $is_empty;
			},
			10,
			2
		);
		$this->assertNotWPError( wp_publish_proposal( $id, $seen ) );
		$this->assertSame( 'proposal_not_found', $second->get_error_code() );
		$this->assertSame( 1, $saves );
		$this->assertSame( 'publish', wp_get_proposal_decision( get_post( $id ) )['decision'] );
	}

	public function test_a_proposal_waits_again_when_publishing_does_not_work(): void {
		$page = $this->create_page();
		$id   = $this->propose( $page );
		$stop = static fn( $is_empty, $postarr ) => 'page' === ( $postarr['post_type'] ?? '' ) ? true : $is_empty;
		add_filter( 'wp_insert_post_empty_content', $stop, 10, 2 );
		$this->assertWPError( wp_publish_proposal( $id, $this->get_version( $id ) ) );
		remove_filter( 'wp_insert_post_empty_content', $stop );
		$this->assertNull( wp_get_proposal_decision( get_post( $id ) ) );
		$this->assertNotWPError( wp_publish_proposal( $id, $this->get_version( $id ) ) );
		$this->assertSame( 'New hours', get_post( $page )->post_title );
	}

	public function test_what_was_done_can_be_undone(): void {
		$page = $this->create_page();
		$id   = $this->propose( $page );
		wp_publish_proposal( $id, $this->get_version( $id ) );
		$this->assertSame( '1', (string) get_user_option( 'has_changes' ) );

		$row = wp_admin_app_get_changes_screen()['changes'][0];
		$this->assertSame( array( "proposal-$id" ), $row['undo'] );
		$answer = wp_admin_app_undo_changes( $row['undo'] );
		$this->assertStringContainsString( 'Undone.', $answer['message'] );
		$this->assertTrue( $answer['isDone'] );
		$this->assertSame( 'Hours', get_post( $page )->post_title );

		// Undoing is a change, too.
		$rows = wp_admin_app_get_changes_screen()['changes'];
		$this->assertCount( 2, $rows );
		$undone = array_column( $rows, null, 'proposal' );
		$this->assertStringContainsString( 'Undone', $undone[ $id ]['state'] );
		$this->assertSame( array(), $undone[ $id ]['undo'] );
		wp_admin_app_undo_changes( $undone[0]['undo'] );
		$this->assertSame( 'New hours', get_post( $page )->post_title );
	}

	public function test_calls_of_an_app_that_belong_together_are_one_row(): void {
		$change = static fn( string $id, string $app, array $posts ) => wp_run_as_change(
			$id,
			static fn() => array_map(
				static fn( $post ) => wp_update_post(
					array(
						'ID'           => $post,
						'post_content' => "New by $id",
					)
				),
				$posts
			),
			$app
		);
		$pages  = array( $this->create_page(), $this->create_page(), $this->create_page(), $this->create_page() );
		$change( 'a-1', 'Bot', array( $pages[0] ) );
		$change( 'a-2', 'Bot', array( $pages[0], $pages[1] ) );
		$change( 'b-1', 'Other', array( $pages[2] ) );
		$change( 'a-3', 'Bot', $pages );

		$rows = wp_admin_app_get_changes_screen()['changes'];
		$this->assertSame( array( 'Bot', 'Other', 'Bot' ), array_column( $rows, 'from' ) );
		$this->assertSame( array( array( 'a-3' ), array( 'b-1' ), array( 'a-2', 'a-1' ) ), array_column( $rows, 'undo' ) );
		$this->assertSame( 'Hours, Hours, Hours and 1 more', $rows[0]['title'] );
		$this->assertSame( 'Hours, Hours', $rows[2]['title'], 'The first page is in both.' );
		$this->assertStringContainsString( "post=$pages[2]", $rows[1]['url'] );

		// Somebody else has none of these.
		wp_set_current_user( self::$other );
		$this->assertSame( array(), wp_admin_app_get_changes_screen()['changes'] );
		wp_admin_app_undo_changes( array( 'b-1' ) );
		$this->assertSame( 'New by a-3', get_post( $pages[2] )->post_content );
	}

	public function test_what_can_not_be_undone_does_not_look_undone(): void {
		$page     = $this->create_page();
		$add_user = static fn() => self::factory()->user->create();
		wp_run_as_change( 'a-1', static fn() => wp_update_post( array( 'ID' => $page, 'post_title' => 'New' ) ), 'Bot' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		wp_run_as_change( 'a-2', $add_user, 'Bot' );
		wp_run_as_change(
			'a-3',
			static function () use ( $page, $add_user ) {
				wp_update_post( array( 'ID' => $page, 'post_title' => 'Newer' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				$add_user();
			},
			'Bot'
		);
		$get = static fn() => array_column( wp_admin_app_get_changes_screen()['changes'], null, 'id' );

		$rows = $get();
		$this->assertSame( array( 'change:a-3', 'change:a-2' ), array_keys( $rows ) );
		$this->assertSame( array( 'a-3', 'a-1' ), $rows['change:a-3']['undo'] );
		$this->assertSame( array(), $rows['change:a-2']['undo'] );
		$notes = array( $rows['change:a-2']['state'], $rows['change:a-3']['state'] );
		$this->assertStringContainsString( 'was added', $notes[0] );
		$this->assertStringContainsString( 'was added', $notes[1] );

		wp_admin_app_undo_changes( array( 'a-3', 'a-2', 'a-1' ) );
		$rows = $get();
		$this->assertSame( 'Hours', get_post( $page )->post_title );
		$this->assertSame( $notes[0], $rows['change:a-2']['state'], 'The user is still there.' );
		$this->assertSame( "Undone · $notes[1]", $rows['change:a-3']['state'] );
		$this->assertSame( 'Undone', $rows['change:a-1']['state'] );
	}

	public function test_a_person_agrees_before_undoing_publishes_something(): void {
		$page = $this->create_page();
		wp_run_as_change(
			'hide',
			static fn() => wp_update_post(
				array(
					'ID'          => $page,
					'post_status' => 'draft',
				)
			),
			'Bot'
		);
		$answer = wp_admin_app_undo_changes( array( 'hide' ) );
		$this->assertStringContainsString( 'Hours', $answer['question'] );
		$this->assertSame( 'draft', get_post_status( $page ) );
		wp_admin_app_undo_changes( array( 'hide' ), 'yes' );
		$this->assertSame( 'draft', get_post_status( $page ) );
		wp_admin_app_undo_changes( array( 'hide' ), true );
		$this->assertSame( 'publish', get_post_status( $page ) );
	}

	public function test_a_proposal_alone_is_no_change(): void {
		$this->propose( $this->create_page() );
		$this->assertSame( array(), wp_get_changes() );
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

	/**
	 * @dataProvider data_html
	 */
	public function test_code_that_the_person_may_not_save_is_refused_and_not_removed( array $data ): void {
		add_post_type_support( 'page', 'excerpt' );
		$page = $this->create_page();
		$user = get_userdata( self::$editor );
		$user->add_cap( 'unfiltered_html', false );
		wp_set_current_user( 0 );
		wp_set_current_user( self::$editor );
		$result = $this->update( $page, $data );
		$user->remove_cap( 'unfiltered_html' );

		$this->assertWPError( $result );
		$this->assertSame( 'html_not_allowed', $result->get_error_code() );
		$this->assertSame( array(), wp_get_proposals( array( 'post_parent' => $page ) ) );
		$this->assertSame( 'Hours', get_post( $page )->post_title );
	}

	public static function data_html(): array {
		return array(
			'content' => array( array( 'content' => '<p>Hi</p><script>alert(1)</script><img src="x" onerror="alert(1)"><a href="javascript:alert(1)">x</a>' ) ),
			'a block' => array( array( 'content' => "<!-- wp:html -->\n<script>alert(1)</script><b>x</b>\n<!-- /wp:html -->" ) ),
			'title'   => array( array( 'title' => 'Hi <img src="x" onerror="alert(1)"><script>alert(1)</script>' ) ),
			'excerpt' => array( array( 'excerpt' => 'Hi <script>alert(1)</script>' ) ),
		);
	}

	/**
	 * Abilities refuse code. A plugin can propose some that it has written itself.
	 *
	 * @dataProvider data_hidden
	 */
	public function test_a_warning_names_what_the_page_does_not_show( string $content, string $what, string $code ): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}
		wp_set_current_user( $admin );
		$this->assertSame( $code, $this->update( $this->create_page(), array( 'content' => $content ) )->get_error_code() );

		$id      = wp_create_proposal( $this->create_page(), array( 'post_content' => $content ), 'Plugin' );
		$warning = wp_get_proposal_warning( wp_get_proposal( $id ) );
		$this->assertStringContainsString( $what, $warning );
		$this->assertSame( '' === $what, '' === $warning );
		$this->assertSame( $warning, array_column( wp_admin_app_get_changes_screen()['changes'], 'warning', 'proposal' )[ $id ] );
		$this->assertFalse( has_filter( 'wp_allow_unsafe_html_in_ability' ) );
	}

	public static function data_hidden(): array {
		return array(
			'a script'     => array( "<!-- wp:html -->\n<script>alert(1)</script>\n<!-- /wp:html -->", '<script>', 'unsafe_html' ),
			'another site' => array( "<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"https://tracker.example/x.png\" alt=\"\"/></figure>\n<!-- /wp:image -->", 'tracker.example', 'proposal_saved' ),
			'nothing'      => array( "<!-- wp:paragraph -->\n<p>Tom & <a href='/x?a=1&b=2'>Jerry</a></p>\n<!-- /wp:paragraph -->", '', 'proposal_saved' ),
		);
	}

	public function test_only_who_may_save_code_can_publish_it(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		grant_super_admin( $admin );
		$page = $this->create_page();
		wp_set_current_user( $admin );
		$id = wp_create_proposal( $page, array( 'post_content' => self::BLOCKS . "<!-- wp:html -->\n<script>x()</script>\n<!-- /wp:html -->" ), 'Plugin' );

		$user = get_userdata( self::$editor );
		$user->add_cap( 'unfiltered_html', false );
		wp_set_current_user( self::$editor );
		$this->assertStringContainsString( '<script>', wp_get_proposal_obstacle( wp_get_proposal( $id ) ) );
		$this->assertStringContainsString( '<script>', array_column( wp_admin_app_get_changes_screen()['changes'], 'obstacle', 'proposal' )[ $id ] );
		$this->assertSame( 'proposal_needs_rights', wp_publish_proposal( $id, $this->get_version( $id ) )->get_error_code() );
		$this->assertSame( self::BLOCKS, get_post( $page )->post_content );
		$this->assertNull( wp_get_proposal_decision( get_post( $id ) ), 'It still waits.' );
		$other = $this->propose( $this->create_page(), array( 'content' => 'Tom & Jerry, 5 < 6' ) );
		$this->assertSame( '', wp_get_proposal_obstacle( wp_get_proposal( $other ) ) );

		wp_set_current_user( $admin );
		$this->assertSame( '', wp_get_proposal_obstacle( wp_get_proposal( $id ) ) );
		$this->assertNotWPError( wp_publish_proposal( $id, $this->get_version( $id ) ) );
		$this->assertStringContainsString( '<script>x()</script>', get_post( $page )->post_content );
		$user->remove_cap( 'unfiltered_html' );
	}

	/**
	 * An administrator has put a script into the page. An editor may not save one, but changes another block.
	 */
	public function test_code_of_the_page_stays_and_blocks_nobody(): void {
		$filters = array_keys( $GLOBALS['wp_filter']['wp_insert_post_data']->callbacks[ PHP_INT_MIN ] );
		$admin   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		grant_super_admin( $admin );
		wp_set_current_user( $admin );
		$code = "<!-- wp:group -->\n<div class=\"wp-block-group\"><!-- wp:html -->\n<script>a( \"1\\n\" )</script>\n<!-- /wp:html --></div>\n<!-- /wp:group -->";
		$page = $this->create_page();
		wp_update_post( wp_slash( array( 'ID' => $page, 'post_content' => self::BLOCKS . $code ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing

		$user = get_userdata( self::$editor );
		$user->add_cap( 'unfiltered_html', false );
		wp_set_current_user( self::$editor );
		$new = "<!-- wp:paragraph -->\n<p>New & short</p>\n<!-- /wp:paragraph -->" . $code;

		// Of an app, and of a plugin.
		$by_app    = $this->propose_from( $page, array( 'id' => 'one' ), array( 'content' => $new ) )->get_error_data()['proposal'];
		$by_plugin = wp_create_proposal( $page, array( 'post_content' => $new ), 'Plugin' );
		foreach ( array( $by_app, $by_plugin ) as $id ) {
			$this->assertIsInt( $id );
			$this->assertStringContainsString( $code, get_post( $id )->post_content );
			$this->assertSame( '', wp_get_proposal_obstacle( wp_get_proposal( $id ) ) );
		}
		$this->assertNotWPError( wp_publish_proposal( $by_app, $this->get_version( $by_app ) ) );
		$this->assertStringContainsString( $code, get_post( $page )->post_content );
		$this->assertStringContainsString( 'New &', get_post( $page )->post_content );
		$this->assertStringContainsString( $code, array_first( wp_get_post_revisions( $page ) )->post_content );

		// Another field does not remove it either.
		wp_decline_proposal( $by_plugin );
		$title = wp_create_proposal( $page, array( 'post_title' => 'New title' ), 'Plugin' );
		$this->assertNotWPError( wp_publish_proposal( $title, $this->get_version( $title ) ) );
		$this->assertStringContainsString( $code, get_post( $page )->post_content );
		$this->assertSame( $filters, array_keys( $GLOBALS['wp_filter']['wp_insert_post_data']->callbacks[ PHP_INT_MIN ] ), 'Nothing stays for the next save.' );
		$user->remove_cap( 'unfiltered_html' );
	}

	/**
	 * @dataProvider data_new_code
	 */
	public function test_finds_code_that_is_new( bool $is_new, string $text, string $current ): void {
		$this->assertSame( $is_new, array() !== _wp_find_new_code( 'post_content', $text, $current ) );
	}

	public static function data_new_code(): array {
		$html  = static fn( string $html ): string => "<!-- wp:html -->\n$html\n<!-- /wp:html -->";
		$group = static fn( string $html, string $attributes = '' ): string => "<!-- wp:group $attributes-->\n<div class=\"wp-block-group\">$html</div>\n<!-- /wp:group -->";
		$text  = "<!-- wp:paragraph -->\n<p>Hi</p>\n<!-- /wp:paragraph -->";
		$code  = $html( '<script>a()</script>' );
		return array(
			'none'                        => array( false, $text . $text, $text ),
			'the same'                    => array( false, $text . $code, $code ),
			'the same, at another place'  => array( false, $code . $text, $text . $code ),
			'in a container that changes' => array( false, $group( $text . $code ), $group( $code ) ),
			'one of two is gone'          => array( false, $code . $text, $code . $code ),
			'a script'                    => array( true, $code, $text ),
			'another script'              => array( true, $html( '<script>b()</script>' ), $code ),
			'the same twice'              => array( true, $code . $code, $code ),
			'out of its container'        => array( true, $code, $group( $code ) ),
			'other attributes around it'  => array( true, $group( $code ), $group( $code, '{"metadata":{"blockVisibility":false}} ' ) ),
			'a type that nobody runs'     => array( true, $html( '<script>a()</script>' ), $html( '<script type="text/plain">a()</script>' ) ),
			'what was a text until now'   => array( true, $html( '<b>x</b>' ) . $code . $html( '</textarea>' ), $html( '<textarea>' ) . $code . $html( '</textarea>' ) ),
			'another address of a frame'  => array( true, $html( '<iframe src="https://b.example"></iframe>' ), $html( '<iframe src="https://a.example"></iframe>' ) ),
			'next to it, a new paragraph' => array( false, $group( $code . $text . $text ), $group( $code . $text ) ),
			'a block in a script'         => array( true, $html( '<script><!-- wp:foo -->b();<!-- /wp:foo -->a()</script>' ), $code ),
			'a block in an event'         => array( true, $group( '<b onclick="<!-- wp:foo -->b();<!-- /wp:foo -->a()">x</b>' ), $group( '<b onclick="a()">x</b>' ) ),
			'a block in a tag'            => array( true, $group( '<iframe <!-- wp:foo --> srcdoc="b" <!-- /wp:foo -->src="https://a.example"></iframe>' ), $group( '<iframe src="https://a.example"></iframe>' ) ),
			'a value over two blocks'     => array( true, $code . $html( '<a title="' ) . $html( '" onmouseover=b() y="">x</a>' ), $code ),
			'code in an attribute'        => array( true, $code . '<!-- wp:search {"label":"<img src=x onerror=b()>"} /-->', $code ),
			'two that change places'      => array( true, $html( '<script>b()</script>' ) . $html( '<p onclick="a()">1</p>' ), $code . $html( '<p onclick="b()">1</p>' ) ),
			'an icon before it is gone'   => array( false, $code, $html( '<svg><path d="M0 0"></path></svg>' ) . $code ),
			'out of a template'           => array( true, $code, $html( '<template>' ) . $code . $html( '</template>' ) ),
			'before a template'           => array( true, $code . $html( '<template>' ) . $html( '</template>' ), $html( '<template>' ) . $code . $html( '</template>' ) ),
			'after a template'            => array( true, $html( '<template>' ) . $html( '</template>' ) . $code, $html( '<template>' ) . $code . $html( '</template>' ) ),
			'at another place around it'  => array( true, $group( "<template></template><p>$code</p>" ), $group( "<template>$code</template><p></p>" ) ),
			'a template that goes on'     => array( true, $code, $html( '<noscript><template></noscript>' ) . $code ),
			'out of a comment'            => array( true, $code, $html( '<!-- ' ) . $code . $html( ' -->' ) ),
			'a text before a template'    => array( false, $text . $text . $html( '<template>' ) . $code . $html( '</template>' ), $text . $html( '<template>' ) . $code . $html( '</template>' ) ),
			'a paragraph ends math'       => array( true, $html( '<math>' ) . $text . $code, $html( '<math>' ) . $code . $text ),
			'math closes itself'          => array( true, $html( '<math/>' ) . $code, $html( '<math>' ) . $code ),
			'a text area ends a select'   => array( true, $html( '<select>' ) . $html( '<textarea></textarea>' ) . $code, $html( '<select>' ) . $code ),
			'two templates, swapped'      => array( true, $html( '<template shadowrootmode="open">' ) . $code . $html( '</template><template></template>' ), $html( '<template>' ) . $code . $html( '</template><template shadowrootmode="open"></template>' ) ),
			'a field set is not disabled' => array( true, $html( '<fieldset>' ) . $code . $html( '</fieldset>' ), $html( '<fieldset disabled>' ) . $code . $html( '</fieldset>' ) ),
			'a field set in a cell'       => array( true, $code, $html( '<fieldset disabled><table><tr><td></fieldset>' ) . $code ),
			'a template in a title'       => array( true, $code, $html( '<svg><title><template></title></svg>' ) . $code ),
			'after plain text'            => array( true, $code, $html( '<plaintext></plaintext>' ) . $code ),
			'a noscript in a container'   => array( true, $html( '<div></div>' ) . $code, $html( '<div><noscript></div>' ) . $code ),
			'after a closed noscript'     => array( false, $text . $text . $html( '<noscript><b>x</b></noscript>' ) . $code, $text . $html( '<noscript><b>x</b></noscript>' ) . $code ),
			'a block from PHP ends math'  => array( true, $html( '<math>' ) . '<!-- wp:site-title /-->' . $code, $html( '<math>' ) . $code . '<!-- wp:site-title /-->' ),
			'a block from PHP before it'  => array( false, '<!-- wp:site-title /-->' . $code, $code . '<!-- wp:site-title /-->' ),
			'without blocks'              => array( true, '<p>Hi</p><b onclick="b()">x</b>', '<p>Hi</p><b onclick="a()">x</b>' ),
		);
	}

	/**
	 * Somebody can edit published pages, but not publish them.
	 */
	public function test_only_who_can_publish_reads_a_proposal(): void {
		require_once ABSPATH . 'wp-admin/includes/revision.php';
		$page = $this->create_page();
		$id   = $this->propose( $page, array( 'title' => 'Closed for good' ) );
		$read = static fn() => wp_json_encode(
			array(
				rest_do_request( new WP_REST_Request( 'GET', "/wp/v2/pages/$page/revisions/$id" ) )->get_data(),
				wp_get_revision_ui_diff( get_post( $page ), 0, $id ),
				current_user_can( 'read_post', $id ) || current_user_can( 'edit_post', $id ) ? get_post( $id )->post_title : '',
			)
		);
		$this->assertSame( 3, substr_count( wp_strip_all_tags( $read() ), 'Closed for good' ) );

		$user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		array_map( array( $user, 'add_cap' ), array( 'edit_pages', 'edit_others_pages', 'edit_published_pages' ) );
		foreach ( array( 'waits', 'is declined' ) as $when ) {
			wp_set_current_user( $user->ID );
			$this->assertTrue( current_user_can( 'edit_post', $page ) );
			$this->assertStringNotContainsString( 'Closed', $read(), $when );
			wp_set_current_user( self::$editor );
			wp_decline_proposal( $id );
		}
	}

	public function test_a_decision_stays_when_the_app_replaces_the_proposal_at_the_same_moment(): void {
		$page  = $this->create_page();
		$send  = fn( string $title ): int => $this->propose_from( $page, array( 'id' => 'one' ), array( 'title' => $title ) )->get_error_data()['proposal'];
		$first = $send( 'First' );
		$close = static function ( $data ) use ( $first ) {
			if ( 'Second' === $data['post_title'] ) {
				_wp_close_proposal( get_post( $first ), 'decline' );
			}
			return $data;
		};
		add_filter( 'wp_insert_post_data', $close );
		$second = $send( 'Second' );
		$this->assertNotSame( $first, $second );
		$this->assertSame( array( 'trash', 'First' ), array( get_post( $first )->post_status, get_post( $first )->post_title ) );
		$this->assertSame( 'decline', wp_get_proposal_decision( get_post( $first ) )['decision'] );
		$this->assertSame( 'Second', wp_get_proposal( $second )->post_title );

		// Without a decision, it takes the place, and nothing else is left.
		$this->assertSame( $second, $send( 'Third' ) );
		$this->assertSame( array( $second ), array_column( wp_get_proposals(), 'ID' ) );
		$this->assertSame( 'Third', wp_get_proposal( $second )->post_title );
	}

	public function test_many_proposals_for_others_do_not_hide_one(): void {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$own    = self::factory()->post->create( array( 'post_author' => $author ) );
		$other  = $this->create_page();
		$row    = array( 'post_type' => 'revision', 'post_status' => 'pending', 'post_title' => 'x' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$id     = wp_insert_post( array( 'post_parent' => $own ) + $row );
		foreach ( range( 1, 101 ) as $i ) {
			wp_insert_post( array( 'post_parent' => $other ) + $row );
		}
		wp_set_current_user( $author );
		$this->assertSame( array( $id => $own ), _wp_get_proposal_ids_to_decide() );
		wp_set_current_user( self::$editor );
		$_GET['proposal'] = (string) $id;
		$screen           = wp_admin_app_get_changes_screen();
		$this->assertSame( 102, $screen['total'] );
		$this->assertContains( $id, array_column( $screen['changes'], 'proposal' ), 'The one in the address is always there.' );
	}

	public function test_a_post_in_the_trash_has_to_come_back_first(): void {
		$page = $this->create_page();
		$id   = $this->propose( $page, array( 'title' => 'New' ) );
		wp_trash_post( $page );
		$_GET['proposal'] = (string) $id;
		$screen           = wp_admin_app_get_changes_screen();
		$this->assertSame( array( 0, null ), array( $screen['total'], $screen['open'] ) );
		$this->assertStringContainsString( 'in the trash', $screen['gone'] );
		$this->assertSame( 'proposal_in_trash', wp_publish_proposal( $id, $this->get_version( $id ) )->get_error_code() );
		wp_untrash_post( $page );
		$this->assertSame( 1, wp_admin_app_get_changes_screen()['total'] );
	}

	public function test_a_reason_has_no_characters_that_nobody_sees(): void {
		$this->assertSame( 'Typo. fixed', _wp_get_reason_of_app( "Typo.\u{202E}\u{200B}\nfixed" ) );
	}

	/**
	 * @dataProvider data_links
	 */
	public function test_a_warning_names_new_sites_in_links( string $link, bool $is_named ): void {
		$page = $this->create_page();
		wp_update_post( array( 'ID' => $page, 'post_content' => '<!-- wp:paragraph --><p><a href="https://bank.example/login">Log in</a></p><!-- /wp:paragraph -->' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$id = wp_create_proposal( $page, array( 'post_content' => $link ), 'Plugin' );
		$this->assertSame( $is_named, str_contains( wp_get_proposal_warning( wp_get_proposal( $id ) ), 'other.example' ) );
	}

	public static function data_links(): array {
		return array(
			'behind the same text' => array( '<!-- wp:paragraph --><p><a href="https://other.example/login">Log in</a></p><!-- /wp:paragraph -->', true ),
			'without a protocol'   => array( '<p><a href="//other.example/login">Log in</a></p>', true ),
			'with entities'        => array( '<p><a href="https&#58;&#47;&#47;other.example/login">Log in</a></p>', true ),
			'in an attribute'      => array( '<!-- wp:navigation-link {"label":"Log in","url":"https:\\/\\/other.example"} /-->', true ),
			'the same site'        => array( '<p><a href="https://bank.example/new">Log in</a></p>', false ),
		);
	}

	public function test_a_refusal_of_the_access_token_counts(): void {
		$page = $this->create_page();
		add_filter( 'wp_insert_post_empty_content', static fn() => new WP_Error( 'insufficient_scope', 'No.' ), PHP_INT_MAX );
		$result = $this->update( $page, array( 'title' => 'New hours' ) );
		$this->assertSame( 'insufficient_scope', $result->get_error_code() );
		$this->assertSame( array(), wp_get_proposals() );
	}

	/**
	 * @dataProvider data_not_public
	 */
	public function test_only_people_who_can_edit_it_see_a_proposal( array $post ): void {
		$page = $this->create_page();
		$id   = $this->propose( $page );
		// It was public when the proposal was made.
		wp_update_post( array( 'ID' => $page ) + $post );
		$path = "/wp/v2/pages/$page/revisions/$id";
		$get  = static function () use ( $path ) {
			$request = new WP_REST_Request( 'GET', $path );
			$request->set_param( 'context', 'edit' );
			return rest_do_request( $request )->get_status();
		};
		foreach ( array( 'author', 'contributor', 'subscriber' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$this->assertSame( 403, $get(), $role );
			$this->assertSame( array(), _wp_get_proposals_to_decide(), $role );
			$this->assertSame( array(), wp_admin_app_get_changes_screen()['changes'], $role );
		}
		wp_set_current_user( 0 );
		$this->assertSame( 401, $get() );
		foreach ( array( "?p=$id", "?page_id=$id", "?p=$id&post_type=revision", "?p=$id&post_type=any&post_status=pending" ) as $url ) {
			$this->go_to( home_url( $url ) );
			$this->assertStringNotContainsString( 'New hours', wp_json_encode( $GLOBALS['wp_query']->posts ), $url );
		}
		wp_set_current_user( self::$other );
		$this->assertSame( 200, $get() );
		$this->assertSame( 'trash' !== ( $post['post_status'] ?? '' ), isset( _wp_get_proposals_to_decide()[ $id ] ), 'It waits until the page is back.' );
	}

	public static function data_not_public(): array {
		return array(
			'private'    => array( array( 'post_status' => 'private' ) ),
			'a password' => array( array( 'post_password' => 'secret' ) ),
			'trash'      => array( array( 'post_status' => 'trash' ) ),
		);
	}

	public function test_the_reason_is_plain_text_and_short(): void {
		$page   = $this->create_page();
		$result = $this->run_ability(
			'core/content-update',
			array(
				'where'  => array(
					'type' => 'page',
					'id'   => $page,
				),
				'data'   => array( 'title' => 'New hours' ),
				'reason' => "New hours <b>from</b>\n the email<script>alert(1)</script>",
			)
		);
		$id     = $result->get_error_data()['proposal'];
		$this->assertSame( 'New hours from the email', wp_get_proposal_changes( wp_get_proposal( $id ) )['reason'] );
		$this->assertStringContainsString( '“New hours from the email”', wp_admin_app_get_changes_screen()['changes'][0]['reason'] );
		$this->assertSame( 201, mb_strlen( _wp_get_reason_of_app( str_repeat( 'é', 300 ) ) ) );

		// A question has it too.
		wp_update_ability_access_settings( 'everyone', '', array( 'groups' => array( 'content' => 'ask' ) ) );
		$result = $this->run_ability(
			'core/content-update',
			array(
				'where'  => array(
					'type' => 'page',
					'id'   => $page,
				),
				'data'   => array( 'title' => 'Again' ),
				'reason' => 'Because.',
			)
		);
		$this->assertStringContainsString( '“Bot” says why: “Because.”', $result->get_error_data()['question']['note'] );
	}

	public function test_the_newer_changes_are_the_newest_revision(): void {
		$page = $this->create_page();
		$id   = $this->propose( $page );
		$get  = static function () use ( $page, $id ) {
			$_GET['proposal'] = (string) $id;
			return wp_add_proposal_editor_setting( array(), new WP_Block_Editor_Context( array( 'post' => get_post( $page ) ) ) )['proposal']['newerUrl'];
		};
		$this->assertSame( '', $get() );
		wp_update_post(
			array(
				'ID'         => $page,
				'post_title' => 'By hand',
			)
		);
		$this->assertStringContainsString( 'revision=' . array_key_first( wp_get_post_revisions( $page ) ), $get() );
		add_filter( 'wp_revisions_to_keep', '__return_zero' );
		$this->assertSame( '', $get() );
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
		$this->assertIsString( $get( $this->create_page() )['proposal'], 'It is for another page.' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertIsString( $get( $page )['proposal'] );
	}

	public function test_the_person_who_has_just_closed_the_editor_can_undo(): void {
		$page = $this->create_page();
		$lock = static fn( int $user, int $seconds_left ) => update_post_meta( $page, '_edit_lock', ( time() - 150 + $seconds_left ) . ":$user" );
		$get  = static fn() => WP_Abilities_Content_Blocks::get_editor( get_post( $page ) );
		wp_set_current_user( self::$editor );
		$lock( self::$editor, 5 );
		$this->assertNull( $get() );
		$lock( self::$editor, 100 );
		$this->assertNotNull( $get(), 'It is still open.' );
		$lock( self::$other, 5 );
		$this->assertNotNull( $get(), 'It can be a reload.' );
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
