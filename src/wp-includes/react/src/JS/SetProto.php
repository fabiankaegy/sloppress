<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function count, is_nan;

/** `Set` */
final class SetProto extends Builtin {
	public const METHODS = array(
		'add'                 => 1,
		'clear'               => 0,
		'delete'              => 1,
		'difference'          => 1,
		'entries'             => 0,
		'forEach'             => 1,
		'has'                 => 1,
		'intersection'        => 1,
		'isDisjointFrom'      => 1,
		'isSubsetOf'          => 1,
		'isSupersetOf'        => 1,
		'symmetricDifference' => 1,
		'union'               => 1,
		'values'              => 0,
	);
	public const GETTERS = array( 'size' );
	public const SYMBOLS = array( 'iterator' => 'values' );
	public const TAG     = 'Set';
	public const SPECIES = true;

	public static function setUp( Obj $proto ): void {
		$proto->define( 'keys', $proto->get( 'values' ), Obj::NOT_ENUMERABLE );
	}

	public static function make( Obj $target, mixed $values = null ): SetObj {
		return self::fill( new SetObj( Rt::targetPrototype( $target, 'Set' ) ), $values );
	}

	/** Adds values with the `add()` method, which a subclass can replace. */
	public static function fill( Obj $set, mixed $values ): Obj {
		if ( null === $values || Nil::Null === $values ) {
			return $set;
		}
		$add = $set->get( 'add' );
		if ( ! Rt::callable( $add ) ) {
			Rt::fail( 'TypeError', "'add' returned for property 'add' of object is not a function" );
		}
		$items = Rt::iterate( $values );
		foreach ( $items as $value ) {
			try {
				Rt::call( $add, $set, $value );
			} catch ( \Throwable $error ) {
				Rt::abort( $items, $error );
			}
		}
		return $set;
	}

	public static function size( SetObj $self ): int {
		return count( $self->map->entries );
	}

	public static function add( SetObj $self, mixed $value = null ): SetObj {
		$self->put( $value );
		return $self;
	}

	public static function clear( SetObj $self ): void {
		$self->map->clear();
	}

	public static function delete( SetObj $self, mixed $value = null ): bool {
		return $self->map->remove( $value );
	}

	public static function entries( SetObj $self ): Gen {
		return Gen::native(
			'Set Iterator',
			static function () use ( $self ): \Generator {
				foreach ( $self->entries() as $value ) {
					yield new Arr( array( $value, $value ) );
				}
			}
		);
	}

	public static function forEach( SetObj $self, mixed $callback = null, mixed $this_arg = null ): void {
		$call = ArrayProto::callback( $callback );
		foreach ( $self->entries() as $value ) {
			$call( $this_arg, $value, $value, $self );
		}
	}

	public static function has( SetObj $self, mixed $value = null ): bool {
		return isset( $self->map->entries[ MapObj::hash( $value ) ] );
	}

	public static function values( SetObj $self ): Gen {
		return Gen::native( 'Set Iterator', $self->entries( ... ) );
	}

	/**
	 * Reads the other set, which can be anything with the same methods.
	 *
	 * @return array{0: int|float, 1: \Closure, 2: \Closure} The size, `has()`, and a function that returns an iterator for the values.
	 */
	private static function other( mixed $other ): array {
		if ( ! $other instanceof Obj ) {
			Rt::fail( 'TypeError', Rt::display( $other ) . ' is not an object' );
		}
		$size = Rt::num( $other->get( 'size' ) );
		if ( is_nan( (float) $size ) ) {
			Rt::fail( 'TypeError', "The 'size' property must be a number" );
		}
		$size = is_infinite( (float) $size ) ? $size : Rt::int( $size );
		if ( $size < 0 ) {
			Rt::fail( 'RangeError', "'" . Rt::str( $size ) . "' is an invalid size" );
		}
		$has  = $other->get( 'has' );
		$keys = Rt::callable( $has ) ? $other->get( 'keys' ) : null;
		if ( ! Rt::callable( $keys ) ) {
			Rt::fail( 'TypeError', "The 'has' and 'keys' properties must be functions" );
		}
		return array(
			$size,
			static fn ( mixed $value ): bool => Rt::truthy( Rt::call( $has, $other, $value ) ),
			static function () use ( $keys, $other ): \Generator {
				$iterator = Rt::call( $keys, $other );
				return $iterator instanceof Obj ? Rt::iterateObject( $iterator, $iterator->get( 'next' ) ) : Rt::fail( 'TypeError', Rt::display( $iterator ) . ' is not an object' );
			},
		);
	}

	public static function union( SetObj $self, mixed $other = null ): SetObj {
		[ , , $keys ] = self::other( $other );
		$values       = $keys();
		$result       = SetObj::of( $self->entries() );
		foreach ( $values as $value ) {
			$result->put( $value );
		}
		return $result;
	}

	public static function intersection( SetObj $self, mixed $other = null ): SetObj {
		[ $size, $has, $keys ] = self::other( $other );
		$result                = new SetObj();
		if ( self::size( $self ) <= $size ) {
			foreach ( $self->entries() as $value ) {
				if ( $has( $value ) ) {
					$result->put( $value );
				}
			}
			return $result;
		}
		foreach ( $keys() as $value ) {
			if ( self::has( $self, $value ) ) {
				$result->put( $value );
			}
		}
		return $result;
	}

	public static function difference( SetObj $self, mixed $other = null ): SetObj {
		[ $size, $has, $keys ] = self::other( $other );
		$result                = SetObj::of( $self->entries() );
		if ( self::size( $self ) <= $size ) {
			foreach ( $self->entries() as $value ) {
				if ( $has( $value ) ) {
					$result->map->remove( $value );
				}
			}
			return $result;
		}
		foreach ( $keys() as $value ) {
			$result->map->remove( $value );
		}
		return $result;
	}

	public static function symmetricDifference( SetObj $self, mixed $other = null ): SetObj {
		[ , , $keys ] = self::other( $other );
		$values       = $keys();
		$result       = SetObj::of( $self->entries() );
		foreach ( $values as $value ) {
			if ( self::has( $self, $value ) ) {
				$result->map->remove( $value );
			} else {
				$result->put( $value );
			}
		}
		return $result;
	}

	public static function isSubsetOf( SetObj $self, mixed $other = null ): bool {
		[ $size, $has ] = self::other( $other );
		if ( self::size( $self ) > $size ) {
			return false;
		}
		foreach ( $self->entries() as $value ) {
			if ( ! $has( $value ) ) {
				return false;
			}
		}
		return true;
	}

	public static function isSupersetOf( SetObj $self, mixed $other = null ): bool {
		[ $size, , $keys ] = self::other( $other );
		if ( self::size( $self ) < $size ) {
			return false;
		}
		foreach ( $keys() as $value ) {
			if ( ! self::has( $self, $value ) ) {
				return false;
			}
		}
		return true;
	}

	public static function isDisjointFrom( SetObj $self, mixed $other = null ): bool {
		[ $size, $has, $keys ] = self::other( $other );
		if ( self::size( $self ) <= $size ) {
			foreach ( $self->entries() as $value ) {
				if ( $has( $value ) ) {
					return false;
				}
			}
			return true;
		}
		foreach ( $keys() as $value ) {
			if ( self::has( $self, $value ) ) {
				return false;
			}
		}
		return true;
	}
}
