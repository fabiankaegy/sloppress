<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `Error`, and all other classes of errors. */
final class ErrorProto extends Builtin {
	public const METHODS        = array( 'toString' => 0 );
	public const STATIC_METHODS = array(
		'captureStackTrace' => 1,
		'isError'           => 1,
	);

	/** @var array<string, int> The number of arguments that come before the options. */
	public const TYPES = array(
		'Error'           => 1,
		'AggregateError'  => 2,
		'EvalError'       => 1,
		'RangeError'      => 1,
		'ReferenceError'  => 1,
		'SuppressedError' => 3,
		'SyntaxError'     => 1,
		'TypeError'       => 1,
		'URIError'        => 1,
	);

	public static function create( string $type, Obj $target, array $arguments ): Err {
		$error = new Err( array(), Rt::targetPrototype( $target, $type ) );
		$extra = array_splice( $arguments, 0, 'AggregateError' === $type ? 1 : ( 'SuppressedError' === $type ? 2 : 0 ) );

		[ $message, $options ] = $arguments + array( null, null );
		if ( null !== $message ) {
			$error->define( 'message', Rt::str( $message ), Obj::NOT_ENUMERABLE );
		}
		if ( $options instanceof Obj && 'SuppressedError' !== $type && $options->has( 'cause' ) ) {
			$error->define( 'cause', $options->get( 'cause' ), Obj::NOT_ENUMERABLE );
		}
		if ( 'AggregateError' === $type ) {
			$error->define( 'errors', new Arr( Rt::list( $extra[0] ?? null ) ), Obj::NOT_ENUMERABLE );
		} elseif ( 'SuppressedError' === $type ) {
			$error->define( 'error', $extra[0] ?? null, Obj::NOT_ENUMERABLE );
			$error->define( 'suppressed', $extra[1] ?? null, Obj::NOT_ENUMERABLE );
		}
		return $error;
	}

	public static function toString( mixed $self ): string {
		if ( ! $self instanceof Obj ) {
			Rt::fail( 'TypeError', 'Error.prototype.toString requires that this is an object' );
		}
		$name    = $self->get( 'name' );
		$name    = null === $name ? 'Error' : Rt::str( $name );
		$message = $self->get( 'message' );
		$message = null === $message ? '' : Rt::str( $message );
		return '' === $message ? $name : ( '' === $name ? $message : "$name: $message" );
	}

	/** Adds the `stack`, which is only the message here. */
	public static function captureStackTrace( mixed $self, mixed $object = null ): void {
		if ( ! $object instanceof Obj ) {
			Rt::fail( 'TypeError', 'Invalid object passed to captureStackTrace' );
		}
		if ( ! $object instanceof Err ) {
			$object->define( 'stack', self::toString( $object ), Obj::NOT_ENUMERABLE );
		}
	}

	public static function isError( mixed $self, mixed $value = null ): bool {
		return $value instanceof Err;
	}
}
