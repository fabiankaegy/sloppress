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
						'tablet' => '782px',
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
		$this->assertSame(
			array( 'ok' ),
			array_keys(
				wp_get_block_forms(
					$this->register(
						array(
							'displayAs' => array(
								'a}b' => array(),
								'ok'  => array(),
								3     => array(),
							),
						)
					)
				)
			)
		);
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
		$this->assertStringNotContainsString( 'inline-size', $render( array( '@mobile' => array( 'displayAs' => 'behind-a-tab' ) ) ) );
	}

	/**
	 * @covers ::_wp_get_display_as_css
	 */
	public function test_a_size_counts_for_smaller_ones_without_a_form() {
		$get_css = static fn( $sizes ) => _wp_get_display_as_css(
			'.block',
			array(
				'form'  => 'open',
				'sizes' => $sizes,
			)
		);

		$this->assertSame( '.block{--wp--display-as:open}@media (width <= 782px){.block{--wp--display-as:behind-a-tab}}', $get_css( array( '@tablet' => 'behind-a-tab' ) ) );
		// A smaller size comes later, and wins.
		$this->assertStringEndsWith(
			'@media (width <= 782px){.block{--wp--display-as:behind-a-tab}}@media (width <= 500px){.block{--wp--display-as:open}}',
			$get_css(
				array(
					'@mobile' => 'open',
					'@tablet' => 'behind-a-tab',
				)
			)
		);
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

	private function render_group( $inner, $attributes = array(), $form = 'button' ) {
		$attributes += array( 'style' => array( '@mobile' => array( 'displayAs' => $form ) ) );
		return do_blocks( '<!-- wp:group ' . wp_json_encode( $attributes ) . ' --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->' );
	}

	/**
	 * @covers ::_wp_prepare_group_behind_button
	 * @covers ::_wp_render_group_behind_button
	 */
	public function test_the_heading_of_a_group_is_the_button() {
		$heading = '<!-- wp:heading --><h2 class="wp-block-heading">Filters</h2><!-- /wp:heading -->';
		$text    = '<!-- wp:paragraph --><p>Green</p><!-- /wp:paragraph -->';
		$html    = $this->render_group( $heading . $text, array( 'layout' => array( 'type' => 'flex' ) ) );

		$this->assertSame( 1, substr_count( $html, 'Filters' ), 'The text should be on the page once.' );
		$this->assertMatchesRegularExpression( '~<h2 class="wp-block-heading"><button [^>]*\bhidden\b[^>]*></button><span data-display-as-place="button">Filters</span></h2><div [^>]*class="wp-block-group__content[^"]* is-layout-flex[^"]*"[^>]*><p[^>]*>Green</p></div></div><style>~', $html );
		$this->assertStringNotContainsString( 'aria-hidden', $html );
		$this->assertStringNotContainsString( 'data-display-as-open>', $html );
		$this->assertStringNotContainsString( 'button', $this->render_group( $heading . $text, array(), 'open' ) );
	}

	/**
	 * @covers ::_wp_prepare_group_behind_button
	 */
	public function test_a_group_without_a_heading_has_a_button_with_its_name() {
		$text = '<!-- wp:paragraph --><p>Green</p><!-- /wp:paragraph -->';
		$link = '<!-- wp:heading --><h2 class="wp-block-heading"><a href="/shop">Shop</a></h2><!-- /wp:heading -->';

		$this->assertMatchesRegularExpression( '~<button [^>]*>More &lt;colors&gt;</button><div [^>]*><p~', $this->render_group( $text, array( 'metadata' => array( 'name' => 'More <colors>' ) ) ) );
		$this->assertMatchesRegularExpression( '~</h2><button [^>]*>Show more</button><div [^>]*><p~', $this->render_group( $link . $text ), 'A button cannot have a link in it.' );
	}

	/**
	 * @dataProvider data_what_opens_a_group
	 *
	 * @covers ::_wp_render_group_behind_button
	 */
	public function test_a_group_starts_open_when_something_in_it_is_chosen( $html, $is_open ) {
		$processor = new WP_HTML_Tag_Processor( $this->render_group( '<!-- wp:html -->' . $html . '<!-- /wp:html -->' ) );
		$processor->next_tag( 'div' );
		$this->assertSame( $is_open ? true : null, $processor->get_attribute( 'data-display-as-open' ) );
	}

	public function data_what_opens_a_group() {
		return array(
			'the current page'                          => array( '<a href="/bags" aria-current="page">Bags</a>', true ),
			'not the current page'                      => array( '<a href="/bags" aria-current="false">Bags</a>', false ),
			'a pressed button'                          => array( '<button aria-pressed="true">Bags</button>', true ),
			'a checked box'                             => array( '<input type="checkbox" checked>', true ),
			'one of several, which always has a choice' => array( '<input type="radio" checked>', false ),
			'nothing'                                   => array( '<a href="/bags">Bags</a>', false ),
		);
	}

	/**
	 * @covers ::_wp_render_group_behind_button
	 */
	public function test_a_group_in_a_group_keeps_its_own_button() {
		$group = '<!-- wp:group {"style":{"@mobile":{"displayAs":"button"}}} --><div class="wp-block-group"><!-- wp:html --><a aria-current="page">Bags</a><!-- /wp:html --></div><!-- /wp:group -->';
		$outer = do_blocks( '<!-- wp:group {"layout":{"type":"grid"}} --><div class="wp-block-group">' . $group . '</div><!-- /wp:group -->' );

		$processor = new WP_HTML_Tag_Processor( $outer );
		$processor->next_tag( 'div' );
		$this->assertNull( $processor->get_attribute( 'data-display-as-open' ) );
		$processor->next_tag( array( 'class_name' => 'wp-block-group__content' ) );
		$this->assertFalse( $processor->has_class( 'is-layout-grid' ) );
	}

	/**
	 * @covers ::_wp_wait_for_display_as_support
	 */
	public function test_plugins_change_the_block_and_not_the_script() {
		$add_class = static function ( $html ) {
			$processor = new WP_HTML_Tag_Processor( $html );
			$processor->next_tag();
			$processor->add_class( 'from-a-plugin' );
			return $processor->get_updated_html();
		};
		add_filter( 'render_block_' . self::BLOCK, $add_class, 50 );
		$html = do_blocks( '<!-- wp:' . self::BLOCK . ' {"style":{"displayAs":"behind-a-tab"}} /-->' );
		remove_filter( 'render_block_' . self::BLOCK, $add_class, 50 );

		$this->assertStringContainsString( 'class="wp-block-tests-filters from-a-plugin"', $html );
	}

	/**
	 * @covers ::_wp_render_table_of_contents_dropdown
	 */
	public function test_a_table_of_contents_has_a_button_only_for_a_dropdown() {
		$content = '<nav class="wp-block-table-of-contents" aria-label="On this page"><ol><li><a href="#a">A</a></li></ol></nav>';

		$this->assertSame( $content, _wp_render_table_of_contents_dropdown( $content, array() ) );
		$this->assertMatchesRegularExpression(
			'~<nav [^>]*><button [^>]*aria-controls="([^"]+)" hidden [^>]*><span [^>]*>On this page</span></button><ol [^>]*id="\1"[^>]*>~',
			_wp_render_table_of_contents_dropdown( $content, array( 'attrs' => array( 'style' => array( '@mobile' => array( 'displayAs' => 'dropdown' ) ) ) ) )
		);
	}
}
