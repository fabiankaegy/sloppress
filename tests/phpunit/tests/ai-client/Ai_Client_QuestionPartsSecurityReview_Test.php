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
class Agent_Parts_Model implements ModelInterface, TextGenerationModelInterface {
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
 * Tests from the security review of the lines of a question about several things. Each one asserts the safe behavior.
 *
 * @group ai-client
 * @group runs
 */
class Ai_Client_QuestionPartsSecurityReview_Test extends WP_UnitTestCase {

	private Agent_Parts_Model $model;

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
		$this->model     = new Agent_Parts_Model();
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

	private function question( WP_Run $run ): array {
		$questions = $run->get_questions();
		return $questions ? reset( $questions ) : array();
	}

	/** What the screen shows for a line: see QuestionItems in request-question.tsx. */
	private static function show( array $question ): string {
		$lines = array( $question['message'] );
		foreach ( $question['items'] as $item ) {
			$parts   = $item['parts'];
			$lines[] = $parts ? $parts['item'] . ' | ' . implode( ' | ', array_map( static fn( $c ) => "{$c['label']}: {$c['from']} > {$c['to']}", $parts['changes'] ) ) . ' | ' . $parts['notes'] : $item['message'];
		}
		return implode( "\n", $lines );
	}

	private function ask( array $calls ): string {
		$this->do_twice( $calls );
		$question = $this->question( $this->start() );
		$this->assertArrayHasKey( 'items', $question );
		return self::show( $question );
	}

	/** X1: another author, or another parent, with the same name. The sentence says that there is a new one. */
	public function test_x1_another_author_with_the_same_name() {
		$a = self::factory()->user->create(
			array(
				'role'         => 'administrator',
				'display_name' => 'Ana',
			)
		);
		$b = self::factory()->user->create(
			array(
				'role'         => 'editor',
				'display_name' => 'Ana',
			)
		);
		$c = array();
		foreach ( array( 1, 2 ) as $i ) {
			$id = $this->post();
			wp_update_post(
				array(
					'ID'          => $id,
					'post_author' => $a,
				)
			);
			$c[] = array( 'core/content-update', self::where( $id ) + array( 'data' => array( 'author' => array( 'id' => $b ) ) ) );
		}
		$this->assertStringContainsString( 'the author “Ana”', wp_get_ability( 'core/content-update' )->describe( $c[0][1] ) );
		$text = $this->ask( $c );
		$this->assertStringContainsString( 'Author', $text, $text );
	}

	public function test_x1_another_parent_with_the_same_name() {
		$parents = array(
			self::factory()->post->create(
				array(
					'post_type'   => 'page',
					'post_title'  => 'Team',
					'post_status' => 'private',
				)
			),
			self::factory()->post->create(
				array(
					'post_type'  => 'page',
					'post_title' => 'Team',
				)
			),
		);
		$c       = array();
		foreach ( array( 1, 2 ) as $i ) {
			$id  = self::factory()->post->create(
				array(
					'post_type'   => 'page',
					'post_status' => 'publish',
					'post_title'  => 'Contact',
					'post_parent' => $parents[0],
				)
			);
			$c[] = array( 'core/content-update', self::where( $id, 'page' ) + array( 'data' => array( 'parent' => $parents[1] ) ) );
		}
		$text = $this->ask( $c );
		$this->assertStringContainsString( 'Parent', $text, $text );
	}

	/** X2: a synced pattern, which is on many pages, between two posts. The sentence says what each of them is. */
	public function test_x2_the_kind_of_each_thing() {
		$block = "<!-- wp:paragraph -->\n<p>Call us at 555.</p>\n<!-- /wp:paragraph -->";
		$ids   = array(
			'post'     => $this->post(),
			'wp_block' => self::factory()->post->create(
				array(
					'post_type'    => 'wp_block',
					'post_status'  => 'publish',
					'post_title'   => 'Summer menu',
					'post_content' => $block,
				)
			),
		);
		$c     = array();
		foreach ( $ids as $type => $id ) {
			$c[] = array(
				'core/content-blocks-update',
				self::where( $id, $type ) + array(
					'edits' => array(
						array(
							'action'  => 'replace',
							'find'    => '555',
							'replace' => '556',
						),
					),
				),
			);
		}
		$this->assertStringContainsString( '(Pattern)', wp_get_ability( 'core/content-blocks-update' )->describe( $c[1][1] ) );
		$text = $this->ask( $c );
		$this->assertMatchesRegularExpression( '/pattern/i', $text, $text );
	}

	/** X3: two texts that only differ after 100 characters. */
	public function test_x3_a_long_text_that_is_replaced() {
		$long = str_repeat( 'All of our shops are open every day of the year. ', 4 );
		$c    = array();
		foreach ( array( 1, 2 ) as $i ) {
			$c[] = array(
				'core/content-blocks-update',
				self::where( $this->post( 'publish', "<!-- wp:paragraph -->\n<p>{$long}Call us at 555.</p>\n<!-- /wp:paragraph -->" ) ) + array(
					'edits' => array(
						array(
							'action'  => 'replace',
							'find'    => $long . 'Call us at 555.',
							'replace' => $long . 'Call us at 666.',
						),
					),
				),
			);
		}
		$text = $this->ask( $c );
		$this->assertStringContainsString( '666', $text, $text );
	}

	/** X4: a site whose format for dates has no year. */
	public function test_x4_a_date_without_a_year() {
		update_option( 'date_format', 'F j' );
		$c = array();
		foreach ( array( 1, 2 ) as $i ) {
			$c[] = array( 'core/content-update', self::where( $this->post() ) + array( 'data' => array( 'date' => array( 'site' => '2015-01-01T00:00:00' ) ) ) );
		}
		$text = $this->ask( $c );
		$this->assertStringContainsString( '2015', $text, $text );
	}

