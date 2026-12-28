<?php
/**
 * Tests the filters of the lists of posts for numbers and dates.
 *
 * @group admin
 * @group admin-app
 */
class Tests_Admin_WpAdminAppListFilters extends WP_UnitTestCase {

	/**
	 * The IDs of the pages, by title.
	 *
	 * @var int[]
	 */
	private static $pages;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		foreach ( array(
			'Wheel'    => array( '942', '0', '2026-12-28' ),
			'Glazing'  => array( '61', '0', '2026-12-30' ),
			'Children' => array( '1200', '12', '2027-01-02' ),
			// This one has no form, so it has no number of sign-ups.
			'Calendar' => array( '1530', null, null ),
			'Draft'    => array( null, '', '' ),
		) as $title => list( $visits, $sign_ups, $due ) ) {
			$id = $factory->post->create(
				array(
					'post_type'  => 'page',
					'post_title' => $title,
				)
			);
			foreach ( array_filter( compact( 'visits', 'sign_ups', 'due' ), 'is_string' ) as $key => $value ) {
				add_post_meta( $id, $key, $value );
			}
			self::$pages[ $title ] = $id;
		}
	}

	public function set_up() {
		parent::set_up();
		foreach ( array( 'visits', 'sign_ups' ) as $key ) {
			register_post_meta(
				'page',
				$key,
				array(
					'type'         => 'integer',
					'single'       => true,
					'label'        => $key,
					'show_in_rest' => true,
				)
			);
		}
		register_post_meta(
			'page',
			'due',
			array(
				'type'         => 'string',
				'single'       => true,
				'label'        => 'Due',
				'show_in_rest' => array( 'schema' => array( 'format' => 'date' ) ),
			)
		);
	}

	/**
	 * Returns the titles of the pages that a view has.
	 *
	 * @param array[] $filters The filters, each with a field, an operator and a value.
	 * @param array   $sort    Optional. The field and the direction. Default by title.
	 * @return string[] The titles.
	 */
	private function get_titles( $filters, $sort = array( 'title', 'asc' ) ) {
		$view  = array(
			'filters' => array_map( static fn( $filter ) => array_combine( array( 'field', 'operator', 'value' ), $filter ), $filters ),
			'sort'    => array_combine( array( 'field', 'direction' ), $sort ),
		);
		$query = new WP_Query(
			wp_admin_app_get_view_query( 'page', $view, false ) + array(
				'post_type'      => 'page',
				'posts_per_page' => -1,
			)
		);
		$this->assertSame( count( $query->posts ), $query->found_posts ? (int) $query->found_posts : count( $query->posts ) );
		return wp_list_pluck( $query->posts, 'post_title' );
	}

	/**
	 * @covers ::wp_admin_app_get_view_query
	 * @covers ::wp_admin_app_add_meta_clauses
	 *
	 * @dataProvider data_filters
	 *
	 * @param array[]  $filters  The filters.
	 * @param string[] $expected The titles.
	 */
	public function test_filters_by_numbers_and_dates( $filters, $expected ) {
		$this->assertSame( $expected, $this->get_titles( $filters ) );
	}

	public static function data_filters() {
		return array(
			'more than'                     => array( array( array( 'meta.visits', 'greaterThan', 500 ) ), array( 'Calendar', 'Children', 'Wheel' ) ),
			// As texts, 942 is more than 1200.
			'less than'                     => array( array( array( 'meta.visits', 'lessThan', 1000 ) ), array( 'Glazing', 'Wheel' ) ),
			'0 is not the same as no value' => array( array( array( 'meta.sign_ups', 'is', 0 ) ), array( 'Glazing', 'Wheel' ) ),
			'is not'                        => array( array( array( 'meta.sign_ups', 'isNot', 0 ) ), array( 'Children' ) ),
			'two of them'                   => array( array( array( 'meta.sign_ups', 'is', 0 ), array( 'meta.visits', 'greaterThan', 100 ) ), array( 'Wheel' ) ),
			'a date before'                 => array( array( array( 'meta.due', 'before', '2026-12-31' ) ), array( 'Glazing', 'Wheel' ) ),
			'a date after'                  => array( array( array( 'meta.due', 'after', '2026-12-31' ) ), array( 'Children' ) ),
			'no value yet'                  => array( array( array( 'meta.visits', 'greaterThan', null ) ), array( 'Calendar', 'Children', 'Draft', 'Glazing', 'Wheel' ) ),
			'no code'                       => array( array( array( 'meta.due', 'before', "' OR 1=1 -- " ) ), array() ),
			'an unknown operator'           => array( array( array( 'meta.visits', 'OR 1=1', 61 ) ), array( 'Glazing' ) ),
		);
	}

	/**
	 * @covers ::wp_admin_app_add_meta_clauses
	 */
	public function test_pages_without_a_value_are_last_in_both_orders() {
		$this->assertSame( array( 'Calendar', 'Children', 'Wheel', 'Glazing', 'Draft' ), $this->get_titles( array(), array( 'meta.visits', 'desc' ) ) );
		$this->assertSame( array( 'Glazing', 'Wheel', 'Children', 'Calendar', 'Draft' ), $this->get_titles( array(), array( 'meta.visits', 'asc' ) ) );
		$this->assertSame( array( 'Wheel', 'Glazing', 'Children' ), array_slice( $this->get_titles( array(), array( 'meta.due', 'asc' ) ), 0, 3 ) );
	}

	/**
	 * @covers ::wp_admin_app_get_date_condition
	 */
	public function test_filters_by_a_time_until_now() {
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_modified' => current_datetime()->modify( '-3 years' )->format( 'Y-m-d H:i:s' ) ), array( 'ID' => self::$pages['Wheel'] ) );
		clean_post_cache( self::$pages['Wheel'] );
		$years = array(
			'value' => 2,
			'unit'  => 'years',
		);
		$this->assertSame( array( 'Wheel' ), $this->get_titles( array( array( 'last_edited_date', 'over', $years ) ) ) );
		$this->assertNotContains( 'Wheel', $this->get_titles( array( array( 'last_edited_date', 'inThePast', $years ) ) ) );
		$this->assertCount( 5, $this->get_titles( array( array( 'date', 'inThePast', $years ) ) ) );
		foreach ( array( array( 'value' => 2, 'unit' => 'years; DROP' ), array( 'value' => 0, 'unit' => 'days' ), array( 'unit' => 'days' ), array( 'value' => 99999999, 'unit' => 'years' ) ) as $value ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$this->assertNull( wp_admin_app_get_date_condition( array( 'operator' => 'over', 'value' => $value ), 'post_date' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		}
	}

	/**
	 * @covers ::wp_admin_app_get_filterable_meta
	 */
	public function test_meta_that_only_some_people_see_has_no_filter() {
		register_post_meta(
			'page',
			'salary',
			array(
				'type'   => 'integer',
				'single' => true,
				'label'  => 'Salary',
				'field'  => array( 'type' => 'integer' ),
			)
		);
		$meta = wp_admin_app_get_filterable_meta( 'page' );
		$this->assertArrayHasKey( 'meta.visits', $meta );
		$this->assertArrayNotHasKey( 'meta.salary', $meta );
	}

	/**
	 * @covers ::wp_admin_app_add_filters_to_fields
	 */
	public function test_a_large_site_does_not_filter_by_meta() {
		$fields = array(
			array( 'id' => 'meta.visits' ),
			array( 'id' => 'last_edited_date' ),
		);
		$small  = wp_admin_app_add_filters_to_fields( $fields, 'page' );
		$this->assertTrue( $small[0]['enableSorting'] );
		$this->assertContains( 'greaterThan', $small[0]['filterBy']['operators'] );

		add_filter( 'wp_count_posts', static fn( $counts ) => (object) ( array( 'publish' => 50000 ) + (array) $counts ) );
		$large = wp_admin_app_add_filters_to_fields( $fields, 'page' );
		$this->assertArrayNotHasKey( 'filterBy', $large[0] );
		$this->assertContains( 'over', $large[1]['filterBy']['operators'] );
		// A filter from before the site was large does not slow it down either.
		$this->assertCount( 5, $this->get_titles( array( array( 'meta.visits', 'greaterThan', 500 ) ) ) );
	}
}
