<?php
/**
 * Tests the transform settings and styles in WP_Theme_JSON.
 *
 * @package WordPress
 * @subpackage Theme
 * @since 7.3.0
 *
 * @group themes
 *
 * @covers WP_Theme_JSON
 */
class Tests_Theme_wpThemeJsonTransform extends WP_UnitTestCase {
	const FIT_CONTENT_EXCLUSIONS = ':not(.alignwide):not(.alignfull):not(.is-layout-flex > *):not(.is-layout-grid > *):not(.has-fit-text):where(.is-layout-flow > *, .wp-site-blocks > *, .wp-block-media-text__content > *)';

	/**
	 * Tests that the editor gets the settings that show its transform controls.
	 */
	public function test_appearance_tools_turn_on_the_transform_settings() {
		$theme_json = new WP_Theme_JSON(
			array(
				'version'  => WP_Theme_JSON::LATEST_SCHEMA,
				'settings' => array( 'appearanceTools' => true ),
			)
		);

		$this->assertSame(
			array(
				'rotate'    => true,
				'translate' => true,
				'scale'     => true,
			),
			$theme_json->get_settings()['transform']
		);
	}

	/**
	 * Tests that a block style variation from its own file keeps its transform,
	 * although its styles are at the top level.
	 */
	public function test_sanitize_keeps_transform_styles_of_a_variation_file() {
		$styles     = array( 'transform' => array( 'rotate' => '15deg' ) );
		$theme_json = new WP_Theme_JSON(
			array(
				'version'    => WP_Theme_JSON::LATEST_SCHEMA,
				'title'      => 'Tilted',
				'blockTypes' => array( 'core/group' ),
				'styles'     => $styles,
			)
		);

		$this->assertSame( $styles, $theme_json->get_raw_data()['styles'] );
	}

	/**
	 * Tests that block transforms output the individual `rotate` property, under
	 * feature selectors, for block styles, block states and block style variations.
	 */
	public function test_get_stylesheet_outputs_rotate_for_block_styles_states_and_variations() {
		register_block_style(
			'core/group',
			array(
				'name'  => 'tilted',
				'label' => 'Tilted',
			)
		);
		$theme_json = new WP_Theme_JSON(
			array(
				'version' => WP_Theme_JSON::LATEST_SCHEMA,
				'styles'  => array(
					'blocks' => array(
						'core/group'  => array(
							'transform'  => array( 'rotate' => '0.25turn' ),
							'@mobile'    => array(
								'transform' => array( 'rotate' => '0' ),
							),
							'variations' => array(
								'tilted' => array(
									'transform' => array( 'rotate' => '-5deg' ),
								),
							),
						),
						'core/button' => array(
							':hover'  => array(
								'transform' => array( 'rotate' => '3deg' ),
							),
							'@mobile' => array(
								':hover' => array(
									'transform' => array( 'rotate' => '6deg' ),
								),
							),
						),
					),
				),
			),
			'default'
		);

		$css = $theme_json->get_stylesheet(
			array( 'styles' ),
			null,
			array(
				'skip_root_layout_styles'        => true,
				'include_block_style_variations' => true,
			)
		);
		unregister_block_style( 'core/group', 'tilted' );

		$this->assertStringContainsString( ':root :where(.wp-block-group){rotate: 0.25turn;}', $css );
		$this->assertStringContainsString( '@media (width <= 480px){:root :where(.wp-block-group){rotate: 0;}', $css );
		$this->assertStringContainsString( ':root :where(.wp-block-group.is-style-tilted){rotate: -5deg;}', $css );
		$this->assertStringContainsString( ':root :where(.wp-block-button .wp-block-button__link:hover){rotate: 3deg;}', $css );
		$this->assertStringContainsString( '@media (width <= 480px){:root :where(.wp-block-button .wp-block-button__link:hover){rotate: 6deg;}}', $css );
		$this->assertStringNotContainsString( 'transform', $css );
	}

