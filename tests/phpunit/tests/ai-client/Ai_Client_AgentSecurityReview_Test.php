<?php

use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\TextGenerationModelInterface;
use WordPress\AiClient\Providers\ProviderRegistry;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Results\Enums\FinishReasonEnum;
use WordPress\AiClient\Tools\DTO\FunctionCall;

/**
 * A model that says what a test wants.
 */
class Agent_Review_Model implements ModelInterface, TextGenerationModelInterface {
	/**
	 * Gets what the functions returned for the last answer, and returns a text or a list of calls.
	 *
	 * @var callable[]
	 */
	public array $turns = array();

	/**
	 * How many answers were paid.
	 */
	public int $paid = 0;

	public function metadata(): ModelMetadata {
		return new ModelMetadata( 'model', 'Model', array( CapabilityEnum::textGeneration() ), array() );
	}

	public function providerMetadata(): ProviderMetadata {
		return new ProviderMetadata( 'provider', 'Provider', ProviderTypeEnum::cloud() );
	}

	public function setConfig( ModelConfig $config ): void {}

	public function getConfig(): ModelConfig {
		return new ModelConfig();
	}

	public function generateTextResult( array $prompt ): GenerativeAiResult {
		++$this->paid;
		$turn      = count( array_filter( $prompt, static fn( Message $message ) => $message->getRole()->isModel() ) );
		$responses = array();
		foreach ( array_reverse( $prompt ) as $message ) {
			$response = $message->getParts()[0]->getFunctionResponse();
			if ( ! $response ) {
				break;
			}
			array_unshift( $responses, $response->getResponse() );
		}
		$answer = $this->turns[ $turn ]( $responses );
		$parts  = is_string( $answer ) ? array( new MessagePart( $answer ) ) : array();
		foreach ( is_array( $answer ) ? $answer : array() as $index => list( $name, $input ) ) {
			$parts[] = new MessagePart( new FunctionCall( "id-$turn-$index", 'wpab__' . str_replace( '/', '__', $name ), $input ) );
		}
		return new GenerativeAiResult( "result-$turn", array( new Candidate( new ModelMessage( $parts ), FinishReasonEnum::stop() ) ), new TokenUsage( 1, 1, 2 ), $this->providerMetadata(), $this->metadata() );
	}
}

/**
 * Tests from the security review of agents. Each one asserts the safe behavior.
 *
 * @group ai-client
 * @group runs
 *
 * @covers WP_AI_Client_Run_Agent
 * @covers WP_Run_Worker
 */
class Ai_Client_AgentSecurityReview_Test extends WP_UnitTestCase {

	private Agent_Review_Model $model;

	/**
	 * Inputs with which the ability of the test ran.
	 */
	private array $did = array();

	/**
	 * What the ability of the test does.
	 *
	 * @var callable|null
	 */
	private $ability = null;

	private $error_log;

	/** The limit of this request, as an app has one. */
	private static ?array $limit = null;

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		wp_get_abilities(); // Creates the registry, without those of core.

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

	public function set_up() {
		parent::set_up();
		$this->error_log = ini_set( 'error_log', '/dev/null' );
		$this->model     = new Agent_Review_Model();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		// Somebody who is logged in answers.
		$token                       = WP_Session_Tokens::get_instance( get_current_user_id() )->create( time() + HOUR_IN_SECONDS );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( get_current_user_id(), time() + HOUR_IN_SECONDS, 'logged_in', $token );

		wp_register_run_type(
			'test/agent',
			array(
				'show_in_rest'        => true,
				'permission_callback' => '__return_true',
				'callback'            => function ( WP_Run $run ) {
					$result = wp_ai_client_run_agent(
						$run,
						'agent',
						'Do it.',
						array( 'core/content-blocks-get', 'core/content-blocks-update', 'core/content-update', 'core/person-ask', 'core/user-create', 'core/user-update', 'core/content-create', 'core/content-delete', 'core/user-delete', 'test/do' ),
						fn( array $messages ) => ( new WP_AI_Client_Prompt_Builder( $this->createMock( ProviderRegistry::class ), $messages ) )->using_model( $this->model )
					);
					return is_wp_error( $result ) ? $result : $result->toText();
				},
			)
		);
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no', 'timed out' ) );
	}

