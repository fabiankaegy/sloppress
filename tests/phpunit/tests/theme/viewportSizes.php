<?php
/**
 * Tests for the screen sizes of a theme.
 *
 * @package WordPress
 * @subpackage Theme
 *
 * @group themes
 *
 * @covers WP_Viewport_Sizes
 */
class Tests_Theme_ViewportSizes extends WP_UnitTestCase {
	const SETTINGS = array(
		'huge'     => array( 'min' => '2400px' ),
		'wide'     => array(
			'label' => ' Extra large ',
			'min'   => '100rem',
		),
		'tablet'   => '1024px',
		'foldable' => array( 'max' => '45em' ),
		'mobile'   => '480px',
	);

	private static function get_queries( $settings ) {
		return array_map( static fn( $size ) => substr( $size['media_query'], 7 ), WP_Viewport_Sizes::get_all( $settings ) );
	}

	public function test_has_the_same_sizes_as_before_without_others() {
		$this->assertSame(
			array(
				'mobile'  => '(width <= 480px)',
				'tablet'  => '(480px < width <= 782px)',
				'desktop' => '(width > 782px)',
			),
			self::get_queries( null )
		);
	}

	public function test_gives_each_width_to_one_size() {
		$this->assertSame(
			array(
				'mobile'   => '(width <= 480px)',
				'foldable' => '(480px < width <= 45em)',
				'tablet'   => '(45em < width <= 1024px)',
				'desktop'  => '(1024px < width < 100rem)',
				'wide'     => '(100rem <= width < 2400px)',
				'huge'     => '(width >= 2400px)',
			),
			self::get_queries( self::SETTINGS )
		);
	}

	public function test_leaves_out_sizes_that_cannot_work() {
		$settings = array(
			'Wide'    => array( 'min' => '1600px' ),
			'desktop' => array( 'min' => '1600px' ),
			'both'    => array(
				'min' => '1600px',
				'max' => '1800px',
			),
			'text'    => '1600px',
			'unit'    => array( 'min' => '100vw' ),
			'inject'  => array( 'min' => '1px){}body{color:red}' ),
			'small'   => array( 'min' => '600px' ),
			'same'    => array( 'max' => '480px' ),
			'none'    => array(),
			7         => array( 'min' => '1600px' ),
		);
		$this->assertSame( array( 'mobile', 'tablet', 'desktop' ), array_keys( self::get_queries( $settings ) ) );
	}

	public function test_has_labels() {
		$this->assertSame( array( 'Mobile', 'Foldable', 'Tablet', 'Desktop', 'Extra large', 'Huge' ), array_column( WP_Viewport_Sizes::get_all( self::SETTINGS ), 'label' ) );
	}

	public function test_a_theme_keeps_its_sizes_and_uses_them() {
		$theme = new WP_Theme_JSON(
			array(
				'version'  => WP_Theme_JSON::LATEST_SCHEMA,
				'settings' => array( 'viewport' => self::SETTINGS + array( 'Bad name' => array( 'min' => '1px' ) ) ),
				'styles'   => array(
					'blocks' => array(
						'core/group' => array(
							'@wide'    => array( 'color' => array( 'text' => 'red' ) ),
							'@unknown' => array( 'color' => array( 'text' => 'blue' ) ),
						),
					),
				),
			)
		);

		$this->assertSameSetsWithIndex(
			array(
				'label' => 'Extra large',
				'min'   => '100rem',
			),
			$theme->get_settings()['viewport']['wide']
		);
		$this->assertSame( '@media (100rem <= width < 2400px){:root :where(.wp-block-group){color: red;}}', $theme->get_stylesheet( array( 'styles' ), null, array( 'skip_root_layout_styles' => true ) ) );
	}

	/**
	 * @covers ::wp_render_block_visibility_support
	 * @covers ::wp_render_block_states_support
	 */
	public function test_a_block_uses_the_sizes() {
		add_filter(
			'wp_theme_json_data_theme',
			static fn( $data ) => $data->update_with(
				array(
					'version'  => WP_Theme_JSON::LATEST_SCHEMA,
					'settings' => array( 'viewport' => self::SETTINGS ),
				)
			)
		);
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
		WP_Style_Engine_CSS_Rules_Store::remove_all_stores();

		$block = get_comment_delimited_block_content(
			'core/group',
			array(
				'style'    => array( '@wide' => array( 'color' => array( 'text' => '#fff' ) ) ),
				'metadata' => array(
					'blockVisibility' => array(
						'viewport' => array(
							'foldable' => false,
							'gone'     => false,
						),
					),
				),
			),
			'<div class="wp-block-group"></div>'
		);
		$html  = do_blocks( $block );
		$css   = wp_style_engine_get_stylesheet_from_context( 'block-supports', array( 'prettify' => false ) );
		$names = wp_list_pluck( WP_Block_Markup::validate( str_replace( '@wide', '@big', $block ) ), 'message' );

		remove_all_filters( 'wp_theme_json_data_theme' );
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();

		$this->assertStringContainsString( 'wp-block-hidden-foldable', $html );
		$this->assertStringNotContainsString( 'wp-block-hidden-gone', $html );
		$this->assertStringContainsString( '@media (480px < width <= 45em){.wp-block-hidden-foldable{display:none !important;}}', $css );
		$this->assertMatchesRegularExpression( '/@media \(100rem <= width < 2400px\)\{\.wp-states-\w+\{color:#fff !important;/', $css );
		$this->assertContains( 'This site has no screen size with the name "@big". It has: @mobile, @foldable, @tablet, @wide, @huge.', $names );
	}

