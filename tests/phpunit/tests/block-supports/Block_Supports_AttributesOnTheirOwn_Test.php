<?php
/**
 * The functions for typography, borders and colors return early for a block without any of their attributes.
 *
 * @package WordPress
 *
 * @group block-supports
 *
 * @covers ::wp_apply_typography_support
 * @covers ::wp_apply_border_support
 * @covers ::wp_apply_colors_support
 */
class Block_Supports_AttributesOnTheirOwn_Test extends WP_UnitTestCase {

	/**
	 * An attribute that is missing in the condition for the early return would be lost.
	 *
	 * @dataProvider data_attributes
	 *
	 * @param callable $apply      The function.
	 * @param array    $attributes One attribute.
	 * @param array    $expected   What the block gets.
	 */
	public function test_each_attribute_works_on_its_own( $apply, $attributes, $expected ) {
		$block_type = new WP_Block_Type(
			'acme/everything',
			array(
				'supports' => array(
					'typography'           => array(
						'fontSize'                 => true,
						'lineHeight'               => true,
						'textShadow'               => true,
						'__experimentalFontFamily' => true,
					),
					'__experimentalBorder' => true,
					'color'                => array( 'gradients' => true ),
				),
			)
		);

		$this->assertSame( $expected, $apply( $block_type, $attributes ) );
		$this->assertSame( array(), $apply( $block_type, array( 'className' => 'other' ) ) );
	}

	public static function data_attributes() {
		$typography = 'wp_apply_typography_support';
		$border     = 'wp_apply_border_support';
		$colors     = 'wp_apply_colors_support';
		return array(
			'fontSize'         => array( $typography, array( 'fontSize' => 'large' ), array( 'class' => 'has-large-font-size' ) ),
			'fontFamily'       => array( $typography, array( 'fontFamily' => 'serif' ), array( 'class' => 'has-serif-font-family' ) ),
			'textShadow'       => array( $typography, array( 'textShadow' => 'soft' ), array( 'class' => 'has-soft-text-shadow' ) ),
			'style.typography' => array( $typography, array( 'style' => array( 'typography' => array( 'lineHeight' => '2' ) ) ), array( 'style' => 'line-height:2;' ) ),
			'borderColor'      => array( $border, array( 'borderColor' => 'red' ), array( 'class' => 'has-border-color has-red-border-color' ) ),
			'style.border'     => array( $border, array( 'style' => array( 'border' => array( 'radius' => 4 ) ) ), array( 'style' => 'border-radius:4px;' ) ),
			'textColor'        => array( $colors, array( 'textColor' => 'red' ), array( 'class' => 'has-text-color has-red-color' ) ),
			'backgroundColor'  => array( $colors, array( 'backgroundColor' => 'red' ), array( 'class' => 'has-background has-red-background-color' ) ),
			'gradient'         => array( $colors, array( 'gradient' => 'dusk' ), array( 'class' => 'has-background has-dusk-gradient-background' ) ),
			'style.color'      => array(
				$colors,
				array( 'style' => array( 'color' => array( 'text' => '#123456' ) ) ),
				array(
					'class' => 'has-text-color',
					'style' => 'color:#123456;',
				),
			),
		);
	}
}