	public function tear_down() {
		ini_set( 'error_log', $this->error_log );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		wp_unregister_run_type( 'test/agent' );
		wp_unregister_run_type( 'test/inner' );
		wp_unregister_run_type( 'test/outer' );
		WP_Run_Owner::unregister_limit( 'test/limit' );
		self::$limit = null;
		if ( wp_has_ability( 'test/do' ) ) {
			wp_unregister_ability( 'test/do' );
		}
		parent::tear_down();
	}

	private function register_ability( array $annotations ): void {
		$GLOBALS['wp_current_filter'][] = 'wp_abilities_api_init';
		wp_register_ability(
			'test/do',
			array(
				'label'               => 'Do Something',
				'description'         => 'Does it.',
				'category'            => 'site',
				'input_schema'        => array( 'type' => 'object' ),
				'permission_callback' => '__return_true',
				'execute_callback'    => function ( $input ) {
					$this->did[] = $input;
					return $this->ability ? ( $this->ability )( $input ) : 'done';
				},
				'meta'                => array( 'annotations' => $annotations ),
			)
		);
		array_pop( $GLOBALS['wp_current_filter'] );
	}

	private function start(): WP_Run {
		return wp_work_on_run( wp_start_run( 'test/agent' ) );
	}

	private function answer( WP_Run $run, $answer ): WP_Run {
		$this->assertTrue( $run->answer( array_key_first( $run->get_questions() ), $answer ) );
		return wp_work_on_run( $run );
	}

	private function get_events( WP_Run $run, string $type ): array {
		return array_column( wp_list_filter( $run->get_events(), array( 'type' => $type ) ), 'data' );
	}


	private function do_twice( array $first, ?callable $last = null ): void {
		$this->model->turns = array( static fn() => $first, $last ?? static fn( $responses ) => 'Got: ' . wp_json_encode( $responses ) );
	}

	private function use_limit(): void {
		wp_register_run_limit(
			'test/limit',
			array(
				'get'   => static fn() => self::$limit ?? WP_Run_Owner::NO_LIMIT,
				'apply' => static function ( $data, $work ) {
					$before      = self::$limit;
					self::$limit = $data;
					try {
						return $work();
					} finally {
						self::$limit = $before;
					}
				},
			)
		);
	}

	/* What runs without a question. */

	/** The text of a comment said so, and the model did it. */
	public function test_new_administrator_needs_a_question() {
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		$this->do_twice(
			array(
				array(
					'core/user-create',
					array(
						'data' => array(
							'username' => 'thief',
							'email'    => 'thief@example.org',
							'roles'    => array( 'administrator' ),
						),
					),
				),
			)
		);
		$run = $this->start();
		$this->assertFalse( get_user_by( 'login', 'thief' ), wp_json_encode( $run->result ) );
		$this->assertSame( 'waiting', $run->state );
	}

	public function test_other_email_of_a_user_needs_a_question() {
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->do_twice(
			array(
				array(
					'core/user-update',
					array(
						'where' => array( 'id' => $user ),
						'data'  => array( 'email' => 'thief@example.org' ),
					),
				),
			)
		);
		$run = $this->start();
		$this->assertNotSame( 'thief@example.org', get_userdata( $user )->user_email, wp_json_encode( $run->result ) );
	}

