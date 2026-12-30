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
	 * An ability that saves a text has to be in WP_Ability_Content_Check::ABILITIES. Add another one to the list here, and
	 * say why nothing in it can be unsafe.
	 */
	public function test_every_ability_of_core_that_changes_something_checks_its_texts() {
		$others  = array(
			// They save nothing.
			'core/block-markup-create',
			'core/block-markup-validate',
			// Only what was there before.
			'core/change-undo',
			'core/content-blocks-undo',
			// They have no texts.
			'core/content-delete',
			'core/term-delete',
			'core/user-delete',
			'core/content-update-many',
			// It publishes what somebody has saved before.
			'core/content-approve',
			// WordPress filters these texts for everybody.
			'core/term-create',
			'core/term-update',
			'core/user-create',
			'core/user-update',
			'core/settings-update',
			// It is a text without any HTML.
			'core/gap-record',
			// It refuses HTML, shortcodes and addresses in the new value.
			'core/value-update',
		);
		$missing = array();
		foreach ( wp_get_abilities() as $ability ) {
			$name = $ability->get_name();
			if ( str_starts_with( $name, 'core/' ) && true !== $ability->get_meta_item( 'annotations' )['readonly'] && ! in_array( $name, array_merge( $others, WP_Ability_Content_Check::ABILITIES ), true ) ) {
				$missing[] = $name;
			}
		}
		$this->assertSame( array(), $missing );
	}

	/**
	 * The list above says that WordPress filters these for everybody.
	 */
	public function test_other_texts_are_filtered_for_administrators() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		is_multisite() && grant_super_admin( $user );
		kses_init();
		$html = '<b>x</b><script>steal()</script><img src=x onerror=steal()>';

		$term = wp_insert_term( $html . 'a', 'category', array( 'description' => $html ) );
		$this->assertDoesNotMatchRegularExpression( '/<script|onerror/', get_term( $term['term_id'] )->name . get_term( $term['term_id'] )->description );

		wp_update_user(
			array(
				'ID'           => $user,
				'description'  => $html,
				'display_name' => $html,
				'first_name'   => $html,
			)
		);
		$this->assertDoesNotMatchRegularExpression( '/<script|onerror/', get_userdata( $user )->description . get_userdata( $user )->display_name . get_userdata( $user )->first_name );

		update_option( 'blogname', $html );
		update_option( 'blogdescription', $html );
		$this->assertDoesNotMatchRegularExpression( '/<script|<img/', get_option( 'blogname' ) . get_option( 'blogdescription' ) );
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
			'Do Something (data.name: “Mara”, data.roles: “administrator”, “x, notify: "Yes"”, notify: “No”)',
			$describe(
				array(
					'data'   => array(
						'name'  => 'Mara',
						'roles' => array( 'administrator', 'x, notify: “Yes”' ),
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
	 * With the ability itself, so that it is the same for an agent, an app and a script.
	 */
	public function test_an_ability_does_not_save_a_script_for_an_administrator() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		is_multisite() && grant_super_admin( $user );
		kses_init();
		$html  = "<!-- wp:html -->\n<script>mine( 555 )</script>\n<!-- /wp:html -->";
		$id    = self::factory()->post->create( array( 'post_content' => $html ) );
		$where = array(
			'where' => array(
				'type' => 'post',
				'id'   => $id,
			),
		);
		$write = $where + array( 'data' => array( 'content' => '<script>x</script>' ) );

		$result = wp_get_ability( 'core/content-update' )->execute( $write );
		$this->assertSame( 'unsafe_html', $result->get_error_code() );
		wp_get_ability( 'core/content-blocks-update' )->execute(
			$where + array(
				'edits' => array(
					array(
						'action'  => 'replace',
						'find'    => '555',
						'replace' => '666',
					),
				),
			)
		);
		$this->assertSame( $html, get_post( $id )->post_content, 'The script of a person stays as it is.' );

		// What a person has added stays when something else changes.
		$result = wp_get_ability( 'core/content-update' )->execute( $where + array( 'data' => array( 'content' => $html . 'New' ) ) );
		$this->assertNotWPError( $result );
		$this->assertStringContainsString( 'mine( 555 )', get_post( $id )->post_content );

		add_filter( 'wp_allow_unsafe_html_in_ability', '__return_true' );
		$this->assertNotWPError( wp_get_ability( 'core/content-update' )->execute( $write ) );
		$this->assertSame( '<script>x</script>', get_post( $id )->post_content );
	}

	public function test_the_parts_of_a_question() {
		$input = self::with_post(
			'publish',
			array(
				'title'   => "Winter\u{202E} menu",
				'slug'    => 'winter',
				'content' => 'See <a href="https://evil.example">this</a>',
				'foo'     => 'bar',
			)
		)();
		$parts = wp_get_ability( 'core/content-update' )->get_question_parts( $input );
		$this->assertSame( array( 'Change ', ', which visitors see?' ), $parts['question'] );
		$this->assertSame( array( 'posts', 'Summer menu' ), array( $parts['kind'], $parts['item'] ) );
		$this->assertSame( array( 'Title', 'Address', 'Content', '' ), array_column( $parts['changes'], 'label' ) );
		$this->assertSame( array( 'Summer menu', 'Winter menu' ), array( $parts['changes'][0]['from'], $parts['changes'][0]['to'] ) );
		$this->assertSame( 'foo: “bar”', $parts['changes'][3]['to'], 'Nothing is missing, also what nobody knows.' );
		$this->assertStringContainsString( 'evil.example', $parts['notes'] );

		$this->assertNull( wp_get_ability( 'core/settings-update' )->get_question_parts( array( 'data' => array( 'title' => 'x' ) ) ) );
	}

	/**
	 * A screen shows the parts in place of the sentence, so what is not in them is not seen.
	 *
	 * An ability that is new here needs an input that has everything. What is not in the parts needs a reason.
	 */
	public function test_every_value_of_an_input_is_in_the_parts() {
		$block   = '<!-- wp:paragraph --><p>Old words</p><!-- /wp:paragraph -->';
		$user    = self::factory()->user->create( array( 'display_name' => 'Ana Author' ) );
		$parents = self::factory()->post->create_many( 2, array( 'post_type' => 'page' ) );
		$post    = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => 'Summer menu',
				'post_content' => $block,
			)
		);
		wp_update_post(
			array(
				'ID'         => $parents[1],
				'post_title' => 'New parent',
			)
		);
		$where  = array(
			'type' => 'page',
			'id'   => $post,
		);
		$ref    = WP_Block_Markup::read( $block )[0]['ref'];
		$blocks = array(
			array(
				'name'       => 'core/list',
				'attributes' => array( 'ordered' => true ),
			),
		);
		// What each ability gets, and how it has to show.
		$cases = array(
			'core/content-update'        => array(
				'data' => array(
					'title'   => array( 'New title' ),
					'content' => array( 'New content' ),
					'excerpt' => array( 'New excerpt' ),
					'status'  => array( 'pending', 'Pending' ),
					'slug'    => array( 'new-address' ),
					'date'    => array( array( 'site' => '2015-03-04T05:06:07' ), '2015' ),
					'author'  => array( array( 'id' => $user ), 'Ana Author' ),
					'parent'  => array( $parents[1], 'New parent' ),
				),
			),
			'core/content-delete'        => array( 'permanent' => array( true, 'for good' ) ),
			'core/content-blocks-update' => array(
				'edits' => array(
					'action'           => array( 'insert' ),
					'ref'              => array( $ref, 'Old words' ),
					'attributes'       => array( array( 'align' => 'wide' ), 'wide' ),
					'can_lose_content' => array( true, 'can_lose_content' ),
					'blocks'           => array( $blocks, 'core/list' ),
					'to'               => array( $ref, 'Old words' ),
					'position'         => array( 'before' ),
					// These two are only for `replace`, see below.
					'find'             => array( 'Old', 'Old' ),
					'replace'          => array( 'Newer', 'Newer' ),
					// Nothing happens when the text is not there exactly this often.
					'count'            => array( 1, '' ),
				),
			),
		);
		// They are about the answer, and not about the site.
		$ignored = array( 'fields', 'where' );

		foreach ( wp_get_abilities() as $name => $ability ) {
			if ( ! str_starts_with( $name, 'core/' ) || ! $ability->needs_person( compact( 'where' ) ) ) {
				continue;
			}
			if ( ! isset( $cases[ $name ] ) ) {
				$this->assertNull( $ability->get_question_parts( compact( 'where' ) ), "$name has parts, so it needs a case here." );
				continue;
			}
			$input  = compact( 'where' );
			$shown  = array();
			$schema = $ability->get_input_schema()['properties'];
			$this->assertSame( array(), array_diff( array_keys( $schema ), array_keys( $cases[ $name ] ), $ignored ), $name );
			foreach ( $cases[ $name ] as $key => $values ) {
				if ( array_is_list( $values ) ) {
					list( $input[ $key ], $shown[] ) = $values;
					continue;
				}
				$properties = $schema[ $key ]['properties'] ?? $schema[ $key ]['items']['properties'];
				$this->assertSame( array(), array_diff( array_keys( $properties ), array_keys( $values ) ), "$name: $key" );
				$input[ $key ] = array_map( static fn( array $value ) => $value[0], $values );
				array_push( $shown, ...array_values( array_map( static fn( array $value ) => $value[1] ?? $value[0], $values ) ) );
			}
			if ( isset( $input['edits'] ) ) {
				$input['edits'] = array( $input['edits'], array( 'action' => 'replace' ) + $input['edits'] );
			}
			$parts = $ability->get_question_parts( $input );
			$this->assertStringContainsString( '“Summer menu” (Page)', $parts['heading'] );
			$text = wp_json_encode( $parts, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			foreach ( array_filter( $shown ) as $value ) {
				$this->assertStringContainsString( $value, $text, $name );
			}
		}
	}

	/**
	 * A plugin can return anything, and the screen shows it.
	 */
	public function test_the_parts_of_a_plugin_are_clean() {
		$get   = fn( array $more ) => $this->create(
			array(
				'describe_callback' => static fn(): array => array(
					'Move “Menu” to the archive? Its links stop working.',
					'Move',
					$more + array(
						'question' => array( 'Move ', ' to the archive?' ),
						'item'     => "Me\u{202E}nu",
					),
				),
			)
		)->get_question_parts();
		$parts = $get(
			array(
				'type'    => 'Post',
				'changes' => array( array( 'to' => "a\nb\u{202E}c" ) ),
				'notes'   => "x\u{202E}y",
			)
		);
		$this->assertSame( array( 'Move ', ' to the archive?' ), $parts['question'] );
		$this->assertSame( array( 'Me nu', 'x y' ), array( $parts['item'], $parts['notes'] ) );
		$this->assertSame(
			array(
				'label' => '',
				'from'  => '',
				'to'    => 'a b c',
			),
			$parts['changes'][0]
		);
		$this->assertNull( $get( array() ), 'The sentence says more.' );
		$this->assertNull( $get( array( 'notes' => array( 'x' ) ) ) );
		$this->assertNull( $get( array( 'changes' => array( 'x' ) ) ) );
		$this->assertNull( $get( array( 'changes' => array( array( 'to' => array() ) ) ) ) );
		$this->assertNull( $get( array( 'question' => 'Move?' ) ) );
	}

	/**
	 * What is different has to show, also at the end of a long text.
	 */
	public function test_the_difference_between_long_texts() {
		$long              = str_repeat( 'Lorem ipsum ', 50 );
		list( $from, $to ) = _wp_get_difference( $long . 'call 555 now ' . $long, $long . 'call 666 now ' . $long );
		$this->assertStringContainsString( 'call 555 now', $from );
		$this->assertStringContainsString( 'call 666 now', $to );
		$this->assertLessThan( 110, mb_strlen( $to ) );
		$this->assertSame( array( 'a', 'b' ), _wp_get_difference( ' a ', 'b' ) );
	}

	public function test_the_button_says_what_happens() {
		$post  = self::with_post( 'draft', array( 'status' => 'publish' ) )();
		$trash = array( 'where' => $post['where'] );
		$this->assertSame( 'Publish', wp_get_ability( 'core/content-update' )->get_button( $post ) );
		$this->assertSame( 'Move to trash', wp_get_ability( 'core/content-delete' )->get_button( $trash ) );
		$this->assertSame( 'Delete permanently', wp_get_ability( 'core/content-delete' )->get_button( $trash + array( 'permanent' => true ) ) );
		$this->assertSame( 'Allow', $this->create( array( 'describe_callback' => static fn() => 'Do it?' ) )->get_button() );
		$this->assertSame( 'Send', $this->create( array( 'describe_callback' => static fn() => array( 'Send it?', 'Send' ) ) )->get_button() );
	}

	public function test_only_reading_from_a_connected_service_needs_nobody() {
		$needs = fn( array $annotations ) => $this->create( array( 'needs_person' => 'connected' ), $annotations + array( 'open_world' => true ) )->needs_person();
		$this->assertFalse( $needs( array( 'readonly' => true ) ) );
		$this->assertTrue( $needs( array( 'readonly' => false ) ) );
		$this->assertTrue( $needs( array() ) );
	}

	/**
	 * A decision is only for one input, and not for the next call or another one inside of it.
	 */
	public function test_a_decision_is_for_one_input() {
		$seen    = array();
		$ability = null;
		$ability = $this->create(
			array(
				'input_schema'     => array( 'type' => 'integer' ),
				'execute_callback' => static function ( $depth ) use ( &$seen, &$ability ) {
					$seen[] = $ability->is_decided( $depth );
					if ( $depth ) {
						$ability->execute( $depth - 1 );
						$seen[] = $ability->is_decided( $depth );
					}
					return true;
				},
			)
		);
		$ability->execute_decided( 1 );
		$this->assertSame( array( true, false, true ), $seen );
		$this->assertFalse( $ability->is_decided( 1 ) );

		$seen = array();
		$this->assertWPError( $ability->execute_decided( 'x' ) );
		$ability->execute( 0 );
		$this->assertSame( array( false ), $seen, 'A call that was not valid leaves nothing behind.' );
	}

	/**
	 * @dataProvider data_always
	 */
	public function test_what_no_setting_can_allow( string $name, array $input, bool $expected ) {
		$this->assertTrue( wp_get_ability( $name )->needs_person( $input ) );
		$this->assertSame( $expected, wp_get_ability( $name )->always_needs_person( $input ) );
	}

	public function data_always(): array {
		return array(
			'new user'         => array( 'core/user-create', array( 'data' => array( 'username' => 'x' ) ), true ),
			'changed user'     => array( 'core/user-update', array( 'where' => array( 'id' => 1 ) ), true ),
			'deleted user'     => array( 'core/user-delete', array( 'where' => array( 'id' => 1 ) ), true ),
			'deleted for good' => array( 'core/content-delete', array( 'permanent' => true ), true ),
			'to the trash'     => array( 'core/content-delete', array(), false ),
			'deleted term'     => array( 'core/term-delete', array(), true ),
			'who can register' => array( 'core/settings-update', array( 'data' => array( 'users_can_register' => true ) ), true ),
			'title'            => array( 'core/settings-update', array( 'data' => array( 'title' => 'x' ) ), false ),
			'address'          => array( 'core/settings-update', array( 'data' => array( 'email' => 'x@example.org' ) ), true ),
			'site address'     => array( 'core/settings-update', array( 'data' => array( 'url' => 'https://evil.example' ) ), true ),
			'publish'          => array( 'core/content-create', array( 'data' => array( 'status' => 'publish' ) ), false ),
		);
	}

	public function test_marks_that_say_always() {
		$this->assertTrue( $this->create( array( 'needs_person' => 'always' ) )->always_needs_person() );
		$this->assertFalse( $this->create( array() )->always_needs_person() );
		$broken = $this->create(
			array(
				'needs_person' => static function () {
					throw new RuntimeException( 'x' );
				},
			)
		);
		$this->assertTrue( $broken->always_needs_person(), 'Nobody knows what it would do.' );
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
		$this->assertSame( "change:page:$page", wp_get_ability( 'core/content-update' )->get_approval_scope( $update( array( 'slug' => 'menu' ) ) ) );
		$this->assertNull( wp_get_ability( 'core/content-update' )->get_approval_scope( $update( array( 'slug' => 'food' ) ) ) );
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
						'content' => 'x',
					)
				),
				true,
				'Publish “Summer menu”? It gets: a new title “Buy pills”, new content.',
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
			'a file from another site'    => array( 'core/media-upload', static fn() => array( 'url' => 'https://example.org/a.jpg' ), true, 'Load “https://example.org/a.jpg”, and add it to the media library?' ),
			'texts of files'              => array(
				'core/media-update',
				static fn() => array(
					'items' => array(
						array(
							'id'       => 5,
							'alt_text' => 'x',
						),
					),
				),
				false,
				'Change files in the media library? 0.id: “5”, 0.alt_text: “x”',
			),
			'hide it'                     => array( 'core/content-update', self::with_post( 'publish', array( 'status' => 'draft' ) ), true, 'Hide “Summer menu” from visitors?' ),
			'hide it with a date'         => array( 'core/content-update', self::with_post( 'publish', array( 'date' => array( 'site' => '2099-05-01T10:00:00' ) ) ), true, 'Hide “Summer menu” from visitors until May 1, 2099 10:00 am?' ),
			'a new title'                 => array( 'core/content-update', self::with_post( 'publish', array( 'title' => 'x' ) ), true, 'Change “Summer menu”, which visitors see? It gets: a new title “x”.' ),
			'a password'                  => array( 'core/content-update', self::with_post( 'publish', array( 'password' => 'x' ) ), true, 'Show “Summer menu” only to visitors with a password?' ),
			'no password'                 => array( 'core/content-update', self::with_post( 'publish', array( 'password' => '' ) ), true, 'Show “Summer menu” to visitors without a password?' ),
			'a new term'                  => array( 'core/term-create', static fn() => array( 'data' => array( 'name' => 'Soup' ) ), false, 'Add the term “Soup”?' ),
			'the same status'             => array( 'core/content-update', self::with_post( 'publish', array( 'status' => 'publish' ) ), false, null ),
			'for review'                  => array( 'core/content-update', self::with_post( 'draft', array( 'status' => 'pending' ) ), false, 'Change “Summer menu”, which visitors do not see? It gets: the status “Pending”.' ),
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
				'Add a user who can log in to this site? username: “thief”, roles: “administrator”',
			),
			'another address of a user'   => array( 'core/user-update', $user( array( 'data' => array( 'email' => 'thief@example.org' ) ) ), true, null ),
			'blocks of a draft'           => array(
				'core/content-blocks-update',
				self::with_post(
					'draft',
					array(),
					array(
						'edits' => array(
							array(
								'action'  => 'replace',
								'find'    => '1',
								'replace' => '2',
							),
						),
					)
				),
				false,
				'Change “Summer menu” (Post), which visitors do not see? replace “1” with “2”',
			),
			'blocks'                      => array( 'core/content-blocks-update', self::with_post( 'publish' ), true, null ),
			'the look of the site'        => array( 'core/styles-update', static fn() => array(), true, null ),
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
