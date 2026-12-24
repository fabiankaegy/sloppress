<?php
/** Turns rows into HTML with PHP. */

use WordPress\React\Api\React;
use WordPress\React\{Element, Modules};
use WordPress\React\Flight\Response;
use WordPress\React\JS\{Loop, Obj, Rt};
use WordPress\React\Server\Request;

require __DIR__ . '/host.php';

Modules::register_client( '/clients.js', $argv[1], array( 'https://example.test/clients.js' ) );

function error_digest( Throwable $error ): ?string {
	$value = Rt::caught( $error );
	return $value instanceof Obj ? $value->get( 'digest' ) : null;
}

foreach ( file( $argv[2], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
	$case     = json_decode( $line, true );
	$errors   = array();
	$html     = '';
	$response = new Response();
	$request  = new Request(
		new Element( static fn (): mixed => React::use( null, $response->root() ) ),
		array(
			'onError' => static function ( Throwable $error ) use ( &$errors ): ?string {
				$digest   = error_digest( $error );
				$errors[] = null === $digest ? message( $error ) : "SERVER $digest";
				return $digest;
			},
		)
	);
	// Rows do not arrive at once.
	foreach ( str_split( mb_convert_encoding( $case['rows'], 'ISO-8859-1', 'UTF-8' ), 700 ) as $part ) {
		$response->write( $part );
	}
	$response->close();
	$request->start();
	Loop::run( static fn () => $request->error() || $request->is_complete() );
	if ( $request->error() ) {
		$html = 'SHELL ' . ( error_digest( $request->error() ) ?? 'Error: ' . message( $request->error() ) );
	} else {
		$request->flow(
			static function ( string $part ) use ( &$html ): void {
				$html .= $part;
			}
		);
		Loop::run( $request->is_closed( ... ) );
	}
	print_case(
		array(
			'name' => $case['name'],
			'html' => implode( "\n", array( $html, ...$errors ) ),
		)
	);
}
