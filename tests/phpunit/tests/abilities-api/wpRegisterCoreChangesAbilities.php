<?php
/**
 * Tests for the abilities `core/changes-query` and `core/change-undo`.
 *
 * @package WordPress
 * @subpackage Abilities_API
 *
 * @covers WP_Abilities_Changes
 * @covers WP_Change_Log::get_posts_to_publish
 *
 * @group abilities-api
 * @group changes
 */
class Tests_Abilities_API_WpRegisterCoreChangesAbilities extends WP_UnitTestCase {

	/**
	 * The questions that a person got.
	 *
	 * @var string[]
	 */
	private array $questions = array();

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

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

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
	}

	private function undo( string ...$ids ) {
		return wp_get_ability( 'core/change-undo' )->execute( array( 'ids' => $ids ) );
	}

	private function answer( string $action ): void {
		add_filter(
			'wp_ask_person_answer',
			function ( $answer, $question ) use ( $action ) {
				$this->questions[] = $question['message'];
				return compact( 'action' );
			},
			10,
			2
		);
	}

	private static function update( int $id, array $fields ): void {
		wp_update_post( array( 'ID' => $id ) + $fields );
	}

	public function data_changes_that_hide_a_post(): array {
		return array(
			'draft'                   => array( array( static fn( $id ) => self::update( $id, array( 'post_status' => 'draft' ) ) ) ),
			'trash'                   => array( array( static fn( $id ) => wp_trash_post( $id ) ) ),
			'draft, and then trash'   => array( array( static fn( $id ) => self::update( $id, array( 'post_status' => 'draft' ) ), static fn( $id ) => wp_trash_post( $id ) ) ),
			'a password, still there' => array( array( static fn( $id ) => self::update( $id, array( 'post_password' => 'x' ) ) ) ),
		);
	}

	/**
	 * @dataProvider data_changes_that_hide_a_post
	 */
	public function test_a_person_has_to_agree_before_undoing_publishes_a_post( array $steps ) {
		$id  = self::factory()->post->create( array( 'post_title' => 'Summer & menu' ) );
		$ids = array();
		foreach ( $steps as $index => $step ) {
			$ids[] = "step-$index";
			wp_run_as_change( "step-$index", static fn() => $step( $id ) );
		}
		$hidden = get_post( $id, ARRAY_A );

		$error = $this->undo( ...$ids );
		$this->assertSame( 'person_needed', $error->get_error_code() );
		$this->assertStringContainsString( 'Undo this, and publish “Summer & menu” again?', $error->get_error_message() );
		$this->answer( 'decline' );
		$this->assertSame( 'person_declined', $this->undo( ...$ids )->get_error_code() );
		clean_post_cache( $id );
		$this->assertSame( $hidden, get_post( $id, ARRAY_A ), 'Nothing happens without an answer.' );

		remove_all_filters( 'wp_ask_person_answer' );
		$this->answer( 'accept' );
		$this->assertSame( array( $id ), array_column( $this->undo( ...$ids )['items'], 'id' ) );
		$this->assertSame( array( 'publish', '' ), array( get_post( $id )->post_status, get_post( $id )->post_password ) );
		$this->assertCount( 2, $this->questions );
	}

	public function test_does_not_ask_when_nothing_gets_public() {
		$post  = self::factory()->post->create( array( 'post_title' => 'Old' ) );
		$draft = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$twice = self::factory()->post->create();
		$new   = 0;
		wp_run_as_change(
			'one',
			static function () use ( $post, $draft, $twice, &$new ): void {
				self::update( $post, array( 'post_title' => 'New' ) );
				wp_trash_post( $draft );
				self::update( $twice, array( 'post_status' => 'draft' ) );
				$new = self::factory()->post->create();
			}
		);
		// Somebody has published it again in the meantime.
		self::update( $twice, array( 'post_status' => 'publish' ) );

		$this->answer( 'decline' );
		$this->assertTrue( $this->undo( 'one' )['is_done'] );
		$this->assertSame( array(), $this->questions );
		$this->assertSame( array( 'Old', 'draft', 'publish', 'trash' ), array( get_post( $post )->post_title, get_post_status( $draft ), get_post_status( $twice ), get_post_status( $new ) ) );
	}

	public function test_undoing_the_undoing_asks_too() {
		$id = 0;
		wp_run_as_change(
			'one',
			static function () use ( &$id ): void {
				$id = self::factory()->post->create( array( 'post_title' => 'Made by an app' ) );
			}
		);
		$undo = $this->undo( 'one' );
		$this->assertSame( 'trash', get_post_status( $id ) );

		$this->answer( 'decline' );
		$this->assertSame( 'person_declined', $this->undo( $undo['change'] )->get_error_code() );
		$this->assertSame( 'trash', get_post_status( $id ) );
		$this->assertStringContainsString( '“Made by an app”', $this->questions[0] );
	}

	public function test_does_not_ask_for_what_is_not_allowed_anyway() {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author );
		$id = self::factory()->post->create( array( 'post_author' => $author ) );
		wp_run_as_change( 'one', static fn() => self::update( $id, array( 'post_status' => 'draft' ) ) );
		get_user_by( 'id', $author )->set_role( 'contributor' );
		wp_set_current_user( 0 );
		wp_set_current_user( $author );

		$this->answer( 'accept' );
		$undo = $this->undo( 'one' );
		$this->assertSame( array(), $this->questions );
		$this->assertCount( 1, $undo['others'] );
		$this->assertSame( 'draft', get_post_status( $id ) );
	}

	public function test_several_posts_are_one_question() {
		$ids = self::factory()->post->create_many( 25 );
		wp_run_as_change( 'one', static fn() => array_map( 'wp_trash_post', $ids ) );
		$this->answer( 'accept' );
		$undo = $this->undo( 'one' );
		$this->assertSame( array( 25, 20 ), array( $undo['count'], count( $undo['items'] ) ) );
		$this->assertCount( 1, $this->questions );
		$this->assertStringContainsString( 'publish 25 items again?', $this->questions[0] );
		$this->assertStringEndsWith( ', ….', $this->questions[0] );
	}
}
