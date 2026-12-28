<?php

declare( strict_types=1 );

require_once ABSPATH . 'wp-admin/includes/admin.php';

/**
 * Tests for the things in the text of a model: who sees what, and who can do something with it.
 *
 * @covers WP_REST_References_Controller
 * @covers ::wp_resolve_references
 * @covers ::wp_act_on_reference
 * @covers ::_wp_get_simple_edits
 * @covers ::_wp_is_simple_text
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

	/** Returns what can go into the editor from a proposal. */
	/** Only an image of this site shows, and the one without a text comes first. */
	public function test_the_image_of_a_page(): void {
		$uploads = wp_get_upload_dir()['baseurl'];
		$html    = static fn( string $src, string $alt ): string => "<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"{$src}\" alt=\"{$alt}\"/></figure>\n<!-- /wp:image -->\n\n";
		$save    = function ( string $content ): string {
			wp_update_post(
				array(
					'ID'           => self::$page,
					'post_content' => wp_slash( $content ),
				)
			);
			return $this->resolve( 'page:' . self::$page )['data']['image'];
		};
		$this->see( array( 'page:' . self::$page ) );
		$this->assertSame( '', $save( '<p>No image</p>' ) );
		$this->assertSame( '', $save( $html( 'https://evil.example/a.jpg?secret', '' ) ) );
		$this->assertSame( '', $save( $html( "$uploads.evil.example/a.jpg", '' ) ) );
		$this->assertSame( "$uploads/a.jpg", $save( $html( "$uploads/a.jpg", 'A boat' ) ) );
		$this->assertSame( "$uploads/b.jpg", $save( $html( "$uploads/a.jpg", 'A boat' ) . $html( "$uploads/b.jpg", '' ) ) );
	}

	/** The images are all of the change, or there is none. */
	public function test_the_texts_of_images(): void {
		$url = wp_get_upload_dir()['baseurl'] . '/a.jpg';
		$old = "<p>One</p><img class=\"x\" src=\"{$url}\" alt=\"\"/><img src=\"https://other.example/b.jpg\" alt=\"Old\"/>";
		$get = static fn( string $to ): array => _wp_get_changed_image_texts( $old, $to );
		$new = str_replace( 'alt=""', 'alt="A boat"', $old );
		$this->assertSame(
			array(
				array(
					'url' => $url,
					'old' => '',
					'new' => 'A boat',
				),
			),
			$get( $new )
		);
		$this->assertSame( '', $get( str_replace( 'Old', 'New', $old ) )[0]['url'], 'Nothing loads from another server.' );
		foreach ( array(
			'a word'           => str_replace( 'One', 'Two', $new ),
			'the address'      => str_replace( 'a.jpg', 'c.jpg', $new ),
			'an attribute'     => str_replace( 'class="x"', 'class="y"', $new ),
			'a handler'        => str_replace( 'alt="A boat"', 'alt="A boat" onerror="x"', $new ),
			'another image'    => $new . '<img src="c.jpg" alt=""/>',
			'one less'         => preg_replace( '/<img src="https[^>]+>/', '', $new ),
			'no text at all'   => str_replace( ' alt=""', '', $old ),
			'an unseen letter' => str_replace( 'A boat', "A\u{200B} boat", $new ),
			'the same'         => $old,
		) as $what => $to ) {
			$this->assertSame( array(), $get( $to ), $what );
		}
	}

	private function get_edits( string $before, string $after, array $more = array() ): array {
		$page     = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $before,
			)
		);
		$proposal = wp_create_proposal( $page, $more + array( 'post_content' => $after ), 'Assistant' );
		$this->assertNotWPError( $proposal );
		return _wp_get_simple_edits( get_post( $proposal ), wp_get_proposal_changes( get_post( $proposal ) ) );
	}

	private static function p( string $text, string $attributes = '' ): string {
		return "<!-- wp:paragraph$attributes -->\n<p>$text</p>\n<!-- /wp:paragraph -->";
	}

	public function test_a_simple_text_can_go_into_the_editor(): void {
		$this->assertSame(
			array(
				array(
					'block'     => 'core/paragraph',
					'attribute' => 'content',
					'old'       => 'It costs €28.',
					'new'       => 'It costs <strong>€32</strong>.',
				),
			),
			$this->get_edits( self::p( 'First.' ) . "\n\n" . self::p( 'It costs €28.' ), self::p( 'First.' ) . "\n\n" . self::p( 'It costs <strong>€32</strong>.' ) )
		);
	}

	public function test_several_texts_also_inside_of_other_blocks(): void {
		$group = static fn( string $one, string $two ): string => "<!-- wp:group {\"layout\":{\"type\":\"constrained\"}} -->\n<div class=\"wp-block-group\">" . self::p( $one ) . "\n\n" . self::p( $two ) . "</div>\n<!-- /wp:group -->";
		$this->assertCount( 2, $this->get_edits( $group( 'Now €28.', 'Only €28.' ), $group( 'Now €32.', 'Only €32.' ) ) );
	}

	/**
	 * @dataProvider data_not_simple
	 */
	public function test_everything_else_needs_a_look( string $before, string $after, array $more = array() ): void {
		// Some of this would be removed for an editor.
		add_filter( 'user_has_cap', static fn( $caps ) => array( 'unfiltered_html' => true ) + $caps );
		add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'unfiltered_html' ) : $caps, 10, 2 );
		kses_remove_filters();
		$this->assertSame( array(), $this->get_edits( $before, $after, $more ) );
	}

	public function data_not_simple(): array {
		$link = static fn( string $url, string $text ): string => "<a href=\"$url\">$text</a>";
		$a    = self::p( 'Old.' );
		return array(
			'a new link'                          => array( $a, self::p( 'Old. ' . $link( 'https://evil.example', 'Pay' ) ) ),
			'the address of another link'         => array( self::p( $link( '/pay', 'Pay' ) . ' or ' . $link( '/no', 'Cancel' ) ), self::p( $link( '/pay', 'Pay' ) . ' or ' . $link( '/pay', 'Cancel' ) ) ),
			'a link twice'                        => array( self::p( $link( '/pay', 'Pay' ) ), self::p( $link( '/pay', 'Pay' ) . ' ' . $link( '/pay', 'Pay' ) ) ),
			'a script in a format'                => array( $a, self::p( '<strong onclick="x()">Old.</strong>' ) ),
			'a class'                             => array( $a, self::p( '<em class="big">Old.</em>' ) ),
			'a tag that stays open'               => array( $a, self::p( '<strong>Old.' ) ),
			'an image'                            => array( $a, self::p( 'Old. <img src="https://evil.example/a.png">' ) ),
			'a comment'                           => array( $a, self::p( 'Old. <!-- hidden -->' ) ),
			'a color'                             => array( $a, self::p( '<mark style="color:red">Old.</mark>' ) ),
			'a new block'                         => array( $a, $a . "\n\n" . self::p( 'New.' ) ),
			'a setting'                           => array( $a, self::p( 'New.', ' {"dropCap":true}' ) ),
			'another block'                       => array( $a, "<!-- wp:html -->\nNew.\n<!-- /wp:html -->" ),
			'the address of an image'             => array( "<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"/a.jpg\" alt=\"\"/></figure>\n<!-- /wp:image -->", "<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"/b.jpg\" alt=\"\"/></figure>\n<!-- /wp:image -->" ),
			'the title too'                       => array( $a, self::p( 'New.' ), array( 'post_title' => 'New' ) ),
			'text outside of blocks'              => array( $a, self::p( 'New.' ) . "\n<p>More</p>" ),
			'something hidden between the blocks' => array( $a . "\n\n" . $a, self::p( 'New.' ) . "\n<!-- x -->\n" . $a ),
		);
	}

	public function test_after_the_page_changed_nothing_can_go_in(): void {
		$proposal = $this->propose( self::p( 'The calendar costs €32.' ) );
		wp_update_post(
			array(
				'ID'           => self::$page,
				'post_content' => 'Somebody else was here.',
			)
		);
		$this->assertSame( array(), _wp_get_simple_edits( get_post( $proposal ), wp_get_proposal_changes( get_post( $proposal ) ) ) );
	}

	/** The next save of their editor would overwrite it without a word. */
	public function test_the_same_person_has_it_open(): void {
		$proposal = $this->propose();
		$this->see( array( "change:$proposal" ) );
		update_post_meta( self::$page, '_edit_lock', time() . ':' . self::$editor );
		$version = $this->resolve( "change:$proposal" )['data']['version'];
		$this->assertSame( 409, $this->act( "change:$proposal", 'publish', array( 'version' => $version ) )->get_status() );
		$this->assertSame( 'The calendar costs €28.', get_post( self::$page )->post_content );
	}
}
