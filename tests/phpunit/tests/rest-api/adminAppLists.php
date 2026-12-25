<?php
/**
 * Tests for what the list screens of the admin app need from the REST API.
 *
 * @package WordPress
 * @subpackage REST API
 *
 * @group restapi
 * @group admin-app
 */
class Tests_REST_API_AdminAppLists extends WP_UnitTestCase {

	/**
	 * The IDs of two administrators.
	 *
	 * @var int[]
	 */
	private static $admin_ids;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin_ids = $factory->user->create_many( 2, array( 'role' => 'administrator' ) );
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::$admin_ids[0] );
	}

	/**
	 * Returns the views of a post type, keyed by their slug.
	 *
	 * @param string $post_type The post type.
	 * @return array[] The views.
	 */
	private function get_views( $post_type ) {
		$request = new WP_REST_Request( 'GET', '/wp/v2/view-config' );
		$request->set_query_params(
			array(
				'kind' => 'postType',
				'name' => $post_type,
			)
		);
		$data = json_decode( wp_json_encode( rest_do_request( $request )->get_data() ), true );
		return array_column( $data['view_list'], null, 'slug' );
	}

	/**
	 * Lists pages with their level.
	 *
	 * @param array $params The parameters of the request.
	 * @return int[] The levels, keyed by the title of the page.
	 */
	private function get_levels( $params = array() ) {
		$request = new WP_REST_Request( 'GET', '/wp/v2/pages' );
		$request->set_query_params(
			$params + array(
				'orderby'           => 'title',
				'order'             => 'asc',
				'orderby_hierarchy' => true,
			)
		);
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );

		$levels = array();
		foreach ( $response->get_data() as $page ) {
			$levels[ $page['title']['rendered'] ] = $page['level'];
		}
		return $levels;
	}

	/**
	 * Creates pages: A, with the child A1, with the child A1a, and B, with the child B1.
	 *
	 * @return int[] The IDs, keyed by title.
	 */
	private function create_pages() {
		$ids = array();
		foreach ( array(
			'B'   => null,
			'A'   => null,
			'A1'  => 'A',
			'B1'  => 'B',
			'A1a' => 'A1',
		) as $title => $parent ) {
			$ids[ $title ] = self::factory()->post->create(
				array(
					'post_type'    => 'page',
					'post_title'   => $title,
					'post_content' => 'A1' === $title ? 'kettle' : '',
					'post_parent'  => $parent ? $ids[ $parent ] : 0,
				)
			);
		}
		return $ids;
	}

	/**
	 * @covers ::wp_admin_app_add_views
	 * @covers ::wp_admin_app_count_views
	 *
	 * @dataProvider data_post_types
	 *
	 * @param string $post_type The post type.
	 */
	public function test_views_have_counts( $post_type ) {
		self::factory()->post->create_many(
			2,
			array(
				'post_type'   => $post_type,
				'post_author' => self::$admin_ids[0],
			)
		);
		self::factory()->post->create(
			array(
				'post_type'   => $post_type,
				'post_status' => 'draft',
				'post_author' => self::$admin_ids[1],
			)
		);
		self::factory()->post->create(
			array(
				'post_type'   => $post_type,
				'post_status' => 'trash',
				'post_author' => self::$admin_ids[0],
			)
		);

		$views = $this->get_views( $post_type );

		$this->assertSame( 3, $views['all']['count'], 'Posts in the trash are not in the view of all posts.' );
		$this->assertSame( 2, $views['mine']['count'] );
		$this->assertSame( array( self::$admin_ids[0] ), $views['mine']['view']['filters'][0]['value'] );
		$this->assertSame( 2, $views['published']['count'] );
		$this->assertSame( 1, $views['drafts']['count'] );
		$this->assertSame( 1, $views['trash']['count'] );
		$this->assertSame( 0, $views['pending']['count'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_post_types() {
		return array(
			array( 'post' ),
			array( 'page' ),
		);
	}

	/**
	 * @covers ::wp_admin_app_add_views
	 */
	public function test_own_posts_are_no_view_when_there_are_no_others() {
		self::factory()->post->create( array( 'post_author' => self::$admin_ids[0] ) );

		$this->assertArrayNotHasKey( 'mine', $this->get_views( 'post' ) );
	}

	/**
	 * @covers ::wp_admin_app_add_views
	 */
	public function test_statuses_of_plugins_are_views() {
		register_post_status(
			'in-review',
			array(
				'label'                     => 'In review',
				'public'                    => false,
				'show_in_admin_status_list' => true,
			)
		);
		self::factory()->post->create( array( 'post_status' => 'in-review' ) );

		$views = $this->get_views( 'post' );
		_unregister_post_status( 'in-review' );

		$this->assertSame( 'In review', $views['in-review']['title'] );
		$this->assertSame( 1, $views['in-review']['count'] );
		$this->assertSame( 'in-review', $views['in-review']['view']['filters'][0]['value'] );
	}

	/**
	 * @covers ::wp_admin_app_get_all_statuses
	 */
	public function test_all_posts_include_the_statuses_of_plugins() {
		$this->assertSame( array( 'draft', 'future', 'pending', 'private', 'publish' ), wp_admin_app_get_all_statuses() );

		register_post_status( 'pitch', array( 'protected' => true ) );
		register_post_status(
			'archived',
			array(
				'protected'              => true,
				'show_in_admin_all_list' => false,
			)
		);
		self::factory()->post->create( array( 'post_status' => 'pitch' ) );
		self::factory()->post->create( array( 'post_status' => 'archived' ) );

		$statuses = wp_admin_app_get_all_statuses();
		$count    = $this->get_views( 'post' )['all']['count'];
		_unregister_post_status( 'pitch' );
		_unregister_post_status( 'archived' );

		$this->assertSame( array( 'draft', 'future', 'pending', 'pitch', 'private', 'publish' ), $statuses );
		$this->assertSame( 1, $count );
	}

	/**
	 * @covers ::wp_admin_app_register_post_type
	 * @covers ::wp_admin_app_post_view_config
	 */
	public function test_post_types_of_plugins_have_the_list_of_posts() {
		register_taxonomy(
			'app_genre',
			'app_story',
			array(
				'show_admin_column' => true,
				'show_in_rest'      => true,
			)
		);
		// Plugins register a post type again to change it.
		for ( $i = 0; $i < 2; $i++ ) {
			register_post_type(
				'app_story',
				array(
					'show_ui'      => true,
					'show_in_rest' => true,
					'taxonomies'   => array( 'app_genre' ),
				)
			);
		}
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'app_story',
				'post_status' => 'draft',
			)
		);

		$config = wp_get_entity_view_config( 'postType', 'app_story' );
		$views  = $this->get_views( 'app_story' );
		$this->assertSame( array( 'app_genre', 'status', 'date' ), $config['default_view']['fields'], 'A post type without authors has no column for them.' );
		$this->assertSame( 'date', $config['default_view']['sort']['field'] );
		$this->assertFalse( $config['default_view']['showLevels'] );
		$this->assertSame( 1, $views['drafts']['count'] );

		wp_delete_post( $id, true );
		unregister_post_type( 'app_story' );
		unregister_taxonomy( 'app_genre' );
	}

	/**
	 * @covers ::wp_admin_app_register_post_type
	 * @covers ::wp_admin_app_page_query
	 */
	public function test_hierarchical_post_types_are_listed_below_their_parent() {
		register_post_type(
			'app_project',
			array(
				'show_ui'      => true,
				'show_in_rest' => true,
				'hierarchical' => true,
			)
		);
		$parent = self::factory()->post->create(
			array(
				'post_type'  => 'app_project',
				'post_title' => 'Website',
			)
		);
		self::factory()->post->create(
			array(
				'post_type'   => 'app_project',
				'post_title'  => 'A child',
				'post_parent' => $parent,
			)
		);
		$GLOBALS['wp_rest_server'] = null;

		$request = new WP_REST_Request( 'GET', '/wp/v2/app_project' );
		$request->set_query_params( array( 'orderby_hierarchy' => true ) );
		$data = rest_do_request( $request )->get_data();
		$view = wp_get_entity_view_config( 'postType', 'app_project' )['default_view'];
		unregister_post_type( 'app_project' );

		$this->assertSame( array( 0, 1 ), wp_list_pluck( $data, 'level' ) );
		$this->assertTrue( $view['showLevels'] );
		$this->assertSame( 'title', $view['sort']['field'] );
	}

	/**
	 * @covers ::wp_admin_app_page_query
	 */
	public function test_pages_are_listed_below_their_parent() {
		$this->create_pages();

		$this->assertSame(
			array(
				'A'   => 0,
				'A1'  => 1,
				'A1a' => 2,
				'B'   => 0,
				'B1'  => 1,
			),
			$this->get_levels()
		);
	}

	/**
	 * @covers ::wp_admin_app_page_query
	 */
	public function test_hierarchy_continues_on_the_next_page() {
		$this->create_pages();

		$this->assertSame(
			array(
				'A1a' => 2,
				'B'   => 0,
			),
			$this->get_levels(
				array(
					'per_page' => 2,
					'page'     => 2,
				)
			)
		);
	}

	/**
	 * @covers ::wp_admin_app_page_query
	 */
	public function test_pages_without_their_parent_in_the_results_are_at_the_top() {
		$this->create_pages();

		$this->assertSame( array( 'A1' => 0 ), $this->get_levels( array( 'search' => 'kettle' ) ) );
		$this->assertSame( array(), $this->get_levels( array( 'search' => 'no such page' ) ) );
	}

	/**
	 * @covers ::wp_admin_app_page_query
	 */
	public function test_pages_that_are_their_own_ancestors_are_listed() {
		$ids = $this->create_pages();
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_parent' => $ids['A1a'] ), array( 'ID' => $ids['A'] ) );

		$this->assertSameSetsWithIndex(
			array(
				'A'   => 0,
				'A1'  => 0,
				'A1a' => 0,
				'B'   => 0,
				'B1'  => 1,
			),
			$this->get_levels()
		);
	}

	/**
	 * @covers ::wp_admin_app_page_query
	 */
	public function test_other_requests_for_pages_do_not_change() {
		$this->create_pages();

		$data = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/pages' ) )->get_data();

		$this->assertCount( 5, $data );
		$this->assertArrayNotHasKey( 'level', $data[0] );
	}

	/**
	 * @covers ::wp_admin_app_page_query
	 */
	public function test_many_pages_are_not_sorted_into_a_tree() {
		$request = new WP_REST_Request( 'GET', '/wp/v2/pages' );
		$request->set_query_params( array( 'orderby_hierarchy' => true ) );
		$args = array(
			'post_type' => 'page',
			'orderby'   => 'title',
		);
		add_filter(
			'posts_pre_query',
			static function () {
				return array_map(
					static function ( $id ) {
						return (object) array(
							'ID'          => $id,
							'post_parent' => 0,
						);
					},
					range( 1, 5001 )
				);
			}
		);

		$this->assertSame( $args, wp_admin_app_page_query( $args, $request ) );
	}

	/**
	 * @covers ::wp_admin_app_date_order
	 */
	public function test_posts_with_the_same_date_have_a_fixed_order() {
		$ids = self::factory()->post->create_many( 3, array( 'post_date' => '2030-01-01 10:00:00' ) );

		foreach ( array(
			'asc'  => $ids,
			'desc' => array_reverse( $ids ),
		) as $order => $expected ) {
			$request = new WP_REST_Request( 'GET', '/wp/v2/posts' );
			$request->set_query_params(
				array(
					'context' => 'edit',
					'status'  => 'publish,future',
					'include' => $ids,
					'order'   => $order,
				)
			);
			$this->assertSame( $expected, wp_list_pluck( rest_do_request( $request )->get_data(), 'id' ) );
		}
	}
}
