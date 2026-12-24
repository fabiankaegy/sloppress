<?php
/**
 * Tests for the screens of a site in a network, in the admin app.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 * @group ms-required
 *
 * @requires PHP >= 8.4
 */
class Tests_Admin_WpAdminAppSites extends WP_UnitTestCase {

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-screen.php';
	}

	private function parse( $html ) {
		return Dom\HTMLDocument::createFromString( "<!DOCTYPE html><body>$html", LIBXML_NOERROR )->body;
	}

	/**
	 * Prints the sites as `my-sites.php` does.
	 *
	 * @param int    $primary  The ID of the primary site.
	 * @param string $actions  What a plugin adds to the links of each site.
	 * @param string $settings What a plugin adds to each site.
	 * @param string $all      What a plugin adds for all sites.
	 * @return array The data.
	 */
	private function read( $primary, $actions = '', $settings = '', $all = '' ) {
		$options = '';
		$items   = '';
		foreach ( get_blogs_of_user( get_current_user_id() ) as $blog ) {
			$options .= sprintf( '<option value="%d"%s>%s</option>', $blog->userblog_id, selected( $primary, $blog->userblog_id, false ), $blog->domain );
			$items   .= '<li><h2>' . esc_html( $blog->blogname ) . "</h2><p class='my-sites-actions'><a href='https://example.org/'>Visit</a> | <a href='https://example.org/wp-admin/'>Dashboard</a>$actions</p>$settings</li>";
		}
		$html = '<div class="wrap"><form id="myblogs" method="post"><table class="form-table"><tr><td><select name="primary_blog" id="primary_blog">' . $options . '</select></td></tr></table><br class="clear" />'
			. '<ul class="my-sites striped">' . ( $all ? "<h2>Global Settings</h2>$all" : '' ) . $items . '</ul><input type="hidden" name="action" value="updateblogsettings" /><input type="hidden" name="_wpnonce" value="nonce" /><p class="submit"><input type="submit" value="Save Changes"></p></form></div>';
		return wp_admin_app_read_my_sites( $this->parse( $html ) );
	}

	private function create_sites() {
		$user_id = self::factory()->user->create();
		wp_set_current_user( $user_id );
		$ids = array();
		foreach ( array( 'Depot & Co', 'Stops' ) as $title ) {
			$ids[] = self::factory()->blog->create(
				array(
					'title'   => $title,
					'user_id' => $user_id,
				)
			);
		}
		return $ids;
	}

	/**
	 * @covers ::wp_admin_app_read_my_sites
	 * @covers ::wp_admin_app_read_site_links
	 */
	public function test_the_sites_of_the_user() {
		$ids  = $this->create_sites();
		$tool = $this->read( $ids[1] );

		$this->assertContains( $ids[0], wp_list_pluck( $tool['sites'], 'id' ) );
		$this->assertContains( 'Depot & Co', wp_list_pluck( $tool['sites'], 'name' ) );
		$this->assertSame( $ids[1], $tool['primary'] );
		$this->assertSame( array( 'Visit', 'Dashboard' ), wp_list_pluck( $tool['sites'][0]['links'], 'label' ) );
		$this->assertSame( array( 'action', '_wpnonce' ), wp_list_pluck( $tool['fields'], 'name' ) );
		$this->assertSame( array(), $tool['parts'] );
		$this->assertFalse( $tool['canSave'] );
	}

	/**
	 * @covers ::wp_admin_app_read_my_sites
	 * @covers ::wp_admin_app_read_site_links
	 */
	public function test_what_plugins_add() {
		$ids  = $this->create_sites();
		$tool = $this->read( $ids[0], ' | <a href="https://example.org/shop/">Shop</a>', '<label><input type="checkbox" name="news[]"> News</label>', '<p>Weekly</p>' );
		$this->assertSame( 'Shop', $tool['sites'][0]['links'][2]['label'] );
		$this->assertStringContainsString( 'name="news[]"', $tool['parts'][ "site-$ids[0]" ] );
		$this->assertSame( '<p>Weekly</p>', $tool['parts']['settings'] );
		$this->assertTrue( $tool['canSave'] );

		// Something that is no link keeps its markup. It needs no button to save.
		$tool = $this->read( $ids[0], ' <button onclick="acme()">Copy</button>' );
		$this->assertNull( $tool['sites'][0]['links'] );
		$this->assertStringContainsString( '<button onclick="acme()">', $tool['parts'][ "links-$ids[0]" ] );
		$this->assertFalse( $tool['canSave'] );
	}

	/**
	 * @covers ::wp_admin_app_read_delete_site
	 */
	public function test_deleting_a_site_needs_the_form_and_the_email() {
		$tool = wp_admin_app_read_delete_site(
			$this->parse( '<div class="wrap"><h1>Delete Site</h1><p>You can <strong>delete</strong> it.</p><p>Remember.</p><form method="post" name="deletedirect"><input type="hidden" name="_wpnonce" value="nonce"><input type="hidden" name="action" value="deleteblog"><p><input id="confirmdelete" type="checkbox" name="confirmdelete" value="1"> <label for="confirmdelete"><strong>I am sure.</strong></label></p><p class="submit"><input type="submit" value="Delete My Site Permanently"></p></form></div>' )
		);
		$this->assertFalse( $tool['isSent'] );
		$this->assertSame( array( 'You can delete it.', 'Remember.' ), $tool['texts'] );
		$this->assertSame( array( '_wpnonce', 'action' ), wp_list_pluck( $tool['fields'], 'name' ) );
		$this->assertSame( array( 'I am sure.', 'Delete My Site Permanently' ), array( $tool['confirmation'], $tool['button'] ) );

		$tool = wp_admin_app_read_delete_site( $this->parse( '<div class="wrap"><h1>Delete Site</h1><p>Check your email.</p></div>' ) );
		$this->assertTrue( $tool['isSent'] );

		// A plugin has something else there.
		$this->assertNull( wp_admin_app_read_delete_site( $this->parse( '<div class="wrap"><h1>Delete Site</h1></div>' ) ) );
	}
}
