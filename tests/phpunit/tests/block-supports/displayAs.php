<?php
/**
 * Tests for blocks that are another thing in another space, such as tabs that are an accordion.
 *
 * @package WordPress
 * @subpackage Block Supports
 *
 * @group block-supports
 */
class Tests_Block_Supports_DisplayAs extends WP_UnitTestCase {
	const BLOCK    = 'tests/filters';
	const SUPPORTS = array(
		'displayAs' => array(
			'open'         => array( 'label' => 'Next to the list' ),
			'behind-a-tab' => array(),
		),
	);

	private $theme = array();

	public function set_up() {
		parent::set_up();
		add_filter( 'wp_theme_json_data_theme', array( $this, 'add_theme' ) );
		WP_Theme_JSON_Resolver::clean_cached_data();
		$this->register( self::SUPPORTS );
	}

	public function tear_down() {
		remove_filter( 'wp_theme_json_data_theme', array( $this, 'add_theme' ) );
		$this->theme = array();
		if ( WP_Block_Type_Registry::get_instance()->is_registered( self::BLOCK ) ) {
			unregister_block_type( self::BLOCK );
		}
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
		parent::tear_down();
	}

	public function add_theme( $data ) {
		return $data->update_with(
			array(
				'version'  => 3,
				'settings' => array(
					'viewport' => array(
						'mobile' => '500px',
						'narrow' => array(
							'max'       => '20rem',
							'container' => true,
						),
					),
				),
				'styles'   => array( 'blocks' => array( self::BLOCK => $this->theme ) ),
			)
		);
	}

	private function register( $supports ) {
		return register_block_type(
			self::BLOCK,
			array(
				'attributes'      => array( 'style' => array( 'type' => 'object' ) ),
				'supports'        => $supports,
				'render_callback' => static fn() => '<div class="wp-block-tests-filters">Filters</div>',
			)
		);
	}

	private function set_theme( $styles ) {
		$this->theme = $styles;
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
	}

	/**
	 * @covers ::wp_get_block_forms
	 */
	public function test_reads_the_forms() {
		$this->assertSame(
			array(
				'open'         => 'Next to the list',
				'behind-a-tab' => 'Behind a tab',
			),
			wp_get_block_forms( WP_Block_Type_Registry::get_instance()->get_registered( self::BLOCK ) )
		);
		$this->assertSame( array(), wp_get_block_forms( null ) );
		unregister_block_type( self::BLOCK );
		$this->assertSame( array( 'ok' ), array_keys( wp_get_block_forms( $this->register( array( 'displayAs' => array( 'a}b' => array(), 'ok' => array(), 3 => array() ) ) ) ) ) );
	}

	/**
	 * @dataProvider data_choices
	 *
	 * @covers ::wp_get_block_display_as
	 */
	public function test_finds_the_form_for_each_size( $theme, $style, $expected ) {
		$this->set_theme( $theme );
		$this->assertSame( $expected, wp_get_block_display_as( self::BLOCK, $style ) );
	}

	public function data_choices() {
		$other     = array( 'displayAs' => 'behind-a-tab' );
		$on_mobile = array(
			'form'  => 'open',
			'sizes' => array( '@mobile' => 'behind-a-tab' ),
		);
		return array(
			'nothing'                     => array( array(), null, null ),
			'the default'                 => array( array(), array( 'displayAs' => 'open' ), null ),
			'a form that does not exist'  => array( array(), array( '@mobile' => array( 'displayAs' => 'closed' ) ), null ),
			'not text'                    => array( array(), array( '@mobile' => array( 'displayAs' => array( 'open' ) ) ), null ),
			'a style that is not a list'  => array( array(), 'open', null ),
			'on a phone'                  => array( array(), array( '@mobile' => $other ), $on_mobile ),
			'on a phone, for all of them' => array( array( '@mobile' => $other ), null, $on_mobile ),
			'not for this one'            => array( array( '@mobile' => $other ), array( '@mobile' => array( 'displayAs' => 'open' ) ), null ),
			'always'                      => array(
				array(),
				$other,
				array(
					'form'  => 'behind-a-tab',
					'sizes' => array(),
				),
			),
			'in a narrow space'           => array(
				array(),
				array( '@narrow' => $other ),
				array(
					'form'  => 'open',
					'sizes' => array( '@narrow' => 'behind-a-tab' ),
				),
			),
		);
	}

