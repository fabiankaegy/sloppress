<?php

/**
 * Checks that the list of all files of the admin is complete and says what the code does.
 *
 * @group admin
 */
class Tests_Admin_WpAdminAppInventory extends WP_UnitTestCase {

	const STATES = array( 'done', 'done, release text', 'markup', 'open', 'own app', 'no screen', 'setup' );

	const FOLDER = ABSPATH . '../tools/slopfork/admin/';

	/**
	 * The states by file.
	 *
	 * @var string[]
	 */
	private static $states = array();

	public static function wpSetUpBeforeClass() {
		require_once self::FOLDER . 'classic-code.php';
		preg_match_all( '/^\| `([^`]+\.php)` \| ([^|]+) \|/m', file_get_contents( self::FOLDER . 'SCREENS.md' ), $rows, PREG_SET_ORDER );
		foreach ( $rows as $row ) {
			self::$states[ $row[1] ] = trim( $row[2] );
		}
	}

	public function test_every_file_of_the_admin_has_a_state() {
		$this->assertSame( array(), slopfork_find_new_screens( untrailingslashit( ABSPATH ), file_get_contents( self::FOLDER . 'SCREENS.md' ) ), 'A new screen is one of the admin app. See gutenberg/routes/admin-screen/README.md.' );
		foreach ( array_keys( self::$states ) as $file ) {
			$this->assertFileExists( ABSPATH . "wp-admin/$file" );
		}
		$this->assertEmpty( array_diff( self::$states, self::STATES ), 'There is no other state.' );
	}

	/**
	 * We only add screens to the admin app. What is in the list comes from upstream.
	 */
	public function test_there_are_no_new_classic_screens() {
		$found = slopfork_find_classic_code( untrailingslashit( ABSPATH ) );
		$known = file( self::FOLDER . 'classic-code.txt', FILE_IGNORE_NEW_LINES );

		$this->assertSame( array(), array_values( array_diff( $found, $known ) ), 'Make this a screen of the admin app. See gutenberg/routes/admin-screen/README.md.' );
		$this->assertSame( array(), array_values( array_diff( $known, $found ) ), 'This is gone, so remove it from tools/slopfork/admin/classic-code.txt.' );
	}

	/**
	 * @requires PHP 8.4
	 * @dataProvider data_admins
	 *
	 * @param string $folder The folder of the files.
	 * @param string $screen The screen that is in this admin.
	 */
	public function test_the_states_are_what_the_code_does( $folder, $screen ) {
		$files = array();
		foreach ( self::$states as $file => $state ) {
			if ( in_array( $state, array( 'done', 'done, release text', 'markup' ), true ) && ( '' === $folder ? ! str_contains( $file, '/' ) : str_starts_with( $file, $folder ) ) ) {
				$files[] = basename( $file );
			}
		}

		// With widgets as blocks, `widgets.php` is an app already.
		add_filter( 'use_widgets_block_editor', '__return_false' );
		set_current_screen( $screen );
		// The posts lists have their own code, and the others are pages of the app.
		$this->assertEqualSets( array_diff( $files, array( 'edit.php', 'font-library.php', 'options-connectors.php' ) ), array_keys( wp_get_admin_app_screens() ) );
	}

	public function data_admins() {
		return array(
			'a site'    => array( '', 'dashboard' ),
			'a network' => array( 'network/', 'dashboard-network' ),
			'a user'    => array( 'user/', 'dashboard-user' ),
		);
	}
}
