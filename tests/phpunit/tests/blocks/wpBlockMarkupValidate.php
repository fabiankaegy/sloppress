<?php
/**
 * Tests for WP_Block_Markup::validate().
 *
 * @package WordPress
 * @subpackage Blocks
 *
 * @covers WP_Block_Markup::validate
 * @covers WP_Block_Markup_Validator
 * @covers WP_Block_HTML_Node
 *
 * @group blocks
 */
class Tests_Blocks_wpBlockMarkupValidate extends WP_UnitTestCase {

	/**
	 * When this fails, tools/slopfork/block-save/build.js prints why it left out a version.
	 */
	public function test_every_older_version_is_supported() {
		WP_Block_Markup::validate( '' );

		$versions = WP_Block_Save_Functions::DEPRECATED;
		$this->assertGreaterThan( 50, count( $versions ) );
		foreach ( $versions as $name => $methods ) {
			$this->assertNotContains( null, $methods, $name );
		}
	}

	/**
	 * The editor loads all of these without an error.
	 *
	 * @dataProvider data_fixtures
	 *
	 * @param string $content Block markup.
	 */
	public function test_accepts_what_the_editor_accepts( string $content ) {
		$codes = array_column( WP_Block_Markup::validate( $content ), 'code' );

		$this->assertNotContains( 'invalid_markup', $codes );
		$this->assertNotContains( 'not_checked', $codes );
	}

	/**
	 * Data provider.
	 *
	 * @return Generator<string, array{0: string}>
	 */
	public static function data_fixtures(): Generator {
		foreach ( glob( dirname( ABSPATH ) . '/gutenberg/test/integration/fixtures/blocks/*.html' ) as $file ) {
			if ( ! str_ends_with( $file, '.serialized.html' ) ) {
				yield basename( $file, '.html' ) => array( file_get_contents( $file ) );
			}
		}
	}