	public function test_get_stylesheet_keeps_the_width_of_a_rotated_video() {
		register_block_style(
			'core/video',
			array(
				'name'  => 'tilted',
				'label' => 'Tilted',
			)
		);
		$theme_json = new WP_Theme_JSON(
			array(
				'version' => WP_Theme_JSON::LATEST_SCHEMA,
				'styles'  => array(
					'blocks' => array(
						'core/video' => array(
							'transform'  => array( 'rotate' => '4deg' ),
							'@mobile'    => array(
								'transform' => array( 'rotate' => '2deg' ),
							),
							'variations' => array(
								'tilted' => array(
									'transform' => array( 'rotate' => '-4deg' ),
								),
							),
						),
					),
				),
			),
			'default'
		);

		$css = $theme_json->get_stylesheet(
			array( 'styles' ),
			null,
			array(
				'skip_root_layout_styles'        => true,
				'include_block_style_variations' => true,
			)
		);
		unregister_block_style( 'core/video', 'tilted' );

		$this->assertStringContainsString( ':root :where(.wp-block-video){rotate: 4deg;}', $css );
		$this->assertStringContainsString( ':root :where(.wp-block-video.is-style-tilted){rotate: -4deg;}', $css );
		$this->assertStringContainsString( '@media (width <= 480px){:root :where(.wp-block-video){rotate: 2deg;}}', $css );
		$this->assertStringNotContainsString( 'fit-content', $css );
	}

	public function test_get_stylesheet_fits_rotated_blocks_to_their_content() {
		register_block_style(
			array( 'core/group', 'core/heading', 'core/paragraph' ),
			array(
				'name'  => 'tilted',
				'label' => 'Tilted',
			)
		);
		$theme_json = new WP_Theme_JSON(
			array(
				'version' => WP_Theme_JSON::LATEST_SCHEMA,
				'styles'  => array(
					'blocks' => array(
						'core/heading'   => array(
							'transform'  => array( 'rotate' => '15deg' ),
							'@mobile'    => array(
								'transform' => array( 'rotate' => '5deg' ),
							),
							'variations' => array(
								'tilted' => array(
									'transform' => array( 'rotate' => '-5deg' ),
								),
							),
						),
						'core/group'     => array(
							'transform'  => array( 'rotate' => '15deg' ),
							'variations' => array(
								'tilted' => array(
									'transform' => array( 'rotate' => '-5deg' ),
								),
							),
						),
						'core/paragraph' => array(
							'variations' => array(
								'tilted' => array(
									'transform' => array( 'rotate' => '-5deg' ),
								),
							),
						),
					),
				),
			),
			'default'
		);

		$css = $theme_json->get_stylesheet(
			array( 'styles' ),
			null,
			array(
				'skip_root_layout_styles'        => true,
				'include_block_style_variations' => true,
			)
		);
		unregister_block_style( 'core/group', 'tilted' );
		unregister_block_style( 'core/heading', 'tilted' );
		unregister_block_style( 'core/paragraph', 'tilted' );

		$this->assertStringContainsString( ':root :where(.wp-block-heading){rotate: 15deg;}' . $this->get_fit_content_ruleset( '.wp-block-heading' ), $css );
		$this->assertStringContainsString( '@media (width <= 480px){:root :where(.wp-block-heading){rotate: 5deg;}' . $this->get_fit_content_ruleset( '.wp-block-heading' ) . '}', $css );
		$this->assertStringContainsString( ':root :where(.wp-block-heading.is-style-tilted){rotate: -5deg;}' . $this->get_fit_content_ruleset( '.wp-block-heading.is-style-tilted' ), $css );
		$this->assertStringContainsString( ':root :where(.wp-block-group){rotate: 15deg;}', $css );
		$this->assertStringContainsString( ':root :where(p.is-style-tilted){rotate: -5deg;}', $css );
		$this->assertStringNotContainsString( '.wp-block-group:not', $css );
		$this->assertStringNotContainsString( '.wp-block-group.is-style-tilted:not', $css );
		$this->assertStringNotContainsString( 'p.is-style-tilted:not', $css );
	}

	/**
	 * Returns the ruleset that fits a rotated block to its content.
	 *
	 * @param string $selector Block or block style variation selector.
	 * @return string The ruleset.
	 */
	private function get_fit_content_ruleset( $selector ) {
		$fit_selector = ':root :where(' . $selector . self::FIT_CONTENT_EXCLUSIONS . ':not([style*="rotate:"]))';

		return $fit_selector . '{width: fit-content;}' .
			$fit_selector . ':where(.has-text-align-center){margin-left: auto !important;margin-right: auto !important;}' .
			$fit_selector . ':where(.has-text-align-right){margin-left: auto !important;}' .
			$fit_selector . ':where(.has-text-align-left){margin-right: auto !important;}';
	}

