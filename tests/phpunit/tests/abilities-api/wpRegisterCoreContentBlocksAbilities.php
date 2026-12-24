<?php

declare( strict_types=1 );

/**
 * Tests for the core/content-blocks-query, core/content-blocks-get, and core/content-blocks-update abilities.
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
		$this->assertSame( array( 'items' => array() ), $this->search( 'zebra horse' ) );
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

		$this->assertSame( array( $id ), array_column( $this->search( 'okapi' )['items'], 'id' ) );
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
		$result = $this->execute( 'update', $id, $this->get_edit( $id, 'Back\\slash' ) );

		$this->assertSame( str_replace( 'Hi', 'Back\\slash', self::CONTENT ), get_post( $id )->post_content );
		$this->assertSame( 'Back\\slash', $result['blocks'][0]['text'] );
		$this->assertSame( $this->execute( 'get', $id )['blocks'][0], $result['blocks'][0] );
		$this->assertSame( array( 'ref', 'name' ), array_keys( $result['blocks'][1] ) );
		$this->assertCount( 1, wp_get_post_revisions( $id ) );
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
		$id   = $this->create_page();
		$edit = $this->get_edit( $id, 'New' );

		$this->log_in( 'author' );
		foreach ( array( $this->execute( 'get', $id ), $this->execute( 'update', $id, $edit ) ) as $error ) {
			$this->assertWPError( $error );
			$this->assertSame( 'ability_invalid_permissions', $error->get_error_code() );
		}
		$this->assertSame( self::CONTENT, get_post( $id )->post_content );
	}

	public function test_needs_the_right_type() {
		$this->log_in( 'editor' );
		$where = array(
			'type' => 'post',
			'id'   => $this->create_page(),
		);
		$error = wp_get_ability( 'core/content-blocks-get' )->check_permissions( array( 'where' => $where ) );

		$this->assertWPError( $error );
		$this->assertSame( 'content_not_found', $error->get_error_code() );
	}
}
