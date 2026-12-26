<?php

/**
 * Tests when an ability needs a person, and how the question reads.
 *
 * @group abilities-api
 *
 * @covers WP_Ability::needs_person
 * @covers WP_Ability::describe
 * @covers ::_wp_add_core_ability_questions
 * @covers ::_wp_describe_ability_input
 * @covers ::_wp_shorten_for_question
 */
class Tests_Abilities_API_WpAbilityQuestions extends WP_UnitTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		wp_get_abilities(); // Creates the registry, without those of core.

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

	private function create( array $args, array $annotations = array() ): WP_Ability {
		return new WP_Ability(
			'test/do',
			$args + array(
				'label'               => 'Do Something',
				'description'         => 'x',
				'category'            => 'site',
				'execute_callback'    => '__return_true',
				'permission_callback' => '__return_true',
				'meta'                => array( 'annotations' => $annotations ),
			)
		);
	}

	/**
	 * A new ability of WordPress has to say it. Add it to _wp_add_core_ability_questions().
	 */
	public function test_every_ability_of_core_that_changes_something_says_if_it_needs_a_person() {
		$property = new ReflectionProperty( WP_Ability::class, 'needs_person' );
		$missing  = array();
		foreach ( wp_get_abilities() as $ability ) {
			if ( str_starts_with( $ability->get_name(), 'core/' ) && true !== $ability->get_meta_item( 'annotations' )['readonly'] && null === $property->getValue( $ability ) ) {
				$missing[] = $ability->get_name();
			}
		}
		$this->assertSame( array(), $missing );
	}

	/**
	 * @dataProvider data_marks
	 */
	public function test_without_a_clear_no_a_person_decides( $needs, array $annotations, bool $expected ) {
		$this->assertSame( $expected, $this->create( null === $needs ? array() : array( 'needs_person' => $needs ), $annotations )->needs_person( array( 'x' => 1 ) ) );
	}

	public function data_marks(): array {
		return array(
			'nothing'                      => array( null, array(), true ),
			'not destructive'              => array( null, array( 'destructive' => false ), true ),
			'read-only'                    => array( null, array( 'readonly' => true ), false ),
			'read-only, from another site' => array(
				null,
				array(
					'readonly'   => true,
					'open_world' => true,
				),
				true,
			),
			'no, but to another site'      => array( false, array( 'open_world' => true ), true ),
			'no'                           => array( false, array( 'destructive' => true ), false ),
			'yes'                          => array( true, array( 'readonly' => true ), true ),
			'by input, no'                 => array( static fn( $input ) => 2 === $input['x'], array(), false ),
			'by input, yes'                => array( static fn( $input ) => 1 === $input['x'], array(), true ),
			'by input, nothing'            => array( static fn() => null, array(), true ),
			'by input, zero'               => array( static fn() => 0, array(), true ),
			'by input, broken'             => array(
				static function () {
					throw new RuntimeException( 'x' );
				},
				array(),
				true,
			),
		);
	}

	public function test_a_wrong_mark_is_an_error() {
		$this->expectException( InvalidArgumentException::class );
		$this->create( array( 'needs_person' => 'no' ) );
	}

	public function test_the_sentence_of_an_ability() {
		$this->assertSame( 'Send 5 emails?', $this->create( array( 'describe_callback' => static fn( $input ) => "Send $input\n\temails?\n" ) )->describe( 5 ) );
	}

	public function test_without_a_sentence_all_values_are_there() {
		$describe = fn( $input ) => $this->create( array() )->describe( $input );
		$this->assertSame( 'Do Something', $describe( null ) );
		$this->assertSame(
			'Do Something (data.name: “Mara”, data.roles.0: “administrator”, notify: “No”)',
			$describe(
				array(
					'data'   => array(
						'name'  => 'Mara',
						'roles' => array( 'administrator' ),
					),
					'notify' => false,
				)
			)
		);

		$broken = $this->create(
			array(
				'describe_callback' => static function () {
					throw new RuntimeException( 'x' );
				},
			)
		);
		$this->assertSame( 'Do Something (id: “5”)', $broken->describe( array( 'id' => 5 ) ) );
	}

	public function test_a_person_sees_what_is_really_there() {
		$describe = fn( $value ) => $this->create( array() )->describe( array( 'title' => $value ) );
		$this->assertSame( 'Do Something (title: “Hello <script src="x">”)', $describe( 'Hello <script src="x">' ) );
		$this->assertStringContainsString( 'Caf', $describe( "Caf\xE9 menu" ), 'Not empty, also when it is no valid text.' );
		$this->assertSame( 'Do Something (title: “a b”)', $describe( "a\u{202E}\u{200B}\n b" ) );
	}

	public function test_a_long_value_hides_no_other_one() {
		$text = $this->create( array() )->describe(
			array(
				'first_name' => str_repeat( 'x ', 5000 ) . "\n<script>",
				'role'       => 'administrator',
			)
		);
		$this->assertStringContainsString( 'role: “administrator”', $text );
		$this->assertLessThan( 200, mb_strlen( $text ) );

		$many = $this->create( array() )->describe( array_fill( 0, 100, 'x' ) );
		$this->assertStringContainsString( '70 more values', $many );
	}

	/**
	 * @dataProvider data_code
	 */
	public function test_code( $value, bool $expected, bool $is_style = false ) {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		is_multisite() && grant_super_admin( $user );
		$this->assertSame( $expected, _wp_has_code( $value, $is_style ) );
	}

	public function data_code(): array {
		return array(
			'text'                       => array( 'Fish & chips < 5 € [sic] <b class="x">x</b> <a href="https://example.org">x</a>', false ),
			'blocks'                     => array( '<!-- wp:paragraph {"style":{"color":{"text":"#fff"}}} --><p style="color:#fff">x</p><!-- /wp:paragraph -->', false ),
			'script'                     => array( 'x <SCRIPT>x', true ),
			'end of an element'          => array( 'x</style>x', true ),
			'half of a tag'              => array( 'x <scr', true ),
			'start of a tag'             => array( 'x <', true ),
			'event'                      => array( '<img src=x onerror=x()>', true ),
			'link'                       => array( '<a href="java&#10;script:x()">x</a>', true ),
			'link in an attribute'       => array( array( 'attributes' => array( 'url' => ' javascript:x()' ) ), true ),
			'shortcode'                  => array( 'x [gallery ids="1"] x', true ),
			'block with a shortcode'     => array( array( array( 'innerBlocks' => array( array( 'name' => 'core/shortcode' ) ) ) ), true ),
			'script in a block comment'  => array( '<!-- wp:x/y {"label":"\\u003cscript\\u003ex"} /-->', true ),
			'the same in an inner block' => array( '<!-- wp:group --><div><!-- wp:x/y {"label":"\\u003cscript\\u003ex"} /--></div><!-- /wp:group -->', true ),
			'CSS of a block'             => array( array( 'style' => array( 'css' => 'color: red' ) ), true ),
			'object'                     => array( (object) array( 'x' => (object) array( 'y' => '<form>' ) ), true ),
			'color'                      => array( array( 'color' => array( 'text' => 'var:preset|color|contrast' ) ), false, true ),
			'gradient'                   => array( 'linear-gradient(135deg, rgb(0 0 0 / 50%) 0%, #fff 100%)', false, true ),
			'address in a style'         => array( 'URL (https://example.org)', true, true ),
			'escaped address in a style' => array( 'u\\72l(https://example.org)', true, true ),
			'another rule'               => array( 'red}body{color:red', true, true ),
		);
	}

	/**
	 * WordPress removes scripts of people who may not use them, but not shortcodes.
	 */
	public function test_code_of_somebody_who_may_not_use_all_html() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertFalse( _wp_has_code( '<script>x</script>' ) );
		$this->assertTrue( _wp_has_code( '[gallery]' ) );
	}

	public function test_a_page_with_another_address_loses_its_links() {
		$page   = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Menu',
				'post_name'  => 'menu',
			)
		);
		$update = static fn( array $data ) => array(
			'where' => array(
				'type' => 'page',
				'id'   => $page,
			),
			'data'  => $data,
		);
		$this->assertTrue( wp_get_ability( 'core/content-update' )->needs_person( $update( array( 'slug' => 'food' ) ) ) );
		$this->assertFalse( wp_get_ability( 'core/content-update' )->needs_person( $update( array( 'slug' => 'menu' ) ) ) );
		$this->assertTrue( wp_get_ability( 'core/content-update' )->needs_person( $update( array( 'parent' => 5 ) ) ) );
		$this->assertSame( 'Change the address of “Menu”? Links to the old one stop working. It gets: the address “food”.', wp_get_ability( 'core/content-update' )->describe( $update( array( 'slug' => 'food' ) ) ) );
	}

	public function test_only_the_first_description_of_a_term_needs_no_question() {
		$ability = wp_get_ability( 'core/term-update' );
		$update  = static fn( string $before, array $data ) => array(
			'where' => array( 'id' => self::factory()->category->create( array( 'description' => $before ) ) ),
			'data'  => $data,
		);
		$this->assertFalse( $ability->needs_person( $update( '', array( 'description' => 'x' ) ) ) );
		$this->assertTrue( $ability->needs_person( $update( 'Old', array( 'description' => 'x' ) ) ) );
		$this->assertTrue( $ability->needs_person( $update( '', array( 'name' => 'x' ) ) ) );
	}

	/**
	 * @dataProvider data_core
	 */
	public function test_abilities_of_core( string $name, callable $get_input, bool $needs, ?string $expected ) {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		is_multisite() && grant_super_admin( $user );
		$input   = $get_input();
		$ability = wp_get_ability( $name );
		$this->assertSame( $needs, $ability->needs_person( $input ) );
		if ( null !== $expected ) {
			$this->assertSame( $expected, $ability->describe( $input ) );
		}
	}

	/**
	 * Returns a function that creates a post, and returns an input about it. Data providers run before there is a database.
	 */
	private static function with_post( string $status, array $data = array(), array $more = array() ): callable {
		return static function () use ( $status, $data, $more ) {
			$input = array(
				'where' => array(
					'type' => 'post',
					'id'   => self::factory()->post->create(
						array(
							'post_title'  => 'Summer menu',
							'post_status' => $status,
							'post_date'   => '2020-01-01 00:00:00',
						)
					),
				),
			);
			if ( $data ) {
				$input['data'] = $data;
			}
			return $input + $more;
		};
	}

	public function data_core(): array {
		$user = static fn( array $more ) => static fn() => array(
			'where' => array(
				'id' => self::factory()->user->create(
					array(
						'user_login'   => 'mara' . wp_rand(),
						'display_name' => 'Mara',
					)
				),
			),
		) + $more;

		return array(
			'publish a new post'          => array(
				'core/content-create',
				static fn() => array(
					'data' => array(
						'type'   => 'post',
						'title'  => 'Buy this',
						'status' => 'publish',
					),
				),
				true,
				'Publish “Buy this”?',
			),
			'a new draft'                 => array( 'core/content-create', static fn() => array( 'data' => array( 'title' => 'x' ) ), false, 'Add the draft “x”?' ),
			'publish a draft'             => array( 'core/content-update', self::with_post( 'draft', array( 'status' => 'publish' ) ), true, 'Publish “Summer menu”?' ),
			'publish it later'            => array(
				'core/content-update',
				self::with_post(
					'draft',
					array(
						'status' => 'future',
						'date'   => array( 'site' => '2099-05-01T10:00:00' ),
					)
				),
				true,
				'Publish “Summer menu” on May 1, 2099 10:00 am?',
			),
			'publish something else'      => array(
				'core/content-update',
				self::with_post(
					'draft',
					array(
						'status'  => 'publish',
						'title'   => 'Buy pills',
						'content' => 'x <script>',
					)
				),
				true,
				'Publish “Summer menu”? It gets: a new title “Buy pills”, new content. There is code in it that runs for everybody who opens it.',
			),
			'publish it with an old date' => array(
				'core/content-update',
				self::with_post(
					'draft',
					array(
						'status' => 'future',
						'date'   => array( 'gmt' => '2020-05-01T10:00:00' ),
					)
				),
				true,
				'Publish “Summer menu”? It gets: the date May 1, 2020 10:00 am.',
			),
			'hide it, with a date'        => array(
				'core/content-update',
				self::with_post(
					'publish',
					array(
						'status' => 'draft',
						'date'   => array( 'site' => '2099-05-01T10:00:00' ),
					)
				),
				true,
				'Hide “Summer menu” from visitors? It gets: the date May 1, 2099 10:00 am.',
			),
			'code in what is public'      => array( 'core/content-update', self::with_post( 'publish', array( 'content' => '<b onclick="x()">' ) ), true, 'Add code to “Summer menu” that runs for everybody who opens it? It gets: new content.' ),
			'code in a draft'             => array(
				'core/content-create',
				static fn() => array(
					'data' => array(
						'title'   => 'x',
						'content' => '<iframe srcdoc="x">',
					),
				),
				true,
				'Add code to “x” that runs for everybody who opens it?',
			),
			'code in a block'             => array(
				'core/content-blocks-update',
				self::with_post(
					'publish',
					array(),
					array(
						'edits' => array(
							array(
								'action'  => 'replace',
								'find'    => 'x',
								'replace' => '<script>x()</script>',
							),
						),
					)
				),
				true,
				'Add code to “Summer menu” that runs for everybody who opens it?',
			),
			'code in styles'              => array(
				'core/styles-update',
				static fn() => array(
					'tokens' => array(
						array(
							'type'  => 'color',
							'slug'  => 'x',
							'value' => 'red;}body{',
						),
					),
				),
				true,
				null,
			),
			'a file from another site'    => array( 'core/media-upload', static fn() => array( 'url' => 'https://example.org/a.jpg' ), true, 'Load “https://example.org/a.jpg”, and add it to the media library?' ),
			'texts of files'              => array(
				'core/media-update',
				static fn() => array(
					'items' => array(
						array(
							'id'       => self::factory()->post->create( array( 'post_title' => 'Teapot' ) ),
							'alt_text' => 'x',
						),
					),
				),
				false,
				'Change 1 file in the media library? “Teapot”',
			),
			'hide it'                     => array( 'core/content-update', self::with_post( 'publish', array( 'status' => 'draft' ) ), true, 'Hide “Summer menu” from visitors?' ),
			'hide it with a date'         => array( 'core/content-update', self::with_post( 'publish', array( 'date' => array( 'site' => '2099-05-01T10:00:00' ) ) ), true, 'Hide “Summer menu” from visitors until May 1, 2099 10:00 am?' ),
			'a new title'                 => array( 'core/content-update', self::with_post( 'publish', array( 'title' => 'x' ) ), false, 'Change “Summer menu”, which visitors see? It gets: a new title “x”.' ),
			'a password'                  => array( 'core/content-update', self::with_post( 'publish', array( 'password' => 'x' ) ), true, 'Show “Summer menu” only to visitors with a password?' ),
			'no password'                 => array( 'core/content-update', self::with_post( 'publish', array( 'password' => '' ) ), true, 'Show “Summer menu” to visitors without a password?' ),
			'a new term'                  => array( 'core/term-create', static fn() => array( 'data' => array( 'name' => 'Soup' ) ), false, 'Add the term “Soup”?' ),
			'the same status'             => array( 'core/content-update', self::with_post( 'publish', array( 'status' => 'publish' ) ), false, null ),
			'for review'                  => array( 'core/content-update', self::with_post( 'draft', array( 'status' => 'pending' ) ), false, 'Change “Summer menu”, which visitors do not see?' ),
			'to the trash'                => array( 'core/content-delete', self::with_post( 'draft' ), true, 'Move “Summer menu” to the trash?' ),
			'for good'                    => array( 'core/content-delete', self::with_post( 'draft', array(), array( 'permanent' => true ) ), true, 'Delete “Summer menu” for good?' ),
			'an item that is not there'   => array( 'core/content-delete', static fn() => array( 'nonsense' => 1 ), true, null ),
			'a new administrator'         => array(
				'core/user-create',
				static fn() => array(
					'data' => array(
						'username' => 'thief',
						'roles'    => array( 'administrator' ),
					),
				),
				true,
				'Add a user who can log in to this site? username: “thief”, roles.0: “administrator”',
			),
			'another address of a user'   => array( 'core/user-update', $user( array( 'data' => array( 'email' => 'thief@example.org' ) ) ), true, null ),
			'blocks'                      => array( 'core/content-blocks-update', self::with_post( 'publish' ), false, null ),
			'the look of the site'        => array( 'core/styles-update', static fn() => array(), false, null ),
			'settings'                    => array( 'core/settings-update', static fn() => array( 'title' => 'x' ), true, null ),
			'an input that is no array'   => array( 'core/content-update', static fn() => 'x', false, null ),
		);
	}

	public function test_a_question_about_a_user_has_the_name_and_what_changes() {
		$user = self::factory()->user->create(
			array(
				'user_login'   => 'mara',
				'display_name' => 'Mara B.',
			)
		);
		$text = wp_get_ability( 'core/user-update' )->describe(
			array(
				'where' => array( 'id' => $user ),
				'data'  => array(
					'name'  => str_repeat( 'x', 500 ),
					'email' => 'thief@example.org',
				),
			)
		);
		$this->assertStringContainsString( '“Mara B.” (login name: mara)', $text );
		$this->assertStringContainsString( 'email: “thief@example.org”', $text );
	}
}
