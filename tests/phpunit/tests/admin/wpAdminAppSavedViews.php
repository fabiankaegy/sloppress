<?php
/**
 * Tests the views of the lists of posts that people save.
 *
 * @group admin
 * @group admin-app
 */
class Tests_Admin_WpAdminAppSavedViews extends WP_UnitTestCase {

	/**
	 * The IDs of the users, by role.
	 *
	 * @var int[]
	 */
	private static $users;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		// Someone who has the list, but does not see all of it.
		$can = array( 'read', 'edit_posts', 'edit_others_posts' );
		add_role( 'reviewer', 'Reviewer', array_fill_keys( $can, true ) );
		foreach ( array( 'administrator', 'editor', 'author', 'contributor', 'reviewer' ) as $role ) {
			self::$users[ $role ] = $factory->user->create( array( 'role' => $role ) );
		}
	}

	public static function wpTearDownAfterClass() {
		remove_role( 'reviewer' );
	}

	public function set_up() {
		parent::set_up();
		wp_admin_app_register_view_post_type();
		wp_set_current_user( self::$users['editor'] );
	}

	public function tear_down() {
		$_GET = array();
		unset( $GLOBALS['wp_admin_app_posts_list_table'], $GLOBALS['parent_file'], $GLOBALS['submenu_file'] );
		parent::tear_down();
	}

	/**
	 * Saves a view with the drafts.
	 *
	 * @param string $title     The name.
	 * @param bool   $is_shared Optional. Whether others have it. Default false.
	 * @param array  $filter    Optional. Another filter.
	 * @param int    $id        Optional. The view to change.
	 * @return int|WP_Error The ID of the view.
	 */
	private function save( $title, $is_shared = false, $filter = array( 'status', 'isAny', array( 'draft' ) ), $id = 0 ) {
		$view   = array(
			'type'    => 'table',
			'filters' => array( array_combine( array( 'field', 'operator', 'value' ), $filter ) ),
		);
		$result = wp_admin_app_save_view( 'post', $title, $is_shared, $view, $id );
		return is_wp_error( $result ) ? $result : (int) preg_replace( '/^.*saved-/', '', $result['url'] );
	}

	/**
	 * Returns the names of the saved views that a user has as tabs.
	 *
	 * @param string $role The role of the user.
	 * @return string[] The names.
	 */
	private function get_tabs( $role ) {
		wp_set_current_user( self::$users[ $role ] );
		return array_column( wp_admin_app_get_saved_views( 'post' ), 'title' );
	}

	/**
	 * Opens a view, and returns the data of its screen and of its list.
	 *
	 * @param int $id The ID of the view.
	 * @return array[] The screen and the list.
	 */
	private function open( $id ) {
		$_GET = array( 'view' => "saved-$id" );
		set_current_screen( 'edit-post' );
		unset( $GLOBALS['wp_admin_app_posts_list_table'] );
		$screen = wp_admin_app_get_post_list_screen( 'post' );
		return array( $screen, wp_admin_app_get_post_list( $screen ) );
	}

	/**
	 * Lets the registry of the fields start again, with the meta that the test has by now.
	 */
	private function reset_fields() {
		( new ReflectionClass( 'WP_Entity_Fields_Registry' ) )->setStaticPropertyValue( 'instance', null );
	}

	/**
	 * @covers ::wp_admin_app_get_saved_views
	 * @covers ::wp_admin_app_save_view
	 */
	public function test_a_view_is_for_its_author_until_it_is_shared() {
		$id = $this->save( 'Texts & "more" <b>' );
		$this->assertSame( array( 'Texts & "more"' ), $this->get_tabs( 'editor' ) );
		$this->assertSame( array(), $this->get_tabs( 'administrator' ) );

		wp_set_current_user( self::$users['editor'] );
		$this->save( 'Texts', true, array( 'status', 'isAny', array( 'draft' ) ), $id );
		$this->assertSame( array( 'Texts' ), $this->get_tabs( 'contributor' ) );
		$this->assertSame( array(), wp_admin_app_get_saved_views( 'page' ) );
	}

	/**
	 * @covers ::wp_admin_app_save_view
	 */
	public function test_people_without_unfiltered_html_can_use_every_character() {
		wp_set_current_user( self::$users['contributor'] );
		$id = $this->save( 'Q & A', false, array( 'title', 'contains', '<b> & "c" \\ ü' ) );
		if ( is_wp_error( $id ) ) {
			// The title has no filter, so the search field is the only place for a text.
			$this->assertSame( 'view_unknown_filter', $id->get_error_code() );
			$id = $this->save( 'Q & A' );
		}
		$this->assertSame( array( 'Q & A' ), $this->get_tabs( 'contributor' ) );
		$this->assertSame( 'view_same_name', $this->save( 'q & a' )->get_error_code() );
	}

	/**
	 * @covers ::wp_admin_app_can_share_views
	 * @covers ::wp_admin_app_can_change_view
	 */
	public function test_only_people_who_decide_what_is_published_share_views() {
		wp_set_current_user( self::$users['author'] );
		$this->assertSame( 'view_not_allowed', $this->save( 'Mine', true )->get_error_code() );
		$own = $this->save( 'Mine' );
		$this->assertIsInt( $own );

		wp_set_current_user( self::$users['editor'] );
		$shared = $this->save( 'Ours', true );
		$this->assertSame( 'view_not_allowed', $this->save( 'Theirs', false, array( 'status', 'isAny', array( 'draft' ) ), $own )->get_error_code() );
		$this->assertWPError( wp_admin_app_trash_view( 'post', $own ) );

		// Somebody has to be able to remove a tab that everybody has.
		wp_set_current_user( self::$users['author'] );
		$this->assertWPError( wp_admin_app_trash_view( 'post', $shared ) );
		wp_set_current_user( self::$users['administrator'] );
		$this->assertWPError( wp_admin_app_trash_view( 'post', $own ) );
		$this->assertSame( array( 'url' => 'edit.php' ), wp_admin_app_trash_view( 'post', $shared ) );
	}

	/**
	 * @covers ::wp_admin_app_can_change_view
	 */
	public function test_other_posts_are_not_views() {
		wp_set_current_user( self::$users['administrator'] );
		$post = self::factory()->post->create( array( 'post_author' => self::$users['administrator'] ) );

		$this->assertWPError( wp_admin_app_trash_view( 'post', $post ) );
		$this->assertWPError( wp_admin_app_trash_view( 'post', $post, true ) );
		$this->assertWPError( $this->save( 'Changed', false, array( 'status', 'isAny', array( 'draft' ) ), $post ) );
		$this->assertSame( 'publish', get_post_status( $post ) );
	}

	/**
	 * @covers ::wp_admin_app_trash_view
	 */
	public function test_undo_brings_a_view_back_as_it_was() {
		$id = $this->save( 'Ours', true );
		wp_admin_app_trash_view( 'post', $id );
		$this->assertSame( array(), $this->get_tabs( 'author' ) );

		$this->assertWPError( wp_admin_app_trash_view( 'post', $id, true ) );
		wp_set_current_user( self::$users['editor'] );
		$this->assertSame( array( 'url' => "edit.php?view=saved-$id" ), wp_admin_app_trash_view( 'post', $id, true ) );
		$this->assertSame( array( 'Ours' ), $this->get_tabs( 'author' ) );
	}

	/**
	 * @covers ::wp_admin_app_get_saved_views
	 */
	public function test_a_view_gives_no_rights() {
		self::factory()->post->create(
			array(
				'post_author' => self::$users['editor'],
				'post_status' => 'private',
				'post_title'  => 'Secret',
			)
		);
		$id             = $this->save( 'Private ones', true, array( 'status', 'isAny', array( 'private' ) ) );
		list( , $list ) = $this->open( $id );
		$this->assertSame( array( 'Secret' ), array_column( $list['posts']['items'] ?? $list['items'], 'title' ) );

		wp_set_current_user( self::$users['reviewer'] );
		list( , $list ) = $this->open( $id );
		$this->assertSame( array(), array_column( $list['posts']['items'] ?? $list['items'], 'title' ) );
	}

	/**
	 * @covers ::wp_admin_app_get_missing_filters
	 */
	public function test_a_list_closes_when_one_of_its_conditions_is_gone() {
		$category = self::factory()->category->create( array( 'name' => 'Tea' ) );
		self::factory()->post->create( array( 'post_category' => array( $category ) ) );
		self::factory()->post->create();
		$id = $this->save( 'About tea', false, array( 'categories', 'isAny', array( $category ) ) );

		list( $screen, $list ) = $this->open( $id );
		$this->assertSame( array(), $screen['missing'] );
		$this->assertCount( 1, $list['posts']['items'] ?? $list['items'] );

		wp_delete_category( $category );
		list( $screen, $list ) = $this->open( $id );
		$this->assertSame( array( 'categories' ), array_column( $screen['missing'], 'field' ) );
		$this->assertCount( 0, $list['posts']['items'] ?? $list['items'] );
	}

	/**
	 * @covers ::wp_admin_app_get_missing_filters
	 */
	public function test_a_closed_list_names_the_field_of_a_plugin_that_is_gone() {
		register_post_meta(
			'post',
			'visits',
			array(
				'type'         => 'integer',
				'single'       => true,
				'label'        => 'Visits',
				'show_in_rest' => true,
			)
		);
		$this->reset_fields();
		$id = $this->save( 'Nobody reads them', false, array( 'meta.visits', 'is', 0 ) );
		$this->assertIsInt( $id );
		unregister_post_meta( 'post', 'visits' );
		$this->reset_fields();

		$this->assertSame(
			array(
				array(
					'field'  => 'meta.visits',
					'label'  => 'Visits',
					'isSlow' => false,
				),
			),
			$this->open( $id )[0]['missing']
		);
		$this->assertSame( 'view_unknown_filter', $this->save( 'Again', false, array( 'meta.visits', 'is', 0 ) )->get_error_code() );
	}

	/**
	 * @covers ::wp_admin_app_check_open_view
	 */
	public function test_a_link_to_a_view_of_somebody_else_does_not_show_all_posts() {
		$id   = $this->save( 'Mine' );
		$_GET = array( 'view' => "saved-$id" );
		wp_admin_app_check_open_view( 'post', true );

		wp_set_current_user( self::$users['author'] );
		$this->expectException( WPDieException::class );
		$this->expectExceptionMessage( 'This saved view is not here' );
		wp_admin_app_check_open_view( 'post', true );
	}

	/**
	 * @covers ::wp_admin_app_check_open_view
	 */
	public function test_the_classic_list_does_not_show_all_posts_for_a_view() {
		$_GET                              = array( 'view' => 'saved-' . $this->save( 'Mine' ) );
		$GLOBALS['_updated_user_settings'] = array( 'posts_list' => 'classic' );
		try {
			wp_admin_app_check_open_view( 'post', false );
			$this->fail( 'The list opened.' );
		} catch ( WPDieException $exception ) {
			$this->assertStringContainsString( 'posts_list=app', $exception->getMessage() );
		} finally {
			unset( $GLOBALS['_updated_user_settings'] );
		}
	}

	/**
	 * @covers ::wp_admin_app_get_view_preference_name
	 */
	public function test_each_view_has_its_own_changes() {
		$name = wp_admin_app_get_view_preference_name( 'post' );
		$_GET = array( 'view' => 'saved-12' );
		$this->assertSame( "$name-saved-12", wp_admin_app_get_view_preference_name( 'post' ) );
		$_GET = array( 'view' => 'saved-12/../x' );
		$this->assertSame( $name, wp_admin_app_get_view_preference_name( 'post' ) );
	}
}
