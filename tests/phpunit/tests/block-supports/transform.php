<?php
/**
 * Tests the transform block support.
 *
 * @package WordPress
 * @subpackage Block Supports
 * @since 7.3.0
 *
 * @group block-supports
 *
 * @covers ::wp_apply_transform_support
 * @covers ::wp_get_transform_classes_and_styles
 * @covers ::_wp_is_zero_rotation
 */
class Tests_Block_Supports_Transform extends WP_UnitTestCase {
	/**
	 * @var string|null
	 */
	private $test_block_name;

	public function set_up() {
		parent::set_up();
		$this->test_block_name = null;
		WP_Style_Engine_CSS_Rules_Store::remove_all_stores();
	}

	public function tear_down() {
		if ( $this->test_block_name ) {
			unregister_block_type( $this->test_block_name );
		}
		$this->test_block_name = null;
		WP_Style_Engine_CSS_Rules_Store::remove_all_stores();
		parent::tear_down();
	}

	/**
	 * Registers a block for testing transform support.
	 *
	 * @param array $supports Transform block support configuration.
	 * @return WP_Block_Type The registered block type.
	 */
	private function register_transform_block( $supports ) {
		$this->test_block_name = 'test/transform-block';
		return register_block_type(
			$this->test_block_name,
			array(
				'api_version' => 3,
				'attributes'  => array(
					'style' => array(
						'type' => 'object',
					),
				),
				'supports'    => array( 'transform' => $supports ),
			)
		);
	}

	public function test_rotation_is_returned_as_a_wrapper_class_and_inline_style() {
		$block_type = $this->register_transform_block(
			array(
				'rotate'     => true,
				'fitContent' => true,
			)
		);

		$this->assertSame(
			array(
				'style' => 'rotate:15deg;',
				'class' => 'has-rotation',
			),
			wp_apply_transform_support(
				$block_type,
				array( 'style' => array( 'transform' => array( 'rotate' => '15deg' ) ) )
			)
		);
	}

