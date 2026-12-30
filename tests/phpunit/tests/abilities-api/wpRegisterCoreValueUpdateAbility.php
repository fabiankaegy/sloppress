<?php
/**
 * Tests for the ability `core/value-update`.
 *
 * @package WordPress
 * @subpackage Abilities_API
 *
 * @covers WP_Abilities_Value_Update
 *
 * @group abilities-api
 * @group runs
 */
class Tests_Abilities_API_WpRegisterCoreValueUpdateAbility extends WP_UnitTestCase {

	/**
	 * The questions that a person got, by their key.
	 *
	 * @var array<string, string>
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
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no', 'timed out' ) );
	}

	public function tear_down(): void {
		unregister_post_meta( 'post', 'price' );
		unregister_post_meta( 'post', 'note' );
		wp_unregister_run_type( 'test/stopped' );
		parent::tear_down();
	}

	private function run_ability( array $input ) {
		return wp_get_ability( 'core/value-update' )->execute( $input );
	}

	private function answer( string $action = 'accept' ): void {
		add_filter(
			'wp_ask_person_answer',
			function ( $answer, $question ) use ( $action ) {
				$this->questions[ $question['key'] ] = $question['message'];
				return compact( 'action' );
			},
			10,
			2
		);
	}

	private static function p( string $html ): string {
		return "<!-- wp:paragraph -->\n<p>$html</p>\n<!-- /wp:paragraph -->";
	}

	private static function create( string $content, array $more = array() ): int {
		return self::factory()->post->create(
			$more + array(
				'post_title'   => 'Course',
				'post_excerpt' => '',
				'post_content' => $content,
			)
		);
	}

	public static function content( int $id ): string {
		clean_post_cache( $id );
		return get_post( $id )->post_content;
	}

	/**
	 * Returns the places of an item.
	 *
	 * @param array      $found Answer of the ability.
	 * @param int|string $id    ID of the item.
	 */
	private static function places( array $found, $id ): array {
		return array_column( $found['items'], 'places', 'id' )[ $id ] ?? array();
	}

	public function test_changes_the_chosen_places_and_takes_them_back() {
		$page    = self::create( self::p( 'A month is 240 €.' ), array( 'post_type' => 'page' ) );
		$post    = self::create( self::p( 'Only <b>€240</b>!' ) . "\n\n" . self::p( 'Ana: „240 € ist fair.“' ), array( 'post_excerpt' => 'For 240,00 €' ) );
		$draft   = self::create( self::p( '240 €' ), array( 'post_status' => 'draft' ) );
		$pattern = self::create( self::p( '240 €' ), array( 'post_type' => 'wp_block' ) );
		$shown   = self::create( "<!-- wp:block {\"ref\":$pattern} /-->" );
		$other   = self::create( self::p( '2400 € for 240 people' ) );
		$before  = array_map( array( self::class, 'content' ), array( $page, $post, $draft, $pattern, $shown, $other ) );

		$found = $this->run_ability( array( 'find' => '240 €' ) );
		$this->assertNotWPError( $found );
		$this->assertSame( array( 'found', 6, 4, 4 ), array( $found['state'], $found['count'], $found['chosen'], $found['item_count'] ) );
		$this->assertEqualSets( array( $page, $post, $draft, $pattern ), array_column( $found['items'], 'id' ), 'A page that shows a pattern is no place.' );
		$this->assertSame( 'A month is 240 €.', self::places( $found, $page )[0]['sentence'] );
		$this->assertSame( array( '240,00 €', '€240', '240 €' ), array_column( self::places( $found, $post ), 'written' ) );
		$this->assertStringContainsString( 'quote', self::places( $found, $post )[2]['reason'] );
		$this->assertStringContainsString( 'not published', self::places( $found, $draft )[0]['reason'] );
		$this->assertNotEmpty( array_column( $found['items'], 'shown_in', 'id' )[ $pattern ] );

		$input = array(
			'check'     => $found['check'],
			'replace'   => '260 €',
			'also'      => array( self::places( $found, $draft )[0]['id'] ),
			'leave_out' => array( self::places( $found, $page )[0]['id'] ),
		);
		$this->assertSame( 'person_needed', $this->run_ability( $input )->get_error_code() );
		$this->assertSame( $before, array_map( array( self::class, 'content' ), array( $page, $post, $draft, $pattern, $shown, $other ) ) );

		$this->answer();
		$changed = $this->run_ability( $input );
		$this->assertNotWPError( $changed );
		$this->assertSame( array( 'changed', 4, 3 ), array( $changed['state'], $changed['count'], $changed['item_count'] ) );
		$this->assertArrayNotHasKey( 'others', $changed );
		$question = reset( $this->questions );
		$this->assertStringStartsWith( 'Change “240 €” to “260 €” in 4 places (', $question );
		$this->assertStringContainsString( 'Posts: 2', $question );
		$this->assertStringContainsString( '“€240” becomes “€260”.', $question );
		$this->assertStringContainsString( '“240,00 €” becomes “260,00 €”.', $question );

		$this->assertSame( $before[0], self::content( $page ) );
		$this->assertSame( str_replace( '€240', '€260', $before[1] ), self::content( $post ) );
		$this->assertSame( 'For 260,00 €', get_post( $post )->post_excerpt );
		$this->assertSame( self::p( '260 €' ), self::content( $draft ) );
		$this->assertSame( self::p( '260 €' ), self::content( $pattern ) );
		$this->assertStringContainsString( '260 €', do_blocks( self::content( $shown ) ) );
		$this->assertCount( 0, wp_get_post_revisions( $other ) );

		// The same request again does nothing.
		$revisions = count( wp_get_post_revisions( $post ) );
		$this->assertSame( 4, $this->run_ability( $input )['count'] );
		$this->assertCount( $revisions, wp_get_post_revisions( $post ) );

		$this->assertSame( 'Changed “240 €” to “260 €”', wp_get_changes( $changed['change'] )[0]['title'] );
		$undo = wp_undo_change( $changed['change'] );
		$this->assertSame( array( true, array() ), array( $undo['is_done'], $undo['others'] ) );
		$this->assertContains( 'Undone: Changed “240 €” to “260 €”', array_column( wp_get_changes(), 'title' ) );
		$this->assertSame( $before, array_map( array( self::class, 'content' ), array( $page, $post, $draft, $pattern, $shown, $other ) ) );
		$this->assertSame( 'For 240,00 €', get_post( $post )->post_excerpt );
		$this->assertSame( 'change_undone', $this->run_ability( $input )->get_error_code() );
	}

