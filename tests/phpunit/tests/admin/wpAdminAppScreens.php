<?php
/**
 * Tests for the screens of the admin app that are made from what their file prints.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 *
 * @requires PHP >= 8.4
 */
class Tests_Admin_WpAdminAppScreens extends WP_UnitTestCase {

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-screen.php';
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'users' );
		$GLOBALS['_updated_user_settings'] = array();
	}

	public function tear_down() {
		unset( $GLOBALS['_updated_user_settings'], $GLOBALS['wp_admin_app_screen'] );
		parent::tear_down();
	}

	/**
	 * Parses HTML.
	 *
	 * @param string $html The HTML.
	 * @return Dom\Element The body.
	 */
	private function parse( $html ) {
		return Dom\HTMLDocument::createFromString( "<!DOCTYPE html><meta charset=\"utf-8\"><body>$html", LIBXML_NOERROR )->body;
	}

	/**
	 * Returns the markup of a list table.
	 *
	 * @param WP_List_Table $table The table.
	 * @return string The HTML.
	 */
	private function print_list( $table ) {
		$table->prepare_items();
		return '<form method="get">' . get_echo( array( $table, 'display' ) ) . '</form>';
	}

	/**
	 * @covers ::wp_get_admin_app_screens
	 */
	public function test_only_screens_that_exist_are_in_the_app() {
		$screens = wp_get_admin_app_screens();

		$this->assertArrayHasKey( 'users.php', $screens );
		foreach ( array_keys( $screens ) as $file ) {
			$this->assertFileExists( ABSPATH . "wp-admin/$file" );
		}
	}

	/**
	 * @covers ::wp_is_admin_app_screen
	 * @covers ::wp_get_admin_app_screens
	 */
	public function test_the_user_and_plugins_can_keep_a_classic_screen() {
		$this->assertTrue( wp_is_admin_app_screen( 'users.php' ) );
		$this->assertFalse( wp_is_admin_app_screen( 'customize.php' ) );

		$GLOBALS['_updated_user_settings'] = array( 'screen_users' => 'classic' );
		$this->assertFalse( wp_is_admin_app_screen( 'users.php' ) );
		$this->assertTrue( wp_is_admin_app_screen( 'user-new.php' ) );

		add_filter(
			'admin_app_screens',
			static function ( $screens ) {
				unset( $screens['user-new.php'] );
				return $screens;
			}
		);
		$this->assertFalse( wp_is_admin_app_screen( 'user-new.php' ) );
	}

	/**
	 * @covers ::wp_use_admin_app_for_taxonomy
	 */
	public function test_the_terms_of_every_post_type_are_in_the_app() {
		register_post_type( 'app_drink' );
		register_post_type( 'app_glass' );
		register_taxonomy( 'app_flavor', array( 'app_drink', 'app_glass' ) );
		register_taxonomy( 'app_shape', 'app_glass' );
		$this->assertTrue( wp_use_admin_app_for_taxonomy( 'category' ) );
		$this->assertTrue( wp_use_admin_app_for_taxonomy( 'app_flavor' ) );

		add_filter(
			'use_admin_app_for_post_type',
			static function ( $use_app, $post_type ) {
				return 'app_glass' !== $post_type && $use_app;
			},
			10,
			2
		);
		$this->assertTrue( wp_use_admin_app_for_taxonomy( 'app_flavor' ), 'The other post type still uses the app.' );
		$this->assertFalse( wp_use_admin_app_for_taxonomy( 'app_shape' ) );
	}

	/**
	 * The actions for a user are others in a network.
	 *
	 * @group ms-excluded
	 *
	 * @covers ::wp_admin_app_read_list
	 * @covers ::wp_admin_app_read_list_column
	 * @covers ::wp_admin_app_read_list_row
	 * @covers ::wp_admin_app_prepare_user_row
	 */
	public function test_the_list_of_users_has_the_columns_and_actions_of_the_table() {
		// WordPress keeps the columns of a screen for the whole request.
		set_current_screen( 'app-users' );
		$user_id = self::factory()->user->create(
			array(
				'user_login' => 'ada',
				'first_name' => 'Ada',
				'last_name'  => 'Lovelace',
				'role'       => 'editor',
			)
		);
		add_filter(
			'manage_users_custom_column',
			static function ( $output, $column, $id ) use ( $user_id ) {
				return $id === $user_id && 'desk' === $column ? '<b>Tea</b>' : $output;
			},
			10,
			3
		);
		add_filter(
			'manage_app-users_columns',
			static function () {
				return array(
					'cb'       => '<input type="checkbox">',
					'username' => 'Username',
					'name'     => 'Name',
					'email'    => 'Email',
					'posts'    => 'Posts',
					'desk'     => 'Desk <span class="tip">Where they sit</span>',
				);
			},
			20
		);
		add_filter(
			'manage_app-users_sortable_columns',
			static function () {
				return array(
					'username' => array( 'login', false, '', '', 'asc' ),
					'email'    => array( 'email', true ),
				);
			},
			20
		);
		add_filter(
			'user_row_actions',
			static function ( $actions ) {
				return $actions + array( 'greet' => '<a href="?greet=1" class="js-greet">Greet</a>' );
			}
		);
		$_REQUEST['s'] = 'ada';
		$list          = wp_admin_app_read_list( 'users.php', $this->parse( $this->print_list( _get_list_table( 'WP_Users_List_Table', array( 'screen' => 'app-users' ) ) ) ) );
		unset( $_REQUEST['s'] );

		$columns = array_column( $list['columns'], null, 'id' );
		$this->assertSame( array( 'email', 'posts', 'desk' ), array_keys( $columns ), 'The name is a part of the title.' );
		$this->assertSame( 'Desk', $columns['desk']['label'] );
		$this->assertSame( array( 'email', 'desc' ), array( $columns['email']['orderby'], $columns['email']['firstOrder'] ) );
		$this->assertNull( $columns['posts']['orderby'] );
		$this->assertTrue( $columns['posts']['isNumber'] );
		$this->assertSame( 'login', $list['titleOrderby'] );

		$this->assertCount( 1, $list['rows'] );
		$row = $list['rows'][0];
		$this->assertSame( (string) $user_id, $row['id'] );
		$this->assertSame( array( 'Ada Lovelace', 'ada' ), array( $row['title'], $row['detail'] ) );
		$this->assertSame( '<b>Tea</b>', $row['cells']->desk );
		$this->assertStringContainsString( 'js-greet', $row['actions']['greet']['html'] );
		$this->assertSame( '?greet=1', $row['actions']['greet']['href'] );

		$actions = array_column( $list['actions'], null, 'id' );
		$this->assertFalse( $actions['greet']['isRun'], 'Only the plugin knows what it does.' );
		$this->assertTrue( $actions['resetpassword']['isRun'] );
		$this->assertSame( 'delete', $actions['delete']['bulkId'] );
		$this->assertSame( 'users[]', $list['form']['name'] );
		$this->assertContains( 'editor', array_column( $list['roles'], 'value' ) );
	}

	/**
	 * @covers ::wp_admin_app_read_list
	 * @covers ::wp_admin_app_mark_list_rows
	 */
	public function test_the_table_that_a_plugin_sorts_stays_in_the_page() {
		set_current_screen( 'edit-post_tag' );
		$term_id             = self::factory()->tag->create( array( 'name' => 'Oolong' ) );
		$GLOBALS['taxonomy'] = 'post_tag';
		$table               = $this->print_list( _get_list_table( 'WP_Terms_List_Table', array( 'screen' => 'edit-post_tag' ) ) );

		// Plugins can have a column for their handles.
		$table = preg_replace( array( '#</tr>\s*</thead>#', '#</tr>(?=\s*</tbody>)#' ), array( '<th id="handle"></th></tr></thead>', '<td><input type="hidden" name="term_id" value="1"></td></tr>' ), $table );
		$list  = wp_admin_app_read_list( 'edit-tags.php', $this->parse( $table ), true );
		$this->assertNotContains( 'handle', array_column( $list['columns'], 'id' ) );
		$this->assertTrue( $list['isSortable'] );
		$this->assertSame( '', $list['html'], 'The form that adds a term is still next to the list.' );
		$kept = $this->parse( $list['tableHtml'] )->querySelector( "[data-admin-app-row=\"$term_id\"]" );
		$this->assertSame( "tag-$term_id", $kept->id, 'The script of the plugin needs the ID.' );
		$this->assertSame( (string) $term_id, $list['rows'][0]['id'] );

		$list = wp_admin_app_read_list( 'edit-tags.php', $this->parse( $table ) );
		$this->assertFalse( $list['isSortable'] );
		$this->assertNull( $list['tableHtml'] );
	}

	/**
	 * Nobody can delete the default category, so its row has no checkbox.
	 *
	 * @covers ::wp_admin_app_mark_list_rows
	 */
	public function test_a_row_without_a_checkbox_has_an_id() {
		set_current_screen( 'edit-category' );
		$GLOBALS['taxonomy'] = 'category';
		$table               = $this->print_list( _get_list_table( 'WP_Terms_List_Table', array( 'screen' => 'edit-category' ) ) );
		$list                = wp_admin_app_read_list( 'edit-tags.php', $this->parse( $table ), true );
		$id                  = 'tag-' . get_option( 'default_category' );
		$row                 = array_column( $list['rows'], null, 'id' )[ $id ];
		$this->assertFalse( $row['isSelectable'] );
		$this->assertSame( $id, $this->parse( $list['tableHtml'] )->querySelector( "[data-admin-app-row=\"$id\"]" )->id );
	}

	/**
	 * @covers ::wp_admin_app_read_list_column
	 */
	public function test_a_column_with_an_icon_has_its_text_for_screen_readers() {
		$cell = $this->parse( '<table><tr><th id="score"><a href="?orderby=score"><span class="icon"></span><span class="screen-reader-text">SEO score</span><span class="sorting-indicators"></span> <span class="screen-reader-text">Sort ascending.</span></a></th></tr></table>' )->querySelector( 'th' );
		$this->assertSame( 'SEO score', wp_admin_app_read_list_column( $cell )['label'] );
	}

	/**
	 * @covers ::wp_admin_app_read_list
	 * @covers ::wp_admin_app_prepare_post_row
	 */
	public function test_a_table_of_posts_has_its_own_columns_and_stays_in_the_page() {
		register_post_type(
			'app_tea',
			array(
				'show_ui'      => true,
				'hierarchical' => true,
			)
		);
		set_current_screen( 'edit-app_tea' );
		$parent_id = self::factory()->post->create(
			array(
				'post_type'  => 'app_tea',
				'post_title' => 'Oolong',
			)
		);
		self::factory()->post->create(
			array(
				'post_type'   => 'app_tea',
				'post_title'  => 'Tie Guan Yin',
				'post_parent' => $parent_id,
				'post_status' => 'draft',
			)
		);
		add_filter(
			'manage_app_tea_posts_columns',
			static function ( $columns ) {
				return array(
					'cb'    => $columns['cb'],
					'thumb' => 'Image',
					'title' => 'Title',
					'price' => 'Price',
				);
			}
		);
		add_action(
			'manage_app_tea_posts_custom_column',
			static function ( $column ) {
				echo 'thumb' === $column ? '<a href="#"><img src="tea.png" alt=""></a>' : '12 €';
			}
		);
		$_GET['post_type'] = 'app_tea';
		$list              = wp_admin_app_read_list( 'edit.php', $this->parse( $this->print_list( _get_list_table( 'WP_Posts_List_Table', array( 'screen' => 'edit-app_tea' ) ) ) ) );
		unset( $_GET['post_type'] );

		$this->assertSame( array( 'price' ), array_column( $list['columns'], 'id' ), 'The image is next to the title.' );
		$this->assertSame( array( 'Oolong', 'Tie Guan Yin' ), array_column( $list['rows'], 'title' ) );
		$this->assertSame( array( '', 'Draft' ), array_column( $list['rows'], 'detail' ) );
		$this->assertSame( array( 0, 1 ), array_column( $list['rows'], 'level' ) );
		$this->assertSame( array( 'publish', 'draft' ), array_column( $list['rows'], 'status' ) );
		$this->assertSame( array( 'tea.png', 'tea.png' ), array_column( $list['rows'], 'image' ) );
		$this->assertStringContainsString( 'data-admin-app-control="inline"', $list['html'] );

		$actions = array_column( $list['actions'], null, 'id' );
		$this->assertSame( 'edit', $actions['inline']['bulkId'], 'Both open the form for quick edit.' );
		$this->assertTrue( $actions['inline']['isClick'] );
		$this->assertTrue( $actions['trash']['isRun'] );
	}

	/**
	 * @covers ::wp_admin_app_prepare_post_row
	 */
	public function test_a_post_looks_the_same_when_the_user_can_not_edit_it() {
		self::factory()->post->create( array( 'post_title' => 'Green — a tea' ) );
		self::factory()->post->create(
			array(
				'post_title'  => 'Oolong — black',
				'post_status' => 'draft',
			)
		);
		$read = fn() => array_map(
			static fn( $row ) => array( $row['title'], $row['detail'], ! empty( $row['href'] ) ),
			wp_admin_app_read_list( 'edit.php', $this->parse( $this->print_list( _get_list_table( 'WP_Posts_List_Table', array( 'screen' => 'edit-post' ) ) ) ) )['rows']
		);

		$_REQUEST['all_posts'] = 1;
		$_GET['post_type']     = 'post';
		set_current_screen( 'edit-post' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$rows = $read();
		unset( $_REQUEST['all_posts'], $_GET['post_type'] );

		$this->assertContains( array( 'Green — a tea', '', false ), $rows );
		$this->assertContains( array( 'Oolong — black', 'Draft', false ), $rows );
	}

	/**
	 * @covers ::wp_admin_app_prepare_comment_row
	 */
	public function test_a_comment_has_its_author_as_the_title() {
		set_current_screen( 'edit-comments' );
		$post_id = self::factory()->post->create();
		self::factory()->comment->create(
			array(
				'comment_post_ID'      => $post_id,
				'comment_author'       => 'Grace',
				'comment_author_email' => 'grace@example.org',
				'comment_content'      => 'Tea &amp; milk',
				'comment_approved'     => '0',
			)
		);
		$html = $this->print_list( _get_list_table( 'WP_Comments_List_Table', array( 'screen' => 'edit-comments' ) ) );
		$list = wp_admin_app_read_list( 'edit-comments.php', $this->parse( $html ) );
		$row  = $list['rows'][0];

		$this->assertSame( array( 'Grace', 'grace@example.org' ), array( $row['title'], $row['detail'] ) );
		$this->assertStringContainsString( 'Tea &amp; milk', $row['cells']->comment );
		$this->assertStringNotContainsString( 'grace@example.org', $row['cells']->comment );
		$this->assertStringContainsString( 'Pending', $row['cells']->status );
		$this->assertNotSame( '', $row['cells']->date );
		$this->assertArrayHasKey( 'approve', $row['actions'] );
		$this->assertArrayNotHasKey( 'unapprove', $row['actions'] );
		$this->assertArrayNotHasKey( 'quickedit', $row['actions'] );
		$this->assertSame( $post_id, $row['reply']['postId'] );
		$this->assertSame( '1 comment', $list['countLabel'] );
	}

	/**
	 * @covers ::wp_admin_app_prepare_comment_row
	 */
	public function test_only_a_pending_comment_stands_out() {
		set_current_screen( 'edit-comments' );
		self::factory()->comment->create( array( 'comment_post_ID' => self::factory()->post->create() ) );
		$list = wp_admin_app_read_list( 'edit-comments.php', $this->parse( $this->print_list( _get_list_table( 'WP_Comments_List_Table', array( 'screen' => 'edit-comments' ) ) ) ) );

		$this->assertSame( 'Approved', $list['rows'][0]['cells']->status );
	}

	/**
	 * @covers ::wp_admin_app_prepare_comment_row
	 */
	public function test_all_comments_have_the_same_date_and_those_on_the_site_can_be_viewed() {
		set_current_screen( 'edit-comments' );
		$post_id = self::factory()->post->create();
		foreach ( array( '1', '0' ) as $approved ) {
			self::factory()->comment->create(
				array(
					'comment_post_ID'  => $post_id,
					'comment_approved' => $approved,
					'comment_date'     => '2026-12-24 11:06:00',
				)
			);
		}
		$list = wp_admin_app_read_list( 'edit-comments.php', $this->parse( $this->print_list( _get_list_table( 'WP_Comments_List_Table', array( 'screen' => 'edit-comments' ) ) ) ) );
		$rows = array_column( $list['rows'], null, 'id' );
		ksort( $rows );
		list( $approved, $pending ) = array_values( $rows );

		$this->assertSame( '<time>Dec 24, 2026 11:06 am</time>', $approved['cells']->date );
		$this->assertSame( $approved['cells']->date, $pending['cells']->date );
		$this->assertSame( get_comment_link( (int) $approved['id'] ), $approved['actions']['view']['href'] );
		$this->assertArrayNotHasKey( 'view', $pending['actions'] );
	}

	/**
	 * @covers ::wp_admin_app_read_list
	 */
	public function test_a_list_without_comments_has_no_rows() {
		set_current_screen( 'edit-comments' );
		$list = wp_admin_app_read_list( 'edit-comments.php', $this->parse( $this->print_list( _get_list_table( 'WP_Comments_List_Table', array( 'screen' => 'edit-comments' ) ) ) ) );

		$this->assertSame( array(), $list['rows'] );
		$this->assertSame( 'No comments found.', $list['empty'] );
	}

	/**
	 * @covers ::wp_admin_app_read_list_filters
	 */
	public function test_a_filter_has_the_name_of_what_it_filters() {
		$body = $this->parse(
			'<form><div class="tablenav top">'
			. '<label for="m">Filter by date</label><select name="m" id="m"><option value="0">All dates</option></select>'
			. '<label for="score">Filter by SEO Score</label><select name="score" id="score"><option value="">All Scores</option></select>'
			. '<select name="shelf"><option value="">All shelves</option></select>'
			. '</div></form>'
		);

		$this->assertSame( array( 'Date', 'SEO Score', 'All shelves' ), array_column( wp_admin_app_read_list_filters( $body ), 'label' ) );
	}

	/**
	 * @dataProvider data_empty_lists
	 *
	 * @covers ::wp_admin_app_read_empty_list
	 *
	 * @param string $html     The markup in the row of a list without items.
	 * @param array  $expected What the list has.
	 */
	public function test_an_empty_list_keeps_its_next_step( $html, $expected ) {
		$body = $this->parse( "<table><tbody><tr class=\"no-items\"><td>$html</td></tr></tbody></table>" );
		$this->assertSame( $expected, wp_admin_app_read_empty_list( $body->querySelector( 'table' ) ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_empty_lists() {
		$plugin = '<h2>No forms yet</h2><p><a href="new.php">Add one</a></p>';
		return array(
			'a sentence'      => array(
				'No users found.',
				array(
					'empty'     => 'No users found.',
					'emptyLink' => null,
					'emptyHtml' => null,
				),
			),
			'with a link'     => array(
				'No plugins found for: <strong>tea</strong>. <a href="plugin-install.php?s=tea">Search the directory.</a>',
				array(
					'empty'     => 'No plugins found for: tea.',
					'emptyLink' => array(
						'label' => 'Search the directory.',
						'url'   => 'plugin-install.php?s=tea',
					),
					'emptyHtml' => null,
				),
			),
			'one of a plugin' => array(
				$plugin,
				array(
					'empty'     => 'No forms yetAdd one',
					'emptyLink' => null,
					'emptyHtml' => $plugin,
				),
			),
		);
	}

	/**
	 * @covers ::wp_admin_app_prepare_term_row
	 */
	public function test_a_term_has_its_level_and_not_the_dashes() {
		$GLOBALS['taxonomy']  = 'category';
		$GLOBALS['post_type'] = 'post';
		set_current_screen( 'edit-category' );
		$parent = self::factory()->category->create( array( 'name' => 'Drinks' ) );
		self::factory()->category->create(
			array(
				'name'   => 'Tea',
				'parent' => $parent,
			)
		);
		$html = $this->print_list( _get_list_table( 'WP_Terms_List_Table', array( 'screen' => 'edit-category' ) ) );
		unset( $GLOBALS['taxonomy'], $GLOBALS['post_type'] );

		$list = wp_admin_app_read_list( 'edit-tags.php', $this->parse( $html ) );
		$rows = $list['rows'];
		$this->assertSame( array( 'posts' => array( 'post', 'posts' ) ), $list['units'] );
		$this->assertSame( array( '%s category', '%s categories' ), $list['itemWords'] );
		$this->assertSame(
			array(
				'Drinks' => 0,
				'Tea'    => 1,
			),
			array_intersect_key( array_column( $rows, 'level', 'title' ), array_flip( array( 'Drinks', 'Tea' ) ) )
		);
	}

	/**
	 * @covers ::wp_admin_app_mark_list_rows
	 * @covers ::wp_admin_app_get_action_name
	 * @covers ::wp_admin_app_prepare_plugin_row
	 * @covers ::wp_admin_app_prepare_extension_row
	 */
	public function test_a_plugin_has_a_switch_and_what_wordpress_says_about_it() {
		$GLOBALS['wp_list_table'] = (object) array(
			'items' => array(
				'tea/tea.php' => array(
					'Version'   => '1.2',
					'Author'    => 'Ada &amp; Grace',
					'AuthorURI' => 'https://example.org/',
				),
			),
		);

		$list = wp_admin_app_read_list(
			'plugins.php',
			$this->parse(
				'<form method="post"><select id="bulk-action-selector-top"><option value="-1">Bulk</option><option value="activate-selected">Activate</option></select>
				<table class="wp-list-table">
					<thead><tr><td id="cb" class="check-column"></td><th id="name" class="column-primary">Plugin</th><th id="description">Description</th><th id="auto-updates">Automatic Updates</th></tr></thead>
					<tbody>
						<tr class="active" data-slug="tea" data-plugin="tea/tea.php">
							<th class="check-column"><input type="checkbox" name="checked[]" value="tea/tea.php"></th>
							<td class="plugin-title column-primary"><strong>Tea</strong><div class="row-actions"><span class="0"><a href="?page=tea">Settings</a> | </span><span class="deactivate"><a href="?action=deactivate">Deactivate</a></span></div></td>
							<td class="column-description"><div class="plugin-description"><p>Makes tea.</p></div><div class="plugin-version-author-uri">Version 1.2 | By <a href="https://example.org/">Ada &amp; Grace</a> | <a href="https://example.org/help">Help</a></div></td>
							<td class="column-auto-updates"><a href="?action=enable-auto-update" class="toggle-auto-update" data-wp-action="enable">Enable auto-updates</a></td>
						</tr>
						<tr class="plugin-update-tr"><td colspan="4"><div class="update-message"><p>Version 2 is here. <a href="update.php" class="update-link">Update now</a></p></div></td></tr>
						<tr><td colspan="4">The kettle is cold.</td></tr>
					</tbody>
				</table></form>'
			)
		);
		unset( $GLOBALS['wp_list_table'] );

		$this->assertCount( 1, $list['rows'] );
		$row = $list['rows'][0];
		$this->assertSame( array( 'tea/tea.php', 'tea', 'Tea' ), array( $row['id'], $row['slug'], $row['title'] ) );
		$this->assertSame(
			array(
				'isOn'   => true,
				'action' => 'deactivate',
			),
			$row['switch']
		);
		$this->assertSame( array( 'link-Settings', 'deactivate', 'link-Help', 'update', 'enable-auto-update' ), array_keys( $row['actions'] ) );
		$this->assertSame( 'deactivate', $list['actions'][0]['id'] );
		$this->assertSame( '1.2', $row['cells']->version );
		$this->assertSame( '<a href="https://example.org/">Ada &amp; Grace</a>', $row['cells']->author );
		$this->assertSame( 'Disabled', $row['cells']->{'auto-updates'} );
		foreach ( array( 'Makes tea.', 'data-admin-app-control="update"', 'The kettle is cold.' ) as $text ) {
			$this->assertStringContainsString( $text, $row['cells']->description );
		}
		$this->assertStringNotContainsString( 'Version 1.2', $row['cells']->description, 'It has a column.' );
		$this->assertStringContainsString( '<div class="admin-app__row-notes"><div class="update-message">', $row['cells']->description, 'A phone only shows the notes.' );

		$actions = array_column( $list['actions'], null, 'id' );
		$this->assertSame( 'activate-selected', $actions['activate']['bulkId'] );
		$this->assertTrue( $actions['deactivate']['isClick'], 'Plugins can ask why.' );
		$this->assertFalse( $actions['enable-auto-update']['isClick'] );

		// The app clicks the controls in it.
		$control = $this->parse( $list['html'] )->querySelector( '[data-admin-app-row="tea/tea.php"] [data-admin-app-control="deactivate"]' );
		$this->assertSame( '?action=deactivate', $control->getAttribute( 'href' ) );
	}

	/**
	 * @covers ::wp_admin_app_get_themes
	 */
	public function test_the_active_theme_can_not_be_activated_or_deleted() {
		$GLOBALS['themes'] = wp_prepare_themes_for_js();
		$themes            = array_column( wp_admin_app_get_themes(), null, 'id' );
		unset( $GLOBALS['themes'] );

		$active = $themes[ get_stylesheet() ];
		$this->assertTrue( $active['isActive'] );
		$this->assertObjectNotHasProperty( 'activate', $active['actions'] );
		$this->assertObjectNotHasProperty( 'delete', $active['actions'] );
		foreach ( $themes as $theme ) {
			if ( ! $theme['isActive'] && ! $theme['problem'] ) {
				$this->assertStringContainsString( '_wpnonce=', $theme['actions']->activate );
				$this->assertStringNotContainsString( '&amp;', $theme['actions']->activate );
			}
		}
	}

	/**
	 * @covers ::wp_admin_app_arrange_form
	 * @covers ::wp_admin_app_take_form_row
	 * @covers ::wp_admin_app_take_form_control
	 * @covers ::wp_admin_app_change_form_row
	 */
	public function test_the_rows_of_a_form_move_into_sections() {
		$form = $this->parse(
			'<form method="post">
				<input type="hidden" name="action" value="update">
				<table class="form-table">
					<tr><th><label for="last">Last</label></th><td><input name="last" id="last"></td></tr>
					<tr><th><label for="first">First</label></th><td><input name="first" id="first"></td></tr>
					<tr class="more"><th>Options</th><td>
						<label><input type="checkbox" name="email" value="1"> Email</label>
						<label for="days">Days</label> <input type="number" name="days" id="days">
						<label><input type="checkbox" name="plugin" value="1"> Added by a plugin</label>
					</td></tr>
				</table>
				<h2>Newsroom</h2>
				<p>What the plugin is about.</p>
				<table class="form-table"><tr><th>Desk</th><td><input name="desk"></td></tr></table>
				<script>window.isDone = true;</script>
				<p class="submit"><input type="submit" name="submit" value="Save"></p>
			</form>'
		)->querySelector( 'form' );

		$get_names = static function () use ( $form ) {
			$names = array();
			foreach ( $form->querySelectorAll( '[name]' ) as $control ) {
				$names[] = $control->getAttribute( 'name' );
			}
			sort( $names );
			return $names;
		};
		$names     = $get_names();
		wp_admin_app_arrange_form(
			$form,
			array(
				'sections' => array(
					array(
						'id'     => 'name',
						'title'  => 'Name',
						'fields' => array( array( 'first', 'last' ), 'missing' ),
					),
					array(
						'id'     => 'mail',
						'title'  => 'Mail',
						'fields' => array( 'email', 'days' ),
					),
				),
				'fields'   => array(
					'email' => array(
						'label'   => 'Send an email',
						'control' => 'toggle',
					),
					'days'  => array(
						'visible_when' => array(
							'field' => 'email',
							'value' => true,
						),
					),
				),
			)
		);

		$this->assertSame( $names, $get_names(), 'Every control is still there, once.' );
		$sections = array();
		foreach ( $form->querySelectorAll( 'section' ) as $section ) {
			$controls = array();
			foreach ( $section->querySelectorAll( '[name]' ) as $control ) {
				$controls[] = $control->getAttribute( 'name' );
			}
			$sections[ $section->querySelector( 'h2' )->textContent ] = $controls;
		}
		$this->assertSame(
			array(
				'Name'          => array( 'first', 'last' ),
				'Mail'          => array( 'email', 'days' ),
				'More settings' => array( 'plugin' ),
				'Newsroom'      => array( 'desk' ),
			),
			$sections
		);
		$this->assertSame( 2, $form->querySelectorAll( '.admin-app__half' )->length );
		$this->assertSame( 'Send an email', trim( $form->querySelector( '.admin-app__toggle-label' )->textContent ) );
		$this->assertNotNull( $form->querySelector( 'td.has-toggle .admin-app__toggle' ), 'The styles need this class, because a rule with `:has()` is slow.' );
		$this->assertSame( '["email",true]', $form->querySelector( '[name="days"]' )->closest( 'tr' )->getAttribute( 'data-visible-when' ) );
		$this->assertSame( 'days', $form->querySelector( '[name="days"]' )->closest( 'tr' )->querySelector( 'label' )->getAttribute( 'for' ) );
		$this->assertSame( $form->querySelector( '[name="email"]' )->hasAttribute( 'checked' ), ! $form->querySelector( '[name="days"]' )->closest( 'tr' )->hasAttribute( 'hidden' ) );
		$this->assertSame( 'SCRIPT', $form->lastChild->nodeName, 'A script runs after the elements that it looks for.' );
	}

	/**
	 * @covers ::wp_admin_app_arrange_form
	 * @covers ::wp_admin_app_take_form_row
	 */
	public function test_a_control_without_a_table_moves_into_a_section() {
		$form = $this->parse(
			'<form method="post">
				<table class="form-table"><tr><th><label for="first">First</label></th><td><input name="first" id="first"></td></tr></table>
				<h2>Services</h2>
				<p><label for="services">A long explanation, with a <a href="#">link</a>.</label></p>
				<textarea name="services"></textarea>
				<h2>Size</h2>
				<label><input type="radio" name="size" value="a"> A</label>
				<label><input type="radio" name="size" value="b"> B</label>
			</form>'
		)->querySelector( 'form' );
		wp_admin_app_arrange_form(
			$form,
			array(
				'sections' => array(
					array(
						'id'     => 'services',
						'title'  => 'Services',
						'fields' => array( 'services', 'size' ),
					),
				),
				'fields'   => array(
					'services' => array(
						'label'       => 'Services to notify',
						'description' => 'One in each line.',
					),
					'size'     => array( 'label' => 'Size' ),
				),
			)
		);

		$this->assertSame( 1, $form->querySelectorAll( '[name="services"]' )->length );
		$row = $form->querySelector( 'section [name="services"]' )->closest( 'tr' );
		$this->assertSame( 'Services to notify', $row->querySelector( 'th label' )->textContent );
		$this->assertNotEmpty( $row->querySelector( 'textarea' )->id );
		$this->assertSame( $row->querySelector( 'textarea' )->id, $row->querySelector( 'label' )->getAttribute( 'for' ) );
		$this->assertSame( 'One in each line.', $row->querySelector( '.description' )->textContent );
		$this->assertStringNotContainsString( 'A long explanation', $form->textContent );
		$this->assertNotNull( $form->querySelector( 'section [name="first"]' ), 'The other fields are still there.' );
		$this->assertCount( 2, $form->querySelectorAll( '[aria-labelledby="admin-app-section-size"] label > [name="size"]' ), 'Several choices stay together, with their texts.' );
	}

	/**
	 * The texts are in the files of WordPress, so this fails when upstream changes one of them.
	 *
	 * @covers ::wp_admin_app_shorten_texts
	 *
	 * @dataProvider data_long_texts
	 */
	public function test_a_long_text_gets_shorter( $file, $start ) {
		$found = preg_match( "/_[_e]\( '(" . preg_quote( $start, '/' ) . "[^']*)'/", file_get_contents( ABSPATH . $file ), $matches );
		$this->assertSame( 1, $found, 'The text is not in WordPress anymore.' );

		$get_texts = function ( $text ) {
			$form = $this->parse( '<form><h2 id="wp-settings-section-optional">Optional</h2><p class="permalink-structure-optional-description">' . $text . '</p><p></p></form>' )->querySelector( 'form' );
			wp_admin_app_shorten_texts( $form );
			return array_map( static fn ( $element ) => $element->textContent, iterator_to_array( $form->querySelectorAll( 'h2, p' ) ) );
		};

		$text  = str_replace( array( '%1$s', '%2$s', '%s' ), array( '512', '512', home_url() ), $matches[1] );
		$texts = $get_texts( $text );
		$this->assertLessThan( strlen( wp_strip_all_tags( $text ) ), strlen( $texts[1] ) );
		$this->assertStringNotContainsString( $start, $texts[1] );
		$this->assertSame( '', $texts[2] );

		// A site can change the texts of WordPress with a filter, also in English.
		$change = static fn ( $translation, $source ) => $source === $matches[1] ? 'The text of this site.' : $translation;
		add_filter( 'gettext', $change, 10, 2 );
		$this->assertSame( array( 'Optional', 'The text of this site.', '' ), $get_texts( __( $matches[1] ) ) ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- It is a text of WordPress.
	}

	public function data_long_texts() {
		return array(
			'site icon'             => array( 'wp-admin/options-general.php', 'The Site Icon is what' ),
			'avatars'               => array( 'wp-admin/options-discussion.php', 'For users without a custom avatar' ),
			'email'                 => array( 'wp-admin/user-edit.php', 'If you change this, an email' ),
			'biography'             => array( 'wp-admin/user-edit.php', 'Share a little biographical' ),
			'sessions'              => array( 'wp-admin/user-edit.php', 'Did you lose your phone' ),
			'application passwords' => array( 'wp-admin/user-edit.php', 'Application passwords allow' ),
			'application name'      => array( 'wp-admin/user-edit.php', 'Required to create an Application' ),
			'permalinks'            => array( 'wp-admin/options-permalink.php', 'If you like, you may enter' ),
		);
	}

	/**
	 * @covers ::wp_admin_app_shorten_texts
	 */
	public function test_only_the_long_texts_of_wordpress_get_shorter() {
		$html = '<form><p>' . __( 'If you change this, an email will be sent at your new address to confirm it. <strong>The new address will not become active until confirmed.</strong>' ) . '</p><p>Another text of a plugin, with <a href="#">a link</a>.</p></form>';
		$form = $this->parse( $html )->querySelector( 'form' );
		wp_admin_app_shorten_texts( $form );
		$texts = $form->querySelectorAll( 'p' );
		$this->assertSame( 'A new address has to be confirmed first, with an email that goes there.', $texts[0]->textContent );
		$this->assertNotNull( $texts[1]->querySelector( 'a' ) );

		// The others have a translation of the long text, and none of the short one.
		add_filter( 'pre_determine_locale', static fn () => 'de_DE' );
		$form = $this->parse( $html )->querySelector( 'form' );
		wp_admin_app_shorten_texts( $form );
		$this->assertStringStartsWith( 'If you change this', trim( $form->querySelector( 'p' )->textContent ) );
	}

	/**
	 * @covers ::wp_admin_app_change_form_row
	 */
	public function test_a_number_says_what_it_counts() {
		$row = $this->parse( '<table><tr><th><label for="size">Size</label></th><td><input type="number" name="size" id="size" aria-describedby="help"></td></tr></table>' )->querySelector( 'tr' );
		wp_admin_app_change_form_row( $row, array( 'unit' => 'pixels' ) );

		$this->assertSame( 'pixels', $row->querySelector( '#size-unit' )->textContent );
		$this->assertSame( 'help size-unit', $row->querySelector( 'input' )->getAttribute( 'aria-describedby' ) );
	}

	/**
	 * @dataProvider data_rows_that_depend_on_a_field
	 *
	 * @covers ::wp_admin_app_hide_form_rows
	 *
	 * @param string $control   The other field.
	 * @param mixed  $value     The value that shows the row.
	 * @param bool   $is_hidden Whether the row is hidden.
	 */
	public function test_rows_that_depend_on_a_field_are_hidden_in_the_first_html( $control, $value, $is_hidden ) {
		$document = Dom\HTMLDocument::createFromString( "<!DOCTYPE html><form><input type=\"hidden\" name=\"front\" value=\"no\">$control<p id=\"row\"></p></form>" );
		$row      = $document->getElementById( 'row' );
		$row->setAttribute( 'data-visible-when', wp_json_encode( array( 'front', $value ) ) );
		wp_admin_app_hide_form_rows( $document->querySelector( 'form' ) );
		$this->assertSame( $is_hidden, $row->hasAttribute( 'hidden' ) );
	}

	public function data_rows_that_depend_on_a_field() {
		$radios = '<input type="radio" name="front" value="posts"%s><input type="radio" name="front" value="page"%s>';
		$select = '<select name="front"><option value="posts">Posts</option><option value="page"%s>Page</option></select>';
		return array(
			'another radio is on'    => array( sprintf( $radios, ' checked', '' ), 'page', true ),
			'the radio is on'        => array( sprintf( $radios, '', ' checked' ), 'page', false ),
			'the checkbox is off'    => array( '<input type="checkbox" name="front" value="1">', true, true ),
			'the checkbox is on'     => array( '<input type="checkbox" name="front" value="1" checked>', true, false ),
			'the first option is on' => array( sprintf( $select, '' ), 'page', true ),
			'the option is on'       => array( sprintf( $select, ' selected' ), 'page', false ),
			'the text is different'  => array( '<input name="front" value="posts">', 'page', true ),
			'there is no field'      => array( '', 'page', false ),
		);
	}

	/**
	 * @covers ::wp_admin_app_arrange_form
	 * @covers ::wp_admin_app_take_form_row
	 * @covers ::wp_admin_app_change_form_row
	 */
	public function test_what_belongs_together_stays_together() {
		$form = $this->parse(
			'<form method="post">
				<p><input type="hidden" name="from" value="profile"></p>
				<table class="form-table">
					<tr><th>Date format</th><td>
						<label><input type="radio" name="format" value="Y"> 2026</label>
						<label><input type="radio" name="format" value="custom"> Custom</label>
						<input name="format_custom" value="y">
					</td></tr>
					<tr><th>Words</th><td><p><label for="words">One word per line.</label></p><p><textarea id="words" name="words"></textarea></p></td></tr>
					<tr class="hide-if-js"><th>Again</th><td><input name="again"></td></tr>
				</table>
				<div class="box"><br><h2>Search engines</h2><p><input name="noindex"></p></div>
				<div id="keys"><h2>Keys</h2><p>For other apps.</p><div class="form-wrap"><input name="key"></div></div>
			</form>'
		)->querySelector( 'form' );
		wp_admin_app_arrange_form(
			$form,
			array(
				'sections' => array(
					array(
						'id'     => 'main',
						'title'  => 'Main',
						'fields' => array( 'format', 'words' ),
					),
				),
				'fields'   => array( 'words' => array( 'description' => 'Names, one per line.' ) ),
			)
		);

		$titles = array();
		foreach ( $form->querySelectorAll( 'section h2' ) as $title ) {
			$titles[] = $title->textContent;
		}
		$this->assertSame( array( 'Main', 'Search engines', 'Keys' ), $titles, 'There is no section for controls that do not show.' );
		foreach ( array( 'from', 'again' ) as $name ) {
			$this->assertNotNull( $form->querySelector( "[name='$name']" ), 'They are still in the form.' );
		}
		$this->assertTrue( $form->querySelector( '.box' )->hasAttribute( 'hidden' ), 'It is empty, and can have a padding.' );
		$this->assertNotNull( $form->querySelector( 'tr:has([value="custom"]) [name="format_custom"]' ) );
		$this->assertSame( 'Words', $form->querySelector( 'label[for="words"]' )->textContent );
		$this->assertStringNotContainsString( 'One word per line.', $form->textContent );
		$this->assertNotNull( $form->querySelector( '#keys [name="key"]' ), 'The script of the element finds its controls.' );
		$this->assertSame( 'For other apps.', $form->querySelector( '[aria-labelledby="admin-app-section-keys"] p' )->textContent );
	}

	/**
	 * @covers ::wp_admin_app_arrange_form
	 * @covers ::wp_admin_app_prepare_save_button
	 *
	 * @dataProvider data_save_buttons
	 *
	 * @param string $buttons The buttons of the form.
	 * @param array  $layout  The layout.
	 * @param string $label   What the first button says then.
	 * @param bool   $waits   Whether it waits for changes.
	 */
	public function test_the_button_that_saves_waits_for_changes( $buttons, $layout, $label, $waits ) {
		$form = $this->parse( "<form method='post'><table class='form-table'><tr><td><input name='a'></td></tr></table><p class='submit'>$buttons</p></form>" )->querySelector( 'form' );
		wp_admin_app_arrange_form( $form, $layout );

		$button = $form->querySelector( '.admin-app__form-footer [type="submit"]' );
		$this->assertSame( $label, $button->getAttribute( 'value' ) );
		$this->assertSame( $waits, 'true' === $button->getAttribute( 'aria-disabled' ) );
		$this->assertFalse( $button->hasAttribute( 'disabled' ), 'It keeps the focus.' );
		$this->assertCount( $waits ? 1 : 0, $form->querySelectorAll( '[role="status"]' ) );
	}

	public static function data_save_buttons() {
		$save = '<input type="submit" name="submit" value="Save Changes">';
		return array(
			'one button'                  => array( $save, array(), 'Save', true ),
			'a form for something new'    => array( '<input type="submit" value="Add User">', array( 'is_new' => true ), 'Add User', false ),
			'several buttons of a plugin' => array( $save . '<input type="submit" name="reset" value="Reset">', array(), 'Save Changes', false ),
		);
	}

	/**
	 * @covers ::wp_admin_app_change_form_row
	 */
	public function test_a_value_that_nobody_can_change_is_text() {
		$form = $this->parse(
			'<form><table class="form-table">
				<tr><th><label for="login">Username</label></th><td><input type="text" id="login" name="login" value="ada &amp; co" readonly></td></tr>
				<tr><th><label for="home">Address</label></th><td><input type="url" id="home" name="home" value="https://example.org"></td></tr>
			</table></form>'
		)->querySelector( 'form' );
		wp_admin_app_arrange_form(
			$form,
			array(
				'sections' => array(
					array(
						'id'     => 'main',
						'title'  => 'Main',
						'fields' => array( 'login', 'home' ),
					),
				),
			)
		);

		$values = $form->querySelectorAll( '.admin-app__value' );
		$this->assertCount( 1, $values );
		$this->assertSame( 'ada & co', $values[0]->textContent );
		$this->assertTrue( $form->querySelector( '#login' )->hasAttribute( 'hidden' ), 'Scripts can still read it.' );
		$this->assertFalse( $form->querySelector( '#home' )->hasAttribute( 'hidden' ) );
	}

	/**
	 * @covers ::wp_admin_app_take_form_control
	 * @covers ::wp_admin_app_change_form_row
	 */
	public function test_a_choice_keeps_its_description() {
		$form = $this->parse(
			'<form><table class="form-table"><tr><th>Structure</th><td>
				<div><input type="radio" id="plain" name="kind" value="" aria-describedby="plain-example"><label for="plain">Plain</label><p><code id="plain-example">/?p=123</code></p></div>
				<div><input type="radio" id="own" name="kind" value="custom"><label for="own">Own</label><input name="structure"></div>
			</td></tr></table></form>'
		)->querySelector( 'form' );
		wp_admin_app_arrange_form(
			$form,
			array(
				'sections' => array(
					array(
						'id'     => 'main',
						'title'  => 'Main',
						'fields' => array( 'kind', 'structure' ),
					),
				),
				'fields'   => array(
					'kind' => array(
						'options' => array(
							'custom' => array(
								'label'       => 'Custom',
								'description' => 'Your own.',
							),
						),
					),
				),
			)
		);

		$descriptions = array();
		foreach ( $form->querySelectorAll( '[name="kind"]' ) as $radio ) {
			$description = $form->querySelector( '#' . $radio->getAttribute( 'aria-describedby' ) );
			$descriptions[ trim( $radio->closest( 'label' )->textContent ) ] = $description->textContent;
			$this->assertSame( $radio->closest( 'label' )->nextElementSibling, $description->closest( 'p' ) );
		}
		$this->assertSame(
			array(
				'Plain'  => '/?p=123',
				'Custom' => 'Your own.',
			),
			$descriptions
		);
	}

	/**
	 * @covers ::wp_admin_app_create_form_person
	 */
	public function test_the_form_of_a_user_starts_with_the_user() {
		$user   = self::factory()->user->create_and_get(
			array(
				'user_login'   => 'ada',
				'display_name' => 'Ada & Co',
			)
		);
		$layout = array(
			'person'   => $user,
			'sections' => array(
				array(
					'id'     => 'name',
					'title'  => 'Name',
					'fields' => array( 'nickname' ),
				),
			),
		);
		$html   = '<form><table class="form-table"><tr><td><input name="nickname"></td></tr></table></form>';
		$form   = $this->parse( $html )->querySelector( 'form' );
		wp_admin_app_arrange_form( $form, $layout );
		$person = $form->querySelector( '.admin-app__sections > :first-child' );
		$this->assertSame( 'Ada & Co', $person->querySelector( '.admin-app__person-name' )->textContent );
		$this->assertSame( 'ada', $person->querySelector( '.admin-app__person-login' )->textContent );
		$this->assertCount( 1, $person->querySelectorAll( 'img' ) );

		update_option( 'show_avatars', '0' );
		$form = $this->parse( $html )->querySelector( 'form' );
		wp_admin_app_arrange_form( $form, $layout );
		$this->assertCount( 0, $form->querySelectorAll( '.admin-app__person img' ) );
	}

	/**
	 * @covers ::wp_admin_app_arrange_privacy_settings
	 */
	public function test_the_privacy_settings_are_one_section() {
		$body = $this->parse(
			'<div class="privacy-settings-body"><h2>Privacy Settings</h2><p>Laws.</p><p><strong><a href="post.php">Edit</a></strong> Help.</p><hr>
			<table class="form-table">
				<tr><th><label for="create-page">Create</label></th><td><form class="wp-create-privacy-page" method="post"><input type="hidden" name="action" value="create-privacy-page"><input type="submit" id="create-page" value="Create"></form></td></tr>
				<tr><th><label for="page_for_privacy_policy">Change</label></th><td><form method="post"><input type="hidden" name="action" value="set-privacy-page"><select name="page_for_privacy_policy" id="page_for_privacy_policy"></select><input type="submit" id="set-page" value="Use This Page"></form></td></tr>
			</table></div>'
		);
		wp_admin_app_arrange_privacy_settings( $body, wp_get_admin_app_form_layout( 'options-privacy.php' ) );

		$this->assertCount( 1, $body->querySelectorAll( 'section' ) );
		$this->assertCount( 3, $body->querySelectorAll( 'section tr' ) );
		$this->assertNotNull( $body->querySelector( 'section a[href="post.php"]' ) );
		$this->assertStringNotContainsString( 'Laws.', $body->textContent );
		$button = $body->querySelector( '.admin-app__form-footer #set-page' );
		$this->assertSame( 'Save', $button->getAttribute( 'value' ) );
		$this->assertSame( $body->querySelector( '#page_for_privacy_policy' )->closest( 'form' )->id, $button->getAttribute( 'form' ), 'The button is not in the form.' );
	}

	/**
	 * Prints a screen like its file does.
	 *
	 * @param string $content What the file prints.
	 * @return string The HTML.
	 */
	private function print_screen( $content ) {
		foreach ( array( 'admin_notices', 'all_admin_notices', 'admin_content_end' ) as $hook ) {
			remove_all_actions( $hook );
		}
		$GLOBALS['wp_admin_app_screen'] = new WP_Admin_App_Screen( 'users.php' );
		add_action(
			'admin_notices',
			static function () {
				wp_admin_notice( 'A notice of a plugin' );
			}
		);
		return get_echo(
			static function () use ( $content ) {
				do_action( 'admin_notices' );
				do_action( 'all_admin_notices' );
				echo $content;
				do_action( 'admin_content_end' );
			}
		);
	}

	/**
	 * @covers WP_Admin_App_Screen
	 */
	public function test_the_number_of_a_view_does_not_need_an_element() {
		$body = $this->parse(
			$this->print_screen(
				'<div class="wrap"><h1>Users</h1><ul class="subsubsub">
				<li><a href="users.php" class="current">All <span class="count">(1,200)</span></a> |</li>
				<li><a href="users.php?view=pitch">Pitch (3)</a> |</li>
				<li><a href="users.php?view=old">Before 2020 (old)</a></li></ul></div>'
			)
		);
		$tabs = json_decode( $body->querySelector( '#wp-admin-app-data' )->textContent, true )['screen']['tabs'];

		$this->assertSame( array( 'All', 'Pitch', 'Before 2020 (old)' ), array_column( $tabs, 'label' ) );
		$this->assertSame( array( 1200, 3, null ), array_column( $tabs, 'count' ) );
	}

	/**
	 * @covers WP_Admin_App_Screen
	 */
	public function test_the_page_has_what_the_file_printed() {
		$html = $this->print_screen(
			'<div class="wrap"><h1 class="wp-heading-inline">Users</h1><a class="page-title-action" href="add.php">Add</a><hr class="wp-header-end">
			<div id="message" class="updated"><p>One more.</p></div><p>Tea &amp; milk</p></div>'
		);
		$body = $this->parse( $html );

		$notices = $body->querySelector( '#wp-admin-app-notices' )->textContent;
		$this->assertStringContainsString( 'A notice of a plugin', $notices );
		$this->assertStringContainsString( 'One more.', $notices );
		$this->assertStringContainsString( '<p>Tea &amp; milk</p>', $body->querySelector( '#wp-admin-app-printed > [data-part=""]' )->innerHTML );
		$this->assertStringNotContainsString( 'page-title-action', $html );

		// React draws the title. What is in the page already is not in the data too.
		$screen = json_decode( $body->querySelector( '#wp-admin-app-data' )->textContent, true )['screen'];
		$this->assertSame( 'Users', $screen['title'] );
		$this->assertArrayNotHasKey( 'html', $screen );
		$this->assertSame( 0, $body->querySelectorAll( 'h1' )->length );
	}

	/**
	 * @covers WP_Admin_App_Screen
	 */
	public function test_a_notice_says_where_the_screen_shows_its_result() {
		$html   = $this->print_screen(
			'<div class="wrap"><h1>Settings</h1><div class="notice notice-success"><p>Settings saved.</p></div>
			<div class="notice notice-success"><p>Settings saved. Now clear the cache.</p></div>
			<div class="notice notice-success"><p>Plugin activated.</p></div></div>'
		);
		$places = array();
		foreach ( $this->parse( $html )->querySelectorAll( '#wp-admin-app-notices .notice-success' ) as $notice ) {
			$places[ trim( $notice->textContent ) ] = $notice->getAttribute( 'data-result-in' );
		}
		$this->assertSame(
			array(
				'Settings saved.'                      => 'button',
				'Settings saved. Now clear the cache.' => null,
				// Only the list of plugins has a switch for it.
				'Plugin activated.'                    => null,
			),
			$places
		);
	}

	/**
	 * @covers WP_Admin_App_Screen
	 */
	public function test_a_plugin_has_its_result_in_its_row_only_when_the_row_stays() {
		$content = '<div class="wrap"><h1>Plugins</h1><div class="updated"><p>Plugin activated.</p></div></div>';
		set_current_screen( 'plugins' );
		$places = array(
			'all'      => 'row',
			'inactive' => null,
		);
		foreach ( $places as $view => $place ) {
			$GLOBALS['status'] = $view;
			$notice            = $this->parse( $this->print_screen( $content ) )->querySelector( '#wp-admin-app-notices .updated' );
			$this->assertSame( $place, $notice->getAttribute( 'data-result-in' ), $view );
		}
		unset( $GLOBALS['status'] );
	}

	/**
	 * @covers WP_Admin_App_Screen
	 */
	public function test_the_classic_screen_shows_when_the_app_fails() {
		add_filter(
			'admin_app_form_layout',
			static function () {
				throw new Error( 'A plugin fails.' );
			}
		);
		$log     = ini_set( 'error_log', '/dev/null' );
		$content = '<div class="wrap"><h1>Users</h1><p>Tea</p></div>';
		$html    = $this->print_screen( $content );
		ini_set( 'error_log', $log );

		$this->assertStringContainsString( 'A notice of a plugin', $html );
		$this->assertStringEndsWith( $content, $html );
	}

	/**
	 * @covers ::wp_admin_app_prepare_theme_image
	 */
	public function test_the_forms_for_the_image_of_a_theme_are_in_sections() {
		$body = $this->parse(
			'<h3>Background Image</h3><h2>Background Image</h2><table class="form-table"><tr><th>Upload</th><td><form id="upload-form"><input type="file"></form></td></tr></table>' .
			'<h2>Display Options</h2><form method="post"><table class="form-table"><tr><th>Color</th><td><input name="color"></td></tr></table></form>'
		);
		wp_admin_app_prepare_theme_image( $body );

		$section = $body->querySelector( '.admin-app__sections' );
		$this->assertStringContainsString( 'Background Image', $section->textContent );
		$this->assertNotNull( $section->querySelector( '#upload-form [type="file"]' ) );
		$this->assertSame( 'Display Options', $body->querySelector( 'form[method] > h2' )->textContent );
		$this->assertCount( 2, $body->querySelectorAll( 'h2' ), 'Nothing is there twice.' );
	}
}
