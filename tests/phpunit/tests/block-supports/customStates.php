<?php
/**
 * Tests for the states that a block declares itself.
 *
 * @package WordPress
 * @subpackage Block Supports
 *
 * @group block-supports
 */
class Tests_Block_Supports_CustomStates extends WP_UnitTestCase {
	const BLOCK = 'tests/menu';

	public function tear_down() {
		WP_Style_Engine_CSS_Rules_Store::remove_all_stores();
		if ( WP_Block_Type_Registry::get_instance()->is_registered( self::BLOCK ) ) {
			unregister_block_type( self::BLOCK );
		}
		parent::tear_down();
	}

	private function register( $states, $selectors = array(), $supports = array() ) {
		return register_block_type(
			self::BLOCK,
			array(
				'attributes'      => array( 'style' => array( 'type' => 'object' ) ),
				'selectors'       => array( 'states' => $states ) + $selectors,
				'supports'        => $supports + array( 'color' => true ),
				'render_callback' => static fn() => '<div class="wp-block-tests-menu"><button aria-expanded="true">Menu</button></div>',
			)
		);
	}

	private function render( $block, $attributes, $html = '' ) {
		$html = do_blocks( get_comment_delimited_block_content( $block, $attributes, $html ) );
		return array( $html, wp_style_engine_get_stylesheet_from_context( 'block-supports', array( 'prettify' => false ) ) );
	}

	/**
	 * @dataProvider data_selectors
	 *
	 * @covers ::wp_get_block_custom_states
	 */
	public function test_reads_the_selector( $selector, $expected, $is_inner ) {
		$state = wp_get_block_custom_states( $this->register( array( '-open' => $selector ) ) )['-open'];

		$this->assertSame( $expected, $state['selector'] );
		$this->assertSame( $is_inner, $state['is_inner'] );
	}

	public function data_selectors() {
		return array(
			'the block, in short'       => array( '[aria-expanded="true"]', '.wp-block-tests-menu[aria-expanded="true"]', false ),
			'the block, by a button'    => array( ':has(> button[aria-expanded="true"])', '.wp-block-tests-menu:has(> button[aria-expanded="true"])', false ),
			'the block, in another one' => array( '.parent .is-open', '.parent .is-open', false ),
			'an element, in short'      => array( '> button[aria-selected="true"]', '.wp-block-tests-menu > button[aria-selected="true"]', true ),
			'an element'                => array( '.wp-block-tests-menu button[aria-selected="true"]', '.wp-block-tests-menu button[aria-selected="true"]', true ),
			'an element of the block'   => array( '.wp-block-tests-menu-item [open]', '.wp-block-tests-menu-item [open]', false ),
			'two selectors'             => array( '[open], .is-open', '.wp-block-tests-menu[open], .is-open', false ),
		);
	}

	/**
	 * @covers ::wp_get_block_custom_states
	 */
	public function test_ignores_what_is_not_a_state() {
		$this->assertSame( array(), wp_get_block_custom_states( null ) );
		$this->assertSame(
			array( '-open' ),
			array_keys(
				wp_get_block_custom_states(
					$this->register(
						array(
							'-open'   => '[open]',
							'open'    => '[open]',
							'-Open}'  => '[open]',
							'-empty'  => ' ',
							'-number' => 3,
						)
					)
				)
			)
		);
	}

	/**
	 * @covers ::wp_get_block_custom_states
	 */
	public function test_has_a_label() {
		$states = array(
			'-open'      => '[open]',
			'-sold-out'  => '[aria-disabled]',
			'-signed-in' => '.is-signed-in',
		);
		$type   = $this->register( $states, array(), array( 'states' => array( '-signed-in' => array( 'label' => 'For members' ) ) ) );

		$this->assertSame( array( 'Open', 'Sold out', 'For members' ), array_column( wp_get_block_custom_states( $type ), 'label' ) );
	}

	/**
	 * @covers ::wp_render_block_states_support
	 */
	public function test_styles_a_block_in_a_state() {
		$this->register( array( '-open' => ':has(> [aria-expanded="true"])' ) );
		list( $html, $css ) = $this->render( self::BLOCK, array( 'style' => array( '-open' => array( 'color' => array( 'text' => 'var:preset|color|accent-1' ) ) ) ) );

		$this->assertMatchesRegularExpression( '/class="wp-block-tests-menu wp-states-[0-9a-f]{8}"/', $html );
		$this->assertMatchesRegularExpression( '/^\.wp-states-\w+:is\(\.wp-block-tests-menu:has\(> \[aria-expanded="true"\]\)\)\{color:var\(--wp--preset--color--accent-1\) !important;/', $css );
	}

