<?php
/**
 * Tests the transform styles of the style engine.
 *
 * @package WordPress
 * @subpackage StyleEngine
 * @since 7.3.0
 *
 * @group style-engine
 *
 * @covers ::wp_style_engine_get_styles
 */
class Style_Engine_WpStyleEngineTransform_Test extends WP_UnitTestCase {
	/**
	 * @dataProvider data_transform_styles
	 *
	 * @param array $block_styles    The style object.
	 * @param array $options         The options.
	 * @param array $expected_output The expected styles.
	 */
	public function test_transform_styles( $block_styles, $options, $expected_output ) {
		$this->assertSame( $expected_output, wp_style_engine_get_styles( $block_styles, (array) $options ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_transform_styles() {
		return array(
			'inline_valid_transform_rotate_style'        => array(
				'block_styles'    => array(
					'transform' => array(
						'rotate' => '-0.25turn',
					),
				),
				'options'         => null,
				'expected_output' => array(
					'css'          => 'rotate:-0.25turn;',
					'declarations' => array(
						'rotate' => '-0.25turn',
					),
				),
			),

			'inline_invalid_transform_rotate_style'      => array(
				'block_styles'    => array(
					'transform' => array(
						'rotate' => '1 0 0 45deg',
					),
				),
				'options'         => null,
				'expected_output' => array(),
			),

			'inline_numeric_transform_rotate_style'      => array(
				'block_styles'    => array(
					'transform' => array(
						'rotate' => 0,
					),
				),
				'options'         => null,
				'expected_output' => array(),
			),

			'inline_zero_degree_transform_rotate_style'  => array(
				'block_styles'    => array(
					'transform' => array(
						'rotate' => '0deg',
					),
				),
				'options'         => null,
				'expected_output' => array(
					'css'          => 'rotate:0deg;',
					'declarations' => array(
						'rotate' => '0deg',
					),
				),
			),

			'inline_newline_transform_rotate_style'      => array(
				'block_styles'    => array(
					'transform' => array(
						'rotate' => "45deg\n",
					),
				),
				'options'         => null,
				'expected_output' => array(),
			),

			'inline_valid_transform_translate_style'     => array(
				'block_styles'    => array(
					'transform' => array(
						'translate' => array(
							'x' => '-50%',
							'y' => '1.5rem',
						),
					),
				),
				'options'         => null,
				'expected_output' => array(
					'css'          => '--wp--style--translate-x:-50%;--wp--style--translate-y:1.5rem;translate:var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0);',
					'declarations' => array(
						'--wp--style--translate-x' => '-50%',
						'--wp--style--translate-y' => '1.5rem',
						'translate'                => 'var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0)',
					),
				),
			),

			'inline_partial_transform_translate_style'   => array(
				'block_styles'    => array(
					'transform' => array(
						'translate' => array(
							'y' => '10px',
							'z' => '5px',
						),
					),
				),
				'options'         => null,
				'expected_output' => array(
					'css'          => '--wp--style--translate-y:10px;translate:var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0);',
					'declarations' => array(
						'--wp--style--translate-y' => '10px',
						'translate'                => 'var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0)',
					),
				),
			),

			'inline_invalid_transform_translate_style'   => array(
				'block_styles'    => array(
					'transform' => array(
						'translate' => array(
							'x' => '10px',
							'y' => 'calc(1px + 2px)',
						),
					),
				),
				'options'         => null,
				'expected_output' => array(),
			),

			'inline_newline_transform_translate_style'   => array(
				'block_styles'    => array(
					'transform' => array(
						'translate' => array( 'x' => "10px\n" ),
					),
				),
				'options'         => null,
				'expected_output' => array(),
			),

			'inline_valid_transform_scale_number_style'  => array(
				'block_styles'    => array(
					'transform' => array( 'scale' => 1.2 ),
				),
				'options'         => null,
				'expected_output' => array(
					'css'          => 'scale:1.2;',
					'declarations' => array(
						'scale' => '1.2',
					),
				),
			),

			'inline_zero_transform_scale_number_style'   => array(
				'block_styles'    => array(
					'transform' => array( 'scale' => 0 ),
				),
				'options'         => null,
				'expected_output' => array(
					'css'          => 'scale:0;',
					'declarations' => array(
						'scale' => '0',
					),
				),
			),

			'inline_valid_transform_scale_percent_style' => array(
				'block_styles'    => array(
					'transform' => array( 'scale' => '120%' ),
				),
				'options'         => null,
				'expected_output' => array(
					'css'          => 'scale:120%;',
					'declarations' => array(
						'scale' => '120%',
					),
				),
			),

			'inline_negative_transform_scale_style'      => array(
				'block_styles'    => array(
					'transform' => array( 'scale' => -1 ),
				),
				'options'         => null,
				'expected_output' => array(),
			),

			'inline_list_transform_scale_style'          => array(
				'block_styles'    => array(
					'transform' => array( 'scale' => '1.2 1.5' ),
				),
				'options'         => null,
				'expected_output' => array(),
			),

			'inline_function_transform_scale_style'      => array(
				'block_styles'    => array(
					'transform' => array( 'scale' => 'var(--scale)' ),
				),
				'options'         => null,
				'expected_output' => array(),
			),

			'inline_newline_transform_scale_style'       => array(
				'block_styles'    => array(
					'transform' => array( 'scale' => "1.2\n" ),
				),
				'options'         => null,
				'expected_output' => array(),
			),
		);
	}
}