	/**
	 * @dataProvider data_no_wrapper_styles
	 *
	 * @param array $supports Transform block support configuration.
	 * @param mixed $rotate   Rotation value.
	 */
	public function test_no_wrapper_styles( $supports, $rotate ) {
		$block_type = $this->register_transform_block( $supports );

		$this->assertSame(
			array(),
			wp_apply_transform_support(
				$block_type,
				array( 'style' => array( 'transform' => array( 'rotate' => $rotate ) ) )
			)
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_no_wrapper_styles() {
		return array(
			'no rotate support'                  => array( array( 'scale' => true ), '15deg' ),
			'skip serialization'                 => array(
				array(
					'rotate'                          => true,
					'__experimentalSkipSerialization' => true,
				),
				'15deg',
			),
			'skip serialization of the rotation' => array(
				array(
					'rotate'                          => true,
					'__experimentalSkipSerialization' => array( 'rotate' ),
				),
				'15deg',
			),
			'no rotation'                        => array( array( 'rotate' => true ), null ),
			'invalid rotation'                   => array( array( 'rotate' => true ), 'calc(10deg + 5deg)' ),
		);
	}

	/**
	 * @dataProvider data_translate_styles
	 *
	 * @param array $transform Transform styles.
	 * @param array $expected  Expected inline CSS and class.
	 */
	public function test_translation_is_returned_as_a_wrapper_inline_style( $transform, $expected ) {
		$block_type = $this->register_transform_block(
			array(
				'rotate'     => true,
				'translate'  => true,
				'fitContent' => true,
			)
		);

		$this->assertSame(
			$expected,
			wp_apply_transform_support( $block_type, array( 'style' => array( 'transform' => $transform ) ) )
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_translate_styles() {
		return array(
			'both axes'       => array(
				array(
					'translate' => array(
						'x' => '10px',
						'y' => '-50%',
					),
				),
				array( 'style' => '--wp--style--translate-x:10px;--wp--style--translate-y:-50%;translate:var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0);' ),
			),
			'one axis'        => array( array( 'translate' => array( 'y' => '2rem' ) ), array( 'style' => '--wp--style--translate-y:2rem;translate:var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0);' ) ),
			'unknown z axis'  => array(
				array(
					'translate' => array(
						'x' => '1px',
						'z' => '5px',
					),
				),
				array( 'style' => '--wp--style--translate-x:1px;translate:var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0);' ),
			),
			'with a rotation' => array(
				array(
					'rotate'    => '15deg',
					'translate' => array( 'x' => '1em' ),
				),
				array(
					'style' => 'rotate:15deg;--wp--style--translate-x:1em;translate:var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0);',
					'class' => 'has-rotation',
				),
			),
		);
	}

	public function test_translation_skip_serialization_keeps_the_rotation() {
		$block_type = $this->register_transform_block(
			array(
				'rotate'                          => true,
				'translate'                       => true,
				'fitContent'                      => true,
				'__experimentalSkipSerialization' => array( 'translate' ),
			)
		);

		$this->assertSame(
			array(
				'style' => 'rotate:15deg;',
				'class' => 'has-rotation',
			),
			wp_apply_transform_support(
				$block_type,
				array(
					'style' => array(
						'transform' => array(
							'rotate'    => '15deg',
							'translate' => array( 'x' => '1em' ),
						),
					),
				)
			)
		);
	}

	/**
	 * @dataProvider data_rotation_without_fit_class
	 *
	 * @param array  $supports Transform block support configuration.
	 * @param string $rotate   Rotation value.
	 */
	public function test_rotation_without_fit_class( $supports, $rotate ) {
		$block_type = $this->register_transform_block( $supports );

		$this->assertSame(
			array( 'style' => "rotate:{$rotate};" ),
			wp_apply_transform_support(
				$block_type,
				array( 'style' => array( 'transform' => array( 'rotate' => $rotate ) ) )
			)
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_rotation_without_fit_class() {
		$fit_content = array(
			'rotate'     => true,
			'fitContent' => true,
		);

		return array(
			'fitContent left out' => array( array( 'rotate' => true ), '15deg' ),
			'fitContent off'      => array(
				array(
					'rotate'     => true,
					'fitContent' => false,
				),
				'15deg',
			),
			'unitless zero'       => array( $fit_content, '0' ),
			'zero degrees'        => array( $fit_content, '0deg' ),
			'negative zero'       => array( $fit_content, '-0deg' ),
			'signed zero radians' => array( $fit_content, '+0.0rad' ),
			'zero gradians'       => array( $fit_content, '.0grad' ),
			'zero turns'          => array( $fit_content, '0TURN' ),
		);
	}

	public function test_classes_and_styles_ignore_block_support() {
		$this->assertSame(
			array(
				'style' => 'rotate:-0.25turn;',
				'class' => 'has-rotation',
			),
			wp_get_transform_classes_and_styles(
				array( 'style' => array( 'transform' => array( 'rotate' => '-0.25turn' ) ) )
			)
		);
	}

	/**
	 * @dataProvider data_no_classes_and_styles
	 *
	 * @param mixed $block_attributes Block attributes.
	 */
	public function test_no_classes_and_styles( $block_attributes ) {
		$this->assertSame( array(), wp_get_transform_classes_and_styles( $block_attributes ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_no_classes_and_styles() {
		return array(
			'non-array attributes' => array( null ),
			'no style'             => array( array() ),
			'non-array transform'  => array( array( 'style' => array( 'transform' => '15deg' ) ) ),
			'invalid rotation'     => array( array( 'style' => array( 'transform' => array( 'rotate' => '15' ) ) ) ),
		);
	}

	public function test_classes_and_styles_add_no_class_for_a_zero_rotation() {
		$this->assertSame(
			array( 'style' => 'rotate:-0turn;' ),
			wp_get_transform_classes_and_styles(
				array( 'style' => array( 'transform' => array( 'rotate' => '-0turn' ) ) )
			)
		);
	}

	/**
	 * @dataProvider data_zero_rotation_checks
	 *
	 * @param mixed $rotate   Rotation value.
	 * @param bool  $expected Whether the rotation is a zero angle.
	 */
	public function test_is_zero_rotation( $rotate, $expected ) {
		$this->assertSame( $expected, _wp_is_zero_rotation( $rotate ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_zero_rotation_checks() {
		return array(
			'unitless zero'       => array( '0', true ),
			'repeated zero'       => array( '00', true ),
			'zero degrees'        => array( '0deg', true ),
			'negative zero'       => array( '-0deg', true ),
			'signed zero radians' => array( '+0.0rad', true ),
			'zero gradians'       => array( '.0grad', true ),
			'uppercase unit'      => array( '0TURN', true ),
			'rotation'            => array( '15deg', false ),
			'small rotation'      => array( '0.5deg', false ),
			'negative turn'       => array( '-0.25turn', false ),
			'unitless number'     => array( '10', false ),
			'length unit'         => array( '0px', false ),
			'inner space'         => array( '0 deg', false ),
			'trailing newline'    => array( "0deg\n", false ),
			'calc'                => array( 'calc(0deg)', false ),
			'empty string'        => array( '', false ),
			'integer zero'        => array( 0, false ),
			'null'                => array( null, false ),
		);
	}

	/**
	 * @dataProvider data_scale_styles
	 *
	 * @param array  $transform    Transform styles.
	 * @param string $expected_css Expected inline CSS.
	 */
	public function test_scale_is_returned_as_a_wrapper_inline_style( $transform, $expected_css ) {
		$block_type = $this->register_transform_block(
			array(
				'rotate'    => true,
				'translate' => true,
				'scale'     => true,
			)
		);

		$this->assertSame(
			array( 'style' => $expected_css ),
			wp_apply_transform_support( $block_type, array( 'style' => array( 'transform' => $transform ) ) )
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_scale_styles() {
		return array(
			'number'                     => array( array( 'scale' => 1.2 ), 'scale:1.2;' ),
			'zero'                       => array( array( 'scale' => 0 ), 'scale:0;' ),
			'percentage'                 => array( array( 'scale' => '120%' ), 'scale:120%;' ),
			'with a rotation and offset' => array(
				array(
					'rotate'    => '15deg',
					'translate' => array( 'x' => '1em' ),
					'scale'     => '0.5',
				),
				'rotate:15deg;--wp--style--translate-x:1em;translate:var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0);scale:0.5;',
			),
		);
	}

	/**
	 * @dataProvider data_no_scale_styles
	 *
	 * @param array $supports Transform block support configuration.
	 * @param mixed $scale    Scale value.
	 */
	public function test_no_scale_styles( $supports, $scale ) {
		$block_type = $this->register_transform_block( $supports );

		$this->assertSame(
			array(),
			wp_apply_transform_support( $block_type, array( 'style' => array( 'transform' => array( 'scale' => $scale ) ) ) )
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_no_scale_styles() {
		return array(
			'no scale support'   => array( array( 'rotate' => true ), 1.2 ),
			'skip serialization' => array(
				array(
					'scale'                           => true,
					'__experimentalSkipSerialization' => array( 'scale' ),
				),
				1.2,
			),
			'negative'           => array( array( 'scale' => true ), -1 ),
			'two values'         => array( array( 'scale' => true ), '1.2 1.5' ),
			'var()'              => array( array( 'scale' => true ), 'var(--scale)' ),
			'object'             => array( array( 'scale' => true ), array( 'x' => 1.2 ) ),
		);
	}

	/**
	 * Tests that a dynamic block gets the styles through its wrapper attributes.
	 */
	public function test_wrapper_attributes_include_the_transform() {
		$block_type                  = $this->register_transform_block(
			array(
				'rotate'     => true,
				'scale'      => true,
				'fitContent' => true,
			)
		);
		$block_type->render_callback = static function () {
			return '<div ' . get_block_wrapper_attributes() . '></div>';
		};

		$this->assertSame(
			'<div style="rotate:15deg;scale:1.2" class="wp-block-test-transform-block has-rotation"></div>',
			do_blocks( '<!-- wp:test/transform-block {"style":{"transform":{"rotate":"15deg","scale":1.2}}} /-->' )
		);
	}

	/**
	 * Tests that element styles have no transforms, as they are for blocks only.
	 *
	 * @covers ::wp_render_elements_support_styles
	 * @covers ::wp_remove_element_transform_styles
	 */
	public function test_element_transforms_are_not_output() {
		$transform = array(
			'rotate'    => '10deg',
			'translate' => array( 'x' => '10px' ),
			'scale'     => 2,
		);

		wp_render_elements_support_styles(
			array(
				'blockName' => 'core/group',
				'attrs'     => array(
					'style' => array(
						'elements' => array(
							'button'  => array( 'transform' => $transform ),
							'link'    => array(
								'color'     => array( 'text' => '#00ff00' ),
								'transform' => $transform,
								':hover'    => array( 'transform' => $transform ),
							),
							'heading' => array( 'transform' => $transform ),
							'h2'      => array( 'transform' => $transform ),
						),
					),
				),
			)
		);

		$this->assertMatchesRegularExpression(
			'/^\.wp-elements-\w+ a:where\(:not\(\.wp-element-button\)\)\{color:#00ff00;\}$/',
			wp_style_engine_get_stylesheet_from_context( 'block-supports', array( 'prettify' => false ) )
		);
	}

	/**
	 * Tests that a responsive element transform is not output, as transforms
	 * are for blocks only.
	 *
	 * @covers ::wp_render_block_states_support
	 */
	public function test_responsive_element_transform_is_not_output() {
		$block_content = '<div class="wp-block-group"><p><a href="#">Link</a></p></div>';
		$block         = array(
			'blockName' => 'core/group',
			'attrs'     => array(
				'style' => array(
					'@mobile' => array(
						'elements' => array(
							'link' => array(
								'color'     => array(
									'text' => '#00ff00',
								),
								'transform' => array(
									'rotate' => '10deg',
								),
								':hover'    => array(
									'transform' => array(
										'rotate'    => '20deg',
										'translate' => array( 'x' => '10px' ),
										'scale'     => 2,
									),
								),
							),
						),
					),
				),
			),
		);

		wp_render_block_states_support( $block_content, $block );
		$actual_stylesheet = wp_style_engine_get_stylesheet_from_context( 'block-supports', array( 'prettify' => false ) );

		$this->assertStringContainsString( 'color:#00ff00 !important;', $actual_stylesheet );
		$this->assertStringNotContainsString( 'rotate', $actual_stylesheet );
		$this->assertStringNotContainsString( 'translate', $actual_stylesheet );
		$this->assertStringNotContainsString( 'scale', $actual_stylesheet );
	}

	/**
	 * Tests that a rotation in a state outputs the individual `rotate` property
	 * under the block's transform feature selector, or its root selector.
	 *
	 * @covers ::wp_render_block_states_support
	 *
	 * @dataProvider data_rotation_states
	 *
	 * @param string $block_name    Block name.
	 * @param string $block_content Rendered block content.
	 * @param array  $style         Block style attribute.
	 * @param string $expected_css  Expected CSS, with `%s` for the state class.
	 */
	public function test_rotation_state_generates_rotate_css( $block_name, $block_content, $style, $expected_css ) {
		$actual = wp_render_block_states_support(
			$block_content,
			array(
				'blockName' => $block_name,
				'attrs'     => array( 'style' => $style ),
			)
		);

		preg_match( '/wp-states-[a-f0-9]{8}/', $actual, $matches );
		$actual_stylesheet = wp_style_engine_get_stylesheet_from_context( 'block-supports', array( 'prettify' => false ) );

		$this->assertSame( sprintf( $expected_css, $matches[0] ?? '' ), $actual_stylesheet );
		$this->assertStringNotContainsString( 'transform', $actual_stylesheet );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_rotation_states() {
		$button = '<div class="wp-block-button"><a class="wp-block-button__link">Click</a></div>';

		return array(
			'hover'          => array(
				'core/button',
				$button,
				array( ':hover' => array( 'transform' => array( 'rotate' => '10deg' ) ) ),
				'.%s .wp-block-button__link:hover{rotate:10deg !important;}',
			),
			'hover viewport' => array(
				'core/button',
				$button,
				array( '@mobile' => array( ':hover' => array( 'transform' => array( 'rotate' => '-10deg' ) ) ) ),
				'@media (width <= 480px){.%s .wp-block-button__link:hover{rotate:-10deg !important;}}',
			),
			'viewport'       => array(
				'core/group',
				'<div class="wp-block-group"><p>Text</p></div>',
				array( '@mobile' => array( 'transform' => array( 'rotate' => '0' ) ) ),
				'@media (width <= 480px){.%s{rotate:0 !important;}}',
			),
		);
	}

	/**
	 * Tests that an offset in a state outputs a custom property for each axis it
	 * sets and the `translate` property, combined with a rotation, under the
	 * block's transform feature selector or its root selector.
	 *
	 * @covers ::wp_render_block_states_support
	 *
	 * @dataProvider data_translation_states
	 *
	 * @param string $block_name    Block name.
	 * @param string $block_content Rendered block content.
	 * @param array  $style         Block style attribute.
	 * @param string $expected_css  Expected CSS, with `%s` for the state class.
	 */
	public function test_translation_state_generates_translate_css( $block_name, $block_content, $style, $expected_css ) {
		$actual = wp_render_block_states_support(
			$block_content,
			array(
				'blockName' => $block_name,
				'attrs'     => array( 'style' => $style ),
			)
		);

		preg_match( '/wp-states-[a-f0-9]{8}/', $actual, $matches );
		$actual_stylesheet = wp_style_engine_get_stylesheet_from_context( 'block-supports', array( 'prettify' => false ) );

		$this->assertSame( sprintf( $expected_css, $matches[0] ?? '' ), $actual_stylesheet );
		$this->assertStringNotContainsString( 'transform', $actual_stylesheet );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_translation_states() {
		$button = '<div class="wp-block-button"><a class="wp-block-button__link">Click</a></div>';

		return array(
			'hover'          => array(
				'core/button',
				$button,
				array( ':hover' => array( 'transform' => array( 'translate' => array( 'y' => '-4px' ) ) ) ),
				'.%s .wp-block-button__link:hover{--wp--style--translate-y:-4px !important;translate:var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0) !important;}',
			),
			'hover viewport' => array(
				'core/button',
				$button,
				array(
					'@mobile' => array(
						':hover' => array(
							'transform' => array(
								'rotate'    => '2deg',
								'translate' => array( 'x' => '1rem' ),
							),
						),
					),
				),
				'@media (width <= 480px){.%s .wp-block-button__link:hover{rotate:2deg !important;--wp--style--translate-x:1rem !important;translate:var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0) !important;}}',
			),
			'viewport'       => array(
				'core/group',
				'<div class="wp-block-group"><p>Text</p></div>',
				array(
					'@mobile' => array(
						'transform' => array(
							'translate' => array(
								'x' => '0',
								'y' => '10%',
							),
						),
					),
				),
				'@media (width <= 480px){.%s{--wp--style--translate-x:0 !important;--wp--style--translate-y:10%% !important;translate:var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0) !important;}}',
			),
		);
	}

	/**
	 * Tests that a viewport offset sets only its own axis, so the other axis
	 * still comes from the block's default offset or Global Styles.
	 *
	 * @covers ::wp_render_block_states_support
	 *
	 * @dataProvider data_translation_state_sets_only_its_axis
	 *
	 * @param array  $style        Block style attribute.
	 * @param string $expected_css Expected CSS, with `%s` for the state class.
	 */
	public function test_translation_state_sets_only_its_axis( $style, $expected_css ) {
		$filter = static function ( $theme_json ) {
			return $theme_json->update_with(
				array(
					'version' => WP_Theme_JSON::LATEST_SCHEMA,
					'styles'  => array(
						'blocks' => array(
							'core/group' => array(
								'transform' => array( 'translate' => array( 'x' => '3rem' ) ),
							),
						),
					),
				)
			);
		};
		add_filter( 'wp_theme_json_data_theme', $filter );
		WP_Theme_JSON_Resolver::clean_cached_data();

		try {
			$actual = wp_render_block_states_support(
				'<div class="wp-block-group"><p>Text</p></div>',
				array(
					'blockName' => 'core/group',
					'attrs'     => array( 'style' => $style ),
				)
			);
		} finally {
			remove_filter( 'wp_theme_json_data_theme', $filter );
			WP_Theme_JSON_Resolver::clean_cached_data();
		}

		preg_match( '/wp-states-[a-f0-9]{8}/', $actual, $matches );
		$this->assertSame(
			sprintf( $expected_css, $matches[0] ?? '' ),
			wp_style_engine_get_stylesheet_from_context( 'block-supports', array( 'prettify' => false ) )
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_translation_state_sets_only_its_axis() {
		return array(
			'over the block default' => array(
				array(
					'transform' => array( 'translate' => array( 'x' => '1px' ) ),
					'@mobile'   => array( 'transform' => array( 'translate' => array( 'y' => '1rem' ) ) ),
				),
				'@media (width <= 480px){.%s{--wp--style--translate-y:1rem !important;translate:var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0) !important;}}',
			),
			'over Global Styles'     => array(
				array( '@mobile' => array( 'transform' => array( 'translate' => array( 'y' => '1rem' ) ) ) ),
				'@media (width <= 480px){.%s{--wp--style--translate-y:1rem !important;translate:var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0) !important;}}',
			),
		);
	}

	/**
	 * Tests that a scale in a state outputs the individual `scale` property,
	 * never for an element.
	 *
	 * @covers ::wp_render_block_states_support
	 *
	 * @dataProvider data_scale_states
	 *
	 * @param string $block_name    Block name.
	 * @param string $block_content Rendered block content.
	 * @param array  $style         Block style attribute.
	 * @param string $expected_css  Expected CSS, with `%s` for the state class.
	 */
	public function test_scale_state_generates_scale_css( $block_name, $block_content, $style, $expected_css ) {
		$actual = wp_render_block_states_support(
			$block_content,
			array(
				'blockName' => $block_name,
				'attrs'     => array( 'style' => $style ),
			)
		);

		preg_match( '/wp-states-[a-f0-9]{8}/', $actual, $matches );
		$actual_stylesheet = wp_style_engine_get_stylesheet_from_context( 'block-supports', array( 'prettify' => false ) );

		$this->assertSame( sprintf( $expected_css, $matches[0] ?? '' ), $actual_stylesheet );
		$this->assertStringNotContainsString( 'transform', $actual_stylesheet );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_scale_states() {
		$group = '<div class="wp-block-group"><p><a href="#">Link</a></p></div>';

		return array(
			'viewport'                     => array(
				'core/group',
				$group,
				array(
					'@mobile' => array(
						'transform' => array(
							'rotate' => '5deg',
							'scale'  => 1.2,
						),
					),
				),
				'@media (width <= 480px){.%s{rotate:5deg !important;scale:1.2 !important;}}',
			),
			'viewport zero'                => array(
				'core/group',
				$group,
				array( '@mobile' => array( 'transform' => array( 'scale' => 0 ) ) ),
				'@media (width <= 480px){.%s{scale:0 !important;}}',
			),
			'viewport invalid'             => array(
				'core/group',
				$group,
				array( '@mobile' => array( 'transform' => array( 'scale' => 'var(--x)' ) ) ),
				'',
			),
			'viewport element'             => array(
				'core/group',
				$group,
				array( '@mobile' => array( 'elements' => array( 'link' => array( 'transform' => array( 'scale' => 2 ) ) ) ) ),
				'',
			),
			'viewport element hover state' => array(
				'core/group',
				$group,
				array( '@mobile' => array( 'elements' => array( 'link' => array( ':hover' => array( 'transform' => array( 'scale' => 2 ) ) ) ) ) ),
				'',
			),
		);
	}
}
