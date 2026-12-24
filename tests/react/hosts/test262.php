<?php
/** Runs tests of test262, each one in its own process. */

use WordPress\React\JS\{Buffer, Func, JsThrow, Loop, Obj, Realm, Rt};
use WordPress\React\Modules;

require __DIR__ . '/host.php';

/** Describes what a test threw. */
function describe( Throwable $error ): string {
	if ( ! $error instanceof JsThrow ) {
		return 'PHP: ' . get_class( $error ) . ': ' . $error->getMessage() . ' in ' . basename( $error->getFile() ) . ':' . $error->getLine();
	}
	$value = $error->value;
	if ( ! $value instanceof Obj ) {
		return 'Threw ' . Rt::display( $value );
	}
	$name = $value->get( 'name' ) ?? $value->get( 'constructor' )?->get( 'name' );
	return Rt::str( $name ) . ': ' . Rt::str( $value->get( 'message' ) );
}

Realm::define(
	'$262',
	new Obj(
		array(
			'detachArrayBuffer' => new Func(
				static function ( mixed $self, Buffer $buffer ): void {
					$buffer->detach();
				}
			),
		)
	)
);

// What every test needs, so that starting one is cheap.
array_map( Realm::global( ... ), array( 'Object', 'Array', 'String', 'Error' ) );

foreach ( json_decode( file_get_contents( $argv[1] ), true ) as $test ) {
	$output  = $test['compiled'] . '.txt';
	$process = pcntl_fork();
	if ( 0 === $process ) {
		register_shutdown_function(
			static function () use ( $output ): void {
				if ( ! is_file( $output ) ) {
					file_put_contents( $output, 'PHP: ' . ( error_get_last()['message'] ?? 'exit' ) );
				}
			}
		);
		pcntl_alarm( 8 );
		$printed = '';
		Realm::define(
			'print',
			new Func(
				static function ( mixed $self, mixed $text = null ) use ( &$printed ): void {
					$printed .= Rt::str( $text ) . "\n";
				}
			)
		);
		try {
			Modules::load( $test['compiled'] );
			Loop::run();
			$result = ! $test['isAsync'] || str_contains( $printed, 'Test262:AsyncTestComplete' ) ? '' : "Async: $printed";
		} catch ( Throwable $error ) {
			try {
				$result = describe( $error );
			} catch ( Throwable ) {
				$result = 'Threw something that has no description';
			}
		}
		file_put_contents( $output, $result );
		// Without the destructors of PHP.
		posix_kill( getmypid(), SIGKILL );
	}
	pcntl_waitpid( $process, $status );
	$message = is_file( $output ) ? file_get_contents( $output ) : 'Timeout';
	echo json_encode(
		array(
			'file'    => $test['file'],
			'status'  => '' === $message ? 'pass' : 'fail',
			'message' => substr( $message, 0, 300 ),
		),
		JSON_INVALID_UTF8_SUBSTITUTE
	), "\n";
}
