<?php
/**
 * Tests for cascade layers of stylesheets.
 *
 * @group dependencies
 * @group themes
 */
class Tests_Dependencies_StyleLayers extends WP_UnitTestCase {
	private ?WP_Styles $old_wp_styles;
	private array $old_theme_directories;

	public function set_up() {
		parent::set_up();
		$this->old_wp_styles     = $GLOBALS['wp_styles'] ?? null;
		$registered              = array_map( static fn( $style ) => clone $style, wp_styles()->registered );
		$GLOBALS['wp_styles']    = null;
		wp_styles()->registered += $registered;
		// An earlier test can have emptied the list.
		register_core_block_style_handles();
		$this->old_theme_directories     = $GLOBALS['wp_theme_directories'];
		$GLOBALS['wp_theme_directories'] = array( WP_CONTENT_DIR . '/themes', DIR_TESTDATA . '/themes-with-layers' );
		wp_clean_themes_cache();
		unset( $GLOBALS['wp_themes'] );
	}

	public function tear_down() {
		$GLOBALS['wp_styles']            = $this->old_wp_styles;
		$GLOBALS['wp_theme_directories'] = $this->old_theme_directories;
		remove_theme_support( 'css-layers' );
		wp_clean_themes_cache();
		wp_clean_theme_json_cache();
		unset( $GLOBALS['wp_themes'] );
		parent::tear_down();
	}

	/**
	 * Switches to the theme with layers.
	 */
	private function use_theme( ...$args ) {
		switch_theme( 'css-layers' );
		add_theme_support( 'css-layers', ...$args );
		wp_clean_theme_json_cache();
	}

	private function print( ...$handles ) {
		return get_echo( 'wp_print_styles', array( $handles ) );
	}

	public function test_a_stylesheet_without_a_layer_is_a_link() {
		wp_enqueue_style( 'a', 'https://example.org/a.css', array(), null );
		wp_add_inline_style( 'a', '.a{}' );

		$html = $this->print( 'a' );

		$this->assertStringContainsString( "<link rel='stylesheet' id='a-css' href='https://example.org/a.css' media='all' />", $html );
		$this->assertStringNotContainsString( '@layer', $html );
	}

	public function test_a_layer_makes_an_import_and_wraps_inline_styles() {
		wp_enqueue_style(
			'a',
			'https://example.org/a.css?x=1&y=2',
			array(),
			'3',
			array(
				'layer' => 'base',
				'media' => '(min-width: 5em)',
			)
		);
		wp_add_inline_style( 'a', '.a{}' );
		wp_add_inline_style( 'a', '.b{}', 'utilities' );
		wp_add_inline_style( 'a', '.c{}', '' );

		$html = $this->print( 'a' );

		$this->assertStringStartsWith( '<style id="wp-style-layers">@layer base.wp, blocks.wp, components.wp, utilities.wp;</style>', $html );
		$this->assertStringContainsString( '<style id="a-css">@import url("https://example.org/a.css?x=1&y=2&ver=3") layer(base) (min-width: 5em);</style>', $html );
		$this->assertStringContainsString( "@layer base {\n.a{}\n}\n@layer utilities {\n.b{}\n}\n.c{}\n", $html );
		$this->assertStringNotContainsString( '<link', $html );
	}

	public function test_the_order_of_layers_is_printed_once_and_a_plugin_can_add_one() {
		add_filter( 'style_layers', static fn( $layers ) => array( 'reset', ...$layers, 'not valid;' ) );
		wp_enqueue_style( 'a', '/a.css', array(), null, array( 'layer' => 'reset' ) );
		wp_enqueue_style( 'b', '/b.css', array(), null, array( 'layer' => 'base' ) );

		$html = $this->print( 'a', 'b' );

		$this->assertSame( 1, substr_count( $html, '@layer reset, base.wp, blocks.wp, components.wp, utilities.wp;' ) );
	}

	/**
	 * @dataProvider data_links_that_stay
	 */
	public function test_a_link_with_something_that_an_import_can_not_have_stays( $replacement ) {
		add_filter( 'style_loader_tag', static fn( $tag ) => str_replace( '/>', $replacement, $tag ) );
		wp_enqueue_style( 'a', '/a.css', array(), null, array( 'layer' => 'base' ) );

		$this->assertStringContainsString( '<link', $this->print( 'a' ) );
	}

	public function data_links_that_stay() {
		return array(
			'integrity' => array( 'integrity="sha384-x" crossorigin="anonymous" />' ),
			'onload'    => array( 'onload="this.media=\'all\'" />' ),
		);
	}

	public function test_an_address_can_not_end_the_import() {
		$html = _wp_add_layer_to_style_link( '<link rel="stylesheet" href="/a.css&quot;)&#10;;x{}&lt;/style&gt;" media="all;}x{">', 'base' );

		$this->assertStringContainsString( 'url("/a.css%22);x{}', $html );
		$this->assertSame( 1, substr_count( strtolower( $html ), '</style>' ) );
		$this->assertStringNotContainsString( '}x{', $html );
	}