	public function test_does_not_overwrite_what_others_do() {
		$ids   = array();
		$other = self::p( 'Another text.' );
		for ( $i = 0; $i < 5; $i++ ) {
			$ids[] = self::create( self::p( "Course $i is 240 €." ) . "\n\n" . $other );
		}
		$check = $this->run_ability( array( 'find' => '240 €' ) )['check'];
		$this->answer();

		$write = static fn( int $id, string $from, string $to ) => wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => str_replace( $from, $to, self::content( $id ) ),
			)
		);
		// Another block, the same block, open in the editor, and published after somebody took it back.
		$write( $ids[0], 'Another', 'A new' );
		$write( $ids[1], 'Course 1', 'The course' );
		update_post_meta( $ids[2], '_edit_lock', time() . ':' . get_current_user_id() );
		wp_update_post(
			array(
				'ID'          => $ids[3],
				'post_status' => 'draft',
			)
		);
		$changed = $this->run_ability(
			array(
				'check'   => $check,
				'replace' => '260 €',
			)
		);
		$this->assertSame( 2, $changed['count'] );
		$this->assertEqualSets( array( $ids[1], $ids[2], $ids[3] ), array_column( $changed['others'], 'id' ) );
		$this->assertStringContainsString( 'open in the editor', implode( ' ', array_column( $changed['others'], 'reason' ) ) );
		$this->assertSame( self::p( 'Course 0 is 260 €.' ) . "\n\n" . self::p( 'A new text.' ), self::content( $ids[0] ) );
		$this->assertStringContainsString( 'The course is 240 €.', self::content( $ids[1] ) );

		// What somebody writes after that stays.
		$write( $ids[4], 'Another', 'My' );
		wp_undo_change( $changed['change'] );
		$this->assertSame( self::p( 'Course 4 is 240 €.' ) . "\n\n" . self::p( 'My text.' ), self::content( $ids[4] ) );
	}

	public function test_fields_and_site_facts_are_one_place() {
		register_post_meta(
			'post',
			'price',
			array(
				'type'         => 'string',
				'single'       => true,
				'label'        => 'Price',
				'show_in_rest' => true,
			)
		);
		$key    = wp_save_site_fact( 'Course', '240 €' );
		$text   = self::p( "Live: <data class=\"wp-bit\" data-key=\"$key\" value=\"core/site-facts\">240 €</data>" );
		$live   = self::create( $text );
		$post   = self::create( "<!-- wp:paragraph {\"metadata\":{\"bindings\":{\"content\":{\"source\":\"core/post-meta\",\"args\":{\"key\":\"price\"}}}}} -->\n<p>240 €</p>\n<!-- /wp:paragraph -->" );
		$plugin = self::create( '' );
		update_post_meta( $post, 'price', '240,- €' );
		update_post_meta( $plugin, '_acme_data', array( 'price' => '240 €' ) );

		$found = $this->run_ability( array( 'find' => '240 €' ) );
		$this->assertSame( array( 2, 2 ), array( $found['count'], $found['chosen'] ) );
		$this->assertSame( array( $key, $post ), array_column( $found['items'], 'id' ) );
		$this->assertSame( array( 'field', 'Price' ), array( self::places( $found, $post )[0]['where'], self::places( $found, $post )[0]['before'] ) );
		$this->assertSame( array( $plugin ), array_column( $found['elsewhere'], 'id' ) );

		$this->answer();
		$changed = $this->run_ability(
			array(
				'check'   => $found['check'],
				'replace' => '260 €',
			)
		);
		$this->assertSame( 2, $changed['count'] );
		$this->assertSame( array( '260 €', '260,- €' ), array( wp_get_site_facts()[ $key ]['value'], get_post_meta( $post, 'price', true ) ) );
		$this->assertStringContainsString( '260 €', do_blocks( $text ) );
		$this->assertSame( $text, self::content( $live ) );

		wp_undo_change( $changed['change'] );
		$this->assertSame( array( '240 €', '240,- €' ), array( wp_get_site_facts()[ $key ]['value'], get_post_meta( $post, 'price', true ) ) );
	}

	public function test_makes_the_value_a_site_fact() {
		$post  = self::create( self::p( 'A month is 240 €.' ) . "\n\n" . self::p( 'Only €240' ), array( 'post_title' => 'Course for 240 €' ) );
		$page  = self::create( self::p( 'A month is 240 €.' ), array( 'post_type' => 'page' ) );
		$input = array(
			'check'   => $this->run_ability( array( 'find' => '240 €' ) )['check'],
			'replace' => '260 €',
			'fact'    => 'Price of a month',
		);
		$this->answer();
		$changed = $this->run_ability( $input );
		$this->assertNotWPError( $changed );
		$this->assertSame( array( 4, 2 ), array( $changed['count'], $changed['live'] ) );
		$this->assertStringContainsString( 'site fact “Price of a month”', reset( $this->questions ) );
		$key = array_key_first( wp_get_site_facts() );
		$bit = "<data class=\"wp-bit\" data-key=\"$key\" value=\"core/site-facts\">260 €</data>";
		$this->assertSame( self::p( "A month is $bit." ) . "\n\n" . self::p( 'Only €260' ), self::content( $post ) );
		$this->assertSame( 'Course for 260 €', get_post( $post )->post_title );

		wp_save_site_fact( 'Price of a month', '280 €', $key );
		$this->assertStringContainsString( 'A month is 280 €.', do_blocks( self::content( $page ) ) );

		$taken = $this->run_ability(
			array(
				'check'   => $this->run_ability( array( 'find' => '€260' ) )['check'],
				'replace' => '270 €',
				'fact'    => 'price of a month',
			)
		);
		$this->assertSame( 'fact_exists', $taken->get_error_code() );
	}

	public function test_undo_takes_a_new_site_fact_back() {
		$post = self::create( self::p( 'A month is 240 €.' ) );
		$this->answer();
		$changed = $this->run_ability(
			array(
				'check'   => $this->run_ability( array( 'find' => '240 €' ) )['check'],
				'replace' => '260 €',
				'fact'    => 'Month',
			)
		);
		$this->assertCount( 1, wp_get_site_facts() );
		$undone = wp_undo_change( $changed['change'] );
		$this->assertSame( array(), $undone['others'] );
		$this->assertSame( self::p( 'A month is 240 €.' ), self::content( $post ) );
		$this->assertSame( array(), wp_get_site_facts() );
	}

	/**
	 * All texts that show it would change, and the question would not say so.
	 */
	public function test_a_site_fact_that_is_left_out_stays() {
		$key = wp_save_site_fact( 'Month', '240 €' );
		self::create( self::p( '240 €' ) );
		$found = $this->run_ability( array( 'find' => '240 €' ) );
		$this->answer();
		$changed = $this->run_ability(
			array(
				'check'     => $found['check'],
				'replace'   => '260 €',
				'fact'      => 'month',
				'leave_out' => array( self::places( $found, $key )[0]['id'] ),
			)
		);
		$this->assertSame( 'fact_left_out', $changed->get_error_code() );
		$this->assertSame( '240 €', wp_get_site_facts()[ $key ]['value'] );
	}

	/**
	 * Otherwise, somebody could ask for one word after another.
	 */
	public function test_does_not_tell_what_visitors_do_not_see() {
		register_block_type( 'acme/members', array( 'render_callback' => '__return_empty_string' ) );
		add_shortcode( 'members', '__return_empty_string' );
		$shown = self::create( self::p( 'It is 240 €.' ) );
		self::create( str_replace( 'wp:paragraph -->', 'wp:paragraph {"metadata":{"blockVisibility":false}} -->', self::p( 'It is 240 €.' ) ) );
		self::create( '<!-- wp:acme/form {"text":"240 €"} /-->' );
		self::create( '<!-- wp:acme/members -->' . self::p( 'It is 240 €.' ) . '<!-- /wp:acme/members -->' );
		self::create( self::p( '[members]It is 240 €.[/members]' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$found = $this->run_ability( array( 'find' => '240 €' ) );
		unregister_block_type( 'acme/members' );
		remove_shortcode( 'members' );
		$this->assertSame( array( $shown ), array_column( $found['elsewhere'], 'id' ) );
	}

	/**
	 * Otherwise, somebody could ask for one word after another.
	 */
	public function test_does_not_tell_what_somebody_can_not_see() {
		register_post_meta(
			'post',
			'note',
			array(
				'type'          => 'string',
				'single'        => true,
				'label'         => 'Note',
				'field'         => array( 'type' => 'text' ),
				'auth_callback' => static fn( $allowed, $key, $post_id, $user_id ) => user_can( $user_id, 'manage_options' ),
			)
		);
		$locked = self::create( self::p( 'The secret is 240 €.' ), array( 'post_password' => 'password' ) );
		$note   = self::create( self::p( 'Text' ) );
		$plugin = self::create( self::p( 'Text' ) );
		update_post_meta( $note, 'note', 'The secret is 240 €.' );
		update_post_meta( $plugin, '_hidden', 'The secret is 240 €.' );

		$found = $this->run_ability( array( 'find' => '240 €' ) );
		$this->assertEqualSets( array( $locked, $note ), array_column( $found['items'], 'id' ) );
		$this->assertSame( array( $plugin ), array_column( $found['elsewhere'], 'id' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$found = $this->run_ability( array( 'find' => '240 €' ) );
		$this->assertSame( array( $locked ), array_column( $found['items'], 'id' ) );
		$this->assertArrayNotHasKey( 'elsewhere', $found );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( 0, $this->run_ability( array( 'find' => '240 €' ) )['count'] );
		$this->assertArrayNotHasKey( 'elsewhere', $this->run_ability( array( 'find' => '240 €' ) ) );
	}

	public function test_says_how_many_items_are_not_in_the_answer() {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$theirs = self::factory()->post->create_many( 22, array( 'post_content' => self::p( '240 €' ) ) );
		$own    = self::factory()->post->create_many(
			22,
			array(
				'post_content' => self::p( '240 €' ),
				'post_author'  => $author,
			)
		);
		wp_set_current_user( $author );
		$found = $this->run_ability( array( 'find' => '240 €' ) );
		$this->assertSame( array( 20, 22 ), array( count( $found['elsewhere'] ), $found['elsewhere_count'] ) );
		$this->assertEqualSets( $theirs, array_column( WP_Abilities_Value_Update::get_elsewhere( $found['check'] ), 'id' ) );

		foreach ( $own as $id ) {
			wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => self::p( 'Now 240 €' ),
				)
			);
		}
		$this->answer();
		$changed = $this->run_ability(
			array(
				'check'   => $found['check'],
				'replace' => '260 €',
			)
		);
		$this->assertSame( array( 0, 20, 22 ), array( $changed['count'], count( $changed['others'] ), $changed['other_count'] ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertNull( WP_Abilities_Value_Update::get_elsewhere( $found['check'] ), 'The search of somebody else.' );
	}

	public function test_an_editor_can_not_change_facts_and_an_author_only_their_posts() {
		wp_save_site_fact( 'Course', '240 €' );
		$theirs = self::create( self::p( '240 €' ) );
		$page   = self::create( self::p( '240 €' ), array( 'post_type' => 'page' ) );
		$hidden = self::create( self::p( '240 €' ), array( 'post_status' => 'private' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$found = $this->run_ability( array( 'find' => '240 €' ) );
		$this->assertSame( array( 4, 3 ), array( $found['count'], $found['chosen'] ) );
		$this->assertStringContainsString( 'not allowed', self::places( $found, 'course' )[0]['blocked'] );
		$input = array(
			'check'   => $found['check'],
			'replace' => '260 €',
		);
		$this->assertSame( 'facts_not_allowed', $this->run_ability( $input + array( 'fact' => 'New' ) )->get_error_code() );

		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author );
		$this->assertSame( 'change_not_found', $this->run_ability( $input )->get_error_code(), 'The search of somebody else.' );
		$own   = self::create( self::p( '240 €' ), array( 'post_author' => $author ) );
		$found = $this->run_ability( array( 'find' => '240 €' ) );
		$this->assertContains( $own, array_column( $found['items'], 'id' ) );
		$this->assertNotContains( $theirs, array_column( $found['items'], 'id' ) );
		$elsewhere = array_column( $found['elsewhere'], 'id' );
		$this->assertContains( $theirs, $elsewhere );
		$this->assertNotContains( $hidden, $elsewhere, 'Nobody learns about a private post.' );
	}

	/**
	 * @dataProvider data_invalid_values
	 *
	 * @param string $next  New value.
	 * @param string $code Error.
	 */
	public function test_refuses_other_values( string $next, string $code ) {
		self::create( self::p( '<a href="tel:+49305550100">030 555 0100</a>' ) );
		$input = array(
			'check'   => $this->run_ability( array( 'find' => '030 555 0100' ) )['check'],
			'replace' => $next,
		);
		$this->assertSame( $code, $this->run_ability( $input )->get_error_code() );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, string[]> Tests.
	 */
	public static function data_invalid_values(): array {
		return array(
			'HTML'                => array( '030 <b>1</b>', 'invalid_value' ),
			'a shortcode'         => array( '[phone]', 'invalid_value' ),
			'an address'          => array( 'https://example.com', 'invalid_value' ),
			'a letter that turns' => array( "030\u{202e}1", 'invalid_value' ),
			'the same'            => array( '030 555 0100', 'same_value' ),
			'text for a phone'    => array( 'on request', 'other_kind' ),
		);
	}

	public function test_a_file_of_the_theme_gets_a_post_with_the_change() {
		register_block_pattern(
			'my-theme/price',
			array(
				'title'   => 'Price',
				'content' => self::p( '240 €' ),
				'synced'  => true,
			)
		);
		$found = $this->run_ability( array( 'find' => '240 €' ) );
		$this->assertSame( array( 'my-theme/price' ), array_column( $found['items'], 'id' ) );
		$this->answer();
		$changed = $this->run_ability(
			array(
				'check'   => $found['check'],
				'replace' => '260 €',
			)
		);
		$copy    = wp_get_synced_pattern( 'my-theme/price' );
		$undo    = wp_undo_change( $changed['change'] );
		$last    = wp_get_synced_pattern( 'my-theme/price' );
		unregister_block_pattern( 'my-theme/price' );
		$this->assertSame( self::p( '260 €' ), $copy->post_content );
		$this->assertSame( array(), $undo['others'] );
		$this->assertSame( array( 0, self::p( '240 €' ) ), array( $last->ID, $last->post_content ), 'An update of the theme counts again.' );
	}

	/**
	 * PHP can stop after an item is saved, and before the run notes that.
	 */
	public function test_a_run_that_starts_again_knows_what_is_done() {
		$id     = self::create( self::p( '240 €' ) );
		$saving = array(
			'hash'   => md5( "Course\n" . self::p( '260 €' ) ),
			'fields' => array( 'price' => '260 €' ),
		);
		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => self::p( '260 €' ),
			)
		);
		$item = array(
			'type'   => 'post',
			'id'     => $id,
			'status' => 'publish',
		);
		$lock = 'content_blocks_' . $id % 64 . '.lock';
		$work = static fn( WP_Run $run ) => WP_Abilities_Many_Items::for_each_item( $run, array( $item ), static fn() => new WP_Error( 'content_changed', 'Different' ) );
		wp_register_run_type(
			'test/stopped',
			array(
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_Run $run ) use ( $work, $saving ) {
					if ( ! $run->saved ) {
						$run->save(
							array(
								'next'   => 0,
								'items'  => array(),
								'others' => array(),
								'later'  => array(),
								'until'  => 0,
								'saving' => $saving,
							)
						);
					}
					return $work( $run );
				},
			)
		);
		// The content is saved, and the field is not.
		update_post_meta( $id, 'price', '240 €' );
		$this->assertSame( 'Different', wp_work_on_run( wp_start_run( 'test/stopped' ), 20 )->result['others'][0]['reason'] );

		// The lock of the post is still there for a moment.
		update_post_meta( $id, 'price', '260 €' );
		update_option( $lock, time() - 59 );
		$run = wp_work_on_run( wp_start_run( 'test/stopped' ), 20 );
		$this->assertSame(
			array(
				'items'  => array( $item ),
				'others' => array(),
			),
			$run->result
		);
	}

	public function test_the_price_in_old_news_stays() {
		$old  = array( 'post_date' => '2023-08-01 10:00:00' );
		$text = self::p( '240 €, call 030 555 0100' );
		$post = self::create( $text, $old );
		$page = self::create( $text, $old + array( 'post_type' => 'page' ) );

		$found = $this->run_ability( array( 'find' => '240 €' ) );
		$this->assertStringContainsString( 'more than a year old', self::places( $found, $post )[0]['reason'] );
		$this->assertArrayNotHasKey( 'reason', self::places( $found, $page )[0] );
		$this->assertSame( 2, $this->run_ability( array( 'find' => '030 555 0100' ) )['chosen'] );
	}

	/**
	 * Limits for apps.
	 */
	public function test_an_app_looks_without_a_question_and_changes_with_one() {
		self::create( self::p( '240 €' ) );
		wp_save_site_fact( 'Course', '240 €' );
		$run   = fn( array $input ) => wp_run_as_ability_caller(
			array(
				'type' => 'app',
				'name' => 'Notebook',
			),
			fn() => $this->run_ability( $input )
		);
		$found = $run( array( 'find' => '240 €' ) );
		$this->assertNotWPError( $found );
		$input = array(
			'check'   => $found['check'],
			'replace' => '260 €',
		);
		$this->assertStringContainsString( 'Change “240 €” to “260 €” in 2 places', $run( $input )->get_error_data()['question']['message'] );
		$this->answer();
		wp_update_ability_access_settings( 'everyone', '', array( 'groups' => array( 'settings' => 'off' ) ) );
		$this->assertSame( 'ability_not_allowed', $run( $input )->get_error_code() );
		wp_update_ability_access_settings( 'everyone', '', array( 'groups' => array( 'settings' => 'all' ) ) );
		$this->assertSame( 'changed', $run( $input )['state'] );
		$this->assertCount( 1, $this->questions );
	}

	public function test_finds_places_that_only_a_person_can_change() {
		register_post_type(
			'acme_event',
			array(
				'show_ui' => true,
				'public'  => true,
			)
		);
		$event = self::create( '240 €', array( 'post_type' => 'acme_event' ) );
		$term  = self::factory()->category->create( array( 'description' => 'Courses for 240 €' ) );
		update_option( 'blogdescription', 'Learn for 240 €' );
		update_option(
			'widget_text',
			array(
				5 => array(
					'title' => 'Prices',
					'text'  => '<b>240</b> €',
				),
			)
		);
		update_option( 'sidebars_widgets', array( 'sidebar-1' => array( 'text-5' ) ) );

		$found = $this->run_ability( array( 'find' => '240 €' ) );
		unregister_post_type( 'acme_event' );
		$this->assertSame( 0, $found['count'] );
		$this->assertEqualSets( array( $event, $term, 'blogdescription', 'text-5' ), array_column( $found['elsewhere'], 'id' ) );
	}
}
