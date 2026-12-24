<?php
/** Runs a module. */

use WordPress\React\JS\{BigInt, Func, Loop, Obj, Realm, Rt};

require __DIR__ . '/host.php';

/** `@wordpress/date` reads its settings from a script, but the test sets them itself. */
function wp_scripts(): object {
	return new class() {
		public function get_data(): array {
			return array();
		}
	};
}

$log = static function ( mixed $self, mixed ...$values ): void {
	echo implode( ' ', array_map( static fn ( mixed $value ): string => Rt::display( $value ) . ( $value instanceof BigInt ? 'n' : '' ), $values ) ), "\n";
};
Realm::define( 'console', new Obj( array( 'log' => new Func( $log ) ) ) );
WordPress\React\Modules::load( $argv[1] );
Loop::run();
