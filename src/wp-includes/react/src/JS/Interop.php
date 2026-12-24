<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function is_array, is_int, is_scalar;

/** Converts values between PHP and JavaScript. */
final class Interop {
	/** @var ?\WeakMap<\Closure, Func> Keeps the identity of functions. */
	private static ?\WeakMap $functions = null;

	/** PHP's `null` becomes `null`, lists become arrays and other arrays become objects. */
	public static function toJs( mixed $value ): mixed {
		if ( is_int( $value ) ) {
			return Rt::round( $value );
		}
		if ( is_scalar( $value ) || $value instanceof Obj ) {
			return $value;
		}
		if ( null === $value ) {
			return Nil::Null;
		}
		if ( is_array( $value ) ) {
			$converted = array_map( self::toJs( ... ), $value );
			return array_is_list( $value ) ? new Arr( $converted ) : new Obj( $converted );
		}
		return match ( true ) {
			$value instanceof \Closure => self::wrap( $value ),
			$value instanceof \stdClass => new Obj( array_map( self::toJs( ... ), (array) $value ) ),
			$value instanceof \DateTimeInterface => DateObj::fromPhp( $value ),
			$value instanceof \BackedEnum => $value->value,
			$value instanceof \JsonSerializable => self::toJs( $value->jsonSerialize() ),
			$value instanceof \Generator => Gen::from( ( static function () use ( $value ) {
				foreach ( $value as $item ) {
					yield self::toJs( $item );
				}
			} )() ),
			default => $value,
		};
	}

	private static function wrap( \Closure $function ): Func {
		self::$functions ??= new \WeakMap();
		// PHP collects entries whose value holds their own key.
		return self::$functions[ $function ] ??= new Func(
			static fn ( mixed $self, mixed ...$arguments ): mixed => self::toJs( $function( ...array_map( self::toPhp( ... ), $arguments ) ) ),
			new \ReflectionFunction( $function )->getShortName()
		);
	}

	/**
	 * Both `null` and `undefined` become `null`, and plain objects and arrays become arrays. Bytes become a string,
	 * and the response of `fetch()` becomes an array.
	 */
	public static function toPhp( mixed $value ): mixed {
		if ( null === $value || is_scalar( $value ) ) {
			return $value;
		}
		if ( Nil::Null === $value ) {
			return null;
		}
		if ( is_array( $value ) ) {
			return array_map( self::toPhp( ... ), $value );
		}
		if ( $value instanceof Obj ) {
			if ( $value instanceof Arr ) {
				return array_map( self::toPhp( ... ), $value->items() );
			}
			if ( $value instanceof DateObj ) {
				return $value->toPhp();
			}
			if ( $value instanceof TypedArray && 'Uint8' !== $value->type ) {
				return array_map( self::toPhp( ... ), $value->items() );
			}
			if ( $value instanceof TypedArray || $value instanceof Buffer ) {
				return BlobProto::bytesOf( $value );
			}
			if ( $value instanceof Web\Response ) {
				return $value->toPhp();
			}
			if ( $value instanceof Func ) {
				return static fn ( mixed ...$arguments ): mixed => self::toPhp( ( $value->call )( null, ...array_map( self::toJs( ... ), $arguments ) ) );
			}
			if ( Obj::class === $value::class ) {
				$array = array();
				foreach ( $value->keys() as $key ) {
					$array[ $key ] = self::toPhp( $value->get( $key ) );
				}
				return $array;
			}
		}
		return $value;
	}
}
