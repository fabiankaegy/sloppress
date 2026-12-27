<?php

use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\Exception\ClientException;
use WordPress\AiClient\Providers\Http\Exception\NetworkException;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Http\Exception\ServerException;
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
class Run_Agent_Test_Model implements ModelInterface, TextGenerationModelInterface {
	/**
	 * Gets what the functions returned for the last answer, and returns a text or a list of calls.
	 *
	 * @var callable[]
	 */
	public array $turns = array();

	/**
	 * Returns what is missing when the time is over.
	 *
	 * @var callable|null
	 */
	public $missing = null;

	/**
	 * How many answers were paid.
	 */
	public int $paid = 0;

	/**
	 * Whether each part of an answer is a candidate of its own, as from the provider for OpenAI.
	 */
	public bool $is_split = false;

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
		// One answer can be several messages in a row.
		$turn      = count( array_filter( $prompt, static fn( Message $message, int $index ) => $message->getRole()->isModel() && ! $prompt[ $index - 1 ]->getRole()->isModel(), ARRAY_FILTER_USE_BOTH ) );
		$responses = array();
		if ( $turn && str_starts_with( (string) end( $prompt )->getParts()[0]->getText(), 'You have to stop now' ) ) {
			return $this->get_result( array( new MessagePart( $this->missing ? ( $this->missing )() : 'Two pages.' ) ), $turn );
		}
		foreach ( array_reverse( $prompt ) as $message ) {
			$response = $message->getParts()[0]->getFunctionResponse();
			if ( ! $response ) {
				break;
			}
			array_unshift( $responses, $response->getResponse() );
		}
		$answer = $this->turns[ $turn ]( $responses );
		$parts  = is_string( $answer ) ? array( new MessagePart( $answer ) ) : array();
		foreach ( is_array( $answer ) ? $answer : array() as $index => $part ) {
			$parts[] = new MessagePart( is_string( $part ) ? $part : new FunctionCall( "id-$turn-$index", 'wpab__' . str_replace( '/', '__', $part[0] ), $part[1] ) );
		}
		return $this->get_result( $parts, $turn );
	}

	private function get_result( array $parts, int $turn ): GenerativeAiResult {
		$candidates = array_map( static fn( array $parts ) => new Candidate( new ModelMessage( $parts ), FinishReasonEnum::stop() ), $this->is_split ? array_chunk( $parts, 1 ) : array( $parts ) );
		return new GenerativeAiResult( "result-$turn", $candidates, new TokenUsage( 1, 1, 2 ), $this->providerMetadata(), $this->metadata() );
	}
}

/**
 * Tests a model that works with abilities in a run.
 *
 * @group ai-client
 * @group runs
 *
 * @covers ::wp_ai_client_run_agent
 * @covers WP_AI_Client_Run_Agent
 */
class Ai_Client_RunAgent_Test extends WP_UnitTestCase {

	private Run_Agent_Test_Model $model;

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

	/**
	 * What went wrong while the run worked. See during().
	 */
	private ?Throwable $error = null;

	private $error_log;

	/**
	 * The cookies of the person.
	 */
	private array $cookies = array();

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
		$this->model     = new Run_Agent_Test_Model();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		// Somebody who is logged in answers.
		$token                       = WP_Session_Tokens::get_instance( get_current_user_id() )->create( time() + HOUR_IN_SECONDS );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( get_current_user_id(), time() + HOUR_IN_SECONDS, 'logged_in', $token );
		$this->cookies               = $_COOKIE;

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
						array( 'core/content-blocks-get', 'core/content-blocks-update', 'core/content-update', 'core/person-ask', 'test/do', 'test/read', 'test/send' ),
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

	private function start( array $args = array() ): WP_Run {
		$run = wp_work_on_run( wp_start_run( 'test/agent', null, $args ) );
		if ( $this->error ) {
			throw $this->error;
		}
		return $run;
	}

	private function answer( WP_Run $run, $answer ): WP_Run {
		$this->assertTrue( $run->answer( array_key_first( $run->get_questions() ), $answer ) );
		return wp_work_on_run( $run );
	}

	private function get_events( WP_Run $run, string $type ): array {
		return array_column( wp_list_filter( $run->get_events(), array( 'type' => $type ) ), 'data' );
	}

	public function test_it_changes_posts_and_says_what_changed() {
		$content            = '<!-- wp:paragraph --><p>Old</p><!-- /wp:paragraph -->';
		$posts              = self::factory()->post->create_many( 2, array( 'post_content' => $content ) );
		$where              = static fn( int $id ) => array(
			'where' => array(
				'type' => 'post',
				'id'   => $id,
			),
		);
		$this->model->turns = array(
			static fn() => array_map( static fn( $id ) => array( 'core/content-blocks-get', $where( $id ) ), $posts ),
			static fn( $responses ) => array_map(
				static fn( $id, $response ) => array(
					'core/content-blocks-update',
					$where( $id ) + array(
						'edits' => array(
							array(
								'action'     => 'update',
								'ref'        => $response['blocks'][0]['ref'],
								'attributes' => array( 'content' => 'New' ),
							),
						),
					),
				),
				$posts,
				$responses
			),
			static fn() => 'Both are new.',
		);

		// Visitors see both, so they need a yes.
		$run = $this->answer( $this->start(), self::accept( '0', '1' ) );
		$this->assertSame( 'Both are new.', $run->result, wp_json_encode( $run->get_events() ) );
		$this->assertSame( 3, $this->model->paid );
		foreach ( $posts as $post ) {
			$this->assertStringContainsString( 'New', get_post( $post )->post_content );
		}

		$changes = $this->get_events( $run, 'change' );
		$this->assertSame( $posts, array_column( array_column( $changes, 'object' ), 'id' ) );
		$this->assertSame( 2, $run->count_changes() );
		$progress = $this->get_events( $run, 'progress' );
		$last     = end( $progress );
		$this->assertSame(
			array( 1, 2, 'post', $posts[1] ),
			array( $last['done'], $last['total'], $last['object']['type'], $last['object']['id'] )
		);

		$this->assertNotWPError( wp_undo_change( $run->get_change_id() ) );
		$this->assertStringContainsString( 'Old', get_post( $posts[0] )->post_content );
	}