	/**
	 * @expectedIncorrectUsage WP_Styles::add_data
	 */
	public function test_a_wrong_name_is_refused() {
		wp_enqueue_style( 'a', '/a.css', array(), null, array( 'layer' => 'a{}' ) );

		$this->assertStringContainsString( '<link', $this->print( 'a' ) );
	}

	public function test_a_file_for_the_other_direction_has_the_layer_too() {
		wp_styles()->text_direction = 'rtl';
		wp_enqueue_style( 'a', '/a.css', array(), null, array( 'layer' => 'base' ) );
		wp_style_add_data( 'a', 'rtl', 'replace' );

		$this->assertMatchesRegularExpression( '#<style id="a-rtl-css">@import url\("[^"]*/a-rtl.css"\) layer\(base\);</style>#', $this->print( 'a' ) );
	}

	public function test_an_inlined_file_is_in_its_layer_without_charset() {
		$this->use_theme();
		_wp_enqueue_theme_block_style_file( _wp_get_theme_block_styles()['core/quote'] );
		wp_maybe_inline_styles();

		$html = $this->print( 'theme-block-core-quote' );

		$this->assertMatchesRegularExpression( '/@layer blocks \{\s*\.wp-block-quote\{background:url\(\/[^)]*bg\.png\)\}/', $html );
		$this->assertStringNotContainsString( '@charset', $html );
	}

	public function test_a_file_with_an_import_is_not_inlined() {
		$path = get_temp_dir() . 'layers-import.css';
		file_put_contents( $path, '@import "b.css"; .a{}' );
		wp_enqueue_style( 'a', '/a.css', array(), null, array( 'layer' => 'base' ) );
		wp_style_add_data( 'a', 'path', $path );
		wp_maybe_inline_styles();
		unlink( $path );

		$this->assertStringContainsString( '@import url(', $this->print( 'a' ) );
	}

	/**
	 * @dataProvider data_stylesheets_of_a_theme
	 *
	 * @param string $css      What is in the file.
	 * @param mixed  $args     The last argument of wp_enqueue_style().
	 * @param bool   $is_wrong Whether there is a notice.
	 */
	public function test_a_forgotten_stylesheet_of_the_theme_has_a_notice( $css, $args, $is_wrong ) {
		$this->use_theme();
		$file = get_stylesheet_directory() . '/forgotten.css';
		file_put_contents( $file, $css );
		wp_enqueue_style( 'plugin', plugins_url( 'a.css' ) );
		wp_enqueue_style( 'theme', get_stylesheet_directory_uri() . '/forgotten.css?a=1', array(), null, $args );
		$found = array();
		add_action(
			'doing_it_wrong_run',
			static function ( $name, $message ) use ( &$found ) {
				$found[] = $message;
			},
			10,
			2
		);
		if ( $is_wrong ) {
			$this->setExpectedIncorrectUsage( 'add_theme_support' );
		}

		_wp_check_layers_of_theme_styles();
		unlink( $file );

		$this->assertCount( $is_wrong ? 1 : 0, $found );
		if ( $is_wrong ) {
			$this->assertStringContainsString( '<code>theme</code>', $found[0] );
		}
	}

	public static function data_stylesheets_of_a_theme() {
		return array(
			'forgotten'       => array( '/* Has no @layer. */ a{}', 'all', true ),
			'a layer'         => array( 'a{}', array( 'layer' => 'blocks.wp' ), false ),
			'layers inside'   => array( '@layer base{a{}}', 'all', false ),
			'an import'       => array( '@import "a.css" layer(base);', 'all', false ),
			'none on purpose' => array( 'a{}', array( 'layer' => '' ), false ),
			'only a header'   => array( '/* Theme Name: A */', 'all', false ),
		);
	}

	/**
	 * Without support, nothing of WordPress may have a layer.
	 */
	public function test_nothing_has_a_layer_without_support() {
		switch_theme( 'css-layers' );
		wp_clean_theme_json_cache();
		$html = $this->render_page( '<!-- wp:quote --><blockquote class="wp-block-quote"></blockquote><!-- /wp:quote -->' );

		$this->assertStringContainsString( '!important', $html );
		$this->assertStringNotContainsString( '@layer', $html );
		$this->assertStringNotContainsString( 'theme-block-core-quote', $html );
	}

