<?php

/**
 * Tests that an importer can use connectors, with the example plugins and the services for them.
 *
 * @group connectors
 */
class Connectors_Importer_Test extends WP_UnitTestCase {

	/** After how many requests the service wants a pause. */
	private $busy_after = 0;

	public static function set_up_before_class() {
		parent::set_up_before_class();
		foreach ( array( 'services', 'acme-pages', 'import-documents' ) as $file ) {
			require_once dirname( __DIR__, 4 ) . "/tools/slopfork/connectors-demo/$file.php";
		}
		// Only the example, and not the connectors of everybody again.
		$GLOBALS['wp_filter']['wp_connectors_init']->do_action( array( WP_Connector_Registry::get_instance() ) );
	}

	public static function tear_down_after_class() {
		WP_Connector_Registry::get_instance()->unregister( 'acme-pages' );
		parent::tear_down_after_class();
	}

	public function set_up() {
		parent::set_up();
		// The hooks of the files are gone after the first test.
		add_filter( 'pre_http_request', 'demo_services_answer', 10, 3 );
		add_filter( 'pre_http_request', array( $this, 'be_busy' ), 20 );
		$needs = array( 'core/document-query', 'core/document-folder-query', 'core/document-get' );
		wp_register_connector_use(
			'import-documents/import',
			array(
				'label' => 'Import',
				'needs' => $needs,
			)
		);
		wp_register_run_type(
			'import-documents/import',
			array(
				'label'               => 'Import',
				'permission_callback' => '__return_true',
				'callback'            => 'import_documents_run',
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( wp_connect_connector( 'acme-pages', 'acme_secret_demo' ) );
	}

	public function tear_down() {
		wp_unregister_connector_use( 'import-documents/import' );
		wp_unregister_run_type( 'import-documents/import' );
		$this->remove_added_uploads();
		parent::tear_down();
	}

	public function be_busy( $response ) {
		return $this->busy_after && 0 === --$this->busy_after
			? demo_services_send( 429, array(), array( 'retry-after' => '60' ) )
			: $response;
	}

	private function start( $folder ) {
		$run = wp_start_run(
			'import-documents/import',
			array(
				'connector' => 'acme-pages',
				'folder'    => $folder,
			)
		);
		$this->assertInstanceOf( WP_Run::class, $run );
		return wp_work_on_run( $run );
	}

	public function test_an_import_of_many_documents_goes_on_after_a_pause() {
		$this->busy_after = 90;

		$run = $this->start( 'a1-archive' );
		$this->assertFalse( $run->is_over() );
		$done = $run->get_progress()['done'];
		$this->assertGreaterThan( 20, $done );
		$this->assertLessThan( 60, $done );

		// Nothing happens until the time that the service said.
		$requests = get_option( 'demo_services_requests' );
		$this->continue_run( $run );
		$this->assertSame( $requests, get_option( 'demo_services_requests' ) );

		delete_transient( 'wp_connector_pause_acme-pages' );
		$run = $this->continue_run( $run );
		$this->assertSame( 'completed', $run->state );
		$this->assertSame( array( 'imported' => 230 ), $run->result );

		$sources = $GLOBALS['wpdb']->get_col( "SELECT meta_value FROM {$GLOBALS['wpdb']->postmeta} WHERE meta_key = '_import_documents_source'" );
		$this->assertCount( 230, $sources );
		$this->assertCount( 230, array_unique( $sources ) );

		// The next time, only what changed.
		$requests = (int) get_option( 'demo_services_requests' );
		$this->assertSame( array( 'imported' => 0 ), $this->start( 'a1-archive' )->result );
		$this->assertSame( $requests + 1, (int) get_option( 'demo_services_requests' ) );
	}

	private function continue_run( WP_Run $run ) {
		// A run that only waits does that for a few seconds.
		$GLOBALS['wpdb']->query( "UPDATE {$GLOBALS['wpdb']->runs} SET not_before = 0" );
		return wp_work_on_run( wp_get_run( $run->id ) );
	}

	public function test_an_import_has_the_pictures_and_keeps_what_people_changed() {
		$run = $this->start( 'a1-drafts' );
		$this->assertSame( array( 'imported' => 3 ), $run->result );

		$post = get_page_by_path( 'a-morning-in-the-harbour', OBJECT, 'post' ) ?? get_posts(
			array(
				'post_status' => 'draft',
				's'           => 'A morning in the harbour',
			)
		)[0];
		$this->assertStringContainsString( wp_get_upload_dir()['baseurl'], $post->post_content );
		$this->assertStringNotContainsString( 'data-file', $post->post_content );

		wp_update_post(
			array(
				'ID'           => $post->ID,
				'post_status'  => 'publish',
				'post_content' => 'Ours.',
			)
		);
		delete_option( 'import_documents_' . md5( wp_json_encode( $run->input ) ) );
		$this->start( 'a1-drafts' );
		$this->assertSame( 'Ours.', get_post( $post->ID )->post_content );
	}

	public function test_a_person_can_choose_a_service_for_an_import() {
		$ask = static fn( $id ) => wp_ask_connector( 'import-documents/import', 'core/document-folder-query', array(), array( 'connector' => $id ) );

		$this->assertSame( array( 'Drafts for the website', 'Archive' ), wp_list_pluck( $ask( 'acme-pages' )['items'], 'name' ) );
		$this->assertSame( 'connector_not_connected', $ask( 'openai' )->get_error_code() );
	}
}
