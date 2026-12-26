<?php
/**
 * Tests for the words of the admin app.
 *
 * @package WordPress
 * @subpackage UnitTests
 *
 * @group admin
 */
class Tests_Admin_wpAdminAppWords extends WP_UnitTestCase {
	/**
	 * @dataProvider data_labels
	 *
	 * @covers ::wp_admin_app_get_label
	 *
	 * @param string $label    The label.
	 * @param string $expected The label in the app.
	 * @param string $noun     Optional. What it is about.
	 */
	public function test_labels_are_in_sentence_case( $label, $expected, $noun = '' ) {
		$this->assertSame( $expected, wp_admin_app_get_label( $label, $noun ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_labels() {
		return array(
			'an action'                  => array( 'Delete Permanently', 'Delete permanently' ),
			'space around it'            => array( "\n\tAdd User\n", "\n\tAdd user\n" ),
			'the end of a sentence'      => array( 'No posts found in Trash.', 'No posts found in trash.' ),
			'a name'                     => array( 'WordPress Events and News', 'WordPress events and news' ),
			'an abbreviation'            => array( 'Media File URL', 'Media file URL' ),
			'a product'                  => array( 'Site Health', 'Site Health' ),
			'the name of a plugin'       => array( 'Add Acme Template', 'Add Acme Template' ),
			'a title in quotes'          => array( 'Compare Revisions of “Contact Page”', 'Compare revisions of “Contact Page”' ),
			'a name after a colon'       => array( 'Edit Site: Harbour Workshop', 'Edit site: Harbour Workshop' ),
			'a post type'                => array( 'Add Book', 'Add book', 'Book' ),
			'a post type in a sentence'  => array( 'Search Style books', 'Search style books', 'Style books' ),
			'a post type with two words' => array( 'Add Tea Room', 'Add Tea Room', 'Tea Room' ),
			'a part of a theme'          => array( 'Edit Template Part', 'Edit template part' ),
			'one word'                   => array( 'Save', 'Save' ),
		);
	}

	/**
	 * @covers ::wp_admin_app_get_label
	 */
	public function test_other_languages_keep_their_translations() {
		add_filter( 'pre_determine_locale', static fn() => 'de_DE' );
		$this->assertSame( 'Neue Site', wp_admin_app_get_label( 'Neue Site' ) );
	}

	/**
	 * @covers ::wp_admin_app_change_labels
	 */
	public function test_only_labels_change() {
		$html = '<h1>Media Library</h1>'
			. '<table><thead><tr><th><a href="?orderby=date"><span>Last Used</span></a></th></tr></thead><tbody><tr><td>New Page</td></tr></tbody></table>'
			. '<button class="button" data-choose-text="Choose a Site Icon">Remove Site Icon</button>'
			. '<input type="submit" value="Save Settings"><input type="text" value="New Post">'
			. '<ul class="categorychecklist"><li><label>New Products</label></li></ul>'
			. '<div class="plugin-card"><h3>Custom Post Order</h3></div>';
		$body = Dom\HTMLDocument::createFromString( "<!DOCTYPE html><body>$html", LIBXML_NOERROR )->body;
		wp_admin_app_change_labels( $body );
		$this->assertSame(
			strtr(
				$html,
				array(
					'Media Library'      => 'Media library',
					'Last Used'          => 'Last used',
					'Choose a Site Icon' => 'Choose a site icon',
					'Remove Site Icon'   => 'Remove site icon',
					'Save Settings'      => 'Save settings',
				)
			),
			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The name of the DOM.
			$body->innerHTML
		);
	}

	/**
	 * @covers ::wp_admin_app_get_settings_title
	 */
	public function test_settings_have_the_name_of_the_menu() {
		$GLOBALS['submenu'] = array(
			'options-general.php' => array( array( 'Permalinks', 'manage_options', 'options-permalink.php' ) ),
		);
		$this->assertSame( 'Permalinks', wp_admin_app_get_settings_title( 'options-permalink.php' ) );
		$this->assertNull( wp_admin_app_get_settings_title( 'users.php' ) );
		unset( $GLOBALS['submenu'] );
	}

	/**
	 * @covers ::wp_admin_app_change_menu_labels
	 * @covers ::wp_admin_app_change_file_editor_labels
	 */
	public function test_only_the_labels_of_wordpress_in_the_menu_change() {
		global $submenu;
		$before = $submenu;
		register_post_type(
			'book',
			array(
				'labels' => array(
					'name'          => 'Books',
					'singular_name' => 'Book',
				),
			)
		);
		register_taxonomy( 'topic', 'book' );
		$submenu = array(
			'edit.php?post_type=book' => array(
				5  => array( 'All Books', 'edit_posts', 'edit.php?post_type=book' ),
				10 => array( 'Add Book', 'edit_posts', 'post-new.php?post_type=book' ),
				15 => array( 'Media Types', 'edit_posts', 'edit-tags.php?taxonomy=topic&amp;post_type=book' ),
			),
			'link-manager.php'        => array(
				15 => array( 'Link Categories', 'manage_categories', 'edit-tags.php?taxonomy=link_category' ),
			),
			'tools.php'               => array(
				5  => array( 'Available Tools', 'edit_posts', 'tools.php' ),
				20 => array( 'Site Health <span class="count">4 Items</span>', 'manage_options', 'site-health.php' ),
				25 => array( 'Export Personal Data <span>4 New Items</span>', 'manage_options', 'export-personal-data.php' ),
				60 => array( 'Theme File Editor', 'edit_themes', 'theme-editor.php' ),
			),
		);

		wp_admin_app_change_menu_labels();
		// What a plugin adds after that.
		$submenu['tools.php'][] = array( 'Export Posts', 'manage_options', 'plugin' );
		wp_admin_app_change_file_editor_labels();
		$labels  = array_map( static fn( $items ) => array_column( $items, 0 ), $submenu );
		$submenu = $before;

		$this->assertSame(
			array(
				'edit.php?post_type=book' => array( 'All books', 'Add book', 'Media Types' ),
				'link-manager.php'        => array( 'Link categories' ),
				'tools.php'               => array( 'Available tools', 'Site Health <span class="count">4 Items</span>', 'Export personal data <span>4 New Items</span>', 'Theme file editor', 'Export Posts' ),
			),
			$labels
		);
	}

	/**
	 * @covers ::wp_admin_app_change_menu_labels
	 */
	public function test_the_menu_changes_before_plugins_add_items() {
		$this->assertSame( PHP_INT_MIN, has_action( 'admin_menu', 'wp_admin_app_change_menu_labels' ) );
	}
}