	public function test_all_styles_of_wordpress_have_a_layer_with_support() {
		$this->use_theme();
		$html = $this->render_page( '<!-- wp:quote {"layout":{"type":"flex","orientation":"vertical"}} --><blockquote class="wp-block-quote"></blockquote><!-- /wp:quote -->' );

		$this->assertStringStartsWith( '<style id="wp-style-layers">', trim( $html ) );
		$this->assertInLayer( 'base.wp', '--wp--preset--color--brand: #a00', $html );
		$this->assertInLayer( 'blocks.wp', 'a:where(:not(.wp-element-button)){color: #00a', $html );
		$this->assertInLayer( 'blocks.wp', '.is-style-outline', $html );
		$this->assertInLayer( 'components.wp', '.wp-block-quote){color: #0a0', $html );
		$this->assertInLayer( 'utilities.wp', '.has-brand-color{color: var(--wp--preset--color--brand);}', $html );
		$this->assertInLayer( 'utilities.wp', '.has-text-align-center{', $html );
		$this->assertInLayer( 'utilities.wp', 'flex-direction:column', $html );
		$this->assertInLayer( 'blocks.wp', 'html:root :where(.wp-block-button.is-style-outline', $html );
		$this->assertInLayer( 'blocks.wp', '.is-layout-constrained > :where(:not(.alignleft):not(.alignright):not(.alignfull)){max-width', $html );
		$this->assertInLayer( 'utilities.wp', '.is-layout-constrained > :where(:not(.alignleft):not(.alignright):not(.alignfull)){margin-left: auto;margin-right: auto;}', $html );
		$this->assertStringNotContainsString( 'auto !important;margin', $html );
		$this->assertInLayer( 'utilities.wp', '.is-layout-flex > :is(*, div){margin: 0;}', $html );
		$this->assertInLayer( 'blocks', '.wp-block-quote{background', $html );
		$this->assertInLayer( '', '.custom{color:red}', $html );
		$this->assertStringNotContainsString( 'theme-block-core-paragraph', $html );
	}

	public function test_a_stylesheet_of_a_plugin_is_in_the_layer_of_blocks() {
		$this->use_theme();
		wp_enqueue_style( 'plugin', plugins_url( 'acme/a.css' ), array(), null );
		wp_enqueue_style( 'theme', 'https://example.org/wp-content/themes/acme/a.css', array(), null );

		$html = $this->print( 'plugin', 'theme' );

		$this->assertStringContainsString( 'acme/a.css") layer(blocks.wp)', $html );
		$this->assertStringContainsString( "<link rel='stylesheet' id='theme-css'", $html );
	}

	public function test_the_folder_for_the_files_of_blocks_can_be_another_one() {
		$this->use_theme( array( 'block_styles' => 'somewhere' ) );

		$this->assertSame( array(), _wp_get_theme_block_styles() );
	}

	public function test_a_block_style_of_the_theme_is_in_the_layer_of_blocks() {
		$this->use_theme();
		add_filter( 'should_load_block_assets_on_demand', '__return_true' );
		wp_enqueue_block_style(
			'core/paragraph',
			array(
				'handle' => 'p',
				'src'    => get_theme_file_uri( 'p.css' ),
			)
		);
		do_blocks( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' );

		$this->assertStringContainsString( 'p.css?ver=' . get_bloginfo( 'version' ) . '") layer(blocks);', $this->print( 'p' ) );
	}

	public function test_the_editor_gets_the_same_layers() {
		$this->use_theme();
		wp_scripts();
		$settings = get_block_editor_settings( array(), new WP_Block_Editor_Context( array( 'post' => self::factory()->post->create_and_get() ) ) );
		$styles   = array_column( $settings['styles'], 'css', 'layer' );

		$this->assertTrue( $settings['hasStyleLayers'] );
		$this->assertStringContainsString( '#0a0', $styles['components.wp'] );
		$this->assertStringNotContainsString( '#0a0', $styles['blocks.wp'] );
		$this->assertStringNotContainsString( '!important', $styles['utilities.wp'] );
		$this->assertStringContainsString( '/paragraph.css?ver=1.2.3") layer(blocks);', $settings['__unstableResolvedAssets']['styles'] );
	}

	private function render_page( $content ) {
		$body = do_blocks( $content );
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		return get_echo( 'wp_head' ) . $body;
	}

	/**
	 * Checks that some CSS is directly in a layer, or in none.
	 */
	private function assertInLayer( $layer, $css, $html ) {
		$this->assertStringContainsString( $css, $html );
		$found = array();
		foreach ( explode( $css, $html, -1 ) as $index => $part ) {
			$before  = implode( $css, array_slice( explode( $css, $html ), 0, $index + 1 ) );
			$before  = substr( $before, (int) strrpos( $before, '<style' ) );
			$start   = strrpos( $before, '@layer ' );
			$inside  = false === $start ? '' : substr( $before, $start );
			$found[] = substr_count( $inside, '{' ) > substr_count( $inside, '}' ) ? preg_replace( '/^@layer (\S+) .*/s', '$1', $inside ) : '';
		}
		$this->assertContains( $layer, $found, $css );
	}
}
