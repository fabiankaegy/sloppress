<?php
/**
 * Tests for blocks of a header that move into the menu.
 *
 * @package WordPress
 * @subpackage Block Supports
 *
 * @group block-supports
 */
class Tests_Block_Supports_MenuPlace extends WP_UnitTestCase {
	/**
	 * @dataProvider data_menus
	 *
	 * @covers ::_wp_get_menu_button_query
	 */
	public function test_finds_where_the_menu_is_behind_a_button( $attributes, $expected ) {
		$this->assertSame( $expected, _wp_get_menu_button_query( $attributes ) );
	}

	public function data_menus() {
		return array(
			'the fixed size'      => array( array(), '(width < 600px)' ),
			'a size of the theme' => array( array( 'menuButtonAt' => '@tablet' ), '(width <= 782px)' ),
			'a size that is gone' => array( array( 'menuButtonAt' => '@gone' ), '(width < 600px)' ),
			'not text'            => array( array( 'menuButtonAt' => array( '@tablet' ) ), '(width < 600px)' ),
			'always'              => array( array( 'overlayMenu' => 'always' ), 'all' ),
			'never'               => array(
				array(
					'overlayMenu'  => 'never',
					'menuButtonAt' => '@tablet',
				),
				null,
			),
		);
	}

	private function render_part( $navigation, $metadata = '{"metadata":{"placeInMenu":true}}' ) {
		// A menu before the header is another one.
		do_blocks( '<!-- wp:navigation {"overlayMenu":"always"} --><!-- wp:navigation-link {"label":"Other","url":"/other"} /--><!-- /wp:navigation -->' );
		_wp_follow_menu_of_part( 'start' );
		$html = do_blocks( '<!-- wp:navigation ' . $navigation . ' --><!-- wp:navigation-link {"label":"Bags","url":"/bags"} /--><!-- /wp:navigation --><!-- wp:paragraph ' . $metadata . ' --><p>Sale</p><!-- /wp:paragraph -->' );
		return _wp_render_menu_place( "<header>$html</header>" );
	}

	/**
	 * @covers ::_wp_mark_block_for_menu
	 * @covers ::_wp_render_menu_place
	 * @covers ::_wp_follow_menu_of_part
	 */
	public function test_only_a_header_with_such_a_block_has_the_script() {
		$html = $this->render_part( '{"menuButtonAt":"@tablet"}' );
		$this->assertSame( 1, substr_count( $html, 'Sale' ) );
		$this->assertMatchesRegularExpression( '~<p[^>]* data-in-menu~', $html );
		$this->assertMatchesRegularExpression( '~@media \(scripting: enabled\)\{@media \(width <= 782px\)\{\[data-menu-part="(menu-part-\d+)"\] \[data-in-menu\].*data-part="\1"~s', $html );

		$this->assertStringNotContainsString( '<script', $this->render_part( '{}', '{}' ) );
		$this->assertStringNotContainsString( '<script', $this->render_part( '{"overlayMenu":"never"}' ) );
	}

	/**
	 * WordPress changes the text of a page, and takes a `<` in a script for the start of a tag.
	 *
	 * @dataProvider data_scripts
	 *
	 * @coversNothing
	 */
	public function test_wordpress_does_not_change_the_scripts( $name ) {
		foreach ( array( '.js', '.min.js' ) as $suffix ) {
			$script = '<p>One</p>' . wp_get_inline_script_tag( file_get_contents( ABSPATH . WPINC . "/js/$name$suffix" ) );
			$this->assertSame( $script, convert_smilies( wptexturize( $script ) ), "$name$suffix" );
		}
	}

	public function data_scripts() {
		return array(
			array( 'display-as' ),
			array( 'menu-place' ),
		);
	}
}
