<?php

use WordPress\React\Page;

/**
 * Tests how WordPress renders React apps. `tests/react/` compares the renderer itself with React.
 *
 * @package WordPress
 * @subpackage React
 *
 * @group react
 */
class Tests_React_Page extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;
		wp_register_react_app( DIR_TESTDATA . '/react/app' );
	}

	public function tear_down() {
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;
		parent::tear_down();
	}

	/**
	 * @covers ::wp_register_react_app
	 */
	public function test_register_returns_the_name() {
		$this->assertSame( 'test/app', wp_register_react_app( DIR_TESTDATA . '/react/app' ) );
		// WordPress prints an empty one too, when it puts a small style file into the page.
		$this->assertArrayNotHasKey( 'hash', wp_styles()->registered['react-test-app']->extra );
	}

	/**
	 * @covers ::wp_register_react_app
	 *
	 * @expectedIncorrectUsage wp_register_react_app
	 */
	public function test_register_refuses_apps_of_another_version() {
		$path = get_temp_dir() . 'old-app';
		wp_mkdir_p( $path );
		file_put_contents( "$path/index.php", "<?php return array( 'name' => 'test/old' );" );
		$this->assertFalse( wp_register_react_app( $path ) );
		unlink( "$path/index.php" );
		rmdir( $path );
	}

	/**
	 * @covers ::wp_render_react_app
	 */
	public function test_app_without_client_components_needs_no_script() {
		$this->assertSame( '<section><p>a &lt; b</p></section>', wp_render_react_app( 'test/app', array( 'text' => 'a < b' ) ) );
		$this->assertFalse( wp_script_is( 'wp-react-server' ) );
		$this->assertTrue( wp_style_is( 'react-test-app' ) );
	}

	/**
	 * @covers ::wp_render_react_app
	 */
	public function test_app_with_client_components_has_the_data_for_the_browser() {
		$html = wp_render_react_app(
			'test/app',
			array(
				'text'  => 'Clicked',
				'count' => 3,
			)
		);
		$this->assertSame( 1, preg_match( '~^<!--wp-react:(test-app-\d+-)--><section><p>Clicked</p><button>3 times</button></section><!--/&--><!--/wp-react:\1-->$~', $html, $matches ) );
		$this->assertTrue( wp_script_is( 'wp-react-server' ) );
		$this->assertTrue( wp_script_is( 'wp-i18n' ) );

		$footer = get_echo( array( 'WordPress\React\Page', 'print_footer' ) );
		$this->assertSame( 1, preg_match( '~<link rel="modulepreload" href="[^"]*/assets/counter.js"/><link rel="modulepreload" href="[^"]*/assets/shared.js"/><script id="wp-react-data" type="application/json">(.*)</script>~s', $footer, $data ), $footer );
		$data = json_decode( $data[1], true );
		$rows = $data['islands'][ $matches[1] ]['rows'];
		$this->assertSame( 'http://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'], $data['url'] );
		$this->assertSame( array(), array_diff( array( 'wp-react-server', 'react', 'react-dom', 'wp-i18n', 'wp-hooks' ), $data['scripts'] ), 'The browser can need scripts that others depend on.' );
		$this->assertFalse( wp_script_is( 'wp-components' ), 'Only a component that is not on the page needs this script.' );
		$this->assertFalse( wp_style_is( 'wp-components' ) );
		$this->assertNotContains( 'wp-components', $data['scripts'] );
		$this->assertStringContainsString( '/assets/counter.js', $rows );
		$this->assertStringContainsString( '{"count":3}', $rows );
	}

	/**
	 * @covers WordPress\React\Page::render
	 */
	public function test_styles_of_components_are_in_the_page() {
		// What `registerStyle()` of `@wordpress/style-runtime` does.
		$window  = WordPress\React\JS\Realm::global( 'globalThis' );
		$runtime = $window->get( '__wpStyleRuntime' );
		if ( ! $runtime ) {
			$runtime = new WordPress\React\JS\Obj( array( 'styles' => WordPress\React\JS\Rt::construct( WordPress\React\JS\Realm::global( 'Map' ), array() ) ) );
			$window->set( '__wpStyleRuntime', $runtime );
		}
		$runtime->get( 'styles' )->put( 'abc123', '.a > .b { color: red; }' );
		$render = static function (): string {
			wp_render_react_app( 'test/app', array( 'text' => '' ) );
			return get_echo( array( wp_styles(), 'do_items' ) );
		};
		$this->assertMatchesRegularExpression( '~<style data-wp-hash="abc123" id="react-css-abc123-inline-css">\s*\.a > \.b { color: red; }~', $render() );
		$this->assertStringNotContainsString( 'abc123', $render(), 'It is only there once.' );
	}

	/**
	 * @covers WordPress\React\Page::render
	 * @covers WP_Styles::do_item
	 */
	public function test_a_file_can_have_the_styles_of_components() {
		$apps = new ReflectionProperty( WordPress\React\Page::class, 'apps' );
		$all  = $apps->getValue();
		wp_style_add_data( 'react-test-app', 'hash', 'def456 fed654' );
		$apps->setValue(
			null,
			array_replace_recursive(
				$all,
				array(
					'test/app' => array(
						'hashes' => array( 'def456', 'fed654' ),
					),
				)
			)
		);
		$runtime = WordPress\React\JS\Realm::global( 'globalThis' )->get( '__wpStyleRuntime' );
		$runtime->get( 'styles' )->put( 'def456', '.in-file { color: red; }' );
		$runtime->get( 'styles' )->put( 'aaa111', '.not-in-file { color: red; }' );
		wp_render_react_app( 'test/app', array( 'text' => '' ) );
		$styles = get_echo( array( wp_styles(), 'do_items' ) );
		$apps->setValue( null, $all );

		$this->assertStringContainsString( "id='react-test-app-css' data-wp-hash='def456 fed654' href='", $styles );
		$this->assertStringNotContainsString( '.in-file', $styles );
		$this->assertStringContainsString( '.not-in-file', $styles );
	}

	public function test_errors_of_client_components() {
		$log = ini_set( 'error_log', get_temp_dir() . 'react-error.log' );
		try {
			WordPress\React\App::render( WordPress\React\h( new WordPress\React\Flight\ClientReference( WordPress\React\Api\Interactivity::MODULE, 'Interactive' ), array( 'props' => new WordPress\React\JS\Obj() ) ) );
			$this->fail( 'There is no tag.' );
		} catch ( Throwable $error ) {
			$this->assertStringContainsString( 'Element type is invalid', $error->getMessage() );
		} finally {
			ini_set( 'error_log', (string) $log );
			unlink( get_temp_dir() . 'react-error.log' );
		}
	}

	/**
	 * @covers ::wp_render_react_app
	 */
	public function test_unknown_app_throws() {
		$this->expectException( OutOfBoundsException::class );
		wp_render_react_app( 'test/unknown' );
	}

	/**
	 * The browser compares the text with what the components render there.
	 *
	 * @dataProvider data_text_that_filters_change
	 *
	 * @covers WordPress\React\Page::protect
	 *
	 * @param string $text The text.
	 */
	public function test_filters_do_not_change_the_text( $text ) {
		add_shortcode( 'react_test', static fn () => 'replaced' );
		update_option( 'use_smilies', 1 );
		smilies_init();
		$html = wp_render_react_app( 'test/app', array( 'text' => $text ) );
		foreach ( array( 'wptexturize', 'convert_smilies', 'do_shortcode', 'capital_P_dangit' ) as $filter ) {
			$html = $filter( $html );
		}
		remove_shortcode( 'react_test' );
		$this->assertSame( "<section><p>$text</p></section>", html_entity_decode( $html, ENT_QUOTES | ENT_HTML5 ) );
	}

	public static function data_text_that_filters_change() {
		return array(
			'quotes'         => array( '"It\'s" \'quoted\' for the \'90s, 6\' 2"' ),
			'dashes'         => array( 'a - b -- c --- d-e --' ),
			'dots'           => array( 'one... two.... three' ),
			'trademark'      => array( 'Name (tm)' ),
			'times'          => array( '9x9 and 0x9 and 1,5x20' ),
			'backticks'      => array( "``quoted''" ),
			'smilies'        => array( ':) and ;-) and :mrgreen: 8)' ),
			'shortcodes'     => array( '[react_test] [[react_test]] [react_test]a[/react_test]' ),
			'name'           => array( 'I like Wordpress (Wordpress)' ),
			'entities'       => array( 'a &hellip; & b &amp;' ),
			'other scripts'  => array( 'é - ü... “ok” — 日本語-語' ),
		);
	}

	/**
	 * @dataProvider data_has_component_before_head
	 */
	public function test_only_pages_with_components_have_the_script_for_early_events( bool $is_early ) {
		( new ReflectionProperty( 'WordPress\React\Page', 'islands' ) )->setValue( null, array() );
		( new ReflectionProperty( 'WordPress\React\Page', 'has_events_script' ) )->setValue( null, false );
		$actions = $GLOBALS['wp_actions'];
		unset( $GLOBALS['wp_actions']['wp_head'] );
		$render = static fn () => wp_render_react_app(
			'test/app',
			array(
				'text'  => 'App',
				'count' => 1,
			)
		);
		$script = 'document.currentScript.remove()';

		$early = $is_early ? $render() : '';
		$head  = get_echo( 'wp_head' );
		$first = $render();
		$later = $render();

		$GLOBALS['wp_actions'] = $actions;
		$this->assertStringNotContainsString( $script, $early . $later );
		$this->assertSame( $is_early, str_contains( $head, $script ) );
		$this->assertSame( ! $is_early, str_contains( $first, $script ) );
	}

	public static function data_has_component_before_head(): array {
		return array(
			'block theme'   => array( true ),
			'classic theme' => array( false ),
		);
	}

	/**
	 * @covers ::wp_stream_react_app
	 */
	public function test_document_has_the_output_of_wordpress() {
		add_action( 'wp_head', static fn () => print( '<meta name="test">' ) );
		add_action( 'wp_footer', static fn () => print( did_action( 'wp_head' ) ? '<i>footer</i>' : '' ) );
		ob_start();
		// This runs in the middle of other output, so the headers are not relevant.
		@wp_stream_react_app(
			'test/app',
			array(
				'text'  => 'Whole page',
				'count' => 1,
				'page'  => true,
			)
		);
		$html = ob_get_clean();
		$this->assertStringStartsWith( '<!DOCTYPE html><html><head>', $html );
		$this->assertMatchesRegularExpression( '~<meta name="test">.*</head><body><p>Whole page</p><button>1 times</button>~s', $html );
		$this->assertStringContainsString( 'window.__wpReactApp={"prefix":', $html );
		$this->assertTrue( wp_interactivity_config( 'core/router' )['clientNavigationDisabled'] );
		$this->assertMatchesRegularExpression( '~js/dist/i18n(\.min)?\.js.*js/dist/react-server(\.min)?\.js~s', $html, 'Components can start as soon as React runs.' );
		$this->assertMatchesRegularExpression( '~<i>footer</i>.*</body></html>$~s', $html );
		$this->assertSame( 1, substr_count( $html, '<head>' ) );
	}

	/**
	 * @covers WordPress\React\JS\Promise::async
	 */
	public function test_async_functions_work_in_webassembly() {
		$is_webassembly = new ReflectionProperty( WordPress\React\JS\Promise::class, 'is_webassembly' );
		$run            = static function () {
			$log   = array();
			$fiber = null;
			$wait  = static function ( $name, $delay ) use ( &$log, &$fiber ) {
				return WordPress\React\JS\Promise::async(
					static function () use ( $name, $delay, &$log, &$fiber ) {
						$timer = new WordPress\React\JS\Promise();
						WordPress\React\JS\Loop::timer( static fn () => $timer->resolve( $name ), $delay );
						$log[] = WordPress\React\JS\Promise::await( $timer );
						$fiber = Fiber::getCurrent();
						return $name;
					}
				);
			};
			$both  = array( $wait( 'slow', 20 ), $wait( 'fast', 1 ) );
			return array( array_map( WordPress\React\JS\Promise::await( ... ), $both ), $log, (bool) $fiber );
		};
		$this->assertSame( array( array( 'slow', 'fast' ), array( 'fast', 'slow' ), true ), $run() );

		$is_webassembly->setValue( null, true );
		try {
			$this->assertSame( array( array( 'slow', 'fast' ), array( 'slow', 'fast' ), false ), $run(), 'They run one after the other, without fibers.' );
		} finally {
			$is_webassembly->setValue( null, null );
		}
	}

	/**
	 * @covers WordPress\React\Api\I18n::script
	 */
	public function test_browser_gets_the_translations_of_client_components() {
		$texts = array( array( 'internationalized-plugin', 'This is a dummy plugin', '', '' ), array( 'internationalized-plugin', 'Missing', '', '' ) );
		$this->assertSame( '', WordPress\React\Api\I18n::script( $texts ) );

		switch_to_locale( 'de_DE' );
		load_plugin_textdomain( 'internationalized-plugin', false, 'internationalized-plugin/languages' );
		load_textdomain( 'internationalized-plugin', DIR_TESTDATA . '/languages/plugins/internationalized-plugin-de_DE.mo', 'de_DE' );
		$script = WordPress\React\Api\I18n::script( $texts );
		restore_previous_locale();
		$this->assertStringContainsString( '"This is a dummy plugin":["Das ist ein Dummy Plugin"]', $script );
		$this->assertStringContainsString( '"domain":"internationalized-plugin"', $script );
		$this->assertStringNotContainsString( 'Missing', $script );
	}

	/**
	 * Components in the browser use the language of the page, because PHP does not know the one of the browser.
	 *
	 * @covers WordPress\React\Page::init
	 */
	public function test_numbers_and_dates_have_the_language_of_the_page() {
		add_filter( 'gettext', static fn ( $translation, $text ) => 'html_lang_attribute' === $text ? 'de-AT' : $translation, 10, 2 );
		$this->assertStringContainsString( 'lang="de-AT"', get_language_attributes() );
		WordPress\React\Page::init();
		$this->assertSame( 'de-AT', WordPress\React\JS\Intl::locale() );
		remove_all_filters( 'gettext' );
		WordPress\React\Page::init();
		$this->assertSame( 'en-US', WordPress\React\JS\Intl::locale() );
	}

	/**
	 * Language packs have the texts of scripts in files that only the browser used.
	 *
	 * @covers WordPress\React\Api\I18n
	 */
	public function test_finds_translations_that_only_scripts_have() {
		$loads = new MockAction();
		$forms = array(
			'Add filter'        => array( 'Filter hinzufügen' ),
			"verb\4Order"       => array( 'Ordnen' ),
			'%d hidden column'  => array( '%d verborgene Spalte', '%d verborgene Spalten' ),
			'This is a dummy plugin' => array( 'Not used, because PHP has it' ),
			'Not in the app'    => array( 'Nicht in der App' ),
		);
		wp_register_script( 'react-test-grid', '/grid.js', array( 'wp-i18n' ), null );
		wp_set_script_translations( 'react-test-grid', 'internationalized-plugin' );
		add_filter( 'pre_load_script_translations', array( $loads, 'filter' ) );
		add_filter(
			'pre_load_script_translations',
			static fn ( $json, $file, $handle ) => 'react-test-grid' === $handle ? wp_json_encode( array( 'locale_data' => array( 'messages' => array( '' => array( 'domain' => 'messages' ) ) + $forms ) ) ) : $json,
			10,
			3
		);
		$texts = array_map(
			static fn ( array $text ): array => array( 'internationalized-plugin', ...$text ),
			array( array( 'Add filter', '', '' ), array( 'Order', '', 'verb' ), array( '%d hidden column', '%d hidden columns', '' ), array( 'This is a dummy plugin', '', '' ), array( 'Missing', '', '' ) )
		);
		$i18n  = WordPress\React\Api\I18n::exports();
		$load  = static fn () => WordPress\React\Api\I18n::load( 'test/translated', __FILE__, $texts );
		$load();
		$this->assertSame( 'Add filter', $i18n['__']( 'Add filter', 'internationalized-plugin' ), 'English needs no files.' );
		$this->assertSame( 0, $loads->get_call_count() );

		switch_to_locale( 'de_DE' );
		load_textdomain( 'internationalized-plugin', DIR_TESTDATA . '/languages/plugins/internationalized-plugin-de_DE.mo', 'de_DE' );
		$load();
		$result = array(
			$i18n['__']( 'Add filter', 'internationalized-plugin' ),
			$i18n['__']( 'Add filter', 'another-plugin' ),
			$i18n['__']( 'This is a dummy plugin', 'internationalized-plugin' ),
			$i18n['__']( 'Missing', 'internationalized-plugin' ),
			$i18n['_x']( 'Order', 'verb', 'internationalized-plugin' ),
			$i18n['_x']( 'Order', 'noun', 'internationalized-plugin' ),
			$i18n['_n']( '%d hidden column', '%d hidden columns', 1, 'internationalized-plugin' ),
			$i18n['_n']( '%d hidden column', '%d hidden columns', 3, 'internationalized-plugin' ),
			$i18n['hasTranslation']( 'Add filter', null, 'internationalized-plugin' ),
		);
		$script = WordPress\React\Api\I18n::script( $texts );
		$count  = $loads->get_call_count();
		( new ReflectionProperty( WordPress\React\Api\I18n::class, 'loaded' ) )->setValue( null, array() );
		$load();
		restore_previous_locale();
		wp_deregister_script( 'react-test-grid' );

		$this->assertSame( array( 'Filter hinzufügen', 'Add filter', 'Das ist ein Dummy Plugin', 'Missing', 'Ordnen', 'Order', '%d verborgene Spalte', '%d verborgene Spalten', true ), $result );
		$this->assertStringContainsString( '"%d hidden column":["%d verborgene Spalte","%d verborgene Spalten"]', $script, 'The browser gets the same.' );
		$this->assertStringNotContainsString( 'Nicht in der App', $script );
		$this->assertSame( $count, $loads->get_call_count(), 'The next page does not read the files again.' );
		$this->assertSame( 'Add filter', $i18n['__']( 'Add filter', 'internationalized-plugin' ), 'Every language has its own.' );
	}

	/**
	 * @covers WordPress\React\App::rows
	 * @covers WordPress\React\Page::island
	 */
	public function test_admin_screens_can_ask_for_only_the_data() {
		$props = array(
			'text'  => 'Clicked',
			'count' => 3,
		);

		$_SERVER['HTTP_X_WP_REACT_ROWS'] = '1';
		$on_site                         = wp_render_react_app( 'test/app', $props );
		set_current_screen( 'edit.php' );
		$in_admin = wp_render_react_app( 'test/app', $props );
		unset( $_SERVER['HTTP_X_WP_REACT_ROWS'], $GLOBALS['current_screen'] );

		$this->assertStringContainsString( '<button', $on_site, 'Pages of the site can be in a cache.' );
		$this->assertMatchesRegularExpression( '~^<!--wp-react:([\w-]+)--><!--/&--><!--/wp-react:\1-->$~', $in_admin );
		$islands = json_decode( strip_tags( get_echo( array( Page::class, 'print_footer' ) ) ), true )['islands'];
		$this->assertCount( 2, $islands );
		[ $first, $second ] = array_column( $islands, 'rows' );
		$this->assertSame( $first, $second );
	}

	/**
	 * @covers WordPress\React\Page::island
	 */
	public function test_admin_screens_have_long_html_only_once() {
		$long  = '<p>Ä "quoted" text, with a line' . "\n1:T5,<br></p>" . str_repeat( '<i>long &amp; safe</i>', 200 );
		$twice = str_repeat( '<b>two of these</b>', 200 );
		$props = array(
			'text'  => 'Text',
			'count' => 1,
			'html'  => array( "$long<b>1</b>", '<b>short</b>', $twice, $twice, "$long<b>2</b>" ),
		);

		$on_site = wp_render_react_app( 'test/app', $props );
		set_current_screen( 'options-general.php' );
		$GLOBALS['wp_actions']['admin_head'] = 1;
		$in_admin                        = wp_render_react_app( 'test/app', $props );
		$_SERVER['HTTP_X_WP_REACT_ROWS'] = '1';
		wp_render_react_app( 'test/app', $props );
		unset( $_SERVER['HTTP_X_WP_REACT_ROWS'], $GLOBALS['current_screen'], $GLOBALS['wp_actions']['admin_head'] );
		$islands = json_decode( preg_replace( '~^.*<script id="wp-react-data"[^>]*>|</script>.*$~s', '', get_echo( array( Page::class, 'print_footer' ) ) ), true )['islands'];
		$this->assertCount( 3, $islands );
		list( $site, $admin, $rows ) = array_values( $islands );

		$this->assertStringNotContainsString( 'data-wp-react-html', $on_site, 'Filters can change the HTML of a page later.' );
		$this->assertArrayNotHasKey( 'html', $site );
		$this->assertSame( $site['rows'], $rows['rows'], 'Without the HTML, the data is complete.' );

		$prefix = array_keys( $islands )[1];
		$this->assertCount( 2, $admin['html'] );
		$texts = '';
		foreach ( $admin['html'] as $index => $id ) {
			$text = $props['html'][ $index ? 4 : 0 ];
			$this->assertStringContainsString( "<div data-wp-react-html=\"$prefix$id\">$text</div>", $in_admin );
			$texts .= sprintf( '%s:T%x,%s', $id, strlen( $text ), $text );
		}
		$this->assertStringContainsString( 'window.wpReactHtml', $in_admin );
		$this->assertStringContainsString( $twice, $admin['rows'] );
		$this->assertStringNotContainsString( 'safe</i>', $admin['rows'] );
		$this->assertSame( strlen( $site['rows'] ), strlen( $admin['rows'] . $texts ) );
	}

	/**
	 * @covers WordPress\React\Page::register
	 */
	public function test_right_to_left_languages_have_their_own_styles() {
		$GLOBALS['wp_locale']->text_direction = 'rtl';
		$GLOBALS['wp_styles']                 = null;
		wp_register_react_app( DIR_TESTDATA . '/react/app' );
		wp_render_react_app( 'test/app', array( 'text' => 'a' ) );
		$styles                               = get_echo( 'wp_print_styles', array( 'react-test-app' ) );
		$GLOBALS['wp_locale']->text_direction = 'ltr';
		$this->assertStringContainsString( '/assets/style-rtl.css', $styles );
	}
}
