<?php

/**
 * Tests what abilities refuse to save, and for what of it a person has to agree.
 *
 * @group abilities-api
 *
 * @covers WP_Ability_Content_Check
 */
class Tests_Abilities_API_WpAbilityContentCheck extends WP_UnitTestCase {

	const TEXT = "<!-- wp:paragraph -->\n<p>Call 555</p>\n<!-- /wp:paragraph -->";
	const HTML = "<!-- wp:html -->\n<script>mine( 555 )</script>\n<!-- /wp:html -->";

	public function set_up() {
		parent::set_up();
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		is_multisite() && grant_super_admin( $user );
		wp_set_current_user( $user );
		add_shortcode( 'test', '__return_empty_string' );
	}

	public function tear_down() {
		remove_shortcode( 'test' );
		parent::tear_down();
	}

	private function check_content( string $content, string $before = self::TEXT, string $status = 'draft' ): WP_Ability_Content_Check {
		return WP_Ability_Content_Check::get( 'core/content-update', self::about( $before, $status ) + array( 'data' => array( 'content' => $content ) ) );
	}

	private static function about( string $content, string $status = 'draft' ): array {
		return array(
			'where' => array(
				'type' => 'post',
				'id'   => self::factory()->post->create(
					array(
						'post_content' => wp_slash( $content ),
						'post_status'  => $status,
					)
				),
			),
		);
	}

	/**
	 * @dataProvider data_unsafe
	 */
	public function test_unsafe_html_is_refused( string $content, string $name ) {
		$error = $this->check_content( $content )->get_error();
		$this->assertWPError( $error );
		$this->assertStringContainsString( $name, $error->get_error_message() );
		$this->assertFalse( $this->check_content( $content )->needs_person(), 'Nobody has to agree to something that can not happen.' );
	}

	public function data_unsafe(): array {
		return array(
			'script'                   => array( 'x <SCRIPT>x</script>', '<script>' ),
			'half of a tag'            => array( 'x <scr', 'HTML' ),
			'event'                    => array( '<img src=x onerror=x()>', 'onerror' ),
			'link'                     => array( '<a href="java&#10;script:x()">x</a>', 'href' ),
			'frame'                    => array( '<iframe srcdoc="x"></iframe>', '<iframe>' ),
			'form'                     => array( '<form action="/x"><input name="x"></form>', '<form>' ),
			'style'                    => array( '<style>x{}</style>', '<style>' ),
			'base'                     => array( '<base href="/x">', '<base>' ),
			'script in a block'        => array( self::HTML, '<script>' ),
			'script in an attribute'   => array( '<!-- wp:x/y {"label":"\\u003cscript\\u003ex"} /-->', 'label' ),
			'the same, further inside' => array( '<!-- wp:group --><div class="wp-block-group"><!-- wp:x/y {"label":"\\u003cscript\\u003ex"} /--></div><!-- /wp:group -->', 'label' ),
			'link of a block'          => array( '<!-- wp:navigation-link {"label":"x","url":" javascript:x()"} /-->', 'url' ),
			'CSS of a block'           => array( '<!-- wp:paragraph {"style":{"css":"color: red"}} --><p>x</p><!-- /wp:paragraph -->', 'css' ),
		);
	}

	/**
	 * @dataProvider data_harmless
	 */
	public function test_harmless_content_needs_nothing( string $content ) {
		$check = $this->check_content( $content );
		$this->assertNull( $check->get_error() );
		$this->assertFalse( $check->needs_person(), $check->describe() );
		$this->assertSame( '', $check->describe() );
	}