	/**
	 * @covers ::wp_render_block_states_support
	 */
	public function test_styles_an_element_in_a_state_and_nothing_else() {
		$this->register( array( '-current' => '> a[aria-current]' ), array( 'color' => '.wp-block-tests-menu a' ) );
		list( , $css ) = $this->render( self::BLOCK, array( 'style' => array( '-current' => array( 'color' => array( 'text' => '#fff' ) ) ) ) );

		$this->assertMatchesRegularExpression( '/^\.wp-states-\w+ > a\[aria-current\]\{color:#fff !important;/', $css );
		$this->assertStringNotContainsString( ' a{', $css );
	}

	/**
	 * @covers ::wp_render_block_states_support
	 */
	public function test_combines_a_state_with_a_screen_size() {
		$this->register( array( '-open' => '[open]' ) );
		list( , $css ) = $this->render( self::BLOCK, array( 'style' => array( '@mobile' => array( '-open' => array( 'color' => array( 'text' => '#fff' ) ) ) ) ) );

		$this->assertMatchesRegularExpression( '/^@media \(width <= 480px\)\{\.wp-states-\w+:is\(\.wp-block-tests-menu\[open\]\)\{color:#fff !important;/', $css );
	}

	/**
	 * @covers ::wp_render_block_states_support
	 */
	public function test_a_block_without_such_styles_stays_the_same() {
		$this->register( array( '-open' => '[open]' ) );
		foreach ( array( array(), array( 'style' => array( '-closed' => array( 'color' => array( 'text' => '#fff' ) ) ) ) ) as $attributes ) {
			list( $html, $css ) = $this->render( self::BLOCK, $attributes );
			$this->assertStringNotContainsString( 'wp-states-', $html );
			$this->assertSame( '', $css );
		}
	}

	/**
	 * @covers ::wp_render_layout_support_flag
	 */
	public function test_changes_the_layout_in_a_state() {
		$attributes         = array(
			'layout' => array( 'type' => 'flex' ),
			'style'  => array( '-no-results' => array( 'layout' => array( 'justifyContent' => 'center' ) ) ),
		);
		list( $html, $css ) = $this->render( 'core/query', $attributes, '<div class="wp-block-query"></div>' );

		$this->assertMatchesRegularExpression( '/wp-container-core-query-is-layout-\w+/', $html );
		$this->assertMatchesRegularExpression( '/\.wp-container-core-query-is-layout-\w+:is\(\.wp-block-query:has\([^{]+\{justify-content:center;\}/', $css );
	}

	/**
	 * @covers ::_wp_hide_block_in_states
	 */
	public function test_hides_a_block_in_a_state_of_a_block_around_it() {
		$get = static fn( $states ) => array( 'metadata' => array( 'blockVisibility' => array( 'states' => $states ) ) );

		list( $html, $css ) = $this->render( 'core/paragraph', $get( array( 'core/query' => array( '-no-results' => false ) ) ), '<p>Hint</p>' );
		$this->assertStringContainsString( 'wp-block-hidden-core-query-no-results', $html );
		$this->assertMatchesRegularExpression( '/^:is\(\.wp-block-query:has\(.+\)\) \.wp-block-hidden-core-query-no-results\{display:none !important;\}$/', $css );

		WP_Style_Engine_CSS_Rules_Store::remove_all_stores();
		foreach ( array( array( 'core/query' => array( '-gone' => false ) ), array( 'core/gone' => array( '-open' => false ) ), 'text' ) as $states ) {
			list( $html, $css ) = $this->render( 'core/paragraph', $get( $states ), '<p>Hint</p>' );
			$this->assertStringNotContainsString( 'hidden', $html );
			$this->assertSame( '', $css );
		}
	}

