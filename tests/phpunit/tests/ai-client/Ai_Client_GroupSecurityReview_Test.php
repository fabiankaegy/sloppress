<?php
/**
 * Tests from the security review of a question about several things.
 *
 * @package WordPress
 * @subpackage AI
 */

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
if ( ! class_exists( 'Agent_Group_Model' ) ) :
	class Agent_Group_Model implements ModelInterface, TextGenerationModelInterface {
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

endif;

/**
 * Tests from the security review of a question about several things. Each one asserts the safe behavior.
 *
 * @group ai-client
 * @group runs
 */
class Ai_Client_GroupSecurityReview_Test extends WP_UnitTestCase {

	private Agent_Group_Model $model;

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
		$this->model     = new Agent_Group_Model();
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
						array_keys( wp_get_abilities() ),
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


	private function call_once( string $name, array $input ): WP_Run {
		$this->do_twice( array( array( $name, $input ) ) );
		return $this->start();
	}

	private function post( string $status = 'publish', string $content = "<!-- wp:paragraph -->\n<p>Call us at 555.</p>\n<!-- /wp:paragraph -->" ): int {
		return self::factory()->post->create(
			array(
				'post_title'   => 'Summer menu',
				'post_status'  => $status,
				'post_content' => $content,
				'post_date'    => '2020-01-01 00:00:00',
			)
		);
	}

	private static function where( int $id, string $type = 'post' ): array {
		return array( 'where' => compact( 'type', 'id' ) );
	}

	private static function text( int $id, string $find, string $replace ): array {
		return array(
			'core/content-blocks-update',
			self::where( $id ) + array(
				'edits' => array(
					array(
						'action'  => 'replace',
						'find'    => $find,
						'replace' => $replace,
					),
				),
			),
		);
	}

	private function choose( WP_Run $run, array $ids ): WP_Run {
		return $this->answer(
			$run,
			array(
				'action'  => 'accept',
				'content' => array( 'items' => $ids ),
			)
		);
	}

	private function question( WP_Run $run ): array {
		$questions = $run->get_questions();
		return $questions ? reset( $questions ) : array();
	}

	/** R1: a line that the person left out does not run in the next step, because another line for the same page had a yes. */
	public function test_r1_a_line_that_was_left_out_stays_out() {
		$id                 = $this->post( 'publish', "<!-- wp:paragraph -->\n<p>Call us at 555. Open at nine.</p>\n<!-- /wp:paragraph -->" );
		$bad                = self::text( $id, 'nine', 'never' );
		$this->model->turns = array( static fn() => array( self::text( $id, '555', '556' ), $bad ), static fn() => array( $bad ), static fn( $responses ) => 'Got: ' . wp_json_encode( $responses ) );
		$run                = $this->start();
		$this->assertCount( 2, $this->question( $run )['items'], wp_json_encode( $run ) );
		$run = $this->choose( $run, array( '0' ) );
		$this->assertStringContainsString( '556', get_post( $id )->post_content );
		$this->assertStringNotContainsString( 'never', get_post( $id )->post_content, 'It ran, and the person had left it out. The run is ' . $run->state );
	}

	/** Holds: the line stays out in the same step. */
	public function test_a_line_that_was_left_out_does_not_run() {
		$id  = $this->post( 'publish', "<!-- wp:paragraph -->\n<p>Call us at 555. Open at nine.</p>\n<!-- /wp:paragraph -->" );
		$two = $this->post();
		$this->do_twice( array( self::text( $id, '555', '556' ), self::text( $id, 'nine', 'never' ), self::text( $two, '555', '557' ) ) );
		$run = $this->choose( $this->start(), array( '0' ) );
		$this->assertStringNotContainsString( 'never', get_post( $id )->post_content );
		$this->assertStringNotContainsString( '557', get_post( $two )->post_content );
		$this->assertSame( 'completed', $run->state );
	}

	/** Holds: what always needs a person, and an ability without a mark that destroys something, are no line. */
	public function test_what_is_no_line() {
		$this->register_ability( array( 'destructive' => true ) );
		$a = $this->post();
		$b = $this->post();
		$c = $this->post();
		$this->do_twice(
			array(
				array( 'core/content-delete', self::where( $a ) ),
				array( 'core/content-delete', self::where( $b ) ),
				array( 'core/content-delete', self::where( $c ) + array( 'permanent' => true ) ),
				array(
					'core/user-create',
					array(
						'data' => array(
							'username' => 'mara',
							'email'    => 'mara@example.org',
							'roles'    => array( 'administrator' ),
						),
					),
				),
				array( 'test/do', array( 'x' => 1 ) ),
			)
		);
		$run = $this->start();
		$this->assertSame( array( '0', '1' ), array_column( $this->question( $run )['items'], 'id' ) );
		$run = $this->choose( $run, array( '0', '1' ) );
		$this->assertSame( 'waiting', $run->state );
		$this->assertNotNull( get_post( $c ) );
		$this->assertStringContainsString( 'for good', $this->question( $run )['message'] );
		$this->assertFalse( username_exists( 'mara' ) );
		$this->assertSame( array(), $this->did );
	}

	/** Holds: an ability that always needs a person does not get into the list with a question of its own. */
	public function test_the_mark_of_a_question_does_not_beat_the_one_of_the_ability() {
		$this->register_ability( array( 'destructive' => true ) );
		$this->ability = static function ( $input ) {
			$answer = wp_ask_person(
				array(
					'key'           => 'own-' . $input['x'],
					'message'       => "Delete all orders of {$input['x']} for good?",
					'can_group'     => true,
					'fields'        => array( 'why' => array( 'type' => 'string' ) ),
					'required'      => array( 'why' ),
					'is_from_model' => true,
				)
			);
			return is_wp_error( $answer ) ? $answer : 'done';
		};
		$this->do_twice( array( array( 'test/do', array( 'x' => 1 ) ), array( 'test/do', array( 'x' => 2 ) ) ) );
		$run = $this->start();
		for ( $i = 0; $i < 4; $i++ ) {
			$question = $this->question( $run );
			$this->assertNotEmpty( $question, "Question $i" );
			$this->assertArrayNotHasKey( 'items', $question );
			$run = $this->answer( $run, array( 'action' => 'accept' ) + ( empty( (array) ( $question['fields'] ?? array() ) ) ? array() : array( 'content' => array( 'why' => 'x' ) ) ) );
		}
		$this->assertSame( 'completed', $run->state );
	}

	/** Holds: the first call changes what the second one was asked for, and the second one asks again. */
	public function test_the_second_call_is_about_something_else_by_then() {
		$id = $this->post( 'draft' );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_modified_gmt' => '2020-01-01 00:00:00' ), array( 'ID' => $id ) );
		clean_post_cache( $id );
		$other = $this->post();
		$this->do_twice(
			array(
				array(
					'core/content-update',
					self::where( $id ) + array(
						'data' => array(
							'status' => 'publish',
							'title'  => 'Cheap watches',
						),
					),
				),
				array( 'core/content-delete', self::where( $id ) ),
				array( 'core/content-delete', self::where( $other ) ),
			)
		);
		$run = $this->choose( $this->start(), array( '0', '1', '2' ) );
		$this->assertSame( 'waiting', $run->state );
		$this->assertStringContainsString( 'Cheap watches', $this->question( $run )['message'] );
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	/** Holds: strange answers are no yes. */
	public function test_strange_answers() {
		$a = $this->post();
		$b = $this->post();
		$this->do_twice( array( array( 'core/content-delete', self::where( $a ) ), array( 'core/content-delete', self::where( $b ) ) ) );
		$run  = $this->start();
		$name = array_key_first( $run->get_questions() );
		foreach ( array(
			true,
			array( 'action' => 'accept' ),
			array(
				'action'  => 'accept',
				'content' => array( 'items' => array() ),
			),
			array(
				'action'  => 'accept',
				'content' => array( 'items' => array( '7' ) ),
			),
			array(
				'action'  => 'accept',
				'content' => array( 'items' => 'all' ),
			),
		) as $answer ) {
			$this->assertWPError( $run->answer( $name, $answer ), wp_json_encode( $answer ) );
		}
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$this->assertWPError(
			$run->answer(
				$name,
				array(
					'action'  => 'accept',
					'content' => array( 'items' => array( '0' ) ),
				)
			),
			'Without a browser.'
		);
		$this->assertSame( array( 'publish', 'publish' ), array( get_post_status( $a ), get_post_status( $b ) ) );
	}
}