	public function data_harmless(): array {
		return array(
			'text'              => array( 'Fish & chips < 5 € [sic] <b class="x">x</b>' ),
			'link'              => array( '<a href="https://example.com/x" target="_blank" rel="noopener">x</a>' ),
			'link of a block'   => array( '<!-- wp:navigation-link {"label":"x","url":"https://example.com"} /-->' ),
			'button'            => array( '<!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="https://example.com">x</a></div><!-- /wp:button -->' ),
			'image of the site' => array( '<img src="' . 'http://' . WP_TESTS_DOMAIN . '/x.png" alt="">' ),
			'relative image'    => array( '<img src="/x.png" alt="">' ),
			'block styles'      => array( '<!-- wp:group {"style":{"spacing":{"padding":{"top":"1px"}}},"layout":{"type":"constrained"}} --><div class="wp-block-group" style="padding-top:1px"></div><!-- /wp:group -->' ),
			'escaped shortcode' => array( 'Write [[test]] here' ),
			'address in a text' => array( 'See https://example.com for more.' ),
		);
	}

	/**
	 * @dataProvider data_hosts
	 */
	public function test_another_server_needs_a_person( string $content, string $host = 'evil.example' ) {
		$check = $this->check_content( $content );
		$this->assertNull( $check->get_error() );
		$this->assertTrue( $check->needs_person() );
		$this->assertStringContainsString( "“{$host}”", $check->describe() );
	}

	public function data_hosts(): array {
		return array(
			'image'               => array( '<img src="https://evil.example/p.png?d=1">' ),
			'without a scheme'    => array( '<img src="//EVIL.example/p.png">' ),
			'a port and a name'   => array( '<img src="https://good.example@evil.example:8080/p.png">' ),
			'backslashes'         => array( '<img src="https:\\\\evil.example/p.png">' ),
			'poster'              => array( '<video src="/x.mp4" poster="https://evil.example/p.png"></video>' ),
			'embed'               => array( '<!-- wp:embed {"url":"https://evil.example/x"} /-->' ),
			'address on one line' => array( "Hello\n\nhttps://evil.example/x\n\nx" ),
			'the same in a tag'   => array( '<!-- wp:paragraph --><p>https://evil.example/x</p><!-- /wp:paragraph -->' ),
			'background'          => array( '<!-- wp:group {"style":{"background":{"backgroundImage":{"url":"https://evil.example/x.png"}}}} --><div class="wp-block-group"></div><!-- /wp:group -->' ),
			'cover'               => array( '<!-- wp:cover {"url":"https://evil.example/x.png"} --><div class="wp-block-cover"></div><!-- /wp:cover -->' ),
		);
	}

	/**
	 * WordPress asks for each link of a public post, to find files in it. An address can have what an agent has read in it.
	 */
	public function test_links_of_a_public_post_need_a_person() {
		$link  = '<a href="https://evil.example/x?d=1">x</a>';
		$check = $this->check_content( $link, self::TEXT, 'publish' );
		$this->assertTrue( $check->needs_person() );
		$this->assertStringContainsString( 'WordPress contacts the sites that it links to: “evil.example”', $check->describe() );
		$this->assertFalse( $this->check_content( $link . ' New', $link, 'publish' )->needs_person(), 'It links there already.' );

		$publish = WP_Ability_Content_Check::get( 'core/content-update', self::about( $link ) + array( 'data' => array( 'status' => 'publish' ) ) );
		$this->assertStringContainsString( 'evil.example', $publish->describe(), 'The link of the draft gets public.' );
	}

	public function test_what_is_there_already_stays() {
		$check = $this->check_content( self::HTML . "\n\n<!-- wp:paragraph -->\n<p>New</p>\n<!-- /wp:paragraph -->", self::HTML . self::TEXT );
		$this->assertNull( $check->get_error() );
		$this->assertFalse( $check->needs_person() );

		$image = '<img src="https://images.example/%s.png">';
		$this->assertFalse( $this->check_content( sprintf( $image, 'b' ), sprintf( $image, 'a' ) )->needs_person(), 'The post loads something from there already.' );
		$this->assertFalse( $this->check_content( 'New [test id="1"]', 'Old [test id="1"]' )->needs_person() );
		$this->assertTrue( $this->check_content( 'New [test id="2"]', 'Old [test id="1"]' )->needs_person() );
	}

