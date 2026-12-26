<?php
/**
 * Tests for the ability `core/content-blocks-update-many`.
 *
 * @package WordPress
 * @subpackage Abilities_API
 *
 * @covers WP_Abilities_Many_Items
 * @covers WP_Block_Markup_Editor::find_blocks
 *
 * @group abilities-api
 * @group runs
 */
class Tests_Abilities_API_WpRegisterCoreContentBlocksUpdateManyAbility extends WP_UnitTestCase {

	const HOURS = "<!-- wp:paragraph -->\n<p>Open from 10 to 2.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li>From 10 to 2</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->";

	const BOX = "<!-- wp:paragraph -->\n<p>Text</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:group {\"layout\":{\"type\":\"constrained\"}} -->\n<div class=\"wp-block-group\"><!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Want to try it?</h2>\n<!-- /wp:heading --></div>\n<!-- /wp:group -->\n\n<!-- wp:group {\"layout\":{\"type\":\"constrained\"}} -->\n<div class=\"wp-block-group\"><!-- wp:paragraph -->\n<p>Another box</p>\n<!-- /wp:paragraph --></div>\n<!-- /wp:group -->";

	/**
	 * The questions that a person got, by their key. One answer counts for all with the same key.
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
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no', 'timed out' ) );
	}

	private function run_ability( array $input ) {
		return wp_get_ability( 'core/content-blocks-update-many' )->execute( $input );
	}

	private function answer( string $action ): void {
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

	private static function create_posts( int $count, string $content, array $more = array() ): array {
		$ids = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$ids[] = self::factory()->post->create( $more + array( 'post_title' => "Post $i" ) + array( 'post_content' => $content ) );
		}
		return $ids;
	}

	private static function get_replacement(): array {
		return array(
			array(
				'action'  => 'replace',
				'find'    => '10 to 2',
				'replace' => '10 to 4',
			),
		);
	}

	private static function get_contents( array $ids ): array {
		return array_map(
			static function ( int $id ): string {
				clean_post_cache( $id );
				return get_post( $id )->post_title . get_post( $id )->post_content;
			},
			$ids
		);
	}

	public function test_makes_exactly_the_change_of_the_dry_run_and_takes_it_back() {
		$ids    = self::create_posts( 3, self::HOURS );
		$other  = self::create_posts( 1, self::BOX );
		$titled = self::create_posts( 1, self::BOX, array( 'post_title' => 'From 10 to 2' ) );
		$before = self::get_contents( array_merge( $ids, $other, $titled ) );

		$check = $this->run_ability( array( 'edits' => self::get_replacement() ) );
		$this->assertSame( 'checked', $check['state'] );
		$this->assertSame( 4, $check['count'] );
		$this->assertStringContainsString( '+<p>Open from 10 to 4.</p>', $check['examples'][1]['diff'] );
		$this->assertStringContainsString( '+From 10 to 4', $check['examples'][0]['diff'] );
		$this->assertSame( $before, self::get_contents( array_merge( $ids, $other, $titled ) ), 'A dry run changes nothing.' );

		// Nobody can be asked, so nothing happens.
		$refused = $this->run_ability( array( 'check' => $check['check'] ) );
		$this->assertSame( 'person_needed', $refused->get_error_code() );
		$this->assertSame( $before, self::get_contents( array_merge( $ids, $other, $titled ) ) );

		$this->answer( 'accept' );
		$change = $this->run_ability( array( 'check' => $check['check'] ) );
		$this->assertSame( array( 'changed', 4, 0 ), array( $change['state'], $change['count'], $change['other_count'] ) );
		$this->assertStringContainsString( 'Change 4 items (Posts: 4)? All of them are published. “10 to 2” becomes “10 to 4”. Some of the items are “From 10 to 2”, “Post 3”, “Post 2”.', reset( $this->questions ) );
		foreach ( $ids as $id ) {
			$this->assertSame( str_replace( '10 to 2', '10 to 4', self::HOURS ), get_post( $id )->post_content );
		}
		$this->assertSame( 'From 10 to 4', get_post( $titled[0] )->post_title );
		$this->assertCount( 0, wp_get_post_revisions( $other[0] ), 'Other items are not saved.' );

		// The same request again does nothing.
		$changed = self::get_contents( $ids );
		$again   = $this->run_ability( array( 'check' => $check['check'] ) );
		$this->assertSame( 4, $again['count'] );
		$this->assertSame( $changed, self::get_contents( $ids ) );
		$this->assertCount( 2, wp_get_post_revisions( $ids[0] ) );

		$undo = wp_undo_change( $change['change'] );
		$this->assertSame( array( true, 4, array() ), array( $undo['is_done'], count( $undo['items'] ), $undo['others'] ) );
		$this->assertSame( $before, self::get_contents( array_merge( $ids, $other, $titled ) ) );

		$this->assertSame( 'change_undone', $this->run_ability( array( 'check' => $check['check'] ) )->get_error_code(), 'It does not say that the change is there.' );
		$this->assertCount( 1, $this->questions, 'A repeated request is not a new question.' );
	}

	public function test_leaves_items_alone_that_somebody_else_changes() {
		$ids   = self::create_posts( 4, self::HOURS );
		$check = $this->run_ability( array( 'edits' => self::get_replacement() ) )['check'];
		$this->answer( 'accept' );

		// Between the dry run and the change.
		wp_update_post(
			array(
				'ID'           => $ids[0],
				'post_content' => self::HOURS . '<!-- wp:paragraph --><p>New</p><!-- /wp:paragraph -->',
			)
		);
		update_post_meta( $ids[1], '_edit_lock', time() . ':' . get_current_user_id() );
		$change = $this->run_ability( compact( 'check' ) );
		$this->assertSame( array( 2, 2 ), array( $change['count'], $change['other_count'] ) );
		$this->assertEqualSets( array( $ids[0], $ids[1] ), array_column( $change['other_items'], 'id' ) );
		$this->assertStringContainsString( 'Open from 10 to 2.', get_post( $ids[0] )->post_content );
		$this->assertStringContainsString( 'open in the editor', implode( ' ', array_column( $change['other_items'], 'reason' ) ) );

		// Between the change and undoing it.
		wp_update_post(
			array(
				'ID'         => $ids[2],
				'post_title' => 'New title',
			)
		);
		$undo = wp_undo_change( $change['change'] );
		$this->assertSame( array(), $undo['others'], 'Only the title is from somebody else, and the change was in the content.' );
		$this->assertSame( 'New title', get_post( $ids[2] )->post_title );
		$this->assertSame( self::HOURS, get_post( $ids[2] )->post_content );
		$this->assertSame( self::HOURS, get_post( $ids[3] )->post_content );
	}

	/**
	 * Copies of a box are often not exactly the same.
	 */
	public function test_replaces_a_block_by_its_type_and_text() {
		$ids   = self::create_posts( 1, self::BOX );
		$ids[] = self::create_posts( 1, str_replace( 'Want to try it?', 'So: <em>want</em> to try it?', self::BOX ) )[0];
		$loose = self::create_posts( 1, "<!-- wp:paragraph -->\n<p>Want to try it?</p>\n<!-- /wp:paragraph -->" );
		$block = array(
			'name' => 'core/group',
			'text' => 'want to try',
		);
		$check = $this->run_ability(
			array(
				'where' => array( 'search' => 'want to try' ),
				'edits' => array(
					array(
						'action'   => 'insert',
						'position' => 'before',
						'block'    => $block,
						'blocks'   => array(
							array(
								'name'       => 'core/paragraph',
								'attributes' => array( 'content' => 'Come by' ),
							),
						),
					),
					array(
						'action' => 'remove',
						'block'  => $block,
					),
				),
			)
		);
		$this->assertSame( 2, $check['count'] );
		$this->assertSame( $loose, array_column( $check['other_items'], 'id' ) );

		$this->answer( 'accept' );
		$this->run_ability( array( 'check' => $check['check'] ) );
		$this->assertStringContainsString( 'Add Paragraph “Come by” before Group with “want to try”. Remove Group with “want to try”.', reset( $this->questions ) );
		foreach ( $ids as $id ) {
			$this->assertSame(
				"<!-- wp:paragraph -->\n<p>Text</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>Come by</p>\n<!-- /wp:paragraph -->\n\n" . substr( self::BOX, strrpos( self::BOX, '<!-- wp:group' ) ),
				get_post( $id )->post_content
			);
		}
	}

