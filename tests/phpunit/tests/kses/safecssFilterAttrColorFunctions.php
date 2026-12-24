<?php
/**
 * Tests color functions in inline styles.
 *
 * @package WordPress
 * @since 7.3.0
 *
 * @group kses
 *
 * @covers ::safecss_filter_attr
 * @covers ::_wp_replace_css_color_functions
 */
class Tests_Kses_SafecssFilterAttrColorFunctions extends WP_UnitTestCase {
	/**
	 * @dataProvider data_kept_declarations
	 *
	 * @param string $css CSS declaration.
	 */
	public function test_valid_color_functions_are_kept( $css ) {
		$this->assertSame( $css, safecss_filter_attr( $css ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_kept_declarations() {
		return array(
			'inline text color'            => array( 'background-color:rgba(0, 0, 0, 0)' ),
			'rgb() with commas'            => array( 'color: rgb(100,100,100)' ),
			'rgb() with spaces'            => array( 'color: rgb( 0 0 0 / 20% )' ),
			'rgb() with none'              => array( 'color: rgb(none 0 0)' ),
			'alpha without a leading zero' => array( 'color: rgba(0,0,0,.5)' ),
			'alpha from a calculation'     => array( 'color: rgba(0,0,0,0.30000000000000004)' ),
			'hsl()'                        => array( 'color: hsl(200, 50%, 40%)' ),
			'hsla() with an angle'         => array( 'color: hsla(200deg 50% 40% / 0.5)' ),
			'hwb()'                        => array( 'color: hwb(200 10% 10%)' ),
			'lab()'                        => array( 'color: lab(50% -20 30)' ),
			'oklab()'                      => array( 'color: oklab(0.5 -0.1 0.1 / 50%)' ),
			'lch()'                        => array( 'color: lch(50% 30 200)' ),
			'oklch()'                      => array( 'border-color: oklch(70% 0.1 200)' ),
			'color-mix() with keywords'    => array( 'border-color: color-mix(in srgb, currentColor 20%, transparent)' ),
			'color-mix() with hex colors'  => array( 'color: color-mix(in oklab, #fff 50%, #00000080)' ),
			'color-mix() with a preset'    => array( 'color: color-mix(in srgb, var(--wp--preset--color--accent-1) 50%, rgba(0, 0, 0, 0.5))' ),
			'color-mix() with a hue path'  => array( 'color: color-mix(in oklch longer hue, red, blue)' ),
			'shadow'                       => array( 'box-shadow: 6px 6px 9px rgba(0, 0, 0, 0.2)' ),
			'shadow with many layers'      => array( 'box-shadow: ' . implode( ', ', array_fill( 0, 500, '6px 6px 9px rgba(0, 0, 0, 0.2)' ) ) ),
			'text shadow'                  => array( 'text-shadow: 0.05em 0.05em 0.1em rgba(0, 0, 0, 0.3)' ),
			'border shorthand'             => array( 'border: 1px solid rgb(0 0 0 / 20%)' ),
			'custom property'              => array( '--my-color: rgba(0, 0, 0, 0.5)' ),
			'fallback of a variable'       => array( 'color: var(--my-color, rgba(0, 0, 0, 0.5))' ),
		);
	}

	/**
	 * @dataProvider data_dropped_declarations
	 *
	 * @param string $css CSS declaration.
	 */
	public function test_everything_else_with_a_parenthesis_is_dropped( $css ) {
		$this->assertSame( '', safecss_filter_attr( $css ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_dropped_declarations() {
		return array(
			// Other functions.
			'url()'                             => array( 'color: url(https://example.com/)' ),
			'url() with a script'               => array( 'background: url(javascript:alert(1))' ),
			'url() in rgb()'                    => array( 'color: rgb(url(https://example.com/), 0, 0)' ),
			'url() in color-mix()'              => array( 'color: color-mix(in srgb, url(https://example.com/), red)' ),
			'url() after a color'               => array( 'box-shadow: 0 0 rgb(0, 0, 0) url(https://example.com/)' ),
			'url() right after a color'         => array( 'color: rgb(0, 0, 0)url(https://example.com/)' ),
			'src()'                             => array( 'color: src("https://example.com/")' ),
			'image-set()'                       => array( 'color: image-set("https://example.com/" 1x)' ),
			'expression()'                      => array( 'color: expression(alert(1))' ),
			'expression() in rgb()'             => array( 'color: rgb(expression(alert(1)), 0, 0)' ),
			'expression() in color-mix()'       => array( 'color: color-mix(in srgb, expression(1), red)' ),
			'unknown function around a color'   => array( 'color: foo(rgb(0, 0, 0))' ),
			'prefixed name'                     => array( 'color: x-rgb(0, 0, 0)' ),
			'longer name'                       => array( 'color: xrgb(0, 0, 0)' ),
			'space after the name'              => array( 'color: rgb (0, 0, 0)' ),

			// A color cannot join the text around it into a function name.
			'name around a color'               => array( 'color: exprgb(0, 0, 0)ression(alert(1))' ),
			'name of a safe function'           => array( 'color: va rgb(0, 0, 0)r(alert(1))' ),
			'group after a color'               => array( 'color: rgb(0, 0, 0)(alert(1))' ),

			// Parentheses.
			'nested parentheses'                => array( 'color: rgb((0, 0, 0))' ),
			'nested parentheses in a component' => array( 'color: rgb((0), 0, 0)' ),
			'color in a color'                  => array( 'color: rgb(rgb(0, 0, 0), 0, 0)' ),
			'color-mix() in color-mix()'        => array( 'color: color-mix(in srgb, color-mix(in srgb, red, blue), red)' ),
			'missing parenthesis'               => array( 'color: rgb(0, 0, 0' ),
			'missing parenthesis in a mix'      => array( 'color: color-mix(in srgb, rgb(0, 0, 0), red' ),
			'parenthesis after a color'         => array( 'color: rgb(0, 0, 0) (' ),

			// Comments, escapes, strings and other characters.
			'comment in a color'                => array( 'color: rgb(0/**/, 0, 0)' ),
			'comment in a mix'                  => array( 'color: color-mix(in/**/srgb, red, blue)' ),
			'comment between name and color'    => array( 'color: rgb/**/(0, 0, 0)' ),
			'comment after a color'             => array( 'color: rgb(0, 0, 0) /* x */' ),
			'escape in a color'                 => array( 'color: rgb(\30, 0, 0)' ),
			'escape in the name'                => array( 'color: r\67 b(0, 0, 0)' ),
			'escape in a mix'                   => array( 'color: color-mix(in srgb, \72 ed, blue)' ),
			'escape after a color'              => array( 'color: rgb(0, 0, 0) \30' ),
			'string in a color'                 => array( 'color: rgb("0", 0, 0)' ),
			'closing brace in a color'          => array( 'color: rgb(0 } 0 0)' ),
			'closing brace after a color'       => array( 'color: rgb(0, 0, 0) }' ),
			'ampersand after a color'           => array( 'color: rgb(0, 0, 0) &' ),
			'equals sign after a color'         => array( 'color: rgb(0, 0, 0) =' ),
			'null byte in a color'              => array( "color: rgb(0,\0 (0, 0)" ),

			// Arguments that do not match the grammar.
			'no arguments'                      => array( 'color: rgb()' ),
			'words'                             => array( 'color: rgb(red, green, blue)' ),
			'too few components'                => array( 'color: rgb(0, 0)' ),
			'too many components'               => array( 'color: rgb(0, 0, 0, 0, 0)' ),
			'commas and spaces'                 => array( 'color: rgb(0 0, 0)' ),
			'commas in oklch()'                 => array( 'color: oklch(70%, 0.1, 200)' ),
			'units'                             => array( 'color: rgb(1px, 0, 0)' ),
			'two decimal points'                => array( 'color: rgb(1.2.3, 0, 0)' ),
			'mix without a color space'         => array( 'color: color-mix(red, blue)' ),
			'mix in an unknown color space'     => array( 'color: color-mix(in foo, red, blue)' ),
			'mix of three colors'               => array( 'color: color-mix(in srgb, red, green, blue)' ),
			'mix with a wrong hex color'        => array( 'color: color-mix(in srgb, #abcde, red)' ),
			'mix with a variable fallback'      => array( 'color: color-mix(in srgb, var(--a, url(x)), red)' ),

			// Valid CSS that the editor does not create.
			'color()'                           => array( 'color: color(display-p3 1 0 0)' ),
			'light-dark()'                      => array( 'color: light-dark(#fff, #000)' ),
			'relative color'                    => array( 'color: rgb(from red r g b / 50%)' ),
			'uppercase name'                    => array( 'color: RGB(0, 0, 0)' ),

			// Very long values.
			'four digits'                       => array( 'color: rgb(1000, 0, 0)' ),
			'very long number'                  => array( 'color: rgb(' . str_repeat( '1', 100000 ) . ', 0, 0)' ),
			'very long fraction'                => array( 'color: rgb(0.' . str_repeat( '1', 100000 ) . ', 0, 0)' ),
			'very many components'              => array( 'color: rgb(0' . str_repeat( ', 0', 100000 ) . ')' ),
			'very deep nesting'                 => array( 'color: ' . str_repeat( 'rgb(', 100000 ) . '0' . str_repeat( ')', 100000 ) ),
			'very many open colors'             => array( 'color: ' . str_repeat( 'rgb(0, 0, 0', 100000 ) ),
			'very many open mixes'              => array( 'color: ' . str_repeat( 'color-mix(in srgb, var(--a) 5%, rgb(0, 0, 0', 20000 ) ),
			'very much space'                   => array( 'color: rgb(' . str_repeat( ' ', 100000 ) ),
			'very long keyword'                 => array( 'color: color-mix(in srgb, ' . str_repeat( 'a', 100000 ) . ', red)' ),
			'very long variable name'           => array( 'color: color-mix(in srgb, var(--' . str_repeat( 'a', 100000 ) . '), red)' ),
		);
	}

	public function test_only_the_declaration_with_the_wrong_color_is_dropped() {
		$this->assertSame(
			'color: rgb(0, 0, 0);margin: 0',
			safecss_filter_attr( 'color: rgb(0, 0, 0); background-color: rgb(0, 0, url(x)); margin: 0' )
		);
	}

	public function test_a_color_does_not_make_a_property_safe() {
		$this->assertSame( '', safecss_filter_attr( 'behavior: rgb(0, 0, 0)' ) );
		$this->assertSame( '', safecss_filter_attr( 'translate: rgb(0, 0, 0)' ) );
	}

	public function test_a_filter_can_still_reject_colors() {
		add_filter( 'safecss_filter_attr_allow_css', '__return_false' );

		$this->assertSame( '', safecss_filter_attr( 'color: rgb(0, 0, 0)' ) );
	}

	public function test_an_inline_text_color_survives_the_post_filter() {
		$content = '<mark class="has-inline-color" style="background-color:rgba(0, 0, 0, 0);color:#d6336cb3">color</mark>';

		$this->assertSame( $content, wp_kses_post( $content ) );
	}

	public function test_an_encoded_parenthesis_does_not_get_past_the_post_filter() {
		$this->assertStringNotContainsString(
			'example.com',
			wp_kses_post( '<p style="color:rgb&#40;url&lpar;https://example.com/&#41;, 0, 0&#41;">Text</p>' )
		);
	}

	public function test_the_style_engine_keeps_a_shadow_with_a_color_function() {
		$styles = wp_style_engine_get_styles( array( 'shadow' => '6px 6px 9px rgba(0, 0, 0, 0.2)' ) );

		$this->assertSame( 'box-shadow:6px 6px 9px rgba(0, 0, 0, 0.2);', $styles['css'] ?? '' );
	}
}
