<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Arr, Gen, Nil, Obj, Rt, Str, Sym};

use function array_slice, count, str_starts_with, substr;

/** `URLSearchParams` */
final class SearchParamsProto extends Type {
	public const TAG     = 'URLSearchParams';
	public const METHODS = array(
		'append'   => 2,
		'delete'   => 1,
		'entries'  => 0,
		'forEach'  => 1,
		'get'      => 1,
		'getAll'   => 1,
		'has'      => 1,
		'keys'     => 0,
		'set'      => 2,
		'sort'     => 0,
		'toString' => 0,
		'values'   => 0,
	);
	public const GETTERS = array( 'size' );
	public const SYMBOLS = array( 'iterator' => 'entries' );

	public static function make( Obj $target, mixed $source = null ): SearchParams {
		$pairs = array();
		if ( ! $source instanceof Obj ) {
			$text  = null === $source ? '' : Rt::str( $source );
			$pairs = SearchParams::parse( str_starts_with( $text, '?' ) ? substr( $text, 1 ) : $text );
		} else {
			$pairs = self::pairs( $source );
		}
		return new SearchParams( $pairs, null, Rt::targetPrototype( $target, 'URLSearchParams' ) );
	}

	/**
	 * Reads a list of pairs, or the properties of an object.
	 *
	 * @return list<array{0: string, 1: string}>
	 */
	public static function pairs( Obj $source, ?\Closure $convert = null ): array {
		$convert ??= self::wellFormed( ... );
		$pairs     = array();
		if ( Rt::getMethod( $source, Sym::wellKnown( 'iterator' )->key ) ) {
			foreach ( Rt::iterate( $source ) as $pair ) {
				$pair = $pair instanceof Obj ? Rt::list( $pair ) : Rt::fail( 'TypeError', 'Every item has to be a list with a name and a value' );
				if ( 2 !== count( $pair ) ) {
					Rt::fail( 'TypeError', 'Every item has to be a list with a name and a value' );
				}
				$pairs[] = array_map( $convert, $pair );
			}
			return $pairs;
		}
		$named = array();
		foreach ( $source->ownKeys() as $key ) {
			$own = $source->getOwn( Rt::key( $key ) );
			if ( $own && ! ( $own[1] & Obj::NOT_ENUMERABLE ) ) {
				$name = $convert( $key );
				// Two names can become the same one.
				$named[ "=$name" ] = array( $name, $convert( $source->get( Rt::key( $key ) ) ) );
			}
		}
		return array_values( $named );
	}

	public static function size( SearchParams $self ): int {
		return count( $self->pairs );
	}

	public static function append( SearchParams $self, mixed ...$arguments ): void {
		self::need( $arguments, 2 );
		$self->replace( array( ...$self->pairs, array( self::wellFormed( $arguments[0] ), self::wellFormed( $arguments[1] ) ) ) );
	}

	/** Returns a function that says whether a parameter has the name, and the value if there is one. */
	private static function matcher( array $arguments ): \Closure {
		self::need( $arguments, 1 );
		$name  = self::wellFormed( $arguments[0] );
		$value = isset( $arguments[1] ) ? self::wellFormed( $arguments[1] ) : null;
		return static fn ( array $pair ): bool => $pair[0] === $name && ( null === $value || $pair[1] === $value );
	}

	public static function delete( SearchParams $self, mixed ...$arguments ): void {
		$matches = self::matcher( $arguments );
		$self->replace( array_filter( $self->pairs, static fn ( array $pair ): bool => ! $matches( $pair ) ) );
	}

	public static function has( SearchParams $self, mixed ...$arguments ): bool {
		return array_any( $self->pairs, self::matcher( $arguments ) );
	}

	public static function get( SearchParams $self, mixed ...$arguments ): string|Nil {
		return array_find( $self->pairs, self::matcher( array_slice( $arguments, 0, 1 ) ) )[1] ?? Nil::Null;
	}

	public static function getAll( SearchParams $self, mixed ...$arguments ): Arr {
		return new Arr( array_column( array_filter( $self->pairs, self::matcher( array_slice( $arguments, 0, 1 ) ) ), 1 ) );
	}

	/** Changes the first parameter with the name, and removes the others. */
	public static function set( SearchParams $self, mixed ...$arguments ): void {
		self::need( $arguments, 2 );
		$pair    = array( self::wellFormed( $arguments[0] ), self::wellFormed( $arguments[1] ) );
		$matches = self::matcher( array( $pair[0] ) );
		$index   = array_find_key( $self->pairs, $matches ) ?? count( $self->pairs );
		$pairs   = array_filter( $self->pairs, static fn ( array $pair ): bool => ! $matches( $pair ) );

		$pairs[ $index ] = $pair;
		ksort( $pairs );
		$self->replace( $pairs );
	}

	public static function sort( SearchParams $self ): void {
		$pairs = $self->pairs;
		usort( $pairs, static fn ( array $a, array $b ): int => Str::compare( $a[0], $b[0] ) );
		$self->replace( $pairs );
	}

	public static function forEach( SearchParams $self, mixed ...$arguments ): void {
		self::need( $arguments, 1 );
		if ( ! Rt::callable( $arguments[0] ) ) {
			Rt::fail( 'TypeError', 'The callback has to be a function' );
		}
		// The list can change meanwhile.
		for ( $index = 0; isset( $self->pairs[ $index ] ); $index++ ) {
			Rt::call( $arguments[0], $arguments[1] ?? null, $self->pairs[ $index ][1], $self->pairs[ $index ][0], $self );
		}
	}

	/** @param \Closure(array{0: string, 1: string}): mixed $pick */
	private static function iterator( SearchParams $self, \Closure $pick ): Gen {
		return Gen::native(
			'URLSearchParams Iterator',
			static function () use ( $self, $pick ): \Generator {
				for ( $index = 0; isset( $self->pairs[ $index ] ); $index++ ) {
					yield $pick( $self->pairs[ $index ] );
				}
			}
		);
	}

	public static function entries( SearchParams $self ): Gen {
		return self::iterator( $self, static fn ( array $pair ): Arr => new Arr( $pair ) );
	}

	public static function keys( SearchParams $self ): Gen {
		return self::iterator( $self, static fn ( array $pair ): string => $pair[0] );
	}

	public static function values( SearchParams $self ): Gen {
		return self::iterator( $self, static fn ( array $pair ): string => $pair[1] );
	}

	public static function toString( SearchParams $self ): string {
		return $self->toText();
	}
}
