<?php
/**
 * Tests for footnotes in the abilities for blocks. The note is in the text there, and in a post meta on the site.
 *
 * @package WordPress
 * @subpackage Abilities_API
 *
 * @covers WP_Block_Footnotes
 *
 * @group abilities-api
 * @group blocks
 */
class Tests_Abilities_API_WpFootnotesInAbilities extends WP_UnitTestCase {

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
		register_block_core_footnotes_post_meta();
		$this->log_in( 'administrator' );
	}

	private function log_in( string $role ): void {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		if ( is_multisite() && 'administrator' === $role ) {
			grant_super_admin( $id );
		}
		wp_set_current_user( $id );
		kses_init();
	}

	private static function p( string $text ): array {
		return array(
			'name'       => 'core/paragraph',
			'attributes' => array( 'content' => $text ),
		);
	}

	private function run_ability( string $name, array $input ) {
		return wp_get_ability( "core/$name" )->execute( $input );
	}

	private function create( string ...$texts ): int {
		$result = $this->run_ability(
			'content-create',
			array(
				'data' => array(
					'type'   => 'post',
					'title'  => 'Raku',
					'status' => 'publish',
					'blocks' => array_map( array( self::class, 'p' ), $texts ),
				),
			)
		);
		$this->assertNotWPError( $result );
		return $result['id'];
	}

	private static function where( int $id ): array {
		return array(
			'type' => 'post',
			'id'   => $id,
		);
	}

	/** Returns the blocks as an agent reads them. */
	private function read( int $id ): array {
		$where = array( 'where' => self::where( $id ) );
		$refs  = array_column( $this->run_ability( 'content-blocks-get', $where )['blocks'], 'ref' );
		return $this->run_ability( 'content-blocks-get', $where + array( 'refs' => $refs ) )['blocks'];
	}

	private function edit( int $id, array ...$edits ) {
		return $this->run_ability(
			'content-blocks-update',
			array(
				'where' => self::where( $id ),
				'edits' => $edits,
			)
		);
	}

	/** Changes the text of a block. */
	private function write( int $id, int $index, string $text ): array {
		$result = $this->edit(
			$id,
			array(
				'action'     => 'update',
				'ref'        => $this->read( $id )[ $index ]['ref'],
				'attributes' => array( 'content' => $text ),
			)
		);
		$this->assertNotWPError( $result );
		return $result;
	}

	/** Checks that each number has its note, and each note its number. Returns the notes in their order. */
	private function get_notes( int $id ): array {
		clean_post_cache( $id );
		$content = get_post( $id )->post_content;
		$notes   = json_decode( (string) get_post_meta( $id, 'footnotes', true ), true ) ?? array();
		// The filter for people without all HTML writes the attributes in another order.
		$expected = current_user_can( 'unfiltered_html' ) ? 'data-fn="([^"]+)" class="fn"' : 'class="fn" data-fn="([^"]+)"';
		preg_match_all( "~<sup {$expected}><a href=\"#([^\"]+)\" id=\"([^\"]+)-link\">(\d+)</a></sup>~", $content, $matches );
		$this->assertSame( substr_count( $content, '<sup' ), count( $matches[0] ), $content );
		$ids = array_column( $notes, 'id' );
		$this->assertSame( array( $ids, $ids, $ids ), array_slice( $matches, 1, 3 ) );
		$this->assertSame( array_map( 'strval', $ids ? range( 1, count( $ids ) ) : array() ), $matches[4], 'The numbers follow the text.' );
		$this->assertSame( array_unique( $ids ), $ids );
		if ( $ids ) {
			$this->assertSame( 1, substr_count( $content, '<!-- wp:footnotes /-->' ) );
		}
		$this->assertSame( array(), WP_Block_Markup::validate( $content, 'post' ) );
		return array_column( $notes, 'content' );
	}

	public function test_creates_reads_changes_and_removes_them_with_their_text() {
		$id = $this->create( 'Raku is old.<sup class="fn">Since about <em>1580</em>.</sup> It smokes.<sup class="fn">See “Kilns”.</sup>', 'It is fast.<sup class="fn">Less than an hour.</sup>' );
		$this->assertSame( array( 'Since about <em>1580</em>.', 'See “Kilns”.', 'Less than an hour.' ), $this->get_notes( $id ) );

		// The page shows them.
		$GLOBALS['post'] = get_post( $id );
		setup_postdata( $GLOBALS['post'] );
		$html = apply_filters( 'the_content', get_post( $id )->post_content );
		$this->assertStringContainsString( 'Less than an hour. <a href="#', $html );

		// Reading has the note at its place, and an ID, so that it stays the same one.
		$blocks = $this->read( $id );
		$this->assertSame( 1, preg_match( '~^It is fast\.<sup data-fn="(fn-[a-z0-9-]+)" class="fn">Less than an hour\.</sup>$~', $blocks[1]['attributes']['content'], $matches ) );
		$outline = $this->run_ability( 'content-blocks-get', array( 'where' => self::where( $id ) ) );
		$this->assertSame( 'It is fast. [Less than an hour.]', $outline['blocks'][1]['text'] );

		// Changing the note is changing the text. The others stay the same ones.
		$ids = array_column( json_decode( get_post_meta( $id, 'footnotes', true ), true ), 'id' );
		$this->write( $id, 1, str_replace( 'an hour', 'one hour', $blocks[1]['attributes']['content'] ) );
		$this->assertSame( 'Less than one hour.', $this->get_notes( $id )[2] );
		$this->assertSame( $ids, array_column( json_decode( get_post_meta( $id, 'footnotes', true ), true ), 'id' ) );

		// A new one before the others gets the first number.
		$this->edit(
			$id,
			array(
				'action'   => 'insert',
				'position' => 'start',
				'blocks'   => array( self::p( 'First<sup class="fn">New</sup>' ) ),
			)
		);
		$this->assertSame( array( 'New', 'Since about <em>1580</em>.', 'See “Kilns”.', 'Less than one hour.' ), $this->get_notes( $id ) );

		// Removing the text removes the note, also with the whole block.
		$this->write( $id, 1, 'Raku is old. It smokes.' );
		$this->assertSame( array( 'New', 'Less than one hour.' ), $this->get_notes( $id ) );
		foreach ( array( 2, 0 ) as $index ) {
			$this->edit(
				$id,
				array(
					'action' => 'remove',
					'ref'    => $this->read( $id )[ $index ]['ref'],
				)
			);
		}
		$this->assertSame( array(), $this->get_notes( $id ) );
	}

	public function test_moving_a_block_changes_the_numbers() {
		$id     = $this->create( 'A<sup class="fn">a</sup>', 'B<sup class="fn">b</sup>' );
		$blocks = $this->read( $id );
		$this->edit(
			$id,
			array(
				'action'   => 'move',
				'ref'      => $blocks[1]['ref'],
				'position' => 'before',
				'to'       => $blocks[0]['ref'],
			)
		);
		$this->assertSame( array( 'b', 'a' ), $this->get_notes( $id ) );
	}

	public function test_finds_and_replaces_text_in_a_note() {
		$id    = $this->create( 'Our studio.<sup class="fn">Studio Nord, founded in 2011. Grüße.</sup>' );
		$found = $this->run_ability( 'content-blocks-query', array( 'where' => array( 'search' => 'founded' ) ) )['items'];
		$this->assertSame( array( $id ), array_column( $found, 'id' ) );
		$this->assertCount( 1, $this->run_ability( 'content-blocks-query', array( 'where' => array( 'search' => 'grüße studio' ) ) )['items'] );

		$result = $this->edit(
			$id,
			array(
				'action'  => 'replace',
				'find'    => 'Studio Nord',
				'replace' => 'Atelier Nord',
			)
		);
		$this->assertStringContainsString( 'Atelier Nord', $result['diff'] );
		$this->assertSame( array( 'Atelier Nord, founded in 2011. Grüße.' ), $this->get_notes( $id ) );
	}

	public function test_undo_brings_the_note_back() {
		$id     = $this->create( 'A<sup class="fn">a</sup>', 'B' );
		$before = array( get_post( $id )->post_content, get_post_meta( $id, 'footnotes', true ) );
		$result = $this->write( $id, 0, 'A' );
		$this->assertSame( array(), $this->get_notes( $id ) );
		$this->run_ability(
			'content-blocks-undo',
			array(
				'where'    => self::where( $id ),
				'revision' => $result['revision'],
			)
		);
		$this->assertSame( array( 'a' ), $this->get_notes( $id ) );
		$this->assertSame( $before, array( get_post( $id )->post_content, get_post_meta( $id, 'footnotes', true ) ) );
	}

	/**
	 * Each new note changes the numbers of the others, in blocks that have nothing to do with it.
	 */
	public function test_undoing_an_older_request_keeps_the_newer_notes() {
		$id     = $this->create( 'A', 'B', 'C<sup class="fn">c</sup>' );
		$before = array( get_post( $id )->post_content, $this->get_notes( $id ) );
		wp_run_as_change( 'first', fn() => $this->write( $id, 0, 'A<sup class="fn">a</sup>' ) );
		wp_run_as_change( 'second', fn() => $this->write( $id, 1, 'B<sup class="fn">b</sup>' ) );
		$text = $this->read( $id )[2]['attributes']['content'];
		wp_run_as_change( 'third', fn() => $this->write( $id, 2, str_replace( '>c<', '>another c<', $text ) ) );
		$this->assertSame( array( 'a', 'b', 'another c' ), $this->get_notes( $id ) );

		$this->assertSame( array(), wp_undo_change( 'first' )['others'] );
		$this->assertSame( array( 'b', 'another c' ), $this->get_notes( $id ) );
		$this->assertSame( array(), wp_undo_change( 'third' )['others'] );
		$this->assertSame( array( 'b', 'c' ), $this->get_notes( $id ) );
		$this->assertSame( array(), wp_undo_change( 'second' )['others'] );
		$this->assertSame( $before, array( get_post( $id )->post_content, $this->get_notes( $id ) ) );
	}

	public function test_authors_can_do_the_same() {
		$this->log_in( 'author' );
		$this->assertFalse( current_user_can( 'unfiltered_html' ) );
		$this->test_undoing_an_older_request_keeps_the_newer_notes();
		$this->test_undo_brings_the_note_back();
	}

	public function test_undoing_a_note_that_a_person_changed_since_leaves_it() {
		$id = $this->create( 'A', 'B' );
		wp_run_as_change( 'first', fn() => $this->write( $id, 0, 'A<sup class="fn">a</sup>' ) );
		update_post_meta( $id, 'footnotes', wp_slash( str_replace( '"a"', '"by a person"', get_post_meta( $id, 'footnotes', true ) ) ) );
		$undo = wp_undo_change( 'first' );
		$this->assertSame( array( 'Paragraph “A [by a person]”' ), $undo['others'][0]['blocks'] );
		$this->assertSame( array( 'by a person' ), $this->get_notes( $id ) );
	}

	/**
	 * Content can come with the numbers, as WordPress stores it, or with the notes.
	 */
	public function test_raw_content_keeps_its_notes() {
		$id      = $this->create( 'A<sup class="fn">a</sup>', 'B<sup class="fn">b</sup>' );
		$blocks  = parse_blocks( get_post( $id )->post_content );
		$content = serialize_block( $blocks[2] ) . "\n\n" . '<!-- wp:paragraph --><p>C<sup class="fn">c</sup></p><!-- /wp:paragraph -->';
		$result  = $this->run_ability(
			'content-update',
			array(
				'where' => self::where( $id ),
				'data'  => array( 'content' => $content ),
			)
		);
		$this->assertNotWPError( $result );
		$this->assertSame( array( 'b', 'c' ), $this->get_notes( $id ) );
	}

	public function test_a_copied_block_gets_a_note_of_its_own() {
		$id = $this->create( 'A<sup class="fn">a</sup>' );
		$this->edit(
			$id,
			array(
				'action' => 'insert',
				'blocks' => array( self::p( $this->read( $id )[0]['attributes']['content'] ) ),
			)
		);
		$this->assertSame( array( 'a', 'a' ), $this->get_notes( $id ) );
	}

	/**
	 * @dataProvider data_what_is_not_possible
	 */
	public function test_says_what_is_not_possible( string $code, array $block, string $type = 'post' ) {
		$id     = self::factory()->post->create(
			array(
				'post_type'    => $type,
				'post_content' => '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->',
			)
		);
		$result = $this->run_ability(
			'content-blocks-update',
			array(
				'where' => array(
					'type' => $type,
					'id'   => $id,
				),
				'edits' => array(
					array(
						'action' => 'insert',
						'blocks' => array( $block ),
					),
				),
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->', get_post( $id )->post_content );
	}

	public static function data_what_is_not_possible(): array {
		return array(
			'a script in it' => array( 'unsafe_html', self::p( 'A<sup class="fn">a<b onclick="alert(1)">b</b></sup>' ) ),
			'only a number'  => array( 'footnote_without_text', self::p( 'A<sup class="fn">1</sup>' ) ),
			'nothing in it'  => array( 'footnote_without_text', self::p( 'A<sup class="fn"></sup>' ) ),
			'synced pattern' => array( 'footnote_not_supported', self::p( 'A<sup class="fn">a</sup>' ), 'wp_block' ),
		);
	}

	public function test_other_superscript_is_no_footnote() {
		$id = $this->create( 'm<sup>2</sup> and x<sup class="function">n</sup>' );
		$this->assertStringContainsString( 'm<sup>2</sup> and x<sup class="function">n</sup>', get_post( $id )->post_content );
		$this->assertSame( '', get_post_meta( $id, 'footnotes', true ) );
		$this->assertStringNotContainsString( 'wp:footnotes', get_post( $id )->post_content );
	}

	/**
	 * Something else can leave a number without a note. The editor shows it with an empty note.
	 */
	public function test_a_change_elsewhere_keeps_a_number_without_a_note() {
		$id = $this->create( 'A<sup class="fn">a</sup>', 'B' );
		delete_post_meta( $id, 'footnotes' );
		$this->write( $id, 1, 'C' );
		$this->assertSame( array( '' ), $this->get_notes( $id ) );
	}
}
