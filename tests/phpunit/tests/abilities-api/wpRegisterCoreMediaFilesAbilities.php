<?php
/**
 * Tests for the abilities `core/media-update` and `core/media-upload`.
 *
 * @package WordPress
 * @subpackage Abilities_API
 *
 * @covers WP_Abilities_Media_Files
 *
 * @group abilities-api
 * @group media
 */
class Tests_Abilities_API_WpRegisterCoreMediaFilesAbilities extends WP_UnitTestCase {

	const IMAGE = DIR_TESTDATA . '/images/canola.jpg';

	/**
	 * Answers of other servers by address. A string is a file.
	 *
	 * @var array<string, string|int>
	 */
	private $answers = array();

	/**
	 * Arguments of the last request.
	 *
	 * @var array
	 */
	private $request = array();

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		remove_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		remove_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		add_action( 'wp_abilities_api_categories_init', 'wp_register_core_ability_categories' );
		add_action( 'wp_abilities_api_init', 'wp_register_core_abilities' );
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	public static function tear_down_after_class(): void {
		add_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		add_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		foreach ( wp_get_abilities() as $ability ) {
			wp_unregister_ability( $ability->get_name() );
		}
		foreach ( wp_get_ability_categories() as $category ) {
			wp_unregister_ability_category( $category->get_slug() );
		}

		parent::tear_down_after_class();
	}

	public function set_up(): void {
		parent::set_up();
		$this->log_in( 'editor' );
		add_filter(
			'pre_http_request',
			function ( $response, $request, $url ) {
				$this->request = $request;
				$answer        = $this->answers[ $url ] ?? 404;
				if ( is_string( $answer ) ) {
					copy( $answer, $request['filename'] );
				}
				return array(
					'headers'  => array(),
					'body'     => '',
					'response' => array(
						'code'    => is_string( $answer ) ? 200 : $answer,
						'message' => '',
					),
					'cookies'  => array(),
					'filename' => $request['filename'],
				);
			},
			10,
			3
		);
	}

	public function tear_down(): void {
		$this->remove_added_uploads();
		parent::tear_down();
	}

