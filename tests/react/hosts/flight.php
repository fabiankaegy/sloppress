<?php
/** Renders the exports of a module to rows with PHP. */

use WordPress\React\Flight\Request;
use WordPress\React\JS\Loop;
use WordPress\React\Modules;

require __DIR__ . '/host.php';

Modules::register_client( '/clients.js', $argv[2], array( 'https://example.test/clients.js' ) );

foreach ( cases( $argv[1] ) as $name => $make ) {
	[ $node, $options, $abort, $digest ] = $make();

	$errors  = array();
	$rows    = '';
	$request = new Request(
		$node,
		array(
			'onError' => static function ( Throwable $error ) use ( &$errors, $digest ): ?string {
				$errors[] = explode( "\n  ", message( $error ) )[0];
				return digest( $digest, $error );
			},
		) + $options
	);
	$request->start();
	if ( null !== $abort ) {
		Loop::timer( static fn () => $request->abort( new Exception( 'stop' ) ), 5 * $abort );
	}
	$write = static function ( string $part ) use ( &$rows ): void {
		$rows .= $part;
	};
	Loop::enqueue( static fn () => $request->flow( $write ) );
	if ( ! Loop::run( $request->is_closed( ... ) ) ) {
		$rows .= 'NOT CLOSED';
	}
	sort( $errors );
	print_case(
		array(
			'name'   => $name,
			'rows'   => mb_convert_encoding( $rows, 'UTF-8', 'ISO-8859-1' ), // One character for each byte.
			'errors' => implode( "\n", $errors ),
		)
	);
}
