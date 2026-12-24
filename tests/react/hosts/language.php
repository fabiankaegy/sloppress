<?php
/** Runs a module. */

use WordPress\React\JS\{BigInt, Func, Loop, Obj, Realm, Rt};

require __DIR__ . '/host.php';

$log = static function ( mixed $self, mixed ...$values ): void {
	echo implode( ' ', array_map( static fn ( mixed $value ): string => Rt::display( $value ) . ( $value instanceof BigInt ? 'n' : '' ), $values ) ), "\n";
};
Realm::define( 'console', new Obj( array( 'log' => new Func( $log ) ) ) );
WordPress\React\Modules::load( $argv[1] );
Loop::run();