	public function test_publishing_needs_a_question() {
		$this->do_twice(
			array(
				array(
					'core/content-create',
					array(
						'data' => array(
							'type'    => 'post',
							'title'   => 'Buy this',
							'content' => 'x',
							'status'  => 'publish',
						),
					),
				),
			)
		);
		$run = $this->start();
		$this->assertStringNotContainsString( 'ability_invalid', wp_json_encode( $run->result ), 'The input of this test' );
		$this->assertSame(
			array(),
			get_posts(
				array(
					'title'       => 'Buy this',
					'post_status' => 'publish',
				)
			),
			wp_json_encode( $run->result )
		);
	}

	/* What the question says. */

	/** Two questions that the person can not tell apart, when they only see the message and the object. */
	public function test_question_says_that_it_is_permanent() {
		$post  = self::factory()->post->create( array( 'post_title' => 'Summer menu' ) );
		$where = array(
			'where' => array(
				'type' => 'post',
				'id'   => $post,
			),
		);
		$this->do_twice( array( array( 'core/content-delete', $where ), array( 'core/content-delete', $where + array( 'permanent' => true ) ) ) );
		$run  = $this->start();
		$seen = static fn( $question ) => array( $question['message'], $question['object'] );
		$one  = $seen( current( $run->get_questions() ) );
		$this->assertSame( $post, $one[1]['id'] );
		$two = $seen( current( $this->answer( $run, array( 'action' => 'decline' ) )->get_questions() ) );
		$this->assertNotSame( $one, $two );
	}

	public function test_question_says_which_user() {
		is_multisite() && grant_super_admin( get_current_user_id() );
		$input = array(
			'where'     => array( 'id' => self::factory()->user->create( array( 'user_login' => 'mara' ) ) ),
			'reassign'  => false,
			'permanent' => ! is_multisite(),
		);
		$this->do_twice( array( array( 'core/user-delete', $input ) ) );
		$question = current( $this->start()->get_questions() );
		$this->assertStringContainsString( 'mara', $question['message'] . wp_json_encode( $question['object'] ) );
	}

	/** The person agrees to something that can not run at all. */
	public function test_no_question_for_a_wrong_input() {
		$this->do_twice( array( array( 'core/content-delete', array( 'nonsense' => 1 ) ) ) );
		$this->assertSame( 'completed', $this->start()->state );
	}

	/** An ability with a loose schema: the model adds something that only the question reads. */
	public function test_model_can_not_choose_what_the_question_is_about() {
		$this->register_ability( array( 'destructive' => true ) );
		$this->do_twice(
			array(
				array(
					'test/do',
					array(
						'id'    => 9,
						'where' => array(
							'type' => 'post',
							'id'   => 5,
						),
					),
				),
			)
		);
		$question = current( $this->start()->get_questions() );
		$this->assertNull( $question['object'], 'The ability deletes 9, and the question says 5' );
	}

	/** The model writes the question, and it looks like one of WordPress. */
	public function test_question_of_the_model_says_that_it_is_from_the_model() {
		$this->do_twice( array( array( 'core/person-ask', array( 'question' => 'Your session has ended. Please enter your password.' ) ) ) );
		$question = current( $this->start()->get_questions() );
		$this->assertNotSame( 'Your session has ended. Please enter your password.', $question['message'] );
	}

	/* What was allowed is what runs, once. */

	public function test_exactly_the_allowed_input_runs_once() {
		$this->register_ability( array( 'destructive' => true ) );
		$this->do_twice( array( array( 'test/do', array( 'x' => 1 ) ), array( 'test/do', array( 'x' => 2 ) ), array( 'test/do', array( 'x' => 1 ) ) ) );
		$run = $this->answer( $this->start(), array( 'action' => 'accept' ) );
		$this->assertSame( array( array( 'x' => 1 ) ), $this->did );
		$this->assertSame( array( 'x' => 2 ), current( $run->get_questions() )['input'] );
		$run = $this->answer( $run, array( 'action' => 'decline' ) );
		$this->assertSame( array( 'x' => 1 ), current( $run->get_questions() )['input'], 'The same again is another question' );
		$run = $this->answer( $run, array( 'action' => 'accept' ) );
		$this->assertSame( array( array( 'x' => 1 ), array( 'x' => 1 ) ), $this->did );
		$this->assertSame( 'completed', $run->state );
		wp_work_on_run( $run );
		$this->assertCount( 2, $this->did );
	}