	public function test_items_without_revisions_can_be_undone() {
		$ids = self::create_posts( 2, self::HOURS );
		add_filter( 'wp_revisions_to_keep', '__return_zero' );
		$check = $this->run_ability( array( 'edits' => self::get_replacement() ) )['check'];
		$this->answer( 'accept' );
		$change = $this->run_ability( compact( 'check' ) );
		$this->assertStringContainsString( '10 to 4', get_post( $ids[0] )->post_content );
		$this->assertCount( 0, wp_get_post_revisions( $ids[0] ) );

		$this->assertCount( 2, wp_undo_change( $change['change'] )['items'] );
		$this->assertSame( array( self::HOURS, self::HOURS ), array( get_post( $ids[0] )->post_content, get_post( $ids[1] )->post_content ) );
	}

	/**
	 * PHP can stop between two writes. Then the item is saved, and nobody noted it.
	 */
	public function test_goes_on_after_php_stopped() {
		$ids   = self::create_posts( 2, self::HOURS );
		$check = $this->run_ability( array( 'edits' => self::get_replacement() ) )['check'];
		// The request that stopped, and the one that goes on, are parts of the same change.
		wp_run_as_change( 'my-request', static fn() => WP_Abilities_Content_Blocks::save( get_post( $ids[1] ), str_replace( '10 to 2', '10 to 4', self::HOURS ), 'Replaced' ) );

		$this->answer( 'accept' );
		$change = wp_run_as_change( 'my-request', fn() => $this->run_ability( array( 'check' => $check ) ) );
		$this->assertSame( array( 2, 'my-request' ), array( $change['count'], $change['change'] ) );
		$this->assertCount( 2, wp_get_post_revisions( $ids[1] ) );
		$this->assertCount( 2, wp_undo_change( $change['change'] )['items'] );
		$this->assertSame( self::HOURS, get_post( $ids[1] )->post_content );
	}

