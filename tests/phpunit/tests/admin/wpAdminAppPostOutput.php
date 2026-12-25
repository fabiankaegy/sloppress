<?php
/**
 * Tests for how the admin app finds out what plugins add to the classic screen of a post.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * @group admin
 */
class Tests_Admin_WpAdminAppPostOutput extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		// Another test can have opened the screen.
		unset( $GLOBALS['wp_actions']['load-post.php'], $GLOBALS['wp_actions']['load-post-new.php'] );
		register_post_type(
			'pf_book',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'excerpt', 'custom-fields' ),
			)
		);
	}

	public function tear_down() {
		unregister_post_type( 'pf_book' );
		unset( $GLOBALS['current_screen'], $GLOBALS['wp_meta_boxes'] );
		parent::tear_down();
	}

	/**
	 * @covers ::wp_has_custom_post_screen_output
	 */
	public function test_finds_the_meta_box_of_a_plugin() {
		$post = self::factory()->post->create_and_get( array( 'post_type' => 'pf_book' ) );
		set_current_screen( 'pf_book' );
		$this->assertFalse( wp_has_custom_post_screen_output( $post ) );

		add_action(
			'add_meta_boxes_pf_book',
			static function () {
				// Some plugins mark boxes that only the block editor replaces.
				add_meta_box( 'rating', 'Rating', '__return_empty_string', null, 'side', 'default', array( '__back_compat_meta_box' => true ) );
			}
		);
		$this->assertTrue( wp_has_custom_post_screen_output( $post ) );
	}

	/**
	 * @covers ::wp_has_custom_post_screen_output
	 */
	public function test_finds_the_output_of_a_plugin() {
		$post = self::factory()->post->create_and_get( array( 'post_type' => 'pf_book' ) );
		set_current_screen( 'edit-pf_book' );
		$screen = get_current_screen();

		// It only prints something for another post type.
		$print = static function () {
			if ( 'pf_book' === get_current_screen()->id && 'Special' === $GLOBALS['post']->post_title ) {
				echo '<p>Visibility</p>';
			}
		};
		add_action( 'post_submitbox_misc_actions', $print, 10, 0 );
		$this->assertFalse( wp_has_custom_post_screen_output( $post ), 'A callback without output.' );

		$post->post_title = 'Special';
		$this->expectOutputString( '' );
		$this->assertTrue( wp_has_custom_post_screen_output( $post ) );
		$this->assertSame( $screen, get_current_screen() );
		$this->assertNull( $GLOBALS['post'] ?? null );
	}

	/**
	 * @covers ::wp_has_custom_post_screen_output
	 */
	public function test_meta_box_that_is_added_when_the_classic_screen_loads() {
		$post = self::factory()->post->create_and_get( array( 'post_type' => 'pf_book' ) );
		set_current_screen( 'edit-pf_book' );
		// As in the handbook for plugins.
		$add_box = static function ( $post_type ) {
			if ( 'pf_book' === $post_type ) {
				add_meta_box( 'loan', 'Loan', '__return_empty_string' );
			}
		};
		add_action(
			'load-post.php',
			static function () use ( $add_box ) {
				wp_enqueue_script( 'jquery-ui-sortable' );
				add_action( 'add_meta_boxes', $add_box );
			}
		);
		$queue = wp_scripts()->queue;

		$this->assertTrue( wp_has_custom_post_screen_output( $post ) );
		$this->assertFalse( has_action( 'add_meta_boxes', $add_box ), 'Nothing of the other screen is left.' );
		$this->assertSame( $queue, wp_scripts()->queue );
	}

	/**
	 * @covers ::_wp_is_visible_output
	 *
	 * @dataProvider data_output
	 *
	 * @param string $html     The HTML.
	 * @param bool   $expected Whether it shows something.
	 */
	public function test_hidden_inputs_are_not_visible( $html, $expected ) {
		$this->assertSame( $expected, _wp_is_visible_output( $html ) );
	}

	/**
	 * @covers ::_wp_has_custom_edit_form_output
	 */
	public function test_empty_element_in_the_publish_box_is_not_visible() {
		$post  = self::factory()->post->create_and_get( array( 'post_type' => 'pf_book' ) );
		$print = static function () {
			echo '<div id="app"></div>';
		};
		add_action( 'post_submitbox_misc_actions', $print );
		$this->assertFalse( wp_has_custom_post_screen_output( $post ) );
		add_action( 'edit_form_after_title', $print );
		$this->assertTrue( wp_has_custom_post_screen_output( $post ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_output() {
		return array(
			'nothing'           => array( "\n\t", false ),
			'a hidden input'    => array( '<input type="hidden" name="original_post_title" value="A title" />', false ),
			'hidden inputs'     => array( '<div class="is-hidden"> <input type="hidden" name="a"><input type="HIDDEN" name="b"> </div><div class="meta-box-sortables"></div><style>p { color: red }</style>', false ),
			'a comment'         => array( '<!-- Box -->', false ),
			'text'              => array( '<div>Visibility</div>', true ),
			'an input'          => array( '<input type="hidden" name="a"><input name="b">', true ),
			'an image'          => array( '<p><img src="a.png"></p>', true ),
			'an element for JS' => array( '<div id="app"></div>', true ),
			'a script'          => array( '<script>start()</script>', true ),
			'an attribute'      => array( ' enctype="multipart/form-data"', true ),
		);
	}

	/**
	 * @covers ::wp_has_custom_post_screen_output
	 */
	public function test_error_of_a_plugin_counts_as_output() {
		$post = self::factory()->post->create_and_get( array( 'post_type' => 'pf_book' ) );
		add_action(
			'edit_form_top',
			static function () {
				echo 'Before';
				throw new Error( 'No product.' );
			}
		);
		$level = ob_get_level();
		$this->assertTrue( wp_has_custom_post_screen_output( $post ) );
		$this->assertSame( $level, ob_get_level() );
	}

	/**
	 * @covers ::wp_admin_app_show_post_form
	 */
	public function test_nothing_is_rendered_while_the_screen_is_set_up() {
		$post = self::factory()->post->create_and_get( array( 'post_type' => 'pf_book' ) );
		unset( $GLOBALS['current_screen'] );

		ob_start();
		$replaced = apply_filters( 'replace_editor', false, $post );
		$this->assertSame( '', ob_get_clean() );
		$this->assertFalse( $replaced );
	}

	/**
	 * @covers ::wp_admin_app_show_post_form
	 */
	public function test_plugins_can_ask_for_the_editor_of_a_post() {
		$post = self::factory()->post->create_and_get( array( 'post_type' => 'pf_book' ) );
		set_current_screen( 'pf_book' );

		// A plugin can ask while it adds its meta boxes. That must not start over.
		$answers = array();
		add_action(
			'add_meta_boxes',
			static function () use ( &$answers, $post ) {
				$answers[] = count( $answers ) < 3 ? apply_filters( 'replace_editor', false, $post ) : 'loop';
			}
		);
		$this->expectOutputString( '' );
		$this->assertTrue( wp_use_post_form( $post ) );
		$queues = array( wp_scripts()->queue, wp_styles()->queue );
		wp_admin_app_add_post_boxes( $post );
		list( wp_scripts()->queue, wp_styles()->queue ) = $queues;
		$this->assertSame( array( false ), $answers );
	}
}
