<?php

/**
 * Tests the logo of the site on the login screen.
 *
 * @group login
 *
 * @covers ::_wp_get_login_site_logo
 * @covers ::_wp_is_light_logo
 */
class Tests_Login_WpGetLoginSiteLogo extends WP_UnitTestCase {

	private $files = array();

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . WPINC . '/login-page.php';
	}

	public function tear_down() {
		array_map( 'unlink', $this->files );
		remove_theme_mod( 'custom_logo' );
		parent::tear_down();
	}

	/**
	 * Creates a transparent picture with a bar in a color.
	 */
	private function create_logo( $width, $height, $color ) {
		$image = imagecreatetruecolor( $width, $height );
		imagesavealpha( $image, true );
		imagefill( $image, 0, 0, imagecolorallocatealpha( $image, 0, 0, 0, 127 ) );
		imagefilledrectangle( $image, 0, 0, $width, intdiv( $height, 2 ), imagecolorallocate( $image, ...$color ) );
		return $this->create_attachment( 'png', static fn( $file ) => imagepng( $image, $file ), $width, $height );
	}

	private function create_attachment( $type, $write, $width = 0, $height = 0 ) {
		$file          = wp_upload_dir()['path'] . '/' . wp_unique_id( 'login-logo-' ) . ".$type";
		$this->files[] = $file;
		wp_mkdir_p( dirname( $file ) );
		$write( $file );
		$id = self::factory()->attachment->create_object( $file, 0, array( 'post_mime_type' => 'svg' === $type ? 'image/svg+xml' : 'image/png' ) );
		if ( $width ) {
			wp_update_attachment_metadata(
				$id,
				array(
					'width'  => $width,
					'height' => $height,
					'file'   => _wp_relative_upload_path( $file ),
				)
			);
		}
		return $id;
	}

	public function test_a_site_without_a_logo_has_none() {
		$this->assertNull( _wp_get_login_site_logo() );
	}

	public function test_the_logo_comes_before_the_icon_and_fits() {
		update_option( 'site_icon', $this->create_logo( 512, 512, array( 200, 0, 0 ) ) );
		$logo = _wp_get_login_site_logo();
		$this->assertTrue( $logo['is_icon'] );
		$this->assertStringContainsString( 'width="48" height="48"', $logo['html'] );

		set_theme_mod( 'custom_logo', $this->create_logo( 900, 240, array( 200, 0, 0 ) ) );
		$logo = _wp_get_login_site_logo();
		$this->assertFalse( $logo['is_icon'] );
		$this->assertFalse( $logo['is_light'] );
		$this->assertStringContainsString( 'width="240" height="64"', $logo['html'] );
		$this->assertStringContainsString( 'alt="%s"', $logo['html'] );

		add_filter( 'use_site_logo_on_login', '__return_false' );
		$this->assertNull( _wp_get_login_site_logo() );
	}

	public function test_a_white_logo_needs_something_dark() {
		$this->assertTrue( _wp_is_light_logo( $this->create_logo( 90, 40, array( 255, 255, 255 ) ) ) );
		$this->assertFalse( _wp_is_light_logo( $this->create_logo( 90, 40, array( 240, 200, 0 ) ) ) );
	}

	/**
	 * @dataProvider data_svg
	 */
	public function test_the_colors_of_an_svg( $svg, $expected ) {
		$id = $this->create_attachment( 'svg', static fn( $file ) => file_put_contents( $file, "<svg xmlns=\"http://www.w3.org/2000/svg\">$svg</svg>" ) );
		$this->assertSame( $expected, _wp_is_light_logo( $id ) );
	}

	public static function data_svg() {
		return array(
			'white'                   => array( '<path fill="#fff" d="M0 0"/><path style="fill:#FFFFFF;" d="M0 0"/>', true ),
			'white and a color'       => array( '<path fill="#fff" d="M0 0"/><path fill="#e4572e" d="M0 0"/>', false ),
			'a color in a stylesheet' => array( '<style>.a{fill:#123456}</style><path fill="white" d="M0 0"/>', false ),
			'no color, so black'      => array( '<path d="M0 0"/>', false ),
		);
	}
}