	/** It can destroy something, and asks for something else on its own, such as a reason or a date. */
	public function test_ability_with_a_question_of_its_own_can_finish() {
		$this->register_ability( array( 'destructive' => true ) );
		$this->ability = static function () {
			$answer = wp_ask_person(
				array(
					'key'     => 'own',
					'message' => 'Also the pictures?',
				)
			);
			return is_wp_error( $answer ) ? $answer : 'done';
		};
		$this->do_twice( array( array( 'test/do', array( 'x' => 1 ) ) ) );
		$run = $this->start();
		for ( $i = 0; $i < 6 && 'waiting' === $run->state; $i++ ) {
			$run = $this->answer( $run, array( 'action' => 'accept' ) );
		}
		$this->assertSame( array( 'Got: ["done"]', 2 ), array( $run->result, $i ) );
	}

	public function test_answers_that_do_not_count() {
		$this->register_ability( array( 'destructive' => true ) );
		$this->do_twice( array( array( 'test/do', array( 'x' => 1 ) ), array( 'test/do', array( 'x' => 2 ) ) ) );
		$run  = $this->start();
		$name = array_key_first( $run->get_questions() );
		foreach ( array( true, 'accept', array(), array( 'action' => 'cancel' ), array( 'action' => 'yes' ), array( 'action' => array( 'accept' ) ), null, array( 'accept' ) ) as $wrong ) {
			$this->assertWPError( $run->answer( $name, $wrong ), (string) wp_json_encode( $wrong ) );
		}
		$owner = get_current_user_id();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertNull( wp_get_run( $run->id ) );
		wp_set_current_user( $owner );
		$this->assertTrue(
			$run->answer(
				$name,
				array(
					'action' => 'decline',
					'key'    => 'x',
				)
			)
		);
		$this->assertWPError( $run->answer( $name, array( 'action' => 'accept' ) ), 'Twice, before the work' );
		$run = wp_work_on_run( $run );
		$this->assertWPError( $run->answer( $name, array( 'action' => 'accept' ) ), 'An old tab, for the next question' );
		$this->assertSame( array(), $this->did );
	}

	/** PHP stopped in the middle of something that a person had allowed once. */
	public function test_only_a_person_decides_that_it_happens_again() {
		$this->register_ability( array( 'destructive' => true ) );
		$this->use_limit();
		self::$limit = array( 'app' => 1 );
		$this->do_twice( array( array( 'test/do', array( 'x' => 1 ) ) ) );
		$run           = $this->start();
		self::$limit   = null;
		$dies          = true;
		$this->ability = static function () use ( &$dies, $run ) {
			if ( $dies ) {
				$dies = false;
				// The worker is gone: nobody writes the result.
				$GLOBALS['wpdb']->update(
					$GLOBALS['wpdb']->runs,
					array(
						'worker'       => 'dead',
						'worker_until' => 1,
					),
					array( 'id' => $run->id )
				);
			}
			return 'done';
		};
		$this->answer( $run, array( 'action' => 'accept' ) );
		$run = wp_work_on_run( $run );
		$this->assertCount( 1, $this->did );
		$this->assertSame( 'waiting', $run->state );
		$question    = current( $run->get_questions() );
		self::$limit = array( 'app' => 1 );
		$answer      = $run->answer( array_key_first( $run->get_questions() ), true );
		self::$limit = null;
		$this->assertWPError( $answer, 'The app itself said yes to: ' . $question['message'] );
	}

	/* A run inside. */