	private function log_in( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	private function upload( array $input ) {
		return wp_get_ability( 'core/media-upload' )->execute( $input );
	}

	private function update( array ...$items ) {
		return wp_get_ability( 'core/media-update' )->execute( compact( 'items' ) );
	}

	public function test_uploads_a_file_from_an_address() {
		$this->answers['https://example.org/a/canola.jpg?size=1'] = self::IMAGE;

		$post   = self::factory()->post->create();
		$result = $this->upload(
			array(
				'url'                => 'https://example.org/a/canola.jpg?size=1',
				'alt_text'           => 'A "yellow" field',
				'caption'            => 'Canola',
				'featured_image_for' => array( $post ),
			)
		);

		$this->assertNotWPError( $result );
		$this->assertSame( 'image/jpeg', $result['mime_type'] );
		$this->assertSame( array( 640, 480 ), array( $result['width'], $result['height'] ) );
		$this->assertSame( 'A "yellow" field', get_post_meta( $result['id'], '_wp_attachment_image_alt', true ) );
		$this->assertSame( 'Canola', get_post( $result['id'] )->post_excerpt );
		$this->assertSame( $result['id'], get_post_thumbnail_id( $post ) );
		$this->assertArrayNotHasKey( 'hint', $result );
		// The block can be inserted as it is.
		$this->assertStringContainsString( 'alt="A &quot;yellow&quot; field"', WP_Block_Markup::create( array( $result['block'] ) ) );
		// Private addresses are refused, and a large file does not fill the disk.
		$this->assertTrue( $this->request['reject_unsafe_urls'] );
		$this->assertSame( wp_max_upload_size() + 1, $this->request['limit_response_size'] );
	}

	public function test_uploads_data_and_finds_the_type() {
		$result = $this->upload(
			array(
				'data'      => 'data:image/jpeg;base64,' . base64_encode( file_get_contents( self::IMAGE ) ),
				'file_name' => 'field',
			)
		);

		$this->assertStringEndsWith( '/field.jpg', $result['url'] );
		$this->assertStringContainsString( 'no alternative text', $result['hint'] );
	}

	/**
	 * @dataProvider data_files_that_are_refused
	 *
	 * @param array  $input Input of the ability.
	 * @param string $code  Code of the error.
	 */
	public function test_refuses_files( array $input, string $code ) {
		$fake = get_temp_dir() . 'fake-image.jpg';
		file_put_contents( $fake, '<?php echo 1;' );
		$this->answers = array(
			'https://example.org/fake.jpg'  => $fake,
			'https://example.org/error.jpg' => 500,
		);
		$before        = wp_count_attachments()->trash + array_sum( (array) wp_count_attachments() );
		$result        = $this->upload( $input );
		unlink( $fake );

		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $before, wp_count_attachments()->trash + array_sum( (array) wp_count_attachments() ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function data_files_that_are_refused(): array {
		$get_data = static fn( string $content, string $file_name ): array => array(
			'data'      => base64_encode( $content ),
			'file_name' => $file_name,
		);
		return array(
			'code with the name of an image' => array( array( 'url' => 'https://example.org/fake.jpg' ), 'upload_error' ),
			'code'                           => array( $get_data( '<?php echo 1;', 'a.php' ), 'upload_error' ),
			'SVG'                            => array( $get_data( '<svg xmlns="http://www.w3.org/2000/svg"></svg>', 'a.svg' ), 'upload_error' ),
			'error of the other server'      => array( array( 'url' => 'https://example.org/error.jpg' ), 'file_not_loaded' ),
			'empty file'                     => array( $get_data( '', 'a.jpg' ), 'empty_file' ),
			'broken data'                    => array(
				array(
					'data'      => '%%%',
					'file_name' => 'a.jpg',
				),
				'invalid_input',
			),
			'data without a name'            => array( array( 'data' => 'aa' ), 'invalid_input' ),
			'nothing'                        => array( array( 'alt_text' => 'A' ), 'invalid_input' ),
			'post that is not there'         => array( array( 'featured_image_for' => array( 999999 ) ) + $get_data( 'a', 'a.jpg' ), 'content_not_found' ),
		);
	}

	public function test_refuses_a_file_that_is_too_large() {
		add_filter( 'upload_size_limit', static fn() => 1000 );
		$this->answers['https://example.org/canola.jpg'] = self::IMAGE;

		$this->assertSame( 'file_too_large', $this->upload( array( 'url' => 'https://example.org/canola.jpg' ) )->get_error_code() );
	}

	/**
	 * A client sends a request again when loading the file takes too long.
	 */
	public function test_the_same_upload_is_only_there_once() {
		$input = array(
			'data'      => base64_encode( file_get_contents( self::IMAGE ) ),
			'file_name' => 'canola.jpg',
		);

		$this->assertSame( $this->upload( $input )['id'], $this->upload( $input )['id'] );
	}

	public function test_changes_many_files_and_takes_it_back() {
		$ids  = self::factory()->attachment->create_many(
			2,
			array(
				'post_title'   => 'Old',
				'post_excerpt' => '',
			)
		);
		$both = array(
			array(
				'id'       => $ids[0],
				'alt_text' => 'First \\ "one"',
			),
			array(
				'id'      => $ids[1],
				'title'   => 'New',
				'caption' => 'Text',
			),
		);

		$result = $this->update( ...$both );
		$this->assertSame( 'First \\ "one"', get_post_meta( $ids[0], '_wp_attachment_image_alt', true ) );
		$this->assertSame( array( 'New', 'Text' ), array( get_post( $ids[1] )->post_title, get_post( $ids[1] )->post_excerpt ) );
		$this->assertSame( 'Old', get_post( $ids[0] )->post_title );

		// The old values are a change, too.
		$this->update( ...$result['before'] );
		$this->assertSame( '', get_post_meta( $ids[0], '_wp_attachment_image_alt', true ) );
		$this->assertSame( array( 'Old', '' ), array( get_post( $ids[1] )->post_title, get_post( $ids[1] )->post_excerpt ) );
	}

	public function test_makes_an_image_the_featured_one() {
		$old   = self::factory()->attachment->create_upload_object( self::IMAGE );
		$image = self::factory()->attachment->create_upload_object( self::IMAGE );
		$posts = self::factory()->post->create_many( 2 );
		set_post_thumbnail( $posts[0], $old );

		$result = $this->update(
			array(
				'id'                 => $image,
				'featured_image_for' => $posts,
			)
		);
		$this->assertSame( array( $image, $image ), array_map( 'get_post_thumbnail_id', $posts ) );
		$this->assertSame(
			array(
				$posts[0] => $old,
				$posts[1] => 0,
			),
			(array) $result['featured_image_before']
		);
	}

	/**
	 * Either all of them, or none.
	 */
	public function test_people_only_change_their_own_files() {
		$other = self::factory()->attachment->create( array( 'post_author' => 1 ) );
		$this->log_in( 'author' );
		$own   = self::factory()->attachment->create( array( 'post_author' => get_current_user_id() ) );
		$error = $this->update(
			array(
				'id'    => $own,
				'title' => 'Changed',
			),
			array(
				'id'    => $other,
				'title' => 'Changed',
			)
		);

		$this->assertSame( 'media_not_found', $error->get_error_code() );
		$this->assertStringStartsWith( 'items[1].id: ', $error->get_error_message() );
		$this->assertNotSame( 'Changed', get_post( $own )->post_title );

		$this->log_in( 'contributor' );
		$this->assertWPError( $this->upload( array( 'url' => 'https://example.org/canola.jpg' ) ) );
	}
}
