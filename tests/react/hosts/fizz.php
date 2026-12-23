<?php
/** Renders the exports of a module with PHP. */

use WordPress\React\JS\Loop;
use WordPress\React\Server\Request;

require __DIR__ . '/host.php';

/** @return array{0: string, 1: list<array{0: string, 1: ?string}>} The HTML and the errors. */
function render( Closure $make, bool $all ): array {
	[ $node, $options, $abort, $digest ] = $make();

	$errors  = array();
	$html    = '';
	$request = new Request(
		$node,
		array(
			'onError' => static function ( Throwable $error, string $stack ) use ( &$errors, $digest ): ?string {
				$errors[] = array( message( $error ), '' === $stack ? null : $stack );
				return digest( $digest, $error );
			},
		) + $options
	);
	$request->start();
	if ( null !== $abort ) {
		Loop::timer( static fn () => $request->abort( new Exception( 'stop' ) ), 5 * $abort );
	}
	Loop::run( static fn () => $request->error() || ( $all ? $request->is_complete() : $request->has_shell() ) );
	if ( $request->error() ) {
		return array( 'SHELL ERROR ' . message( $request->error() ), $errors );
	}
	$request->flow(
		static function ( string $part ) use ( &$html ): void {
			$html .= $part;
		}
	);
	Loop::run( $request->is_closed( ... ) );
	return array( $html, $errors );
}

foreach ( cases( $argv[1] ) as $name => $make ) {
	[ $all, $errors ]           = render( $make, true );
	[ $stream, $stream_errors ] = render( $make, false );
	print_case(
		array(
			'name'   => $name,
			'all'    => $all,
			'stream' => $stream,
			'errors' => json_encode( array( $errors, $stream_errors ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
		)
	);
}
