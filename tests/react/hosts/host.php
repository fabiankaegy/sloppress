<?php
/**
 * What the scripts here have in common.
 */

use WordPress\React\JS\{Func, Interop, Obj, Rt};
use WordPress\React\Modules;

require dirname( __DIR__, 3 ) . '/src/wp-includes/react/autoload.php';

function message( Throwable $error ): string {
	$value = Rt::caught( $error );
	return Rt::str( $value instanceof Obj ? $value->get( 'message' ) : $value );
}

function print_case( array $values ): void {
	echo json_encode( $values, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE ), "\n";
}

/** @return iterable<string, Closure(): array{0: mixed, 1: array, 2: ?int, 3: ?Func}> What to render, the options, when to abort and the digest. */
function cases( string $file ): iterable {
	$module = Modules::load( $file );
	foreach ( $module->keys() as $name ) {
		$make = $module->get( $name );
		if ( $make instanceof Func ) {
			yield $name => static function () use ( $make ): array {
				$value = Rt::call( $make );
				if ( ! $value instanceof Obj || null === $value->get( 'node' ) ) {
					return array( $value, array(), null, null );
				}
				$options = $value->get( 'options' );
				return array( $value->get( 'node' ), $options ? Interop::toPhp( $options ) : array(), $value->get( 'abort' ), $options?->get( 'digest' ) );
			};
		}
	}
}

function digest( ?Func $digest, Throwable $error ): ?string {
	$result = $digest ? Rt::call( $digest, null, Rt::caught( $error ) ) : null;
	return is_string( $result ) ? $result : null;
}
