<?php

require_once dirname( __DIR__ ) . '/entity-fields/base.php';

/**
 * Tests the statuses that a post type offers in the editor.
 *
 * @group post
 * @group entity-fields
 *
 * @covers ::wp_get_post_type_statuses
 * @covers ::_wp_add_post_type_statuses_to_status_field
 * @covers ::_wp_add_post_type_statuses_to_quick_edit
 */
class Post_WpGetPostTypeStatuses_Test extends WP_Entity_Fields_UnitTestCase {

	/**
	 * Registers a status for posts, and one without post types.
	 */
	public function set_up() {
		parent::set_up();

		register_post_status(
			'in-review',
			array(
				'label'       => 'In review',
				'description' => 'An editor reads the post.',
				'protected'   => true,
				'post_types'  => array( 'post' ),
			)
		);
		register_post_status( 'internal-step', array( 'label' => 'Internal' ) );
	}

	public function test_returns_only_the_statuses_of_the_post_type() {
		$this->assertSame( array( 'in-review' ), array_keys( wp_get_post_type_statuses( 'post' ) ) );
		$this->assertSame( array(), wp_get_post_type_statuses( 'page' ) );
	}

	public function test_ignores_a_status_that_a_plugin_added_without_registering_it() {
		$GLOBALS['wp_post_statuses']['legacy'] = (object) array(
			'name'     => 'legacy',
			'label'    => 'Legacy',
			'_builtin' => false,
		);

		$this->assertSame( array( 'in-review' ), array_keys( wp_get_post_type_statuses( 'post' ) ) );
	}

	public function test_the_status_field_offers_the_statuses_after_pending() {
		$register_status_field = static function () {
			foreach ( array( 'post', 'page' ) as $post_type ) {
				wp_register_entity_fields(
					'core',
					'postType',
					$post_type,
					array(
						array(
							'id'       => 'status',
							'elements' => array(
								array(
									'value' => 'draft',
									'label' => 'Draft',
								),
								array(
									'value' => 'pending',
									'label' => 'Pending Review',
								),
								array(
									'value' => 'publish',
									'label' => 'Published',
								),
							),
						),
					)
				);
			}
		};
		$this->on_entity_fields_api_init( $register_status_field, 1 );

		$fields = array_column( wp_get_registered_entity_fields( 'postType', 'post' ), null, 'id' );
		$this->assertSame(
			array( 'draft', 'pending', 'in-review', 'publish' ),
			array_column( $fields['status']['elements'], 'value' )
		);
		$this->assertSame(
			array(
				'value'       => 'in-review',
				'label'       => 'In review',
				'description' => 'An editor reads the post.',
			),
			$fields['status']['elements'][2]
		);

		$fields = array_column( wp_get_registered_entity_fields( 'postType', 'page' ), null, 'id' );
		$this->assertNotContains( 'in-review', array_column( $fields['status']['elements'], 'value' ) );
	}

	public function test_quick_edit_offers_the_statuses_of_the_post_type() {
		$this->assertSame(
			array(
				'draft'     => 'Draft',
				'in-review' => 'In review',
			),
			apply_filters( 'quick_edit_statuses', array( 'draft' => 'Draft' ), 'post', false, true )
		);
		$this->assertSame(
			array( 'draft' => 'Draft' ),
			apply_filters( 'quick_edit_statuses', array( 'draft' => 'Draft' ), 'page', false, true )
		);
	}

	public function test_the_label_of_the_status_has_a_count() {
		$label_count = get_post_status_object( 'in-review' )->label_count;

		$this->assertSame(
			'In review <span class="count">(2)</span>',
			sprintf( translate_nooped_plural( $label_count, 2 ), 2 )
		);
	}

	public function test_only_an_unpublished_status_with_post_types_has_a_floating_date() {
		register_post_status(
			'archived',
			array(
				'public'     => true,
				'post_types' => array( 'post' ),
			)
		);

		$this->assertTrue( get_post_status_object( 'in-review' )->date_floating );
		$this->assertFalse( get_post_status_object( 'archived' )->date_floating );
		$this->assertFalse( get_post_status_object( 'internal-step' )->date_floating );
	}

	/**
	 * @covers ::wp_update_post
	 */
	public function test_a_draft_keeps_its_floating_date_when_a_plugin_registers_its_status_again() {
		$post_id = self::factory()->post->create(
			array(
				'post_status'   => 'draft',
				'post_date'     => '2020-01-01 00:00:00',
				'post_date_gmt' => '0000-00-00 00:00:00',
			)
		);
		$draft   = get_post_status_object( 'draft' );
		register_post_status( 'draft', array( 'protected' => true ) );

		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => 'New title',
			)
		);

		// Other tests need the status of core.
		$GLOBALS['wp_post_statuses']['draft'] = $draft;

		$this->assertEqualsWithDelta( time(), get_post_timestamp( $post_id ), 5 );
	}

	public function test_a_post_is_published_with_the_current_date() {
		$post_id = self::factory()->post->create(
			array(
				'post_status'   => 'in-review',
				'post_date'     => '2020-01-01 00:00:00',
				'post_date_gmt' => '0000-00-00 00:00:00',
			)
		);

		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'publish',
			)
		);

		$this->assertEqualsWithDelta( time(), get_post_timestamp( $post_id ), 5 );
	}
}
