<?php
/**
 * Tests for the links and the meta boxes in the admin app.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 *
 * @requires PHP >= 8.4
 */
class Tests_Admin_WpAdminAppLinks extends WP_UnitTestCase {

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/meta-boxes.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-screen.php';
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'pre_option_link_manager_enabled', '__return_true' );
		set_current_screen( 'link' );
	}

	public function tear_down() {
		unset( $_GET['action'], $GLOBALS['link'], $GLOBALS['wp_meta_boxes'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	private function parse( $html ) {
		return Dom\HTMLDocument::createFromString( "<!DOCTYPE html><body>$html", LIBXML_NOERROR )->body;
	}

	/**
	 * Prints the form of a link as `edit-link-form.php` does.
	 *
	 * @param int $link_id The ID of the link, or 0 for a new one.
	 * @return Dom\Element The content of the screen.
	 */
	private function get_form( $link_id = 0 ) {
		if ( $link_id ) {
			$_GET['action'] = 'edit';
		}
		$GLOBALS['link'] = $link_id ? get_link_to_edit( $link_id ) : get_default_link_to_edit();
		$link            = $GLOBALS['link'];
		add_meta_box( 'linksubmitdiv', 'Save', 'link_submit_meta_box', null, 'side', 'core' );
		add_meta_box( 'linkcategorydiv', 'Categories', 'link_categories_meta_box', null, 'normal', 'core' );
		add_meta_box( 'linktargetdiv', 'Target', 'link_target_meta_box', null, 'normal', 'core' );
		add_meta_box( 'linkxfndiv', 'Link Relationship (XFN)', 'link_xfn_meta_box', null, 'normal', 'core' );
		add_meta_box( 'linkadvanceddiv', 'Advanced', 'link_advanced_meta_box', null, 'normal', 'core' );
		do_action( 'add_meta_boxes_link', $link );
		ob_start();
		echo '<form id="', $link_id ? 'editlink' : 'addlink', '"><input type="hidden" name="_wpnonce" value="nonce" id="_wpnonce">';
		echo '<input id="link_name" value="', esc_attr( $link->link_name ), '"><input id="link_url" value="', esc_url( $link->link_url ), '"><input id="link_description" value="">';
		echo '<div id="postbox-container-1">';
		do_action( 'submitlink_box' );
		do_meta_boxes( 'link', 'side', $link );
		echo '</div><div id="postbox-container-2">';
		do_meta_boxes( null, 'normal', $link );
		do_meta_boxes( null, 'advanced', $link );
		echo '</div></form>';
		return $this->parse( ob_get_clean() );
	}

	private function create_link() {
		$category = self::factory()->term->create(
			array(
				'taxonomy' => 'link_category',
				'name'     => 'Friends & more',
			)
		);
		return array(
			wp_insert_link(
				array(
					'link_name'     => 'Bus Map',
					'link_url'      => 'https://bus-map.example/?a=1&b=2',
					'link_category' => array( $category ),
					'link_visible'  => 'N',
					'link_target'   => '_blank',
					'link_rel'      => 'friend met',
					'link_rating'   => 7,
					'link_notes'    => "One\nTwo",
				)
			),
			$category,
		);
	}

	/**
	 * @covers ::wp_admin_app_read_link_form
	 */
	public function test_the_form_has_what_the_link_has() {
		list( $link_id, $category ) = $this->create_link();
		$tool                       = wp_admin_app_read_link_form( $this->get_form( $link_id ) );

		$this->assertSame( $link_id, $tool['id'] );
		$this->assertSame( 'editlink', $tool['formId'] );
		$this->assertSame(
			array(
				'name'        => 'Bus Map',
				'url'         => 'https://bus-map.example/?a=1&b=2',
				'description' => '',
				'isPrivate'   => true,
				'target'      => '_blank',
				'rel'         => 'friend met',
				'image'       => '',
				'rss'         => '',
				'notes'       => "One\nTwo",
				'rating'      => '7',
			),
			$tool['values']
		);
		$checked = array_values( wp_list_filter( $tool['categories'], array( 'isChecked' => true ) ) );
		$this->assertSame( array( $category ), wp_list_pluck( $checked, 'id' ) );
		$this->assertSame( 'Friends & more', $checked[0]['name'] );
		$this->assertSame( array( '_wpnonce' ), wp_list_pluck( $tool['fields'], 'name' ) );

		parse_str( wp_parse_url( $tool['deleteUrl'], PHP_URL_QUERY ), $args );
		$this->assertSame( array( (string) $link_id ), $args['linkcheck'] );
		$this->assertSame( 1, wp_verify_nonce( $args['_wpnonce'], 'bulk-bookmarks' ) );
	}

	/**
	 * @covers ::wp_admin_app_read_link_form
	 * @covers ::wp_admin_app_read_meta_boxes
	 */
	public function test_a_new_link_has_the_boxes_of_wordpress() {
		$tool = wp_admin_app_read_link_form( $this->get_form() );

		$this->assertSame( 0, $tool['id'] );
		$this->assertNull( $tool['deleteUrl'] );
		$this->assertFalse( $tool['hasSubmitPart'] );
		$this->assertSame( array(), $tool['parts'] );
		$this->assertSame(
			array( array( 'linkcategorydiv', 'linktargetdiv', 'linkxfndiv', 'linkadvanceddiv' ), array(), array() ),
			$tool['metaBoxes']['columns']
		);
		$this->assertSame( array( array(), array( 'linksubmitdiv' ), array() ), $tool['metaBoxes']['fixed'] );
		$this->assertTrue( $tool['metaBoxes']['widgets']->linkcategorydiv['hasComponent'] );
	}

	/**
	 * @covers ::wp_admin_app_read_link_form
	 * @covers ::wp_admin_app_read_link_submit_box
	 * @covers ::wp_admin_app_read_meta_boxes
	 * @covers ::wp_admin_app_get_meta_box_callback
	 */
	public function test_what_plugins_add_keeps_its_markup() {
		add_action(
			'add_meta_boxes_link',
			static function () {
				add_meta_box(
					'acme',
					'Acme <span>Box</span>',
					static function () {
						echo '<input name="acme" value="1">';
					},
					null,
					'side'
				);
				// It replaces a box of WordPress.
				add_meta_box(
					'linktargetdiv',
					'Target',
					static function () {
						echo '<p>Acme decides it.</p>';
					},
					null,
					'normal'
				);
			}
		);
		$calls = 0;
		add_action(
			'submitlink_box',
			static function () use ( &$calls ) {
				++$calls;
				echo '<p>Checked ', $calls, '</p>';
			}
		);
		$tool  = wp_admin_app_read_link_form( $this->get_form() );
		$boxes = $tool['metaBoxes'];

		$this->assertSame( array( 'acme' ), $boxes['columns'][1] );
		$this->assertSame( 'Acme Box', $boxes['widgets']->acme['title'] );
		$this->assertFalse( $boxes['widgets']->acme['hasComponent'] );
		$this->assertStringContainsString( '<input name="acme" value="1">', $tool['parts']['box-acme'] );
		$this->assertFalse( $boxes['widgets']->linktargetdiv['hasComponent'] );
		$this->assertSame( '<p>Acme decides it.</p>', $tool['parts']['box-linktargetdiv'] );

		// WordPress runs the hook twice, above the boxes and in the box with the button.
		$this->assertTrue( $tool['hasSubmitPart'] );
		$this->assertStringContainsString( '<p>Checked 1</p>', $tool['parts']['submit'] );
		$this->assertStringContainsString( '<p>Checked 2</p>', $tool['parts']['submit'] );
		$this->assertStringNotContainsString( 'publishing', $tool['parts']['submit'] );
		$this->assertStringNotContainsString( 'link_visible', $tool['parts']['submit'] );
	}

	/**
	 * @covers ::wp_admin_app_read_meta_boxes
	 */
	public function test_the_boxes_are_where_the_user_put_them() {
		// WordPress only sorts the boxes once for each request, so this is what it prints then.
		$print = static function ( $id, $classes = '' ) {
			return "<div id='$id' class='postbox $classes'><div class='postbox-header'><h2 class='hndle'>$id</h2></div><div class='inside'></div></div>";
		};
		$boxes = wp_admin_app_read_meta_boxes(
			$this->parse(
				'<div id="side-sortables">' . $print( 'linksubmitdiv' ) . $print( 'linktargetdiv' ) . '</div>'
				. '<div id="normal-sortables">' . $print( 'linkadvanceddiv', 'hide-if-js' ) . $print( 'linkxfndiv', 'closed acme' ) . $print( 'linkcategorydiv' ) . '</div>'
			),
			array(),
			array( 'linksubmitdiv' )
		)['boxes'];

		$this->assertSame( array( array( 'linkadvanceddiv', 'linkxfndiv', 'linkcategorydiv' ), array( 'linktargetdiv' ), array() ), $boxes['columns'] );
		$this->assertSame( array( 'linkxfndiv' ), $boxes['closed'] );
		$this->assertSame( array( 'linkadvanceddiv' ), $boxes['hidden'] );
		$this->assertSame( 'acme', $boxes['widgets']->linkxfndiv['classes'] );
		$this->assertSame( 1, wp_verify_nonce( $boxes['nonces']['boxes'], 'closedpostboxes' ) );
		$this->assertSame( 1, wp_verify_nonce( $boxes['nonces']['order'], 'meta-box-order' ) );
	}

	/**
	 * @covers ::wp_admin_app_read_hidden_fields
	 */
	public function test_hidden_fields_in_a_box_stay_there() {
		$fields = wp_admin_app_read_hidden_fields(
			$this->parse( '<form><input type="hidden" name="a" value="&lt;1&gt;"><input type="hidden" value="2"><div class="postbox"><input type="hidden" name="b"></div></form>' )
		);
		$this->assertSame(
			array(
				array(
					'name'  => 'a',
					'value' => '<1>',
					'id'    => '',
				),
			),
			$fields
		);
	}

	/**
	 * @covers ::wp_admin_app_take_forms
	 */
	public function test_controls_of_a_notice_belong_to_their_form() {
		$this->assertSame( array( '<p>No form</p>', '' ), wp_admin_app_take_forms( '<p>No form</p>' ) );

		list( $notices, $forms ) = wp_admin_app_take_forms( '<div class="notice"><form action="acme.php" method="post"><p>Hi</p><button name="ok">OK</button></form></div>' );
		$this->assertStringNotContainsString( '<form', $notices );
		$this->assertStringContainsString( '<button name="ok" form="admin-app-notice-form-0">OK</button>', $notices );
		$this->assertSame( '<form action="acme.php" method="post" id="admin-app-notice-form-0"></form>', $forms );
	}

	/**
	 * @covers ::wp_admin_app_prepare_link_row
	 */
	public function test_a_row_without_a_relationship_is_empty() {
		$row = wp_admin_app_prepare_link_row(
			array(
				'id'      => 12,
				'cells'   => array( 'rel' => '<br>' ),
				'actions' => array( 'delete' => array( 'href' => 'link.php?action=delete' ) ),
			)
		);
		$this->assertSame( '', $row['cells']['rel'] );
		$this->assertStringContainsString( 'link-manager.php?action=delete', $row['actions']['delete']['href'] );
	}
}
