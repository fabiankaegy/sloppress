<?php
/**
 * Unit tests covering WP_REST_Bits_Controller functionality.
 *
 * @package WordPress
 * @subpackage REST API
 *
 * @group restapi
 * @group bits
 *
 * @covers WP_REST_Bits_Controller
 */
class WP_REST_Bits_Controller_Test extends WP_UnitTestCase {

	private static int $author_id;
	private static int $subscriber_id;
	private static int $post_id;
	private static int $private_post_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$author_id       = $factory->user->create( array( 'role' => 'author' ) );
		self::$subscriber_id   = $factory->user->create( array( 'role' => 'subscriber' ) );
		self::$post_id         = $factory->post->create( array( 'post_title' => 'First' ) );
		self::$private_post_id = $factory->post->create(
			array(
				'post_title'  => 'Secret',
				'post_status' => 'private',
			)
		);
	}

	public function set_up() {
		parent::set_up();
		register_block_bindings_source(
			'test/value',
			array(
				'label'              => 'Value',
				'uses_context'       => array( 'postId' ),
				'get_value_callback' => static fn( $args, $block ) => sprintf(
					'<em>%s</em><script>x</script> %s %s',
					get_the_title( $block->context['postId'] ?? 0 ),
					get_the_ID(),
					$args['size']
				),
				'fields'             => array(
					array(
						'label'    => 'Value',
						'settings' => array(
							'size' => array(
								'label'   => 'Size',
								'default' => 's',
							),
						),
					),
				),
			)
		);
	}

	public function tear_down() {
		unregister_block_bindings_source( 'test/value' );
		parent::tear_down();
	}

	private function request( array $params ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/wp-block-editor/v1/bit' );
		$request->set_query_params( $params + array( 'name' => 'test/value' ) );
		return rest_get_server()->dispatch( $request );
	}

	public function test_register_routes() {
		$this->assertArrayHasKey( '/wp-block-editor/v1/bit', rest_get_server()->get_routes() );
	}

	public function test_returns_the_value_as_safe_html() {
		wp_set_current_user( self::$author_id );
		$response = $this->request(
			array(
				'attributes'    => array( 'size' => 'l' ),
				'block_context' => array( 'postId' => self::$post_id ),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'value' => '<em>First</em> ' . self::$post_id . ' l' ), $response->get_data() );
	}

	public function test_returns_null_without_the_source() {
		wp_set_current_user( self::$author_id );

		$this->assertSame( array( 'value' => null ), $this->request( array( 'name' => 'gone/value' ) )->get_data() );
	}

	/**
	 * @dataProvider data_no_access
	 */
	public function test_checks_access( string $user, string $post, int $status ) {
		wp_set_current_user( $user ? self::${ $user } : 0 );
		$context = $post ? array( 'postId' => self::${ $post } ) : array();

		$response = $this->request( array( 'block_context' => $context ) );
		$this->assertSame( $status, $response->get_status() );
		$this->assertSame( 'rest_cannot_read_bit', $response->get_data()['code'] );
	}

	public function data_no_access() {
		return array(
			'visitor'                => array( '', '', 401 ),
			'subscriber'             => array( 'subscriber_id', 'post_id', 403 ),
			'author, a private post' => array( 'author_id', 'private_post_id', 403 ),
		);
	}

	public function test_refuses_other_context() {
		wp_set_current_user( self::$author_id );

		$this->assertSame( 400, $this->request( array( 'block_context' => array( 'other' => 'x' ) ) )->get_status() );
	}

	public function test_returns_the_items_of_a_list() {
		register_block_bindings_source(
			'test/prices',
			array(
				'label'              => 'Prices',
				'get_value_callback' => static fn() => array(
					array(
						'size'   => 'Small',
						'secret' => 'Nobody declared this',
					),
				),
				'fields'             => array(
					array(
						'type'  => 'list',
						'items' => array(
							array( 'args' => array( 'property' => 'size' ) ),
							array( 'args' => array( 'property' => 'price' ) ),
						),
					),
				),
			)
		);
		wp_set_current_user( self::$author_id );
		$data = $this->request( array( 'name' => 'test/prices' ) )->get_data();
		unregister_block_bindings_source( 'test/prices' );

		$this->assertNull( $data['value'] );
		$this->assertEquals(
			array(
				(object) array(
					'size'  => 'Small',
					'price' => null,
				),
			),
			$data['items']
		);
	}
}
