<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function is_scalar, is_string;

/** Carries a value that JavaScript code throws, which can be anything. */
class JsThrow extends \Exception {
	public function __construct( public readonly mixed $value ) {
		parent::__construct( self::describe( $value ), 0, $value instanceof Err ? $value->native : null );
	}

	private static function describe( mixed $value ): string {
		if ( $value instanceof Obj ) {
			$message = $value->get( 'message' );
			$name    = $value->get( 'name' );
			if ( is_string( $message ) ) {
				return ( is_string( $name ) ? $name : 'Error' ) . ': ' . $message;
			}
		}
		return is_scalar( $value ) ? 'Uncaught ' . Rt::str( $value ) : 'Uncaught ' . Rt::typeof( $value );
	}
}
