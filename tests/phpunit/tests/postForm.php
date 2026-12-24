<?php

require_once __DIR__ . '/entity-fields/base.php';

/**
 * Tests for the forms of posts.
 *
 * @group post
 * @group entity-fields
 */
class Tests_PostForm extends WP_Entity_Fields_UnitTestCase {

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/admin.php';

		$this->register_type( 'pf_book', array( 'title', 'excerpt', 'custom-fields' ) );
		$this->register_type( 'pf_article', array( 'title', 'editor', 'excerpt', 'custom-fields' ) );
	}

	public function tear_down() {
		unregister_post_type( 'pf_book' );
		unregister_post_type( 'pf_article' );
		unset( $GLOBALS['current_screen'], $GLOBALS['wp_meta_boxes'] );
		parent::tear_down();
	}

	private function register_type( $name, $supports ) {
		register_post_type(
			$name,
			array(
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => $supports,
			)
		);
	}

	private function register_meta( $key, $args, $post_type = 'pf_book' ) {
		register_post_meta(
			$post_type,
			$key,
			$args + array(
				'single'       => true,
				'type'         => 'string',
				'label'        => ucfirst( $key ),
				'show_in_rest' => true,
			)
		);
		self::reset_registry();
	}

	/**
	 * Returns the ids of the entries of a form, with the ids inside each of them.
	 */
	private function get_form( $post_type ) {
		$ids = array();
		foreach ( wp_get_entity_view_config( 'postType', $post_type )['form']['fields'] as $field ) {
			$ids[ $field['id'] ?? $field ] = $field['children'] ?? array();
		}
		return $ids;
	}

	/**
	 * @dataProvider data_meta_fields
	 *
	 * @covers ::wp_get_post_meta_field
	 */
	public function test_meta_becomes_a_field( $args, $expected ) {
		$field = $this->get_field( $args );

		if ( null === $expected ) {
			$this->assertNull( $field );
			return;
		}
		$this->assertSame( $expected, array_intersect_key( $field, $expected ) );
	}

	public function data_meta_fields() {
		$schema = static function ( $schema ) {
			return array( 'show_in_rest' => array( 'schema' => $schema ) );
		};

		return array(
			'text'              => array(
				array( 'description' => 'Help.' ),
				array(
					'id'          => 'meta.key',
					'type'        => 'text',
					'label'       => 'Label',
					'description' => 'Help.',
				),
			),
			'another name'      => array( array( 'show_in_rest' => array( 'name' => 'other' ) ), array( 'id' => 'meta.other' ) ),
			'boolean'           => array( array( 'type' => 'boolean' ), array( 'type' => 'boolean' ) ),
			'number with rules' => array(
				array( 'type' => 'integer' ) + $schema(
					array(
						'minimum' => 1,
						'maximum' => 9,
					)
				),
				array(
					'type'    => 'integer',
					'format'  => array( 'separatorThousand' => '' ),
					'isValid' => array(
						'min' => 1,
						'max' => 9,
					),
				),
			),
			'decimal number'    => array(
				array( 'type' => 'number' ),
				array(
					'type'   => 'number',
					'format' => array(
						'separatorThousand' => '',
						'decimals'          => 'any',
					),
				),
			),
			'email'             => array( $schema( array( 'format' => 'email' ) ), array( 'type' => 'email' ) ),
			'link'              => array( $schema( array( 'format' => 'uri' ) ), array( 'type' => 'url' ) ),
			'date'              => array(
				$schema( array( 'format' => 'date' ) ),
				array(
					'type' => 'date',
					'Edit' => array(
						'control' => 'date',
						'compact' => true,
					),
				),
			),
			'long text'         => array(
				$schema( array( 'format' => 'textarea-field' ) ),
				array(
					'type' => 'text',
					'Edit' => array(
						'control' => 'textarea',
						'rows'    => 4,
					),
				),
			),
			'choice'            => array(
				$schema( array( 'enum' => array( '', 'hard_cover' ) ) ),
				array(
					'type'     => 'text',
					'elements' => array(
						array(
							'value' => '',
							'label' => 'None',
						),
						array(
							'value' => 'hard_cover',
							'label' => 'Hard cover',
						),
					),
				),
			),
			'several rows'      => array( array( 'single' => false ), array( 'type' => 'array' ) ),
			'object'            => array( array( 'type' => 'object' ) + $schema( array( 'properties' => array() ) ), null ),
			'no label'          => array( array( 'label' => '' ), null ),
			'not in REST API'   => array( array( 'show_in_rest' => false ), null ),
		);
	}

	/**
	 * @covers ::wp_get_post_meta_field
	 */
	public function test_objects_become_groups_and_repeaters() {
		$properties = array(
			'title' => array(
				'type'      => 'string',
				'maxLength' => 40,
				'required'  => true,
			),
			'photo' => array(
				'type'  => 'integer',
				'title' => 'Portrait',
			),
		);
		$fields     = array(
			array(
				'id'      => 'title',
				'type'    => 'text',
				'label'   => 'Title',
				'isValid' => array(
					'maxLength' => 40,
					'required'  => true,
				),
			),
			array(
				'id'     => 'photo',
				'type'   => 'integer',
				'label'  => 'Portrait',
				'format' => array( 'separatorThousand' => '' ),
			),
		);

		$group = $this->get_field(
			array(
				'type'         => 'object',
				'show_in_rest' => array( 'schema' => array( 'properties' => $properties ) ),
			)
		);
		$this->assertSame(
			array(
				'control' => 'group',
				'fields'  => $fields,
			),
			$group['Edit']
		);

		$repeater          = $this->get_field(
			array(
				'type'         => 'array',
				'show_in_rest' => array(
					'schema' => array(
						'maxItems' => 5,
						'items'    => array(
							'type'       => 'object',
							'properties' => $properties,
						),
					),
				),
				'field'        => array(
					'isValid' => array( 'required' => true ),
					'Edit'    => array(
						'addLabel' => 'Add speaker',
						'fields'   => array(
							array(
								'id'   => 'photo',
								'Edit' => 'image',
							),
						),
					),
				),
			)
		);
		$fields[1]['Edit'] = 'image';
		$this->assertSame(
			array(
				'required'  => true,
				'maxLength' => 5,
			),
			$repeater['isValid']
		);
		$this->assertSame( 'repeater', $repeater['Edit']['control'] );
		$this->assertSame( 'Add speaker', $repeater['Edit']['addLabel'] );
		$this->assertSame( $fields, $repeater['Edit']['fields'] );
	}

	/**
	 * @covers ::wp_get_post_meta_field
	 */
	public function test_field_argument_changes_the_control() {
		$ids = array(
			'type'         => 'array',
			'show_in_rest' => array( 'schema' => array( 'items' => array( 'type' => 'integer' ) ) ),
		);
		$this->assertNull( $this->get_field( $ids ), 'A list of numbers has no control.' );

		$field = $this->get_field( $ids + array( 'field' => array( 'Edit' => 'gallery' ) ) );
		$this->assertSame( 'gallery', $field['Edit'] );
		$this->assertArrayNotHasKey( 'type', $field, 'The type is for a list of texts.' );

		$format = array( 'separatorThousand' => ',' );
		$field  = $this->get_field(
			array(
				'type'  => 'integer',
				'field' => array( 'format' => $format ),
			)
		);
		$this->assertSame( $format, $field['format'], 'An amount can have separators.' );

		$this->assertNull( $this->get_field( array( 'field' => false ) ) );
	}

	/**
	 * @covers ::wp_get_post_meta_field
	 */
	public function test_meta_outside_of_the_rest_api_needs_the_field_argument() {
		$args = array( 'show_in_rest' => false );
		$this->assertNull( $this->get_field( $args ) );
		$this->assertSame( 'text', $this->get_field( $args + array( 'field' => true ) )['type'] );

		$fields = array( array( 'id' => 'name' ) );
		$field  = $this->get_field(
			$args + array(
				'type'  => 'array',
				'field' => array( 'Edit' => array( 'fields' => $fields ) ),
			)
		);
		$this->assertSame( 'repeater', $field['Edit']['control'] );
	}

	private function get_field( $args ) {
		return wp_get_post_meta_field(
			'key',
			$args + array(
				'single'       => true,
				'type'         => 'string',
				'label'        => 'Label',
				'description'  => '',
				'show_in_rest' => true,
			)
		);
	}

	/**
	 * @covers ::wp_register_post_meta_fields
	 */
	public function test_meta_is_registered_for_post_types_with_custom_fields() {
		remove_post_type_support( 'pf_book', 'custom-fields' );
		$this->register_meta( 'isbn', array() );
		$this->register_meta( 'source', array(), 'pf_article' );

		$this->assertNotContains( 'meta.isbn', array_column( wp_get_registered_entity_fields( 'postType', 'pf_book' ), 'id' ) );
		$this->assertContains( 'meta.source', array_column( wp_get_registered_entity_fields( 'postType', 'pf_article' ), 'id' ) );
	}

	/**
	 * @covers ::_wp_add_post_form_content
	 * @covers ::_wp_add_unplaced_meta_fields
	 */
	public function test_form_starts_with_the_content_and_ends_with_the_meta() {
		$this->register_meta( 'isbn', array() );
		$form = $this->get_form( 'pf_book' );

		$this->assertSame( 'content', array_key_first( $form ) );
		$this->assertSame( array( 'title', 'excerpt' ), $form['content'] );
		$this->assertArrayNotHasKey( 'excerpt', $form, 'The excerpt is not shown twice.' );
		$this->assertSame( 'meta', array_key_last( $form ) );
		$this->assertSame( array( 'meta.isbn' ), $form['meta'] );
	}

	/**
	 * @covers ::_wp_add_unplaced_meta_fields
	 */
	public function test_meta_in_the_card_of_a_plugin_is_not_repeated() {
		$this->register_meta( 'isbn', array() );
		$this->register_meta( 'pages', array() );
		add_filter(
			'get_entity_view_config_posttype_pf_book',
			static function ( $data ) {
				$card = array(
					'id'       => 'edition',
					'children' => array(
						array(
							'id'       => 'row',
							'children' => array( 'meta.isbn' ),
						),
					),
				);
				return $data->merge( array( 'form' => array( 'fields' => array( $card ) ) ), 1 );
			}
		);

		$form = $this->get_form( 'pf_book' );
		$this->assertArrayHasKey( 'edition', $form );
		$this->assertSame( array( 'meta.pages' ), $form['meta'] );
	}

	/**
	 * @covers ::wp_post_type_uses_form
	 */
	public function test_post_types_with_an_editor_keep_their_form() {
		$this->register_meta( 'source', array(), 'pf_article' );
		$form = $this->get_form( 'pf_article' );

		$this->assertArrayNotHasKey( 'content', $form );
		$this->assertArrayNotHasKey( 'meta', $form );
		$this->assertArrayHasKey( 'excerpt', $form );
	}

	/**
	 * @covers ::wp_get_fields_view_form
	 */
	public function test_fields_view_has_the_cards_and_the_meta_of_a_post_with_content() {
		$this->assertNull( wp_get_fields_view_form( 'pf_article' ), 'There are no fields to show.' );

		$this->register_meta( 'source', array(), 'pf_article' );
		$form = wp_get_fields_view_form( 'pf_article' );
		$this->assertSame( array( 'content', 'meta' ), array_column( $form['fields'], 'id' ), 'The settings stay in the sidebar.' );
		$this->assertSame( array( 'title' ), $form['fields'][0]['children'] );
		$this->assertSame( array( 'meta.source' ), $form['fields'][1]['children'] );

		add_filter(
			'get_entity_view_config_posttype_pf_article',
			static function ( $data ) {
				$card = array(
					'id'       => 'basics',
					'layout'   => array( 'type' => 'card' ),
					'children' => array( 'title', 'meta.source' ),
				);
				return $data->merge( array( 'form' => array( 'fields' => array( $card ) ) ), 1 );
			}
		);
		$form = wp_get_fields_view_form( 'pf_article' );
		$this->assertSame( array( 'basics' ), array_column( $form['fields'], 'id' ), 'Nothing is shown twice.' );
	}

	/**
	 * @covers ::wp_get_fields_view_form
	 */
	public function test_fields_view_is_only_for_content() {
		$this->register_meta( 'isbn', array() );
		$this->register_meta( 'note', array(), 'wp_block' );
		$this->register_meta( 'note', array(), 'post' );

		$this->assertNull( wp_get_fields_view_form( 'pf_book' ), 'This post type has no block editor.' );
		$this->assertNull( wp_get_fields_view_form( 'wp_block' ) );
		$this->assertNotNull( wp_get_fields_view_form( 'post' ) );
	}

	/**
	 * @covers ::wp_add_fields_view_editor_setting
	 */
	public function test_post_type_can_open_in_the_fields_view() {
		$this->register_meta( 'source', array(), 'pf_article' );
		$context  = new WP_Block_Editor_Context(
			array( 'post' => self::factory()->post->create_and_get( array( 'post_type' => 'pf_article' ) ) )
		);
		$settings = apply_filters( 'block_editor_settings_all', array(), $context );
		$this->assertSame( 'pf_article', $settings['fieldsView']['postType'] );
		$this->assertFalse( $settings['fieldsView']['isDefault'] );

		add_post_type_support( 'pf_article', 'editor', array( 'default-view' => 'fields' ) );
		$settings = apply_filters( 'block_editor_settings_all', array(), $context );
		$this->assertTrue( $settings['fieldsView']['isDefault'] );

		$site_editor = new WP_Block_Editor_Context( array( 'name' => 'core/edit-site' ) );
		$this->assertArrayNotHasKey( 'fieldsView', apply_filters( 'block_editor_settings_all', array(), $site_editor ) );
	}

	/**
	 * @covers ::wp_has_custom_post_screen_output
	 */
	public function test_finds_the_meta_box_of_a_plugin() {
		$post = self::factory()->post->create_and_get( array( 'post_type' => 'pf_book' ) );
		set_current_screen( 'pf_book' );
		$this->assertFalse( wp_has_custom_post_screen_output( $post ) );

		add_action(
			'add_meta_boxes_pf_book',
			static function () {
				// Some plugins mark boxes that only the block editor replaces.
				add_meta_box( 'rating', 'Rating', '__return_empty_string', null, 'side', 'default', array( '__back_compat_meta_box' => true ) );
			}
		);
		$this->assertTrue( wp_has_custom_post_screen_output( $post ) );
	}

	/**
	 * @covers ::wp_has_custom_post_screen_output
	 */
	public function test_finds_the_output_of_a_plugin() {
		$post = self::factory()->post->create_and_get( array( 'post_type' => 'pf_book' ) );
		set_current_screen( 'edit-pf_book' );
		$screen = get_current_screen();

		// Like WooCommerce, which only prints something for products.
		$print = static function () {
			if ( 'pf_book' === get_current_screen()->id && 'Special' === $GLOBALS['post']->post_title ) {
				echo '<p>Visibility</p>';
			}
		};
		add_action( 'post_submitbox_misc_actions', $print, 10, 0 );
		$this->assertFalse( wp_has_custom_post_screen_output( $post ), 'A callback without output.' );

		$post->post_title = 'Special';
		$this->expectOutputString( '' );
		$this->assertTrue( wp_has_custom_post_screen_output( $post ) );
		$this->assertSame( $screen, get_current_screen() );
		$this->assertNull( $GLOBALS['post'] ?? null );
	}

	/**
	 * @covers ::wp_has_custom_post_screen_output
	 */
	public function test_meta_box_that_is_added_when_the_classic_screen_loads() {
		$post = self::factory()->post->create_and_get( array( 'post_type' => 'pf_book' ) );
		set_current_screen( 'edit-pf_book' );
		// Like Advanced Custom Fields, and as in the handbook for plugins.
		$add_box = static function ( $post_type ) {
			if ( 'pf_book' === $post_type ) {
				add_meta_box( 'loan', 'Loan', '__return_empty_string' );
			}
		};
		add_action(
			'load-post.php',
			static function () use ( $add_box ) {
				wp_enqueue_script( 'jquery-ui-sortable' );
				add_action( 'add_meta_boxes', $add_box );
			}
		);

		$this->assertTrue( wp_has_custom_post_screen_output( $post ) );
		$this->assertFalse( has_action( 'add_meta_boxes', $add_box ), 'Nothing of the other screen is left.' );
		$this->assertFalse( wp_script_is( 'jquery-ui-sortable' ) );
	}

	/**
	 * @covers ::_wp_is_visible_output
	 *
	 * @dataProvider data_output
	 *
	 * @param string $html     The HTML.
	 * @param bool   $expected Whether it shows something.
	 */
	public function test_hidden_inputs_are_not_visible( $html, $expected ) {
		$this->assertSame( $expected, _wp_is_visible_output( $html ) );
	}

	/**
	 * @covers ::_wp_has_custom_edit_form_output
	 */
	public function test_empty_element_in_the_publish_box_is_not_visible() {
		$post  = self::factory()->post->create_and_get( array( 'post_type' => 'pf_book' ) );
		$print = static function () {
			echo '<div id="app"></div>';
		};
		add_action( 'post_submitbox_misc_actions', $print );
		$this->assertFalse( wp_has_custom_post_screen_output( $post ) );
		add_action( 'edit_form_after_title', $print );
		$this->assertTrue( wp_has_custom_post_screen_output( $post ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_output() {
		return array(
			'nothing'           => array( "\n\t", false ),
			'a hidden input'    => array( '<input type="hidden" name="original_post_title" value="A title" />', false ),
			'hidden inputs'     => array( '<div class="acf-hidden"> <input type="hidden" name="a"><input type="HIDDEN" name="b"> </div><div class="meta-box-sortables"></div><style>p { color: red }</style>', false ),
			'a comment'         => array( '<!-- Box -->', false ),
			'text'              => array( '<div>Visibility</div>', true ),
			'an input'          => array( '<input type="hidden" name="a"><input name="b">', true ),
			'an image'          => array( '<p><img src="a.png"></p>', true ),
			'an element for JS' => array( '<div id="app"></div>', true ),
			'a script'          => array( '<script>start()</script>', true ),
			'an attribute'      => array( ' enctype="multipart/form-data"', true ),
		);
	}

	/**
	 * @covers ::wp_has_custom_post_screen_output
	 */
	public function test_error_of_a_plugin_counts_as_output() {
		$post = self::factory()->post->create_and_get( array( 'post_type' => 'pf_book' ) );
		add_action(
			'edit_form_top',
			static function () {
				echo 'Before';
				throw new Error( 'No product.' );
			}
		);
		$level = ob_get_level();
		$this->assertTrue( wp_has_custom_post_screen_output( $post ) );
		$this->assertSame( $level, ob_get_level() );
	}

	/**
	 * @covers ::wp_admin_app_show_post_form
	 */
	public function test_nothing_is_rendered_while_the_screen_is_set_up() {
		$post = self::factory()->post->create_and_get( array( 'post_type' => 'pf_book' ) );
		unset( $GLOBALS['current_screen'] );

		ob_start();
		$replaced = apply_filters( 'replace_editor', false, $post );
		$this->assertSame( '', ob_get_clean() );
		$this->assertFalse( $replaced );
	}

	/**
	 * @covers ::wp_admin_app_show_post_form
	 */
	public function test_plugins_can_ask_for_the_editor_of_a_post() {
		$post = self::factory()->post->create_and_get( array( 'post_type' => 'pf_book' ) );
		set_current_screen( 'pf_book' );

		// Like Yoast SEO, which asks while it adds its meta boxes. That must not start over.
		$answers = array();
		add_action(
			'add_meta_boxes',
			static function () use ( &$answers, $post ) {
				$answers[] = count( $answers ) < 3 ? apply_filters( 'replace_editor', false, $post ) : 'loop';
			}
		);
		$this->expectOutputString( '' );
		$this->assertTrue( wp_use_post_form( $post ) );
		$queues = array( wp_scripts()->queue, wp_styles()->queue );
		wp_admin_app_add_post_boxes( $post );
		list( wp_scripts()->queue, wp_styles()->queue ) = $queues;
		$this->assertSame( array( false ), $answers );
	}
}
