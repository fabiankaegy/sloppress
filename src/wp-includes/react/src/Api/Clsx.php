<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use WordPress\React\JS\{Arr, Func, Obj, Realm, Rt};

use function is_float, is_int, is_string;

/** The package `clsx`, which almost every component of WordPress calls. In PHP it takes a quarter of the time. */
final class Clsx {
	public const METHODS = array( 'clsx' => 0 );

	public static function clsx( mixed $self, mixed ...$values ): string {
		$classes = '';
		foreach ( $values as $value ) {
			$added = is_string( $value ) ? $value : self::read( $value );
			if ( '' !== $added ) {
				$classes .= '' === $classes ? $added : " $added";
			}
		}
		return $classes;
	}

	private static function read( mixed $value ): string {
		if ( is_string( $value ) ) {
			return $value;
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return Rt::truthy( $value ) ? Rt::str( $value ) : '';
		}
		if ( $value instanceof Arr ) {
			return self::clsx( null, ...$value->items() );
		}
		if ( ! $value instanceof Obj || $value instanceof Func ) {
			return '';
		}
		$classes  = '';
		$is_plain = Obj::class === $value::class && $value->proto === Realm::$object;
		foreach ( $is_plain ? $value->keys() : Rt::forIn( $value ) as $name ) {
			if ( Rt::truthy( $value->get( $name ) ) ) {
				$classes .= '' === $classes ? $name : " $name";
			}
		}
		return $classes;
	}
}