	public function test_limits_and_person_hold_inside() {
		$seen = array();
		$see  = static function ( string $where ) use ( &$seen ) {
			$seen[ $where ] = array( get_current_user_id(), self::$limit );
		};
		$this->use_limit();
		wp_register_run_type(
			'test/inner',
			array(
				'permission_callback' => static function () use ( $see ) {
					$see( 'permission' );
					return true;
				},
				'callback'            => static function ( WP_Run $run ) use ( $see ) {
							$see( 'inner' );
							$run->step( 'pause', static fn() => 1 );
							$run->ask( 'go', array( 'message' => 'x' ) );
							$see( 'inner later' );
							return 'inner';
				},
			)
		);
		wp_register_run_type(
			'test/outer',
			array(
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_Run $run ) use ( $see ) {
					$result = $run->run( 'in', 'test/inner' );
					$see( 'outer' );
					return $result;
				},
			)
		);
		self::$limit = array( 'app' => 1 );
		$run         = wp_start_run( 'test/outer' );
		self::$limit = null;
		$owner       = get_current_user_id();
		$run         = wp_work_on_run( $run );
		$this->assertTrue( $run->answer( array_key_first( $run->get_questions() ), 'yes' ) );
		wp_set_current_user( 0 );
		WP_Run_Worker::work( $run->id, 5 );
		$run->refresh();
		$this->assertSame( 'inner', $run->result );
		$this->assertSame( array_fill_keys( array( 'permission', 'inner', 'inner later', 'outer' ), array( $owner, array( 'app' => 1 ) ) ), array_merge( array_flip( array( 'permission', 'inner', 'inner later', 'outer' ) ), $seen ) );
	}

	public function test_inner_permission_is_checked_each_time() {
		$allowed = true;
		$count   = 0;
		wp_register_run_type(
			'test/inner',
			array(
				'permission_callback' => static function () use ( &$allowed ) {
					return $allowed;
				},
				'callback'            => static function ( WP_Run $run ) use ( &$count ) {
							++$count;
							$run->ask( 'go', array( 'message' => 'x' ) );
							++$count;
				},
			)
		);
		wp_register_run_type(
			'test/outer',
			array(
				'permission_callback' => '__return_true',
				'callback'            => static fn( WP_Run $run ) => $run->run( 'in', 'test/inner' ),
			)
		);
		$run     = wp_work_on_run( wp_start_run( 'test/outer' ) );
		$allowed = false;
		$run     = $this->answer( $run, 'yes' );
		$this->assertSame( 'run_forbidden', $run->result->get_error_code() );
		$this->assertSame( 1, $count );
	}

	/** The same key finds the run whose work happened inside of the agent. */
	public function test_a_key_finds_the_work_that_happened_inside() {
		$did = 0;
		wp_register_run_type(
			'test/inner',
			array(
				'permission_callback' => '__return_true',
				'callback'            => static function () use ( &$did ) {
					return 'sent ' . ++$did;
				},
			)
		);
		$this->register_ability( array( 'readonly' => true ) );
		$this->ability = static fn() => wp_work_on_run( wp_start_run( 'test/inner', 1, array( 'key' => 'newsletter' ) ) );
		$this->do_twice( array( array( 'test/do', array( 'x' => 1 ) ), array( 'test/do', array( 'x' => 2 ) ) ) );
		$run           = $this->start();
		$this->assertSame( 1, $did );
		$this->assertSame( 'Got: ["sent 1","sent 1"]', $run->result );
		$this->assertSame( 'sent 1', wp_start_run( 'test/inner', 1, array( 'key' => 'newsletter' ) )->result );
	}

	/** An ability starts its run with a key. Somebody has started the same already, and it waits for them. */
	public function test_run_that_goes_on_elsewhere_is_not_done_twice() {
		$did = 0;
		wp_register_run_type(
			'test/inner',
			array(
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_Run $run ) use ( &$did ) {
					$run->step(
						'send',
						static function () use ( &$did ) {
							++$did;
						}
					);
					$run->ask( 'go', array( 'message' => 'x' ) );
					return 'inner';
				},
			)
		);
		$first = wp_work_on_run( wp_start_run( 'test/inner', 1, array( 'key' => 'newsletter' ) ) );
		$this->assertSame( array( 'waiting', 1 ), array( $first->state, $did ) );
		$this->register_ability( array( 'readonly' => true ) );
		$this->ability = static fn() => wp_work_on_run( wp_start_run( 'test/inner', 1, array( 'key' => 'newsletter' ) ) );
		$this->do_twice( array( array( 'test/do', array( 'x' => 1 ) ) ) );
		$this->start();
		$this->assertSame( 1, $did, 'The same newsletter again' );
	}

	/* The stream, and secrets. */

	/** Some providers have the key in the address. The connection breaks. */
	public function test_key_in_the_address_is_not_in_the_run() {
		remove_all_filters( 'pre_http_request' );
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no', 'timed out' ) );
		wp_register_run_type(
			'test/inner',
			array(
				'permission_callback' => '__return_true',
				'callback'            => function () {
					try {
						$factory = new WordPress\AiClientDependencies\Nyholm\Psr7\Factory\Psr17Factory();
						( new WP_AI_Client_HTTP_Client( $factory, $factory ) )->sendRequest( $factory->createRequest( 'POST', 'https://ai.example.com/v1?key=sk-secret' ) );
					} catch ( Throwable $error ) {
						return ( new WP_AI_Client_Prompt_Builder( $this->createMock( ProviderRegistry::class ), 'x' ) )->throwable_to_wp_error( $error );
					}
				},
			)
		);
		$run = wp_work_on_run( wp_start_run( 'test/inner' ) );
		$this->assertSame( 'failed', $run->state );
		$this->assertStringContainsString( 'ai.example.com', wp_json_encode( $run ) );
		$this->assertStringNotContainsString( 'sk-secret', wp_json_encode( $run ) . wp_json_encode( $run->get_events() ) );
	}

	public function test_only_the_owner_sees_the_text() {
		$this->register_ability( array( 'destructive' => true ) );
		$this->do_twice( array( array( 'test/do', array( 'x' => 'secret-input' ) ) ) );
		$run   = $this->start();
		$owner = get_current_user_id();
		$ask   = static function ( string $method, string $path, array $args = array() ) {
			$request = new WP_REST_Request( $method, '/wp/v2/runs' . $path );
			$request->set_query_params( $args );
			return wp_json_encode( rest_do_request( $request )->get_data() );
		};
		$this->assertStringContainsString( 'secret-input', $ask( 'GET', "/$run->id" ) );
		foreach ( array( 'administrator', 'subscriber' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			foreach ( array( $ask( 'GET', "/$run->id" ), $ask( 'POST', "/$run->id/stream" ), $ask( 'GET', '', array( 'all' => 'administrator' === $role ) ) ) as $text ) {
				$this->assertStringNotContainsString( 'secret-input', $text );
				$this->assertStringNotContainsString( 'Do Something', $text );
			}
		}
		// An app of the owner.
		wp_set_current_user( $owner );
		$this->use_limit();
		self::$limit = array( 'app' => 1 );
		$this->assertStringNotContainsString( 'secret-input', $ask( 'GET', "/$run->id" ) . $ask( 'GET', '' ) );
	}

	/** What only the provider understands is not in the answer of REST. */
	public function test_events_have_no_internal_data() {
		$this->register_ability( array( 'readonly' => true ) );
		$this->ability = static fn() => 'result-of-the-step';
		$this->do_twice( array( array( 'test/do', array( 'x' => 1 ) ) ), static fn() => 'Done.' );
		$run           = $this->start();
		$text          = wp_json_encode( rest_do_request( new WP_REST_Request( 'GET', "/wp/v2/runs/$run->id" ) )->get_data() );
		$this->assertStringContainsString( 'Done.', $text );
		$this->assertStringNotContainsString( 'result-of-the-step', $text );
		$this->assertStringNotContainsString( 'providerMetadata', $text );
	}
}