	/**
	 * @covers ::_wp_render_display_as_support
	 * @covers ::_wp_get_display_as_css
	 */
	public function test_css_decides_in_the_query_of_the_size() {
		$render = static fn( $style ) => do_blocks( '<!-- wp:' . self::BLOCK . ' ' . wp_json_encode( array( 'style' => $style ) ) . ' /-->' );

		$this->assertSame( '<div class="wp-block-tests-filters">Filters</div>', $render( array( '@mobile' => array( 'displayAs' => 'open' ) ) ), 'A block with one form should have no script.' );

		$html = $render(
			array(
				'@mobile' => array( 'displayAs' => 'behind-a-tab' ),
				'@narrow' => array( 'displayAs' => 'behind-a-tab' ),
			)
		);
		$this->assertMatchesRegularExpression( '~^<script.*</script>\s*<div data-wp-display-as="wp-display-as-\d+" class="wp-block-tests-filters wp-in-space">Filters</div><style>.*</style><script~s', $html );
		$this->assertStringContainsString( '@media (width <= 500px){[data-wp-display-as=', $html );
		$this->assertStringContainsString( '@container wp-space (width <= 20rem){[data-wp-display-as=', $html );
		$this->assertStringContainsString( 'container: wp-space / inline-size', $html, 'The block around it should be a container.' );
		$this->assertStringNotContainsString( 'container', $render( array( '@mobile' => array( 'displayAs' => 'behind-a-tab' ) ) ) );
	}

	/**
	 * @covers WP_Theme_JSON_Sanitizer
	 * @covers WP_Theme_JSON::remove_insecure_properties
	 */
	public function test_global_styles_keep_the_form() {
		$styles = array(
			'blocks' => array(
				self::BLOCK      => array(
					'displayAs' => 'behind-a-tab',
					'@mobile'   => array( 'displayAs' => 'open' ),
				),
				'core/paragraph' => array( 'displayAs' => 'open' ),
			),
		);
		$data   = array(
			'version' => 3,
			'styles'  => $styles,
		);
		unset( $styles['blocks']['core/paragraph'] );

		$this->assertSame( $styles, ( new WP_Theme_JSON( $data ) )->get_raw_data()['styles'] );
		$this->assertEquals( $styles, WP_Theme_JSON::remove_insecure_properties( $data )['styles'] );

		$data['styles']['blocks'][ self::BLOCK ]['displayAs'] = 'x}body{color:red';
		$this->assertArrayNotHasKey( 'displayAs', WP_Theme_JSON::remove_insecure_properties( $data )['styles']['blocks'][ self::BLOCK ] );
	}

	/**
	 * @covers ::block_core_tabs_render_block_callback
	 */
	public function test_tabs_read_right_without_javascript() {
		$panel   = static fn( $label, $html ) => "<!-- wp:tab-panel {\"label\":\"$label\"} --><section class=\"wp-block-tab-panel\" role=\"tabpanel\" tabindex=\"0\">$html</section><!-- /wp:tab-panel -->";
		$content = '<!-- wp:tabs ' . '%s' . ' --><div class="wp-block-tabs"><!-- wp:tab-list --><div class="wp-block-tab-list" role="tablist"><button type="button" role="tab" title="a > b">One &amp; <em>all</em></button><button type="button" role="tab">Two</button></div><!-- /wp:tab-list --><!-- wp:tab-panels --><div class="wp-block-tab-panels">'
			. $panel( 'One', '<!-- wp:heading {"level":4} --><h4 class="wp-block-heading">More</h4><!-- /wp:heading -->' ) . $panel( 'Two', '' )
			. '</div><!-- /wp:tab-panels --></div><!-- /wp:tabs -->';

		$tabs = do_blocks( sprintf( $content, '{}' ) );
		$this->assertStringContainsString( 'role="tablist"', $tabs );
		$this->assertStringNotContainsString( 'accordion', $tabs );
		$this->assertStringNotContainsString( '<script', $tabs );

		$html      = do_blocks( sprintf( $content, '{"style":{"@mobile":{"displayAs":"accordion"}}}' ) );
		$processor = new WP_HTML_Tag_Processor( $html );
		$order     = array();
		while ( $processor->next_tag() ) {
			$this->assertNotContains( $processor->get_attribute( 'role' ), array( 'tab', 'tablist', 'tabpanel' ) );
			if ( in_array( $processor->get_tag(), array( 'H3', 'BUTTON', 'SECTION' ), true ) ) {
				$order[] = $processor->get_tag();
				$this->assertNull( $processor->get_attribute( 'hidden' ), 'All text should show.' );
			}
		}
		$this->assertSame( array( 'H3', 'BUTTON', 'SECTION', 'H3', 'BUTTON', 'SECTION' ), $order );
		$this->assertStringContainsString( '<span class="wp-block-accordion-heading__toggle-title">One &amp; <em>all</em></span>', $html );
	}
}
