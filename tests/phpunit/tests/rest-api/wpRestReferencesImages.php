<?php

/**
 * Tests for the images in the text of an assistant: which ones may show, and when they say all of a change.
 *
 * @covers ::_wp_get_local_image_url
 * @covers ::_wp_get_reference_image
 * @covers ::_wp_get_changed_image_texts
 *
 * @group ai-client
 */
class Tests_REST_wpRestReferencesImages extends WP_UnitTestCase {
	private string $uploads;

	public function set_up() {
		parent::set_up();
		wp_load_assistant();
		$this->uploads = wp_get_upload_dir()['baseurl'];
	}

	private function local( string $src, string $css_class = '' ): string {
		$img = new WP_HTML_Tag_Processor( '<img class="' . $css_class . '" src="' . $src . '">' );
		$img->next_tag();
		return _wp_get_local_image_url( $img );
	}

	private function file( string $file, array $args = array() ): int {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => $file,
				'post_mime_type' => 'image/jpeg',
			) + $args
		);
		wp_update_attachment_metadata(
			$id,
			array(
				'file'   => $file,
				'width'  => 900,
				'height' => 900,
				'sizes'  => array(
					'thumbnail' => array(
						'file'      => basename( $file, '.jpg' ) . '-150x150.jpg',
						'width'     => 150,
						'height'    => 150,
						'mime-type' => 'image/jpeg',
					),
				),
			)
		);
		return $id;
	}

	/** @dataProvider data_others */
	public function test_no_other_server( string $src ) {
		$this->assertSame( '', $this->local( str_replace( 'UP', $this->uploads, $src ) ) );
	}

	public function data_others() {
		$all = array( 'https://evil.example/a.jpg', '//evil.example/a.jpg', 'UP.evil.example/a.jpg', 'UP@evil.example/a.jpg', "https:\\\\evil.example/a.jpg", 'data:image/svg+xml,<svg>', 'javascript:1', '/wp-content/uploads/a.jpg' );
		return array_combine( $all, array_map( static fn( $a ) => array( $a ), $all ) );
	}

	/** @dataProvider data_not_uploads */
	public function test_only_a_file_of_the_uploads( string $path ) {
		$this->assertSame( '', $this->local( "$this->uploads/$path" ) );
	}

	public function data_not_uploads() {
		$all = array( '../../?add-to-cart=12', '..%2f..%2f?x=1', '%2e%2e/%2E%2e/wp-login.php?redirect_to=x', '..\\..\\?x=1', 'a.jpg?said=secret', 'a/./../../../?x', ".\t./../?x=1" );
		return array_combine( $all, array_map( static fn( $a ) => array( $a ), $all ) );
	}

	public function test_the_number_of_another_image() {
		$other = $this->file( '2024/05/cat.jpg' );
		$url   = "$this->uploads/2024/05/category.jpg";
		$this->assertSame( $url, $this->local( $url, "wp-image-$other" ) );
	}

	public function test_sizes_of_the_same_image() {
		$id = $this->file( '2024/05/cat.jpg' );
		$this->assertStringEndsWith( '/cat-150x150.jpg', $this->local( "$this->uploads/2024/05/cat-150x150.jpg", "wp-image-$id" ) );
	}

	public function test_the_number_of_a_file_with_another_address() {
		$id = $this->file( '2024/05/secret.jpg', array( 'post_status' => 'private' ) );
		$this->assertSame( "$this->uploads/a.jpg", $this->local( "$this->uploads/a.jpg", "wp-image-$id" ) );
	}

	private function image_for_reader( array $args ): string {
		$id = self::factory()->post->create( array( 'post_author' => self::factory()->user->create( array( 'role' => 'editor' ) ) ) + $args );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertFalse( current_user_can( 'edit_post', $id ) );
		return _wp_resolve_page_reference( $id )['data']['image'] ?? 'none';
	}

	public function test_a_block_that_visitors_do_not_get() {
		$content = '<!-- wp:image {"metadata":{"blockVisibility":false}} --><figure class="wp-block-image"><img src="' . $this->uploads . '/2024/05/new-owner.jpg" alt=""/></figure><!-- /wp:image -->';
		$this->assertStringNotContainsString( 'new-owner', apply_filters( 'the_content', $content ), 'Visitors do not get it.' );
		$this->assertSame( '', $this->image_for_reader( array( 'post_content' => $content ) ) );
	}

	public function test_password_and_private() {
		$content = '<img src="' . $this->uploads . '/a.jpg">';
		$this->assertSame(
			'',
			$this->image_for_reader(
				array(
					'post_content'  => $content,
					'post_password' => 'x',
				)
			)
		);
		$this->assertSame(
			'none',
			$this->image_for_reader(
				array(
					'post_content' => $content,
					'post_status'  => 'private',
				)
			)
		);
		$this->assertSame(
			'none',
			$this->image_for_reader(
				array(
					'post_content' => $content,
					'post_status'  => 'draft',
				)
			)
		);
	}

	public function test_a_featured_image_from_another_server() {
		$id = self::factory()->post->create();
		set_post_thumbnail( $id, $this->file( '2024/05/cat.jpg' ) );
		$this->assertStringContainsString( '/cat-150x150.jpg', _wp_get_reference_image( get_post( $id ) ) );
		// As plugins for featured images from an address do.
		add_filter( 'post_thumbnail_url', static fn() => 'https://evil.example/x.jpg' );
		$this->assertStringNotContainsString( 'evil', _wp_get_reference_image( get_post( $id ) ) );
	}

	/** @dataProvider data_more_than_texts */
	public function test_anything_else_is_not_hidden( string $before, string $changed ) {
		$this->assertSame( array(), _wp_get_changed_image_texts( $before, $changed ) );
	}

	public function data_more_than_texts() {
		$o = '<!-- wp:image {"id":1} --><img src="a.jpg" alt=""/><!-- /wp:image --><p>Hi</p><img src="b.jpg">';
		$n = static fn( $from, $to ) => array( $o, str_replace( array( 'alt=""', $from ), array( 'alt="Cat"', $to ), $o ) );
		return array(
			'text'             => $n( 'Hi', 'Ho' ),
			'src'              => $n( 'a.jpg', 'c.jpg' ),
			'a second src'     => $n( 'b.jpg', 'c.jpg' ),
			'comment'          => $n( '"id":1', '"id":2' ),
			'handler'          => $n( 'src="a.jpg"', 'onload="x()" src="a.jpg"' ),
			'handler after'    => $n( '/><!-- /', ' onload="x()"/><!-- /' ),
			'second alt'       => $n( 'src="a.jpg"', 'src="a.jpg" alt="Pay"' ),
			'one more image'   => $n( '<p>', '<img src="c.jpg"><p>' ),
			'one image less'   => $n( '<img src="b.jpg">', '' ),
			'text at the end'  => $n( 'src="b.jpg">', 'src="b.jpg"> Pay' ),
			'incomplete'       => $n( 'src="b.jpg">', 'src="b.jpg"><script' ),
			'script'           => $n( 'Hi', '<script>1</script>' ),
			'spaces'           => $n( '<p>', ' <p>' ),
			'text is removed'  => array( '<img src="a.jpg" alt="Cat">', '<img src="a.jpg">' ),
			'breaks out'       => array( '<img src="a.jpg" alt="Cat">', '<img src="a.jpg" alt="Dog"><b>x</b>' ),
			'other quotes'     => array( '<img src="a.jpg" alt="Cat">', "<img src=\"a.jpg\" alt='Dog'>" ),
			'case of the name' => array( '<img src="a.jpg" alt="Cat">', '<img src="a.jpg" ALT="Dog">' ),
			'swapped'          => array( '<img src="a.jpg" alt="Cat"><img src="b.jpg" alt="Dog">', '<img src="b.jpg" alt="Dog"><img src="a.jpg" alt="Cat">' ),
		);
	}

	public function test_all_texts_that_change_are_there() {
		$this->assertSame(
			array(
				array(
					'url' => '',
					'old' => 'Cat',
					'new' => 'A <b> & "c"',
				),
				array(
					'url' => '',
					'old' => 'Dog',
					'new' => '',
				),
			),
			_wp_get_changed_image_texts( '<img alt="Cat"><img alt="Same"><img alt="Dog">', '<img alt="A &lt;b&gt; &amp; &quot;c&quot;"><img alt="Same"><img alt="">' )
		);
	}

	/** @dataProvider data_letters */
	public function test_letters_that_nobody_sees( string $letter ) {
		$this->assertSame( array(), _wp_get_changed_image_texts( '<img alt="Cat">', "<img alt=\"Cat$letter\">" ) );
	}

	public function data_letters() {
		$all = array( "\u{200b}", "\u{202e}", "\u{ad}", "\u{e0041}", "\u{115f}", "\u{1160}", "\u{3164}", "\u{ffa0}", "\u{2028}", "\u{2029}" );
		return array_combine( array_map( 'bin2hex', $all ), array_map( static fn( $a ) => array( $a ), $all ) );
	}
}
