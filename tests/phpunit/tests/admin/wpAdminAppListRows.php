<?php
/**
 * Tests for the list tables that hand their rows to the admin app.
 *
 * Each test compares the rows with those that the app reads from the page that the same table prints.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 *
 * @requires PHP >= 8.4
 */
class Tests_Admin_WpAdminAppListRows extends WP_UnitTestCase {

	/**
	 * What the names of the screens start with. WordPress remembers the columns of each one.
	 *
	 * @var string
	 */
	private $prefix = '';

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-screen.php';
	}

	public function tear_down() {
		$_GET     = array();
		$_REQUEST = array();
		unset( $GLOBALS['mode'], $GLOBALS['post'], $GLOBALS['comment'], $GLOBALS['comment_status'], $GLOBALS['wp_list_table'] );
		parent::tear_down();
	}

	/**
	 * Returns the list of a screen, and what the table printed.
	 *
	 * @param string $file        The name of the file, such as `upload.php`.
	 * @param bool   $prints_rows Whether the table prints the rows.
	 * @return array The list, the table and the HTML.
	 */
	private function read( $file, $prints_rows ) {
		// Each table of comments adds the image of the author.
		$names = clone $GLOBALS['wp_filter']['comment_author'];
		add_filter( 'wp_list_table_class_name', 'wp_admin_app_use_list_table', PHP_INT_MAX );
		if ( 'upload.php' === $file ) {
			set_current_screen( $this->prefix . 'upload' );
			wp_admin_app_prepare_media_library();
			$GLOBALS['mode'] = 'list';
			$table           = _get_list_table( 'WP_Media_List_Table', array( 'screen' => $this->prefix . 'upload' ) );
		} else {
			set_current_screen( $this->prefix . 'edit-comments' );
			$table = _get_list_table( 'WP_Comments_List_Table', array( 'screen' => $this->prefix . 'edit-comments' ) );
		}
		$table->prints_rows = $prints_rows;
		$table->prepare_items();
		$html = '<form method="get">' . get_echo( array( $table, 'display' ) ) . '</form>';
		$body = Dom\HTMLDocument::createFromString( "<!DOCTYPE html><meta charset=\"utf-8\"><body>$html", LIBXML_NOERROR )->body;
		$list = wp_admin_app_read_list( $file, $body, $table );
		// What a fallback would print.
		$full                                  = $prints_rows ? $html : $table->restore_rows( $html );
		$GLOBALS['wp_filter']['comment_author'] = $names;
		return array( $list, $table, $html, $full );
	}

	/**
	 * Writes all markup in a value the same way, for example with the same quotes.
	 *
	 * @param mixed $value The value.
	 * @return mixed The value.
	 */
	private function normalize( $value ) {
		if ( is_object( $value ) || is_array( $value ) ) {
			return array_map( array( $this, 'normalize' ), (array) $value );
		}
		return is_string( $value ) && preg_match( '/[<&]/', $value ) ? Dom\HTMLDocument::createFromString( "<!DOCTYPE html><meta charset=\"utf-8\"><body>$value", LIBXML_NOERROR )->body->innerHTML : $value;
	}

	/**
	 * Compares both ways.
	 *
	 * @param string $file The name of the file.
	 * @return array[] The rows.
	 */
	private function compare( $file ) {
		// The table of comments only prints what is above it the first time.
		$this->read( $file, true );
		list( $printed, , $html ) = $this->read( $file, true );
		list( $list, $table )     = $this->read( $file, false );
		$this->assertStringContainsString( '<th', $html );
		$this->assertCount( count( $printed['rows'] ), $list['rows'] );
		$this->assertNotNull( $table->app_rows );
		foreach ( array( &$printed, &$list ) as &$one ) {
			foreach ( $one['rows'] as &$row ) {
				// The classic link has the date as its text. The app only clicks it.
				if ( 'edit-comments.php' === $file && isset( $row['actions']['view'] ) ) {
					$row['actions']['view']['html'] = preg_replace( '/>[^<]+</', '><', $row['actions']['view']['html'] );
				}
				$row['cells'] = (array) $row['cells'];
				ksort( $row['cells'] );
			}
			unset( $row );
		}
		unset( $one );
		$this->assertSame( $this->normalize( $printed ), $this->normalize( $list ) );
		return array_column( $list['rows'], null, 'id' );
	}

	/**
	 * Adds a column and actions, in different notations.
	 *
	 * @param string $type Either 'comments' or 'media'.
	 */
	private function add_plugin( $type ) {
		$this->prefix = 'tea-';
		add_filter( 'media' === $type ? 'manage_media_columns' : 'manage_tea-edit-comments_columns', static fn( $columns ) => $columns + array( 'tea' => 'Tea' ) );
		add_action(
			"manage_{$type}_custom_column",
			static function ( $column, $id ) {
				echo "<b data-id='$id'>Cup &amp; $column</b>";
			},
			10,
			2
		);
		add_filter(
			'media' === $type ? 'media_row_actions' : 'comment_row_actions',
			static function ( $actions ) {
				unset( $actions['edit'] );
				return array(
					'tea'    => "<a class='x' title='1 > 0' href='?a=1&amp;b=2'>\n Make <i>tea</i> &amp; milk</a>",
					'button' => '<button type="button" data-href="no">Stir</button>',
					'text'   => 'Only text',
				) + $actions;
			}
		);
	}

	/**
	 * Makes comments of all kinds.
	 */
	private function create_comments() {
		$author  = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id = self::factory()->post->create(
			array(
				'post_title'  => 'Tea & "milk"',
				'post_author' => $author,
			)
		);
		$parent  = self::factory()->comment->create(
			array(
				'comment_post_ID'      => $post_id,
				'comment_author'       => 'Grace <3 & Söhne',
				'comment_author_email' => 'grace@example.org',
				'comment_author_url'   => 'https://example.org/a-very-long-address/that/does/not/fit/into/the/table/at/all',
				'comment_author_IP'    => '192.0.2.1',
				'comment_content'      => "<strong>Bold</strong> &amp; <div id=\"inline-1\">x</div>\n\nTwo paragraphs, “quotes”.",
			)
		);
		foreach ( array( '0', '1', 'spam', 'trash' ) as $status ) {
			self::factory()->comment->create(
				array(
					'comment_post_ID'  => $post_id,
					'comment_parent'   => $parent,
					'comment_author'   => '',
					'comment_approved' => $status,
				)
			);
		}
		self::factory()->comment->create_post_comments( self::factory()->attachment->create( array( 'post_status' => 'publish' ) ), 2 );
		return $author;
	}

	/**
	 * @dataProvider data_comments
	 *
	 * @covers WP_Admin_App_Comments_List_Table
	 * @covers ::wp_admin_app_read_actions
	 *
	 * @param string $status     The view.
	 * @param string $role       The role of the user.
	 * @param bool   $has_plugin Whether there is a plugin.
	 */
	public function test_comments( $status, $role, $has_plugin ) {
		$author = $this->create_comments();
		wp_set_current_user( 'author' === $role ? $author : self::factory()->user->create( array( 'role' => $role ) ) );
		if ( $has_plugin ) {
			$this->add_plugin( 'comments' );
		}
		$_REQUEST['comment_status'] = $status;
		$rows                       = $this->compare( 'edit-comments.php' );
		$this->assertNotEmpty( $rows );
		if ( $has_plugin ) {
			$row = reset( $rows );
			$this->assertStringContainsString( 'Cup &amp; tea', $row['cells']['tea'] );
			$this->assertSame( array( 'Make tea & milk', '?a=1&b=2' ), array( $row['actions']['tea']['label'], $row['actions']['tea']['href'] ) );
			$this->assertNull( $row['actions']['button']['href'] );
			$this->assertArrayNotHasKey( 'text', $row['actions'] );
		}
	}

	public static function data_comments() {
		$data = array();
		foreach ( array( 'all', 'moderated', 'approved', 'spam', 'trash' ) as $status ) {
			$data[ $status ]                  = array( $status, 'administrator', false );
			$data[ "$status with a plugin" ] = array( $status, 'administrator', true );
		}
		return $data + array(
			'comments on the own posts' => array( 'all', 'author', false ),
			'comments of others'        => array( 'all', 'contributor', false ),
		);
	}

	/**
	 * @dataProvider data_media
	 *
	 * @covers WP_Admin_App_Media_List_Table
	 * @covers ::wp_admin_app_read_actions
	 *
	 * @param string $filter     The view.
	 * @param string $role       The role of the user.
	 * @param bool   $has_plugin Whether there is a plugin.
	 */
	public function test_media( $filter, $role, $has_plugin ) {
		register_taxonomy_for_object_type( 'post_tag', 'attachment' );
		get_taxonomy( 'post_tag' )->show_admin_column = true;
		$post_id = self::factory()->post->create( array( 'post_title' => 'Tea & "milk"' ) );
		foreach ( array( 0, $post_id, self::factory()->post->create( array( 'post_status' => 'private' ) ) ) as $index => $parent ) {
			$id = self::factory()->attachment->create_object(
				"2026/12/old-town-$index.jpg",
				$parent,
				array(
					'post_mime_type' => $index ? 'image/jpeg' : 'application/pdf',
					'post_title'     => $index ? "Old “town” & <b>$index</b>" : '',
				)
			);
			wp_set_object_terms( $id, $index ? array( 'red', 'blue & green' ) : array(), 'post_tag' );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		if ( $has_plugin ) {
			$this->add_plugin( 'media' );
		}
		if ( $filter ) {
			$_GET['attachment-filter']     = $filter;
			$_REQUEST['attachment-filter'] = $filter;
		}
		$rows = $this->compare( 'upload.php' );
		$this->assertNotEmpty( $rows );
		if ( $has_plugin ) {
			$this->assertStringContainsString( 'Cup &amp; tea', reset( $rows )['cells']['tea'] );
		}
	}

	public static function data_media() {
		return array(
			'all files'            => array( '', 'administrator', false ),
			'files without a post' => array( 'detached', 'administrator', false ),
			'files of others'      => array( '', 'author', false ),
			'a plugin'             => array( '', 'administrator', true ),
		);
	}

	/**
	 * @covers WP_Admin_App_List_Rows
	 */
	public function test_the_classic_screen_gets_its_rows_back() {
		$this->create_comments();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->read( 'edit-comments.php', true );
		list( , , $printed )      = $this->read( 'edit-comments.php', true );
		list( , , $short, $full ) = $this->read( 'edit-comments.php', false );
		$this->assertStringNotContainsString( "<tr id='comment-", $short );
		// The numbers of the checkboxes in the header go on, and addresses have random entities against spam.
		$normalize = static fn( $html ) => html_entity_decode( preg_replace( '/cb-select-all-\d+/', '', $html ) );
		$this->assertSame( $normalize( $printed ), $normalize( $full ) );
	}

	/**
	 * @covers WP_Admin_App_List_Rows
	 */
	public function test_an_empty_table_says_so() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		list( $list, $table ) = $this->read( 'edit-comments.php', false );
		$this->assertNull( $table->app_rows );
		$this->assertSame( array(), $list['rows'] );
		$this->assertSame( 'No comments found.', $list['empty'] );
	}
}
