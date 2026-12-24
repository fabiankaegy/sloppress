<?php
/**
 * Tests the `rotate`, `scale` and `translate` properties in inline styles.
 *
 * @package WordPress
 * @since 7.3.0
 *
 * @group kses
 *
 * @covers ::safecss_filter_attr
 * @covers ::_wp_is_safe_transform_css
 */
class Tests_Kses_SafecssFilterAttrTransform extends WP_UnitTestCase {
	/**
	 * @dataProvider data_rotate_kept_declarations
	 *
	 * @param string $css CSS declaration.
	 */
	public function test_a_single_rotate_angle_is_kept( $css ) {
		$this->assertSame( $css, safecss_filter_attr( $css ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_rotate_kept_declarations() {
		return array(
			'degrees'  => array( 'rotate: -15deg' ),
			'turns'    => array( 'rotate: 0.25turn' ),
			'radians'  => array( 'rotate: 1.5rad' ),
			'gradians' => array( 'rotate: 100grad' ),
			'zero'     => array( 'rotate: 0' ),
		);
	}

	/**
	 * @dataProvider data_rotate_dropped_declarations
	 *
	 * @param string $css CSS declaration.
	 */
	public function test_other_rotate_values_are_dropped( $css ) {
		$this->assertSame( '', safecss_filter_attr( $css ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_rotate_dropped_declarations() {
		return array(
			'bare number' => array( 'rotate: 45' ),
			'axis'        => array( 'rotate: x 45deg' ),
			'vector'      => array( 'rotate: 1 0 0 45deg' ),
			'calc()'      => array( 'rotate: calc(10deg + 5deg)' ),
			'var()'       => array( 'rotate: var(--angle)' ),
			'var() first' => array( 'rotate: var(--angle) 45deg' ),
		);
	}

	/**
	 * @dataProvider data_scale_kept_declarations
	 *
	 * @param string $css CSS declaration.
	 */
	public function test_one_non_negative_scale_is_kept( $css ) {
		$this->assertSame( $css, safecss_filter_attr( $css ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_scale_kept_declarations() {
		return array(
			'number'          => array( 'scale: 1.2' ),
			'integer'         => array( 'scale: 2' ),
			'zero'            => array( 'scale: 0' ),
			'leading decimal' => array( 'scale: .5' ),
			'percentage'      => array( 'scale: 120%' ),
		);
	}

	/**
	 * @dataProvider data_scale_dropped_declarations
	 *
	 * @param string $css CSS declaration.
	 */
	public function test_other_scale_values_are_dropped( $css ) {
		$this->assertSame( '', safecss_filter_attr( $css ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_scale_dropped_declarations() {
		return array(
			'negative'     => array( 'scale: -1' ),
			'two values'   => array( 'scale: 1.2 1.5' ),
			'three values' => array( 'scale: 1 1 1' ),
			'length'       => array( 'scale: 2px' ),
			'keyword'      => array( 'scale: none' ),
			'calc()'       => array( 'scale: calc(1 + 0.2)' ),
			'var()'        => array( 'scale: var(--scale)' ),
			'var() first'  => array( 'scale: var(--scale) 2' ),
		);
	}

	/**
	 * @dataProvider data_translate_kept_declarations
	 *
	 * @param string $css CSS declaration.
	 */
	public function test_translate_lengths_and_functions_are_kept( $css ) {
		$this->assertSame( $css, safecss_filter_attr( $css ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_translate_kept_declarations() {
		return array(
			'two axes'        => array( 'translate: 10px -50%' ),
			'one axis'        => array( 'translate: 1.5rem' ),
			'zero'            => array( 'translate: 0 0' ),
			'viewport'        => array( 'translate: 10dvw 5svh' ),
			'container'       => array( 'translate: 2cqi 0' ),
			'font-based'      => array( 'translate: -1em 2ch' ),
			'axis properties' => array( 'translate: var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0)' ),
			// Core allows `var()` and `calc()` in other properties too.
			'var()'           => array( 'translate: var(--offset)' ),
			'calc()'          => array( 'translate: calc(1px + 2px)' ),
			'x axis'          => array( '--wp--style--translate-x: 10px' ),
			'y axis'          => array( '--wp--style--translate-y: -50%' ),
		);
	}

	/**
	 * @dataProvider data_translate_dropped_declarations
	 *
	 * @param string $css CSS declaration.
	 */
	public function test_other_translate_values_are_dropped( $css ) {
		$this->assertSame( '', safecss_filter_attr( $css ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_translate_dropped_declarations() {
		return array(
			'z axis'            => array( 'translate: 1px 2px 3px' ),
			'bare number'       => array( 'translate: 10 20' ),
			'angle'             => array( 'translate: 5deg' ),
			'keyword'           => array( 'translate: none' ),
			'axis keyword'      => array( '--wp--style--translate-x: red' ),
			'axis list'         => array( '--wp--style--translate-x: 1px 2px' ),
			'axis calc()'       => array( '--wp--style--translate-y: calc(1px + 2px)' ),
			'axis calc() first' => array( '--wp--style--translate-x: calc(1px) 5px' ),
			'axis bare number'  => array( '--wp--style--translate-y: 10' ),
		);
	}

	public function test_offset_survives_post_kses_without_unfiltered_html() {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author );
		$this->assertFalse( current_user_can( 'unfiltered_html' ) );
		kses_init();

		$content = '<div class="wp-block-group" style="--wp--style--translate-y:-6px;translate:var(--wp--style--translate-x, 0) var(--wp--style--translate-y, 0)"></div>';
		$post_id = self::factory()->post->create( array( 'post_content' => $content ) );

		kses_remove_filters();
		$this->assertSame( $content, get_post( $post_id )->post_content );
	}

	public function test_other_properties_are_not_affected() {
		$css = 'transform: rotate(45deg) scale(2);color: red';

		$this->assertSame( $css, safecss_filter_attr( $css ) );
	}

	public function test_a_plugin_can_allow_more_values() {
		add_filter( 'safecss_filter_attr_allow_css', '__return_true' );

		$this->assertSame( 'scale: 1.2 1.5', safecss_filter_attr( 'scale: 1.2 1.5' ) );
	}
}
