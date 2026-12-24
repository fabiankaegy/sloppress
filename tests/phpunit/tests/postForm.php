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
					'isValid' => array(
						'min' => 1,
						'max' => 9,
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
				'id'    => 'photo',
				'type'  => 'integer',
				'label' => 'Portrait',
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

		$repeater = $this->get_field(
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
	public function test_meta_box_of_a_plugin_keeps_the_classic_screen() {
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
	public function test_output_of_a_plugin_keeps_the_classic_screen() {
		$post = self::factory()->post->create_and_get( array( 'post_type' => 'pf_book' ) );
		set_current_screen( 'pf_book' );
		add_action( 'edit_form_after_title', '__return_empty_string' );

		$this->assertTrue( wp_has_custom_post_screen_output( $post ) );
	}

	/**
	 * @covers ::wp_replace_editor_with_post_form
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
	 * @covers ::wp_is_admin_app_post_type
	 */
	public function test_admin_app_lists_posts_that_use_a_form() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertTrue( wp_is_admin_app_post_type( 'pf_book' ) );
		$this->assertFalse( wp_is_admin_app_post_type( 'pf_article' ) );
	}

	/**
	 * @covers ::wp_admin_app_register_form_views
	 */
	public function test_list_of_posts_that_use_a_form_has_the_classic_views() {
		self::factory()->post->create(
			array(
				'post_type'   => 'pf_book',
				'post_status' => 'draft',
			)
		);

		$config = wp_get_entity_view_config( 'postType', 'pf_book' );
		$counts = array_column( $config['view_list'], 'count', 'slug' );
		$this->assertSame( 1, $counts['all'] );
		$this->assertSame( 1, $counts['drafts'] );
		$this->assertSame( 0, $counts['trash'] );
		$this->assertSame( array( 'author', 'status', 'date' ), $config['default_view']['fields'] );
		$this->assertSame( 'desc', $config['default_view']['sort']['direction'] );

		$this->assertCount( 1, wp_get_entity_view_config( 'postType', 'pf_article' )['view_list'] );
	}

	/**
	 * @covers ::wp_is_new_post_form
	 */
	public function test_list_knows_whether_a_new_post_uses_the_form() {
		set_current_screen( 'edit-pf_book' );
		$this->assertTrue( wp_is_new_post_form( 'pf_book' ) );
		$this->assertFalse( wp_is_new_post_form( 'pf_article' ) );

		add_action(
			'add_meta_boxes',
			static function () {
				add_meta_box( 'rating', 'Rating', '__return_empty_string', 'pf_book' );
			}
		);
		$this->assertFalse( wp_is_new_post_form( 'pf_book' ) );
		$this->assertSame( 'edit-pf_book', get_current_screen()->id, 'The screen of the list is still the current one.' );
	}
}
