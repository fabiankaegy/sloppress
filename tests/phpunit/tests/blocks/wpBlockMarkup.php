<?php
/**
 * Tests for WP_Block_Markup, and for the `save` functions that the build compiles to PHP.
 *
 * @package WordPress
 * @subpackage Blocks
 *
 * @covers WP_Block_Markup
 *
 * @group blocks
 */
class Tests_Blocks_wpBlockMarkup extends WP_UnitTestCase {

	/**
	 * Blocks that the editor serializes without their `save` function.
	 */
	const SPECIAL_BLOCKS = array( 'core/freeform', 'core/html', 'core/missing' );

	/**
	 * Blocks for widgets, which do not exist in the post editor.
	 */
	const WIDGET_BLOCKS = array( 'core/legacy-widget', 'core/widget-group' );

	/**
	 * When this fails, tools/slopfork/block-save/build.js prints why it left out a block.
	 */
	public function test_every_core_block_is_supported() {
		WP_Block_Markup::create( array() );

		// Not from the registry, because other tests leave blocks in it.
		$core_blocks = array_column( require BLOCKS_PATH . 'blocks-json.php', 'name' );
		$this->assertGreaterThan( 100, count( $core_blocks ) );
		$this->assertSame(
			array(),
			array_values( array_diff( $core_blocks, array_keys( WP_Block_Save_Functions::BLOCKS ), self::SPECIAL_BLOCKS, self::WIDGET_BLOCKS ) )
		);
	}

	/**
	 * The expected markup is what the JavaScript serializer returns for the same blocks.
	 *
	 * @dataProvider data_fixtures
	 *
	 * @param array  $blocks   Blocks.
	 * @param string $expected Block markup.
	 */
	public function test_matches_the_editor( array $blocks, string $expected ) {
		$actual = WP_Block_Markup::create( $blocks );

		$this->assertNotWPError( $actual );
		$this->assertSame(
			$this->sort_attributes( parse_blocks( $expected ) ),
			$this->sort_attributes( parse_blocks( $actual ) )
		);
	}

	/**
	 * Data provider.
	 *
	 * Leaves out fixtures of deprecated blocks, because their attributes are not complete.
	 *
	 * @return Generator<string, array{0: array, 1: string}>
	 */
	public static function data_fixtures(): Generator {
		$registry = WP_Block_Type_Registry::get_instance();

		foreach ( glob( dirname( ABSPATH ) . '/gutenberg/test/integration/fixtures/blocks/*.serialized.html' ) as $file ) {
			$name   = basename( $file, '.serialized.html' );
			$blocks = json_decode( file_get_contents( dirname( $file ) . "/{$name}.json" ), true );

			foreach ( self::get_names( $blocks ) as $block_name ) {
				if ( ! $registry->is_registered( $block_name ) || in_array( $block_name, self::SPECIAL_BLOCKS, true ) ) {
					continue 2;
				}
			}
			if ( ! str_contains( $name, '__deprecated' ) ) {
				yield $name => array( $blocks, rtrim( file_get_contents( $file ), "\n" ) );
			}
		}
	}

	private static function get_names( array $blocks ): array {
		$names = array();
		foreach ( $blocks as $block ) {
			array_push( $names, $block['name'], ...self::get_names( $block['innerBlocks'] ) );
		}
		return $names;
	}

	/**
	 * Sorts the attributes, because the fixtures have the order from before the editor loads the
	 * attributes of the server.
	 */
	private function sort_attributes( array $blocks ): array {
		foreach ( $blocks as &$block ) {
			ksort( $block['attrs'] );
			$block['innerBlocks'] = $this->sort_attributes( $block['innerBlocks'] );
		}
		return $blocks;
	}

	public function test_adds_default_values() {
		$this->assertSame(
			"<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Title</h2>\n<!-- /wp:heading -->",
			WP_Block_Markup::create(
				array(
					array(
						'name'       => 'core/heading',
						'attributes' => array( 'content' => 'Title' ),
					),
				)
			)
		);
	}

	public function test_adds_default_values_inside_of_arrays() {
		$this->assertSame(
			"<!-- wp:table -->\n<figure class=\"wp-block-table\"><table class=\"has-fixed-layout\"><tbody><tr><th>Water</th><td>1 l</td></tr></tbody></table></figure>\n<!-- /wp:table -->",
			WP_Block_Markup::create(
				array(
					array(
						'name'       => 'core/table',
						'attributes' => array(
							'body' => array(
								array(
									'cells' => array(
										array(
											'content' => 'Water',
											'tag'     => 'th',
										),
										array( 'content' => '1 l' ),
									),
								),
							),
						),
					),
				)
			)
		);
	}

	public function test_closes_tags_and_escapes_characters_in_rich_text() {
		$this->assertSame(
			"<!-- wp:paragraph -->\n<p>Q&amp;A: \"it's <em>1 &lt; 2</em></p>\n<!-- /wp:paragraph -->",
			WP_Block_Markup::create(
				array(
					array(
						'name'       => 'core/paragraph',
						'attributes' => array( 'content' => 'Q&A: "it\'s <em>1 < 2' ),
					),
				)
			)
		);
	}

	public function test_empty_object_stays_an_object() {
		$this->assertSame(
			'<!-- wp:latest-posts {"style":{}} /-->',
			WP_Block_Markup::create(
				array(
					array(
						'name'       => 'core/latest-posts',
						'attributes' => array( 'style' => array() ),
					),
				)
			)
		);
	}