	public function test_get_stylesheet_moves_a_fitted_block_to_its_text_alignment() {
		$theme_json = new WP_Theme_JSON(
			array(
				'version' => WP_Theme_JSON::LATEST_SCHEMA,
				'styles'  => array(
					'blocks' => array(
						'core/heading' => array(
							'typography' => array( 'textAlign' => 'center' ),
							'@mobile'    => array(
								'transform' => array( 'rotate' => '5deg' ),
							),
						),
					),
				),
			),
			'default'
		);

		$css = $theme_json->get_stylesheet( array( 'styles' ), null, array( 'skip_root_layout_styles' => true ) );

		$text_align_selector = '.wp-block-heading' . self::FIT_CONTENT_EXCLUSIONS . ':not(.has-text-align-left):not(.has-text-align-center):not(.has-text-align-right)';
		$this->assertStringContainsString( ':root :where(.wp-block-heading){text-align: center;}:root :where(' . $text_align_selector . '.has-rotation){margin-left: auto !important;margin-right: auto !important;}', $css );
		$this->assertStringContainsString( '@media (width <= 480px){:root :where(.wp-block-heading){rotate: 5deg;}' . $this->get_fit_content_ruleset( '.wp-block-heading' ) . ':root :where(' . $text_align_selector . ':where(.has-rotation, :not([style*="rotate:"]))){margin-left: auto !important;margin-right: auto !important;}}', $css );
	}

	public function test_get_stylesheet_leaves_a_rotated_block_to_a_width_from_its_block_type() {
		$theme_json = new WP_Theme_JSON(
			array(
				'version' => WP_Theme_JSON::LATEST_SCHEMA,
				'styles'  => array(
					'blocks' => array(
						'core/heading' => array(
							'transform' => array( 'rotate' => '15deg' ),
						),
					),
				),
			),
			'default'
		);

		$css = $theme_json->get_stylesheet(
			array( 'styles' ),
			null,
			array(
				'skip_root_layout_styles' => true,
				'text_clip_base_blocks'   => array(
					'core/heading' => array(
						'dimensions' => array( 'width' => '20rem' ),
					),
				),
			)
		);

		$this->assertStringContainsString( ':root :where(.wp-block-heading){rotate: 15deg;}', $css );
		$this->assertStringNotContainsString( 'fit-content', $css );
	}

	public function test_get_stylesheet_leaves_a_rotated_block_to_its_width() {
		register_block_style(
			'core/heading',
			array(
				'name'  => 'tilted',
				'label' => 'Tilted',
			)
		);
		$theme_json = new WP_Theme_JSON(
			array(
				'version' => WP_Theme_JSON::LATEST_SCHEMA,
				'styles'  => array(
					'blocks' => array(
						'core/heading' => array(
							'dimensions' => array( 'width' => '20rem' ),
							'transform'  => array( 'rotate' => '15deg' ),
							'variations' => array(
								'tilted' => array(
									'transform' => array( 'rotate' => '-5deg' ),
								),
							),
						),
					),
				),
			),
			'default'
		);

		$css = $theme_json->get_stylesheet(
			array( 'styles' ),
			null,
			array(
				'skip_root_layout_styles'        => true,
				'include_block_style_variations' => true,
			)
		);
		unregister_block_style( 'core/heading', 'tilted' );

		$this->assertStringContainsString( ':root :where(.wp-block-heading.is-style-tilted){rotate: -5deg;}', $css );
		$this->assertStringNotContainsString( 'fit-content', $css );
	}

