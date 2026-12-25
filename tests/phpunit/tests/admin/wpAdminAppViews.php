<?php
/**
 * Tests for the views of the lists of posts in the admin app.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 */
class Tests_Admin_WpAdminAppViews extends WP_UnitTestCase {

	/**
	 * The default view of the post type.
	 */
	private const array DEFAULT_VIEW = array(
		'type'    => 'table',
		'perPage' => 20,
		'sort'    => array(
			'field'     => 'date',
			'direction' => 'desc',
		),
		'fields'  => array( 'author', 'categories', 'date' ),
	);

	public static function wpSetUpBeforeClass() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	/**
	 * Returns a list of views.
	 *
	 * @return array[] The views.
	 */
	private function get_views() {
		$draft = array(
			'field'    => 'status',
			'operator' => 'isAny',
			'value'    => 'draft',
		);
		return array(
			array(
				'title' => 'All',
				'slug'  => 'all',
			),
			array(
				'title' => 'Mine',
				'slug'  => 'mine',
				'view'  => array(
					'filters' => array(
						array(
							'field'    => 'author',
							'operator' => 'isAny',
							'value'    => array( 7 ),
						),
					),
				),
			),
			array(
				'title' => 'Drafts',
				'slug'  => 'drafts',
				'view'  => array( 'filters' => array( $draft ) ),
			),
			array(
				'title' => 'Old drafts',
				'slug'  => 'acme/old-drafts',
				'view'  => array(
					'filters' => array(
						$draft,
						array(
							'field'    => 'date',
							'operator' => 'before',
							'value'    => '2020-01-01',
						),
					),
				),
			),
		);
	}

	/**
	 * Returns the layers of a view.
	 *
	 * @param array $options Optional. What is different from the list of posts.
	 * @return array The layers.
	 */
	private function get_layers( $options = array() ) {
		$options += array(
			'post_type' => 'post',
			'default'   => self::DEFAULT_VIEW,
			'shown'     => array( 'categories', 'reading_time' ),
			'plugin'    => array( 'comments', 'reading_time' ),
			'entry'     => null,
			'persisted' => null,
			'layouts'   => array(),
			'has_form'  => false,
		);
		return wp_admin_app_get_view_layers(
			$options['post_type'],
			array(
				'default_view'    => $options['default'],
				'default_layouts' => $options['layouts'],
			),
			array(
				'shown'  => $options['shown'],
				'plugin' => $options['plugin'],
			),
			$options['entry'],
			$options['persisted'],
			$options['has_form']
		);
	}