	/**
	 * @dataProvider data_problems
	 *
	 * @param array  $block   Block.
	 * @param string $code    Expected error code.
	 * @param string $message Expected start of the error message.
	 */
	public function test_returns_an_error( array $block, string $code, string $message ) {
		$result = WP_Block_Markup::create( array( $block ) );

		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertStringStartsWith( $message, $result->get_error_message() );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: array, 1: string, 2: string}>
	 */
	public static function data_problems(): array {
		$paragraph = array( 'name' => 'core/paragraph' );
		return array(
			'no name'                 => array( array(), 'invalid_block', 'blocks[0]: ' ),
			'unknown block'           => array( array( 'name' => 'core/nope' ), 'unknown_block', 'blocks[0] (core/nope): ' ),
			'unsupported block'       => array( array( 'name' => 'core/html' ), 'unsupported_block', 'blocks[0] (core/html): ' ),
			'unknown attribute'       => array(
				$paragraph + array( 'attributes' => array( 'text' => 'Hi' ) ),
				'unknown_attribute',
				'blocks[0] (core/paragraph).attributes.text: ',
			),
			'wrong type'              => array(
				$paragraph + array( 'attributes' => array( 'dropCap' => 'often' ) ),
				'invalid_attribute',
				'blocks[0] (core/paragraph).attributes.dropCap ',
			),
			'wrong type in an array'  => array(
				array(
					'name'       => 'core/table',
					'attributes' => array( 'body' => array( array( 'cells' => array( array( 'content' => array( 'Hi' ) ) ) ) ) ),
				),
				'invalid_attributes',
				'blocks[0] (core/table): ',
			),
			'huge number'             => array(
				array(
					'name'       => 'core/text-columns',
					'attributes' => array( 'columns' => 1000000000 ),
				),
				'invalid_attributes',
				'blocks[0] (core/text-columns): ',
			),
			'function name'           => array(
				array(
					'name'       => 'core/table',
					'attributes' => array( 'body' => array( array( 'cells' => array( array( 'content' => array( 'toHTMLString' => 'phpversion' ) ) ) ) ) ),
				),
				'invalid_attributes',
				'blocks[0] (core/table): ',
			),
			'static method name'      => array(
				array(
					'name'       => 'core/table',
					'attributes' => array( 'body' => array( array( 'cells' => array( array( 'tag' => array( 'WP_Block_Markup', 'create' ) ) ) ) ) ),
				),
				'invalid_attributes',
				'blocks[0] (core/table): ',
			),
			'invalid tag name'        => array(
				array(
					'name'       => 'core/group',
					'attributes' => array( 'tagName' => 'div onclick=alert(1)' ),
				),
				'invalid_attributes',
				'blocks[0] (core/group): ',
			),
			'invalid UTF-8'           => array(
				$paragraph + array( 'attributes' => array( 'content' => "\xF1" ) ),
				'invalid_attributes',
				'blocks[0] (core/paragraph): ',
			),
			'block in rich text'      => array(
				$paragraph + array( 'attributes' => array( 'content' => '<div>Hi</div>' ) ),
				'invalid_nesting',
				'blocks[0] (core/paragraph): ',
			),
			'inner blocks of a leaf'  => array(
				$paragraph + array( 'innerBlocks' => array( $paragraph ) ),
				'invalid_inner_blocks',
				'blocks[0] (core/paragraph): ',
			),
			'problem in inner blocks' => array(
				array(
					'name'        => 'core/group',
					'innerBlocks' => array( $paragraph, array( 'name' => 'core/nope' ) ),
				),
				'unknown_block',
				'blocks[0] (core/group).innerBlocks[1] (core/nope): ',
			),
		);
	}

	public function test_returns_every_problem() {
		$result = WP_Block_Markup::create( array( array( 'name' => 'core/nope' ), array( 'name' => 'core/no' ) ) );

		$this->assertCount( 2, $result->get_error_messages( 'unknown_block' ) );
	}

	/**
	 * Blocks that only PHP registers have no JavaScript, so nobody has to know what it saves.
	 *
	 * @covers WP_Block_Type_Details::is_only_in_php
	 */
	public function test_blocks_that_only_php_registers() {
		register_block_type(
			'test/auto',
			array(
				'supports'        => array( 'autoRegister' => true ),
				'attributes'      => array(
					'count' => array(
						'type'  => 'integer',
						'label' => 'Number of posts',
					),
					'size'  => array(
						'type' => 'string',
						'enum' => array( 'line', 'small' ),
					),
				),
				'render_callback' => '__return_empty_string',
			)
		);
		$block  = array(
			'name'       => 'test/auto',
			'attributes' => array( 'count' => 2 ),
		);
		$markup = '<!-- wp:test/auto {"count":2} /-->';
		$this->assertSame( $markup, WP_Block_Markup::create( array( $block ) ) );
		$this->assertSame( array(), WP_Block_Markup::validate( $markup ) );

		$update = array(
			'action' => 'update',
			'ref'    => WP_Block_Markup::read( $markup )[0]['ref'],
		);
		$this->assertSame( str_replace( '2', '3', $markup ), WP_Block_Markup::edit( $markup, array( $update + array( 'attributes' => array( 'count' => 3 ) ) ) ) );
		$this->assertWPError( WP_Block_Markup::edit( $markup, array( $update + array( 'attributes' => array( 'size' => 'huge' ) ) ) ) );
		$this->assertWPError( WP_Block_Markup::create( array( $block + array( 'innerBlocks' => array( $block ) ) ) ) );

		$details = WP_Block_Type_Details::describe( WP_Block_Type_Registry::get_instance()->get_registered( 'test/auto' ) );
		$this->assertFalse( $details['accepts_inner_blocks'] );
		$this->assertSame( 'Number of posts', $details['attributes']['count']['description'] );
		unregister_block_type( 'test/auto' );
	}
}
