<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Arr, Gen, Nil, Obj, Rt};

/** `Headers` */
final class HeadersProto extends Type {
	public const TAG     = 'Headers';
	public const METHODS = array(
		'append'       => 2,
		'delete'       => 1,
		'entries'      => 0,
		'forEach'      => 1,
		'get'          => 1,
		'getSetCookie' => 0,
		'has'          => 1,
		'keys'         => 0,
		'set'          => 2,
		'values'       => 0,
	);
	public const SYMBOLS = array( 'iterator' => 'entries' );

	public static function make( Obj $target, mixed $source = null ): Headers {
		$headers = new Headers( array(), Rt::targetPrototype( $target, 'Headers' ) );
		if ( null !== $source ) {
			$headers->fill( $source );
		}
		return $headers;
	}

	private static function guard( Headers $self ): void {
		if ( $self->is_fixed ) {
			Rt::fail( 'TypeError', 'These headers cannot change' );
		}
	}

	public static function append( Headers $self, mixed ...$arguments ): void {
		self::need( $arguments, 2 );
		$name  = Headers::name( $arguments[0] );
		$value = Headers::value( $arguments[1] );
		self::guard( $self );
		$self->append( $name, $value );
	}

	public static function delete( Headers $self, mixed ...$arguments ): void {
		self::need( $arguments, 1 );
		$name = Headers::name( $arguments[0] );
		self::guard( $self );
		$self->remove( $name );
	}

	public static function get( Headers $self, mixed ...$arguments ): string|Nil {
		self::need( $arguments, 1 );
		return $self->find( Headers::name( $arguments[0] ) ) ?? Nil::Null;
	}

	/** Cookies can contain commas, so they stay separate. */
	public static function getSetCookie( Headers $self ): Arr {
		return new Arr( array_column( array_filter( $self->entries, static fn ( array $entry ): bool => 'set-cookie' === $entry[0] ), 1 ) );
	}

	public static function has( Headers $self, mixed ...$arguments ): bool {
		self::need( $arguments, 1 );
		return null !== $self->find( Headers::name( $arguments[0] ) );
	}

	public static function set( Headers $self, mixed ...$arguments ): void {
		self::need( $arguments, 2 );
		$name  = Headers::name( $arguments[0] );
		$value = Headers::value( $arguments[1] );
		self::guard( $self );
		$self->put( $name, $value );
	}

	public static function forEach( Headers $self, mixed ...$arguments ): void {
		self::need( $arguments, 1 );
		if ( ! Rt::callable( $arguments[0] ) ) {
			Rt::fail( 'TypeError', 'The callback has to be a function' );
		}
		// They can change meanwhile.
		for ( $index = 0; $entry = $self->sorted()[ $index ] ?? null; $index++ ) {
			Rt::call( $arguments[0], $arguments[1] ?? null, $entry[1], $entry[0], $self );
		}
	}

	/** @param \Closure(array{0: string, 1: string}): mixed $pick */
	private static function iterator( Headers $self, \Closure $pick ): Gen {
		return Gen::native(
			'Headers Iterator',
			static function () use ( $self, $pick ): \Generator {
				for ( $index = 0; $entry = $self->sorted()[ $index ] ?? null; $index++ ) {
					yield $pick( $entry );
				}
			}
		);
	}

	public static function entries( Headers $self ): Gen {
		return self::iterator( $self, static fn ( array $entry ): Arr => new Arr( $entry ) );
	}

	public static function keys( Headers $self ): Gen {
		return self::iterator( $self, static fn ( array $entry ): string => $entry[0] );
	}

	public static function values( Headers $self ): Gen {
		return self::iterator( $self, static fn ( array $entry ): string => $entry[1] );
	}
}
