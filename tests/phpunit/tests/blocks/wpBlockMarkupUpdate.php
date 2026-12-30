<?php
/**
 * Tests for WP_Block_Markup::update(), and for the `migrate` functions that the build compiles to PHP.
 *
 * @package WordPress
 * @subpackage Blocks
 *
 * @covers WP_Block_Markup::update
 * @covers WP_Block_Markup_Updater
 *
 * @group blocks
 */
class Tests_Blocks_wpBlockMarkupUpdate extends WP_UnitTestCase {

	/**
	 * Fixtures with a different result.
	 */
	const DIFFERENT = array(
		// The editor cannot load what it saves for these, so they stay as they are.
		'core__image__deprecated-v2-add-is-resized-class',
		'core__image__deprecated-v4-remove-align-wrapper',
		// These need several steps, and the fixtures only have the first one.
		'core__cover__deprecated-9',
		'core__post-date__deprecated-v1',
		'core__post-date__deprecated-v2-unknown-display-type',
		// The fixture also has the inner blocks in the format of the editor, although they were valid.
		'core__columns__deprecated',
		// The editor updates this every time, but the result stays the same.
		'core__group-layout-content-size__deprecated',
	);

	/**
	 * The expected markup is what the JavaScript parser and serializer return for the same markup.
	 *
	 * @dataProvider data_fixtures
	 *
	 * @param string $content  Block markup.
	 * @param string $expected Markup that the editor saves.
	 */
	public function test_matches_the_editor( string $content, string $expected ) {
		$updated = WP_Block_Markup::update( $content );

		if ( in_array( 'outdated_markup', array_column( WP_Block_Markup::validate( $content ), 'code' ), true ) ) {
			$this->assertNotSame( $content, $updated );
			$this->assertSame( $this->normalize( parse_blocks( $expected ) ), $this->normalize( parse_blocks( $updated ) ) );
		} else {
			$this->assertSame( $content, $updated );
		}
	}

	/**
	 * Data provider.
	 *
	 * @return Generator<string, array{0: string, 1: string}>
	 */
	public static function data_fixtures(): Generator {
		foreach ( glob( dirname( ABSPATH ) . '/gutenberg/test/integration/fixtures/blocks/*.serialized.html' ) as $file ) {
			$name = basename( $file, '.serialized.html' );
			if ( ! in_array( $name, self::DIFFERENT, true ) ) {
				yield $name => array( file_get_contents( dirname( $file ) . "/{$name}.html" ), file_get_contents( $file ) );
			}
		}
	}

	/**
	 * Removes differences without a meaning.
	 */
	private function normalize( array $blocks ): array {
		$normalized = array();
		foreach ( $blocks as $block ) {
			$html = trim( preg_replace( '~\s*(<[^>]*?)\s*(/?>)\s*~', '$1$2', $block['innerHTML'] ) );
			if ( null === $block['blockName'] && '' === $html ) {
				continue;
			}
			// The editor reads these from the HTML, and never from the comment. A block that needs no update keeps them there.
			$block_type   = WP_Block_Type_Registry::get_instance()->get_registered( (string) $block['blockName'] );
			$from_html    = array_filter( $block_type->attributes ?? array(), static fn( $schema ) => isset( $schema['source'] ) );
			$attributes   = array_diff_key( $block['attrs'], $from_html );
			$normalized[] = array( $block['blockName'], $this->sort( $attributes ), $html, $this->normalize( $block['innerBlocks'] ) );
		}
		return $normalized;
	}

	private function sort( array $value ): array {
		if ( ! array_is_list( $value ) ) {
			ksort( $value );
		}
		return array_map(
			function ( $member ) {
				return is_array( $member ) ? $this->sort( $member ) : $member;
			},
			// The editor also writes null, which has the same meaning as no value.
			array_filter(
				$value,
				static function ( $member ) {
					return null !== $member;
				}
			)
		);
	}

