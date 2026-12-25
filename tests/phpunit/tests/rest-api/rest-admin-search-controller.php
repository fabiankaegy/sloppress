<?php
/**
 * Tests for the search of the command palette.
 *
 * @package WordPress
 * @subpackage REST API
 *
 * @group restapi
 * @group admin-app
 *
 * @covers WP_REST_Admin_Search_Controller
 */
class Tests_REST_WpRestAdminSearchController extends WP_UnitTestCase {

	private static $admin;
	private static $author;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin  = $factory->user->create(
			array(
				'role'         => 'administrator',
				'display_name' => 'Harriet Harbour',
				'user_email'   => 'harriet@example.org',
			)
		);
		self::$author = $factory->user->create( array( 'role' => 'author' ) );
	}

	private function search( $search ) {
		$request = new WP_REST_Request( 'GET', '/wp-block-editor/v1/admin-search' );
		$request->set_param( 'search', $search );
		return rest_do_request( $request );
	}

	private function find( $search ) {
		return array_column( $this->search( $search )->get_data(), null, 'name' );
	}

	public function test_is_only_for_people_who_can_edit() {
		$this->assertSame( 401, $this->search( 'a' )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->search( 'a' )->get_status() );
	}

	public function test_finds_all_kinds_of_content() {
		wp_set_current_user( self::$admin );
		$page = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'The harbour',
				'post_status' => 'draft',
			)
		);
		$file = self::factory()->attachment->create( array( 'post_title' => 'Harbour map' ) );
		$term = self::factory()->category->create( array( 'name' => 'Harbours' ) );
		$bin  = self::factory()->post->create(
			array(
				'post_title'  => 'Old harbour',
				'post_status' => 'trash',
			)
		);

		$items = $this->find( 'harbour' );
		$this->assertSame( 'Page, Draft', $items[ "page-$page" ]['kind'] );
		$this->assertSame( admin_url( "post.php?post=$page&action=edit" ), $items[ "page-$page" ]['url'] );
		$this->assertSame( 'File', $items[ "attachment-$file" ]['kind'] );
		$this->assertSame( 'Category', $items[ "category-$term" ]['kind'] );
		$this->assertArrayNotHasKey( "post-$bin", $items );
		if ( ! is_multisite() ) {
			$this->assertSame( 'harriet@example.org', $items[ 'user-' . self::$admin ]['path'] );
		}
	}

	public function test_finds_a_post_by_its_id_and_address() {
		$this->set_permalink_structure( '/%postname%/' );
		wp_set_current_user( self::$admin );
		$post = self::factory()->post->create( array( 'post_title' => 'Regatta' ) );
		$this->assertArrayHasKey( "post-$post", $this->find( (string) $post ) );
		$this->assertArrayHasKey( "post-$post", $this->find( get_permalink( $post ) ) );
	}

	public function test_finds_templates_of_the_theme_and_of_people() {
		switch_theme( 'block-theme' );
		wp_set_current_user( self::$admin );
		$post = self::factory()->post->create(
			array(
				'post_type'  => 'wp_template',
				'post_name'  => 'harbour-page',
				'post_title' => 'Pier',
			)
		);
		wp_set_object_terms( $post, 'block-theme', 'wp_theme' );
		$other = self::factory()->post->create(
			array(
				'post_type'  => 'wp_template',
				'post_name'  => 'pier-of-another-theme',
				'post_title' => 'Pier',
			)
		);
		wp_set_object_terms( $other, 'another-theme', 'wp_theme' );

		$items = $this->find( 'pier' );
		$this->assertSame( array( 'wp_template-block-theme//harbour-page' ), array_keys( $items ) );

		// Everything has the same name and title as in the Site Editor.
		foreach ( array( 'wp_template', 'wp_template_part' ) as $type ) {
			foreach ( get_block_templates( array(), $type ) as $template ) {
				$items = $this->find( $template->title );
				$this->assertArrayHasKey( "$type-$template->id", $items );
				$this->assertSame( $template->title, $items[ "$type-$template->id" ]['label'] );
			}
		}
	}

	public function test_an_author_only_finds_what_they_can_edit() {
		$other = self::factory()->post->create(
			array(
				'post_title'  => 'Harbour of others',
				'post_author' => self::$admin,
			)
		);
		$own   = self::factory()->post->create(
			array(
				'post_title'  => 'My harbour',
				'post_author' => self::$author,
			)
		);
		self::factory()->category->create( array( 'name' => 'Harbours' ) );

		wp_set_current_user( self::$author );
		$this->assertSame( array( "post-$own" ), array_keys( $this->find( 'harbour' ) ) );
		$this->assertSame( array(), $this->find( (string) $other ) );
		$this->assertSame( array(), $this->find( 'harriet' ) );
	}

	/**
	 * @group ms-required
	 */
	public function test_finds_the_sites_and_users_of_a_network() {
		$site    = self::factory()->blog->create(
			array(
				'path'  => '/studio/',
				'title' => 'Studio',
			)
		);
		$user    = self::factory()->user->create( array( 'display_name' => 'Studio Person' ) );
		$request = new WP_REST_Request( 'GET', '/wp-block-editor/v1/admin-search' );
		$request->set_param( 'search', 'studio' );
		$request->set_param( 'scope', 'network' );
		remove_user_from_blog( $user, get_current_blog_id() );

		wp_set_current_user( self::$admin );
		$this->assertSame( 403, rest_do_request( $request )->get_status(), 'The administrator of a site can not manage the network.' );

		grant_super_admin( self::$admin );
		$items = array_column( rest_do_request( $request )->get_data(), null, 'name' );
		revoke_super_admin( self::$admin );
		$this->assertSame( array( "site-$site", "user-$user" ), array_keys( $items ) );
		$this->assertSame( 'Studio', $items[ "site-$site" ]['label'] );
		$this->assertSame( network_admin_url( "site-info.php?id=$site" ), $items[ "site-$site" ]['url'] );
		$this->assertSame( network_admin_url( "user-edit.php?user_id=$user" ), $items[ "user-$user" ]['url'] );
	}
}