	/**
	 * Tests that a zero rotation does not fit the block to its content.
	 *
	 * @dataProvider data_zero_rotate_values
	 *
	 * @param string $rotate Rotation value.
	 */
	public function test_get_stylesheet_does_not_fit_a_zero_rotation( $rotate ) {
		$theme_json = new WP_Theme_JSON(
			array(
				'version' => WP_Theme_JSON::LATEST_SCHEMA,
				'styles'  => array(
					'blocks' => array(
						'core/heading' => array(
							'transform' => array( 'rotate' => $rotate ),
						),
					),
				),
			),
			'default'
		);

		$css = $theme_json->get_stylesheet( array( 'styles' ), null, array( 'skip_root_layout_styles' => true ) );

		$this->assertStringContainsString( ':root :where(.wp-block-heading){rotate: ' . $rotate . ';}', $css );
		$this->assertStringNotContainsString( 'fit-content', $css );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_zero_rotate_values() {
		return array(
			'unitless zero'       => array( '0' ),
			'zero degrees'        => array( '0deg' ),
			'negative zero'       => array( '-0deg' ),
			'signed zero radians' => array( '+0.0rad' ),
			'zero gradians'       => array( '.0grad' ),
			'zero turns'          => array( '0TURN' ),
		);
	}

	/**
	 * Tests that a rotation that is not a single angle is not output.
	 *
	 * @dataProvider data_invalid_rotate_values
	 *
	 * @param mixed $rotate Rotation value.
	 */
	public function test_get_stylesheet_skips_invalid_rotate_values( $rotate ) {
		$theme_json = new WP_Theme_JSON(
			array(
				'version' => WP_Theme_JSON::LATEST_SCHEMA,
				'styles'  => array(
					'blocks' => array(
						'core/group' => array(
							'transform' => array( 'rotate' => $rotate ),
						),
					),
				),
			),
			'default'
		);

		$this->assertStringNotContainsString( 'rotate', $theme_json->get_stylesheet( array( 'styles' ), null, array( 'skip_root_layout_styles' => true ) ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_invalid_rotate_values() {
		return array(
			'bare number' => array( '45' ),
			'calc()'      => array( 'calc(10deg + 5deg)' ),
			'var()'       => array( 'var(--angle)' ),
			'axis list'   => array( 'x 45deg' ),
			'number type' => array( 45 ),
		);
	}

	/**
	 * Tests that transform styles are kept for blocks and block style variations
	 * only, and that the transform setting is kept at every level.
	 */
	public function test_sanitize_keeps_transform_styles_for_blocks_and_variations_only() {
		register_block_style(
			'core/group',
			array(
				'name'  => 'tilted',
				'label' => 'Tilted',
			)
		);
		$rotate     = array( 'rotate' => '15deg' );
		$theme_json = new WP_Theme_JSON(
			array(
				'version'  => WP_Theme_JSON::LATEST_SCHEMA,
				'settings' => array(
					'transform' => array( 'rotate' => false ),
					'blocks'    => array(
						'core/group' => array(
							'transform' => array( 'rotate' => true ),
						),
					),
				),
				'styles'   => array(
					'transform' => $rotate,
					'elements'  => array(
						'link' => array( 'transform' => $rotate ),
					),
					'blocks'    => array(
						'core/group' => array(
							'transform'  => $rotate,
							'variations' => array(
								'tilted' => array( 'transform' => $rotate ),
							),
						),
					),
				),
			)
		);
		unregister_block_style( 'core/group', 'tilted' );

		$this->assertEqualSetsWithIndex(
			array(
				'version'  => WP_Theme_JSON::LATEST_SCHEMA,
				'settings' => array(
					'transform' => array( 'rotate' => false ),
					'blocks'    => array(
						'core/group' => array(
							'transform' => array( 'rotate' => true ),
						),
					),
				),
				'styles'   => array(
					'blocks' => array(
						'core/group' => array(
							'transform'  => $rotate,
							'variations' => array(
								'tilted' => array( 'transform' => $rotate ),
							),
						),
					),
				),
			),
			$theme_json->get_raw_data()
		);
	}

	/**
	 * Tests that block offsets output a custom property for each axis they set
	 * and the `translate` property, for block styles, states and style
	 * variations, and combine with a rotation.
	 */
	public function test_get_stylesheet_outputs_translate_for_block_styles_states_and_variations() {
		register_block_style(
			'core/group',
			array(
				'name'  => 'raised',
				'label' => 'Raised',
			)
		);
		$theme_json = new WP_Theme_JSON(
			array(
				'version' => WP_Theme_JSON::LATEST_SCHEMA,
				'styles'  => array(
					'blocks' => array(
						'core/group'  => array(
							'transform'  => array(
								'rotate'    => '5deg',
								'translate' => array(
									'x' => '10px',
									'y' => '-50%',
								),
							),
							'@mobile'    => array(
								'transform' => array( 'translate' => array( 'x' => '0' ) ),
							),
							'variations' => array(
								'raised' => array(
									'transform' => array( 'translate' => array( 'y' => '-1rem' ) ),
								),
							),
						),
						'core/button' => array(
							':hover'  => array(
								'transform' => array( 'translate' => array( 'y' => '-4px' ) ),
							),
							'@mobile' => array(
								':hover' => array(
									'transform' => array( 'translate' => array( 'x' => '2px' ) ),
								),
							),
						),
					),
				),
			),
			'default'
		);

		$css = $theme_json->get_stylesheet(
			array( 'styles' ),
			null,
			array(
				'skip_root_layout_styles'        => true,
				'include_block_style_variations' => true,
			)
		);
		unregister_block_style( 'core/group', 'raised' );

		$this->assertStringContainsString( ':root :where(.wp-block-group){rotate: 5deg;--wp--style--translate-x: 10px;--wp--style--translate-y: -50%;translate: var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0);}', $css );
		$this->assertStringContainsString( '@media (width <= 480px){:root :where(.wp-block-group){--wp--style--translate-x: 0;translate: var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0);}}', $css );
		$this->assertStringContainsString( ':root :where(.wp-block-group.is-style-raised){--wp--style--translate-y: -1rem;translate: var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0);}', $css );
		$this->assertStringContainsString( ':root :where(.wp-block-button .wp-block-button__link:hover){--wp--style--translate-y: -4px;translate: var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0);}', $css );
		$this->assertStringContainsString( '@media (width <= 480px){:root :where(.wp-block-button .wp-block-button__link:hover){--wp--style--translate-x: 2px;translate: var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0);}}', $css );
		$this->assertStringNotContainsString( 'transform', $css );
	}

	/**
	 * Tests that an offset with an axis that is not a single length or percentage is not output.
	 *
	 * @dataProvider data_invalid_translate_values
	 *
	 * @param mixed $translate Offset value.
	 */
	public function test_get_stylesheet_skips_invalid_translate_values( $translate ) {
		$theme_json = new WP_Theme_JSON(
			array(
				'version' => WP_Theme_JSON::LATEST_SCHEMA,
				'styles'  => array(
					'blocks' => array(
						'core/group' => array(
							'transform' => array( 'translate' => $translate ),
						),
					),
				),
			),
			'default'
		);

		$this->assertStringNotContainsString( 'translate', $theme_json->get_stylesheet( array( 'styles' ), null, array( 'skip_root_layout_styles' => true ) ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_invalid_translate_values() {
		return array(
			'string'      => array( '10px 20px' ),
			'bare number' => array( array( 'x' => '10' ) ),
			'calc()'      => array( array( 'x' => 'calc(1px + 2px)' ) ),
			'var()'       => array( array( 'y' => 'var(--offset)' ) ),
			'list'        => array( array( 'x' => '1px 2px' ) ),
			'angle'       => array( array( 'x' => '5deg' ) ),
			'number type' => array( array( 'x' => 10 ) ),
			'z only'      => array( array( 'z' => '5px' ) ),
		);
	}

	/**
	 * Tests that sanitizing keeps the `x` and `y` offset axes only, and drops an
	 * offset that is not an object.
	 */
	public function test_sanitize_keeps_translate_axes_only() {
		$theme_json = new WP_Theme_JSON(
			array(
				'version'  => WP_Theme_JSON::LATEST_SCHEMA,
				'settings' => array(
					'transform' => array( 'translate' => false ),
				),
				'styles'   => array(
					'elements' => array(
						'link' => array( 'transform' => array( 'translate' => array( 'x' => '1px' ) ) ),
					),
					'blocks'   => array(
						'core/heading' => array(
							'transform' => array(
								'translate' => array(
									'x' => '10px',
									'z' => '5px',
								),
							),
						),
						'core/group'   => array(
							'transform' => array( 'translate' => '10px 20px' ),
						),
					),
				),
			)
		);

		$this->assertEqualSetsWithIndex(
			array(
				'version'  => WP_Theme_JSON::LATEST_SCHEMA,
				'settings' => array(
					'transform' => array( 'translate' => false ),
				),
				'styles'   => array(
					'blocks' => array(
						'core/heading' => array(
							'transform' => array(
								'translate' => array( 'x' => '10px' ),
							),
						),
					),
				),
			),
			$theme_json->get_raw_data()
		);
	}

	/**
	 * Tests that removing insecure properties keeps a valid offset object, and
	 * drops an offset with an invalid axis.
	 *
	 * @dataProvider data_remove_insecure_properties_translate
	 *
	 * @param array      $translate Offset to save.
	 * @param array|null $expected  Offset expected after removing insecure properties.
	 */
	public function test_remove_insecure_properties_keeps_valid_translate( $translate, $expected ) {
		$actual = WP_Theme_JSON::remove_insecure_properties(
			array(
				'version' => WP_Theme_JSON::LATEST_SCHEMA,
				'styles'  => array(
					'blocks' => array(
						'core/heading' => array(
							'transform' => array(
								'rotate'    => '5deg',
								'translate' => $translate,
							),
						),
					),
				),
			)
		);

		$transform = array( 'rotate' => '5deg' );
		if ( null !== $expected ) {
			$transform['translate'] = $expected;
		}
		$this->assertSame( $transform, $actual['styles']['blocks']['core/heading']['transform'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_remove_insecure_properties_translate() {
		return array(
			'one axis'     => array( array( 'x' => '3rem' ), array( 'x' => '3rem' ) ),
			'two axes'     => array(
				array(
					'x' => '10px',
					'y' => '-50%',
				),
				array(
					'x' => '10px',
					'y' => '-50%',
				),
			),
			'calc() axis'  => array( array( 'x' => 'calc(1px + 2px)' ), null ),
			'invalid axis' => array(
				array(
					'x' => '10px',
					'y' => 'url(x)',
				),
				null,
			),
		);
	}

	/**
	 * Tests that removing insecure properties keeps a single uniform scale,
	 * and drops any other scale.
	 *
	 * @dataProvider data_remove_insecure_properties_scale
	 *
	 * @param mixed $scale    Scale to save.
	 * @param bool  $is_kept  Whether the scale is kept.
	 */
	public function test_remove_insecure_properties_keeps_valid_scale( $scale, $is_kept ) {
		$actual = WP_Theme_JSON::remove_insecure_properties(
			array(
				'version' => WP_Theme_JSON::LATEST_SCHEMA,
				'styles'  => array(
					'blocks' => array(
						'core/heading' => array(
							'transform' => array(
								'rotate' => '5deg',
								'scale'  => $scale,
							),
						),
					),
				),
			)
		);

		$transform = array( 'rotate' => '5deg' );
		if ( $is_kept ) {
			$transform['scale'] = $scale;
		}
		$this->assertSame( $transform, $actual['styles']['blocks']['core/heading']['transform'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_remove_insecure_properties_scale() {
		return array(
			'number'     => array( 1.2, true ),
			'zero'       => array( 0, true ),
			'string'     => array( '0.75', true ),
			'percentage' => array( '120%', true ),
			'negative'   => array( -1, false ),
			'two values' => array( '1.2 1.5', false ),
			'calc()'     => array( 'calc(1 + 0.2)', false ),
			'var()'      => array( 'var(--scale)', false ),
		);
	}

	/**
	 * Tests that a block's scale outputs the individual `scale` property in
	 * Global Styles.
	 */
	public function test_get_stylesheet_outputs_block_scale() {
		$theme_json = new WP_Theme_JSON(
			array(
				'version' => WP_Theme_JSON::LATEST_SCHEMA,
				'styles'  => array(
					'blocks' => array(
						'core/heading' => array(
							'transform' => array(
								'rotate' => '5deg',
								'scale'  => 1.2,
							),
						),
						'core/group'   => array(
							'transform' => array( 'scale' => 'calc(1 + 1)' ),
						),
					),
				),
			)
		);

		$stylesheet = $theme_json->get_stylesheet( array( 'styles' ), null, array( 'skip_root_layout_styles' => true ) );

		$this->assertStringContainsString( ':root :where(.wp-block-heading){rotate: 5deg;scale: 1.2;}', $stylesheet );
		$this->assertStringNotContainsString( 'calc(1 + 1)', $stylesheet );
		$this->assertStringNotContainsString( 'transform', $stylesheet );
	}
}
