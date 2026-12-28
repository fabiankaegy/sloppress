<?php

declare( strict_types=1 );

require_once ABSPATH . 'wp-admin/includes/admin.php';

defined( 'ASSISTANT_EXAMPLE_PAUSE' ) || define( 'ASSISTANT_EXAMPLE_PAUSE', 0 );

/**
 * Tests for the assistant, with the example provider, which needs no AI.
 *
 * @covers ::_wp_run_assistant
 * @covers ::_wp_let_assistant_propose
 * @covers ::wp_has_assistant
 *
 * @group ai-client
 */
class Ai_Client_Assistant_Test extends WP_UnitTestCase {

	private $page;
	private $cookies;

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		require_once DIR_TESTROOT . '/../../tools/slopfork/assistant-example/assistant-example.php';
	}

	public function set_up(): void {
		global $wp_current_filter;
		parent::set_up();
		// The hooks of the plugin are gone after the first test.
		$registry = WordPress\AiClient\AiClient::defaultRegistry();
		if ( ! $registry->hasProvider( 'assistant-example' ) ) {
			$registry->registerProvider( Assistant_Example_Provider::class );
			$registry->setProviderRequestAuthentication( 'assistant-example', new WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication( 'none' ) );
		}
		add_filter( 'wp_assistant_prompt', static fn( $prompt ) => $prompt->using_model( $registry->getProviderModel( 'assistant-example', 'example' ) ) );
		add_filter( 'wp_is_assistant_connected', '__return_true' );
		_wp_register_assistant();
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no', 'timed out' ) );
		foreach ( array(
			'wp_abilities_api_categories_init' => 'wp_register_core_ability_categories',
			'wp_abilities_api_init'            => 'wp_register_core_abilities',
		) as $action => $register ) {
			$wp_current_filter[] = $action;
			$register();
			array_pop( $wp_current_filter );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$token                       = WP_Session_Tokens::get_instance( get_current_user_id() )->create( time() + HOUR_IN_SECONDS );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( get_current_user_id(), time() + HOUR_IN_SECONDS, 'logged_in', $token );
		$this->cookies               = $_COOKIE;
		$this->page                  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Shop',
				'post_content' => "<!-- wp:paragraph -->\n<p>The calendar costs €28 in the shop.</p>\n<!-- /wp:paragraph -->",
			)
		);
	}

	public function tear_down(): void {
		wp_unregister_run_type( 'core/assistant' );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		foreach ( wp_get_abilities() as $ability ) {
			wp_unregister_ability( $ability->get_name() );
		}
		foreach ( wp_get_ability_categories() as $category ) {
			wp_unregister_ability_category( $category->get_slug() );
		}
		parent::tear_down();
	}

	private function say( string $text, ?string $conversation = null ): array {
		$said = wp_say_in_conversation( $text, array( 'conversation' => $conversation ) );
		$this->assertNotWPError( $said );
		wp_work_on_run( $said['run'] );
		$_COOKIE = $this->cookies;
		return wp_get_conversation( $said['run']->conversation );
	}

	public function test_it_proposes_and_the_person_publishes(): void {
		$conversation = $this->say( 'Change €28 to €32' );
		$turn         = $conversation['turns'][0];
		$this->assertSame( 'completed', $turn['state'], (string) $turn['error'] );
		$this->assertStringContainsString( '€28', get_post( $this->page )->post_content, 'Nothing is live.' );

		$proposal = array_values( wp_list_filter( $turn['items'], array( 'action' => 'propose' ) ) )[0]['object']['id'];
		$text     = end( $turn['items'] )['text'];
		$this->assertStringContainsString( "[[change $proposal]]", $text );

		$found = wp_resolve_references( array( "change:$proposal", "page:$this->page" ), $conversation['id'] );
		$this->assertSame( array( 'ready', 'ready' ), array_column( $found, 'state' ) );

		$result = wp_act_on_reference( "change:$proposal", $conversation['id'], 'publish', $found[ "change:$proposal" ]['data']['version'] );
		$this->assertNotWPError( $result );
		$this->assertStringContainsString( '€32', get_post( $this->page )->post_content );
	}

	/** "Make it €35 instead" is about the same suggestion. Another conversation has its own. */
	public function test_a_conversation_replaces_only_its_own_suggestion(): void {
		$get = static fn( array $conversation ) => array_values( wp_list_filter( end( $conversation['turns'] )['items'], array( 'action' => 'propose' ) ) )[0]['object']['id'];

		$first  = $this->say( 'Change €28 to €32' );
		$second = $this->say( 'Change €28 to €35', $first['id'] );
		$this->assertSame( $get( $first ), $get( $second ) );
		$this->assertStringContainsString( '€35', get_post( $get( $first ) )->post_content );

		$other = $this->say( 'Change €28 to €40' );
		$this->assertNotSame( $get( $first ), $get( $other ) );
		$this->assertStringContainsString( '€35', get_post( $get( $first ) )->post_content );
	}

	/** A proposal overwrites nothing. A draft would really be saved. */
	public function test_it_can_suggest_for_a_page_that_is_open_but_not_change_a_draft(): void {
		update_post_meta( $this->page, '_edit_lock', time() . ':' . get_current_user_id() );
		$turn = $this->say( 'Change €28 to €32' )['turns'][0];
		$this->assertCount( 1, wp_list_filter( $turn['items'], array( 'action' => 'propose' ) ) );

		$draft = self::factory()->post->create(
			array(
				'post_status'  => 'draft',
				'post_content' => get_post( $this->page )->post_content,
			)
		);
		update_post_meta( $draft, '_edit_lock', time() . ':' . get_current_user_id() );
		$result = wp_run_as_ability_caller(
			array( 'type' => 'ai' ),
			static fn() => wp_get_ability( 'core/content-blocks-update' )->execute(
				array(
					'where' => array(
						'type' => 'post',
						'id'   => $draft,
					),
					'edits' => array(
						array(
							'action'  => 'replace',
							'find'    => '€28',
							'replace' => '€32',
						),
					),
				)
			)
		);
		$this->assertSame( 'content_in_use', $result->get_error_code() );
	}

	public function test_every_step_has_a_sentence(): void {
		foreach ( _wp_get_assistant_abilities() as $name ) {
			$ability = wp_get_ability( $name );
			$this->assertNotSame( $ability->get_label(), _wp_describe_assistant_step( $ability->get_label(), $ability, array() ), $name );
		}
		$this->assertSame(
			'Searched the site for “€28”',
			_wp_describe_assistant_step( '', wp_get_ability( 'core/content-blocks-query' ), array( 'where' => array( 'search' => '€28' ) ) )
		);
	}

	/** With "Everything without asking", apps publish on their own. The assistant does not. */
	public function test_no_setting_lets_it_publish(): void {
		wp_update_ability_access_settings( 'everyone', '', array( 'groups' => array( 'content' => 'all' ) ) );
		$turn = $this->say( 'Change €28 to €32' )['turns'][0];
		$this->assertStringContainsString( '€28', get_post( $this->page )->post_content );
		$this->assertCount( 1, wp_list_filter( $turn['items'], array( 'action' => 'propose' ) ) );
	}

	public function test_a_setting_can_turn_it_off(): void {
		wp_update_ability_access_settings( 'everyone', '', array( 'groups' => array( 'content' => 'off' ) ) );
		$turn = $this->say( 'Change €28 to €32' )['turns'][0];
		$this->assertCount( 0, wp_list_filter( $turn['items'], array( 'action' => 'propose' ) ) );
		$this->assertStringContainsString( '€28', get_post( $this->page )->post_content );
	}

	public function test_only_the_assistant_proposes(): void {
		$this->say( 'Change €28 to €32' );
		$this->assertFalse( has_filter( 'wp_ability_access', '_wp_let_assistant_propose' ) );
	}

	public function test_it_goes_on(): void {
		$id           = $this->say( 'What can you do?' )['id'];
		$conversation = $this->say( 'Change €28 to €32', $id );
		$this->assertCount( 2, $conversation['turns'] );
		$this->assertSame( 'completed', $conversation['turns'][1]['state'] );
	}

	public function test_without_an_ai_it_does_not_show(): void {
		$this->assertTrue( wp_has_assistant() );
		remove_filter( 'wp_is_assistant_connected', '__return_true' );
		$this->assertFalse( wp_has_assistant() );
	}

	public function test_every_ability_that_it_has_exists(): void {
		$names = _wp_get_assistant_abilities();
		$this->assertContains( 'core/content-blocks-update', $names );
		$this->assertContains( 'core/content-blocks-query', $names );
		$this->assertNotContains( 'core/user-create', $names );
	}

	public function test_the_page_with_all_requests_is_only_about_the_own_ones(): void {
		$said = wp_say_in_conversation( 'What did I publish last?', array( 'type' => 'core/assistant' ) );
		$this->assertNotWPError( $said );
		$screen = wp_admin_app_get_assistant_requests_screen();
		$this->assertTrue( $screen['canAsk'] );
		$this->assertSame( array( 'What did I publish last?' ), wp_list_pluck( $screen['requests'], 'title' ) );

		// Without an AI, the person still has what they wrote.
		remove_filter( 'wp_is_assistant_connected', '__return_true' );
		add_filter( 'wp_is_assistant_connected', '__return_false' );
		$screen = wp_admin_app_get_assistant_requests_screen();
		$this->assertFalse( $screen['canAsk'] );
		$this->assertCount( 1, $screen['requests'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( array(), wp_admin_app_get_assistant_requests_screen()['requests'] );
	}

	public function test_a_page_of_the_site_does_not_look_for_an_ai(): void {
		remove_all_filters( 'wp_is_assistant_connected' );
		$looks = new MockAction();
		add_filter( 'wp_is_assistant_connected', array( $looks, 'filter' ) );
		wp_unregister_run_type( 'core/assistant' );
		_wp_register_assistant();
		$this->assertSame( 0, $looks->get_call_count() );

		// Without one, nobody can ask something.
		$this->assertWPError( wp_say_in_conversation( 'What is new?', array( 'type' => 'core/assistant' ) ) );
		$this->assertGreaterThan( 0, $looks->get_call_count() );
		$this->assertFalse( WP_Run_Types_Registry::get_instance()->has_conversations() );
		add_filter( 'wp_is_assistant_connected', '__return_true', 20 );
		$this->assertTrue( WP_Run_Types_Registry::get_instance()->has_conversations() );
	}

	public function test_the_list_says_what_waits_and_what_was_said_last(): void {
		$first = $this->say( 'Change €28 to €32' );
		$this->say( 'Change €28 to €35', $first['id'] );
		$this->say( 'What did I publish last?' );
		$list = array_column( wp_admin_app_get_assistant_requests(), null, 'title' );

		$this->assertSame( 1, $list['Change €28 to €32']['decide'], 'The second suggestion took the place of the first.' );
		$this->assertSame( 'Change €28 to €35', $list['Change €28 to €32']['last'] );
		$this->assertSame( 0, $list['What did I publish last?']['decide'] );
		$this->assertSame( '', $list['What did I publish last?']['last'] );

		wp_delete_post_revision( wp_get_proposals()[0] );
		$list = array_column( wp_admin_app_get_assistant_requests(), null, 'title' );
		$this->assertSame( 0, $list['Change €28 to €32']['decide'] );
	}

	public function test_only_the_own_profile_leads_to_the_requests(): void {
		$person = wp_get_current_user();
		$get    = static fn( WP_User $user ): string => get_echo( 'wp_admin_app_print_assistant_requests_row', array( $user ) );
		$this->assertSame( '', $get( $person ), 'Not without a request.' );

		$this->say( 'What did I publish last?' );
		$this->assertStringContainsString( 'Requests to the assistant: 1', $get( $person ) );
		add_filter( 'wp_is_assistant_connected', '__return_false', 20 );
		$this->assertStringContainsString( 'Requests to the assistant: 1', $get( $person ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( '', $get( $person ) );
	}
}
