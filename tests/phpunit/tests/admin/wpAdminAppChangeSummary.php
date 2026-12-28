<?php

require_once ABSPATH . 'wp-admin/includes/admin.php';

/**
 * Tests for the sentence that the list of "Changes" shows for each proposal.
 *
 * @covers ::wp_admin_app_get_change_summaries
 * @covers ::wp_admin_app_summarize_change
 *
 * @group admin
 */
class Tests_Admin_WpAdminAppChangeSummary extends WP_UnitTestCase {

	private static $editor;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$editor = $factory->user->create( array( 'role' => 'editor' ) );
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::$editor );
	}

	private function get_paragraph( $html ) {
		return "<!-- wp:paragraph -->\n<p>$html</p>\n<!-- /wp:paragraph -->";
	}

	private function summarize( $from, $to, $title = array( 'Contact', 'Contact' ) ) {
		return wp_admin_app_summarize_change(
			array(
				'post_title'   => array(
					'current'  => $title[0],
					'proposed' => $title[1],
				),
				'post_content' => array(
					'current'  => $from,
					'proposed' => $to,
				),
			)
		);
	}

	private function propose( $count ) {
		$ids = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$page  = self::factory()->post->create(
				array(
					'post_type'    => 'page',
					'post_content' => $this->get_paragraph( "Room $i costs 240 euros." ),
				)
			);
			$ids[] = wp_create_proposal( $page, array( 'post_content' => $this->get_paragraph( "Room $i costs 265 euros." ) ), 'App' );
		}
		return $ids;
	}

	public function test_a_changed_sentence_is_text_with_the_old_and_the_new_words() {
		$around = $this->get_paragraph( 'Another one.' );
		$this->assertSame(
			array(
				'sentence' => array(
					'before' => 'Open to ',
					'old'    => 'Saturday & Sunday,',
					'new'    => '<b>Friday,</b>',
					'after'  => ' as always.',
				),
				'words'    => '',
			),
			$this->summarize(
				$around . "\n\n" . $this->get_paragraph( 'Open to Saturday &amp; Sunday, as <em>always</em>.' ) . "\n\n" . $around,
				$around . "\n\n" . $this->get_paragraph( 'Open to &lt;b&gt;Friday,&lt;/b&gt; as <em>always</em>.' ) . "\n\n" . $around
			)
		);
		$this->assertSame( array( 'About ', 'us', 'you', '' ), array_values( $this->summarize( 'Same', 'Same', array( 'About us', 'About you' ) )['sentence'] ) );
	}

	public function test_a_new_and_a_removed_sentence() {
		$old = $this->get_paragraph( 'One.' );
		$new = $old . "\n\n" . $this->get_paragraph( 'Two words.' );
		$this->assertSame( array( '', '', 'Two words.', '' ), array_values( $this->summarize( $old, $new )['sentence'] ) );
		$this->assertSame( array( '', 'Two words.', '', '' ), array_values( $this->summarize( $new, $old )['sentence'] ) );
	}

	/**
	 * @dataProvider data_words
	 */
	public function test_without_a_clear_sentence_there_are_words( $from, $to, $words ) {
		$this->assertSame(
			array(
				'sentence' => null,
				'words'    => $words,
			),
			$this->summarize( $from, $to )
		);
	}

	public function data_words() {
		$image = static fn( $name ) => "<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"/$name.png\" alt=\"\"/></figure>\n<!-- /wp:image -->";
		$text  = $this->get_paragraph( 'One.' );
		return array(
			'several places'                => array( "<p>One.</p>\n<p>Two.</p>\n<p>Three.</p>", "<p>1.</p>\n<p>Two.</p>\n<p>3.</p>", '2 places' ),
			'images'                        => array( $text, "$text\n\n{$image( 'a' )}\n\n{$image( 'b' )}", '2 images' ),
			'the settings of a block'       => array( $text, str_replace( 'wp:paragraph -->', 'wp:paragraph {"dropCap":true} -->', $text ), 'Something that is not in the text' ),
			'a link'                        => array( '<p><a href="/a">Here</a></p>', '<p><a href="/b">Here</a></p>', 'Something that is not in the text' ),
			'a word and the link around it' => array( '<p><a href="/a">Here</a></p>', '<p><a href="/b">There</a></p>', '2 places' ),
			'a large change'                => array( $text, str_repeat( "<p>One.</p>\n", 10000 ), 'A large change' ),
			'no UTF-8'                      => array( "<p>\xB1 a</p>", "<p>\xB1 b</p>", '1 place' ),
		);
	}

	public function test_a_long_text_is_cut_around_the_change() {
		$long     = trim( str_repeat( 'word ', 100 ) );
		$sentence = $this->summarize( "<p>$long old $long</p>", "<p>$long $long $long</p>" )['sentence'];
		$this->assertStringStartsWith( '…', $sentence['before'] );
		foreach ( $sentence as $part ) {
			$this->assertLessThanOrEqual( 161, mb_strlen( $part ) );
		}
	}

	public function test_a_long_page_with_a_small_change_has_its_sentence() {
		$long = str_repeat( $this->get_paragraph( 'The same.' ) . "\n\n", 5000 );
		$this->assertSame( 'new', $this->summarize( "$long<p>An old text.</p>\n$long", "$long<p>An new text.</p>\n$long" )['sentence']['new'] );
	}

	public function test_spaces_that_change_are_not_a_secret() {
		$this->assertTrue( wp_admin_app_has_changed_spaces( '<pre>a b</pre>', '<pre>a    b</pre>' ) );
		$this->assertTrue( wp_admin_app_has_changed_spaces( "<pre>a b</pre>\nOne", "<pre>a    b</pre>\nTwo" ) );
		$this->assertFalse( wp_admin_app_has_changed_spaces( "a\n\nb", "a\n\nc" ) );
		$this->assertFalse( wp_admin_app_has_changed_spaces( 'a', 'a' ) );

		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<pre>a b</pre>',
			)
		);
		$id   = wp_create_proposal( $page, array( 'post_content' => '<pre>a    b</pre>' ), 'App' );
		$open = wp_admin_app_get_open_proposal( get_post( $id ) );
		$this->assertSame( array( '', true ), array( $open['changes'][0]['diff'], $open['changes'][0]['hasSpaces'] ) );
	}

	public function test_only_who_can_decide_gets_it() {
		$ids = $this->propose( 2 );
		$this->assertSameSets( $ids, array_keys( wp_admin_app_get_change_summaries( $ids ) ) );
		$this->assertSame( array(), wp_admin_app_get_change_summaries( array( 0, -1, 'x', array(), get_post( $ids[0] )->post_parent ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$this->assertSame( array(), wp_admin_app_get_change_summaries( $ids ) );
		wp_set_current_user( 0 );
		$this->assertSame( array(), wp_admin_app_get_change_summaries( $ids ) );
	}

	public function test_it_is_one_page_of_the_list_with_the_same_queries() {
		$ids                         = array_reverse( $this->propose( 30 ) );
		$count                       = function ( $ids ) {
			// The list has them already.
			_wp_get_proposal_ids_to_decide();
			wp_cache_flush_group( 'posts' );
			wp_cache_flush_group( 'post_meta' );
			_wp_get_proposal_ids_to_decide();
			$before = get_num_queries();
			$result = wp_admin_app_get_change_summaries( $ids );
			return array( count( $result ), get_num_queries() - $before );
		};
		list( $few, $queries )       = $count( array_slice( $ids, 0, 3 ) );
		list( $many, $more_queries ) = $count( $ids );
		$this->assertSame( 3, $few );
		$this->assertSame( WP_ADMIN_APP_CHANGES_PER_PAGE, $many );
		$this->assertSame( $queries, $more_queries );
	}

	public function test_the_screen_needs_the_same_queries_with_3_and_with_30() {
		$count = function () {
			wp_cache_flush();
			wp_set_current_user( self::$editor );
			$before = get_num_queries();
			$screen = wp_admin_app_get_changes_screen();
			return array( count( $screen['changes'] ), get_num_queries() - $before );
		};
		$this->propose( 3 );
		// The first time, WordPress also looks for the theme.
		$count();
		list( $few, $queries ) = $count();
		$this->propose( 27 );
		list( $many, $more_queries ) = $count();
		$this->assertSame( array( 3, 30 ), array( $few, $many ) );
		$this->assertSame( $queries, $more_queries );
	}
}
