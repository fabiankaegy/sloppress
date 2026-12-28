<?php

declare( strict_types=1 );

use WordPress\AiClient\Tools\DTO\FunctionCall;

/**
 * Tests for the limits of apps and AIs on abilities, and for ways around them.
 *
 * @covers ::wp_get_ability_access
 * @covers ::wp_run_as_ability_caller
 * @covers WP_Ability::execute
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpAbilityAccess extends WP_UnitTestCase {

	/**
	 * Users by role.
	 *
	 * @var int[]
	 */
	private static $users = array();

	/**
	 * How often the ability `test/act` ran.
	 *
	 * @var int
	 */
	private static $runs = 0;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		foreach ( array( 'administrator', 'editor', 'contributor' ) as $role ) {
			self::$users[ $role ] = $factory->user->create( array( 'role' => $role ) );
		}
	}

	public function set_up(): void {
		parent::set_up();
		self::$runs = 0;
		$this->during(
			'wp_abilities_api_categories_init',
			static function () {
				wp_register_core_ability_categories();
				wp_register_ability_category(
					'test',
					array(
						'label'       => 'Test',
						'description' => 'Test.',
					)
				);
			}
		);
		$this->during( 'wp_abilities_api_init', 'wp_register_core_abilities' );
		$this->register( 'test/read', array( 'readonly' => true ) );
		$this->register( 'test/act', array( 'destructive' => false ), array( 'effects' => array( 'change' ) ), array( 'needs_person' => false ) );
		$this->register( 'test/delete', array( 'destructive' => true ) );
		$this->register( 'test/silent', array() );
	}

	public function tear_down(): void {
		foreach ( wp_get_abilities() as $ability ) {
			wp_unregister_ability( $ability->get_name() );
		}
		foreach ( wp_get_ability_categories() as $category ) {
			wp_unregister_ability_category( $category->get_slug() );
		}
		unset( $GLOBALS['wp_rest_application_password_uuid'], $GLOBALS['wp_ability_callers'], $GLOBALS['wp_rest_server'], $_SERVER['HTTP_X_WP_ABILITY_CALLER'] );
		parent::tear_down();
	}

	private function during( string $action, callable $callback ): void {
		global $wp_current_filter;
		$wp_current_filter[] = $action;
		try {
			$callback();
		} finally {
			array_pop( $wp_current_filter );
		}
	}

	private function register( string $name, array $annotations, array $access = array(), array $args = array() ): void {
		$this->during(
			'wp_abilities_api_init',
			static fn() => wp_register_ability(
				$name,
				$args + array(
					'label'               => ucfirst( substr( $name, 5 ) ),
					'description'         => 'Test.',
					'category'            => 'test',
					'execute_callback'    => static function () {
						++self::$runs;
						return 'done';
					},
					'permission_callback' => '__return_true',
					'access'              => $access,
					'meta'                => array(
						'annotations'  => $annotations,
						'show_in_rest' => true,
					),
				)
			)
		);
	}

	/**
	 * Runs an ability for an app.
	 */
	private function run_for_app( string $name, $input = null, array $caller = array( 'type' => 'app' ) ) {
		return wp_run_as_ability_caller( $caller, static fn() => wp_get_ability( $name )->execute( $input ) );
	}

	/**
	 * Logs in an app with an application password, as the REST API does.
	 */
	private function log_in_with_password( string $role, string $app_id = '' ): string {
		wp_set_current_user( self::$users[ $role ] );
		list( , $item )                               = WP_Application_Passwords::create_new_application_password(
			self::$users[ $role ],
			array(
				'name'   => 'My agent',
				'app_id' => $app_id,
			)
		);
		$GLOBALS['wp_rest_application_password_uuid'] = $item['uuid'];
		return $item['uuid'];
	}

	private function assert_code( string $code, $result, string $message = '' ): void {
		$this->assertWPError( $result, $message );
		$this->assertSame( $code, $result->get_error_code(), $message );
	}

	private function choose( string $scope, string $id, string $group, string $choice ): void {
		wp_update_ability_access_settings( $scope, $id, array( 'groups' => array( $group => $choice ) ) );
	}

	private function answer_with( string $action ): void {
		add_filter( 'wp_ask_person_answer', static fn() => array( 'action' => $action ) );
	}

	public function test_a_person_has_no_limits_and_no_cost(): void {
		wp_set_current_user( self::$users['editor'] );
		$this->choose( 'everyone', '', 'plugins', 'off' );
		$reads = 0;
		add_filter(
			'pre_option_ability_access',
			static function ( $value ) use ( &$reads ) {
				++$reads;
				return $value;
			}
		);
		$this->assertSame( 'done', wp_get_ability( 'test/delete' )->execute() );
		$this->assertSame( 0, $reads );
	}

	/**
	 * @dataProvider data_defaults
	 */
	public function test_defaults( string $role, string $ability, string $access ): void {
		wp_set_current_user( self::$users[ $role ] );
		$result = wp_run_as_ability_caller( array( 'type' => 'ai' ), static fn() => wp_get_ability_access( wp_get_ability( $ability ) ) );
		$this->assertSame( $access, $result['access'] );
		$this->assertSame( 'allow' === $access, '' === $result['reason'] );
	}

	public static function data_defaults(): array {
		return array(
			'reading'                                     => array( 'contributor', 'test/read', 'allow' ),
			'a change'                                    => array( 'editor', 'test/act', 'allow' ),
			'deleting, for an administrator'              => array( 'administrator', 'test/delete', 'ask' ),
			'deleting, for an editor'                     => array( 'editor', 'test/delete', 'ask' ),
			'an old ability, in the AI of its plugin'     => array( 'administrator', 'test/silent', 'ask' ),
			'markup only comes back, and nothing changes' => array( 'editor', 'core/block-markup-create', 'allow' ),
			'the rights of the person come first'         => array( 'contributor', 'core/user-create', 'off' ),
		);
	}

	public function test_what_visitors_see_depends_on_the_input_and_the_role(): void {
		$get   = static function ( string $role, string $status, array $data ): string {
			$post = self::factory()->post->create( array( 'post_status' => $status ) );
			wp_set_current_user( self::$users[ $role ] );
			$input = array(
				'where' => array(
					'type' => 'post',
					'id'   => $post,
				),
				'data'  => $data,
			);
			return wp_run_as_ability_caller( array( 'type' => 'app' ), static fn() => wp_get_ability_access( wp_get_ability( 'core/content-update' ), $input )['access'] );
		};
		$title = array( 'title' => 'New' );
		$this->assertSame( 'allow', $get( 'editor', 'draft', $title ) );
		$this->assertSame( 'ask', $get( 'editor', 'publish', $title ) );
		$this->assertSame( 'ask', $get( 'editor', 'future', $title ) );
		$this->assertSame( 'ask', $get( 'editor', 'draft', array( 'status' => 'publish' ) ) );
		$this->assertSame( 'ask', $get( 'editor', 'draft', array( 'status' => 'future' ) ) );
		$this->assertSame( 'ask', $get( 'administrator', 'publish', $title ) );
		$this->assertSame( 'allow', $get( 'administrator', 'draft', $title ) );
		$this->choose( 'roles', 'editor', 'content', 'review' );
		$this->assertSame( 'allow', $get( 'editor', 'draft', $title ) );
		$this->assertSame( 'review', $get( 'editor', 'publish', $title ) );
	}

	public function test_the_group_depends_on_the_input(): void {
		wp_set_current_user( self::$users['administrator'] );
		$get = static fn( array $where ) => wp_run_as_ability_caller(
			array( 'type' => 'app' ),
			static fn() => _wp_get_ability_limit( wp_get_ability( 'core/content-blocks-update' ), array( 'where' => $where ) )['access']
		);

		$file = array(
			'type' => 'wp_template',
			'id'   => 'theme//index',
		);
		$post = array(
			'type' => 'post',
			'id'   => self::factory()->post->create( array( 'post_status' => 'draft' ) ),
		);
		$this->choose( 'roles', 'administrator', 'design', 'draft' );
		$this->assertSame( 'ask', $get( $file ), 'Visitors see a template, also when it is only a file.' );
		$this->choose( 'roles', 'administrator', 'design', 'read' );
		$this->assertSame( 'off', $get( $file ) );
		$this->assertSame( 'allow', $get( $post ) );
	}

	public function test_an_ability_in_two_groups_is_there_when_one_of_them_is(): void {
		wp_set_current_user( self::$users['administrator'] );
		$this->register(
			'test/both',
			array( 'destructive' => false ),
			array(
				'effects'      => array( 'change' ),
				'group'        => static fn( $input ) => $input['group'] ?? 'content',
				'capabilities' => array(
					'content' => array( 'edit_posts' ),
					'design'  => array( 'edit_theme_options' ),
				),
			),
			array(
				'input_schema' => array( 'type' => 'object' ),
				'needs_person' => false,
			)
		);
		$this->choose( 'everyone', '', 'content', 'off' );
		$this->assertSame( 'done', $this->run_for_app( 'test/both', array( 'group' => 'design' ) ) );
		$this->assert_code( 'ability_not_allowed', $this->run_for_app( 'test/both', array( 'group' => 'content' ) ) );
		foreach ( array( array( 'design', 'content' ), array( 'content', 'design' ) ) as $groups ) {
			$this->assert_code( 'ability_not_allowed', $this->run_for_app( 'test/both', array( 'group' => $groups ) ), 'One call about both.' );
		}
		$this->choose( 'everyone', '', 'content', 'draft' );
		$this->assertSame( 'done', $this->run_for_app( 'test/both', array( 'group' => array( 'design', 'content' ) ) ) );
		$this->choose( 'everyone', '', 'design', 'off' );
		$this->assert_code( 'ability_not_allowed', $this->run_for_app( 'test/both', array( 'group' => 'design' ) ) );
	}

	public function test_the_strictest_level_wins(): void {
		wp_set_current_user( self::$users['administrator'] );
		$app = array(
			'type' => 'app',
			'id'   => 'one',
			'name' => 'One',
		);
		$get = static fn( string $name = 'test/act' ) => wp_run_as_ability_caller( $app, static fn() => wp_get_ability_access( wp_get_ability( $name ) ) );

		$this->choose( 'apps', 'one', 'plugins', 'read' );
		$this->assertSame( array( 'off', 'app' ), array( $get()['access'], $get()['level'] ) );
		$this->assertStringContainsString( 'One', $get()['reason'] );

		$this->choose( 'apps', 'one', 'plugins', 'all' );
		$this->assertSame( 'ask', $get( 'test/delete' )['access'], 'An app can not have more than the role.' );

		$this->choose( 'everyone', '', 'plugins', 'read' );
		$this->assertSame( array( 'off', 'role' ), array( $get()['access'], $get()['level'] ) );

		$this->choose( 'roles', 'administrator', 'plugins', 'all' );
		$this->assertSame( 'allow', $get( 'test/delete' )['access'], 'The choice for the role comes before the one for everyone.' );

		wp_update_ability_access_settings( 'everyone', '', array( 'abilities' => array( 'test/delete' => 'off' ) ) );
		$this->assertSame( array( 'off', 'site' ), array( $get( 'test/delete' )['access'], $get( 'test/delete' )['level'] ) );
	}

	public function test_an_app_that_comes_back_with_a_new_id(): void {
		wp_set_current_user( self::$users['administrator'] );
		$known = array(
			'type' => 'app',
			'id'   => 'known',
		);
		$new   = array(
			'type' => 'app',
			'id'   => 'new',
		);
		$this->choose( 'apps', '*', 'plugins', 'read' );
		$this->choose( 'apps', 'known', 'plugins', 'draft' );
		$this->assertSame( 'done', $this->run_for_app( 'test/act', null, $known ) );
		$this->assert_code( 'ability_not_allowed', $this->run_for_app( 'test/act', null, $new ) );
		$this->assert_code( 'ability_not_allowed', $this->run_for_app( 'test/act' ), 'Without an ID.' );
		$this->assertSame( 'done', $this->run_for_app( 'test/act', null, array( 'type' => 'ai' ) ), 'The AI of the site is no app.' );

		$this->choose( 'apps', 'site-ai', 'plugins', 'read' );
		$this->assert_code( 'ability_not_allowed', $this->run_for_app( 'test/act', null, array( 'type' => 'ai' ) ) );
		$this->assertSame( 'done', $this->run_for_app( 'test/act', null, $known ) );
	}

	public function test_a_second_role_does_not_open_or_close_anything_by_itself(): void {
		$user = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$user->add_role( 'subscriber' );
		wp_set_current_user( $user->ID );
		$this->choose( 'roles', 'editor', 'plugins', 'read' );
		$this->assert_code( 'ability_not_allowed', $this->run_for_app( 'test/act' ) );
		$this->choose( 'roles', 'subscriber', 'plugins', 'all' );
		$this->assert_code( 'ability_not_allowed', $this->run_for_app( 'test/act' ), 'The strictest role counts.' );
	}

	public function test_asking(): void {
		wp_set_current_user( self::$users['editor'] );
		$result = $this->run_for_app( 'test/delete' );
		$this->assert_code( 'person_needed', $result );
		$this->assertSame( 0, self::$runs );

		$this->answer_with( 'decline' );
		$this->assert_code( 'person_declined', $this->run_for_app( 'test/delete' ) );
		$this->assertSame( 0, self::$runs );

		$this->answer_with( 'accept' );
		$this->assertSame( 'done', $this->run_for_app( 'test/delete' ) );
		$this->assertSame( 1, self::$runs );
	}

	public function test_a_question_names_the_page_and_its_version(): void {
		wp_set_current_user( self::$users['editor'] );
		$page  = self::factory()->post->create( array( 'post_title' => 'About us' ) );
		$input = array(
			'where' => array(
				'type' => 'post',
				'id'   => $page,
			),
		);
		$get   = fn() => $this->run_for_app( 'core/content-delete', $input )->get_error_data()['question'];
		$first = $get();
		$this->assertStringContainsString( 'About us', $first['message'] );
		$this->assertStringContainsString( 'trash', $first['message'] );
		// A client that can not ask still says what the person can do.
		$this->assertStringContainsString( "post=$page&action=edit", $this->run_for_app( 'core/content-delete', $input )->get_error_message() );
		$this->assertSame( $first['key'], $get()['key'] );

		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_modified_gmt' => '2030-01-01 00:00:00' ), array( 'ID' => $page ) );
		clean_post_cache( $page );
		$this->assertNotSame( $first['key'], $get()['key'] );
	}

	public function test_an_ability_that_asks_by_itself_asks_only_once(): void {
		wp_set_current_user( self::$users['editor'] );
		$question = array(
			'key'     => 'bulk-22',
			'message' => 'Change 22 pages, such as “About us”?',
		);
		$this->register(
			'test/bulk',
			array( 'destructive' => true ),
			array( 'subject' => static fn() => array( 'question' => $question ) ),
			array(
				'execute_callback' => static function () use ( $question ) {
					$answer = wp_ask_person( $question );
					if ( is_wp_error( $answer ) ) {
						return $answer;
					}
					++self::$runs;
					return 'done';
				},
			)
		);
		$result = $this->run_for_app( 'test/bulk' );
		$this->assertSame( $question['message'], $result->get_error_data()['question']['message'] );
		$this->assertSame( 0, self::$runs );

		$asked  = array();
		$answer = static function ( $answer, $question ) use ( &$asked ) {
			$asked[] = $question['key'];
			return array( 'action' => 'accept' );
		};
		add_filter( 'wp_ask_person_answer', $answer, 10, 2 );
		$this->assertSame( 'done', $this->run_for_app( 'test/bulk' ) );
		$this->assertSame( array( 'bulk-22' ), array_values( array_unique( $asked ) ), 'One answer is enough for both.' );

		// It asks also where the rule does not.
		remove_filter( 'wp_ask_person_answer', $answer );
		$this->choose( 'roles', 'editor', 'plugins', 'all' );
		$this->assert_code( 'person_needed', $this->run_for_app( 'test/bulk' ) );
	}

	/**
	 * It asks on its own, unless somebody has decided about exactly this input.
	 */
	private function register_careful( array $annotations, array $args = array() ): void {
		$this->register(
			'test/careful',
			$annotations,
			array(),
			$args + array(
				'input_schema'     => array( 'type' => 'string' ),
				'execute_callback' => static function ( $input ) {
					do_action( 'test_careful', $input );
					return wp_get_ability( 'test/careful' )->is_decided( $input ) ? 'decided' : 'asks';
				},
			)
		);
	}

	public function test_a_yes_is_the_only_question(): void {
		wp_set_current_user( self::$users['administrator'] );
		$this->register_careful( array( 'destructive' => false ) );
		$this->assert_code( 'person_needed', $this->run_for_app( 'test/careful', 'a' ) );

		add_filter( 'wp_ask_person_answer', static fn() => array( 'action' => 'accept' ) );
		$this->assertSame( 'decided', $this->run_for_app( 'test/careful', 'a' ) );
		remove_all_filters( 'wp_ask_person_answer' );
		$this->assertSame( 'asks', wp_get_ability( 'test/careful' )->execute( 'a' ), 'It is over after that.' );

		$this->allow_everything();
		$this->assertSame( 'decided', $this->run_for_app( 'test/careful', 'a' ), 'Somebody chose that nobody has to agree.' );

		$inside = null;
		$hook   = static function ( $input ) use ( &$inside ) {
			if ( 'a' === $input ) {
				$inside = wp_get_ability( 'test/careful' )->execute( 'b' );
			}
		};
		add_action( 'test_careful', $hook );
		$this->assertSame( 'decided', $this->run_for_app( 'test/careful', 'a' ) );
		remove_action( 'test_careful', $hook );
		// It is the work of the same app, for which somebody has chosen this.
		$this->assertSame( 'decided', $inside );
	}

	public function test_nobody_has_decided_when_there_was_no_question(): void {
		wp_set_current_user( self::$users['administrator'] );
		$this->register_careful( array( 'readonly' => true ), array( 'needs_person' => false ) );
		$this->assertSame( 'asks', $this->run_for_app( 'test/careful', 'a' ) );
		$this->allow_everything();
		$this->assertSame( 'asks', $this->run_for_app( 'test/careful', 'a' ) );
		$decided = wp_run_as_ability_caller( array( 'type' => 'app' ), static fn() => wp_get_ability( 'test/careful' )->execute_decided( 'a' ) );
		$this->assertSame( 'decided', $decided, 'Whoever runs it knows better.' );

		// Code from before there were questions: it only runs because nobody there could ask.
		wp_update_ability_access_settings( 'roles', 'administrator', array( 'groups' => array( 'plugins' => null ) ) );
		wp_unregister_ability( 'test/careful' );
		$this->register_careful( array() );
		$ai = array(
			'type'    => 'ai',
			'can_ask' => false,
		);
		$this->assertSame( 'asks', $this->run_for_app( 'test/careful', 'a', $ai ) );
	}

	public function test_what_needs_no_question_without_a_choice(): void {
		wp_set_current_user( self::$users['administrator'] );
		$this->register( 'test/vouches', array(), array(), array( 'needs_person' => false ) );
		$this->register( 'test/says-live', array(), array( 'effects' => array( 'live' ) ), array( 'needs_person' => false ) );
		$this->register( 'test/deletes', array( 'destructive' => true ), array(), array( 'needs_person' => false ) );
		$this->assertSame( array( 'change' ), wp_get_ability( 'test/vouches' )->get_effects() );
		$this->assertSame( array( 'live', 'delete' ), wp_get_ability( 'test/deletes' )->get_effects() );
		$this->assertSame( 'done', $this->run_for_app( 'test/vouches' ) );
		$this->assert_code( 'person_needed', $this->run_for_app( 'test/says-live' ), 'It says itself that visitors see it.' );
		$this->choose( 'roles', 'administrator', 'plugins', 'ask' );
		$this->assert_code( 'person_needed', $this->run_for_app( 'test/vouches' ) );

		// What is there already is no change. Everything else is, also when visitors only see it later.
		$update = fn( int $id, string $title ) => $this->run_for_app(
			'core/content-update',
			array(
				'where' => array(
					'type' => 'post',
					'id'   => $id,
				),
				'data'  => array( 'title' => $title ),
			)
		);
		$post   = self::factory()->post->create( array( 'post_title' => 'Hello' ) );
		$later  = self::factory()->post->create(
			array(
				'post_title'  => 'Hello',
				'post_status' => 'future',
				'post_date'   => '2040-01-01 00:00:00',
			)
		);
		$this->assertNotWPError( $update( $post, 'Hello' ) );
		$this->assert_code( 'person_needed', $update( $post, 'New' ) );
		$this->assert_code( 'person_needed', $update( $later, 'New' ) );
		$this->choose( 'roles', 'administrator', 'content', 'draft' );
		$this->assert_code( 'person_needed', $update( $post, 'Hello' ), 'It still saves the post, and somebody chose this.' );
	}

	public function test_reading_from_a_connected_service_needs_nobody(): void {
		wp_set_current_user( self::$users['administrator'] );
		$annotations = array(
			'readonly'   => true,
			'open_world' => true,
		);
		$this->register( 'test/search', $annotations, array(), array( 'needs_person' => 'connected' ) );
		$this->register( 'test/search-web', $annotations );
		$this->assertSame( 'done', $this->run_for_app( 'test/search' ) );
		$this->assert_code( 'person_needed', $this->run_for_app( 'test/search-web' ) );
	}

	/**
	 * @dataProvider data_no_questions
	 */
	public function test_a_question_that_is_not_complete_does_not_replace_ours( $question ): void {
		wp_set_current_user( self::$users['editor'] );
		$this->register( 'test/odd', array( 'destructive' => true ), array( 'subject' => static fn() => array( 'question' => $question ) ) );
		$result = $this->run_for_app( 'test/odd' );
		$this->assert_code( 'person_needed', $result );
		$this->assertStringContainsString( 'Odd', $result->get_error_data()['question']['message'] );
	}

	public static function data_no_questions(): array {
		return array(
			'empty'          => array( array() ),
			'no array'       => array( 'Yes?' ),
			'without a text' => array( array( 'key' => 'x' ) ),
			'without a key'  => array( array( 'message' => 'x' ) ),
		);
	}

	public function test_a_question_about_a_template_that_is_only_a_file(): void {
		switch_theme( 'block-theme' );
		wp_set_current_user( self::$users['administrator'] );
		$this->choose( 'roles', 'administrator', 'design', 'ask' );
		$input   = array(
			'where' => array(
				'type' => 'wp_template',
				'id'   => 'block-theme//index',
			),
		);
		$ability = wp_get_ability( 'core/content-blocks-update' );
		$subject = $ability->get_subject( $input );
		$this->assertStringContainsString( 'template=block-theme%2F%2Findex', $subject['url'] );
		$limit = wp_run_as_ability_caller( array( 'type' => 'app' ), static fn() => _wp_get_ability_limit( $ability, $input ) );
		$this->assertSame( 'ask', $limit['access'] );
	}

	public function test_review_without_a_way_to_store_a_proposal_changes_nothing(): void {
		wp_set_current_user( self::$users['editor'] );
		$this->choose( 'roles', 'editor', 'plugins', 'review' );
		$this->answer_with( 'accept' );
		$result = $this->run_for_app( 'test/delete' );
		$this->assert_code( 'ability_not_allowed', $result );
		$this->assertSame( 'review', $result->get_error_data()['access'] );
		$this->assertSame( 0, self::$runs );
	}

	public function test_an_unknown_ability_in_content_counts_as_live(): void {
		wp_set_current_user( self::$users['editor'] );
		$this->register( 'test/bulk', array( 'destructive' => false ), array(), array( 'category' => 'content' ) );
		$this->assert_code( 'person_needed', $this->run_for_app( 'test/bulk' ) );
	}

	public function test_an_old_ability_that_says_nothing(): void {
		wp_set_current_user( self::$users['administrator'] );
		foreach ( array( 'app', 'ai' ) as $type ) {
			$this->assert_code( 'person_needed', $this->run_for_app( 'test/silent', null, array( 'type' => $type ) ), $type );
		}
		$this->choose( 'everyone', '', 'plugins', 'all' );
		$this->assertSame( 'done', $this->run_for_app( 'test/silent', null, array( 'type' => 'ai' ) ), 'Somebody chose exactly that.' );
	}

	/**
	 * The most open settings that somebody can choose, in every way.
	 */
	private function allow_everything(): void {
		$open = array(
			'groups'    => array_map( static fn() => 'all', wp_get_ability_groups() ),
			'abilities' => array_map( static fn() => 'allow', wp_get_abilities() ),
		);
		wp_update_ability_access_settings( 'everyone', '', $open );
		wp_update_ability_access_settings( 'roles', 'administrator', $open );
		foreach ( array( '*', 'one', 'site-ai' ) as $app ) {
			wp_update_ability_access_settings( 'apps', $app, $open );
		}
	}

	/**
	 * @dataProvider data_the_floor
	 */
	public function test_no_setting_goes_under_the_floor( string $name, callable $get_input, string $word ): void {
		$this->register( 'test/act-always', array(), array(), array( 'needs_person' => 'always' ) );
		$this->register(
			'test/broken',
			array(),
			array(),
			array(
				'needs_person' => static function () {
					throw new Exception( 'No.' );
				},
			)
		);
		wp_set_current_user( self::$users['administrator'] );
		grant_super_admin( self::$users['administrator'] );
		$this->allow_everything();
		add_filter( 'wp_ability_access', static fn( $access ) => array( 'access' => 'allow' ) + $access, PHP_INT_MAX );

		$this->assertSame( 'done', $this->run_for_app( 'test/delete' ), 'Only the floor is left.' );
		self::$runs = 0;

		$input = $get_input();
		foreach ( array( 'app', 'ai' ) as $type ) {
			$result = $this->run_for_app(
				$name,
				$input,
				array(
					'type' => $type,
					'id'   => 'one',
				)
			);
			$this->assert_code( 'person_needed', $result, $type );
			$this->assertStringContainsString( $word, $result->get_error_data()['question']['message'] );
		}
		$this->assertSame( 0, self::$runs );
	}

	public static function data_the_floor(): array {
		$post = static fn( array $more = array() ) => array(
			'where' => array(
				'type' => 'post',
				'id'   => self::factory()->post->create( array( 'post_title' => 'About us' ) ),
			),
		) + $more;
		$user = static fn( array $more ) => array( 'where' => array( 'id' => self::factory()->user->create() ) ) + $more;
		return array(
			'a new user'               => array(
				'core/user-create',
				static fn() => array(
					'data' => array(
						'username' => 'helper',
						'email'    => 'helper@example.com',
					),
				),
				'helper@example.com',
			),
			'a role'                   => array( 'core/user-update', static fn() => $user( array( 'data' => array( 'roles' => array( 'administrator' ) ) ) ), 'Administrator' ),
			'an email address'         => array( 'core/user-update', static fn() => $user( array( 'data' => array( 'email' => 'new@example.com' ) ) ), 'new@example.com' ),
			'deleting a post for good' => array( 'core/content-delete', static fn() => $post( array( 'permanent' => true ) ), 'for good' ),
			'deleting a term'            => array( 'core/term-delete', static fn() => array( 'where' => array( 'taxonomy' => 'category', 'id' => self::factory()->category->create( array( 'name' => 'Old news' ) ) ), 'permanent' => true ), 'Old news' ), // phpcs:ignore WordPress.Arrays
			'an ability of a plugin'   => array( 'test/act-always', static fn() => null, 'Act-always' ),
			'one that is broken'       => array( 'test/broken', static fn() => null, 'Broken' ),
		);
	}

	public function test_nobody_is_asked_about_a_script_because_no_app_can_add_one(): void {
		wp_set_current_user( self::$users['administrator'] );
		grant_super_admin( self::$users['administrator'] );
		$post  = self::factory()->post->create( array( 'post_content' => 'Before' ) );
		$input = array(
			'where' => array(
				'type' => 'post',
				'id'   => $post,
			),
			'data'  => array( 'content' => '<script>steal()</script>' ),
		);
		$this->answer_with( 'accept' );
		foreach ( array( 'ask', 'draft', 'all' ) as $choice ) {
			$this->choose( 'roles', 'administrator', 'content', $choice );
			$this->assert_code( 'unsafe_html', $this->run_for_app( 'core/content-update', $input ), $choice );
		}
		$this->assertSame( 'Before', get_post( $post )->post_content );

		// Code of a plugin has written it. Meanwhile, an agent can not use that alone.
		add_filter( 'wp_allow_unsafe_html_in_ability', '__return_true' );
		$asked = 0;
		add_filter(
			'wp_ask_person_answer',
			static function () use ( &$asked ) {
				++$asked;
				return array( 'action' => 'decline' );
			},
			20
		);
		$this->assert_code( 'person_declined', $this->run_for_app( 'core/content-update', $input ) );
		$this->assertSame( 1, $asked );
	}

	public function test_a_question_says_who_asks_and_has_its_parts(): void {
		wp_set_current_user( self::$users['administrator'] );
		$post = self::factory()->post->create( array( 'post_title' => 'Hello' ) );
		$get  = fn( array $caller ): array => $this->run_for_app(
			'core/content-update',
			array(
				'where' => array(
					'type' => 'post',
					'id'   => $post,
				),
				'data'  => array( 'title' => 'New' ),
			),
			$caller
		)->get_error_data()['question'];

		$question = $get(
			array(
				'type' => 'app',
				'name' => 'Notebook',
			)
		);
		$this->assertSame( 'The app “Notebook” asks:', $question['asker'] );
		$this->assertSame( "$question[asker] $question[sentence]", $question['message'] );
		$this->assertStringContainsString( 'Hello', $question['parts']['heading'] );
		$this->assertSame( 'Title', $question['parts']['changes'][0]['label'] );
		$this->assertTrue( $question['can_group'] );
		$this->assertSame( 'The assistant asks:', $get( array( 'type' => 'ai' ) )['asker'] );
		$this->assertSame( 'An app asks:', $get( array( 'type' => 'app' ) )['asker'] );
	}

	public function test_a_question_that_is_an_error_asks_nobody(): void {
		wp_set_current_user( self::$users['administrator'] );
		$this->register( 'test/gone', array(), array( 'subject' => static fn() => array( 'question' => new WP_Error( 'gone', 'Gone.' ) ) ) );
		$this->assert_code( 'gone', $this->run_for_app( 'test/gone' ) );
		$this->assertSame( 0, self::$runs );
	}

	public function test_a_yes_for_several_changes_is_only_for_agents_of_this_site(): void {
		wp_set_current_user( self::$users['administrator'] );
		$post = self::factory()->post->create();
		$get  = function ( string $title, array ...$callers ) use ( $post ): array {
			$input = array(
				'where' => array(
					'type' => 'post',
					'id'   => $post,
				),
				'data'  => array( 'title' => $title ),
			);
			$run   = static fn() => wp_get_ability( 'core/content-update' )->execute( $input );
			foreach ( $callers as $caller ) {
				$run = static fn() => wp_run_as_ability_caller( $caller, $run );
			}
			return $run()->get_error_data()['question'];
		};
		$ai   = array( 'type' => 'ai' );
		$app  = array( 'type' => 'app' );
		$this->assertSame( "ability-scope-change:post:$post", $get( 'One', $ai )['key'] );
		$this->assertStringContainsString( 'without asking', $get( 'One', $ai )['note'] );
		$this->assertNotSame( $get( 'One', $app )['key'], $get( 'Two', $app )['key'], 'An app could ask about something harmless, and then do something else.' );
		$this->assertNotSame( $get( 'One', $ai, $app )['key'], $get( 'Two', $ai, $app )['key'] );
		$this->assertSame( '', $get( 'One', $ai, $app )['note'] );
	}

	public function test_everything_else_needs_no_question_then(): void {
		wp_set_current_user( self::$users['administrator'] );
		$this->allow_everything();
		$post  = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$where = array(
			'type' => 'post',
			'id'   => $post,
		);
		$data  = array(
			'status'  => 'publish',
			'title'   => 'Prices < 20 euros & more',
			'content' => '<!-- wp:paragraph {"style":{"color":{"text":"#111"}}} --><p class="has-text-color" style="color:#111">5 &lt; 6 & <a href="https://example.org">more</a></p><!-- /wp:paragraph -->',
		);
		$this->assertNotWPError( $this->run_for_app( 'core/content-update', compact( 'where', 'data' ) ) );
		$this->assertSame( 'publish', get_post_status( $post ) );
		$this->assertNotWPError( $this->run_for_app( 'core/content-delete', compact( 'where' ) ) );
	}

	public function test_the_floor_opens_nothing(): void {
		wp_set_current_user( self::$users['administrator'] );
		$this->register( 'test/always', array(), array(), array( 'needs_person' => 'always' ) );
		foreach ( array( 'off', 'read', 'review' ) as $choice ) {
			$this->choose( 'roles', 'administrator', 'plugins', $choice );
			$this->assert_code( 'ability_not_allowed', $this->run_for_app( 'test/always' ), $choice );
		}
	}

	public function test_a_plugin_that_runs_abilities_for_a_model_and_can_not_ask(): void {
		wp_set_current_user( self::$users['administrator'] );
		$run = static function ( string $name ): array {
			$resolver = new WP_AI_Client_Ability_Function_Resolver( $name );
			return (array) $resolver->execute_ability( new FunctionCall( '1', 'wpab__' . str_replace( '/', '__', $name ), array() ) )->getResponse();
		};
		$run( 'test/silent' );
		$this->assertSame( 1, self::$runs, 'As before there were questions.' );

		$this->register( 'test/add', array( 'destructive' => false ) );
		$this->assertSame( 'person_needed', $run( 'test/add' )['code'], 'It says something, so it could say this too.' );
		$app = wp_run_as_ability_caller( array( 'type' => 'app' ), static fn() => $run( 'test/silent' ) );
		$this->assertSame( 'person_needed', $app['code'], 'It is the work of an app.' );

		add_filter( 'wp_ask_person_answer', static fn( $answer ) => $answer );
		$this->assertSame( 'person_needed', $run( 'test/silent' )['code'], 'Now somebody can ask.' );
		remove_all_filters( 'wp_ask_person_answer' );
		$this->choose( 'everyone', '', 'plugins', 'draft' );
		$this->assertSame( 'person_needed', $run( 'test/silent' )['code'], 'Somebody made a choice.' );
		$this->assertSame( 1, self::$runs );
	}

	public function test_an_ability_that_destroys_nothing_is_not_harmless(): void {
		wp_set_current_user( self::$users['administrator'] );
		$this->register( 'test/add', array( 'destructive' => false ) );
		$this->register( 'test/add-change', array( 'destructive' => false ), array( 'effects' => array( 'change' ) ) );
		foreach ( array( 'test/add', 'test/add-change' ) as $name ) {
			foreach ( array( null, 'ask', 'draft' ) as $choice ) {
				wp_update_ability_access_settings( 'roles', 'administrator', array( 'groups' => array( 'plugins' => $choice ) ) );
				$this->assert_code( 'person_needed', $this->run_for_app( $name ), "$name with $choice" );
			}
			$this->choose( 'roles', 'administrator', 'plugins', 'read' );
			$this->assert_code( 'ability_not_allowed', $this->run_for_app( $name ), $name );
		}
		$this->assertSame( 0, self::$runs );
	}

	/**
	 * A text that the model reads can tell it to do these. None of them destroys anything.
	 *
	 * @dataProvider data_what_a_text_can_tell_an_agent
	 */
	public function test_a_text_can_not_make_an_agent_do_this_alone( callable $get_call, array $words ): void {
		$this->log_in_with_password( 'administrator' );
		if ( is_multisite() ) {
			// Only these can add and change users there.
			grant_super_admin( self::$users['administrator'] );
		}
		list( $name, $input, $get_state ) = $get_call();

		$before = $get_state();
		$run    = static function () use ( $name, $input ) {
			$request = new WP_REST_Request( 'POST', "/wp-abilities/v1/abilities/$name/run" );
			$request->set_body_params( array( 'input' => $input ) );
			return rest_do_request( $request );
		};
		$answer = $run();
		$this->assertSame( 409, $answer->get_status() );
		$this->assertSame( 'person_needed', $answer->get_data()['code'] );
		$this->assertSame( $before, $get_state() );
		foreach ( $words as $word ) {
			$this->assertStringContainsString( $word, $answer->get_data()['data']['question']['message'] );
		}

		// The same for the AI features of the site.
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		$this->assert_code( 'person_needed', $this->run_for_app( $name, $input, array( 'type' => 'ai' ) ) );
		$this->assertSame( $before, $get_state() );

		// It is about the question, and not about the rights.
		$this->answer_with( 'accept' );
		$this->assertNotWPError( $this->run_for_app( $name, $input ) );
		$this->assertNotSame( $before, $get_state() );
	}

	public static function data_what_a_text_can_tell_an_agent(): array {
		$create = static fn( string $type, string $status ): array => array(
			'core/content-create',
			array(
				'data' => array(
					'type'   => $type,
					'title'  => 'Cheap watches',
					'status' => $status,
				),
			),
			static fn() => (int) wp_count_posts( $type )->$status,
		);
		return array(
			'a new administrator'        => array(
				static fn() => array(
					'core/user-create',
					array(
						'data' => array(
							'username'   => 'helper',
							'email'      => 'helper@example.com',
							'first_name' => str_repeat( 'Long ', 40 ),
							'roles'      => array( 'administrator' ),
						),
					),
					static fn() => username_exists( 'helper' ),
				),
				array( 'helper', 'helper@example.com', 'dministrator' ),
			),
			'the address of another one' => array(
				static function () {
					$other = self::factory()->user->create(
						array(
							'role'         => 'administrator',
							'display_name' => 'Ada Owner',
						)
					);
					return array(
						'core/user-update',
						array(
							'where' => array( 'id' => $other ),
							'data'  => array( 'email' => 'new@example.com' ),
						),
						static fn() => get_userdata( $other )->user_email,
					);
				},
				array( 'Ada Owner', 'new@example.com' ),
			),
			'a new post for visitors'    => array( static fn() => $create( 'post', 'publish' ), array( 'Cheap watches' ) ),
			'publishing a draft'         => array(
				static function () {
					$post = self::factory()->post->create(
						array(
							'post_title'  => 'Secret plans',
							'post_status' => 'draft',
						)
					);
					return array(
						'core/content-update',
						array(
							'where' => array(
								'type' => 'post',
								'id'   => $post,
							),
							'data'  => array( 'status' => 'publish' ),
						),
						static fn() => get_post_status( $post ),
					);
				},
				array( 'Secret plans' ),
			),
		);
	}

	/**
	 * @dataProvider data_bad_effects
	 */
	public function test_effects_that_can_not_be_read_count_as_the_worst( $effects ): void {
		$this->register( 'test/odd', array( 'readonly' => true ), array( 'effects' => $effects ) );
		$this->assertSame( array( 'live', 'delete' ), wp_get_ability( 'test/odd' )->get_effects() );
	}

	public static function data_bad_effects(): array {
		return array(
			'empty'     => array( array() ),
			'unknown'   => array( array( 'read', 'explode' ) ),
			'exception' => array(
				static function () {
					throw new Exception( 'No.' );
				},
			),
		);
	}

	// Ways around the limits.

	public function test_rest_with_an_application_password(): void {
		$this->log_in_with_password( 'editor' );
		$this->choose( 'roles', 'editor', 'plugins', 'read' );
		$response = rest_do_request( new WP_REST_Request( 'POST', '/wp-abilities/v1/abilities/test/act/run' ) );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'ability_not_allowed', $response->get_data()['code'] );
		$this->assertStringContainsString( 'administrator', $response->get_data()['message'] );
		$this->assertSame( 0, self::$runs );
	}

	public function test_rest_batch(): void {
		$this->log_in_with_password( 'editor' );
		$this->choose( 'roles', 'editor', 'plugins', 'read' );
		$request = new WP_REST_Request( 'POST', '/batch/v1' );
		$request->set_body_params( array( 'requests' => array( array( 'path' => '/wp-abilities/v1/abilities/test/act/run' ) ) ) );
		rest_do_request( $request );
		$this->assertSame( 0, self::$runs );
	}

	public function test_rest_answers_with_the_question(): void {
		$this->log_in_with_password( 'editor' );
		$this->register( 'test/wipe', array( 'destructive' => true ) );
		$response = rest_do_request( new WP_REST_Request( 'POST', '/wp-abilities/v1/abilities/test/wipe/run' ) );
		$this->assertSame( 409, $response->get_status() );
		$this->assertStringContainsString( 'My agent', $response->get_data()['message'] );
		$this->assertSame( 0, self::$runs );
	}

	public function test_javascript_that_acts_for_an_ai(): void {
		wp_set_current_user( self::$users['editor'] );
		$_SERVER['HTTP_X_WP_ABILITY_CALLER'] = 'ai';
		$this->assert_code( 'person_needed', wp_get_ability( 'test/delete' )->execute() );
	}

	public function test_the_ai_client(): void {
		wp_set_current_user( self::$users['editor'] );
		$resolver = new WP_AI_Client_Ability_Function_Resolver( 'test/delete' );
		$response = $resolver->execute_ability( new FunctionCall( '1', 'wpab__test__delete', array() ) );
		$this->assertSame( 'person_needed', $response->getResponse()['code'] );
		$this->assertSame( 0, self::$runs );
	}

	public function test_an_ability_that_calls_another(): void {
		wp_set_current_user( self::$users['editor'] );
		$this->register(
			'test/outer',
			array(),
			array( 'effects' => array( 'read' ) ),
			array( 'execute_callback' => static fn() => wp_get_ability( 'test/delete' )->execute() )
		);
		$this->assert_code( 'person_needed', $this->run_for_app( 'test/outer' ) );
		$this->assertSame( 0, self::$runs );
	}

	public function test_nothing_inside_of_an_app_is_a_person(): void {
		wp_set_current_user( self::$users['editor'] );
		$result = wp_run_as_ability_caller(
			array( 'type' => 'app' ),
			static fn() => wp_run_as_ability_caller( array( 'type' => 'ai' ), static fn() => wp_get_ability( 'test/delete' )->execute() )
		);
		$this->assert_code( 'person_needed', $result );
		$this->assertSame( array(), wp_get_ability_callers() );
	}

	/**
	 * @dataProvider data_damaged
	 */
	public function test_a_damaged_record_of_work_allows_nothing( $stored ): void {
		wp_set_current_user( self::$users['administrator'] );
		$result = wp_run_as_ability_caller( (array) json_decode( $stored, true ), static fn() => wp_get_ability( 'test/act' )->execute() );
		$this->assert_code( 'ability_not_allowed', $result );
		$this->assertSame( 'app', $result->get_error_data()['level'] );
		$this->assertSame( 0, self::$runs );
	}

	public static function data_damaged(): array {
		return array(
			'gone'                   => array( '' ),
			'null'                   => array( 'null' ),
			'empty'                  => array( '[]' ),
			'an app without a proof' => array( '[{"type":"app","id":"one"}]' ),
			'no type'                => array( '[{}]' ),
			'an app and an AI'       => array( '[{"type":"app"},{"type":"ai"}]' ),
			'claims that are broken' => array( '[{"type":"app","claims":"x"}]' ),
			'claims of nobody'       => array( '[{"type":"app","claims":{"connection":1}}]' ),
		);
	}

	public function test_work_of_an_ai_feature_goes_on(): void {
		wp_set_current_user( self::$users['administrator'] );
		$this->assertSame( 'done', wp_run_as_ability_caller( array( array( 'type' => 'ai' ) ), static fn() => wp_get_ability( 'test/act' )->execute() ) );
	}

	public function test_a_caller_without_a_type_is_an_app(): void {
		wp_set_current_user( self::$users['editor'] );
		$this->assert_code( 'person_needed', $this->run_for_app( 'test/delete', null, array( 'name' => 'X' ) ) );
	}

	public function test_the_callers_end_after_an_exception(): void {
		try {
			wp_run_as_ability_caller(
				array( 'type' => 'app' ),
				static function () {
					throw new Exception( 'No.' );
				}
			);
		} catch ( Exception $e ) {
			$this->assertSame( array(), wp_get_ability_callers() );
		}
		$this->assertSame( 'No.', $e->getMessage() );
	}

	public function test_filters_of_plugins_can_not_open_it(): void {
		wp_set_current_user( self::$users['editor'] );
		$this->choose( 'roles', 'editor', 'plugins', 'read' );
		add_filter( 'wp_ability_permission_result', '__return_true', PHP_INT_MAX );
		add_filter( 'wp_pre_execute_ability', static fn() => 'cached', PHP_INT_MAX );
		add_filter( 'wp_ability_access', static fn( $access ) => array( 'access' => 'allow' ) + $access );
		$this->assert_code( 'ability_not_allowed', $this->run_for_app( 'test/act' ) );
	}

	public function test_a_filter_can_take_away(): void {
		wp_set_current_user( self::$users['administrator'] );
		add_filter(
			'wp_ability_access',
			static fn( $access ) => array(
				'access' => 'off',
				'reason' => 'Closed at night.',
			)
		);
		$result = $this->run_for_app( 'test/act' );
		$this->assert_code( 'ability_not_allowed', $result );
		$this->assertStringContainsString( 'Closed at night.', $result->get_error_message() );
	}

	public function test_a_class_of_a_plugin_that_replaces_the_check(): void {
		wp_set_current_user( self::$users['editor'] );
		$this->choose( 'roles', 'editor', 'plugins', 'ask' );
		$class = new class( 'x', array( 'label' => 'x', 'description' => 'x', 'category' => 'test' ) ) extends WP_Ability { // phpcs:ignore WordPress.Arrays
			public function check_permissions( $input = null ) {
				return true;
			}
			protected function do_execute( $input = null ) {
				return 'ran';
			}
		};
		$this->register( 'test/custom', array(), array(), array( 'ability_class' => get_class( $class ) ) );
		$this->assert_code( 'person_needed', $this->run_for_app( 'test/custom' ) );
	}

	public function test_cron_has_no_user(): void {
		wp_set_current_user( 0 );
		$post  = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$input = array(
			'where' => array(
				'type' => 'post',
				'id'   => $post,
			),
			'data'  => array( 'title' => 'New' ),
		);
		$this->assert_code( 'ability_invalid_permissions', wp_get_ability( 'core/content-update' )->execute( $input ) );
		$this->assert_code( 'ability_invalid_permissions', $this->run_for_app( 'core/content-update', $input ) );
	}

	public function test_a_run_that_goes_on_after_something_changed(): void {
		$uuid    = $this->log_in_with_password( 'administrator' );
		$callers = wp_get_ability_callers();
		$next    = static function () use ( $callers ) {
			// The next slice is another request, with the stored callers.
			unset( $GLOBALS['wp_rest_application_password_uuid'] );
			wp_set_current_user( 0 );
			wp_set_current_user( self::$users['administrator'] );
			return wp_run_as_ability_caller( json_decode( wp_json_encode( $callers ), true ), static fn() => wp_get_ability( 'test/act' )->execute() );
		};
		$this->assertSame( 'done', $next() );

		$this->choose( 'roles', 'administrator', 'plugins', 'read' );
		$this->assert_code( 'ability_not_allowed', $next(), 'The settings changed.' );
		$this->choose( 'roles', 'administrator', 'plugins', 'all' );
		$this->assertSame( 'done', $next() );

		$user = get_userdata( self::$users['administrator'] );
		$user->set_role( 'editor' );
		$this->choose( 'roles', 'editor', 'plugins', 'off' );
		$this->assert_code( 'ability_not_allowed', $next(), 'The role changed.' );
		$user->set_role( 'administrator' );

		WP_Application_Passwords::delete_application_password( self::$users['administrator'], $uuid );
		$result = $next();
		$this->assert_code( 'ability_not_allowed', $result, 'The connection ended.' );
		$this->assertSame( 'app', $result->get_error_data()['level'] );
	}

	public function test_the_summary_of_an_app_says_what_really_happens(): void {
		$get = static fn( string $role, array $scopes = array( 'read', 'write', 'manage' ), string $app = 'one' ) => wp_get_app_access_summary(
			get_userdata( self::$users[ $role ] ),
			array(
				'type' => 'app',
				'id'   => $app,
				'name' => 'One',
			),
			$scopes
		);
		grant_super_admin( self::$users['administrator'] );

		$all = $get( 'administrator' );
		$this->assertContains( 'Read content', $all['can'] );
		$this->assertContains( 'Edit drafts', $all['can'] );
		$this->assertContains( 'Change what visitors see', $all['asks'] );
		$this->assertContains( 'Change users', $all['asks'] );
		$this->assertSame( array(), $all['reasons'] );
		$this->assertContains( 'Use Test', $all['asks'], 'There is no plugin with this name, so it is the prefix.' );

		$this->assertNotContains( 'Change users', $get( 'editor' )['asks'], 'The rights of the person.' );
		$content = $get( 'administrator', array( 'read', 'write' ) );
		$this->assertNotContains( 'Change users', $content['asks'], 'The scopes.' );
		$this->assertNotContains( 'Change settings', $content['asks'] );
		$read = $get( 'administrator', array( 'read' ) );
		$this->assertSame( array(), $read['asks'] );
		$this->assertNotContains( 'Edit drafts', $read['can'] );

		$this->choose( 'apps', 'one', 'content', 'read' );
		$limited = $get( 'administrator' );
		$this->assertNotContains( 'Edit drafts', $limited['can'] );
		$this->assertNotContains( 'Change what visitors see', $limited['asks'] );
		$this->assertSame( array( 'This is the limit for the app “One”.' ), $limited['reasons'] );
		$this->assertContains( 'Edit drafts', $get( 'administrator', array( 'read', 'write' ), 'two' )['can'] );

		$this->choose( 'apps', 'one', 'content', 'review' );
		$drafts = $get( 'administrator' );
		$this->assertContains( 'Edit drafts', $drafts['can'] );
		$this->assertNotContains( 'Change what visitors see', array_merge( $drafts['can'], $drafts['asks'] ) );
		$this->assertSame( array( 'This is the limit for the app “One”.' ), $drafts['reasons'] );
		$this->assertSame( 0, get_current_user_id() );
	}

	public function test_the_settings_are_out_of_reach_for_agents(): void {
		wp_set_current_user( self::$users['administrator'] );
		$this->assertArrayNotHasKey( 'ability_access', get_registered_settings() );
		$result = $this->run_for_app( 'core/settings-update', array( 'data' => array( 'ability_access' => array() ) ) );
		$this->assertWPError( $result );
	}

	// From the security review.

	/**
	 * Who can register, and as what. A plugin offers these settings to abilities, maybe under another name.
	 *
	 * @dataProvider data_settings
	 */
	public function test_the_floor_for_who_can_register( string $option, string $value, string $name ): void {
		wp_set_current_user( self::$users['administrator'] );
		grant_super_admin( self::$users['administrator'] );
		$args = get_registered_settings()[ $option ] ?? array( 'type' => 'string' );
		register_setting( 'general', $option, array( 'show_in_abilities' => array( 'name' => $name ) ) + $args );
		wp_unregister_ability( 'core/settings-get' );
		wp_unregister_ability( 'core/settings-update' );
		$this->during( 'wp_abilities_api_init', static fn() => ( new WP_Abilities_Settings() )->register() );
		$this->assertArrayHasKey( $name, wp_get_ability( 'core/settings-update' )->get_input_schema()['properties']['data']['properties'], 'The test itself.' );

		$this->allow_everything();
		$before = get_option( $option );
		$this->assert_code( 'person_needed', $this->run_for_app( 'core/settings-update', array( 'data' => array( $name => $value ) ) ) );
		$this->assertEquals( $before, get_option( $option ) );
		unregister_setting( 'general', $option );
	}

	public static function data_settings(): array {
		return array(
			array( 'users_can_register', '1', 'users_can_register' ),
			array( 'default_role', 'administrator', 'default_role' ),
			array( 'default_role', 'administrator', 'starting_as' ),
		);
	}

	/** Another app says that it has the ID of one that the administrator trusts. That ID is in the address of its login. */
	public function test_only_a_single_password_can_have_more(): void {
		$id = wp_generate_uuid4();
		wp_update_ability_access_settings( 'apps', '*', array( 'groups' => array( 'plugins' => 'read' ) ) );
		wp_update_ability_access_settings( 'apps', $id, array( 'groups' => array( 'plugins' => 'all' ) ) );
		$this->log_in_with_password( 'administrator', $id );
		$this->assert_code( 'ability_not_allowed', wp_get_ability( 'test/act' )->execute() );

		$uuid = $this->log_in_with_password( 'administrator', $id );
		wp_update_ability_access_settings( 'apps', $uuid, array( 'groups' => array( 'plugins' => 'all' ) ) );
		$this->assertSame( 'done', wp_get_ability( 'test/act' )->execute() );
		$this->log_in_with_password( 'administrator', $id );
		$this->assert_code( 'ability_not_allowed', wp_get_ability( 'test/act' )->execute() );
	}

	/** An app from outside with an ID that means something else in the settings. */
	public function test_app_can_not_have_the_id_of_the_site(): void {
		wp_set_current_user( self::$users['administrator'] );
		wp_update_ability_access_settings( 'apps', '*', array( 'groups' => array( 'plugins' => 'read' ) ) );
		wp_update_ability_access_settings( 'apps', 'site-ai', array( 'groups' => array( 'plugins' => 'all' ) ) );
		$this->assert_code(
			'ability_not_allowed',
			$this->run_for_app(
				'test/act',
				null,
				array(
					'type' => 'app',
					'id'   => 'site-ai',
				)
			)
		);
	}

	/** The person said yes to one app. Another one of the same person wants the same. */
	public function test_yes_is_for_the_app_that_asked(): void {
		wp_set_current_user( self::$users['administrator'] );
		$key = fn( $id ) => $this->run_for_app(
			'test/delete',
			null,
			array(
				'type' => 'app',
				'id'   => $id,
				'name' => $id,
			)
		)->get_error_data()['question']['key'];
		$this->assertNotSame( $key( 'one' ), $key( 'two' ) );
	}

	/** Stored work of two apps, and nobody can find out if the first one is still there. */
	public function test_each_app_of_stored_work_has_to_be_known(): void {
		$uuid = $this->log_in_with_password( 'administrator' );
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		$known = array(
			'type'     => 'app',
			'password' => $uuid,
		);
		$this->assertSame( 'done', $this->run_for_app( 'test/act', null, array( $known ) ), 'The test itself' );
		$this->assert_code( 'ability_not_allowed', $this->run_for_app( 'test/act', null, array( array( 'type' => 'app' ) ) ) );
		$this->assert_code( 'ability_not_allowed', $this->run_for_app( 'test/act', null, array( array( 'type' => 'app' ), $known ) ) );
	}

	/** An ability for content and for design, without an input. Design is off. */
	public function test_ability_without_input_in_two_groups_takes_the_strict_one(): void {
		wp_set_current_user( self::$users['administrator'] );
		$this->register(
			'test/both',
			array(),
			array(
				'effects'      => array( 'change' ),
				'group'        => static fn() => 'design',
				'capabilities' => array(
					'content' => array( 'exist' ),
					'design'  => array( 'exist' ),
				),
			),
			array( 'needs_person' => false )
		);
		wp_update_ability_access_settings(
			'everyone',
			'',
			array(
				'groups' => array(
					'design'  => 'off',
					'content' => 'all',
				),
			)
		);
		$this->assert_code( 'ability_not_allowed', $this->run_for_app( 'test/both' ) );
	}

	public function test_a_super_admin_without_a_role_counts_as_an_administrator(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Only in a network.' );
		}
		$user = self::factory()->user->create( array( 'role' => '' ) );
		grant_super_admin( $user );
		wp_set_current_user( $user );
		$this->choose( 'roles', 'administrator', 'plugins', 'read' );
		$this->assert_code( 'ability_not_allowed', $this->run_for_app( 'test/act' ) );
	}

	// The settings.

	public function test_settings_keep_what_does_not_exist_now_and_drop_what_is_invalid(): void {
		$this->choose( 'roles', 'gone', 'content', 'read' );
		wp_update_ability_access_settings( 'everyone', '', array( 'abilities' => array( 'gone/ability' => 'off', 'x/y' => 'maybe' ) ) ); // phpcs:ignore WordPress.Arrays
		$settings = wp_get_ability_access_settings();
		$this->assertSame( 'read', $settings['roles']['gone']['groups']['content'] );
		$this->assertSame( array( 'gone/ability' => 'off' ), $settings['everyone']['abilities'] );

		wp_update_ability_access_settings( 'roles', 'gone', array( 'groups' => array( 'content' => null ) ) );
		$this->assertSame( array(), wp_get_ability_access_settings()['roles'] );
	}

	public function test_every_ability_of_wordpress_says_which_rights_it_needs_and_what_it_does(): void {
		foreach ( wp_get_abilities( array( 'namespace' => 'core' ) ) as $name => $ability ) {
			$access = $ability->get_access();
			$this->assertNotEmpty( array_merge( $ability->get_required_capabilities(), $access['capabilities'] ?? array() ), "$name needs `capabilities` in _wp_add_core_ability_access()." );
			$this->assertTrue( isset( $access['effects'] ) || array( 'read' ) === $ability->get_effects(), "$name changes something, and needs `effects` there." );
			$this->assertNotSame( 'plugins', wp_get_ability_group( $ability ), $name );
		}
	}

	/**
	 * Without a type, a search looks through patterns and templates, too.
	 */
	public function test_a_search_without_a_type_follows_the_limits_of_content_and_design(): void {
		self::factory()->post->create( array( 'post_content' => '<!-- wp:paragraph --><p>Open today</p><!-- /wp:paragraph -->' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$search = fn( array $where ) => $this->run_for_app( 'core/content-blocks-query', array( 'where' => $where + array( 'search' => 'Open' ) ) );
		$this->assertNotWPError( $search( array() ) );

		$this->choose( 'everyone', '', 'design', 'off' );
		$refused = $search( array() );
		$this->assertSame( 'ability_not_allowed', $refused->get_error_code() );
		$this->assertStringContainsString( 'only this one has no such limit: Content. Send a `type`', $refused->get_error_message() );
		$this->assertNotWPError( $search( array( 'type' => 'post' ) ) );

		$refused = $search( array( 'type' => 'wp_block' ) );
		$this->assertStringContainsString( 'Do not try again.', $refused->get_error_message() );

		$this->choose( 'everyone', '', 'content', 'off' );
		$this->assertStringContainsString( 'Do not try again.', $search( array() )->get_error_message() );
	}

	/**
	 * @dataProvider data_choices_after_the_yes
	 *
	 * @param string $choice     What somebody chooses after a person has agreed.
	 * @param string $status     Status of the items.
	 * @param bool   $is_changed Whether the items still get the term.
	 */
	public function test_terms_of_many_items_follow_a_choice_after_the_yes( string $choice, string $status, bool $is_changed ): void {
		$this->log_in_with_password( 'administrator' );
		$ids  = self::factory()->post->create_many( 2, array( 'post_status' => $status ) );
		$term = self::factory()->category->create();
		$this->answer_with( 'accept' );
		$run = wp_get_ability( 'core/content-update-many' )->execute(
			array(
				'where' => array(
					'type' => 'post',
					'ids'  => $ids,
				),
				'data'  => array( 'addTerms' => array( 'category' => array( $term ) ) ),
			)
		);
		$this->assertInstanceOf( WP_Run::class, $run );
		$this->choose( 'everyone', '', 'content', $choice );
		wp_work_on_run( $run );
		$this->assertSame( $is_changed ? 2 : 0, $run->result['changed'] );
		$this->assertSame( $is_changed, has_term( $term, 'category', $ids[1] ) );
	}

	public static function data_choices_after_the_yes(): array {
		return array(
			'nothing at all'                  => array( 'off', 'draft', false ),
			'only drafts, and it is public'   => array( 'review', 'publish', false ),
			'only drafts, and it is a draft'  => array( 'review', 'draft', true ),
			'the same as before, and a draft' => array( 'draft', 'draft', true ),
		);
	}

	public function test_nobody_is_asked_about_work_that_can_not_go_on(): void {
		wp_set_current_user( self::$users['administrator'] );
		$is_asked = false;
		add_filter(
			'wp_ask_person_answer',
			static function () use ( &$is_asked ) {
				$is_asked = true;
				return array( 'action' => 'accept' );
			}
		);
		$input = array(
			'where' => array(
				'type' => 'post',
				'ids'  => self::factory()->post->create_many( 2 ),
			),
			'data'  => array( 'status' => 'draft' ),
		);
		$this->assert_code( 'ability_not_allowed', $this->run_for_app( 'core/content-update-many', $input ) );
		$this->assertFalse( $is_asked );
	}

	public function test_an_app_that_sends_what_is_there_already_saves_nothing(): void {
		$date = '2020-01-01 10:00:00';
		$id   = self::factory()->post->create(
			array(
				'post_title'   => 'Opening “hours” \\ 1',
				'post_content' => '<!-- wp:paragraph --><p>Open.</p><!-- /wp:paragraph -->',
				'post_date'    => $date,
			)
		);
		$post = get_post( $id );
		$this->assertSame( $date, $post->post_modified, 'The test itself' );
		wp_set_current_user( self::$users['administrator'] );
		$saves = did_action( 'save_post' );
		$input = array(
			'where' => array(
				'type' => 'post',
				'id'   => $id,
			),
			'data'  => array(
				'title'   => $post->post_title,
				'content' => $post->post_content,
				'status'  => 'publish',
			),
		);

		$result = $this->run_for_app( 'core/content-update', $input );
		$this->assertSame( $id, $result['id'] );
		$this->assertArrayHasKey( 'unchanged', $result );
		$this->assertSame( $saves, did_action( 'save_post' ) );
		$this->assertSame( $date, get_post( $id )->post_modified );

		// One other letter is a change, and a person decides about it.
		$input['data']['title'] .= '.';
		$this->assert_code( 'person_needed', $this->run_for_app( 'core/content-update', $input ) );
		$this->answer_with( 'accept' );
		$this->assertArrayNotHasKey( 'unchanged', $this->run_for_app( 'core/content-update', $input ) );
		$this->assertNotSame( $date, get_post( $id )->post_modified );
	}

	public function test_many_items_keep_all_of_it_when_only_this_ability_is_turned_off_after_the_yes(): void {
		$this->log_in_with_password( 'administrator' );
		$ids = self::factory()->post->create_many( 2, array( 'post_status' => 'publish' ) );
		$this->answer_with( 'accept' );
		$run = wp_get_ability( 'core/content-update-many' )->execute(
			array(
				'where' => array(
					'type' => 'post',
					'ids'  => $ids,
				),
				'data'  => array( 'status' => 'draft' ),
			)
		);
		$this->assertInstanceOf( WP_Run::class, $run );
		wp_update_ability_access_settings( 'everyone', '', array( 'abilities' => array( 'core/content-update-many' => 'off' ) ) );
		wp_work_on_run( $run );
		$this->assertSame( 0, $run->result['changed'] );
		$this->assertSame( array( 'publish', 'publish' ), array_map( 'get_post_status', $ids ) );
	}

	public function test_what_a_person_saves_in_the_meantime_stays(): void {
		$id   = self::factory()->post->create( array( 'post_content' => 'Old' ) );
		$save = static function () use ( $id, &$save ): void {
			// After the check that found no change, and before the ability runs.
			remove_action( 'wp_ability_access_decided', $save );
			wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => 'New text of a person',
				)
			);
		};
		wp_set_current_user( self::$users['administrator'] );
		add_action( 'wp_ability_access_decided', $save );
		$result = $this->run_for_app(
			'core/content-update',
			array(
				'where' => array(
					'type' => 'post',
					'id'   => $id,
				),
				'data'  => array( 'content' => 'Old' ),
			)
		);
		$this->assert_code( 'content_changed', $result );
		$this->assertSame( 'New text of a person', get_post( $id )->post_content );
	}
}