	/**
	 * @dataProvider data_valid_markup
	 *
	 * @param string $content Block markup.
	 */
	public function test_accepts_valid_markup( string $content ) {
		$this->assertSame( array(), WP_Block_Markup::validate( $content ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function data_valid_markup(): array {
		return array(
			'nothing'                     => array( '' ),
			'space between blocks'        => array( "\n<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->\n\n<!-- wp:latest-posts /-->\n" ),
			'class only in the HTML'      => array( '<!-- wp:paragraph --><p class="mine">Hi</p><!-- /wp:paragraph -->' ),
			'ID only in the HTML'         => array( '<!-- wp:paragraph --><p id="mine">Hi</p><!-- /wp:paragraph -->' ),
			'other order and spaces'      => array( "<!-- wp:paragraph {\"textColor\":\"black\",\"align\":\"wide\",\"style\":{\"spacing\":{\"margin\":{\"top\":\"0\",\"left\":\"0.5em\"}}}} -->\n\n<P style='margin-left: .5em; margin-top: 0px'   class='has-text-color  has-black-color alignwide'>Hi</P><!-- /wp:paragraph -->" ),
			'empty attribute'             => array( '<!-- wp:paragraph --><p title="">Hi</p><!-- /wp:paragraph -->' ),
			'attribute from JavaScript'   => array( '<!-- wp:separator {"textColor":"black"} --><hr class="wp-block-separator has-text-color has-black-color has-alpha-channel-opacity"/><!-- /wp:separator -->' ),
			'block without a save method' => array( '<!-- wp:html --><div><iframe></iframe><p></div><!-- /wp:html -->' ),
		);
	}

	/**
	 * @dataProvider data_problems
	 *
	 * @param string $content Block markup.
	 * @param string $path    Expected path.
	 * @param string $code    Expected problem code.
	 */
	public function test_finds_a_problem( string $content, string $path, string $code ) {
		$problems = WP_Block_Markup::validate( $content );

		$this->assertCount( 1, $problems );
		$this->assertSame( $path, $problems[0]['path'] );
		$this->assertSame( $code, $problems[0]['code'] );
		$this->assertNotEmpty( $problems[0]['message'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function data_problems(): array {
		return array(
			'HTML without a block'         => array( '<p>Hi</p>', 'blocks[0]', 'html_outside_blocks' ),
			'block that is not registered' => array( '<!-- wp:nope /-->', 'blocks[0] (core/nope)', 'unknown_block' ),
			'missing class'                => array(
				'<!-- wp:heading --><h2 class="wp-block-heading">Hi</h2><!-- /wp:heading --><!-- wp:heading {"textColor":"black"} --><h2 class="wp-block-heading">Hi</h2><!-- /wp:heading -->',
				'blocks[1] (core/heading)',
				'invalid_markup',
			),
			'older markup'                 => array( '<!-- wp:heading --><h2>Hi</h2><!-- /wp:heading -->', 'blocks[0] (core/heading)', 'outdated_markup' ),
			'older attribute'              => array(
				'<!-- wp:heading {"textAlign":"center"} --><h2 class="wp-block-heading has-text-align-center">Hi</h2><!-- /wp:heading -->',
				'blocks[0] (core/heading)',
				'outdated_markup',
			),
			'older default'                => array(
				'<!-- wp:media-text --><div class="wp-block-media-text alignwide is-stacked-on-mobile"><figure class="wp-block-media-text__media"></figure><div class="wp-block-media-text__content"></div></div><!-- /wp:media-text -->',
				'blocks[0] (core/media-text)',
				'outdated_markup',
			),
			'older name'                   => array( '<!-- wp:text --><p>Hi</p><!-- /wp:text -->', 'blocks[0] (core/text)', 'outdated_markup' ),
			'unknown attribute'            => array( '<!-- wp:paragraph {"nope":1} --><p>Hi</p><!-- /wp:paragraph -->', 'blocks[0] (core/paragraph).attributes.nope', 'ignored_attribute' ),
			'attribute of the HTML'        => array( '<!-- wp:paragraph {"content":"Ho"} --><p>Hi</p><!-- /wp:paragraph -->', 'blocks[0] (core/paragraph).attributes.content', 'ignored_attribute' ),
			'wrong type'                   => array( '<!-- wp:latest-posts {"postsToShow":"5"} /-->', 'blocks[0] (core/latest-posts).attributes.postsToShow', 'ignored_attribute' ),
			'broken JSON'                  => array( '<!-- wp:paragraph {broken} --><p>Hi</p><!-- /wp:paragraph -->', 'blocks[0] (core/paragraph).attributes', 'ignored_attribute' ),
			'invalid UTF-8'                => array( "<!-- wp:paragraph --><p>\xF1</p><!-- /wp:paragraph -->", 'blocks[0] (core/paragraph)', 'not_checked' ),
			'huge number'                  => array( '<!-- wp:text-columns {"columns":1000000000} --><p>Hi</p><!-- /wp:text-columns -->', 'blocks[0] (core/text-columns)', 'invalid_markup' ),
		);
	}

	public function test_describes_invalid_markup() {
		$this->assertSame(
			array(
				array(
					'path'     => 'blocks[0] (core/group).innerBlocks[0] (core/heading)',
					'code'     => 'invalid_markup',
					'message'  => 'Expected `<h3>`, but found `<h2>`.',
					'expected' => '<h3 class="wp-block-heading">Hi</h3>',
				),
			),
			WP_Block_Markup::validate( '<!-- wp:group --><div class="wp-block-group"><!-- wp:heading {"level":3} --><h2 class="wp-block-heading">Hi</h2><!-- /wp:heading --></div><!-- /wp:group -->' )
		);
	}

	public function test_third_party_block_is_not_checked() {
		register_block_type( 'my-plugin/block' );
		$problems = WP_Block_Markup::validate( '<!-- wp:my-plugin/block --><p>Hi</p><!-- /wp:my-plugin/block -->' );
		unregister_block_type( 'my-plugin/block' );

		$this->assertSame( array( 'not_checked' ), array_column( $problems, 'code' ) );
	}

	public function test_accepts_created_markup() {
		$content = WP_Block_Markup::create(
			array(
				array(
					'name'        => 'core/group',
					'attributes'  => array( 'layout' => array( 'type' => 'constrained' ) ),
					'innerBlocks' => array(
						array(
							'name'       => 'core/paragraph',
							'attributes' => array( 'content' => 'Q&A <em>1 < 2' ),
						),
					),
				),
			)
		);

		$this->assertSame( array(), WP_Block_Markup::validate( $content ) );
	}
}
