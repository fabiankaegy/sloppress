<?php
/** Runs web-platform-tests, each file in its own process. */

use WordPress\React\JS\{Func, GlobalObj, JsThrow, Loop, Obj, Realm, Rt};
use WordPress\React\Modules;

require __DIR__ . '/host.php';

[ , $harness, $tests ] = $argv;

Realm::define( 'self', Realm::global( 'globalThis' ) );
Realm::define( 'GLOBAL', new Obj( array_map( static fn ( bool $value ): Func => new Func( static fn (): bool => $value ), array( 'isWindow' => false, 'isWorker' => false, 'isShadowRealm' => false ) ) ) );
// A test assigns to it without a declaration.
Realm::define( 'structuredCloneBatteryOfTests', null );
Modules::load( $harness );

foreach ( json_decode( file_get_contents( $tests ), true ) as $test ) {
	$output  = $test['compiled'] . '.txt';
	$process = pcntl_fork();
	if ( 0 === $process ) {
		$results = array();
		$write   = static function ( ?string $problem ) use ( $output, &$results ): void {
			if ( null !== $problem ) {
				$results[] = array(
					'name'    => 'The complete file',
					'passed'  => false,
					'message' => $problem,
				);
			}
			file_put_contents( $output, json_encode( $results, JSON_INVALID_UTF8_SUBSTITUTE ) );
		};
		register_shutdown_function( static fn () => $write( 'PHP: ' . ( error_get_last()['message'] ?? 'exit' ) ) );
		pcntl_alarm( 25 );
		$url = parse_url( $test['url'] );
		Realm::define(
			'location',
			new Obj(
				array(
					'href'     => $test['url'],
					'origin'   => "http://$url[host]:$url[port]",
					'pathname' => $url['path'],
					'search'   => '',
					'protocol' => 'http:',
					'host'     => "$url[host]:$url[port]",
				)
			)
		);
		if ( class_exists( 'WordPress\React\JS\Web\Fetch' ) ) {
			WordPress\React\JS\Web\Fetch::$base = $test['url'];
		}
		$is_done = false;
		Rt::call(
			Realm::global( 'add_result_callback' ),
			null,
			new Func(
				static function ( mixed $self, Obj $result ) use ( &$results ): void {
					$results[] = array(
						'name'    => Rt::str( $result->get( 'name' ) ),
						'passed'  => 0 === $result->get( 'status' ),
						'message' => substr( Rt::str( $result->get( 'message' ) ), 0, 300 ),
					);
				}
			)
		);
		Rt::call(
			Realm::global( 'add_completion_callback' ),
			null,
			new Func(
				static function () use ( &$is_done ): void {
					$is_done = true;
				}
			)
		);
		try {
			Modules::load( $test['compiled'] );
			Loop::run(
				static function () use ( &$is_done ): bool {
					return $is_done;
				},
				microtime( true ) + 10
			);
			$write( $is_done ? null : 'The tests do not end' );
		} catch ( Throwable $error ) {
			$write( $error instanceof JsThrow ? $error->getMessage() : 'PHP: ' . get_class( $error ) . ': ' . $error->getMessage() . ' in ' . basename( $error->getFile() ) . ':' . $error->getLine() );
		}
		// Without the destructors of PHP.
		posix_kill( getmypid(), SIGKILL );
	}
	pcntl_waitpid( $process, $status );
	echo json_encode(
		array(
			'file'    => $test['file'],
			'results' => is_file( $output ) ? json_decode( file_get_contents( $output ), true ) : array(
				array(
					'name'    => '',
					'passed'  => false,
					'message' => 'Timeout',
				),
			),
		)
	), "\n";
}