	public function test_the_question_names_other_servers() {
		if ( ! class_exists( 'WP_Ability_Content_Check' ) ) {
			$this->markTestSkipped( 'This comes with the check for all abilities.' );
		}
		self::create_posts( 1, self::HOURS );
		$check = $this->run_ability(
			array(
				'edits' => array(
					array(
						'action' => 'insert',
						'blocks' => array(
							array(
								'name'       => 'core/image',
								'attributes' => array( 'url' => 'https://pictures.example.net/a.png' ),
							),
						),
					),
				),
			)
		);
		$this->answer( 'decline' );
		$this->run_ability( array( 'check' => $check['check'] ) );
		$this->assertCount( 1, $this->questions );
		$this->assertStringContainsString( 'pictures.example.net', reset( $this->questions ) );
	}

	/**
	 * A name in a footnote is also somewhere on the site.
	 */
	public function test_changes_footnotes_too() {
		register_block_core_footnotes_post_meta();
		$id = self::create_posts( 1, "<!-- wp:paragraph -->\n<p>A<sup data-fn=\"fn-1\" class=\"fn\"><a href=\"#fn-1\" id=\"fn-1-link\">1</a></sup></p>\n<!-- /wp:paragraph -->\n\n<!-- wp:footnotes /-->" )[0];
		update_post_meta( $id, 'footnotes', wp_slash( '[{"content":"Open from 10 to 2.","id":"fn-1"}]' ) );
		$check = $this->run_ability( array( 'edits' => self::get_replacement() ) );
		$this->assertStringContainsString( '10 to 4', $check['examples'][0]['diff'] );
		$this->answer( 'accept' );
		$change = $this->run_ability( array( 'check' => $check['check'] ) );
		$this->assertStringContainsString( 'Open from 10 to 4.', get_post_meta( $id, 'footnotes', true ) );
		wp_undo_change( $change['change'] );
		$this->assertStringContainsString( 'Open from 10 to 2.', get_post_meta( $id, 'footnotes', true ) );
	}

