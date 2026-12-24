<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Arr, Nil, Obj, Rt};

/** `Headers` */
final class HeadersProto extends Type {
	use Entries;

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

	/** @return list<array{0: string, 1: string}> */
	private static function current( Headers $self ): array {
		return $self->sorted();
	}
}
