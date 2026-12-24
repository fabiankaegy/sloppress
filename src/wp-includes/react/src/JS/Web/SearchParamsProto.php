<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Arr, Nil, Obj, Rt, Str, Sym};

use function array_slice, count, str_starts_with, substr;

/** `URLSearchParams` */
final class SearchParamsProto extends Type {
	use Entries;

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

	public static function set( SearchParams $self, mixed ...$arguments ): void {
		self::need( $arguments, 2 );
		$self->replace( self::replaced( $self->pairs, self::wellFormed( $arguments[0] ), self::wellFormed( $arguments[1] ) ) );
	}

	public static function sort( SearchParams $self ): void {
		$pairs = $self->pairs;
		usort( $pairs, static fn ( array $a, array $b ): int => Str::compare( $a[0], $b[0] ) );
		$self->replace( $pairs );
	}

	/** @return list<array{0: string, 1: string}> */
	private static function current( SearchParams $self ): array {
		return $self->pairs;
	}

	public static function toString( SearchParams $self ): string {
		return $self->toText();
	}
}
