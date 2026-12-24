<?php
/** Runs a module. */

use WordPress\React\JS\{Func, Loop, Obj, Realm, Rt};

require __DIR__ . '/host.php';

$log = static function ( mixed $self, mixed ...$values ): void {
	echo implode( ' ', array_map( Rt::display( ... ), $values ) ), "\n";
};
Realm::define( 'console', new Obj( array( 'log' => new Func( $log ) ) ) );
WordPress\React\Modules::load( $argv[1] );
Loop::run();