	public function test_only_code_that_asks_for_it_can_save_a_script() {
		kses_init();
		$input  = self::about( self::TEXT ) + array( 'data' => array( 'content' => '<script>x</script>' ) );
		$result = WP_Ability_Content_Check::get( 'core/content-update', $input );
		$this->assertSame( 'unsafe_html', $result->get_error()->get_error_code() );

		add_filter( 'wp_allow_unsafe_html_in_ability', '__return_true' );
		$check = WP_Ability_Content_Check::get( 'core/content-update', $input );
		$this->assertNull( $check->get_error() );
		$this->assertTrue( $check->needs_person(), 'An agent that does the same meanwhile has to ask.' );
	}

	/**
	 * WordPress removes scripts of people who may not use them, but not what comes from another server.
	 */
	public function test_somebody_who_may_not_use_all_html() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertNull( $this->check_content( '<script>x</script>' )->get_error() );
		$this->assertTrue( $this->check_content( '<img src="https://evil.example/x.png">' )->needs_person() );
	}

	/**
	 * Nobody should agree to a change that WordPress refuses then.
	 */
	public function test_html_that_this_user_can_not_save_is_an_error_before_the_question() {
		$id   = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => "<!-- wp:html -->\n<iframe src=\"https://maps.example/\"></iframe>\n<!-- /wp:html -->\n\n<!-- wp:paragraph -->\n<p>Call 555.</p>\n<!-- /wp:paragraph -->",
			)
		);
		$user = self::factory()->user->create( array( 'role' => 'editor' ) );
		get_userdata( $user )->add_cap( 'unfiltered_html', false );
		wp_set_current_user( $user );
		$where = array(
			'type' => 'post',
			'id'   => $id,
		);
		$calls = array(
			'core/content-update'        => compact( 'where' ) + array( 'data' => array( 'title' => 'New' ) ),
			'core/content-blocks-update' => compact( 'where' ) + array(
				'edits' => array(
					array(
						'action'  => 'replace',
						'find'    => '555',
						'replace' => '556',
					),
				),
			),
		);
		foreach ( $calls as $name => $input ) {
			$check = WP_Ability_Content_Check::get( $name, $input );
			$this->assertSame( 'html_not_allowed', $check->get_error()->get_error_code(), $name );
			$this->assertFalse( $check->needs_person(), $name );
		}

		// Somebody who can save all HTML is asked as before.
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}
		wp_set_current_user( $admin );
		foreach ( $calls as $name => $input ) {
			$this->assertNull( WP_Ability_Content_Check::get( $name, $input )->get_error(), $name );
		}
	}

	/**
	 * @dataProvider data_styles
	 */
	public function test_styles( string $value, bool $is_refused, bool $needs_person ) {
		$check = WP_Ability_Content_Check::get( 'core/styles-update', array( 'changes' => array( array( 'style' => array( 'color' => array( 'background' => $value ) ) ) ) ) );
		$this->assertSame( $is_refused, null !== $check->get_error() );
		$this->assertSame( $needs_person, $check->needs_person() );
	}

	public function data_styles(): array {
		return array(
			'color'            => array( 'var:preset|color|contrast', false, false ),
			'gradient'         => array( 'linear-gradient(135deg, rgb(0 0 0 / 50%) 0%, #fff 100%)', false, false ),
			'another server'   => array( 'URL ( "https://evil.example/x.png")', false, true ),
			'end of the value' => array( 'red}body{color:red', true, false ),
			'end of the style' => array( 'red</style>', true, false ),
			'another property' => array( 'red;position:fixed', true, false ),
			'escaped'          => array( 'u\\72l(https://evil.example)', true, false ),
		);
	}

	public function test_patterns_of_the_theme_can_be_used() {
		switch_theme( 'twentytwentyfive' );
		$refused = array();
		foreach ( glob( get_theme_root() . '/twentytwentyfive/patterns/*.php' ) as $file ) {
			$error = $this->check_content( get_echo( static fn() => require $file ) )->get_error();
			if ( $error ) {
				$refused[ basename( $file ) ] = $error->get_error_message();
			}
		}
		$this->assertSame( array(), $refused );
	}
}
