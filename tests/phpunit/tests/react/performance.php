<?php

use WordPress\React\App;
use WordPress\React\Element;
use WordPress\React\JS\Func;
use WordPress\React\JS\Obj;
use WordPress\React\Server\Hooks;

/**
 * Tests what makes rendering fast, which would otherwise get lost without anything that fails.
 *
 * @package WordPress
 * @subpackage React
 *
 * @group react
 *
 * @requires PHP 8.4
 */
class Tests_React_Performance extends WP_UnitTestCase {

	/** Functions that PHP runs without a call, if it knows that the namespace does not have its own. */
	private const FUNCTIONS = array( 'array_key_exists', 'array_slice', 'chr', 'count', 'in_array', 'is_array', 'is_bool', 'is_float', 'is_int', 'is_object', 'is_scalar', 'is_string', 'ord', 'strlen', 'strval' );

	/**
	 * @coversNothing
	 */
	public function test_files_import_the_functions_that_php_makes_faster() {
		$missing = array();
		$files   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( ABSPATH . WPINC . '/react/src', FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			$code = file_get_contents( $file );
			if ( ! str_ends_with( $file, '.php' ) || ! str_contains( $code, "\nnamespace " ) ) {
				continue;
			}
			preg_match( '/^use function (.*);$/m', $code, $imports );
			preg_match_all( '/(?<![\w\\\\$:>])(?<!function )(' . implode( '|', self::FUNCTIONS ) . ')\(/', $code, $calls );
			foreach ( array_diff( array_unique( $calls[1] ), explode( ', ', $imports[1] ?? '' ) ) as $name ) {
				$missing[] = basename( $file ) . ": $name";
			}
		}
		$this->assertSame( array(), $missing, 'Add these to `use function` at the top of the file.' );
	}

	/**
	 * @covers WordPress\React\Server\Hooks::pause_garbage_collector
	 */
	public function test_large_apps_collect_their_own_garbage() {
		$limit     = new ReflectionProperty( Hooks::class, 'collect_at' );
		$component = new Func(
			static function (): string {
				$object = new Obj();
				$object->set( 'self', $object );
				return 'a';
			}
		);
		$render    = static fn (): string => App::render( new Element( $component ) )['html'];
		try {
			Hooks::pause_garbage_collector();
			$this->assertFalse( gc_enabled() );
			$runs = gc_status()['runs'];
			$this->assertSame( 'a', $render() );
			$this->assertSame( $runs, gc_status()['runs'] );

			$limit->setValue( null, 0 );
			$this->assertSame( 'a', $render() );
			$this->assertSame( $runs + 1, gc_status()['runs'] );
			$this->assertGreaterThan( memory_get_usage(), $limit->getValue() );
		} finally {
			gc_enable();
			$limit->setValue( null, PHP_INT_MAX );
		}
	}
}
