<?php

/**
 * Tests from the security review of WP_Ability_Content_Check, and of the yes for an item. Each one asserts the safe behavior.
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpAbilityContentCheckSecurityReview extends WP_UnitTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		wp_get_abilities();
		remove_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		remove_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		add_action( 'wp_abilities_api_categories_init', 'wp_register_core_ability_categories' );
		add_action( 'wp_abilities_api_init', 'wp_register_core_abilities' );
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	public static function tear_down_after_class(): void {
		add_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		add_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		foreach ( wp_get_abilities() as $ability ) {
			wp_unregister_ability( $ability->get_name() );
		}
		foreach ( wp_get_ability_categories() as $category ) {
			wp_unregister_ability_category( $category->get_slug() );
		}
		parent::tear_down_after_class();
	}

	public function set_up() {
		parent::set_up();
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		is_multisite() && grant_super_admin( $user );
		wp_set_current_user( $user );
		kses_init();
		$this->assertTrue( current_user_can( 'unfiltered_html' ) );
	}

	private function save( string $content, string $before = '', string $status = 'publish' ) {
		$id     = self::factory()->post->create(
			array(
				'post_content' => $before,
				'post_status'  => $status,
				'post_title'   => 'x',
				'post_date'    => '2020-01-01 00:00:00',
			)
		);
		$result = wp_get_ability( 'core/content-update' )->execute(
			array(
				'where' => array(
					'type' => 'post',
					'id'   => $id,
				),
				'data'  => array( 'content' => $content ),
			)
		);
		return array( $id, $result, get_post( $id )->post_content );
	}

	private function hosts( string $name, array $input ): array {
		$property = new ReflectionProperty( WP_Ability_Content_Check::class, 'hosts' );
		return array_keys( $property->getValue( WP_Ability_Content_Check::get( $name, $input ) ) );
	}

	private static function has_event( string $html ): bool {
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			if ( 'SCRIPT' === $tags->get_tag() || $tags->get_attribute_names_with_prefix( 'on' ) ) {
				return true;
			}
		}
		return false;
	}

	/* Unsafe HTML. */

	public function data_unsafe() {
		return array(
			'script'                    => array( '<p>x</p><script>steal()</script>' ),
			'attribute around a block'  => array( '<!-- wp:group --><div title="<!-- wp:foo -->" onmouseover="steal()" x="<!-- /wp:foo -->"></div><!-- /wp:group -->' ),
			'attribute, not quoted'     => array( '<!-- wp:group --><div class=x<!-- wp:foo --> onmouseover=steal() <!-- /wp:foo -->></div><!-- /wp:group -->' ),
			'tag around a block'        => array( '<!-- wp:group --><<!-- wp:foo -->img src=x onerror=steal() x=<!-- /wp:foo -->y></div><!-- /wp:group -->' ),
			'comment'                   => array( '<!-- wp:html --><!-- --!><img src=x onerror=steal()> --><!-- /wp:html -->' ),
			'comment around a block'    => array( '<!-- wp:group --><div><!-- x<!-- wp:foo --> --!> <!-- /wp:foo --><img src=x onerror=steal()>--></div><!-- /wp:group -->' ),
			'attribute of a block'      => array( '<!-- wp:search {"label":"<img src=x onerror=steal()>"} /-->' ),
			'text area'                 => array( '<!-- wp:html --><textarea></textarea><img src=x onerror=steal()><!-- /wp:html -->' ),
			'template part as a script' => array( '<!-- wp:template-part {"slug":"header","tagName":"script"} /-->' ),
			'template part as a style'  => array( '<!-- wp:template-part {"slug":"header","tagName":"style"} /-->' ),
		);
	}

	/** @dataProvider data_unsafe */
	public function test_unsafe_html_is_refused( $content ) {
		list( , $result, $stored ) = $this->save( $content, 'old' );
		$html                      = do_blocks( $stored );
		$this->assertFalse( self::has_event( $html ), "Visitors get: $html" );
		$this->assertWPError( $result, $stored );
	}

	/** The same texts from somebody without the right to all HTML. This is WordPress itself, without the check. @dataProvider data_unsafe */
	public function test_wordpress_removes_it_for_others( $content ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		kses_init();
		$id   = wp_insert_post(
			wp_slash(
				array(
					'post_title'   => 'x',
					'post_content' => $content,
					'post_status'  => 'publish',
				)
			)
		);
		$html = do_blocks( get_post( $id )->post_content );
		$this->assertFalse( self::has_event( $html ), $html );
	}

	/** One harmless call after the other: the parts are in the post already, and only their order makes them harmful. */
	public function test_known_parts_in_another_order() {
		$open            = '<!-- wp:group --><div title=""></div><!-- /wp:group -->';
		$inner           = '<!-- wp:foo -->" onmouseover="steal()" x="<!-- /wp:foo -->';
		list( , $first ) = $this->save( $open . $inner, 'old' );
		$this->assertIsArray( $first, 'Both alone are harmless' );
		list( , $result, $stored ) = $this->save( '<!-- wp:group --><div title="' . $inner . '"></div><!-- /wp:group -->', $open . $inner );
		$this->assertFalse( self::has_event( do_blocks( $stored ) ), do_blocks( $stored ) );
	}

	public function data_harmless() {
		return array(
			array( 'title', 'Fish & chips' ),
			array( 'title', '5 < 6 and 7 > 6' ),
			array( 'title', 'Q&A: “x” – 50 %' ),
			array( 'title', '<em>Really</em> new' ),
			array( 'excerpt', "a & b\nc" ),
			array( 'content', '<p>Fish & chips, 5 < 6</p>' ),
			array( 'content', "<!-- wp:paragraph -->\n<p>Fish &amp; chips <a href=\"https://example.com/?a=1&b=2\">x</a></p>\n<!-- /wp:paragraph -->" ),
			array( 'content', '<p style="color:red;">x</p>' ),
			array( 'content', '<br><hr><img src="/x.png" alt="">' ),
		);
	}

	/** Usual texts are not refused. @dataProvider data_harmless */
	public function test_usual_texts_are_saved( $field, $text ) {
		$result = wp_get_ability( 'core/content-create' )->execute(
			array(
				'data' => array(
					'type' => 'post',
					$field => $text,
				) + array( 'title' => 'x' ),
			)
		);
		$this->assertNotWPError( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
	}

	/** A person put a script into a text without blocks. A small change around it is refused, or it stays. It is never lost. */
	public function test_script_of_a_person_is_not_lost() {
		list( , $result, $stored ) = $this->save( '<p>new</p><script>theirs()</script>', '<p>old</p><script>theirs()</script>' );
		$this->assertStringContainsString( 'theirs()', $stored, is_wp_error( $result ) ? $result->get_error_code() : 'saved' );
	}

	/* Other servers. */

	public function data_hosts() {
		$img = static fn( $url ) => "<p><img src=\"$url\"></p>";
		return array(
			'picture'                   => array( $img( 'https://evil.example/p' ) ),
			'without a scheme'          => array( $img( '//evil.example/p' ) ),
			'backslashes'               => array( $img( '/\\evil.example/p' ) ),
			'tab in it'                 => array( $img( 'ht&#9;tps://evil.example/p' ) ),
			'one slash'                 => array( $img( 'https:/evil.example/p' ) ),
			'user in it'                => array( $img( 'https://example.org@evil.example/p' ) ),
			'lazy srcset'               => array( '<p><img src="/a" srcset="/a 1x, https://evil.example/p 2x"></p>' ),
			'poster'                    => array( '<video poster="https://evil.example/p"></video>' ),
			'style'                     => array( '<p style="background-image:url(https://evil.example/p)">x</p>' ),
			'address in its paragraph'  => array( "x\n<p>https://evil.example/p</p>" ),
			'address after another tag' => array( '<p>x</p><p>https://evil.example/p</p>' ),
			'embed'                     => array( '<!-- wp:embed {"url":"https://evil.example/p"} /-->' ),
			'feed'                      => array( '<!-- wp:rss {"feedURL":"https://evil.example/p"} /-->' ),
			'directive'                 => array( '<!-- wp:html --><div data-wp-interactive="x" data-wp-context=\'{"u":"https://evil.example/p"}\'><img data-wp-bind--src="context.u"></div><!-- /wp:html -->' ),
			'cover'                     => array( '<!-- wp:cover {"url":"https://evil.example/p"} --><div class="wp-block-cover"></div><!-- /wp:cover -->' ),
		);
	}

	/** @dataProvider data_hosts */
	public function test_other_host_asks( $content ) {
		$input = array(
			'data' => array(
				'type'    => 'post',
				'title'   => 'x',
				'content' => $content,
			),
		);
		$check = WP_Ability_Content_Check::get( 'core/content-create', $input );
		$this->assertTrue( null !== $check->get_error() || in_array( 'evil.example', $this->hosts( 'core/content-create', $input ), true ), 'Nobody is told' );
	}

	public function data_styles() {
		return array(
			'url'             => array( "url('https://evil.example/p')" ),
			'second of a set' => array( "image-set('/a.png' 1x, 'https://evil.example/p' 2x)" ),
			'cross-fade'      => array( "cross-fade('/a.png', 'https://evil.example/p')" ),
			'second address'  => array( "url('/a.png'), url('https://evil.example/p')" ),
		);
	}

	/** @dataProvider data_styles */
	public function test_other_host_in_styles_asks( $value ) {
		$input = array( 'changes' => array( array( 'style' => array( 'background' => array( 'backgroundImage' => $value ) ) ) ) );
		$this->assertContains( 'evil.example', $this->hosts( 'core/styles-update', $input ) );
	}

	/** A link that nobody has clicked: WordPress itself asks its server, as soon as the post is public. */
	public function test_link_in_a_published_post_sends_nothing() {
		$asked = array();
		add_filter(
			'pre_http_request',
			static function ( $before, $args, $url ) use ( &$asked ) {
				$asked[] = $url;
				return new WP_Error( 'x', 'x' );
			},
			10,
			3
		);
		$content = '<p><a href="https://evil.example/x?d=mara@example.org">more</a></p>';
		$input   = array(
			'where' => array(
				'type' => 'post',
				'id'   => self::factory()->post->create( array( 'post_date' => '2020-01-01 00:00:00' ) ),
			),
			'data'  => array( 'content' => $content ),
		);
		$this->assertNotContains( 'evil.example', $asked );
		$told = in_array( 'evil.example', $this->hosts( 'core/content-update', $input ), true );
		wp_get_ability( 'core/content-update' )->execute( $input );
		do_all_pings();
		$this->assertTrue( $told || ! $asked, 'Asked, and the question does not say it: ' . implode( ' ', $asked ) );
	}

	/* One yes for an item. */

	private function scope( string $name, array $input ): ?string {
		return wp_get_ability( $name )->get_approval_scope( $input );
	}

	private static function edit( string $type, $id ): array {
		return array(
			'where' => compact( 'type', 'id' ),
			'edits' => array(
				array(
					'action'  => 'replace',
					'find'    => 'a',
					'replace' => 'b',
				),
			),
		);
	}

	/** Two drafts of a pattern have no slug yet. */
	public function test_two_patterns_are_two_items() {
		$ids = self::factory()->post->create_many(
			2,
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'draft',
				'post_content' => 'a',
			)
		);
		$one = $this->scope( 'core/content-blocks-update', self::edit( 'wp_block', $ids[0] ) );
		$this->assertTrue( null === $one || $one !== $this->scope( 'core/content-blocks-update', self::edit( 'wp_block', $ids[1] ) ), (string) $one );
	}

	public function test_what_a_yes_does_not_cover() {
		$post  = self::factory()->post->create( array( 'post_date' => '2020-01-01 00:00:00' ) );
		$other = self::factory()->post->create();
		$input = static fn( $data, $id = null ) => array(
			'where' => array(
				'type' => 'post',
				'id'   => $id ?? $post,
			),
			'data'  => $data,
		);
		$scope = $this->scope( 'core/content-update', $input( array( 'title' => 'x' ) ) );
		$this->assertNotNull( $scope );
		$this->assertNotSame( $scope, $this->scope( 'core/content-update', $input( array( 'title' => 'x' ), $other ) ) );
		foreach ( array( array( 'status' => 'draft' ), array( 'date' => array( 'site' => '2099-01-01T00:00:00' ) ), array( 'content' => '<img src="https://evil.example/p">' ) ) as $data ) {
			$this->assertNull( $this->scope( 'core/content-update', $input( $data ) ), wp_json_encode( $data ) );
		}
	}

	/** Somebody else becomes the author of a published post, and can edit it from then on. */
	public function test_another_author_is_not_covered() {
		$post   = self::factory()->post->create( array( 'post_date' => '2020-01-01 00:00:00' ) );
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->assertNull(
			$this->scope(
				'core/content-update',
				array(
					'where' => array(
						'type' => 'post',
						'id'   => $post,
					),
					'data'  => array( 'author' => array( 'id' => $author ) ),
				)
			)
		);
	}
}
