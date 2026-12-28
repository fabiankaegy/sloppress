<?php

require_once __DIR__ . '/mcpTestCase.php';

/**
 * The preview of a content item, with its changes and the approval.
 *
 * @group mcp
 * @covers WP_Content_Preview
 * @covers WP_Abilities_Content_Preview
 */
class Tests_MCP_Content_Preview extends WP_MCP_TestCase {

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . WPINC . '/class-wp-content-preview.php';
		$this->capabilities = array( 'extensions' => array( self::VIEWS => (object) array() ) );
	}

	private static function paragraphs( ...$texts ) {
		return implode( "\n\n", array_map( static fn( $text ) => "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->", $texts ) );
	}

	private function get_changes( $before, $after ) {
		$create = static fn( $content ) => self::factory()->post->create_and_get( array( 'post_title' => 'Same', 'post_content' => $content ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		return array_map(
			static fn( $change ) => trim( $change['type'] . ' ' . $change['text'] . ( isset( $change['before'] ) ? " (was {$change['before']})" : '' ) . ' ' . ( $change['at'] ?? '' ) ),
			( new WP_Content_Preview( $create( $after ), $create( $before ) ) )->get_changes()
		);
	}

	public function test_finds_what_is_different() {
		$this->assertSame( array(), $this->get_changes( self::paragraphs( 'A', 'B' ), self::paragraphs( 'A', 'B' ) ) );
		$this->assertSame( array( 'changed C (was B) 1' ), $this->get_changes( self::paragraphs( 'A', 'B' ), self::paragraphs( 'A', 'C' ) ) );
		$this->assertSame( array( 'new B 1' ), $this->get_changes( self::paragraphs( 'A', 'C' ), self::paragraphs( 'A', 'B', 'C' ) ) );
		$this->assertSame( array( 'removed B' ), $this->get_changes( self::paragraphs( 'A', 'B', 'C' ), self::paragraphs( 'A', 'C' ) ) );
	}

	public function test_only_the_inner_block_is_different() {
		$group = static fn( $text ) => "<!-- wp:group -->\n<div class=\"wp-block-group\">" . self::paragraphs( 'A', $text ) . "</div>\n<!-- /wp:group -->";
		$this->assertSame( array( 'changed C (was B) 0.1' ), $this->get_changes( $group( 'B' ), $group( 'C' ) ) );
	}

	public function test_renders_the_page_and_leaves_no_traces() {
		$this->log_in( 'administrator' );
		$post = self::factory()->post->create_and_get(
			array(
				'post_status'  => 'draft',
				'post_title'   => 'Harbour',
				'post_content' => self::paragraphs( 'Boats' ) . '<!-- wp:html --><script>evil()</script><!-- /wp:html -->',
			)
		);
		// The theme of the tests prints no content.
		add_filter( 'template_include', static fn() => DIR_TESTDATA . '/mcp/single.php' );
		$query   = $GLOBALS['wp_query'];
		$filters = has_filter( 'show_admin_bar', '__return_false' );
		$html    = ( new WP_Content_Preview( $post ) )->render();
		$this->assertStringContainsString( 'data-wp-block-at="0"', $html );
		$this->assertStringContainsString( 'Boats', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( WP_Content_Preview::MARK, $html );
		$this->assertSame( $query, $GLOBALS['wp_query'] );
		$this->assertSame( $filters, has_filter( 'show_admin_bar', '__return_false' ) );
		$this->assertStringNotContainsString( WP_Content_Preview::MARK, get_post( $post->ID )->post_content );
	}

	/**
	 * Shows a post as an app does.
	 *
	 * @param WP_Post $post The post.
	 * @return array What the view gets.
	 */
	private function show( $post ) {
		$where  = array(
			'type' => $post->post_type,
			'id'   => $post->ID,
		);
		$result = $this->call( 'core-content-preview', array( 'where' => $where ) );
		return $this->call(
			'core-content-preview-page',
			array(
				'where'   => $where,
				'version' => $result['structuredContent']['version'],
			)
		)['structuredContent'];
	}

	private function approve( $post, $approval ) {
		return $this->call(
			'core-content-approve',
			array(
				'where'    => array(
					'type' => $post->post_type,
					'id'   => $post->ID,
				),
				'approval' => $approval,
			)
		);
	}

	public function test_a_block_that_throws_leaves_no_traces() {
		$this->log_in( 'administrator' );
		$post = self::factory()->post->create_and_get( array( 'post_content' => self::paragraphs( 'Boats' ) ) );
		add_filter( 'template_include', static fn() => DIR_TESTDATA . '/mcp/single.php' );
		add_filter(
			'the_content',
			static function () {
				throw new Exception( 'Broken.' );
			}
		);
		$query   = $GLOBALS['wp_query'];
		$level   = ob_get_level();
		$message = '';
		try {
			( new WP_Content_Preview( $post ) )->render();
		} catch ( Exception $e ) {
			$message = $e->getMessage();
		}
		$this->assertSame( 'Broken.', $message );
		$this->assertSame( $query, $GLOBALS['wp_query'] );
		$this->assertSame( $level, ob_get_level() );
		$this->assertFalse( has_filter( 'show_admin_bar', '__return_false' ) );
		$left = array_filter( $GLOBALS['wp_filter']['render_block']->callbacks[10] ?? array(), static fn( $hook ) => is_array( $hook['function'] ) && $hook['function'][0] instanceof WP_Content_Preview );
		$this->assertSame( array(), $left );
	}

	public function test_publishes_only_what_the_person_saw() {
		$this->log_in( 'editor' );
		$post = self::factory()->post->create_and_get( array( 'post_status' => 'draft' ) );
		$page = $this->show( $post );
		$this->assertSame( 'publish', $page['action'] );

		// Another version, another post, another person, a later end.
		wp_update_post( array( 'ID' => $post->ID, 'post_content' => 'Something else' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertTrue( $this->approve( $post, $page['approval'] )['isError'] );
		$page  = $this->show( get_post( $post->ID ) );
		$other = self::factory()->post->create_and_get( array( 'post_status' => 'draft', 'post_content' => 'Something else' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertTrue( $this->approve( $other, $page['approval'] )['isError'] );
		$this->assertTrue( $this->approve( $post, ( time() + DAY_IN_SECONDS ) . strstr( $page['approval'], '.' ) )['isError'] );
		$editor = get_current_user_id();
		$this->log_in( 'editor' );
		$this->assertTrue( $this->approve( $post, $page['approval'] )['isError'] );
		$this->assertSame( 'draft', get_post_status( $post->ID ) );

		wp_set_current_user( $editor );
		$this->assertArrayNotHasKey( 'isError', $this->approve( $post, $page['approval'] ) );
		$this->assertSame( 'publish', get_post_status( $post->ID ) );
	}

	public function test_a_contributor_submits_for_review() {
		$this->log_in( 'contributor' );
		$post = self::factory()->post->create_and_get( array( 'post_status' => 'draft', 'post_author' => get_current_user_id() ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$page = $this->show( $post );
		$this->assertSame( 'pending', $page['action'] );
		$this->assertArrayNotHasKey( 'isError', $this->approve( $post, $page['approval'] ) );
		$this->assertSame( 'pending', get_post_status( $post->ID ) );
	}

	public function test_nobody_sees_the_draft_of_someone_else() {
		$this->log_in( 'contributor' );
		$post   = self::factory()->post->create_and_get( array( 'post_status' => 'draft', 'post_author' => 1 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$result = $this->call( 'core-content-preview', array( 'where' => array( 'type' => 'post', 'id' => $post->ID ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertTrue( $result['isError'] );
	}

	public function test_the_view_has_an_address_for_each_version() {
		$this->log_in( 'editor' );
		$tools = array_column( $this->get_result( 'tools/list' )['tools'], null, 'name' );
		$uri   = $tools['core-content-preview']['_meta']['ui']['resourceUri'];
		$this->assertMatchesRegularExpression( '~^ui://core/content-preview@[0-9a-f]{8}$~', $uri );
		$this->assertSame( array( 'app' ), $tools['core-content-approve']['_meta']['ui']['visibility'] );
		$view = $this->get_result( 'resources/read', array( 'uri' => $uri ) )['contents'][0];
		$this->assertSame( 'text/html;profile=mcp-app', $view['mimeType'] );
		$this->assertStringNotContainsString( '__INFO__', $view['text'] );
		$this->assertSame( 1, substr_count( $view['text'], '</script>' ) );
	}

	public function test_an_app_without_views_can_not_approve() {
		$this->log_in( 'editor' );
		$this->capabilities = array();
		$this->assertSame( array(), preg_grep( '/preview|approve/', $this->get_tool_names() ) );
		$response = $this->send( 'tools/call', array( 'name' => 'core-content-approve' ) )->get_data();
		$this->assertSame( -32602, $response['error']['code'] );
	}
}
