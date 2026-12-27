<?php
/**
 * Tests for the classes that load when something uses them.
 *
 * @package WordPress
 *
 * @group load
 */
class Tests_Load_ClassLoading extends WP_UnitTestCase {

	/**
	 * A wrong name or path would only be a fatal error once something uses the class.
	 */
	public function test_every_file_has_its_class_and_nothing_else() {
		$settings = file_get_contents( ABSPATH . 'wp-settings.php' );
		foreach ( _WP_CLASS_FILES as $class_name => $file ) {
			$this->assertTrue( class_exists( $class_name ), $class_name );
			$this->assertSame( realpath( ABSPATH . WPINC . $file ), realpath( ( new ReflectionClass( $class_name ) )->getFileName() ) );
			$this->assertStringNotContainsString( "'$file'", $settings, 'The file would load twice.' );
			$this->assertDoesNotMatchRegularExpression( '/^(add_action|add_filter|function|const) ?/m', file_get_contents( ABSPATH . WPINC . $file ), 'A class that nothing uses must not be missed.' );
		}
	}

	/**
	 * A file of the fork that only has a class would make every request slower.
	 */
	public function test_a_request_does_not_load_classes_for_other_requests() {
		$output = shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( 'define( "ABSPATH", ' . var_export( ABSPATH, true ) . ' ); define( "WPINC", "wp-includes" ); require ABSPATH . WPINC . "/class-loading.php"; echo (int) class_exists( "WP_Run", false ), (int) class_exists( "WP_Run" ), (int) class_exists( "WP_Missing" );' ) );
		$this->assertSame( '010', $output );
	}
}