	/**
	 * @covers ::_wp_hide_block_in_states
	 */
	public function test_shows_a_block_only_in_some_states_of_a_block_around_it() {
		register_block_type(
			'tests/form',
			array(
				'selectors' => array(
					'states' => array(
						'-success' => '[data-status="success"]',
						'-error'   => '[data-status="error"]',
					),
				),
			)
		);
		$states             = array(
			'tests/form' => array(
				'-success' => true,
				'-error'   => true,
			),
		);
		list( $html, $css ) = $this->render( 'core/paragraph', array( 'metadata' => array( 'blockVisibility' => array( 'states' => $states ) ) ), '<p>Send another one</p>' );
		unregister_block_type( 'tests/form' );

		$this->assertMatchesRegularExpression( '/class="[^"]*wp-block-hidden-unless-\w+/', $html );
		$this->assertMatchesRegularExpression( '/^\.wp-block-hidden-unless-\w+:not\(:is\(\.wp-block-tests-form\[data-status="success"\]\) \*, :is\(\.wp-block-tests-form\[data-status="error"\]\) \*\)\{display:none !important;\}$/', $css );
	}

	/**
	 * @covers ::_wp_hide_block_in_states
	 */
	public function test_a_block_for_a_state_that_does_not_exist_never_shows() {
		$render = fn( $states ) => $this->render( 'core/paragraph', array( 'metadata' => array( 'blockVisibility' => array( 'states' => $states ) ) ), '<p>Sent</p>' )[0];
		$gone   = array( 'tests/gone' => array( '-success' => true ) );
		$this->assertSame( '', $render( $gone ) );
		$this->assertSame( '', $render( array( 'core/query' => array( '-gone' => true ) ) ) );
		$this->assertStringContainsString( 'Sent', $render( $gone + array( 'core/query' => array( '-no-results' => true ) ) ), 'One of the states is enough.' );
	}

	/**
	 * @dataProvider data_core_blocks
	 *
	 * @covers WP_Theme_JSON::get_stylesheet
	 */
	public function test_a_theme_can_style_the_states_of_core_blocks( $block, $state, $selector ) {
		$theme = new WP_Theme_JSON(
			array(
				'version' => WP_Theme_JSON::LATEST_SCHEMA,
				'styles'  => array( 'blocks' => array( $block => array( $state => array( 'color' => array( 'background' => 'red' ) ) ) ) ),
			)
		);
		$this->assertSame( ":root :where($selector){background-color: red;}", $theme->get_stylesheet( array( 'styles' ), null, array( 'skip_root_layout_styles' => true ) ) );
	}

	public function data_core_blocks() {
		return array(
			array( 'core/tab-list', '-current', '.wp-block-tab-list button[aria-selected="true"]' ),
			array( 'core/accordion-item', '-open', '.wp-block-accordion-item:has(> .wp-block-accordion-heading [aria-expanded="true"])' ),
			array( 'core/query', '-no-results', '.wp-block-query:has(.wp-block-query-no-results):not(:has(.wp-block-post-template))' ),
			array( 'core/navigation-link', '-current', '.wp-block-navigation .current-menu-item' ),
		);
	}

	/**
	 * @covers WP_Theme_JSON::get_custom_state_feature_selectors
	 */
	public function test_a_feature_with_its_own_element_follows_the_state_of_the_block() {
		// `WP_Theme_JSON` remembers the selectors of a block, so this one has a name of its own.
		$name = 'tests/menu-with-label';
		register_block_type(
			$name,
			array(
				'selectors' => array(
					'color'  => '.wp-block-tests-menu-with-label .label',
					'states' => array( '-open' => '[open]' ),
				),
			)
		);
		$theme = new WP_Theme_JSON(
			array(
				'version' => WP_Theme_JSON::LATEST_SCHEMA,
				'styles'  => array( 'blocks' => array( $name => array( '-open' => array( 'color' => array( 'text' => 'red' ) ) ) ) ),
			)
		);
		$css   = $theme->get_stylesheet( array( 'styles' ), null, array( 'skip_root_layout_styles' => true ) );
		unregister_block_type( $name );

		$this->assertStringContainsString( ':root :where(.wp-block-tests-menu-with-label[open] .label){color: red;}', $css );
	}

	/**
	 * @covers WP_Block_Markup::validate
	 */
	public function test_markup_with_states_is_valid_when_the_block_has_them() {
		$get_messages = static fn( $block, $style ) => array_column( WP_Block_Markup::validate( get_comment_delimited_block_content( $block, array( 'style' => $style ), '' ) ), 'message' );
		$styles       = array( 'color' => array( 'background' => 'var:preset|color|accent-1' ) );

		$this->assertSame( array(), preg_grep( '/state|style/', $get_messages( 'core/accordion-item', array( '-open' => $styles ) ) ) );
		$this->assertContains( 'This block has no state with the name "-closed". It has: -open.', $get_messages( 'core/accordion-item', array( '-closed' => $styles ) ) );
	}
}
