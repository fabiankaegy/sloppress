<?php

declare( strict_types=1 );

/**
 * Tests for the core/content-blocks-query, -get, -update, and -undo abilities.
 *
 * @covers WP_Abilities_Content_Blocks
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpRegisterCoreContentBlocksAbilities extends WP_UnitTestCase {

	const CONTENT = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Hi</h2>\n<!-- /wp:heading -->\n\n<!-- wp:separator   /-->";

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

	private function log_in( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	private function create_page(): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Page',
				'post_content' => self::CONTENT,
			)
		);
	}

	/**
	 * In a network, only super admins save HTML without a filter. For all others, WordPress
	 * writes the blocks again, so their source is not exactly what a test has sent.
	 */
	private function get_stored( int $id ): string {
		return get_post( $id )->post_content;
	}

	private function execute( string $ability, int $id, array $input = array() ) {
		$where = array(
			'type' => 'page',
			'id'   => $id,
		);
		return wp_get_ability( "core/content-blocks-{$ability}" )->execute( array( 'where' => $where ) + $input );
	}

	private function get_edit( int $id, string $text ): array {
		return array(
			'edits' => array(
				array(
					'action'     => 'update',
					'ref'        => $this->execute( 'get', $id )['blocks'][0]['ref'],
					'attributes' => array( 'content' => $text ),
				),
			),
		);
	}

	private function create_with_paragraphs( array $texts, array $args = array() ): int {
		$content = implode( "\n\n", array_map( static fn( $text ) => "<!-- wp:paragraph -->\n<p>{$text}</p>\n<!-- /wp:paragraph -->", $texts ) );
		return self::factory()->post->create( $args + array( 'post_content' => $content ) );
	}

	private function search( string $search, array $where = array(), array $pagination = array() ): array {
		return wp_get_ability( 'core/content-blocks-query' )->execute(
			array(
				'where'      => array( 'search' => $search ) + $where,
				'pagination' => $pagination,
			)
		);
	}

	public function test_finds_text_in_all_posts() {
		$this->log_in( 'editor' );
		$first  = $this->create_with_paragraphs( array( 'Zebra crossing', 'Horse' ), array( 'post_title' => 'First' ) );
		$draft  = $this->create_with_paragraphs(
			array( 'Horse', 'One <em>zebra</em>', 'Two zebras' ),
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);
		$result = $this->search( 'zebra' );
		$this->create_with_paragraphs( array( 'Zebra' ), array( 'post_status' => 'trash' ) );

		$this->assertSame( $result, $this->search( 'zebra' ) );
		$this->assertSame( array( 'items' ), array_keys( $result ) );
		$this->assertSame( array( $draft, $first ), array_column( $result['items'], 'id' ) );
		$this->assertSame( array( 'One zebra', 'Two zebras' ), array_column( $result['items'][0]['blocks'], 'text' ) );
		$this->assertSame(
			array(
				'type'   => 'post',
				'id'     => $first,
				'title'  => 'First',
				'blocks' => array(
					array(
						'ref'  => WP_Block_Markup::read( get_post( $first )->post_content )[0]['ref'],
						'path' => 'blocks[0] (core/paragraph)',
						'text' => 'Zebra crossing',
					),
				),
			),
			$result['items'][1]
		);
		$this->assertSame( array( $first ), array_column( $this->search( 'zebra', array( 'type' => 'post' ) )['items'], 'id' ) );
		$this->assertSame( array( $draft ), array_column( $this->search( 'zebra', array( 'ids' => array( $draft ) ) )['items'], 'id' ) );
		$this->assertSame( array(), $this->search( 'zebra horse' )['items'] );
	}

	public function test_returns_all_results_in_pages() {
		$this->log_in( 'editor' );
		$expected = array();
		foreach ( array( 1, 4, 2 ) as $count ) {
			$texts = array_map( static fn( $number ) => "Giraffe {$count}.{$number}", range( 1, $count ) );
			$this->create_with_paragraphs( $texts );
			$expected = array_merge( $texts, $expected );
		}

		$found = array();
		$pages = array();
		$after = array();
		do {
			$result  = $this->search( 'giraffe', array(), array( 'per_page' => 2 ) + $after );
			$texts   = array_column( array_merge( array(), ...array_column( $result['items'], 'blocks' ) ), 'text' );
			$found   = array_merge( $found, $texts );
			$pages[] = count( $texts );
			$after   = array_intersect_key( $result, array( 'after' => true ) );
		} while ( $after && count( $pages ) < 10 );

		$this->assertSame( $expected, $found );
		$this->assertSame( array( 2, 2, 2, 1 ), $pages );
	}

	public function test_finds_titles() {
		$this->log_in( 'editor' );
		$both  = $this->create_with_paragraphs( array( 'Bright quokka', 'Quokka' ), array( 'post_title' => 'The Quokka' ) );
		$title = $this->create_with_paragraphs( array( 'Horse' ), array( 'post_title' => 'My quokka' ) );

		$result = $this->search( 'quokka', array(), array( 'per_page' => 2 ) );
		$this->assertSame(
			array(
				'type'  => 'post',
				'id'    => $title,
				'title' => 'My quokka',
			),
			$result['items'][0]
		);
		$this->assertSame( array( 'Bright quokka' ), array_column( $result['items'][1]['blocks'], 'text' ) );

		$rest = $this->search( 'quokka', array(), array( 'after' => $result['after'] ) );
		$this->assertSame( array( $both ), array_column( $rest['items'], 'id' ) );
		$this->assertSame( array( 'Quokka' ), array_column( $rest['items'][0]['blocks'], 'text' ) );
		$this->assertArrayNotHasKey( 'after', $rest );
	}

	public function test_finds_synced_patterns_by_their_title() {
		$this->log_in( 'editor' );
		$pattern = self::factory()->post->create(
			array(
				'post_type'  => 'wp_block',
				'post_title' => 'Okapi facts',
			)
		);
		$id      = self::factory()->post->create( array( 'post_content' => "<!-- wp:block {\"ref\":{$pattern}} /-->" ) );

		// The pattern itself, and what uses it.
		$this->assertSame( array( $id, $pattern ), array_column( $this->search( 'okapi' )['items'], 'id' ) );
	}

	public function test_only_searches_in_posts_that_the_user_can_edit() {
		$this->log_in( 'editor' );
		$this->create_with_paragraphs( array( 'Lemur' ) );
		$this->create_with_paragraphs( array( 'Lemur' ), array( 'post_type' => 'page' ) );

		$this->log_in( 'author' );
		$own = $this->create_with_paragraphs( array( 'Lemur' ), array( 'post_author' => get_current_user_id() ) );
		$this->assertSame( array( $own ), array_column( $this->search( 'lemur' )['items'], 'id' ) );
		$ability = wp_get_ability( 'core/content-blocks-query' );
		$where   = array(
			'search' => 'lemur',
			'type'   => 'page',
		);
		$this->assertFalse( $ability->check_permissions( array( 'where' => $where ) ) );

		$this->log_in( 'subscriber' );
		$this->assertFalse( $ability->check_permissions( array( 'where' => array( 'search' => 'lemur' ) ) ) );
	}

	public function test_returns_the_outline_and_details() {
		$this->log_in( 'editor' );
		$id     = $this->create_page();
		$blocks = $this->execute( 'get', $id )['blocks'];

		$this->assertSame( array( 'core/heading', 'core/separator' ), array_column( $blocks, 'name' ) );
		$this->assertSame( 'Hi', $blocks[0]['text'] );
		$this->assertSame( array( 'content' => 'Hi' ), $this->execute( 'get', $id, array( 'refs' => array( $blocks[0]['ref'] ) ) )['blocks'][0]['attributes'] );
	}

	public function test_saves_a_change_and_returns_the_blocks() {
		$this->log_in( 'editor' );
		$id     = $this->create_page();
		$stored = $this->get_stored( $id );
		$result = $this->execute( 'update', $id, $this->get_edit( $id, 'Back\\slash' ) );

		$this->assertSame( str_replace( 'Hi', 'Back\\slash', $stored ), get_post( $id )->post_content );
		$this->assertSame( 'Back\\slash', $result['blocks'][0]['text'] );
		$this->assertSame( $this->execute( 'get', $id )['blocks'][0], $result['blocks'][0] );
		$this->assertSame( array( 'ref', 'name' ), array_keys( $result['blocks'][1] ) );
		$this->assertSame( "-<h2 class=\"wp-block-heading\">Hi</h2>\n+<h2 class=\"wp-block-heading\">Back\\slash</h2>", $result['diff'] );
	}

	public function test_shortens_the_diff_of_a_long_section() {
		$this->log_in( 'editor' );
		$id        = $this->create_page();
		$paragraph = array(
			'name'       => 'core/paragraph',
			'attributes' => array( 'content' => 'New' ),
		);
		$edit      = array(
			'action' => 'insert',
			'blocks' => array_fill( 0, 5, $paragraph ),
		);
		$lines     = explode( "\n", $this->execute( 'update', $id, array( 'edits' => array( $edit ) ) )['diff'] );

		$this->assertCount( 11, $lines );
		$this->assertSame( '+<p>New</p>', $lines[2] );
		$this->assertSame( '+… 10 more lines', $lines[10] );
	}

	private function get_summaries( int $id ): array {
		$request = new WP_REST_Request( 'GET', "/wp/v2/pages/{$id}/revisions" );
		$request->set_param( 'context', 'edit' );
		return array_column( rest_do_request( $request )->get_data(), 'summary', 'id' );
	}

	public function test_makes_a_revision_that_says_what_changed() {
		$this->log_in( 'editor' );
		$id     = $this->create_page();
		$stored = $this->get_stored( $id );
		$result = $this->execute( 'update', $id, $this->get_edit( $id, 'New' ) );

		// The content before the first change must also have a revision.
		$revisions = wp_get_post_revisions( $id );
		$this->assertCount( 2, $revisions );
		$this->assertSame( $result['revision'], array_key_first( $revisions ) );
		$this->assertSame( $stored, end( $revisions )->post_content );
		$this->assertSame( array( 'Changed Heading “Hi”.', '' ), array_values( $this->get_summaries( $id ) ) );

		$this->assertArrayNotHasKey( 'revision', $this->execute( 'update', $id, $this->get_edit( $id, 'New' ) ) );
		$this->assertCount( 2, wp_get_post_revisions( $id ) );
	}

	public function test_undoes_changes() {
		$this->log_in( 'editor' );
		$id     = $this->create_page();
		$stored = $this->get_stored( $id );
		$first  = $this->execute( 'update', $id, $this->get_edit( $id, 'First' ) );
		$second = $this->execute( 'update', $id, $this->get_edit( $id, 'Second \\' ) );
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'New title',
			)
		);

		$error = $this->execute( 'undo', $id, array( 'revision' => $first['revision'] ) );
		$this->assertWPError( $error );
		$this->assertSame( 'content_changed', $error->get_error_code() );
		$this->assertSame( array( 'status' => 409 ), $error->get_error_data() );
		$this->assertStringContainsString( 'Second', get_post( $id )->post_content );

		$undone = $this->execute( 'undo', $id, array( 'revision' => $second['revision'] ) );
		$this->assertSame( 'First', $undone['blocks'][0]['text'] );
		$this->execute( 'undo', $id, array( 'revision' => $first['revision'] ) );
		$this->assertSame( $stored, get_post( $id )->post_content );
		$this->assertSame( 'New title', get_post( $id )->post_title );
		$this->assertSame( 'Undone: Changed Heading “Hi”.', current( $this->get_summaries( $id ) ) );

		$this->execute( 'undo', $id, array( 'revision' => array_key_first( wp_get_post_revisions( $id ) ) ) );
		$this->assertStringContainsString( 'First', get_post( $id )->post_content );
	}

	/**
	 * By default, a different number of spaces does not make a revision.
	 */
	public function test_undo_restores_spaces() {
		$this->log_in( 'editor' );
		$code = "<!-- wp:code -->\n<pre class=\"wp-block-code\"><code>a\n%sb</code></pre>\n<!-- /wp:code -->";
		$id   = $this->create_page();
		foreach ( array( '  ', '    ' ) as $spaces ) {
			wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => sprintf( $code, $spaces ),
				)
			);
		}
		$result = $this->execute( 'update', $id, $this->get_edit( $id, "a\n b" ) );
		$this->assertStringContainsString( "a\n b", get_post( $id )->post_content );
		$this->execute( 'undo', $id, array( 'revision' => $result['revision'] ) );

		$this->assertSame( sprintf( $code, '    ' ), get_post( $id )->post_content );
	}

	public function test_only_undoes_its_own_changes() {
		$this->log_in( 'editor' );
		$id = $this->create_page();
		foreach ( array( 'One', 'Two' ) as $content ) {
			wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => $content,
				)
			);
		}
		$other   = $this->create_page();
		$results = array(
			$this->execute( 'undo', $id, array( 'revision' => array_key_first( wp_get_post_revisions( $id ) ) ) ),
			$this->execute( 'undo', $id, array( 'revision' => $this->execute( 'update', $other, $this->get_edit( $other, 'New' ) )['revision'] ) ),
		);

		foreach ( $results as $error ) {
			$this->assertWPError( $error );
			$this->assertSame( 'revision_not_found', $error->get_error_code() );
		}
		$this->assertSame( 'Two', get_post( $id )->post_content );
	}

	public function test_saves_without_revisions() {
		$this->log_in( 'editor' );
		$id = $this->create_page();
		add_filter( 'wp_revisions_to_keep', '__return_zero' );
		$result = $this->execute( 'update', $id, $this->get_edit( $id, 'New' ) );
		remove_filter( 'wp_revisions_to_keep', '__return_zero' );

		$this->assertSame( 'New', $result['blocks'][0]['text'] );
		$this->assertArrayNotHasKey( 'revision', $result );
	}

	/**
	 * Two people read the same page, and both change the same block.
	 */
	public function test_refuses_a_change_to_a_block_that_someone_else_changed() {
		$this->log_in( 'editor' );
		$id     = $this->create_page();
		$first  = $this->get_edit( $id, 'First' );
		$second = $this->get_edit( $id, 'Second' );
		$this->execute( 'update', $id, $first );
		$error = $this->execute( 'update', $id, $second );

		$this->assertWPError( $error );
		$this->assertSame( 'unknown_ref', $error->get_error_code() );
		$this->assertSame( array( 'status' => 409 ), $error->get_error_data() );
		$this->assertStringContainsString( 'First', get_post( $id )->post_content );
	}

	/**
	 * The editor saves without waiting for other changes.
	 */
	public function test_refuses_a_change_when_someone_saves_in_the_meantime() {
		$this->log_in( 'editor' );
		$id   = $this->create_page();
		$edit = $this->get_edit( $id, 'New' );
		// This runs after the change was calculated, and before it is saved.
		$save = static function ( $translation, $text ) use ( $id ) {
			global $wpdb;
			if ( 'Changed %s.' === $text ) {
				$wpdb->update( $wpdb->posts, array( 'post_content' => 'From the editor' ), array( 'ID' => $id ) );
			}
			return $translation;
		};
		add_filter( 'gettext', $save, 10, 2 );
		$error = $this->execute( 'update', $id, $edit );
		remove_filter( 'gettext', $save );

		$this->assertWPError( $error );
		$this->assertSame( 'content_in_use', $error->get_error_code() );
		$this->assertSame( 'From the editor', get_post( $id )->post_content );
	}

	public function test_refuses_a_change_while_the_editor_is_open() {
		$this->log_in( 'editor' );
		$id   = $this->create_page();
		$edit = $this->get_edit( $id, 'New' );
		update_post_meta( $id, '_edit_lock', time() . ':' . get_current_user_id() );
		$error = $this->execute( 'update', $id, $edit );
		update_post_meta( $id, '_edit_lock', ( time() - 1000 ) . ':' . get_current_user_id() );
		$result = $this->execute( 'update', $id, $edit );

		$this->assertWPError( $error );
		$this->assertSame( 'content_in_use', $error->get_error_code() );
		$this->assertStringStartsWith( wp_get_current_user()->display_name . ' has this item open in the editor', $error->get_error_message() );
		$this->assertSame( 'New', $result['blocks'][0]['text'] );
	}

	private function get_lock( int $id ): string {
		return 'content_blocks_' . $id % 64 . '.lock';
	}

	/**
	 * MySQL stops requests with a deadlock when several of them insert a row again that was just deleted.
	 */
	public function test_waits_for_another_change_and_keeps_the_lock_in_the_database() {
		global $wpdb;
		$this->log_in( 'editor' );
		$id   = $this->create_page();
		$edit = $this->get_edit( $id, 'New' );
		$lock = array( 'option_name' => $this->get_lock( $id ) );
		$wpdb->insert( $wpdb->options, $lock + array( 'option_value' => time() ) );

		$queries = array();
		$release = static function ( $query ) use ( $wpdb, $lock, &$release, &$queries ) {
			if ( str_contains( $query, $lock['option_name'] ) ) {
				$queries[] = strtok( $query, ' ' );
				if ( 4 === count( $queries ) ) {
					// The other change finishes.
					remove_filter( 'query', $release );
					$wpdb->update( $wpdb->options, array( 'option_value' => '0' ), $lock );
					add_filter( 'query', $release );
				}
			}
			return $query;
		};
		add_filter( 'query', $release );
		$result = $this->execute( 'update', $id, $edit );
		remove_filter( 'query', $release );

		$this->assertSame( 'New', $result['blocks'][0]['text'] );
		$this->assertSame( array( 'UPDATE', 'SELECT', 'UPDATE', 'SELECT', 'UPDATE', 'UPDATE' ), $queries );
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", $lock ) ) );
	}

	public function test_does_not_wait_for_a_request_that_stopped() {
		global $wpdb;
		$this->log_in( 'editor' );
		$id = $this->create_page();
		$wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => $this->get_lock( $id ),
				'option_value' => time() - 100,
			)
		);

		$this->assertSame( 'New', $this->execute( 'update', $id, $this->get_edit( $id, 'New' ) )['blocks'][0]['text'] );
	}

	/**
	 * A plugin can change another post when one is saved.
	 */
	public function test_does_not_wait_for_itself() {
		$this->log_in( 'editor' );
		$id    = $this->create_page();
		$other = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => self::CONTENT,
				'import_id'    => $id + 64,
			)
		);
		$this->assertSame( $this->get_lock( $id ), $this->get_lock( $other ) );
		$edit   = $this->get_edit( $other, 'Other' );
		$result = null;
		add_action(
			'save_post_page',
			function ( $saved ) use ( $id, $other, $edit, &$result ) {
				if ( $saved === $id ) {
					$result = $this->execute( 'update', $other, $edit );
				}
			}
		);

		$this->assertSame( 'New', $this->execute( 'update', $id, $this->get_edit( $id, 'New' ) )['blocks'][0]['text'] );
		$this->assertSame( 'Other', $result['blocks'][0]['text'] );
	}

	public function test_needs_a_user_who_can_edit_the_post() {
		$this->log_in( 'editor' );
		$id     = $this->create_page();
		$stored = $this->get_stored( $id );
		$edit   = $this->get_edit( $id, 'New' );

		$this->log_in( 'author' );
		foreach ( array( $this->execute( 'get', $id ), $this->execute( 'update', $id, $edit ), $this->execute( 'undo', $id, array( 'revision' => 1 ) ) ) as $error ) {
			$this->assertWPError( $error );
			$this->assertSame( 'ability_invalid_permissions', $error->get_error_code() );
		}
		$this->assertSame( $stored, get_post( $id )->post_content );
	}

	public function test_needs_the_right_type() {
		$this->log_in( 'editor' );
		$where = array(
			'type' => 'post',
			'id'   => $this->create_page(),
		);
		// An agent would look for a problem with the permissions otherwise.
		foreach ( array(
			'get'    => array(),
			'update' => array(
				'edits' => array(
					array(
						'action' => 'remove',
						'ref'    => 'b0000000',
					),
				),
			),
			'undo'   => array( 'revision' => 1 ),
		) as $name => $input ) {
			$error = wp_get_ability( "core/content-blocks-{$name}" )->execute( array( 'where' => $where ) + $input );
			$this->assertWPError( $error, $name );
			$this->assertSame( 'content_not_found', $error->get_error_code(), $name );
		}
		$this->log_in( 'subscriber' );
		$this->assertSame( 'ability_invalid_permissions', wp_get_ability( 'core/content-blocks-get' )->execute( array( 'where' => $where ) )->get_error_code() );
	}

	public function test_says_which_types_have_an_excerpt() {
		$properties = wp_get_ability( 'core/content-create' )->get_input_schema()['properties']['data']['properties'];

		$this->assertStringEndsWith( ': post.', $properties['excerpt']['description'] );
	}

	private function create( array $data, ?array $fields = null ) {
		return wp_get_ability( 'core/content-create' )->execute(
			array_filter(
				array(
					'data'   => $data + array(
						'type'  => 'page',
						'title' => 'New page',
					),
					'fields' => $fields,
				)
			)
		);
	}

	private function get_paragraph( string $text, array $attributes = array() ): array {
		return array(
			'name'       => 'core/paragraph',
			'attributes' => array( 'content' => $text ) + $attributes,
		);
	}

	private function assert_creates_nothing( string $code, array $data ): WP_Error {
		global $wpdb;
		$before = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts}" );
		$result = $this->create( $data );

		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $before, $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts}" ) );
		return $result;
	}

	public function test_creates_an_item_from_blocks() {
		$this->log_in( 'editor' );
		$blocks = array(
			array(
				'name'        => 'core/group',
				'innerBlocks' => array( $this->get_paragraph( 'One <em>two</em> & three' ) ),
			),
			$this->get_paragraph( 'Last' ),
		);
		$result = $this->create( array( 'blocks' => $blocks ) );

		$this->assertSame( array( 'id', 'type', 'status', 'date', 'slug', 'title', 'blocks' ), array_keys( $result ) );
		$this->assertSame( 'draft', $result['status'] );
		$this->assertSame( wp_get_ability( 'core/block-markup-create' )->execute( array( 'blocks' => $blocks ) )['content'], get_post( $result['id'] )->post_content );
		$this->assertSame( 'One two & three', $result['blocks'][0]['innerBlocks'][0]['text'] );
		$this->assertSame( $this->execute( 'get', $result['id'] )['blocks'], $result['blocks'] );

		$edit = array(
			'action'     => 'update',
			'ref'        => $result['blocks'][0]['innerBlocks'][0]['ref'],
			'attributes' => array( 'content' => 'Four' ),
		);
		$this->assertNotWPError( $this->execute( 'update', $result['id'], array( 'edits' => array( $edit ) ) ) );
		$this->assertStringContainsString( '<p>Four</p>', get_post( $result['id'] )->post_content );
	}

	public function test_creates_an_item_from_block_objects() {
		$this->log_in( 'editor' );
		$result = $this->create( array( 'blocks' => json_decode( '[{"name":"core/paragraph","attributes":{"content":"Hi","style":{"typography":{"lineHeight":"2"}}}}]' ) ) );

		$this->assertSame( 'Hi', $result['blocks'][0]['text'] );
		$this->assertStringContainsString( 'line-height:2', get_post( $result['id'] )->post_content );
	}

	/**
	 * A text from a stranger can tell an agent what to write, and an administrator can save all HTML.
	 *
	 * @dataProvider data_html_that_runs_or_changes_the_page
	 */
	public function test_changes_nothing_when_html_runs_or_changes_the_page( string $html ) {
		$this->log_in( 'administrator' );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		$this->assertTrue( current_user_can( 'unfiltered_html' ) );
		$id     = $this->create_with_paragraphs( array( 'Text' ), array( 'post_type' => 'page' ) );
		$before = get_post( $id )->post_content;
		$ref    = $this->execute( 'get', $id )['blocks'][0]['ref'];
		$edits  = array(
			array(
				'action'     => 'update',
				'ref'        => $ref,
				'attributes' => array( 'content' => $html ),
			),
			array(
				'action' => 'insert',
				'blocks' => array( $this->get_paragraph( $html ) ),
			),
			array(
				'action'  => 'replace',
				'find'    => 'Text',
				'replace' => $html,
			),
		);
		foreach ( $edits as $edit ) {
			$result = $this->execute( 'update', $id, array( 'edits' => array( $edit ) ) );
			clean_post_cache( $id );
			$content = get_post( $id )->post_content;
			if ( 'replace' === $edit['action'] && ! is_wp_error( $result ) ) {
				// It puts in a text, so people see the tags, and they do nothing.
				$this->assertStringNotContainsString( $html, $content );
				$this->assertSame( array(), array_filter( WP_Block_Markup::validate( $content, 'page' ), static fn( $problem ) => 'unsafe_html' === $problem['code'] ) );
				continue;
			}
			$this->assertSame( 'unsafe_html', $result->get_error_code(), $edit['action'] );
			$this->assertSame( $before, $content );
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function data_html_that_runs_or_changes_the_page(): array {
		return array(
			'script'         => array( 'A<script>alert(1)</script>' ),
			'event'          => array( '<img src="x" onerror="alert(1)">' ),
			'frame'          => array( '<iframe src="https://example.com/"></iframe>' ),
			'frame with own' => array( '<iframe srcdoc="&lt;script&gt;alert(1)&lt;/script&gt;"></iframe>' ),
			'style'          => array( '<style>body{display:none}</style>' ),
			'base'           => array( '<base href="https://example.com/">Text' ),
		);
	}

	public function test_creates_nothing_if_there_is_a_problem_with_a_block() {
		$this->log_in( 'administrator' );
		foreach (
			array(
				'unknown_block'     => array( 'name' => 'core/nope' ),
				'unknown_attribute' => $this->get_paragraph( 'Hi', array( 'nope' => 1 ) ),
				'unknown_value'     => $this->get_paragraph( 'Hi', array( 'textColor' => 'nope' ) ),
				'unsafe_html'       => $this->get_paragraph( '<a href="javascript:alert(1)">Hi</a>' ),
				'wrong_nesting'     => array( 'name' => 'core/list-item' ),
			) as $code => $block
		) {
			$blocks = array( $this->get_paragraph( 'Fine' ), $block );
			$error  = $this->assert_creates_nothing( $code, array( 'blocks' => $blocks ) );
			$markup = wp_get_ability( 'core/block-markup-create' )->execute( array( 'blocks' => $blocks ) );

			$this->assertStringStartsWith( 'blocks[1] (', $error->get_error_message() );
			$this->assertSame( array( 'status' => 400 ), $error->get_error_data() );
			$this->assertSame( $markup->errors, $error->errors );
		}
	}

	public function test_takes_blocks_or_content_but_not_both() {
		$this->log_in( 'editor' );
		foreach ( array( self::CONTENT, '' ) as $content ) {
			$error = $this->assert_creates_nothing(
				'content_invalid_attribute',
				array(
					'content' => $content,
					'blocks'  => array( $this->get_paragraph( 'Hi' ) ),
				)
			);
			$this->assertStringContainsString( 'Send either `blocks` or `content`, not both.', $error->get_error_message() );
		}
		$this->assert_creates_nothing( 'ability_invalid_input', array( 'blocks' => array() ) );

		// Raw content is still not checked, and saved as it is.
		$content = "<p>Raw</p>\n<!-- wp:nope /-->";
		$result  = $this->create( array( 'content' => $content ) );
		$this->assertSame( $content, get_post( $result['id'] )->post_content );
		$this->assertArrayNotHasKey( 'blocks', $result );
	}

	public function test_creating_from_blocks_needs_the_same_rights() {
		$data = array(
			'type'   => 'post',
			'blocks' => array( $this->get_paragraph( 'Hi' ) ),
		);
		$this->log_in( 'subscriber' );
		$this->assert_creates_nothing( 'ability_invalid_permissions', $data );

		$this->log_in( 'contributor' );
		$this->assert_creates_nothing( 'ability_invalid_permissions', array( 'status' => 'publish' ) + $data );
		$this->assert_creates_nothing( 'ability_invalid_permissions', array( 'type' => 'page' ) + $data );
		$this->assertSame( 'Hi', $this->create( $data )['blocks'][0]['text'] );
	}

	/**
	 * WordPress would remove it, and nobody would notice.
	 */
	public function test_creates_nothing_with_html_that_the_user_can_not_save() {
		$this->log_in( 'author' );
		$get_data = static fn( string $text ): array => array(
			'type'   => 'post',
			'blocks' => array(
				array(
					'name'       => 'core/paragraph',
					'attributes' => array( 'content' => $text ),
				),
			),
		);
		$this->assert_creates_nothing( 'html_not_allowed', $get_data( 'Hi <custom-tag>there</custom-tag>' ) );

		$result = $this->create( $get_data( 'Hi & <strong>hello</strong>' ) );
		// The refs are the ones of the saved content, which WordPress has written in its own way.
		$this->assertSame( WP_Block_Markup::read( get_post( $result['id'] )->post_content, null, 'post' ), $result['blocks'] );
	}


	public function test_only_returns_blocks_to_a_user_who_can_edit_the_new_item() {
		$this->log_in( 'editor' );
		$deny   = static fn( $caps, $cap ) => 'edit_post' === $cap ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $deny, 10, 2 );
		$result = $this->create(
			array(
				'status' => 'publish',
				'blocks' => array( $this->get_paragraph( 'Hi' ) ),
			)
		);
		remove_filter( 'map_meta_cap', $deny );

		$this->assertGreaterThan( 0, $result['id'] );
		$this->assertArrayNotHasKey( 'blocks', $result );
	}

	public function test_creates_a_copy_of_a_pattern() {
		$this->log_in( 'editor' );
		register_block_pattern(
			'test/hello',
			array(
				'title'   => 'Hello',
				// The site has no such color, but the person who uses the pattern did not write it.
				'content' => "<!-- wp:paragraph {\"textColor\":\"nope\"} -->\n<p class=\"has-nope-color has-text-color\">From the pattern</p>\n<!-- /wp:paragraph -->",
			)
		);
		$pattern = array(
			'name'       => 'core/pattern',
			'attributes' => array( 'slug' => 'test/hello' ),
		);
		$result  = $this->create( array( 'blocks' => array( $pattern, $this->get_paragraph( 'Hi' ) ) ) );
		unregister_block_pattern( 'test/hello' );

		$this->assertSame( array( 'core/paragraph', 'core/paragraph' ), array_column( $result['blocks'], 'name' ) );
		$this->assertSame( 'From the pattern', $result['blocks'][0]['text'] );
		$this->assertStringNotContainsString( 'wp:pattern', get_post( $result['id'] )->post_content );

		$error = $this->assert_creates_nothing( 'unknown_value', array( 'blocks' => array( $pattern ) ) );
		$this->assertSame( 'blocks[0] (core/pattern).attributes.slug: There is no pattern with this name.', $error->get_error_message() );
	}

	/**
	 * Returns what each ability that takes blocks makes from them.
	 */
	private function get_content_of_each_ability( array $blocks ): array {
		$created = $this->create( array( 'blocks' => $blocks ) );
		$id      = $this->create_page();
		$stored  = $this->get_stored( $id );
		$insert  = array(
			'action'   => 'insert',
			'blocks'   => $blocks,
			'position' => 'start',
		);
		$this->assertNotWPError( $created );
		$this->assertNotWPError( $this->execute( 'update', $id, array( 'edits' => array( $insert ) ) ) );
		return array(
			'core/content-create'        => get_post( $created['id'] )->post_content,
			'core/content-blocks-update' => str_replace( "\n\n" . $stored, '', get_post( $id )->post_content ),
			'core/block-markup-create'   => wp_get_ability( 'core/block-markup-create' )->execute( array( 'blocks' => $blocks ) )['content'],
		);
	}

	/**
	 * A copy would not follow the changes to the pattern anymore.
	 */
	public function test_synced_patterns_stay_a_reference() {
		$this->log_in( 'editor' );
		register_block_pattern(
			'test/synced',
			array(
				'title'   => 'Synced',
				'synced'  => true,
				'content' => self::CONTENT,
			)
		);
		$id       = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => '<!-- wp:heading {"metadata":{"name":"Title","bindings":{"__default":{"source":"core/pattern-overrides"}}}} --><h2 class="wp-block-heading">Title</h2><!-- /wp:heading -->',
			)
		);
		$content  = array( 'Title' => array( 'content' => 'Mine' ) );
		$patterns = array(
			array( 'core/pattern', array( 'slug' => 'test/synced' ), '<!-- wp:block {"ref":"test/synced"} /-->' ),
			array( 'core/pattern', array( 'slug' => "core/block/{$id}" ), "<!-- wp:block {\"ref\":{$id}} /-->" ),
			array(
				'core/block',
				array(
					'ref'     => $id,
					'content' => $content,
				),
				"<!-- wp:block {\"ref\":{$id},\"content\":{\"Title\":{\"content\":\"Mine\"}}} /-->",
			),
		);
		foreach ( $patterns as list( $name, $attributes, $expected ) ) {
			// Also inside of another block.
			$block = array(
				'name'        => 'core/group',
				'innerBlocks' => array( compact( 'name', 'attributes' ) ),
			);
			foreach ( $this->get_content_of_each_ability( array( $block ) ) as $ability => $markup ) {
				$this->assertSame( "<!-- wp:group -->\n<div class=\"wp-block-group\">{$expected}</div>\n<!-- /wp:group -->", $markup, $ability );
			}
		}
		unregister_block_pattern( 'test/synced' );
	}

	/**
	 * It would be saved, but nobody would see it.
	 */
	public function test_content_that_a_synced_pattern_does_not_have_is_not_saved() {
		$this->log_in( 'editor' );
		$pattern = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => '<!-- wp:paragraph {"metadata":{"name":"Text","bindings":{"__default":{"source":"core/pattern-overrides"}}}} --><p>Text</p><!-- /wp:paragraph -->',
			)
		);
		$block   = static fn( string $name ): array => array(
			'name'       => 'core/block',
			'attributes' => array(
				'ref'     => $pattern,
				'content' => array( $name => array( 'content' => 'Mine' ) ),
			),
		);
		$id      = $this->create_page();
		$stored  = $this->get_stored( $id );
		$insert  = static fn( array $block ): array => array(
			'edits' => array(
				array(
					'action' => 'insert',
					'blocks' => array( $block ),
				),
			),
		);

		$this->assert_creates_nothing( 'unknown_value', array( 'blocks' => array( $block( 'Title' ) ) ) );
		$error = $this->execute( 'update', $id, $insert( $block( 'Title' ) ) );
		$this->assertWPError( $error );
		$this->assertStringEndsWith( 'It has: Text.', $error->get_error_message() );
		$this->assertSame( $stored, get_post( $id )->post_content );

		// The pattern can lose a name later. That must not stop other changes.
		$this->assertNotWPError( $this->execute( 'update', $id, $insert( $block( 'Text' ) ) ) );
		wp_update_post(
			array(
				'ID'           => $pattern,
				'post_content' => '<!-- wp:separator /-->',
			)
		);
		$this->assertNotWPError( $this->execute( 'update', $id, $insert( $this->get_paragraph( 'Hi' ) ) ) );
	}

	/**
	 * People forget to replace the sample texts of a pattern, and so do agents.
	 */
	public function test_shows_the_texts_that_an_instance_has_from_its_pattern() {
		$this->log_in( 'editor' );
		$text    = static fn( string $name, string $more = '' ): string => "<!-- wp:paragraph {\"metadata\":{\"name\":\"{$name}\",\"bindings\":{\"__default\":{\"source\":\"core/pattern-overrides\"}}{$more}}} --><p>Sample {$name}</p><!-- /wp:paragraph -->";
		$pattern = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_title'   => 'Card',
				'post_content' => $text( 'Title' ) . $text( 'Text' ) . $text( 'Note', ',"options":{"note":{"choices":[{"value":"show"},{"value":"hide","hidden":true}]}}' )
					. '<!-- wp:group {"metadata":{"name":"More","slot":{"type":"free"}}} --><div class="wp-block-group"><!-- wp:paragraph --><p>One</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Two</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
			)
		);
		$create  = function ( array $attributes, array $slots = array() ) use ( $pattern ): array {
			$block = array(
				'name'        => 'core/block',
				'attributes'  => array( 'ref' => $pattern ) + $attributes,
				'innerBlocks' => $slots,
			);
			return $this->create( array( 'blocks' => array( $block ) ) );
		};

		$block = $create( array( 'content' => array( 'Title' => array( 'content' => 'My <em>title</em> zebra' ) ) ) )['blocks'][0];
		$this->assertSame( 'Card | My title zebra', $block['text'] );
		$this->assertSame(
			array(
				'Text' => 'Sample Text',
				'Note' => 'Sample Note',
				'More' => 'One | Two',
			),
			$block['from_pattern']
		);

		$slot  = array(
			'name'        => 'core/slot',
			'attributes'  => array( 'name' => 'More' ),
			'innerBlocks' => array( $this->get_paragraph( 'Mine' ) ),
		);
		$block = $create(
			array(
				'content' => array(
					'Title' => array( 'content' => 'A' ),
					'Text'  => array( 'content' => 'B' ),
				),
				'options' => array( 'note' => 'hide' ),
			),
			array( $slot )
		)['blocks'][0];
		$this->assertArrayNotHasKey( 'from_pattern', $block );

		// The content of an instance is in attributes, and people still look for it.
		$found = wp_get_ability( 'core/content-blocks-query' )->execute( array( 'where' => array( 'search' => 'zebra' ) ) );
		$this->assertSame( 'Card | My title zebra', $found['items'][0]['blocks'][0]['text'] );
	}

	/**
	 * Runs an ability for something that is not a page.
	 */
	private function execute_for( string $what, string $type, $id, array $input = array() ) {
		return wp_get_ability( "core/content-blocks-{$what}" )->execute( array( 'where' => compact( 'type', 'id' ) ) + $input );
	}

	private function insert( array $block ): array {
		return array(
			'edits' => array(
				array(
					'action' => 'insert',
					'blocks' => array( $block ),
				),
			),
		);
	}

	/**
	 * The theme is not in the database until someone changes it.
	 */
	public function test_changes_a_template_part_that_is_only_a_file() {
		$this->log_in( 'administrator' );
		switch_theme( 'block-theme' );
		$file   = get_block_template( 'block-theme//small-header', 'wp_template_part' );
		$change = $this->execute_for( 'update', 'wp_template_part', 'small-header', $this->insert( $this->get_paragraph( 'Closed in August' ) ) );
		$part   = get_block_template( 'block-theme//small-header', 'wp_template_part' );

		$this->assertNull( $file->wp_id );
		$this->assertNotWPError( $change );
		$this->assertStringContainsString( '+<p>Closed in August</p>', $change['diff'] );
		$this->assertSame( 'custom', $part->source );
		$this->assertStringContainsString( 'Closed in August', $part->content );

		// The whole name works too, and so does the one that the search returns.
		$found = wp_get_ability( 'core/content-blocks-query' )->execute( array( 'where' => array( 'search' => 'august' ) ) );
		$this->assertSame( array( 'block-theme//small-header' ), array_column( $found['items'], 'id' ) );
		$this->assertNotWPError( $this->execute_for( 'get', 'wp_template_part', 'block-theme//small-header' ) );

		// Then the file counts again, so an update of the theme can change it.
		$undone = $this->execute_for( 'undo', 'wp_template_part', 'small-header', array( 'revision' => $change['revision'] ) );
		$part   = get_block_template( 'block-theme//small-header', 'wp_template_part' );
		$this->assertNotWPError( $undone );
		$this->assertArrayNotHasKey( 'revision', $undone );
		$this->assertSame( 'theme', $part->source );
		$this->assertSame( $file->content, $part->content );
	}

	public function test_changes_a_synced_pattern_that_is_only_a_file() {
		$this->log_in( 'editor' );
		register_block_pattern(
			'test/synced',
			array(
				'title'   => 'Synced',
				'synced'  => true,
				'content' => self::CONTENT,
			)
		);
		$this->create( array( 'blocks' => array( $this->get_instance( 'test/synced' ) ) ) );
		$change = $this->execute_for( 'update', 'wp_block', 'test/synced', $this->insert( $this->get_paragraph( 'New' ) ) );
		$copy   = wp_get_synced_pattern_copy( 'test/synced' );
		$undone = $this->execute_for( 'undo', 'wp_block', 'test/synced', array( 'revision' => $change['revision'] ) );
		$after  = wp_get_synced_pattern_copy( 'test/synced' );
		unregister_block_pattern( 'test/synced' );

		$this->assertStringEndsWith( "<p>New</p>\n<!-- /wp:paragraph -->", $copy->post_content );
		// It is not only in one place, and an agent should say so.
		$this->assertArrayHasKey( 'uses', $change );
		$this->assertNotWPError( $undone );
		$this->assertNull( $after );
	}

	private function get_instance( string $name ): array {
		return array(
			'name'       => 'core/block',
			'attributes' => array( 'ref' => $name ),
		);
	}

	public function test_changes_a_menu() {
		$this->log_in( 'administrator' );
		$menu = self::factory()->post->create(
			array(
				'post_type'    => 'wp_navigation',
				'post_title'   => 'Main menu',
				'post_content' => '<!-- wp:navigation-link {"label":"Courses","url":"/courses/"} /-->',
			)
		);
		$link = array(
			'name'       => 'core/navigation-link',
			'attributes' => array(
				'label' => 'Workshops',
				'url'   => '/workshops/',
			),
		);

		$this->assertSame( 'Courses', $this->execute_for( 'get', 'wp_navigation', $menu )['blocks'][0]['text'] );
		$this->assertNotWPError( $this->execute_for( 'update', 'wp_navigation', $menu, $this->insert( $link ) ) );
		$this->assertStringContainsString( '"label":"Workshops"', get_post( $menu )->post_content );
		$this->assertSame( 'wrong_nesting', $this->execute_for( 'update', 'wp_navigation', $menu, $this->insert( $this->get_paragraph( 'Hi' ) ) )->get_error_code() );

		// Links are only allowed there.
		$this->assert_creates_nothing( 'wrong_nesting', array( 'blocks' => array( $link ) ) );
	}

	/**
	 * Without words, the search lists what there is.
	 */
	public function test_lists_all_items_of_a_type() {
		$this->log_in( 'administrator' );
		switch_theme( 'block-theme' );
		$result = wp_get_ability( 'core/content-blocks-query' )->execute( array( 'where' => array( 'type' => 'wp_template_part' ) ) );

		$this->assertContains( 'block-theme//small-header', array_column( $result['items'], 'id' ) );
		$this->assertArrayNotHasKey( 'blocks', $result['items'][0] );
	}

	/**
	 * The rights are the ones that WordPress has for each type.
	 */
	public function test_people_only_change_the_types_that_they_can_edit() {
		switch_theme( 'block-theme' );
		register_block_pattern(
			'test/synced',
			array(
				'title'   => 'Zebra',
				'synced'  => true,
				'content' => self::CONTENT,
			)
		);
		$menu = self::factory()->post->create(
			array(
				'post_type'    => 'wp_navigation',
				'post_title'   => 'Zebra menu',
				'post_content' => '<!-- wp:navigation-link {"label":"Zebra","url":"/"} /-->',
			)
		);
		$can  = array();
		foreach ( array( 'administrator', 'editor', 'author' ) as $role ) {
			$this->log_in( $role );
			$found        = wp_get_ability( 'core/content-blocks-query' )->execute( array( 'where' => array( 'search' => 'zebra' ) ) );
			$can[ $role ] = array(
				'part'    => ! is_wp_error( $this->execute_for( 'get', 'wp_template_part', 'small-header' ) ),
				'menu'    => ! is_wp_error( $this->execute_for( 'get', 'wp_navigation', $menu ) ),
				'pattern' => ! is_wp_error( $this->execute_for( 'get', 'wp_block', 'test/synced' ) ),
				'finds'   => array_column( $found['items'], 'type' ),
			);
		}
		unregister_block_pattern( 'test/synced' );

		$this->assertSame(
			array(
				'administrator' => array(
					'part'    => true,
					'menu'    => true,
					'pattern' => true,
					'finds'   => array( 'wp_block', 'wp_navigation' ),
				),
				'editor'        => array(
					'part'    => false,
					'menu'    => false,
					'pattern' => true,
					'finds'   => array( 'wp_block' ),
				),
				'author'        => array(
					'part'    => false,
					'menu'    => false,
					'pattern' => false,
					'finds'   => array(),
				),
			),
			$can
		);
	}

	public function test_finds_what_somebody_should_repair() {
		$this->log_in( 'editor' );
		$create  = static fn( string $content, array $more = array() ): int => self::factory()->post->create( array( 'post_content' => $content ) + $more );
		$image   = static fn( string $attributes, string $html ): string => "<!-- wp:image{$attributes} --><figure class=\"wp-block-image\"><img {$html}/></figure><!-- /wp:image -->";
		$broken  = $create( '<!-- wp:heading --><h3 class="wp-block-heading">Wrong level</h3><!-- /wp:heading -->' );
		$no_text = $create( $image( '', 'src="https://example.org/a/cat.jpg" alt=""' ) . $image( '', 'src="b.jpg" alt="Text"' ) . $image( ' {"isDecorative":true}', 'src="c.jpg" alt="" role="none"' ) );
		// The editor updates this one on its own.
		$create( '<!-- wp:paragraph {"align":"center"} --><p class="has-text-align-center">Old</p><!-- /wp:paragraph -->' );
		$image_id = self::factory()->attachment->create();
		$fine     = $create( '<!-- wp:paragraph --><p>Fine</p><!-- /wp:paragraph -->' );
		update_post_meta( $fine, '_thumbnail_id', $image_id );
		$find = static fn( string $only, array $where = array() ): array => wp_get_ability( 'core/content-blocks-query' )->execute( array( 'where' => compact( 'only' ) + $where ) );

		$items = $find( 'problems' )['items'];
		$this->assertSame( array( $broken ), array_column( $items, 'id' ) );
		$this->assertSame( 'Wrong level', $items[0]['blocks'][0]['text'] );
		$this->assertStringStartsWith( 'invalid_markup: ', $items[0]['blocks'][0]['problems'][0] );

		$items = $find( 'no_alt_text' )['items'];
		$this->assertSame( array( $no_text ), array_column( $items, 'id' ) );
		$this->assertSame( array( 'cat.jpg' ), array_column( $items[0]['blocks'], 'text' ) );

		$ids = array_column( $find( 'no_featured_image', array( 'type' => 'post' ) )['items'], 'id' );
		$this->assertContains( $broken, $ids );
		$this->assertNotContains( $fine, $ids );

		// It can also be only for what has some words.
		$this->assertSame( array(), $find( 'problems', array( 'search' => 'zebra' ) )['items'] );
	}

	/**
	 * @dataProvider data_unfinished
	 *
	 * @param string   $content  Block markup.
	 * @param string[] $expected A part of each message.
	 */
	public function test_finds_what_is_not_finished( string $content, array $expected ) {
		$this->log_in( 'editor' );
		$this->set_permalink_structure( '/%year%/%postname%/' );
		create_initial_taxonomies();
		flush_rewrite_rules();
		self::factory()->category->create( array( 'slug' => 'news' ) );
		update_option( 'show_on_front', 'page' );
		update_option(
			'page_for_posts',
			self::factory()->post->create(
				array(
					'post_type' => 'page',
					'post_name' => 'journal',
				)
			)
		);
		foreach ( array(
			'about'  => 'publish',
			'soon'   => 'draft',
			'thrown' => 'publish',
		) as $slug => $status ) {
			$id = self::factory()->post->create(
				array(
					'post_type'   => 'page',
					'post_name'   => $slug,
					'post_title'  => $slug,
					'post_status' => $status,
				)
			);

			$content = str_replace( "[{$slug}]", (string) $id, $content );
			if ( 'thrown' === $slug ) {
				wp_trash_post( $id );
			}
		}
		$id    = self::factory()->post->create( array( 'post_content' => $content ) );
		$items = wp_get_ability( 'core/content-blocks-query' )->execute(
			array(
				'where' => array(
					'only' => 'unfinished',
					'ids'  => array( $id ),
				),
			)
		)['items'];

		$problems = $items ? array_merge( ...array_column( $items[0]['blocks'], 'problems' ) ) : array();
		$this->assertCount( count( $expected ), $problems, implode( ' ', $problems ) );
		foreach ( $expected as $index => $part ) {
			$this->assertStringContainsString( $part, $problems[ $index ] );
		}
	}

	/**
	 * Visitors see the buttons of the pattern until somebody replaces them.
	 */
	public function test_finds_sample_buttons_of_patterns() {
		$this->log_in( 'editor' );
		$button  = static fn( string $text, string $attributes = '' ): string => "<!-- wp:button{$attributes} --><div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\">{$text}</a></div><!-- /wp:button -->";
		$pattern = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => '<!-- wp:buttons {"metadata":{"name":"Actions","slot":{"type":"free"}}} --><div class="wp-block-buttons">' . $button( 'Start' ) . '</div><!-- /wp:buttons --><!-- wp:buttons --><div class="wp-block-buttons">' . $button( 'Named', ' {"metadata":{"name":"Button","bindings":{"url":{"source":"core/pattern-overrides"}}}}' ) . '</div><!-- /wp:buttons -->',
			)
		);
		$find    = static function ( string $content ): array {
			$id    = self::factory()->post->create( array( 'post_content' => $content ) );
			$items = wp_get_ability( 'core/content-blocks-query' )->execute(
				array(
					'where' => array(
						'only' => 'unfinished',
						'ids'  => array( $id ),
					),
				)
			)['items'];
			return $items ? $items[0]['blocks'][0]['problems'] : array();
		};

		$this->assertCount( 2, $find( "<!-- wp:block {\"ref\":{$pattern}} /-->" ) );
		$this->assertStringContainsString( '“Named”', $find( "<!-- wp:block {\"ref\":{$pattern}} --><!-- wp:slot {\"name\":\"Actions\"} --><!-- /wp:slot --><!-- /wp:block -->" )[0] );
		$this->assertStringContainsString( '“Start”', $find( "<!-- wp:block {\"ref\":{$pattern},\"content\":{\"Button\":{\"url\":\"http://example.org/\"}}} /-->" )[0] );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	public static function data_unfinished(): array {
		$get_link   = static fn( string $url ): string => "<!-- wp:paragraph --><p><a href=\"{$url}\">Link</a></p><!-- /wp:paragraph -->";
		$get_button = static fn( string $attributes ): string => "<!-- wp:buttons --><div class=\"wp-block-buttons\"><!-- wp:button --><div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\"{$attributes}>Go</a></div><!-- /wp:button --></div><!-- /wp:buttons -->";
		$title      = '<!-- wp:heading {"level":1} --><h1 class="wp-block-heading">Title</h1><!-- /wp:heading -->';
		return array(
			'button without a link'   => array( $get_button( '' ), array( 'button has no link' ) ),
			'button with a link'      => array( $get_button( ' href="/about/"' ), array() ),
			'button to nothing'       => array( $get_button( ' href="/abuot/"' ), array( '/abuot/ leads to nothing' ) ),
			'link without an address' => array( $get_link( '#' ), array( 'no address' ) ),
			'page'                    => array( $get_link( '/about/' ) . $get_link( 'http://example.org/about/#more' ), array() ),
			'page that is not there'  => array( $get_link( 'http://example.org/abuot/' ), array( 'leads to nothing' ) ),
			'page in the trash'       => array( $get_link( '/?page_id=[thrown]' ), array( 'in the trash' ) ),
			'draft'                   => array( $get_link( '/?page_id=[soon]' ), array( '“soon” is not published' ) ),
			'category'                => array( $get_link( '/category/news/' ) . $get_link( '/category/nwes/' ), array( '/category/nwes/' ) ),
			'archives and files'      => array( $get_link( '/' ) . $get_link( '/journal/' ) . $get_link( '/2026/' ) . $get_link( '/feed/' ) . $get_link( '/wp-content/uploads/a.pdf' ) . $get_link( '/wp-login.php' ) . $get_link( '#more' ), array() ),
			'other sites'             => array( $get_link( 'https://example.com/nothing/' ) . $get_link( 'mailto:a@example.com' ) . $get_link( 'tel:123' ), array() ),
			'two main headings'       => array( $title . $get_link( '/about/' ) . $title, array( 'second main heading' ) ),
			'one main heading'        => array( $title, array() ),
		);
	}

	public function test_says_what_to_do_when_nothing_is_found() {
		$this->log_in( 'editor' );

		$this->assertStringContainsString( 'Try fewer or other words.', $this->search( 'quokka' )['hint'] );
		$this->assertStringContainsString( 'Try fewer or other words', wp_get_ability( 'core/patterns-query' )->execute( array( 'where' => array( 'search' => 'quokka' ) ) )['hint'] );
		$this->assertStringContainsString( 'Did you mean `core/heading`?', wp_get_ability( 'core/block-types-query' )->execute( array( 'where' => array( 'names' => array( 'core/headline' ) ) ) )['hint'] );
	}

	/**
	 * Runs the update ability with one `replace`.
	 */
	private function replace( int $id, array $edit ) {
		return $this->execute( 'update', $id, array( 'edits' => array( array( 'action' => 'replace' ) + $edit ) ) );
	}

	/**
	 * A browser reads everything after it as a part of the tag, so the paragraph would be empty.
	 */
	public function test_does_not_leave_half_of_a_tag() {
		$this->log_in( 'editor' );
		$id     = $this->create_with_paragraphs( array( 'Our <a href="https://old.example/a">page</a> about clay' ), array( 'post_type' => 'page' ) );
		$stored = $this->get_stored( $id );
		foreach ( array( '<a href="java', 'more <b', '<img src=x ' ) as $replace ) {
			$error = $this->replace( $id, compact( 'replace' ) + array( 'find' => 'about' ) );
			$this->assertWPError( $error, $replace );
			$this->assertStringContainsString( 'Send the whole tag.', $error->get_error_message() );
			$this->assertSame( $stored, get_post( $id )->post_content );
		}

		// Half of a tag is fine when the other half is there already, and so is a sign.
		$this->assertNotWPError(
			$this->replace(
				$id,
				array(
					'find'    => '<a href="https://old.example/',
					'replace' => '<a href="https://new.example/',
				)
			)
		);
		$this->assertStringContainsString( '<a href="https://new.example/a">page</a> about clay', get_post( $id )->post_content );
	}

	public function test_replaces_an_exact_text() {
		$this->log_in( 'editor' );
		$pattern = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => '<!-- wp:paragraph {"metadata":{"name":"Text","bindings":{"__default":{"source":"core/pattern-overrides"}}}} --><p>Text</p><!-- /wp:paragraph -->',
			)
		);
		$content = '<!-- wp:paragraph {"textColor":"contrast"} -->' . "\n" . '<p class="has-contrast-color has-text-color">Studio Nord &amp; <a href="/studio-nord/">more of Studio Nord</a></p>' . "\n" . '<!-- /wp:paragraph -->'
			. "\n\n" . '<!-- wp:table -->' . "\n" . '<figure class="wp-block-table"><table class="has-fixed-layout"><tbody><tr><td>Studio Nord</td></tr></tbody></table></figure>' . "\n" . '<!-- /wp:table -->'
			. "\n\n" . '<!-- wp:image -->' . "\n" . '<figure class="wp-block-image"><img src="studio-nord.jpg" alt="In the Studio Nord"/></figure>' . "\n" . '<!-- /wp:image -->'
			. "\n\n" . "<!-- wp:block {\"ref\":{$pattern},\"content\":{\"Text\":{\"content\":\"Studio Nord\"}}} /-->";
		$id      = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $content,
			)
		);
		$content = $this->get_stored( $id );

		// It is there more than once, so nothing changes, and the message says how to go on.
		$error = $this->replace(
			$id,
			array(
				'find'    => 'Studio Nord',
				'replace' => 'Atelier Nord',
			)
		);
		$this->assertSame( 'text_not_found', $error->get_error_code() );
		$this->assertStringContainsString( 'The text is there 5 times, and not 1.', $error->get_error_message() );
		$this->assertSame( $content, get_post( $id )->post_content );

		$result = $this->replace(
			$id,
			array(
				'find'    => 'Studio Nord',
				'replace' => 'Atelier Nord',
				'count'   => 5,
			)
		);
		$this->assertNotWPError( $result );
		// Not in addresses, and nothing else is different.
		$this->assertSame( str_replace( 'Studio Nord', 'Atelier Nord', $content ), get_post( $id )->post_content );

		$ref    = $this->execute( 'get', $id )['blocks'][0]['ref'];
		$result = $this->replace(
			$id,
			array(
				'ref'     => $ref,
				'find'    => 'Nord & <a href="/studio-nord/">',
				'replace' => 'Nord – <a href="/atelier/">',
			)
		);
		$this->assertNotWPError( $result );
		$this->assertStringContainsString( 'Atelier Nord – <a href="/atelier/">more', get_post( $id )->post_content );
	}

	/**
	 * @dataProvider data_text_that_is_not_there
	 */
	public function test_says_why_a_text_is_not_there( string $find, string $message ) {
		$this->log_in( 'editor' );
		$id    = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:paragraph {"textColor":"contrast"} --><p class="has-contrast-color has-text-color">Open from <strong>10 am</strong> on</p><!-- /wp:paragraph -->',
			)
		);
		$error = $this->replace(
			$id,
			array(
				'find'    => $find,
				'replace' => 'x',
			)
		);

		$this->assertSame( 'text_not_found', $error->get_error_code() );
		$this->assertStringContainsString( $message, $error->get_error_message() );
	}

	public static function data_text_that_is_not_there(): array {
		return array(
			'other text'         => array( 'closed', 'It has to be exact' ),
			'formatting between' => array( 'from 10 am', 'All of its words are' ),
			'name of a color'    => array( 'contrast', 'It has to be exact' ),
			'part of the markup' => array( 'strong', 'It has to be exact' ),
		);
	}

	/**
	 * Clients send a request again when the answer takes too long.
	 */
	public function test_the_same_request_does_nothing_twice() {
		$this->log_in( 'editor' );
		$id    = $this->create_page();
		$input = $this->insert( $this->get_paragraph( 'Only once' ) );
		$first = $this->execute( 'update', $id, $input );
		$again = $this->execute( 'update', $id, $input );

		$this->assertArrayNotHasKey( 'repeated', $first );
		$this->assertNotEmpty( $again['repeated'] );
		$this->assertSame( $first['revision'], $again['revision'] );
		$this->assertSame( 1, substr_count( get_post( $id )->post_content, 'Only once' ) );

		// Someone who takes it back can do it again.
		$this->execute( 'undo', $id, array( 'revision' => $first['revision'] ) );
		$this->assertArrayNotHasKey( 'repeated', $this->execute( 'update', $id, $input ) );
		$this->assertSame( 1, substr_count( get_post( $id )->post_content, 'Only once' ) );

		// Another person is not a client that tries again.
		$this->log_in( 'editor' );
		$this->assertArrayNotHasKey( 'repeated', $this->execute( 'update', $id, $input ) );

		$data = array( 'blocks' => array( $this->get_paragraph( 'New page' ) ) );
		$page = $this->create( $data );
		$this->assertSame( $page['id'], $this->create( $data )['id'] );
		wp_trash_post( $page['id'] );
		$this->assertNotSame( $page['id'], $this->create( $data )['id'] );
	}

	public function test_suggests_names_that_exist() {
		$this->log_in( 'editor' );
		$get_message = function ( string $name, array $attributes = array() ): string {
			return $this->create( array( 'blocks' => array( compact( 'name', 'attributes' ) ) ) )->get_error_message();
		};
		register_block_pattern(
			'test/call-to-action',
			array(
				'title'   => 'Call to action',
				'synced'  => true,
				'content' => self::CONTENT,
			)
		);
		$messages = array(
			$get_message( 'core/headline' ),
			$get_message( 'core/xyz' ),
			$get_message( 'core/block', array( 'ref' => 'other/call-to-actions' ) ),
			$get_message( 'core/pattern', array( 'slug' => 'call-to-action' ) ),
		);
		unregister_block_pattern( 'test/call-to-action' );

		$this->assertStringEndsWith( 'There is no block with this name. Did you mean `core/heading`?', $messages[0] );
		$this->assertStringEndsWith( 'There is no block with this name.', $messages[1] );
		$this->assertStringEndsWith( 'Did you mean `test/call-to-action`?', $messages[2] );
		$this->assertStringEndsWith( 'Did you mean `test/call-to-action`?', $messages[3] );
	}

	public function test_synced_patterns_keep_their_options_and_slots() {
		$this->log_in( 'editor' );
		foreach ( array( 'card', 'cards' ) as $name ) {
			register_block_pattern(
				"synced-patterns-theme/{$name}",
				array(
					'title'    => $name,
					'synced'   => true,
					'filePath' => DIR_TESTDATA . "/synced-patterns/synced-patterns-theme/patterns/{$name}.php",
				)
			);
		}
		register_block_pattern(
			'test/normal',
			array(
				'title'   => 'Normal',
				'content' => '<!-- wp:group --><div class="wp-block-group"><!-- wp:pattern {"slug":"synced-patterns-theme/card"} /--></div><!-- /wp:group -->',
			)
		);
		$card   = array(
			'name'       => 'core/block',
			'attributes' => array(
				'ref'     => 'synced-patterns-theme/card',
				'options' => array( 'tone' => 'dark' ),
				'content' => array( 'Title' => array( 'content' => 'Mine' ) ),
			),
		);
		$cards  = array(
			'name'        => 'core/block',
			'attributes'  => array( 'ref' => 'synced-patterns-theme/cards' ),
			'innerBlocks' => array(
				array(
					'name'        => 'core/slot',
					'attributes'  => array( 'name' => 'Cards' ),
					'innerBlocks' => array(
						$card,
						array(
							'name'       => 'core/pattern',
							'attributes' => array( 'slug' => 'synced-patterns-theme/card' ),
						),
					),
				),
			),
		);
		$normal = array(
			'name'       => 'core/pattern',
			'attributes' => array( 'slug' => 'test/normal' ),
		);

		$contents = $this->get_content_of_each_ability( array( $cards, $normal ) );
		foreach ( $contents as $ability => $content ) {
			list( $instance, , $group ) = parse_blocks( $content );
			$this->assertSame( array( 'ref' => 'synced-patterns-theme/cards' ), $instance['attrs'], $ability );
			$this->assertSame( 'core/slot', $instance['innerBlocks'][0]['blockName'], $ability );
			list( $first, $second ) = $instance['innerBlocks'][0]['innerBlocks'];
			$this->assertSameSetsWithIndex( $card['attributes'], $first['attrs'], $ability );
			$this->assertSame( array( 'ref' => 'synced-patterns-theme/card' ), $second['attrs'], $ability );
			// The normal pattern is a copy, but the synced one inside of it is not.
			$this->assertSame( 'core/group', $group['blockName'], $ability );
			$this->assertSame( array( 'ref' => 'synced-patterns-theme/card' ), $group['innerBlocks'][0]['attrs'], $ability );
			$this->assertSame( array(), WP_Block_Markup::validate( $content ), $ability );
		}
		foreach ( array( 'synced-patterns-theme/card', 'synced-patterns-theme/cards', 'test/normal' ) as $name ) {
			unregister_block_pattern( $name );
		}
	}

	/**
	 * WordPress filters all of a post again with each save.
	 */
	public function test_html_of_someone_else_does_not_get_lost() {
		$map = "<!-- wp:paragraph -->\n<p>Hi</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:html -->\n<iframe src=\"https://example.com/map\"></iframe>\n<!-- /wp:html -->";
		$this->log_in( 'administrator' );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
			kses_init();
		}
		$id  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $map,
			)
		);
		$old = $this->execute( 'update', $id, $this->get_edit( $id, 'First' ) )['revision'];
		$map = str_replace( 'Hi', 'First', $map );

		// An administrator of the site in a network. On a single site, this is the same with this filter.
		add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps, 10, 2 );
		$this->log_in( 'administrator' );
		$update = static fn( array $data ) => wp_get_ability( 'core/content-update' )->execute(
			array(
				'where' => array(
					'type' => 'page',
					'id'   => $id,
				),
				'data'  => $data,
			)
		);
		foreach ( array(
			$this->execute( 'update', $id, $this->get_edit( $id, 'New' ) ),
			$this->execute( 'undo', $id, array( 'revision' => $old ) ),
			$update( array( 'title' => 'New' ) ),
			$update( array( 'content' => str_replace( 'First', 'New', $map ) ) ),
		) as $error ) {
			$this->assertWPError( $error );
			$this->assertSame( 'html_not_allowed', $error->get_error_code() );
			$this->assertStringContainsString( '<iframe>', $error->get_error_message() );
			$this->assertSame( $map, get_post( $id )->post_content );
			$this->assertNotSame( 'New', get_post( $id )->post_title );
		}

		// Whoever takes it out on purpose can do that.
		$this->assertNotWPError( $update( array( 'content' => '<!-- wp:paragraph --><p>No map</p><!-- /wp:paragraph -->' ) ) );
		$this->assertNotWPError( $this->execute( 'update', $id, $this->get_edit( $id, 'New' ) ) );
	}

	public function test_updating_content_says_how_to_change_blocks() {
		$this->log_in( 'editor' );
		$id     = $this->create_page();
		$stored = $this->get_stored( $id );
		$update = static function ( $data ) use ( $id ) {
			return wp_get_ability( 'core/content-update' )->execute(
				array(
					'where' => array(
						'type' => 'page',
						'id'   => $id,
					),
					'data'  => $data,
				)
			);
		};
		$error  = $update( array( 'blocks' => array( $this->get_paragraph( 'New' ) ) ) );

		$this->assertWPError( $error );
		$this->assertSame( 'ability_invalid_input', $error->get_error_code() );
		$this->assertStringContainsString( '`core/content-blocks-update`', $error->get_error_message() );
		$this->assertSame( $stored, get_post( $id )->post_content );
		$this->assertStringNotContainsString( 'blocks', $update( array( 'nope' => 1 ) )->get_error_message() );
	}

	public function test_follows_the_rules_of_the_post_type() {
		$this->log_in( 'administrator' );
		$args = array(
			'public'            => true,
			'show_in_abilities' => true,
			'capability_type'   => 'page',
		);
		register_post_type( 'test_no_editor', $args + array( 'supports' => array( 'title' ) ) );
		register_post_type(
			'test_locked',
			$args + array(
				'supports'      => array( 'title', 'editor' ),
				'template'      => array( array( 'core/paragraph' ) ),
				'template_lock' => 'all',
			)
		);
		foreach ( array( 'core/content-create', 'core/content-update', 'core/content-delete', 'core/content-query' ) as $name ) {
			wp_unregister_ability( $name );
		}
		$GLOBALS['wp_current_filter'][] = 'wp_abilities_api_init';
		( new WP_Abilities_Content() )->register();
		array_pop( $GLOBALS['wp_current_filter'] );

		$blocks = array( 'blocks' => array( $this->get_paragraph( 'Hi' ) ) );
		$error  = $this->assert_creates_nothing( 'content_invalid_attribute', array( 'type' => 'test_no_editor' ) + $blocks );
		$this->assertStringContainsString( 'The blocks attribute is only supported for post types that support the editor feature.', $error->get_error_message() );
		$this->assert_creates_nothing( 'locked', array( 'type' => 'test_locked' ) + $blocks );
	}

	/**
	 * Raw content is saved without the checks of `blocks`, so the answer says what is wrong with it.
	 */
	public function test_says_what_is_wrong_with_raw_content() {
		$this->log_in( 'administrator' );
		$html   = '<!-- wp:html --><h2>Title</h2><!-- /wp:html -->';
		$result = $this->create( array( 'content' => $html ) );
		$this->assertSame( array( 'raw_html' ), array_column( $result['problems'], 'code' ) );

		// Only what is new.
		$update = static fn( string $content ) => wp_get_ability( 'core/content-update' )->execute(
			array(
				'where' => array(
					'type' => 'page',
					'id'   => $result['id'],
				),
				'data'  => compact( 'content' ),
			)
		);
		$this->assertArrayNotHasKey( 'problems', $update( $html . '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' ) );
		$this->assertSame( array( 'invalid_markup' ), array_column( $update( $html . '<!-- wp:heading --><p>Text</p><!-- /wp:heading -->' )['problems'], 'code' ) );
		// Content of the classic editor has no blocks.
		$this->assertArrayNotHasKey( 'problems', $update( '<p>Text</p>' ) );
	}
}