	/**
	 * @covers ::wp_admin_app_get_active_view
	 *
	 * @dataProvider data_urls
	 *
	 * @param array  $search   The query arguments.
	 * @param string $expected The slug of the view.
	 */
	public function test_a_url_opens_a_view( $search, $expected ) {
		$this->assertSame( $expected, wp_admin_app_get_active_view( $search, $this->get_views() ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_urls() {
		return array(
			array( array(), 'all' ),
			array( array( 'post_status' => 'draft' ), 'drafts' ),
			array( array( 'author' => '7' ), 'mine' ),
			array( array( 'post_status' => 'gone' ), 'all' ),
			array( array( 'view' => 'acme/old-drafts' ), 'acme/old-drafts' ),
			array( array( 'view' => 'gone' ), 'all' ),
		);
	}

	/**
	 * @covers ::wp_admin_app_get_view_url
	 */
	public function test_a_view_has_the_query_arguments_of_the_classic_list() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$views = $this->get_views();
		$this->assertSame( 'edit.php', wp_admin_app_get_view_url( $views[0], $views, 'post' ) );
		$this->assertSame( 'edit.php?author=' . get_current_user_id(), wp_admin_app_get_view_url( $views[1], $views, 'post' ) );
		$this->assertSame( 'edit.php?post_type=page&post_status=draft', wp_admin_app_get_view_url( $views[2], $views, 'page' ) );
		$this->assertSame( 'edit.php?view=acme%2Fold-drafts', wp_admin_app_get_view_url( $views[3], $views, 'post' ), 'The classic list does not have it.' );
	}

	/**
	 * @covers ::wp_admin_app_get_view_layers
	 */
	public function test_shows_the_columns_of_the_classic_list_in_its_order() {
		$this->assertSame( array( 'author', 'categories', 'date', 'reading_time' ), $this->get_layers()['defaultView']['fields'] );
	}

	/**
	 * @covers ::wp_admin_app_get_view_layers
	 */
	public function test_columns_that_a_plugin_removes_from_posts_stay_removed() {
		$options = array(
			'default' => array( 'fields' => array( 'author' ) ) + self::DEFAULT_VIEW,
			'shown'   => array( 'categories' ),
			'plugin'  => array(),
		);
		$this->assertSame( array( 'author' ), $this->get_layers( $options )['defaultView']['fields'] );
		// The configuration of pages never has them.
		$this->assertSame( array( 'author', 'categories', 'date' ), $this->get_layers( array( 'post_type' => 'page' ) + $options )['defaultView']['fields'] );
	}

	/**
	 * @covers ::wp_admin_app_get_view_layers
	 */
	public function test_posts_in_the_trash_have_no_layout_with_a_preview() {
		$get_layouts = fn( $options ) => array_keys( $this->get_layers( $options )['defaultLayouts'] );
		$this->assertSame( array( 'table', 'grid', 'list' ), $get_layouts( array() ) );
		$this->assertSame( array( 'table', 'grid' ), $get_layouts( array( 'entry' => array( 'slug' => 'trash' ) ) ) );
	}

	/**
	 * @covers ::wp_admin_app_resolve_view
	 */
	public function test_the_open_view_and_the_choices_of_the_user_are_on_top_of_the_default() {
		$entry = $this->get_views()[2];
		$view  = wp_admin_app_resolve_view(
			$this->get_layers(
				array(
					'entry'     => $entry,
					'persisted' => array(
						'perPage' => 50,
						'sort'    => array( 'direction' => 'asc' ),
						'fields'  => array( 'date' ),
					),
				)
			),
			array(
				's'     => 'tea',
				'paged' => '3',
			)
		);
		$this->assertSame( $entry['view']['filters'], $view['filters'] );
		$this->assertSame( array( 50, 3, 'tea', 'table' ), array( $view['perPage'], $view['page'], $view['search'], $view['type'] ) );
		$this->assertSame(
			array(
				'field'     => 'date',
				'direction' => 'asc',
			),
			$view['sort']
		);
		$this->assertSame( array( 'date' ), $view['fields'], 'A list replaces the other one.' );
	}

	/**
	 * @covers ::wp_admin_app_resolve_view
	 */
	public function test_a_layout_that_is_gone_is_not_used() {
		$view = wp_admin_app_resolve_view(
			$this->get_layers(
				array(
					'entry'     => array( 'slug' => 'trash' ),
					'persisted' => array( 'type' => 'list' ),
				)
			),
			array()
		);
		$this->assertSame( 'table', $view['type'] );
	}

	/**
	 * @covers ::wp_admin_app_resolve_view
	 */
	public function test_the_filters_of_a_tab_stay_when_they_are_locked() {
		$get_filter = static fn( $field, $value, $more = array() ) => array(
			'field'    => $field,
			'operator' => 'isAny',
			'value'    => $value,
		) + $more;

		$locked = $get_filter( 'status', 'draft', array( 'isLocked' => true ) );
		$author = $get_filter( 'author', array( 7 ) );
		$view   = wp_admin_app_resolve_view(
			$this->get_layers(
				array(
					'entry'     => array(
						'slug' => 'drafts',
						'view' => array( 'filters' => array( $locked ) ),
					),
					'persisted' => array( 'filters' => array( $get_filter( 'status', 'publish' ), $author ) ),
				)
			),
			array()
		);
		$this->assertSame( array( $locked, $author ), $view['filters'] );
	}

	/**
	 * @covers ::wp_admin_app_get_view_layers
	 * @covers ::wp_admin_app_resolve_view
	 */
	public function test_the_columns_of_the_table_come_back_after_the_list() {
		$persisted = array(
			'type'        => 'list',
			'tableFields' => array( 'date' ),
		);
		$get_view  = fn( $persisted ) => wp_admin_app_resolve_view( $this->get_layers( array( 'persisted' => $persisted ) ), array() );

		$view = $get_view( $persisted );
		$this->assertSame( array( 'author', 'status' ), $view['fields'] );
		$this->assertTrue( $view['showMedia'] );

		$view = $get_view( array( 'type' => 'table' ) + $persisted );
		$this->assertSame( array( 'date' ), $view['fields'] );
		$this->assertFalse( $view['showMedia'] );
	}

	/**
	 * @covers ::wp_admin_app_get_view_layers
	 * @covers ::wp_admin_app_resolve_view
	 */
	public function test_a_screen_only_opens_with_the_list_when_there_is_a_form_next_to_it() {
		$get_view = fn( $has_form, $options ) => wp_admin_app_resolve_view(
			$this->get_layers(
				$options + array(
					'layouts'  => array( 'list' => array( 'fields' => array( 'meta.isbn' ) ) ),
					'has_form' => $has_form,
				)
			),
			array()
		);

		$is_default = array( 'default' => array( 'type' => 'list' ) + self::DEFAULT_VIEW );
		$view       = $get_view( true, $is_default );
		$this->assertSame( array( 'list', array( 'meta.isbn' ) ), array( $view['type'], $view['fields'] ) );
		$this->assertSame( 'table', $get_view( false, $is_default )['type'] );

		// Someone chose the list, and then a plugin added a meta box. Without a page on the site, there is no preview.
		$is_chosen = array(
			'post_type' => 'nothing_public',
			'persisted' => array( 'type' => 'list' ),
		);
		$this->assertSame( 'list', $get_view( true, $is_chosen )['type'] );
		$this->assertSame( 'table', $get_view( false, $is_chosen )['type'] );
	}

	/**
	 * @covers ::wp_admin_app_is_sorted_by_relevance
	 */
	public function test_the_best_matches_come_first_until_the_user_picks_an_order() {
		$is_relevance = static fn( $view = array() ) => wp_admin_app_is_sorted_by_relevance( $view + array( 'search' => 'tea' ) + self::DEFAULT_VIEW, self::DEFAULT_VIEW );
		$this->assertTrue( $is_relevance() );
		$this->assertFalse( $is_relevance( array( 'search' => '' ) ) );
		$this->assertFalse( $is_relevance( array( 'showLevels' => true ) ) );
		$this->assertFalse(
			$is_relevance(
				array(
					'sort' => array(
						'field'     => 'date',
						'direction' => 'asc',
					),
				)
			)
		);
	}
}
