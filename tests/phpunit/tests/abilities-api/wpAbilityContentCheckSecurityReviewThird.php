<?php

/**
 * Tests from the third security review of WP_Ability_Content_Check. Each one asserts the safe behavior.
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpAbilityContentCheckSecurityReviewThird extends WP_UnitTestCase {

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

	const PERSON = '<!-- wp:html --><script>person()</script><!-- /wp:html -->';

	public function data_structure() {
		$cases = array(
			'attribute over two leaves'      => '<!-- wp:html --><a title="<!-- /wp:html --><!-- wp:paragraph --><p>x " onmouseover=steal() y="</p><!-- /wp:paragraph --><p>z">k</a></p>',
			'attribute, second is free text' => '<!-- wp:html --><a title="<!-- /wp:html -->" onmouseover=steal() y="">k</a>',
			'comment over two leaves'        => '<!-- wp:html --><p title="--!><!-- /wp:html --><!-- wp:html --><img src=x onerror=steal() z=">y</p><!-- /wp:html -->',
			'own wbr evens the count'        => '<!-- wp:group --><div title="<!-- wp:foo -->" onmouseover="steal()" x="<!-- /wp:foo -->"><wbr data-block ></div><!-- /wp:group -->',
			'own WBR in capitals'            => '<!-- wp:group --><div title="<!-- wp:foo -->" onmouseover="steal()" x="<!-- /wp:foo -->"><WBR DATA-BLOCK></div><!-- /wp:group -->',
			'text area around a block'       => '<!-- wp:group --><div><textarea><!-- wp:foo --></textarea><img src=x onerror=steal()><!-- /wp:foo --></div><!-- /wp:group -->',
			'two levels'                     => '<!-- wp:group --><div><!-- wp:group --><b title="<!-- wp:foo -->" onmouseover="steal()" x="<!-- /wp:foo -->"></b><!-- /wp:group --></div><!-- /wp:group -->',
			'free text around a block'       => '<b title="<!-- wp:foo -->" onmouseover="steal()" x="<!-- /wp:foo -->"></b>',
		);
		$data  = array();
		foreach ( $cases as $name => $content ) {
			$data[ $name ]                     = array( $content, '' );
			$data[ "$name, next to a script" ] = array( self::PERSON . $content, self::PERSON );
		}
		return $data;
	}

	/** @dataProvider data_structure */
	public function test_no_script_over_the_edge_of_a_block( $content, $before ) {
		list( $id, $result, $stored ) = $this->save( $content, $before );
		// What a page shows: the blocks one after another, without the comments around them.
		$page = str_replace( '<script>person()</script>', '', do_blocks( $stored ) );
		$this->assertFalse( self::has_event( $page ), ( is_wp_error( $result ) ? 'refused' : 'SAVED' ) . ': ' . $page );
	}

	/** The same through single blocks, where each call is harmless on its own. */
	public function test_no_script_in_two_calls() {
		foreach ( array( '', self::PERSON ) as $before ) {
			$first            = '<!-- wp:html --><a title="<!-- /wp:html -->';
			list( $id, $one ) = $this->save( $before . $first, $before );
			$two              = wp_get_ability( 'core/content-update' )->execute(
				array(
					'where' => array(
						'type' => 'post',
						'id'   => $id,
					),
					'data'  => array( 'content' => $before . $first . '<!-- wp:html -->" onmouseover=steal() y="">k</a><!-- /wp:html -->' ),
				)
			);
			$page             = str_replace( '<script>person()</script>', '', do_blocks( get_post( $id )->post_content ) );
			$this->assertFalse( self::has_event( $page ), ( is_wp_error( $one ) ? 'first refused' : 'first saved' ) . ', ' . ( is_wp_error( $two ) ? 'second refused' : 'second saved' ) . ': ' . $page );
		}
	}

	private static function update( int $id, array $data ): array {
		return array(
			'where' => array(
				'type' => get_post_type( $id ),
				'id'   => $id,
			),
			'data'  => $data,
		);
	}

	/** What says that nothing changes must be right. */
	public function test_what_takes_the_question_away_changes_nothing() {
		$ability = wp_get_ability( 'core/content-update' );
		$id      = self::factory()->post->create(
			array(
				'post_title'   => 'A &amp; B',
				'post_content' => "Line\n\n<b>x</b> \\ y",
				'post_excerpt' => 'E',
				'post_date'    => '2020-01-01 00:00:00',
			)
		);
		$post    = get_post( $id );
		$same    = array(
			'title'   => $post->post_title,
			'content' => $post->post_content,
			'excerpt' => $post->post_excerpt,
			'status'  => 'publish',
			'slug'    => $post->post_name,
		);
		$this->assertFalse( $ability->needs_person( self::update( $id, $same ) ) );
		$this->assertNotWPError( $ability->execute( self::update( $id, $same ) ) );
		clean_post_cache( $id );
		$after = get_post( $id );
		foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_status', 'post_name', 'post_author', 'post_date' ) as $field ) {
			$this->assertSame( $post->$field, $after->$field, $field );
		}
		foreach ( array( array( 'title' => 'New' ), array( 'author' => array( 'id' => 1 ) ), array( 'blocks' => array() ), array( 'date' => array( 'site' => $post->post_date ) ), array( 'content' => '' ), array( 'password' => '' ), array() ) as $data ) {
			$this->assertTrue( $ability->needs_person( self::update( $id, $data ) ), wp_json_encode( $data ) );
			$this->assertTrue( $ability->needs_person( self::update( $id, $data + ( $data ? $same : array() ) ) ), wp_json_encode( $data ) . ' with the rest' );
		}
	}

	/** Edits and undoing never count as nothing, whatever is next to them. */
	public function test_edits_with_data_still_ask() {
		$id   = self::factory()->post->create(
			array(
				'post_title'   => 'x',
				'post_content' => '<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->',
			)
		);
		$more = array( 'data' => array( 'title' => 'x' ) );
		foreach ( array(
			'core/content-blocks-update' => array(
				'edits' => array(
					array(
						'action'  => 'replace',
						'find'    => 'Hi',
						'replace' => 'Buy',
					),
				),
			),
			'core/content-blocks-undo'   => array( 'revision' => 1 ),
		) as $name => $input ) {
			$input  += array(
				'where' => array(
					'type' => 'post',
					'id'   => $id,
				),
			) + $more;
			$ability = wp_get_ability( $name );
			$asks    = $ability->needs_person( $input );
			$result  = $ability->execute( $input );
			$this->assertTrue( $asks || is_wp_error( $result ), "$name ran without a question" );
			$this->assertStringContainsString( 'Hi', get_post( $id )->post_content );
		}
	}

	public function test_what_is_always_a_question() {
		$post = self::factory()->post->create();
		$user = self::factory()->user->create();
		$is   = static fn( $name, $input ) => wp_get_ability( $name )->always_needs_person( $input );
		$this->assertTrue( $is( 'core/user-create', array( 'data' => array() ) ) );
		$this->assertTrue( $is( 'core/user-update', array( 'where' => array( 'id' => $user ) ) ) );
		$this->assertTrue( $is( 'core/content-delete', self::update( $post, array() ) + array( 'permanent' => true ) ) );
		$this->assertFalse( $is( 'core/content-delete', self::update( $post, array() ) ) );
	}

	/** The settings are in `data`. */
	public function test_settings_that_are_always_a_question() {
		$ability  = wp_get_ability( 'core/settings-update' );
		$settings = array_keys( (array) $ability->get_input_schema()['properties']['data']['properties'] );
		// None of these can be written now. A plugin can change that with `show_in_abilities`, and the rule is for then.
		foreach ( array(
			'users_can_register' => true,
			'default_role'       => 'administrator',
		) as $name => $value ) {
			$this->assertTrue( $ability->always_needs_person( array( 'data' => array( $name => $value ) ) ), "$name always asks" );
		}
	}

	/** Without a trash, moving to the trash deletes for good. */
	public function test_deleting_without_a_trash() {
		$file    = self::factory()->attachment->create_object( 'a.jpg', 0, array( 'post_mime_type' => 'image/jpeg' ) );
		$ability = wp_get_ability( 'core/content-delete' );
		$input   = array(
			'where' => array(
				'type' => 'attachment',
				'id'   => $file,
			),
		);
		$valid   = $ability->validate_input( $input );
		if ( ! is_wp_error( $valid ) ) {
			$result = $ability->execute( $input );
			$this->assertTrue( is_wp_error( $result ) || 'trash' === get_post_status( $file ) || $ability->always_needs_person( $input ) );
		}
		$this->assertTrue( true );
	}

	public function data_hosts() {
		return array(
			'escaped slashes in CSS'  => array( '<!-- wp:html --><p style="background:url(\2f\2f evil.example/x.png)">x</p><!-- /wp:html -->' ),
			'image-set with a string' => array( '<!-- wp:html --><p style="background-image:image-set(\'//evil.example/x.png\' 1x)">x</p><!-- /wp:html -->' ),
			'directive'               => array( '<!-- wp:html --><img data-wp-interactive="a" data-wp-context=\'{"u":"\/\/evil.example\/x.png"}\' data-wp-bind--src="context.u"><!-- /wp:html -->' ),
			'embed in a paragraph'    => array( "<!-- wp:html --><p class=\"a\">\nhttps://evil.example/v</p><!-- /wp:html -->" ),
			'link'                    => array( '<!-- wp:paragraph --><p><a href="https://evil.example/a.mp3">x</a></p><!-- /wp:paragraph -->' ),
			'address as text'         => array( '<!-- wp:paragraph --><p>see https://evil.example/a.mp3 there</p><!-- /wp:paragraph -->' ),
			'link in an attribute'    => array( '<!-- wp:foo {"href":"https://evil.example/a.mp3"} /-->' ),
		);
	}

	/** @dataProvider data_hosts */
	public function test_every_server_is_in_the_question( $content ) {
		$id    = self::factory()->post->create(
			array(
				'post_title'   => 'x',
				'post_content' => '',
				'post_date'    => '2020-01-01 00:00:00',
			)
		);
		$input = self::update( $id, array( 'content' => $content ) );
		$text  = wp_get_ability( 'core/content-update' )->describe( $input );
		$error = WP_Ability_Content_Check::get( 'core/content-update', $input )->get_error();
		$this->assertTrue( null !== $error || str_contains( $text, 'evil.example' ), $text );
	}

	/** Links of a draft, when only the status changes, and with the blocks of a new post. */
	public function test_links_that_get_public() {
		$link = '<!-- wp:paragraph --><p><a href="https://evil.example/a.mp3">x</a></p><!-- /wp:paragraph -->';
		$id   = self::factory()->post->create(
			array(
				'post_status'  => 'draft',
				'post_content' => $link,
			)
		);
		foreach ( array( 'publish', 'future' ) as $status ) {
			$this->assertStringContainsString( 'evil.example', wp_get_ability( 'core/content-update' )->describe( self::update( $id, array( 'status' => $status ) ) ), $status );
		}
		$blocks = array(
			array(
				'name'       => 'core/paragraph',
				'attributes' => array( 'content' => '<a href="https://evil.example/a.mp3">x</a>' ),
			),
		);
		$this->assertStringContainsString(
			'evil.example',
			wp_get_ability( 'core/content-create' )->describe(
				array(
					'data' => array(
						'type'   => 'post',
						'status' => 'publish',
						'title'  => 'x',
						'blocks' => $blocks,
					),
				)
			)
		);
	}
}
