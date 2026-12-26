<?php

/**
 * Tests that a site keeps its runs when a new version has other tables.
 *
 * @group runs
 *
 * @covers WP_Run_Store::is_installed
 * @covers WP_Run_Store::install
 */
class Runs_Upgrade_Test extends WP_UnitTestCase {

	public function test_runs_from_before_an_update_are_still_there() {
		global $wpdb;

		$this->assertTrue( WP_Run_Store::install() );
		$id = wp_generate_uuid4();
		// The database ends the transaction of the test here, so everything is undone by hand.
		$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN needs_long', $wpdb->runs ) );
		$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN part', $wpdb->run_events ) );
		$wpdb->insert(
			$wpdb->runs,
			array(
				'id'          => $id,
				'type'        => 'test/old',
				'state'       => 'waiting',
				'state_since' => time(),
				'created_gmt' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		$wpdb->insert(
			$wpdb->run_events,
			array(
				'run_id' => $id,
				'seq'    => 1,
				'type'   => 'question',
				'data'   => '{"name":"a","question":{"message":"x"}}',
			)
		);
		update_option( WP_Run_Store::DB_VERSION_OPTION, 1 );

		try {
			$row = WP_Run_Store::get( $id );
			$this->assertIsArray( $row, 'Without a new run.' );
			$this->assertSame( '0', $row['needs_long'] );
			$this->assertSame( array( 'a' ), array_keys( ( new WP_Run( $row ) )->get_questions() ) );
			$this->assertSame( WP_Run_Store::DB_VERSION, (int) get_option( WP_Run_Store::DB_VERSION_OPTION ) );
		} finally {
			update_option( WP_Run_Store::DB_VERSION_OPTION, 0 );
			WP_Run_Store::install();
			WP_Run_Store::delete( array( $id ) );
			// Later tests share the option.
			$wpdb->query( 'COMMIT' );
		}
	}

	public function test_a_site_without_runs_gets_no_tables() {
		update_option( WP_Run_Store::DB_VERSION_OPTION, 0 );
		$this->assertFalse( WP_Run_Store::is_installed() );
	}
}