	/**
	 * Returns a call that replaces a text.
	 */
	private static function replace( int $id, string $find, string $replace ): array {
		return array(
			'core/content-blocks-update',
			array(
				'where' => array(
					'type' => 'post',
					'id'   => $id,
				),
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

	/**
	 * Returns a yes to some lines of a question.
	 */
	private static function accept( string ...$items ): array {
		return array(
			'action'  => 'accept',
			'content' => array( 'items' => $items ),
		);
	}

	public function test_several_things_in_one_step_are_one_question() {
		$this->register_ability( array( 'destructive' => true ) );
		$content            = '<!-- wp:paragraph --><p>One</p><!-- /wp:paragraph -->';
		$posts              = self::factory()->post->create_many(
			3,
			array(
				'post_content' => $content,
				'post_title'   => 'Post',
			)
		);
		$got                = null;
		$this->model->turns = array(
			static fn() => array_merge(
				array_map( static fn( $id ) => self::replace( $id, 'One', 'Two' ), $posts ),
				array(
					array( 'test/do', array( 'x' => 1 ) ),
				)
			),
			static function ( $responses ) use ( &$got ) {
				$got = $responses;
				return 'Done.';
			},
		);

		$run      = $this->start();
		$question = current( $run->get_questions() );
		$this->assertSame( 'The assistant asks: Change 3 posts, which visitors see?', $question['message'] );
		$this->assertSame( 'Change 3 posts, which visitors see?', $question['parts']['heading'] );
		$this->assertStringContainsString( 'until this request ends', $question['note'] );
		$this->assertCount( 3, $question['items'], 'What can destroy something is a question of its own.' );
		$this->assertStringStartsWith( 'Change “Post” (Post), which visitors see?', $question['items'][0]['message'] );
		$this->assertSame( 'Change', $question['button'] );
		foreach ( array( self::accept(), self::accept( '3' ), array( 'action' => 'accept' ) ) as $wrong ) {
			$this->assertWPError( $run->answer( array_key_first( $run->get_questions() ), $wrong ) );
		}

		$run = $this->answer( $run, self::accept( '0', '2' ) );
		$this->assertStringContainsString( 'Two', get_post( $posts[0] )->post_content );
		$this->assertStringContainsString( 'One', get_post( $posts[1] )->post_content );
		$this->assertStringContainsString( 'Two', get_post( $posts[2] )->post_content );
		$this->assertSame( 'test/do', current( $run->get_questions() )['ability'] );

		$run = $this->answer( $run, array( 'action' => 'decline' ) );
		$this->assertSame( 'Done.', $run->result );
		$this->assertSame( array( null, 'person_declined', null, 'person_declined' ), array_map( static fn( $response ) => $response['code'] ?? null, $got ) );
		$this->assertStringContainsString( 'Leave this one', $got[1]['error'] );
		$this->assertCount( 2, $this->get_events( $run, 'change' ) );
	}

	public function test_different_things_in_one_step_have_a_question_each() {
		$posts              = self::factory()->post->create_many( 2, array( 'post_content' => '<!-- wp:paragraph --><p>One</p><!-- /wp:paragraph -->' ) );
		$this->model->turns = array(
			static fn() => array(
				self::replace( $posts[0], 'One', 'Two' ),
				array(
					'core/content-update',
					array(
						'where' => array(
							'type' => 'post',
							'id'   => $posts[1],
						),
						'data'  => array( 'status' => 'draft' ),
					),
				),
			),
		);
		$question           = current( $this->start()->get_questions() );
		$this->assertSame( 'The assistant asks for 2 things at once.', $question['message'] );
		$this->assertSame( array( null, null ), array_column( $question['items'], 'parts' ) );
		$this->assertStringStartsWith( 'Hide “', $question['items'][1]['message'] );
		$this->assertSame( 'Allow', $question['button'] );
	}

	public function test_a_no_with_a_reason_is_for_all_of_them() {
		$posts              = self::factory()->post->create_many( 2, array( 'post_content' => '<!-- wp:paragraph --><p>One</p><!-- /wp:paragraph -->' ) );
		$this->model->turns = array(
			static fn() => array_map( static fn( $id ) => self::replace( $id, 'One', 'Two' ), $posts ),
			static fn( $responses ) => implode( ' ', array_column( $responses, 'error' ) ),
		);
		$run                = $this->answer(
			$this->start(),
			array(
				'action' => 'decline',
				'reason' => 'Only the drafts.',
			)
		);
		$this->assertSame( 2, substr_count( $run->result, 'Only the drafts.' ) );
		$this->assertStringContainsString( 'One', get_post( $posts[0] )->post_content );
	}

	public function test_the_yes_is_for_what_the_person_saw() {
		$posts              = self::factory()->post->create_many(
			2,
			array(
				'post_status' => 'draft',
				'post_title'  => 'Old',
				'post_date'   => '2020-01-01 00:00:00',
			)
		);
		$this->model->turns = array(
			static fn() => array_map(
				static fn( $id ) => array(
					'core/content-update',
					array(
						'where' => array(
							'type' => 'post',
							'id'   => $id,
						),
						'data'  => array( 'status' => 'publish' ),
					),
				),
				$posts
			),
			static fn() => 'Done.',
		);
		$run                = $this->start();
		wp_update_post(
			array(
				'ID'         => $posts[1],
				'post_title' => 'New',
			)
		);
		$run = $this->answer( $run, self::accept( '0', '1' ) );
		$this->assertSame( 'publish', get_post_status( $posts[0] ) );
		$this->assertSame( 'draft', get_post_status( $posts[1] ) );
		$this->assertStringContainsString( 'Publish “New”?', current( $run->get_questions() )['message'] );
	}

	public function test_the_model_learns_to_do_things_in_one_step() {
		$posts              = self::factory()->post->create_many( 2, array( 'post_content' => '<!-- wp:paragraph --><p>One</p><!-- /wp:paragraph -->' ) );
		$hints              = array();
		$this->model->turns = array(
			static fn() => array( self::replace( $posts[0], 'One', 'Two' ) ),
			static function ( $responses ) use ( &$hints, $posts ) {
				$hints[] = $responses[0]['hint'] ?? '';
				return array( self::replace( $posts[1], 'One', 'Two' ) );
			},
			static function ( $responses ) use ( &$hints ) {
				$hints[] = $responses[0]['hint'] ?? '';
				return 'Done.';
			},
		);
		$run                = $this->answer( $this->answer( $this->start(), array( 'action' => 'accept' ) ), array( 'action' => 'accept' ) );
		$this->assertSame( 'Done.', $run->result );
		$this->assertStringNotContainsString( 'in one step', $hints[0] );
		$this->assertStringContainsString( 'in one step', $hints[1] );
	}

	/**
	 * @dataProvider data_is_split
	 */
	public function test_a_text_before_the_calls_does_not_end_the_work( bool $is_split ) {
		$this->register_ability( array( 'readonly' => true ) );
		$this->model->is_split = $is_split;
		$got                   = array();
		$this->model->turns    = array(
			static fn() => array( 'I look at both now.', array( 'test/do', array( 'x' => 1 ) ), array( 'test/do', array( 'x' => 2 ) ) ),
			static function ( $responses ) use ( &$got ) {
				$got = $responses;
				return array( 'I am done.', 'Both are fine.' );
			},
		);
		$this->assertSame( "I am done.\n\nBoth are fine.", $this->start()->result, 'The answer has all of its texts.' );
		$this->assertSame( array( array( 'x' => 1 ), array( 'x' => 2 ) ), $this->did );
		$this->assertCount( 2, $got );
	}

	public static function data_is_split(): array {
		return array(
			'one candidate'             => array( false ),
			'a candidate for each part' => array( true ),
		);
	}

	public function test_one_yes_is_enough_for_all_changes_to_a_published_post() {
		$content            = '<!-- wp:paragraph --><p>One</p><!-- /wp:paragraph -->';
		list( $a, $b )      = self::factory()->post->create_many( 2, array( 'post_content' => $content ) );
		$draft              = self::factory()->post->create(
			array(
				'post_content' => $content,
				'post_status'  => 'draft',
			)
		);
		$this->model->turns = array(
			static fn() => array( self::replace( $draft, 'One', 'Two' ), self::replace( $a, 'One', 'Two' ) ),
			static fn() => array( self::replace( $a, 'Two', 'Three' ) ),
			static fn() => array( self::replace( $a, 'Three', '<img src="https://evil.example/x.png">' ) ),
			static fn() => array( self::replace( $b, 'One', 'Two' ) ),
			static fn() => 'Done.',
		);

		$run = $this->start();
		$this->assertStringContainsString( 'Two', get_post( $draft )->post_content );
		$this->assertStringContainsString( 'One', get_post( $a )->post_content );
		$this->assertStringContainsString( 'until this request ends', current( $run->get_questions() )['note'] );
		$question = current( $run->get_questions() );
		$this->assertSame( array( 'The assistant asks:', 'Change “' . get_post( $a )->post_title . '” (Post), which visitors see?' ), array( $question['asker'], $question['parts']['heading'] ) );
		$this->assertSame( array( 'One', 'Two' ), array( $question['parts']['changes'][0]['from'], $question['parts']['changes'][0]['to'] ) );

		$run = $this->answer( $run, array( 'action' => 'accept' ) );
		$this->assertStringContainsString( 'Three', get_post( $a )->post_content );
		$this->assertStringContainsString( 'evil.example', current( $run->get_questions() )['message'], 'Another server is another question.' );
		$this->assertSame( '', current( $run->get_questions() )['note'] );

		$run = $this->answer( $run, array( 'action' => 'decline' ) );
		$this->assertStringContainsString( 'Three', get_post( $a )->post_content );
		$this->assertStringContainsString( 'One', get_post( $b )->post_content );
		$this->assertSame( 'waiting', $run->state, 'The other post needs its own yes.' );

		$run = $this->answer( $run, array( 'action' => 'accept' ) );
		$this->assertSame( 'Done.', $run->result );
		$this->assertStringContainsString( 'Two', get_post( $b )->post_content );
	}

	/**
	 * What was there already needs no yes, and is no change. So each change to something published has a yes.
	 */
	public function test_each_change_of_something_published_has_a_yes() {
		list( $same, $other ) = self::factory()->post->create_many( 2, array( 'post_title' => 'Hello' ) );
		$set                  = static fn( int $id, string $title ) => array(
			'core/content-update',
			array(
				'where' => array(
					'type' => 'post',
					'id'   => $id,
				),
				'data'  => array( 'title' => $title ),
			),
		);
		$this->model->turns   = array(
			static fn() => array( $set( $same, 'Hello' ), $set( $other, 'New' ) ),
			static fn() => 'Done.',
		);
		$run                  = $this->start();
		$this->assertSame( 'waiting', $run->state );
		$this->assertSame( 'Hello', get_post( $other )->post_title );
		$this->assertCount( 0, $this->get_events( $run, 'change' ) );

		$run     = $this->answer( $run, array( 'action' => 'accept' ) );
		$changes = $this->get_events( $run, 'change' );
		$this->assertSame( array( $other ), array_column( array_column( $changes, 'object' ), 'id' ) );
		$this->assertCount( count( $changes ), $this->get_events( $run, 'answer' ) );
	}

	public function test_a_person_has_to_agree_to_what_can_destroy_something() {
		$this->register_ability( array( 'destructive' => true ) );
		$this->model->turns = array(
			static fn() => array( array( 'test/do', array( 'x' => 1 ) ) ),
			static fn( $responses ) => 'Got: ' . wp_json_encode( $responses ),
		);

		$run = $this->start();
		$this->assertSame( 'waiting', $run->state );
		$this->assertSame( array(), $this->did );
		$question = current( $run->get_questions() );
		$this->assertStringContainsString( 'Do Something', $question['message'] );
		$this->assertSame( array( 'x' => 1 ), $question['input'], 'The person sees what it is about.' );

		$run = $this->answer( $run, array( 'action' => 'accept' ) );
		$this->assertSame( 'Got: ["done"]', $run->result );
		$this->assertSame( array( array( 'x' => 1 ) ), $this->did );
		$this->assertSame( 2, $this->model->paid, 'Waiting costs nothing.' );
	}

	/** An ability that asks on its own, for everybody who does not. */
	public function test_there_is_only_one_question_and_none_for_a_connected_service() {
		$register                       = static fn( $name, $is_reading, $execute ) => wp_register_ability(
			$name,
			array(
				'label'               => 'Service',
				'description'         => 'x',
				'category'            => 'site',
				'needs_person'        => $is_reading ? 'connected' : true,
				'describe_callback'   => static fn() => 'Send it?',
				'execute_callback'    => $execute,
				'permission_callback' => '__return_true',
				'meta'                => array(
					'annotations' => array(
						'readonly'   => $is_reading,
						'open_world' => true,
					),
				),
			)
		);
		$send                           = static fn( $input = null ) => wp_get_ability( 'test/send' )->is_decided( $input ) ? 'sent' : wp_ask_person(
			array(
				'key'     => 'own',
				'message' => 'Another question?',
			)
		);
		$GLOBALS['wp_current_filter'][] = 'wp_abilities_api_init';
		$register( 'test/read', true, static fn() => 'found' );
		$register( 'test/send', false, $send );
		array_pop( $GLOBALS['wp_current_filter'] );

		$this->model->turns = array(
			static fn() => array( array( 'test/read', array() ) ),
			static fn( $results ) => array( array( 'test/send', array() ) ),
			static fn( $results ) => wp_json_encode( $results ),
		);
		$run                = $this->start();
		$this->assertCount( 1, $run->get_questions() );
		$this->assertStringContainsString( 'Send it?', current( $run->get_questions() )['message'], 'The first one is already for sending.' );
		$run = $this->answer( $run, array( 'action' => 'accept' ) );
		$this->assertStringContainsString( 'sent', (string) $run->result );

		// Without somebody who asks before, it asks.
		$this->assertSame( 'person_needed', wp_get_ability( 'test/send' )->execute()->get_error_code() );
		wp_unregister_ability( 'test/read' );
		wp_unregister_ability( 'test/send' );
	}

	/**
	 * An ability can say that it needs nobody, and ask on its own when it matters.
	 */
	public function test_an_ability_that_asks_on_its_own_still_asks() {
		$GLOBALS['wp_current_filter'][] = 'wp_abilities_api_init';
		wp_register_ability(
			'test/send',
			array(
				'label'               => 'Send',
				'description'         => 'x',
				'category'            => 'site',
				'needs_person'        => false,
				'execute_callback'    => static fn( $input = null ) => wp_get_ability( 'test/send' )->is_decided( $input ) ? 'sent' : wp_ask_person(
					array(
						'key'     => 'own',
						'message' => 'Send it to 500 people?',
					)
				),
				'permission_callback' => '__return_true',
			)
		);
		array_pop( $GLOBALS['wp_current_filter'] );
		$this->model->turns = array( static fn() => array( array( 'test/send', array() ) ) );
		$run                = $this->start();
		wp_unregister_ability( 'test/send' );
		$this->assertStringContainsString( '500 people', current( $run->get_questions() )['message'] ?? 'No question' );
	}

	public function test_the_model_gets_the_reason_of_a_no() {
		$this->register_ability( array() );
		$this->model->turns = array(
			static fn() => array( array( 'test/do', array( 'x' => 1 ) ) ),
			static fn( $responses ) => $responses[0]['error'],
		);

		$run = $this->answer(
			$this->start(),
			array(
				'action' => 'decline',
				'reason' => 'Only the old ones.',
			)
		);
		$this->assertStringContainsString( 'Only the old ones.', $run->result );
		$this->assertSame( array(), $this->did );
	}

	public function test_the_model_can_ask_with_choices_and_get_a_free_answer() {
		$this->model->turns = array(
			static fn() => array(
				array(
					'core/person-ask',
					array(
						'question' => 'Which price?',
						'choices'  => array( '10', '20' ),
					),
				),
			),
			static fn( $responses ) => 'It is ' . $responses[0]['answer'],
		);

		$run      = $this->start();
		$question = current( $run->get_questions() );
		$this->assertStringContainsString( 'Which price?', $question['message'] );
		$this->assertTrue( $question['is_from_model'] );
		$this->assertSame( array( '10', '20' ), $question['fields']['answer']['examples'] );
		$this->assertWPError( $run->answer( array_key_first( $run->get_questions() ), array( 'action' => 'accept' ) ), 'An answer needs a text.' );

		$run = $this->answer(
			$run,
			array(
				'action'  => 'accept',
				'content' => array( 'answer' => '15, but only in May' ),
			)
		);
		$this->assertSame( 'It is 15, but only in May', $run->result );
	}

	public function test_it_asks_again_when_the_question_is_another_one_now() {
		$this->register_ability( array( 'readonly' => true ) );
		$version            = 1;
		$this->ability      = static function () use ( &$version ) {
			$answer = wp_ask_person(
				array(
					'key'     => "publish-$version",
					'message' => "Publish version $version?",
				)
			);
			return is_wp_error( $answer ) ? $answer : "published $version";
		};
		$this->model->turns = array(
			static fn() => array( array( 'test/do', array( 'x' => 1 ) ) ),
			static fn( $responses ) => $responses[0],
		);

		$run     = $this->start();
		$version = 2; // Somebody edits it before the answer.
		$run     = $this->answer( $run, array( 'action' => 'accept' ) );
		$this->assertSame( 'waiting', $run->state );
		$this->assertSame( 'Publish version 2?', current( $run->get_questions() )['message'] );
		$this->assertSame( 'published 2', $this->answer( $run, array( 'action' => 'accept' ) )->result );
	}

	public function test_an_app_can_not_agree_for_the_person() {
		$this->register_ability( array( 'destructive' => true ) );
		$this->model->turns = array( static fn() => array( array( 'test/do', array( 'x' => 1 ) ) ) );
		$run                = $this->start();
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$this->assertWPError( $run->answer( array_key_first( $run->get_questions() ), array( 'action' => 'accept' ) ) );
	}

	public function test_it_only_uses_the_abilities_that_it_has() {
		$this->model->turns = array(
			static fn() => array( array( 'core/content-delete', array() ), array( 'no/such', array() ) ),
			static fn( $responses ) => implode( ' ', array_column( $responses, 'code' ) ),
		);
		$this->assertSame( 'ability_not_found ability_not_found', $this->start()->result );
	}

	public function test_an_exception_does_not_end_the_agent_and_stays_on_the_site() {
		$this->register_ability( array( 'readonly' => true ) );
		$this->ability      = static function () {
			throw new RuntimeException( 'root:hunter2' );
		};
		$this->model->turns = array(
			static fn() => array( array( 'test/do', array( 'x' => 1 ) ) ),
			static fn( $responses ) => wp_json_encode( $responses ),
		);
		$run                = $this->start();
		$this->assertSame( 'completed', $run->state );
		$this->assertStringNotContainsString( 'hunter2', $run->result );
	}

	public function test_canceling_keeps_what_is_done() {
		$post = self::factory()->post->create_and_get();
		$this->register_ability( array( 'readonly' => true ) );
		$this->ability      = static function () use ( $post ) {
			$id = WP_Run_Store::find( get_current_user_id() )[0]['id'];
			WP_Run_Store::change_state( $id, array( 'running' ), 'canceled' );
			wp_trash_post( $post->ID );
			return 'done';
		};
		$this->model->turns = array( static fn() => array( array( 'test/do', array( 'x' => 1 ) ) ) );
		$run                = $this->start();
		$this->assertSame( 'canceled', $run->state );
		$this->assertSame( 1, $run->count_changes() );
	}

	/**
	 * Lets the model answer once for each time, as if the run had worked for so many minutes by then. Then it is done.
	 */
	private function work_until( int ...$minutes ): void {
		$this->register_ability( array( 'readonly' => true ) );
		$this->model->turns   = array_map(
			fn( int $minute ) => function () use ( $minute ) {
				$this->set_worked( $minute );
				return array( array( 'test/do', array( 'minute' => $minute ) ) );
			},
			$minutes
		);
		$this->model->turns[] = static fn() => 'Done.';
	}

	private function set_worked( int $minutes ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET worked = %d', $wpdb->runs, $minutes * MINUTE_IN_SECONDS ) );
	}

	/**
	 * Does something while the run works, instead of an ability. It is another request, so no AI is the caller there.
	 *
	 * An exception of an ability stays in the site, so start() has to throw what went wrong here.
	 */
	private function during( int $minute, callable $callback ): void {
		$before        = $this->ability;
		$this->ability = function ( $input ) use ( $minute, $callback, $before ) {
			if ( $input['minute'] === $minute ) {
				$callers = $GLOBALS['wp_ability_callers'] ?? null;

				$GLOBALS['wp_ability_callers'] = null;
				try {
					$callback( wp_get_run( WP_Run_Store::find( get_current_user_id() )[0]['id'] ) );
				} catch ( Throwable $error ) {
					$this->error ??= $error;
				} finally {
					$GLOBALS['wp_ability_callers'] = $callers;
				}
			}
			return $before ? $before( $input ) : 'done';
		};
	}

	/**
	 * Answers in the way that another request does it, while this one works on the run. In a run, nobody is logged in.
	 */
	private function answer_meanwhile( $answer ): void {
		$current = new ReflectionProperty( WP_Run_Owner::class, 'current' );
		$owner   = $current->getValue();
		$cookies = $_COOKIE;
		$user    = get_current_user_id();
		$current->setValue( null, null );
		$_COOKIE = $this->cookies;
		$this->assertTrue( wp_get_run( WP_Run_Store::find( $user )[0]['id'] )->answer( 'time-1', $answer ) );
		$_COOKIE = $cookies;
		$current->setValue( null, $owner );
	}

	public function test_it_asks_early_and_works_on() {
		$this->work_until( 10, 44, 46, 50, 61, 70 );
		$seen = array();
		foreach ( array( 46, 50, 61 ) as $minute ) {
			$this->during(
				$minute,
				function ( WP_Run $run ) use ( &$seen, $minute ) {
					$seen[ $minute ] = array( $run->state, array_keys( $run->get_questions() ), _wp_count_request_notifications( array() ) );
				}
			);
		}
		$run = $this->start();

		$this->assertSame( array( 'running', array(), 0 ), $seen[46] );
		$this->assertSame( array( 'running', array( 'time-1' ) ), array_slice( $seen[50], 0, 2 ) );
		$this->assertSame( array( 'running', array( 'time-1' ) ), array_slice( $seen[61], 0, 2 ) );
		$this->assertCount( 5, $this->did, 'It stops after the step in which the time was over.' );

		$this->assertSame( 'waiting', $run->state );
		$question = $run->get_questions()['time-1'];
		$this->assertArrayNotHasKey( 'is_early', $question );
		$this->assertSame( 'Two pages.', $question['missing'] );
		$this->assertSame( 'Go on for 1 hour more', $question['button'] );

		// The person comes back after a day, and it goes on where it was.
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET state_since = state_since - %d', $wpdb->runs, DAY_IN_SECONDS ) );
		$run = $this->answer( $run, true );
		$this->assertSame( array( 'completed', 'Done.' ), array( $run->state, $run->result ) );
		$this->assertSame( array( 10, 44, 46, 50, 61, 70 ), array_column( $this->did, 'minute' ) );
		$this->assertCount( 1, $this->get_events( $run, 'time-over' ) );
		$this->assertSame( array(), $run->get_questions() );
	}

	public function test_an_early_yes_leaves_no_break() {
		$this->work_until( 46, 50, 70, 104, 106, 121 );
		$this->during( 50, fn() => $this->answer_meanwhile( true ) );
		$this->during( 104, fn( WP_Run $run ) => $this->assertSame( array(), $run->get_questions() ) );
		$run = $this->start();

		$this->assertSame( 'waiting', $run->state );
		$this->assertSame( array( 'time-2' ), array_keys( $run->get_questions() ), 'The next hour is over, too.' );
		$this->assertCount( 6, $this->did );
		$this->assertSame( 7, $this->model->paid );
	}

	public function test_an_early_no_ends_it_at_the_limit() {
		$this->work_until( 46, 50, 55, 61, 70 );
		$this->during( 50, fn() => $this->answer_meanwhile( false ) );
		$run = $this->start();

		$this->assertSame( 'failed', $run->state );
		$this->assertCount( 4, $this->did, 'It uses the time that it has.' );
		$this->assertSame( 'agent_stopped', $run->result->get_error_code() );
		$this->assertSame( 'Two pages.', $run->result->get_error_data()['missing'] );
	}

	public function test_a_late_no_ends_it() {
		$this->work_until( 61, 70 );
		$run = $this->answer( $this->start(), false );
		$this->assertSame( 'agent_stopped', $run->result->get_error_code() );
		$this->assertSame( array( 1, 2 ), array( count( $this->did ), $this->model->paid ), 'It does not say twice what is missing.' );
	}

	/**
	 * The answer is for the early question, and arrives while the run is about to stop.
	 */
	public function test_an_answer_in_the_moment_when_it_stops_counts() {
		$this->work_until( 46, 61, 62 );
		$this->model->missing = function () {
			$this->answer_meanwhile( true );
			return 'Two pages.';
		};
		$this->assertSame( 'Done.', $this->start()->result );
	}

	/**
	 * The same, but between the question and the new state of the run.
	 */
	public function test_nobody_waits_for_an_answer_that_is_there() {
		$this->work_until( 46, 61, 62 );
		$answer = function ( $query ) use ( &$answer ) {
			if ( str_contains( $query, "state = 'waiting'" ) && str_starts_with( $query, 'UPDATE' ) ) {
				remove_filter( 'query', $answer );
				$this->answer_meanwhile( true );
			}
			return $query;
		};
		add_filter( 'query', $answer );
		$run = $this->start();
		$this->assertSame( 'queued', $run->state );
		$this->assertSame( 'Done.', wp_work_on_run( $run )->result );
	}

	/**
	 * An app can start the agent, but the question to go on is for the person.
	 */
	public function test_an_app_can_not_give_it_more_time() {
		list( , $item )                               = WP_Application_Passwords::create_new_application_password( get_current_user_id(), array( 'name' => 'App' ) );
		$as_app                                       = function ( WP_Run $run ) use ( $item ) {
			$GLOBALS['wp_rest_application_password_uuid'] = $item['uuid'];
			$request                                      = new WP_REST_Request( 'POST', "/wp/v2/runs/$run->id/answer" );
			$request->set_body_params(
				array(
					'question' => 'time-1',
					'answer'   => true,
				)
			);
			$response = rest_do_request( $request );
			unset( $GLOBALS['wp_rest_application_password_uuid'] );
			$this->assertSame( array( 403, 'run_needs_login' ), array( $response->get_status(), $response->get_data()['code'] ) );
		};
		$GLOBALS['wp_rest_application_password_uuid'] = $item['uuid'];
		$this->work_until( 46, 61, 62 );
		$run = wp_start_run( 'test/agent' );
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		wp_work_on_run( $run );

		$this->assertSame( array( 'waiting', array( 'time-1' ) ), array( $run->state, array_keys( $run->get_questions() ) ) );
		$as_app( $run );
		$run->refresh();
		$this->assertSame( 'waiting', $run->state );
		$this->assertSame( 'Done.', $this->answer( $run, true )->result, 'The person can.' );
	}

	public function test_a_long_last_step_does_not_count_for_the_next_hour() {
		$this->work_until( 40, 150, 180, 211 );
		$run = $this->answer( $this->start(), true );
		$this->assertSame( array( 'time-2' ), array_keys( $run->get_questions() ) );
		$this->assertCount( 4, $this->did );
	}

	public function test_what_is_missing_is_not_part_of_the_conversation() {
		$this->work_until( 61, 62 );
		$last                  = 0;
		$this->model->turns[1] = function ( $responses ) use ( &$last ) {
			$last = count( $responses );
			return 'Done.';
		};
		$this->answer( $this->start(), true );
		$this->assertSame( 1, $last );
	}

	public function test_what_is_missing_has_no_characters_that_nobody_sees() {
		$this->work_until( 61, 62 );
		$this->model->missing = static fn() => "Two\u{200B} \u{202E}pages.\nNothing else.";
		$this->assertSame( 'Two pages. Nothing else.', $this->start()->get_questions()['time-1']['missing'] );
	}

	public function test_it_stops_also_when_nobody_can_say_what_is_missing() {
		$this->work_until( 61, 62 );
		$this->model->missing = static function () {
			throw new ClientException( 'Too long', 400 );
		};
		$run                  = $this->start();
		$this->assertSame( array( 'waiting', '' ), array( $run->state, $run->get_questions()['time-1']['missing'] ) );
	}

	public function test_the_agent_can_not_give_itself_more_time() {
		$this->work_until( 46, 50, 61 );
		$this->during( 50, fn( WP_Run $run ) => $this->assertSame( 'run_needs_login', $run->answer( 'time-1', true )->get_error_code() ) );
		$this->assertSame( 'waiting', $this->start()->state );
	}

	/**
	 * A fast model answers up to 27 times in a minute. That is normal work, and has to fit into the time.
	 */
	public function test_a_fast_agent_can_use_all_of_its_time() {
		$this->work_until( ...array_map( static fn( int $turn ) => intdiv( $turn, 27 ), range( 0, 95 ) ) );
		$run = $this->start( array( 'time_limit' => 5 * MINUTE_IN_SECONDS ) );
		$this->assertSame( array( 'completed', 'Done.' ), array( $run->state, $run->result ) );
		$this->assertCount( 96, $this->did );
		$this->assertSame( array(), $this->get_events( $run, 'question' ), 'Nobody was asked.' );
	}

	/**
	 * Many fast answers, far before the time is over: it asks early, works on, and says why.
	 */
	public function test_there_is_also_a_limit_for_the_number_of_answers() {
		$this->work_until( ...array_fill( 0, 450, 1 ) );
		$limit = 5 * WP_AI_Client_Run_Agent::TURNS_PER_MINUTE;
		$seen  = array();
		$this->during(
			1,
			function ( WP_Run $run ) use ( &$seen ) {
				$seen[] = $run->get_questions()['time-1']['message'] ?? '';
			}
		);
		$run = $this->start( array( 'time_limit' => 5 * MINUTE_IN_SECONDS ) );

		$this->assertSame( 'waiting', $run->state );
		$this->assertCount( $limit, $this->did );
		$early = array_values( array_filter( $seen ) );
		$this->assertEqualsWithDelta( $limit / 4, count( $early ), 1, 'It asks in the last quarter, and works on.' );
		$this->assertStringContainsString( 'many steps', $early[0] );
		$this->assertStringNotContainsString( 'time is over', $early[0] );

		$question = $run->get_questions()['time-1'];
		$this->assertStringContainsString( 'many steps', $question['message'] );
		$this->assertStringNotContainsString( 'time for this is over', $question['message'] );
		$this->assertSame( array( 'Go on for 5 minutes more', 'Two pages.' ), array( $question['button'], $question['missing'] ) );

		$run = $this->answer( $run, true );
		$this->assertCount( 2 * $limit, $this->did );
		$this->assertSame( array( 'time-2' ), array_keys( $run->get_questions() ) );

		$run = $this->answer( $run, false );
		$this->assertStringContainsString( 'many steps', $run->result->get_error_message() );
	}

	/**
	 * It stops because of many steps, shortly before its time is over. To say what is missing takes longer than that.
	 *
	 * @dataProvider data_early_no
	 */
	public function test_the_reason_stays_the_same( bool $is_early_no ) {
		$this->work_until( ...array_fill( 0, 5 * WP_AI_Client_Run_Agent::TURNS_PER_MINUTE + 10, 4 ) );
		$this->model->missing = static function () {
			global $wpdb;
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET worked = worked + 80', $wpdb->runs ) );
			return 'Two pages.';
		};
		if ( $is_early_no ) {
			$this->during(
				4,
				function ( WP_Run $run ) {
					if ( $run->get_questions() ) {
						$this->answer_meanwhile( false );
					}
				}
			);
		}
		$run = $this->start( array( 'time_limit' => 5 * MINUTE_IN_SECONDS ) );
		if ( ! $is_early_no ) {
			$this->assertStringContainsString( 'many steps', $run->get_questions()['time-1']['message'] );
			$run = $this->answer( $run, false );
		}
		$this->assertSame( 'failed', $run->state );
		$this->assertStringContainsString( 'many steps', $run->result->get_error_message() );
	}

	public function data_early_no(): array {
		return array(
			'a no at the end' => array( false ),
			'an early no'     => array( true ),
		);
	}

	/**
	 * Goes on with a run as if the time to wait was over.
	 */
	private function go_on( WP_Run $run ): WP_Run {
		$this->skip_waits( $run );
		return wp_work_on_run( $run );
	}

	private function skip_waits( WP_Run $run ): void {
		global $wpdb;
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT seq, data FROM %i WHERE run_id = %s AND type = 'step' AND data LIKE %s", $wpdb->run_events, $run->id, '%until%' ) ) as $event ) {
			$data                             = json_decode( $event->data, true );
			$data['result']['value']['until'] = 0;
			$wpdb->update(
				$wpdb->run_events,
				array( 'data' => wp_json_encode( $data ) ),
				array(
					'run_id' => $run->id,
					'seq'    => $event->seq,
				)
			);
		}
		$wpdb->update( $wpdb->runs, array( 'not_before' => 0 ), array( 'id' => $run->id ) );
	}

	public function test_a_provider_that_is_down_for_a_while_does_not_end_the_work() {
		$this->register_ability( array() );
		$this->ability      = static fn() => 'done';
		$errors             = array( new ServerException( 'Overloaded', 503 ), new ClientException( 'Too many requests', 429 ), new NetworkException( 'No connection' ) );
		$this->model->turns = array(
			static fn() => array( array( 'core/person-ask', array( 'question' => 'Go?' ) ) ),
			static function () use ( &$errors ) {
				if ( $errors ) {
					throw array_shift( $errors );
				}
				return 'Done.';
			},
		);

		$run = $this->answer(
			$this->start(),
			array(
				'action'  => 'accept',
				'content' => array( 'answer' => 'Yes' ),
			)
		);
		$this->assertSame( 'running', $run->state );
		$this->assertStringContainsString( 'does not answer', $run->get_progress()['message'] );

		wp_work_on_run( $run );
		$this->assertCount( 2, $errors, 'It waits before it tries again.' );
		$this->go_on( $run );
		$this->go_on( $run );
		$this->go_on( $run );
		$this->assertSame( array( 'completed', 'Done.' ), array( $run->state, $run->result ) );
		$this->assertSame( 5, $this->model->paid );
	}

	/**
	 * The provider can want money for an answer that did not arrive.
	 */
	public function test_a_person_decides_when_answers_get_lost() {
		$this->model->turns = array(
			function () {
				$name = 'agent/model-1' . ( 1 === $this->model->paid ? '' : "-{$this->model->paid}" );
				if ( $this->model->paid < 3 ) {
					WP_Run_Store::append( WP_Run_Store::find( get_current_user_id(), array() )[0]['id'], 'text', array( 'text' => 'Half an' ), null, $name );
					throw ResponseException::fromStreamError( 'Test', 'The connection broke' );
				}
				return 'Done.';
			},
		);
		$run                = $this->go_on( $this->start() );
		$this->assertSame( array( 'waiting', 2 ), array( $run->state, $this->model->paid ) );
		$this->assertStringContainsString( 'The connection broke', current( $run->get_questions() )['message'] );
		$this->assertCount( 2, $this->get_events( $run, 'restart' ), 'Nobody shows the half answers next to the whole one.' );
		$this->assertSame( 'Done.', $this->answer( $run, true )->result );
	}

	/**
	 * The request that waited for the provider is not the one that decides what to do after it.
	 */
	public function test_a_long_request_without_an_answer_counts_as_lost() {
		global $wpdb;
		$this->model->turns = array(
			static function () {
				sleep( 2 );
				throw new NetworkException( 'Operation timed out' );
			},
		);
		$run                = wp_start_run( 'test/agent' );
		foreach ( array( 1, 2 ) as $paid ) {
			wp_work_on_run( $run, 1 );
			$this->assertSame( array( 'running', $paid ), array( $run->state, $this->model->paid ) );
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET data = REPLACE( data, '\"seconds\":2', '\"seconds\":61' ) WHERE run_id = %s", $wpdb->run_events, $run->id ) );
			$this->go_on( $run );
			if ( 1 === $paid ) {
				// Only the time to wait began.
				$this->assertSame( 1, $this->model->paid );
				$this->skip_waits( $run );
			}
		}
		$this->assertSame( array( 'waiting', 2 ), array( $run->state, $this->model->paid ) );
	}

	/**
	 * Each of these was paid, also when nothing of it arrived.
	 */
	public function test_an_answer_with_something_wrong_in_it_is_lost() {
		$this->model->turns = array(
			static function () {
				throw ResponseException::fromInvalidData( 'Test', 'choices', 'Not a list.' );
			},
		);
		$run                = $this->go_on( $this->start() );
		$this->assertSame( array( 'waiting', 2 ), array( $run->state, $this->model->paid ) );
	}

	public function test_a_person_decides_when_the_provider_stays_away() {
		$this->model->turns = array(
			static function () {
				throw new ServerException( 'Overloaded', 503 );
			},
		);
		$run                = $this->start();
		for ( $i = 1; $i < WP_AI_Client_Run_Agent::TRIES; $i++ ) {
			$this->assertSame( 'running', $run->state );
			$this->go_on( $run );
		}
		$this->assertSame( array( 'waiting', WP_AI_Client_Run_Agent::TRIES ), array( $run->state, $this->model->paid ) );
		$this->assertSame( 'prompt_upstream_server_error', $this->answer( $run, false )->result->get_error_code() );
	}

	public function test_an_error_that_stays_ends_the_work() {
		$this->model->turns = array(
			static function () {
				throw new ClientException( 'Wrong key', 401 );
			},
		);
		$this->assertSame( 'failed', $this->start()->state );
		$this->assertSame( 1, $this->model->paid );
	}

	public function test_a_list_has_a_small_row() {
		$request = new WP_REST_Request( 'POST', '/wp/v2/runs' );
		$request->set_body_params(
			array(
				'type'    => 'test/agent',
				'title'   => 'Make it shorter',
				'input'   => str_repeat( 'x', 1000 ),
				'context' => array(
					'object' => array(
						'type' => 'post',
						'id'   => 5,
					),
					'block'  => 'abc',
				),
			)
		);
		$this->assertSame( 201, rest_do_request( $request )->get_status() );
		$row = json_decode( wp_json_encode( rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/runs' ) )->get_data() ), true )[0];
		$this->assertSame( array( 'Make it shorter', 5, 'abc', 0 ), array( $row['title'], $row['context']['object']['id'], $row['context']['block'], $row['changes'] ) );
		$this->assertArrayNotHasKey( 'input', $row );
		$this->assertArrayNotHasKey( 'events', $row );
		$this->assertLessThan( 700, strlen( wp_json_encode( $row ) ) );
	}
}