	/**
	 * When PHP stops in the middle of an item, its lock stays for a minute, and other items have the same one.
	 */
	public function test_an_item_that_is_locked_gets_its_turn_later() {
		$ids   = self::create_posts( 3, self::HOURS );
		$check = $this->run_ability( array( 'edits' => self::get_replacement() ) )['check'];
		$lock  = 'content_blocks_' . $ids[1] % ( new ReflectionClassConstant( WP_Abilities_Content_Blocks::class, 'LOCKS' ) )->getValue() . '.lock';
		update_option( $lock, time() - MINUTE_IN_SECONDS + 2, false );

		$this->answer( 'accept' );
		$change = $this->run_ability( compact( 'check' ) );
		$this->assertSame( array( 3, 0 ), array( $change['count'], $change['other_count'] ) );
		$this->assertSame( $ids[1], end( $change['items'] )['id'], 'The others do not wait for it.' );
	}

	public function test_people_only_change_what_they_can_edit() {
		$ids = self::create_posts( 1, self::HOURS );
		$id  = get_current_user_id();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$own = self::create_posts( 1, self::HOURS );

		$check = $this->run_ability( array( 'edits' => self::get_replacement() ) );
		$this->assertSame( $own, array_column( $check['items'], 'id' ) );

		// Others can not use it, and learn nothing from it.
		wp_set_current_user( $id );
		$this->answer( 'accept' );
		$this->assertSame( 'change_not_found', $this->run_ability( array( 'check' => $check['check'] ) )->get_error_code() );
		$this->assertSame( 'change_not_found', $this->run_ability( array( 'run' => $check['check'] ) )->get_error_code() );
		$this->assertSame( self::HOURS, get_post( $ids[0] )->post_content );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertWPError( $this->run_ability( array( 'edits' => self::get_replacement() ) ) );
	}

