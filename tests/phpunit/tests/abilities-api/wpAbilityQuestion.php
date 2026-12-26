<?php

/**
 * Tests the question that a person reads before an app adds a user, deletes for good, or does what a plugin says is as important.
 *
 * @group abilities-api
 *
 * @covers WP_Ability_Question
 */
class Tests_Abilities_API_WpAbilityQuestion extends WP_UnitTestCase {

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

	/**
	 * Returns the parts, with the question as one text and the changes by their label.
	 *
	 * @param string|WP_Ability $ability The ability.
	 * @param mixed             $input   The input.
	 * @return array The parts.
	 */
	private function get( $ability, $input ): array {
		$parts = WP_Ability_Question::get( is_string( $ability ) ? wp_get_ability( $ability ) : $ability, $input );

		$parts['text']    = $parts['question'][0] . $parts['item'] . $parts['question'][1];
		$parts['changes'] = array_column( $parts['changes'], null, 'label' );
		return $parts;
	}

	private function create( array $args ): WP_Ability {
		return new WP_Ability(
			'test/do',
			$args + array(
				'label'               => 'Send Newsletter',
				'description'         => 'x',
				'category'            => 'site',
				'execute_callback'    => '__return_true',
				'permission_callback' => '__return_true',
			)
		);
	}

	public function test_a_new_user() {
		$data  = array(
			'username' => 'mara3054',
			'email'    => 'mara@example.com',
			'roles'    => array( 'editor' ),
		);
		$parts = $this->get( 'core/user-create', array( 'data' => $data ) );
		$this->assertSame( 'Add mara3054 as Editor?', $parts['text'] );
		$this->assertSame( 'mara3054', $parts['item'] );
		$this->assertSame( array( 'Email address' ), array_keys( $parts['changes'] ) );
		$this->assertSame( 'mara@example.com', $parts['changes']['Email address']['to'] );
		$notes = 'This role can publish, change and delete the posts and pages of everybody.';
		$notes = is_multisite() ? $notes : "$notes It can also put code into pages, which runs for everybody who opens them.";
		$this->assertSame( $notes, $parts['notes'] );
		$this->assertSame( '%s wants to add a user', $parts['title'] );
		$this->assertSame(
			'Add “mara3054” as Editor? Email address: “mara@example.com”. ' . $notes,
			WP_Ability_Question::get_sentence( WP_Ability_Question::get( wp_get_ability( 'core/user-create' ), array( 'data' => $data ) ) )
		);
	}

