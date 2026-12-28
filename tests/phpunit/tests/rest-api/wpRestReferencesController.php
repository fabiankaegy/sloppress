<?php

declare( strict_types=1 );

require_once ABSPATH . 'wp-admin/includes/admin.php';

/**
 * Tests for the things in the text of a model: who sees what, and who can do something with it.
 *
 * @covers WP_REST_References_Controller
 * @covers ::wp_resolve_references
 * @covers ::wp_act_on_reference
 *
 * @group restapi
 * @group ai-client
 */
class Tests_REST_wpRestReferencesController extends WP_UnitTestCase {

	private static $editor;
	private static $author;
	private static $page;

	private $conversation;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		self::$editor = $factory->user->create( array( 'role' => 'editor' ) );
		self::$author = $factory->user->create( array( 'role' => 'author' ) );
		self::$page   = $factory->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Prices &amp; <em>hours</em>',
				'post_content' => 'The calendar costs €28.',
			)
		);
	}

	public function set_up(): void {
		parent::set_up();
		wp_register_run_type(
			'test/talk',
			array(
				'is_conversation'     => true,
				'permission_callback' => '__return_true',
				'callback'            => '__return_empty_array',
			)
		);
		wp_set_current_user( self::$editor );
	}

	public function tear_down(): void {
		wp_unregister_run_type( 'test/talk' );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ], $GLOBALS['wp_rest_application_password_uuid'] );
		parent::tear_down();
	}

	/** Starts a conversation of the current user that has seen these things. */
	private function see( array $seen ): void {
		$token                       = WP_Session_Tokens::get_instance( get_current_user_id() )->create( time() + HOUR_IN_SECONDS );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( get_current_user_id(), time() + HOUR_IN_SECONDS, 'logged_in', $token );
		$said                        = wp_say_in_conversation( 'Look', array( 'type' => 'test/talk' ) );
		$this->assertNotWPError( $said );
		$this->conversation = $said['run']->conversation;
		WP_Run_Store::append( $said['run']->id, 'did', array( 'seen' => $seen ) );
	}

	private function propose( string $text = 'The calendar costs €32.', int $page = 0 ): int {
		return wp_create_proposal( $page ? $page : self::$page, array( 'post_content' => $text ), 'Assistant' );
	}

	private function resolve( string $reference ): array {
		$request = new WP_REST_Request( 'POST', '/wp/v2/references' );
		$request->set_body_params(
			array(
				'conversation' => $this->conversation,
				'references'   => array( $reference ),
			)
		);
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		return ( (array) $response->get_data() )[ $reference ];
	}

	private function act( string $reference, string $action, array $more = array() ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/wp/v2/references/act' );
		$request->set_body_params(
			$more + array(
				'conversation' => $this->conversation,
				'reference'    => $reference,
				'action'       => $action,
			)
		);
		return rest_do_request( $request );
	}

	public function test_a_page(): void {
		$this->see( array( 'page:' . self::$page ) );
		$page = $this->resolve( 'page:' . self::$page );
		$this->assertSame( 'ready', $page['state'] );
		$this->assertSame( 'Prices & hours', $page['data']['title'] );
		$this->assertSame( '', $page['data']['status'] );
		$this->assertSame( get_permalink( self::$page ), $page['data']['viewUrl'] );
		$this->assertStringContainsString( 'action=edit', $page['data']['editUrl'] );
	}

	public function test_what_the_conversation_has_not_seen_does_not_exist(): void {
		$proposal = $this->propose();
		$this->see( array() );
		$gone = array( 'state' => 'gone' );
		$this->assertSame( $gone, $this->resolve( 'page:' . self::$page ) );
		$this->assertSame( $gone, $this->resolve( "change:$proposal" ) );
		$this->assertSame( $gone, $this->resolve( 'page:99999999' ) );
		$this->assertSame( 404, $this->act( "change:$proposal", 'publish' )->get_status() );
		$this->assertNotNull( wp_get_proposal( $proposal ) );
	}

	public function test_a_proposal_is_not_a_page(): void {
		$proposal = $this->propose();
		$this->see( array( "revision:$proposal", "change:$proposal", 'page:' . self::$page ) );
		$this->assertSame( array( 'state' => 'gone' ), $this->resolve( "page:$proposal" ) );
		$this->assertSame( array( 'state' => 'gone' ), $this->resolve( 'change:' . self::$page ) );
	}

	public function test_the_conversation_of_somebody_else(): void {
		$this->see( array( 'page:' . self::$page ) );
		wp_set_current_user( self::$author );
		$this->assertSame( array( 'state' => 'gone' ), $this->resolve( 'page:' . self::$page ) );
	}

	public function test_the_rights_are_the_ones_of_now(): void {
		$proposal = $this->propose();
		$draft    = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_author' => self::$author,
			)
		);
		$this->see( array( "post:$draft", "change:$proposal", 'page:' . self::$page ) );
		$this->assertSame( 'ready', $this->resolve( "page:$draft" )['state'] );

		wp_get_current_user()->set_role( 'author' );
		$this->assertSame( array( 'state' => 'hidden' ), $this->resolve( "page:$draft" ) );
		$this->assertSame( array( 'state' => 'hidden' ), $this->resolve( "change:$proposal" ) );
		$this->assertSame( 403, $this->act( "change:$proposal", 'publish', array( 'version' => 'x' ) )->get_status() );
		// Everybody can see this one, but not edit it.
		$this->assertSame( '', $this->resolve( 'page:' . self::$page )['data']['editUrl'] );
		wp_get_current_user()->set_role( 'editor' );
	}

	/** `read_post` is true for everybody then, although the item is not on the site. */
	public function test_an_item_of_a_type_that_is_not_on_the_site(): void {
		register_post_type(
			'ref_order',
			array(
				'show_ui'         => true,
				'capability_type' => 'page',
				'map_meta_cap'    => true,
			)
		);
		$order = self::factory()->post->create( array( 'post_type' => 'ref_order' ) );
		$this->see( array( "ref_order:$order" ) );
		$this->assertSame( '', $this->resolve( "page:$order" )['data']['viewUrl'] );
		wp_get_current_user()->set_role( 'author' );
		$this->assertSame( array( 'state' => 'hidden' ), $this->resolve( "page:$order" ) );
		wp_get_current_user()->set_role( 'editor' );
	}

	public function test_a_page_in_the_trash(): void {
		$page = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Directions',
			)
		);
		$this->see( array( "page:$page" ) );
		wp_trash_post( $page );
		$answer = $this->resolve( "page:$page" );
		$this->assertSame( 'trash', $answer['state'] );
		$this->assertSame( array( 'title', 'since' ), array_keys( $answer['data'] ) );
		wp_get_current_user()->set_role( 'author' );
		$this->assertSame( array( 'state' => 'hidden' ), $this->resolve( "page:$page" ) );
		wp_get_current_user()->set_role( 'editor' );
	}

	public function test_an_unknown_kind(): void {
		$this->see( array() );
		$this->assertSame( array( 'state' => 'unknown' ), $this->resolve( 'shop/order:12' ) );
	}

	public function test_publish_and_undo(): void {
		$proposal = $this->propose();
		$this->see( array( "change:$proposal" ) );
		$change = $this->resolve( "change:$proposal" );
		$this->assertSame( 'waiting', $change['data']['status'] );
		$this->assertSame( 'Prices & hours', $change['data']['title'] );
		$this->assertStringContainsString( '<ins>32', $change['data']['fields'][0]['diff'] );

		$this->assertSame( 409, $this->act( "change:$proposal", 'publish', array( 'version' => 'old' ) )->get_status() );
		$this->assertSame( 'The calendar costs €28.', get_post( self::$page )->post_content );

		$done = $this->act( "change:$proposal", 'publish', array( 'version' => $change['data']['version'] ) );
		$this->assertSame( 200, $done->get_status() );
		$this->assertSame( 'The calendar costs €32.', get_post( self::$page )->post_content );
		$data = $done->get_data()['reference']['data'];
		$this->assertSame( 'published', $data['status'] );
		$this->assertTrue( $data['canUndo'] );
		$this->assertStringContainsString( '<ins>32', $data['fields'][0]['diff'], 'What changed is still there after it is published.' );

		$undone = $this->act( "change:$proposal", 'undo' )->get_data();
		$this->assertSame( 'undone', $undone['reference']['data']['status'] );
		$this->assertFalse( $undone['reference']['data']['canUndo'] );
		$this->assertSame( 'The calendar costs €28.', get_post( self::$page )->post_content );
	}

	public function test_decline(): void {
		$proposal = $this->propose();
		$this->see( array( "change:$proposal" ) );
		$data = $this->act( "change:$proposal", 'decline' )->get_data()['reference']['data'];
		$this->assertSame( 'declined', $data['status'] );
		$this->assertFalse( $data['canUndo'] );
		$this->assertSame( 'The calendar costs €28.', get_post( self::$page )->post_content );
	}

	public function test_somebody_else_has_it_open(): void {
		$proposal = $this->propose();
		$this->see( array( "change:$proposal" ) );
		update_post_meta( self::$page, '_edit_lock', time() . ':' . self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$version = $this->resolve( "change:$proposal" )['data']['version'];
		$this->assertSame( 409, $this->act( "change:$proposal", 'publish', array( 'version' => $version ) )->get_status() );
		$this->assertSame( 'The calendar costs €28.', get_post( self::$page )->post_content );
	}

	public function test_an_app_or_a_model_can_do_nothing(): void {
		$proposal = $this->propose();
		$this->see( array( "change:$proposal" ) );
		$version = $this->resolve( "change:$proposal" )['data']['version'];
		$this->assertSame( 403, wp_run_as_ability_caller( array( 'type' => 'ai' ), fn() => $this->act( "change:$proposal", 'publish', array( 'version' => $version ) ) )->get_status() );
		$result = wp_run_as_ability_caller( array( 'type' => 'ai' ), fn() => wp_act_on_reference( "change:$proposal", $this->conversation, 'publish', $version ) );
		$this->assertWPError( $result );
		$this->assertNotNull( wp_get_proposal( $proposal ) );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->act( "change:$proposal", 'publish' )->get_status() );
	}

	/** What is in a proposal is text, also when it looks like HTML. */
	public function test_markup_in_a_proposal_is_text(): void {
		$proposal = $this->propose( 'The calendar costs <b onclick="x()">€32</b>.' );
		$this->see( array( "change:$proposal" ) );
		$diff = $this->resolve( "change:$proposal" )['data']['fields'][0]['diff'];
		$this->assertStringNotContainsString( '<b', $diff );
		$this->assertStringContainsString( '&lt;b', $diff );
	}
}
