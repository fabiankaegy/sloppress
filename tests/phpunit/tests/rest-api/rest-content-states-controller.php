<?php
/**
 * Unit tests covering WP_REST_Content_States_Controller.
 *
 * @package WordPress
 * @subpackage REST_API
 *
 * @group restapi
 *
 * @covers WP_REST_Content_States_Controller
 */
class Tests_REST_Content_States_Controller extends WP_Test_REST_TestCase {

	private function get( string $path, array $params ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', "/wp-block-editor/v1/content-states$path" );
		$request->set_query_params( $params );
		return rest_get_server()->dispatch( $request );
	}

	public function test_says_which_states_posts_are_in() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$term = self::factory()->category->create( array( 'slug' => 'news' ) );
		$id   = self::factory()->post->create( array( 'post_category' => array( $term ) ) );
		$data = $this->get( '', array( 'include' => "$id,999999" ) )->get_data();

		$this->assertSame( array( $id ), wp_list_pluck( $data, 'id' ) );
		$states = (array) $data[0]['states'];
		$this->assertTrue( $states['-category-news'] );
		$this->assertTrue( $states['-no-image'] );
		$this->assertFalse( $states['-sticky'] );
	}

	public function test_leaves_out_posts_that_someone_can_not_read() {
		$id = self::factory()->post->create( array( 'post_status' => 'private' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$this->assertSame( array(), $this->get( '', array( 'include' => $id ) )->get_data() );
	}

	public function test_finds_an_example() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		self::factory()->post->create();
		$sticky = self::factory()->post->create( array( 'post_date' => '2020-01-01 00:00:00' ) );
		stick_post( $sticky );
		$get = fn( $state ) => $this->get(
			'/example',
			array(
				'post_type' => 'post',
				'state'     => $state,
			)
		)->get_data()['id'];

		$this->assertSame( $sticky, $get( '-sticky' ) );
		$this->assertNull( $get( '-protected' ) );
		$this->assertNull( $get( '-unknown' ) );
	}

	public function test_is_only_for_people_who_write() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->get( '', array( 'include' => 1 ) )->get_status() );
		$this->assertSame(
			403,
			$this->get(
				'/example',
				array(
					'post_type' => 'post',
					'state'     => '-sticky',
				)
			)->get_status()
		);
	}
}