	/**
	 * @dataProvider data_roles
	 */
	public function test_says_what_a_role_may_do( $role, $expected ) {
		$parts = $this->get( 'core/user-create', array( 'data' => array( 'username' => 'mara', 'roles' => array( $role ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertStringContainsString( $expected, $parts['notes'] );
	}

	public function data_roles() {
		return array(
			array( 'administrator', 'can control the site' ),
			array( 'editor', 'posts and pages of everybody' ),
			array( 'author', 'publish its own posts' ),
			array( 'contributor', 'but not publish them' ),
			array( 'subscriber', 'can read' ),
		);
	}

	/**
	 * The name of a role says nothing about its rights.
	 */
	public function test_looks_at_the_rights_of_a_role_and_not_at_its_name() {
		add_role( 'shop_helper', 'Shop helper', array( 'read' => true, 'promote_users' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$roles = static fn( ...$roles ) => array( 'data' => array( 'username' => 'mara', 'roles' => $roles ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$parts = $this->get( 'core/user-create', $roles( 'shop_helper' ) );
		$this->assertSame( 'Add mara as Shop helper?', $parts['text'] );
		$this->assertStringContainsString( 'can control the site', $parts['notes'] );
		// Also when a plugin took it away.
		get_role( 'shop_helper' )->add_cap( 'promote_users', false );
		$notes = $this->get( 'core/user-create', $roles( 'shop_helper' ) )['notes'];
		$this->assertStringNotContainsString( 'control', $notes );
		$this->assertStringContainsString( 'from a plugin or the theme', $notes );
		// The strongest of several counts.
		$this->assertStringContainsString( 'can control the site', $this->get( 'core/user-create', $roles( 'subscriber', 'administrator' ) )['notes'] );
		remove_role( 'shop_helper' );
	}

	public function test_a_changed_user_shows_only_what_is_different() {
		$id    = self::factory()->user->create( array( 'user_login' => 'nora', 'display_name' => 'Nora Lind', 'user_email' => 'nora@example.com', 'role' => 'author' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$parts = $this->get(
			'core/user-update',
			array(
				'where' => array( 'id' => $id ),
				'data'  => array(
					'name'  => 'Nora Lind',
					'roles' => array( 'administrator' ),
					'email' => 'other@example.com',
				),
			)
		);
		$this->assertSame( 'Change the user Nora Lind (nora)?', $parts['text'] );
		$this->assertSame( array( 'Email address', 'Role' ), array_keys( $parts['changes'] ) );
		$this->assertSame( array( 'label' => 'Role', 'from' => 'Author', 'to' => 'Administrator' ), $parts['changes']['Role'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 'nora@example.com', $parts['changes']['Email address']['from'] );
		$this->assertStringContainsString( 'can control the site', $parts['notes'] );
		$this->assertStringContainsString( 'new password', $parts['notes'] );
	}

	public function test_a_deleted_user() {
		$id   = self::factory()->user->create( array( 'user_login' => 'olga', 'display_name' => 'olga', 'role' => 'editor' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$heir = self::factory()->user->create( array( 'user_login' => 'paul', 'display_name' => 'Paul' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		self::factory()->post->create_many( 2, array( 'post_author' => $id ) );
		$parts = $this->get( 'core/user-delete', array( 'where' => array( 'id' => $id ) ) );
		$this->assertSame( is_multisite() ? 'Remove the user olga from this site?' : 'Delete the user olga for good?', $parts['text'] );
		$this->assertStringContainsString( is_multisite() ? 'stay' : 'goes to the trash: 2 posts', $parts['notes'] );
		$parts = $this->get( 'core/user-delete', array( 'where' => array( 'id' => $id ), 'reassign' => $heir ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertStringContainsString( 'go to “Paul (paul)”', $parts['notes'] );
	}

	public function test_what_is_deleted_for_good() {
		$post  = self::factory()->post->create( array( 'post_title' => 'Tea & “cake”' ) );
		$parts = $this->get( 'core/content-delete', array( 'where' => array( 'type' => 'post', 'id' => $post ), 'permanent' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 'Delete Tea & “cake” for good?', $parts['text'] );
		$this->assertSame( 'Published', $parts['changes']['Status']['to'] );
		$this->assertStringContainsString( 'nobody can bring it back', $parts['notes'] );

		$term = self::factory()->category->create( array( 'name' => 'Recipes' ) );
		wp_set_post_categories( $post, array( $term ) );
		$parts = $this->get( 'core/term-delete', array( 'where' => array( 'taxonomy' => 'category', 'id' => $term ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 'Delete Recipes for good?', $parts['text'] );
		$this->assertSame( 'Category', $parts['changes']['What it is']['to'] );
		$this->assertStringStartsWith( '1 item loses it', $parts['notes'] );
	}

	public function test_who_can_register() {
		update_option( 'users_can_register', 0 );
		$data  = array( 'users_can_register' => true, 'default_role' => 'author' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$parts = $this->get( 'core/settings-update', array( 'data' => $data ) );
		$this->assertSame( 'Change these settings of the site?', $parts['text'] );
		$this->assertSame( array( 'label' => 'Anyone can register', 'from' => 'No', 'to' => 'Yes' ), $parts['changes']['Anyone can register'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 'Author', $parts['changes']['Role of a new user']['to'] );
		$this->assertStringContainsString( 'create an account and is Author. This role can publish its own posts', $parts['notes'] );
	}

	/**
	 * People see the title of a field in the schema, and never a path.
	 */
	public function test_an_ability_of_a_plugin() {
		$ability = $this->create(
			array(
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'subject'    => array( 'type' => 'string', 'title' => 'Subject line' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
						'sendCopy'   => array( 'type' => 'boolean' ),
						'lists'      => array( 'type' => 'array' ),
						'sender'     => array(
							'type'       => 'object',
							'title'      => 'From',
							'properties' => array( 'reply_to' => array( 'title' => 'Answers go to' ) ),
						),
						'recipients' => array(
							'type'  => 'array',
							'items' => array( 'properties' => array( 'mail' => array( 'title' => 'Email address' ) ) ),
						),
					),
				),
			)
		);
		$input   = array(
			'subject'    => 'Summer menu',
			'sendCopy'   => true,
			'lists'      => array( 'Guests', 'Press' ),
			'sender'     => array( 'reply_to' => 'mara@example.com' ),
			'recipients' => array( array( 'mail' => 'a@example.com' ), array( 'mail' => 'b@example.com' ) ),
		);
		$parts   = $this->get( $ability, $input );
		$this->assertSame( 'Allow this: Send Newsletter?', $parts['text'] );
		$this->assertSame(
			array(
				'Subject line'                 => 'Summer menu',
				'Send copy'                    => 'Yes',
				'Lists'                        => 'Guests, Press',
				'From, Answers go to'          => 'mara@example.com',
				'Recipients, 1, Email address' => 'a@example.com',
				'Recipients, 2, Email address' => 'b@example.com',
			),
			array_column( $parts['changes'], 'to', 'label' )
		);
		$this->assertStringNotContainsString( 'recipients.0', wp_json_encode( $parts ) );

		$ability = $this->create( array( 'describe_callback' => static fn( $input ) => "Send “{$input['subject']}” to 412 people?" ) );
		$parts   = $this->get( $ability, array( 'subject' => 'Summer menu' ) );
		$this->assertSame( 'Send “Summer menu” to 412 people?', $parts['text'] );
		$this->assertSame( 'Summer menu', $parts['changes']['“subject”']['to'] );
	}

	public function test_an_ability_with_one_value_or_none() {
		$this->assertSame( array(), $this->get( $this->create( array() ), null )['changes'] );
		// Without a line, the question is all there is.
		$parts = WP_Ability_Question::get( $this->create( array() ), null );
		$this->assertNotNull( _wp_clean_question_parts( $parts, WP_Ability_Question::get_sentence( $parts ) ) );
		$ability = $this->create( array( 'input_schema' => array( 'type' => 'string', 'title' => 'Address' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 'example.com', $this->get( $ability, 'example.com' )['changes']['Address']['to'] );
	}

	/**
	 * What does not fit is named, so that nothing happens that nobody could know about.
	 */
	public function test_many_and_long_values_hide_nothing() {
		$input = array( 'text' => "One\nline" . str_repeat( ' more', 100 ) );
		for ( $i = 1; $i <= 40; $i++ ) {
			$input[ "value $i" ] = $i;
		}
		$input['delete_all'] = true;

		$parts = $this->get( $this->create( array() ), $input );
		$this->assertCount( WP_Ability_Question::MAX_CHANGES, $parts['changes'] );
		$this->assertStringStartsWith( 'One line more', $parts['changes']['“text”']['to'] );
		$this->assertSame( 100, mb_strlen( $parts['changes']['“text”']['to'] ) );
		$this->assertStringContainsString( '12 more values are not shown here', $parts['notes'] );
		$this->assertStringContainsString( '“delete_all”', $parts['notes'] );
	}

	/**
	 * An app writes the values, and can not write a part of the question with them.
	 */
	public function test_a_value_can_not_look_like_the_question() {
		$parts = WP_Ability_Question::get( wp_get_ability( 'core/user-create' ), array( 'data' => array( 'username' => "mara” as Subscriber? \x01", 'roles' => array( 'administrator' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( array( 'Add ', ' as Administrator?' ), $parts['question'] );
		$this->assertStringStartsWith( 'Add “mara" as Subscriber?” as Administrator?', WP_Ability_Question::get_sentence( $parts ) );
	}

	/** An ability with an address and a text, for what an app can do with its input. */
	private function create_newsletter(): WP_Ability {
		return $this->create(
			array(
				'describe_callback' => static fn( $input ) => 'Send the newsletter to ' . ( $input['to'] ?? 'nobody' ) . '?',
				'input_schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'to'    => array( 'type' => 'string', 'title' => 'Recipients' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
						'files' => array( 'type' => 'array', 'items' => array( 'properties' => array( 'id' => array( 'title' => 'ID' ) ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
						'text'  => array( 'type' => 'string', 'title' => 'Text' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
					),
				),
			)
		);
	}

	/**
	 * The question is about what the ability gets, whatever the names of the fields are.
	 */
	public function test_a_field_with_an_empty_name() {
		$input = array( '' => array( 'to' => 'myself' ), 'to' => 'all customers' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$parts = $this->get( $this->create_newsletter(), $input );
		$this->assertSame( 'Send the newsletter to all customers?', $parts['text'] );
		$this->assertSame( array( 'Recipients', 'Unknown field “”, “to”' ), array_keys( $parts['changes'] ) );

		$parts = $this->get( $this->create_newsletter(), array( '' => 'myself' ) );
		$this->assertSame( 'Send the newsletter to nobody?', $parts['text'] );
		$this->assertSame( array( 'Unknown field “”' ), array_keys( $parts['changes'] ) );
	}

	/**
	 * An app decides the order of its input, and can add to it.
	 */
	public function test_what_the_ability_knows_comes_first() {
		$input = array( 'recipients' => 'only you' );
		for ( $i = 1; $i <= 80; $i++ ) {
			$input[ "option $i" ] = 'default';
		}
		$input += array( 'files' => array_fill( 0, 40, array( 'id' => 1 ) ), 'text' => 'Hi', 'to' => 'all' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$parts  = $this->get( $this->create_newsletter(), $input );
		$this->assertSame( array( 'Recipients', 'Text', 'Files, 1, ID' ), array_slice( array_keys( $parts['changes'] ), 0, 3 ) );
		$this->assertStringContainsString( '93 more values are not shown here: Files, Unknown field “recipients”, ', $parts['notes'] );
	}

	/**
	 * When a plugin takes any field, nobody can say that one is unknown.
	 */
	public function test_an_ability_that_takes_any_field() {
		$ability = $this->create( array( 'input_schema' => array( 'type' => 'object', 'properties' => array( 'to' => array() ), 'additionalProperties' => array( 'type' => 'string' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$parts   = $this->get( $ability, array( 'x_y' => 'a', 'to' => 'b' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( array( 'To', '“x_y”' ), array_keys( $parts['changes'] ) );
	}

	public function test_two_roles_with_the_same_name() {
		add_role( 'editor_plus', 'Editor', get_role( 'administrator' )->capabilities );
		$id    = self::factory()->user->create( array( 'role' => 'editor' ) );
		$parts = $this->get( 'core/user-update', array( 'where' => array( 'id' => $id ), 'data' => array( 'roles' => array( 'editor_plus' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$new   = $this->get( 'core/user-create', array( 'data' => array( 'username' => 'mara', 'roles' => array( 'editor_plus' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		remove_role( 'editor_plus' );
		$this->assertSame( 'Editor (editor)', $parts['changes']['Role']['from'] );
		$this->assertSame( 'Editor (editor_plus)', $parts['changes']['Role']['to'] );
		$this->assertSame( 'Add mara as Editor (editor_plus)?', $new['text'] );
	}

	/**
	 * What is missing in a long value is in the middle, and a list says how many it has.
	 */
	public function test_the_end_of_a_long_value_shows() {
		$email   = static fn( $middle ) => str_repeat( 'office.example.org.', 5 ) . $middle . str_repeat( '.example.org', 5 ) . '@other.example';
		$ability = $this->create( array() );
		$this->assertStringEndsWith( '@other.example', $this->get( $ability, array( 'to' => $email( 'a' ) ) )['changes']['“to”']['to'] );
		$this->assertStringStartsWith( '300 values: Mara, ', $this->get( $ability, array( 'to' => array_fill( 0, 300, 'Mara' ) ) )['changes']['“to”']['to'] );

		// Only the middle is different.
		$id     = self::factory()->user->create( array( 'description' => $email( 'first' ) ) );
		$change = $this->get( 'core/user-update', array( 'where' => array( 'id' => $id ), 'data' => array( 'description' => $email( 'second' ) ) ) )['changes']['About the user']; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertStringContainsString( 'first', $change['from'] );
		$this->assertStringContainsString( 'second', $change['to'] );
	}

	/**
	 * The page shows the parts and nothing else, so each value has to be there, also one that nobody expected.
	 */
	public function test_the_parts_have_everything_that_always_needs_a_person() {
		$user   = self::factory()->user->create();
		$heir   = self::factory()->user->create( array( 'display_name' => 'Paul' ) );
		$where  = array( 'id' => $user );
		$data   = array(
			'email'       => 'value-email@example.com',
			'name'        => 'value-name',
			'first_name'  => 'value-first',
			'last_name'   => 'value-last',
			'nickname'    => 'value-nick',
			'slug'        => 'value-slug',
			'description' => 'value-description',
			'url'         => 'https://value.example',
			'roles'       => array( 'author' ),
		);
		$inputs = array(
			'core/user-create'     => array( array( 'data' => $data + array( 'username' => 'value-username' ) ), array( 'Author' ) ),
			'core/user-update'     => array( array( 'where' => $where, 'data' => $data ), array( 'Author' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			'core/user-delete'     => array( array( 'where' => $where, 'reassign' => $heir, 'permanent' => ! is_multisite() ), array( 'Paul', is_multisite() ? 'from this site' : 'for good' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			'core/term-delete'     => array( array( 'where' => array( 'taxonomy' => 'category', 'id' => self::factory()->category->create( array( 'name' => 'Recipes' ) ) ), 'permanent' => true ), array( 'Recipes', 'Category', 'for good' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			'core/content-delete'  => array( array( 'where' => array( 'type' => 'page', 'id' => self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Tea' ) ) ), 'permanent' => true ), array( 'Tea', 'Page', 'for good' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			'core/settings-update' => array( array( 'data' => array( 'users_can_register' => true, 'default_role' => 'author', 'email' => 'value-admin@example.com', 'title' => 'value-title' ) ), array( 'Anyone can register', 'Author' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		);
		foreach ( wp_get_abilities() as $name => $ability ) {
			$input = $inputs[ $name ][0] ?? array();
			$this->assertSame( isset( $inputs[ $name ] ), $ability->always_needs_person( $input ), "Add $name to the inputs of this test, or take it out." );
			if ( ! $input ) {
				continue;
			}
			$input['surprise']          = array( 'deep' => 'value-top' );
			$input['where']['surprise'] = 'value-where';
			$input['data']['surprise']  = array( 'value-data' );
			if ( 'core/user-delete' !== $name ) {
				$input['reassign'] = 'value-reassign';
			}
			$expected = $inputs[ $name ][1];
			array_walk_recursive(
				$input,
				static function ( $value ) use ( &$expected ) {
					if ( is_string( $value ) && str_contains( $value, 'value' ) ) {
						$expected[] = $value;
					}
				}
			);
			$parts    = WP_Ability_Question::get( $ability, $input );
			$sentence = WP_Ability_Question::get_sentence( $parts );
			$cleaned  = _wp_clean_question_parts( $parts, $sentence );
			$this->assertSame( array( $parts['heading'], $parts['changes'], $parts['notes'] ), array( $cleaned['heading'], $cleaned['changes'], $cleaned['notes'] ), 'wp_ask_person() leaves the parts as they are' );
			$shown = implode( "\n", array_merge( array( $parts['heading'], $parts['notes'] ), array_column( $parts['changes'], 'to' ), array_column( $parts['changes'], 'label' ) ) );
			$this->assertGreaterThan( count( $inputs[ $name ][1] ) + 1, count( $expected ) );
			foreach ( $expected as $text ) {
				$this->assertStringContainsString( $text, $shown, $name );
				$this->assertStringContainsString( $text, $sentence, $name );
			}
		}
	}

	/**
	 * In a network, a new user gets no role when nobody says one.
	 */
	public function test_a_new_user_without_a_role() {
		$parts = $this->get( 'core/user-create', array( 'data' => array( 'username' => 'mara' ) ) );
		$this->assertSame( is_multisite() ? 'Add mara without a role?' : 'Add mara as Subscriber?', $parts['text'] );
	}

	/**
	 * Two items can have the same name, and a name can be one that nobody sees.
	 */
	public function test_items_that_look_the_same() {
		$parent = self::factory()->category->create( array( 'name' => 'Archive' ) );
		$one    = self::factory()->category->create( array( 'name' => 'News', 'slug' => 'news' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$two    = self::factory()->category->create( array( 'name' => 'News', 'slug' => 'old-news', 'parent' => $parent ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$term   = fn( $id ) => $this->get( 'core/term-delete', array( 'where' => array( 'taxonomy' => 'category', 'id' => $id ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertNotSame( $term( $one )['changes'], $term( $two )['changes'] );

		$users = array();
		foreach ( array( 'nora1', 'nora2' ) as $login ) {
			$users[] = self::factory()->user->create( array( 'user_login' => $login, 'display_name' => 'Nora' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		}
		$posts = array();
		foreach ( $users as $user ) {
			$posts[] = self::factory()->post->create( array( 'post_title' => "\u{3164}", 'post_author' => $user ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		}
		$parts = $this->get( 'core/content-delete', array( 'where' => array( 'type' => 'post', 'id' => $posts[1] ), 'permanent' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( "(no title, ID $posts[1])", $parts['item'] );
		$this->assertSame( 'Nora (nora2)', $parts['changes']['Author']['to'] );
		$this->assertStringContainsString( (string) $posts[1], $parts['changes']['Address']['to'] );
	}

	/**
	 * A change that looks like none is still one.
	 */
	public function test_a_change_that_nobody_sees() {
		$id    = self::factory()->user->create( array( 'description' => '', 'first_name' => 'Nora' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$data  = array( 'description' => 'Empty', 'first_name' => "Nora\u{200B}", 'last_name' => '' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$user  = get_userdata( $id );
		$data += array( 'last_name' => $user->last_name );
		$parts = $this->get( 'core/user-update', array( 'where' => array( 'id' => $id ), 'data' => $data ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertArrayHasKey( 'About the user', $parts['changes'] );
		$this->assertNotSame( $parts['changes']['First name']['from'], $parts['changes']['First name']['to'] );
	}
}
