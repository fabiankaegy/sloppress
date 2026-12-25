<?php
/**
 * Tests for hiding a block when the fields in it are empty.
 *
 * @package WordPress
 * @subpackage Block Supports
 *
 * @group block-supports
 * @group block-bindings
 *
 * @covers ::wp_render_block_visibility_support
 * @covers WP_Block::render
 */
class Tests_Block_Supports_EmptyFieldsVisibility extends WP_UnitTestCase {
	const FIELD = '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"core/post-meta","args":{"key":"%s"}}}}} --><p></p><!-- /wp:paragraph -->';

	private static int $post_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		self::$post_id = $factory->post->create( array( 'post_content' => sprintf( self::FIELD, 'other' ) ) );
	}

	public function set_up(): void {
		parent::set_up();
		foreach ( array( 'reporter', 'other', 'secret' ) as $key ) {
			register_post_meta(
				'post',
				$key,
				array(
					'single'       => true,
					'type'         => 'string',
					'show_in_rest' => 'secret' !== $key,
				)
			);
		}
	}

	public function tear_down(): void {
		foreach ( array( 'reporter', 'other', 'secret' ) as $key ) {
			unregister_post_meta( 'post', $key );
		}
		parent::tear_down();
	}

	/**
	 * Renders a group with a label and the given blocks, as in a template for the post.
	 *
	 * @param string $blocks     Blocks after the label.
	 * @param string $visibility Optional. The block visibility, as JSON.
	 * @return string The rendered group.
	 */
	private function render_group( string $blocks, string $visibility = '{"whenEmpty":false}' ): string {
		$markup = '<!-- wp:group {"metadata":{"blockVisibility":' . $visibility . '}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Published by:</p><!-- /wp:paragraph -->' . $blocks . '</div><!-- /wp:group -->';
		$block  = new WP_Block(
			parse_blocks( $markup )[0],
			array(
				'postId'   => self::$post_id,
				'postType' => 'post',
			)
		);
		return $block->render();
	}

	private function field( string $key ): string {
		return sprintf( self::FIELD, $key );
	}

	/**
	 * @dataProvider data_values
	 *
	 * @param string $value     The value of the field.
	 * @param bool   $is_hidden Whether the group is hidden.
	 */
	public function test_group_depends_on_value( string $value, bool $is_hidden ): void {
		update_post_meta( self::$post_id, 'reporter', $value );

		$this->assertSame( $is_hidden, '' === $this->render_group( $this->field( 'reporter' ) ) );
	}

	public static function data_values(): array {
		return array(
			'text'       => array( 'Ada', false ),
			'zero'       => array( '0', false ),
			'empty'      => array( '', true ),
			'whitespace' => array( " \n", true ),
		);
	}

	public function test_group_is_hidden_when_the_field_was_never_saved(): void {
		$this->assertSame( '', $this->render_group( $this->field( 'reporter' ) ) );
	}

	public function test_group_is_hidden_when_the_field_may_not_be_shown(): void {
		update_post_meta( self::$post_id, 'secret', 'Not for visitors' );

		$this->assertSame( '', $this->render_group( $this->field( 'secret' ) ) );
	}

	public function test_group_is_shown_when_one_of_its_fields_has_a_value(): void {
		update_post_meta( self::$post_id, 'other', 'Ada' );

		$this->assertStringContainsString( 'Published by:', $this->render_group( $this->field( 'reporter' ) . $this->field( 'other' ) ) );
	}

	public function test_fields_in_nested_blocks_count(): void {
		$nested = '<!-- wp:group --><div class="wp-block-group">' . $this->field( 'reporter' ) . '</div><!-- /wp:group -->';

		$this->assertSame( '', $this->render_group( $nested ) );

		update_post_meta( self::$post_id, 'reporter', 'Ada' );
		$this->assertStringContainsString( 'Ada', $this->render_group( $nested ) );
	}

	public function test_group_without_the_setting_is_shown(): void {
		$this->assertStringContainsString( 'Published by:', $this->render_group( $this->field( 'reporter' ), '{"viewport":{}}' ) );
	}

	public function test_group_without_fields_is_shown(): void {
		$this->assertStringContainsString( 'Published by:', $this->render_group( '' ) );
	}

	public function test_fields_before_the_group_do_not_count(): void {
		update_post_meta( self::$post_id, 'other', 'Ada' );
		$this->render_group( $this->field( 'other' ) );

		$this->assertSame( '', $this->render_group( $this->field( 'reporter' ) ) );
	}

	/**
	 * The post content has a field with a value, but it belongs to the content
	 * and not to the group around it.
	 */
	public function test_fields_in_the_post_content_do_not_count(): void {
		update_post_meta( self::$post_id, 'other', 'Ada' );
		$this->go_to( get_permalink( self::$post_id ) );

		$content = '<!-- wp:post-content /-->';
		$this->assertStringContainsString( 'Ada', $this->render_group( $content ) );
		$this->assertSame( '', $this->render_group( $content . $this->field( 'reporter' ) ) );
	}

	public function test_a_block_with_a_field_can_hide_itself(): void {
		$markup = '<!-- wp:heading {"metadata":{"blockVisibility":{"whenEmpty":false},"bindings":{"content":{"source":"core/post-meta","args":{"key":"reporter"}}}}} --><h2 class="wp-block-heading"></h2><!-- /wp:heading -->';
		$block  = new WP_Block(
			parse_blocks( $markup )[0],
			array(
				'postId'   => self::$post_id,
				'postType' => 'post',
			)
		);

		$this->assertSame( '', $block->render() );
	}
}