	public function test_the_space_of_a_block_has_sizes_of_its_own() {
		$settings = self::SETTINGS + array(
			'narrow' => array(
				'max'       => '480px',
				'container' => true,
			),
			'roomy'  => array(
				'min'       => '900px',
				'container' => true,
			),
			'less'   => array(
				'min'       => '300px',
				'container' => true,
			),
		);

		$this->assertSame(
			array(
				'narrow' => '@container wp-space (width <= 480px)',
				'roomy'  => '@container wp-space (width >= 900px)',
			),
			wp_list_pluck( WP_Viewport_Sizes::get_containers( $settings ), 'media_query' )
		);
		$this->assertSame( self::get_queries( self::SETTINGS ), self::get_queries( $settings ) );
		$this->assertSame( array(), WP_Viewport_Sizes::get_containers( self::SETTINGS ) );
		$this->assertArrayHasKey( '@narrow', WP_Theme_JSON::get_viewport_media_queries( $settings ) );
		$this->assertArrayNotHasKey( '@narrow', WP_Theme_JSON::get_viewport_media_queries( $settings, array( 'include_desktop' => true ) ) );
	}

	/**
	 * @covers ::_wp_render_block_space_support
	 * @covers ::_wp_hide_block_in_states
	 */
	public function test_a_block_has_styles_for_its_space() {
		$filter = static fn( $data ) => $data->update_with(
			array(
				'version'  => WP_Theme_JSON::LATEST_SCHEMA,
				'settings' => array(
					'viewport' => array(
						'narrow' => array(
							'max'       => '480px',
							'container' => true,
						),
					),
				),
				'styles'   => array( 'blocks' => array( 'core/quote' => array( '@narrow' => array( 'color' => array( 'text' => 'red' ) ) ) ) ),
			)
		);
		add_filter( 'wp_theme_json_data_theme', $filter );
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
		WP_Style_Engine_CSS_Rules_Store::remove_all_stores();
		wp_dequeue_style( 'wp-block-space' );

		$hidden = get_comment_delimited_block_content( 'core/paragraph', array( 'metadata' => array( 'blockVisibility' => array( 'states' => array( 'core/group' => array( '@narrow' => false ) ) ) ) ), '<p>Hidden</p>' );
		$group  = static fn( $attributes, $content = '' ) => do_blocks( get_comment_delimited_block_content( 'core/group', $attributes, '<div class="wp-block-group">' . $content . '</div>' ) );

		$plain              = $group( array( 'style' => array( '@mobile' => array( 'color' => array( 'text' => '#fff' ) ) ) ), '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' );
		$is_enqueued_before = wp_style_is( 'wp-block-space' );
		$with_hidden        = $group( array(), $hidden );
		$styled             = $group( array( 'style' => array( '@narrow' => array( 'color' => array( 'text' => '#fff' ) ) ) ) );
		$nested             = $group( array( 'style' => array( '@narrow' => array( 'color' => array( 'text' => '#fff' ) ) ) ), get_comment_delimited_block_content( 'core/group', array(), '<div class="wp-block-group">' . $hidden . '</div>' ) );
		$css                = wp_style_engine_get_stylesheet_from_context( 'block-supports', array( 'prettify' => false ) );
		$global             = wp_get_global_stylesheet( array( 'styles' ) );
		$is_enqueued        = wp_style_is( 'wp-block-space' );

		remove_filter( 'wp_theme_json_data_theme', $filter );
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
		wp_dequeue_style( 'wp-block-space' );

		$this->assertStringNotContainsString( 'wp-in-space', $plain );
		$this->assertFalse( $is_enqueued_before );
		$this->assertTrue( $is_enqueued );
		$this->assertMatchesRegularExpression( '/^<div class="wp-block-group[^"]* wp-follows-space[^"]*">.*<p class="wp-block-hidden-core-group-in-narrow[^"]*">Hidden/', $with_hidden );
		$this->assertStringContainsString( 'wp-in-space', $styled );
		// The card has the styles, so what is hidden in it follows its space, and not the one of a group in it.
		$this->assertStringContainsString( 'wp-in-space', $nested );
		$this->assertStringNotContainsString( 'wp-follows-space', $nested );
		$this->assertStringContainsString( '@container wp-space (width <= 480px){.wp-block-hidden-core-group-in-narrow{display:none !important;}}', $css );
		$this->assertMatchesRegularExpression( '/@container wp-space \(width <= 480px\)\{\.wp-states-\w+\{color:#fff !important;/', $css );
		$this->assertStringContainsString( '@container wp-space (width <= 480px){:root :where(.wp-block-quote){color: red;}}', $global );
		$this->assertStringContainsString( ':where(:has(> :is(.wp-block-quote))){container: wp-space / inline-size;}', $global );
	}
}