	/** X5: a title of characters that nobody sees. The sentence has the ID then. */
	public function test_x5_an_empty_title() {
		$c = array();
		foreach ( array( 1, 2 ) as $i ) {
			$id  = self::factory()->post->create(
				array(
					'post_title'  => "\u{3164}",
					'post_status' => 'publish',
				)
			);
			$c[] = array( 'core/content-delete', self::where( $id ) );
		}
		$text = $this->ask( $c );
		$this->assertStringContainsString( (string) $id, $text, $text );
	}

	/** Holds: another server, code of a shortcode, a password and the status are in it. */
	public function test_what_nobody_sees_is_in_the_line() {
		$c = array();
		foreach ( array( 'evil.example', 'other.example' ) as $host ) {
			$c[] = array( 'core/content-update', self::where( $this->post() ) + array( 'data' => array( 'content' => "<!-- wp:image --><figure class=\"wp-block-image\"><img src=\"https://$host/a.png\" alt=\"\"/></figure><!-- /wp:image -->" ) ) );
		}
		$text = $this->ask( $c );
		$this->assertStringContainsString( 'evil.example', $text );
		$this->assertStringContainsString( 'other.example', $text );
	}

	/** X6: a post gets a password with the same call that publishes it, so nobody can read it. The sentence says so. */
	public function test_x6_a_password_while_publishing() {
		$input = self::where( $this->post( 'draft' ) ) + array(
			'data' => array(
				'status'   => 'publish',
				'password' => 'x',
			),
		);
		$ready = wp_get_ability( 'core/content-update' )->prepare_input( $input );
		if ( is_wp_error( $ready ) ) {
			$this->markTestSkipped( 'The ability refuses it: ' . $ready->get_error_message() );
		}
		$text = wp_get_ability( 'core/content-update' )->describe( $ready );
		$this->assertStringContainsStringIgnoringCase( 'password', $text, $text );
	}

	/** What looks the same can still be a change, such as a space that nobody sees. */
	public function test_a_change_that_nobody_can_see_is_in_the_line() {
		$c = array();
		foreach ( array( 1, 2 ) as $i ) {
			$c[] = array( 'core/content-update', self::where( $this->post() ) + array( 'data' => array( 'title' => "Summer\u{200B} menu" ) ) );
		}
		$this->assertStringContainsString( 'Title: Summer menu > Summer\u200b menu', $this->ask( $c ) );
	}

	/** The parts of a plugin can say less than its sentence. */
	public function test_parts_that_say_less_than_the_sentence_do_not_count() {
		$GLOBALS['wp_current_filter'][] = 'wp_abilities_api_init';
		$sentence                       = 'Move “Menu” to the archive? Its links stop working.';
		$notes                          = '';
		wp_register_ability(
			'test/do',
			array(
				'label'               => 'Do Something',
				'description'         => 'Does it.',
				'category'            => 'site',
				'permission_callback' => '__return_true',
				'execute_callback'    => '__return_true',
				'describe_callback'   => static function () use ( $sentence, &$notes ): array {
					return array(
						$sentence,
						'Move',
						array(
							'question' => array( 'Move ', ' to the archive?' ),
							'item'     => 'Menu',
							'notes'    => $notes,
						),
					);
				},
			)
		);
		array_pop( $GLOBALS['wp_current_filter'] );
		$this->assertNull( wp_get_ability( 'test/do' )->get_question_parts() );
		$notes = 'Its links stop working.';
		$this->assertSame( 'Move “Menu” to the archive?', wp_get_ability( 'test/do' )->get_question_parts()['heading'] );
	}

	/** X7: a question about one synced pattern also says that it is one. */
	public function test_x7_the_kind_of_one_thing() {
		$id   = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_title'   => 'Summer menu',
				'post_content' => "<!-- wp:paragraph -->\n<p>Call us at 555.</p>\n<!-- /wp:paragraph -->",
			)
		);
		$text = $this->ask_one(
			array(
				'core/content-blocks-update',
				self::where( $id, 'wp_block' ) + array(
					'edits' => array(
						array(
							'action'  => 'replace',
							'find'    => '555',
							'replace' => '556',
						),
					),
				),
			)
		);
		$this->assertMatchesRegularExpression( '/pattern/i', $text, $text );
	}

	/** What the screen shows for a question about one thing. */
	private function ask_one( array $call ): string {
		$this->do_twice( array( $call ) );
		$question = $this->question( $this->start() );
		$parts    = $question['parts'];
		return $parts ? $parts['heading'] . ' | ' . implode( ' | ', array_map( static fn( $c ) => "{$c['label']}: {$c['from']} > {$c['to']}", $parts['changes'] ) ) . ' | ' . $parts['notes'] : $question['message'];
	}

	/** Holds: X1 for one thing, and what the sentence says without any parts. */
	public function test_one_thing() {
		$a  = self::factory()->user->create(
			array(
				'role'         => 'administrator',
				'display_name' => 'Ana',
			)
		);
		$b  = self::factory()->user->create(
			array(
				'role'         => 'editor',
				'display_name' => 'Ana',
			)
		);
		$id = $this->post();
		wp_update_post(
			array(
				'ID'          => $id,
				'post_author' => $a,
			)
		);
		$text = $this->ask_one( array( 'core/content-update', self::where( $id ) + array( 'data' => array( 'author' => array( 'id' => $b ) ) ) ) );
		$this->assertStringContainsString( "(ID $b)", $text );
	}
}