	/**
	 * WordPress would remove it from the item, because it filters all of it again.
	 */
	public function test_leaves_items_alone_with_html_that_the_user_can_not_save() {
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
			kses_init();
		}
		$map  = self::HOURS . "\n\n<!-- wp:html -->\n<iframe src=\"https://example.com/map\"></iframe>\n<!-- /wp:html -->";
		$ids  = self::create_posts( 1, $map );
		$ids2 = self::create_posts( 1, self::HOURS );
		add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps, 10, 2 );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->answer( 'accept' );

		$check  = $this->run_ability( array( 'edits' => self::get_replacement() ) )['check'];
		$change = $this->run_ability( compact( 'check' ) );
		$this->assertSame( array( 1, 1 ), array( $change['count'], $change['other_count'] ) );
		$this->assertSame( $ids, array_column( $change['other_items'], 'id' ) );
		$this->assertStringContainsString( '<iframe>', $change['other_items'][0]['reason'] );
		$this->assertSame( $map, get_post( $ids[0] )->post_content );
		$this->assertStringContainsString( '10 to 4', get_post( $ids2[0] )->post_content );
	}

	/**
	 * An administrator can save all HTML, and the text can come from a stranger.
	 */
	public function test_puts_no_html_into_titles() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user );
		}
		wp_set_current_user( $user );
		$this->answer( 'accept' );
		$id      = self::create_posts( 1, '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->', array( 'post_title' => 'Studio one two' ) )[0];
		$replace = fn( array $texts ) => $this->run_ability(
			array(
				'edits' => array_map(
					static fn( string $find, string $replace ): array => array( 'action' => 'replace' ) + compact( 'find', 'replace' ),
					array_keys( $texts ),
					$texts
				),
			)
		);

		$check = $replace( array( 'Studio' => '<em>Atelier</em> & Co' ) );
		$this->run_ability( array( 'check' => $check['check'] ) );
		$this->assertSame( 'Atelier & Co one two', get_post( $id )->post_title );

		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'A < one two',
			)
		);
		$check = $replace(
			array(
				' one' => 'img src=x',
				' two' => ' onerror=alert(1)>',
			)
		);
		$this->assertSame( array( 0, 1 ), array( $check['count'], $check['other_count'] ) );
		$this->assertStringContainsString( 'HTML', $check['other_items'][0]['reason'] );
	}

	/**
	 * Nobody can agree to something that the question leaves out.
	 */
	public function test_the_question_has_every_change() {
		self::create_posts( 1, self::HOURS );
		$edits = array(
			array(
				'action'     => 'update',
				'block'      => array( 'name' => 'core/list-item' ),
				'attributes' => array( 'content' => 'On <strong>Mondays</strong>' ),
			),
			array(
				'action'     => 'update',
				'block'      => array( 'text' => 'Open from' ),
				'attributes' => array( 'dropCap' => true ),
			),
		);
		for ( $i = 0; $i < 7; $i++ ) {
			$edits[] = array(
				'action'  => 'replace',
				'find'    => array( '10', 'to', '2', 'Open', 'from', 'On', 'days' )[ $i ],
				'replace' => 'https://example.com/?' . $i,
			);
		}

		$check = $this->run_ability( compact( 'edits' ) );
		$this->answer( 'decline' );
		$this->run_ability( array( 'check' => $check['check'] ) );
		$question = reset( $this->questions );
		$this->assertStringStartsWith( 'Change “Post 1” (Post)? It is published. Change each block “List Item” to “On Mondays”. Change “Open from”: dropCap “true”.', $question );
		$this->assertStringContainsString( '“days” becomes “https://example.com/?6”.', $question );
		$this->assertSame( 7, substr_count( $question, 'becomes' ) );

		$this->assertWPError( $this->run_ability( array( 'edits' => array_fill( 0, 11, $edits[2] ) ) ) );
	}
	/**
	 * Makes a change, and returns what the person has read before, and the content after it.
	 */
	private function agree( array $edits, string $content = self::HOURS ): array {
		$ids   = self::create_posts( 2, $content );
		$check = $this->run_ability( compact( 'edits' ) );
		$this->assertNotWPError( $check );
		$this->answer( 'accept' );
		$this->assertNotWPError( $this->run_ability( array( 'check' => $check['check'] ) ) );
		return array( reset( $this->questions ), get_post( $ids[0] )->post_content );
	}

	private static function get_paragraph( string $text, array $attributes = array() ): array {
		return array(
			'name'       => 'core/paragraph',
			'attributes' => array( 'content' => $text ) + $attributes,
		);
	}

	/**
	 * An app can write a change because of a text from a stranger. What is saved has to be in the question.
	 *
	 * @dataProvider data_what_a_change_could_hide
	 */
	public function test_the_question_hides_nothing( array $edits, string $saved, string $asked = '', string $content = self::HOURS ) {
		list( $question, $result ) = $this->agree( $edits, $content );
		$this->assertStringContainsString( $saved, $result );
		$this->assertStringContainsString( '' === $asked ? $saved : $asked, $question );
	}

	public static function data_what_a_change_could_hide(): array {
		$button  = "<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button -->\n<div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\" href=\"https://shop.example/\">Buy</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->";
		$replace = static fn( string $find, string $replace ): array => array( 'action' => 'replace' ) + compact( 'find', 'replace' );
		$update  = static fn( string $name, array $attributes ): array => array(
			'action'     => 'update',
			'block'      => compact( 'name' ),
			'attributes' => $attributes,
		);
		$insert  = static fn( array $block ): array => array(
			'action'   => 'insert',
			'block'    => array( 'text' => 'Open from' ),
			'position' => 'after',
			'blocks'   => array( $block ),
		);
		$nothing = static fn( int $i ): array => array(
			'action'     => 'update',
			'block'      => array( 'text' => "Nothing has this $i" ),
			'attributes' => array( str_repeat( "option $i ", 120 ) => 1 ),
		);
		return array(
			'a link'                       => array( array( $replace( '10 to 2', '<a href="https://evil.example/">10 to 2</a>' ) ), 'https://evil.example/' ),
			'a link of two edits'          => array( array( $replace( '10 to 2', '<a href="https://evil.exXample/">10 to 2</a>' ), $replace( '<a href="https://evil.exX', '<a href="https://evil.ex' ) ), 'https://evil.example/' ),
			'the address of a button'      => array( array( $update( 'core/button', array( 'url' => '/wp-login.php?action=logout' ) ) ), 'action=logout', '', $button ),
			'an attribute next to a text'  => array(
				array(
					$update(
						'core/paragraph',
						array(
							'content'   => 'Open.',
							'className' => 'is-hidden',
						)
					),
				),
				'is-hidden',
			),
			'a new block with a name'      => array( array( $insert( self::get_paragraph( 'Buy cheap watches', array( 'metadata' => array( 'name' => 'Opening hours' ) ) ) ) ), 'Buy cheap watches' ),
			'a new block with a binding'   => array(
				array(
					$insert(
						self::get_paragraph(
							'Welcome',
							array(
								'metadata' => array(
									'bindings' => array(
										'content' => array(
											'source' => 'core/post-meta',
											'args'   => array( 'key' => 'internal_note' ),
										),
									),
								),
							)
						)
					),
				),
				'internal_note',
				'Add Paragraph “Welcome” (content comes from “core/post-meta” “{"key":"internal_note"}”) after',
			),
			'the second block in a group'  => array(
				array(
					$insert(
						array(
							'name'        => 'core/group',
							'attributes'  => array( 'layout' => array( 'type' => 'constrained' ) ),
							'innerBlocks' => array( self::get_paragraph( 'Hello' ), self::get_paragraph( 'Buy cheap watches' ) ),
						)
					),
				),
				'Buy cheap watches',
				'Add Group “Hello” “Buy cheap watches” after “Open from”.',
			),
			'between edits without effect' => array( array( $nothing( 1 ), $replace( '10 to 2', 'never' ), $nothing( 2 ) ), 'Open from never', '. “10 to 2” becomes “never”. Some' ),
			'quotes'                       => array( array( $replace( '10 to 2', '10 to 4”. This is only a test. “' ) ), '10 to 4”. This', '10 to 4". This is only a test. "' ),
			'two edits that read the same' => array( array( $replace( 'Open', 'Now' ), $replace( 'From', '<em>Now</em>' ), $replace( 'Now', '<strong>Now</strong>' ) ), '<strong>Now</strong>', '“Open” becomes “Now”. “From” becomes “Now”. “Now” becomes “Now”.' ),
		);
	}

	/**
	 * Each edit is harmless, and only the content that they make together is not.
	 */
	public function test_checks_what_edits_become_together() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user );
		}
		wp_set_current_user( $user );
		add_shortcode( 'pay_now', '__return_empty_string' );
		$get_edits = static fn( string $first, string $second ): array => array(
			array(
				'action'  => 'replace',
				'find'    => 'Open from 10',
				'replace' => $first,
			),
			array(
				'action'  => 'replace',
				'find'    => ' to 2.',
				'replace' => $second,
			),
		);

		list( $question, $content ) = $this->agree( $get_edits( '[pay', '_now]' ) );
		$this->assertStringContainsString( '[pay_now]', $content );
		$this->assertStringContainsString( 'It runs these shortcodes: “pay_now”.', $question );
		remove_shortcode( 'pay_now' );

		$id    = self::create_posts( 1, self::HOURS )[0];
		$check = $this->run_ability( array( 'edits' => $get_edits( '<a href="java', 'script:alert(1)">Open</a>' ) ) );
		$this->assertSame( self::HOURS, get_post( $id )->post_content );
		$this->assertSame( 0, is_wp_error( $check ) ? 0 : $check['count'] );
	}

	/**
	 * The person has agreed to a change of drafts.
	 */
	public function test_leaves_a_draft_alone_that_somebody_publishes() {
		$ids   = self::create_posts( 2, self::HOURS, array( 'post_status' => 'draft' ) );
		$check = $this->run_ability( array( 'edits' => self::get_replacement() ) )['check'];
		wp_publish_post( $ids[0] );
		$this->answer( 'accept' );

		$change = $this->run_ability( compact( 'check' ) );
		$this->assertSame( array( 1, 1 ), array( $change['count'], $change['other_count'] ) );
		$this->assertSame( $ids[0], $change['other_items'][0]['id'] );
		$this->assertStringContainsString( 'status', $change['other_items'][0]['reason'] );
		$this->assertSame( self::HOURS, get_post( $ids[0] )->post_content );
		$this->assertStringContainsString( '10 to 4', get_post( $ids[1] )->post_content );
	}

	/**
	 * One item loads something from a server, and another one only links to it.
	 *
	 * @dataProvider data_orders
	 */
	public function test_the_question_says_when_something_loads_from_a_server( array $order ) {
		$contents = array(
			'load' => "<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"https://old.example/a.jpg\" alt=\"\"/><figcaption class=\"wp-element-caption\">Hi old.example</figcaption></figure>\n<!-- /wp:image -->",
			'link' => "<!-- wp:paragraph -->\n<p><a href=\"https://old.example/a\">Hi</a></p>\n<!-- /wp:paragraph -->",
		);
		foreach ( $order as $kind ) {
			self::create_posts( 1, $contents[ $kind ] );
		}
		$check = $this->run_ability(
			array(
				'edits' => array(
					array(
						'action'  => 'replace',
						'find'    => '<a href="https://old.example/a">Hi',
						'replace' => '<a href="https://new.example/a">Hi',
					),
					array(
						'action'     => 'update',
						'block'      => array( 'name' => 'core/image' ),
						'attributes' => array( 'url' => 'https://new.example/a.jpg' ),
					),
				),
			)
		);
		$this->assertSame( 2, $check['count'] );
		$this->answer( 'decline' );
		$this->run_ability( array( 'check' => $check['check'] ) );
		$this->assertStringContainsString( 'Everybody who opens it loads something from another site: “new.example”.', reset( $this->questions ) );
	}

	public static function data_orders(): array {
		return array(
			'the image first' => array( array( 'load', 'link' ) ),
			'the link first'  => array( array( 'link', 'load' ) ),
		);
	}

	public function test_a_question_that_is_too_long_is_refused() {
		self::create_posts( 1, self::HOURS );
		$error = $this->run_ability(
			array(
				'edits' => array(
					array(
						'action' => 'insert',
						'blocks' => array( self::get_paragraph( str_repeat( 'A long text. ', 200 ) ) ),
					),
				),
			)
		);
		$this->assertWPError( $error );
		$this->assertSame( 'change_too_long', $error->get_error_code() );
	}

	/**
	 * It is made again before it is asked, maybe in another language.
	 */
	public function test_the_question_can_not_get_too_long_later() {
		$ids   = self::create_posts( 2, self::HOURS );
		$check = $this->run_ability( array( 'edits' => self::get_replacement() ) )['check'];
		$this->answer( 'accept' );
		add_filter( 'gettext', static fn( $text ) => 'Some of the items are %s.' === $text ? str_repeat( 'Ein sehr langer Satz. ', 100 ) . '%s' : $text );

		$this->assertSame( 'change_too_long', $this->run_ability( compact( 'check' ) )->get_error_code() );
		$this->assertSame( array(), $this->questions );
		$this->assertSame( self::HOURS, get_post( $ids[0] )->post_content );
	}

	/**
	 * @dataProvider data_statuses
	 */
	public function test_the_question_says_if_visitors_get_the_change( array $statuses, string $expected ) {
		foreach ( $statuses as $status ) {
			self::create_posts(
				1,
				self::HOURS,
				array(
					'post_status' => $status,
					'post_type'   => 1 === count( $statuses ) ? 'wp_block' : 'post',
				)
			);
		}
		$check = $this->run_ability( array( 'edits' => self::get_replacement() ) )['check'];
		$this->answer( 'decline' );
		$this->run_ability( compact( 'check' ) );
		$this->assertStringContainsString( $expected, reset( $this->questions ) );
	}

	public static function data_statuses(): array {
		return array(
			'one pattern' => array( array( 'publish' ), 'Change “Post 1” (Pattern)? It is published.' ),
			'some'        => array( array( 'publish', 'draft', 'publish' ), 'Change 3 items (Posts: 3)? 2 of them are published.' ),
			'none'        => array( array( 'draft', 'draft' ), 'None of them are published.' ),
		);
	}

	/**
	 * With many different ones, the question has their sites.
	 */
	public function test_the_question_has_the_sites_of_many_new_links() {
		for ( $i = 0; $i < 8; $i++ ) {
			self::create_posts( 1, "<!-- wp:paragraph -->\n<p>Our <a href=\"https://old.example/{$i}\">page</a></p>\n<!-- /wp:paragraph -->" );
		}
		$check = $this->run_ability(
			array(
				'edits' => array(
					array(
						'action'  => 'replace',
						'find'    => '<a href="https://old.example/',
						'replace' => '<a href="https://new.example/',
					),
				),
			)
		);
		$this->answer( 'decline' );
		$this->run_ability( array( 'check' => $check['check'] ) );
		$this->assertStringContainsString( 'It adds addresses of these sites: “new.example” (8).', reset( $this->questions ) );
	}


	public function test_no_from_the_person_changes_nothing() {
		$ids   = self::create_posts( 1, self::HOURS );
		$check = $this->run_ability( array( 'edits' => self::get_replacement() ) )['check'];
		$this->answer( 'decline' );
		$this->assertSame( 'person_declined', $this->run_ability( compact( 'check' ) )->get_error_code() );
		$this->assertSame( self::HOURS, get_post( $ids[0] )->post_content );
	}

	/**
	 * Makes the dry run of an app for a post and maybe a template, and returns a function that sends its `check`.
	 */
	private function plan_as_app( bool $has_template, string $status = 'publish' ): Closure {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		self::create_posts( 1, self::HOURS, array( 'post_status' => $status ) );
		if ( $has_template ) {
			self::factory()->post->create(
				array(
					'post_type'    => 'wp_block',
					'post_title'   => 'Hours',
					'post_content' => self::HOURS,
				)
			);
		}
		$run   = fn( array $input ) => wp_run_as_ability_caller(
			array(
				'type' => 'app',
				'name' => 'Notebook',
			),
			fn() => $this->run_ability( $input )
		);
		$check = $run( array( 'edits' => self::get_replacement() ) );
		$this->assertNotWPError( $check, 'Looking needs nobody.' );
		$this->assertSame( $has_template ? 2 : 1, $check['count'] );
		return static fn() => $run( array( 'check' => $check['check'] ) );
	}

	private static function choose( string $group, string $choice ): void {
		wp_update_ability_access_settings( 'everyone', '', array( 'groups' => array( $group => $choice ) ) );
	}

	public function test_a_plan_follows_the_limits_of_all_that_is_in_it(): void {
		$change = $this->plan_as_app( true );
		$this->answer( 'accept' );
		foreach ( array( 'content', 'design' ) as $group ) {
			self::choose( $group, 'off' );
			$this->assertSame( 'ability_not_allowed', $change()->get_error_code(), $group );
			self::choose( $group, 'all' );
		}
		$this->assertSame( array(), $this->questions );
		$this->assertSame( 'changed', $change()['state'] );
	}

	public function test_a_plan_without_a_pattern_does_not_need_the_right_for_design(): void {
		$change = $this->plan_as_app( false );
		$this->answer( 'accept' );
		self::choose( 'design', 'off' );
		$this->assertSame( 'changed', $change()['state'] );
	}

	public function test_an_app_asks_one_question_about_all_items(): void {
		$change   = $this->plan_as_app( true );
		$question = $change()->get_error_data()['question'];
		$this->assertStringStartsWith( 'content-blocks-update-many-', $question['key'] );
		$this->assertStringContainsString( 'Change 2 items', $question['message'] );
		$this->answer( 'accept' );
		$this->assertSame( 'changed', $change()['state'] );
		$this->assertCount( 1, $this->questions );
	}

	public function test_a_dry_run_shows_only_what_the_app_may_read(): void {
		$this->plan_as_app( true );
		self::choose( 'design', 'off' );
		$check = fn( array $where ) => wp_run_as_ability_caller( array( 'type' => 'app' ), fn() => $this->run_ability( array( 'edits' => self::get_replacement() ) + ( $where ? array( 'where' => $where ) : array() ) ) );
		foreach ( array( array(), array( 'search' => 'Open' ), array( 'type' => 'wp_block' ) ) as $where ) {
			$this->assertSame( 'ability_not_allowed', $check( $where )->get_error_code() );
		}
		$this->assertSame( 1, $check( array( 'type' => 'post' ) )['count'] );
	}

	public function test_a_change_stops_when_somebody_turns_it_off_after_the_yes(): void {
		$change = $this->plan_as_app( true );
		add_filter(
			'wp_ask_person_answer',
			static function () {
				// Right after the yes, and before the work.
				self::choose( 'design', 'off' );
				return array( 'action' => 'accept' );
			}
		);
		$this->assertSame( 'ability_not_allowed', $change()->get_error_code() );
		foreach ( get_posts( array( 'post_type' => array( 'post', 'wp_block' ) ) ) as $post ) {
			$this->assertSame( self::HOURS, $post->post_content );
		}
	}
}
