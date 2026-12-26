<?php
/**
 * Tests for where Columns and Media & Text put their parts below each other.
 *
 * @package WordPress
 * @subpackage Block Supports
 *
 * @group block-supports
 *
 * @covers ::_wp_render_stack_at
 * @covers WP_Viewport_Sizes::get_query_up_to
 */
class Tests_Block_Supports_StackAt extends WP_UnitTestCase {
	private $settings = array();

	public function set_up() {
		parent::set_up();
		$this->use_settings( array() );
	}

	public function tear_down() {
		remove_all_filters( 'wp_theme_json_data_theme' );
		wp_clean_theme_json_cache();
		parent::tear_down();
	}

	private function use_settings( $settings ) {
		$this->settings = $settings + array(
			'viewport' => array(
				'mobile' => '480px',
				'tablet' => '1024px',
				'wide'   => array( 'min' => '1600px' ),
				'narrow' => array(
					'max'       => '30rem',
					'container' => true,
				),
			),
		);
		remove_all_filters( 'wp_theme_json_data_theme' );
		add_filter(
			'wp_theme_json_data_theme',
			fn( $data ) => $data->update_with(
				array(
					'version'  => WP_Theme_JSON::LATEST_SCHEMA,
					'settings' => $this->settings,
				)
			)
		);
		wp_clean_theme_json_cache();
		WP_Style_Engine_CSS_Rules_Store::remove_all_stores();
	}

	private function render( $attributes, $block = 'core/columns' ) {
		$html = 'core/columns' === $block
			? '<div class="wp-block-columns"></div>'
			: '<div class="wp-block-media-text is-stacked-on-mobile"><figure class="wp-block-media-text__media"></figure><div class="wp-block-media-text__content"></div></div>';
		return array( do_blocks( get_comment_delimited_block_content( $block, $attributes, $html ) ), wp_style_engine_get_stylesheet_from_context( 'block-supports', array( 'prettify' => false ) ) );
	}

	public function test_nothing_changes_without_a_size() {
		foreach ( array( array(), array( 'stackAt' => '@gone' ), array( 'stackAt' => '@wide' ), array( 'stackAt' => 'tablet' ), array( 'stackAt' => 5 ) ) as $attributes ) {
			list( $html, $css ) = $this->render( $attributes );
			$this->assertStringNotContainsString( 'stacked', $html );
			$this->assertStringNotContainsString( 'stacked', $css );
		}
	}

	public function test_columns_at_a_screen_size_and_all_smaller_ones() {
		list( $html, $css ) = $this->render( array( 'stackAt' => '@tablet' ) );

		$this->assertMatchesRegularExpression( '/class="wp-block-columns[^"]* is-not-stacked-on-mobile is-stacked-at-tablet/', $html );
		$this->assertStringContainsString( '@media (width <= 1024px){.wp-block-columns.wp-block-columns.is-stacked-at-tablet{flex-wrap:wrap !important;}}', $css );
		$this->assertStringContainsString( '@media (width <= 1024px){.wp-block-columns.wp-block-columns.is-stacked-at-tablet > .wp-block-column{flex-basis:100% !important;}}', $css );
	}

	public function test_media_and_text_in_a_space() {
		list( $html, $css ) = $this->render( array( 'stackAt' => '@narrow' ), 'core/media-text' );

		$this->assertStringNotContainsString( 'is-stacked-on-mobile', $html );
		$this->assertMatchesRegularExpression( '/is-stacked-at-narrow[^"]*wp-in-space/', $html );
		$this->assertStringContainsString( '@container wp-space (width <= 30rem){.wp-block-media-text.wp-block-media-text.is-stacked-at-narrow{grid-template-columns:100% !important;}}', $css );
	}

	public function test_the_theme_has_a_default_for_all_and_for_one_type() {
		$this->use_settings(
			array(
				'layout' => array( 'stackAt' => '@tablet' ),
				'blocks' => array( 'core/media-text' => array( 'layout' => array( 'stackAt' => '@mobile' ) ) ),
			)
		);

		$this->assertStringContainsString( 'is-stacked-at-tablet', $this->render( array() )[0] );
		$this->assertStringContainsString( 'is-stacked-at-mobile', $this->render( array(), 'core/media-text' )[0] );
		$this->assertStringContainsString( 'is-stacked-at-mobile', $this->render( array( 'stackAt' => '@mobile' ) )[0] );
		$this->assertStringNotContainsString( 'is-stacked-at', $this->render( array( 'isStackedOnMobile' => false ) )[0] );
	}

	/**
	 * @covers ::_wp_render_column_widths
	 */
	public function test_a_column_has_another_width_at_a_size() {
		$style = array(
			'@mobile' => array( 'layout' => array( 'flexSize' => '50%' ) ),
			'@tablet' => array( 'layout' => array( 'flexSize' => '1px;}body{color:red' ) ),
		);
		$html  = do_blocks( get_comment_delimited_block_content( 'core/column', array( 'style' => $style ), '<div class="wp-block-column" style="flex-basis:70%"></div>' ) );
		$css   = wp_style_engine_get_stylesheet_from_context( 'block-supports', array( 'prettify' => false ) );

		$this->assertMatchesRegularExpression( '/class="wp-block-column[^"]* has-width-\w{8}/', $html );
		$this->assertMatchesRegularExpression( '/@media \(width <= 480px\)\{(\.wp-block-column){4}\.has-width-\w{8}\{flex-basis:42.5% !important;flex-grow:50;max-width:50%;\}\}/', $css );
		$this->assertStringNotContainsString( 'color:red', $css );
	}

	/**
	 * @covers ::wp_render_layout_support_flag
	 */
	public function test_justification_and_content_width_differ_at_a_size() {
		$render = static function ( $layout, $at_size ) {
			do_blocks(
				get_comment_delimited_block_content(
					'core/group',
					array(
						'layout' => $layout,
						'style'  => array( '@mobile' => array( 'layout' => $at_size ) ),
					),
					'<div class="wp-block-group"></div>'
				)
			);
			return wp_style_engine_get_stylesheet_from_context( 'block-supports', array( 'prettify' => false ) );
		};

		$css = $render(
			array(
				'type'           => 'flex',
				'justifyContent' => 'right',
			),
			array( 'justifyContent' => 'left' )
		);
		$this->assertMatchesRegularExpression( '/@media \(width <= 480px\)\{[^}]*justify-content:flex-start;/', $css );

		$css = $render(
			array(
				'type'        => 'constrained',
				'contentSize' => '600px',
			),
			array( 'contentSize' => '300px' )
		);
		$this->assertMatchesRegularExpression( '/@media \(width <= 480px\)\{[^}]*max-width:300px;/', $css );
	}
}
