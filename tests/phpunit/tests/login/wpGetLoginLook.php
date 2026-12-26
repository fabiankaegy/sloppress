<?php

/**
 * Tests how much a site changed the look of the login screen.
 *
 * @group login
 *
 * @covers ::_wp_get_login_look
 * @covers ::_wp_get_login_css
 * @covers ::_wp_get_login_css_file
 * @covers ::_wp_get_login_css_changes
 * @covers ::_wp_get_login_rule_changes
 */
class Tests_Login_WpGetLoginLook extends WP_UnitTestCase {

	private $original_styles;

	private $files = array();

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . WPINC . '/login-page.php';
	}

	public function set_up() {
		parent::set_up();
		$this->original_styles = $GLOBALS['wp_styles'] ?? null;
		$GLOBALS['wp_styles']  = new WP_Styles();
		wp_enqueue_style( 'login' );
	}

	public function tear_down() {
		$GLOBALS['wp_styles'] = $this->original_styles;
		array_map( 'unlink', $this->files );
		parent::tear_down();
	}

	private function get_look( $css = '' ) {
		return _wp_get_login_look( $css ? "<style>$css</style>" : '', array( 'login-action-login', 'wp-core-ui', 'acme-login' ) );
	}

	/**
	 * @dataProvider data_css
	 */
	public function test_css_decides_about_the_design( $css, $expected ) {
		$this->assertSame( $expected, $this->get_look( $css ) );
	}

	public static function data_css() {
		return array(
			'nothing'                         => array( '', 'default' ),
			'a logo'                          => array( '#login h1 a, .login h1 a { background-image: url("data:image/svg+xml;a{b}"); width: 320px }', 'logo' ),
			'a logo by its class'             => array( '.wp-login-logo a { background: url(/a.png) }', 'logo' ),
			'a logo on small screens'         => array( '@media (max-width: 400px) { .login h1 a { width: 200px } }', 'logo' ),
			'the title'                       => array( '.login h1 { background: url(/a.png) }', 'custom' ),
			'the page'                        => array( 'body.login { background: #123 }', 'custom' ),
			'the page in a comment'           => array( '/* body { color: red } */', 'default' ),
			'the page with a logo'            => array( '.login h1 a { width: 90px } body { background: #123 }', 'custom' ),
			'the page by its own class'       => array( '.acme-login { background: #123 }', 'custom' ),
			'everything'                      => array( '* { font-family: serif }', 'custom' ),
			'everything in the page'          => array( '.login * { font-family: serif }', 'custom' ),
			'the root'                        => array( ':root { font-size: 20px }', 'custom' ),
			'only custom properties'          => array( ':root { --acme: 20px }', 'default' ),
			'the column'                      => array( '#login { width: 400px }', 'custom' ),
			'the form'                        => array( '.login form { border-radius: 20px }', 'custom' ),
			'the form by its id'              => array( '.acme #loginform { background: red }', 'custom' ),
			'space around the form'           => array( '#loginform { margin-top: 0 }', 'default' ),
			'the button'                      => array( '.wp-core-ui .button-primary:hover { background: red }', 'custom' ),
			'the button in a list'            => array( '.acme a, #wp-submit { background: red }', 'custom' ),
			'the fields'                      => array( '.login input[type="text"] { border: 0 }', 'custom' ),
			'a hidden link'                   => array( '#nav, #backtoblog { display: none }', 'default' ),
			'a message'                       => array( '.login .message { border-left-color: red }', 'default' ),
			'a part of a plugin'              => array( '.acme-captcha { background: #fff; width: 304px }', 'default' ),
			'a field of a plugin'             => array( '.acme-code input, #acme .button { border: 1px solid red }', 'default' ),
			'a button of a plugin'            => array( '.login .button.acme-sso { background: blue }', 'default' ),
			'a plugin with an animation'      => array( '@keyframes acme { from { color: red } to { color: blue } } .acme { animation: acme 1s }', 'default' ),
			'a font'                          => array( '@font-face { font-family: Acme; src: url(a.woff2) }', 'default' ),
			'a font from a server'            => array( '@import url("https://fonts.googleapis.com/css2?family=A;B");', 'default' ),
			'another stylesheet'              => array( '@import "acme.css";', 'custom' ),
			'nested rules'                    => array( 'body { .acme { color: red } }', 'custom' ),
			'nested rules with a declaration' => array( '.acme { color: red; form { color: red } }', 'custom' ),
			'a function for selectors'        => array( ':is(form, .acme) { color: red }', 'custom' ),
			'a media query'                   => array( '@media (min-width: 1px) { @supports (color: red) { .login form { background: red } } }', 'custom' ),
		);
	}

	public function test_inline_styles_of_plugins_count() {
		wp_add_inline_style( 'login', 'body { background: red }' );

		$this->assertSame( 'custom', $this->get_look() );
	}

	public function test_a_stylesheet_of_a_plugin_is_read() {
		$this->files[] = WP_CONTENT_DIR . '/acme-login-test.css';
		wp_enqueue_style( 'acme', content_url( 'acme-login-test.css' ), array( 'dashicons' ) );

		file_put_contents( $this->files[0], '.acme { color: red }' );
		$this->assertSame( 'default', $this->get_look() );

		file_put_contents( $this->files[0], '.login h1 a { background-image: url(a.png) }' );
		$this->assertSame( 'logo', $this->get_look() );

		file_put_contents( $this->files[0], '.login { background: red }' );
		$this->assertSame( 'custom', $this->get_look() );
	}

	/**
	 * @dataProvider data_links
	 */
	public function test_a_stylesheet_that_can_not_be_read( $href, $expected ) {
		$this->assertSame( $expected, _wp_get_login_look( "<link rel='stylesheet' href='$href'>", array() ) );
	}

	public static function data_links() {
		return array(
			'another server'         => array( 'https://cdn.example.net/login.css', 'custom' ),
			'fonts'                  => array( 'https://fonts.googleapis.com/css2?family=Inter', 'default' ),
			'a file that is missing' => array( '/wp-content/missing.css', 'custom' ),
			'a file outside'         => array( '/wp-content/../../secret.css', 'custom' ),
			'one of WordPress'       => array( '/wp-includes/css/buttons.css', 'default' ),
		);
	}

	public function test_a_login_without_its_stylesheet() {
		wp_dequeue_style( 'login' );

		$this->assertSame( 'custom', $this->get_look() );
	}

	public function test_a_site_can_decide() {
		add_filter( 'use_login_design', '__return_true' );
		$this->assertSame( 'default', $this->get_look( 'body { background: red }' ) );
		$this->assertSame( 'logo', $this->get_look( 'body { background: red } .login h1 a { width: 90px }' ) );

		add_filter( 'use_login_design', '__return_false', 11 );
		$this->assertSame( 'custom', $this->get_look() );
	}
}