	/**
	 * @dataProvider data_unchanged
	 *
	 * @param string $content Block markup.
	 */
	public function test_leaves_other_markup_alone( string $content ) {
		$outdated = '<!-- wp:heading --><h2>Hi</h2><!-- /wp:heading -->';
		$updated  = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Hi</h2>\n<!-- /wp:heading -->";

		$this->assertSame( $content, WP_Block_Markup::update( $content ) );
		$this->assertSame( "{$content}\n{$updated}{$content}", WP_Block_Markup::update( "{$content}\n{$outdated}{$content}" ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function data_unchanged(): array {
		return array(
			'nothing'                    => array( '' ),
			'HTML without a block'       => array( "\n<p>Hi\n" ),
			'attributes'                 => array( '<!-- wp:paragraph {"nope": {}, "style":{ "color":{}},"n":1.0,"u":"\u00e4/\/"}   --> <p>Hi</p><!-- /wp:paragraph -->' ),
			'block that is not valid'    => array( '<!-- wp:heading {"level":3} --><h2>Hi</h2><!-- /wp:heading -->' ),
			'block without content'      => array( '<!-- wp:latest-posts {"postsToShow":"5"} /-->' ),
			'unknown block'              => array( '<!-- wp:nope --><p>Hi</p><!-- /wp:nope -->' ),
			'broken JSON'                => array( '<!-- wp:heading {broken} --><h2>Hi</h2><!-- /wp:heading -->' ),
			'result with nested <p>'     => array( '<!-- wp:paragraph --><p>Hi</p><p>Ho</p><!-- /wp:paragraph -->' ),
			'result that is not valid'   => array( '<!-- wp:image {"width":100,"height":100} --><figure class="wp-block-image"><img src="a.png" alt="" width="100" height="100"/></figure><!-- /wp:image -->' ),
			'list that is not supported' => array( '<!-- wp:list --><ul><li>One <img src="a.png" alt=""/></li></ul><!-- /wp:list -->' ),
			'post without blocks in it'  => array( "Hi\n\n<!--more-->\n\nHo" ),
		);
	}

	/**
	 * @dataProvider data_updated
	 *
	 * @param string $content  Block markup.
	 * @param string $expected Updated block markup.
	 */
	public function test_updates_markup( string $content, string $expected ) {
		$this->assertSame( $expected, WP_Block_Markup::update( $content ) );
		$this->assertNotContains( 'outdated_markup', array_column( WP_Block_Markup::validate( $expected ), 'code' ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function data_updated(): array {
		$heading = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Hi</h2>\n<!-- /wp:heading -->";
		return array(
			'class'                    => array( '<!-- wp:heading --><h2>Hi</h2><!-- /wp:heading -->', $heading ),
			'block that is not closed' => array( '<!-- wp:heading --><h2>Hi</h2>', $heading ),
			'attribute'                => array(
				'<!-- wp:paragraph {"align":"center","style":{"color":{},"spacing":{"margin":{}}}} --><p class="has-text-align-center">Hi</p><!-- /wp:paragraph -->',
				"<!-- wp:paragraph {\"style\":{\"color\":{},\"spacing\":{\"margin\":{}},\"typography\":{\"textAlign\":\"center\"}}} -->\n<p class=\"has-text-align-center\">Hi</p>\n<!-- /wp:paragraph -->",
			),
			'attribute of a plugin'    => array(
				'<!-- wp:heading {"nope":[]} --><h2>Hi</h2><!-- /wp:heading -->',
				"<!-- wp:heading {\"nope\":[]} -->\n<h2 class=\"wp-block-heading\">Hi</h2>\n<!-- /wp:heading -->",
			),
			'only the inner block'     => array(
				"<!-- wp:group -->\n\n<div  class='wp-block-group'> <!-- wp:heading --><h2>Hi</h2><!-- /wp:heading --> </div><!-- /wp:group -->",
				"<!-- wp:group -->\n\n<div  class='wp-block-group'> {$heading} </div><!-- /wp:group -->",
			),
			'only the outer block'     => array(
				'<!-- wp:quote {"align":"center"} --><blockquote class="wp-block-quote has-text-align-center"><!-- wp:paragraph --><p >Hi</p><!-- /wp:paragraph --></blockquote><!-- /wp:quote -->',
				"<!-- wp:quote {\"textAlign\":\"center\"} -->\n<blockquote class=\"wp-block-quote has-text-align-center\"><!-- wp:paragraph --><p >Hi</p><!-- /wp:paragraph --></blockquote>\n<!-- /wp:quote -->",
			),
			'text to inner blocks'     => array(
				'<!-- wp:quote --><blockquote class="wp-block-quote"><p>One</p><p>Two &amp; <em>three</em></p></blockquote><!-- /wp:quote -->',
				"<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\"><!-- wp:paragraph -->\n<p>One</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>Two &amp; <em>three</em></p>\n<!-- /wp:paragraph --></blockquote>\n<!-- /wp:quote -->",
			),
			'escaped text in a list'   => array(
				'<!-- wp:list --><ul><li>&lt;img src=x onerror=alert(1)&gt;<ul><li>Two</li></ul></li></ul><!-- /wp:list -->',
				"<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li>&lt;img src=x onerror=alert(1)&gt;<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li>Two</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list --></li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->",
			),
			'list'                     => array(
				'<!-- wp:list {"ordered":true,"start":3} --><ol start="3"><li>One<ul><li>Two</li></ul><ul><li>Three</li></ul></li></ol><!-- /wp:list -->',
				"<!-- wp:list {\"ordered\":true,\"start\":3} -->\n<ol start=\"3\" class=\"wp-block-list\"><!-- wp:list-item -->\n<li>One<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li>Two</li>\n<!-- /wp:list-item -->\n\n<!-- wp:list-item -->\n<li>Three</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list --></li>\n<!-- /wp:list-item --></ol>\n<!-- /wp:list -->",
			),
		);
	}

	/**
	 * The older version of the Tabs block changes blocks that are there already, which keep their source otherwise.
	 */
	public function test_updates_attributes_of_inner_blocks() {
		$get_tabs = static function ( string $tabs, string $first, string $second, string $html = '<section role="tabpanel" tabindex="0" class="wp-block-tab-panel">' ): string {
			return "<!-- wp:tabs{$tabs} -->\n<div class=\"wp-block-tabs\"><!-- wp:tab-panels -->\n<div class=\"wp-block-tab-panels\"><!-- wp:tab-panel{$first} -->\n{$html}<!-- wp:paragraph --><p >One</p><!-- /wp:paragraph --></section>\n<!-- /wp:tab-panel -->\n\n<!-- wp:tab-panel{$second} -->\n{$html}<!-- wp:paragraph --><p >Two</p><!-- /wp:paragraph --></section>\n<!-- /wp:tab-panel --></div>\n<!-- /wp:tab-panels --></div>\n<!-- /wp:tabs -->";
		};

		// What a plugin added stays, and so does the source of everything else.
		$this->assertSame(
			$get_tabs( '', ' {"label":"One","nope":[]}', ' {"label":"Two","isDefault":true,"nope":{}}' ),
			WP_Block_Markup::update( $get_tabs( ' {"activeTabIndex":1}', ' {"label":"One","nope":[]}', ' {"label":"Two","nope":{}}' ) )
		);

		// Saving a block that is not valid would lose its HTML.
		$invalid = $get_tabs( ' {"activeTabIndex":1}', '', '', '<section class="mine">' );
		$this->assertSame( $invalid, WP_Block_Markup::update( $invalid ) );
	}

	public function test_updates_blocks_inside_of_a_third_party_block() {
		register_block_type( 'my-plugin/block' );
		$updated = WP_Block_Markup::update( '<!-- wp:my-plugin/block {"a":{}} --><i><!-- wp:heading --><h2>Hi</h2><!-- /wp:heading --></i><!-- /wp:my-plugin/block -->' );
		unregister_block_type( 'my-plugin/block' );

		$this->assertSame(
			"<!-- wp:my-plugin/block {\"a\":{}} --><i><!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Hi</h2>\n<!-- /wp:heading --></i><!-- /wp:my-plugin/block -->",
			$updated
		);
	}
}
