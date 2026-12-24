<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function array_slice, count, in_array, is_array, is_int, is_nan, max, min;

/** What all typed arrays inherit from. Code cannot create it or use its name. */
final class TypedArrayProto extends Builtin {
	public const METHODS        = array(
		'at'             => 1,
		'copyWithin'     => 2,
		'entries'        => 0,
		'every'          => 1,
		'fill'           => 1,
		'filter'         => 1,
		'find'           => 1,
		'findIndex'      => 1,
		'findLast'       => 1,
		'findLastIndex'  => 1,
		'forEach'        => 1,
		'includes'       => 1,
		'indexOf'        => 1,
		'join'           => 1,
		'keys'           => 0,
		'lastIndexOf'    => 1,
		'map'            => 1,
		'reduce'         => 1,
		'reduceRight'    => 1,
		'reverse'        => 0,
		'set'            => 1,
		'slice'          => 2,
		'some'           => 1,
		'sort'           => 1,
		'subarray'       => 2,
		'toLocaleString' => 0,
		'toReversed'     => 0,
		'toSorted'       => 1,
		'values'         => 0,
		'with'           => 2,
	);
	public const GETTERS        = array( 'buffer', 'byteLength', 'byteOffset', 'length' );
	public const STATIC_METHODS = array(
		'from' => 1,
		'of'   => 0,
	);
	public const SYMBOLS        = array( 'iterator' => 'values' );
	public const SPECIES        = true;

	public static function make(): never {
		Rt::fail( 'TypeError', 'Abstract class TypedArray not directly constructable' );
	}

	public static function setUp( Obj $proto ): void {
		$proto->define( 'toString', Realm::array()->get( 'toString' ), Obj::NOT_ENUMERABLE );
		$tag = new Func( static fn ( mixed $self ): ?string => $self instanceof TypedArray ? $self->className() : null, 'get [Symbol.toStringTag]', is_arrow: true );
		$proto->define( Sym::wellKnown( 'toStringTag' )->key, new Accessor( $tag ), Obj::NOT_ENUMERABLE );
	}

	/** The methods that are the same as those of arrays. */
	public static function __callStatic( string $name, array $arguments ): mixed {
		return ArrayProto::$name( self::self( array_shift( $arguments ) ), ...$arguments );
	}

	private static function self( mixed $self ): TypedArray {
		return $self instanceof TypedArray ? $self->validate() : Rt::fail( 'TypeError', 'this is not a typed array.' );
	}

	// Creates others.

	/** Creates one with a constructor from code, which has to be large enough. */
	private static function create( mixed $constructor, mixed ...$arguments ): TypedArray {
		$array = self::self( Rt::construct( $constructor, $arguments ) );
		if ( 1 === count( $arguments ) && is_int( $arguments[0] ) && $array->length() < $arguments[0] ) {
			Rt::fail( 'TypeError', 'Derived TypedArray constructor created an array which was too small' );
		}
		return $array;
	}

	/** Creates one for the result of a method, which can be of another class. */
	private static function another( TypedArray $self, mixed ...$arguments ): TypedArray {
		$result = self::create( Rt::species( $self, $self->className() ), ...$arguments );
		if ( Binary::isBig( $self->type ) !== Binary::isBig( $result->type ) ) {
			Rt::fail( 'TypeError', 'Content type of source and derived typed arrays differ' );
		}
		return $result;
	}

	public static function from( mixed $self, mixed $source = null, mixed $callback = null, mixed $this_arg = null ): TypedArray {
		if ( ! Rt::isConstructor( $self ) ) {
			Rt::fail( 'TypeError', Rt::describe( $self ) . ' is not a constructor' );
		}
		$call = null === $callback ? null : ArrayProto::callback( $callback );
		if ( null === $source || Nil::Null === $source || Rt::getMethod( $source, Sym::wellKnown( 'iterator' )->key ) ) {
			$source = Rt::list( $source );
			$length = count( $source );
		} else {
			$source = Rt::object( $source );
			$length = Rt::length( $source->get( 'length' ) );
		}
		$array = self::create( $self, $length );
		for ( $index = 0; $index < $length; $index++ ) {
			$value = is_array( $source ) ? $source[ $index ] : $source->get( $index );
			$array->set( $index, $call ? $call( $this_arg, $value, $index ) : $value );
		}
		return $array;
	}

	public static function of( mixed $self, mixed ...$values ): TypedArray {
		$array = Rt::isConstructor( $self ) ? self::create( $self, count( $values ) ) : Rt::fail( 'TypeError', Rt::describe( $self ) . ' is not a constructor' );
		foreach ( $values as $index => $value ) {
			$array->set( $index, $value );
		}
		return $array;
	}

	// Getters. They also work when the buffer became too small.

	public static function buffer( TypedArray $self ): Buffer {
		return $self->buffer;
	}

	public static function byteLength( TypedArray $self ): int {
		return $self->size();
	}

	public static function byteOffset( TypedArray $self ): int {
		return $self->offset();
	}

	public static function length( TypedArray $self ): int {
		return $self->length();
	}

	// Methods that are different, or that work on the bytes. Arguments are converted first, which can change the buffer.

	public static function copyWithin( mixed $self, mixed $target = null, mixed $start = null, mixed $end = null ): TypedArray {
		$self   = self::self( $self );
		$length = $self->length();
		$to     = Rt::position( $target, $length );
		$from   = Rt::position( $start, $length );
		$count  = min( Rt::position( $end, $length, $length ) - $from, $length - $to );
		if ( $count > 0 ) {
			$count = max( 0, min( $count, $self->validate()->length() - $from ) );
			$self->write( $to, $self->bytes( $from, $count ) );
		}
		return $self;
	}

	public static function fill( mixed $self, mixed $value = null, mixed $start = null, mixed $end = null ): TypedArray {
		$self   = self::self( $self );
		$length = $self->length();
		$bytes  = Binary::encode( $self->type, Binary::number( $self->type, $value ) );
		$start  = Rt::position( $start, $length );
		$count  = Rt::position( $end, $length, $length ) - $start;
		$count  = min( $count, $self->validate()->length() - $start );
		if ( $count > 0 ) {
			$self->write( $start, str_repeat( $bytes, $count ) );
		}
		return $self;
	}

	public static function filter( mixed $self, mixed $callback = null, mixed $this_arg = null ): TypedArray {
		$self = self::self( $self );
		$call = ArrayProto::callback( $callback );
		$kept = array();
		for ( $index = 0, $length = $self->length(); $index < $length; $index++ ) {
			$value = $self->get( $index );
			if ( Rt::truthy( $call( $this_arg, $value, $index, $self ) ) ) {
				$kept[] = $value;
			}
		}
		$result = self::another( $self, count( $kept ) );
		foreach ( $kept as $index => $value ) {
			$result->set( $index, $value );
		}
		return $result;
	}

	public static function map( mixed $self, mixed $callback = null, mixed $this_arg = null ): TypedArray {
		$self   = self::self( $self );
		$call   = ArrayProto::callback( $callback );
		$length = $self->length();
		$result = self::another( $self, $length );
		for ( $index = 0; $index < $length; $index++ ) {
			$result->set( $index, $call( $this_arg, $self->get( $index ), $index, $self ) );
		}
		return $result;
	}

	public static function set( TypedArray $self, mixed $source = null, mixed $offset = null ): void {
		$offset = Rt::int( $offset );
		if ( $offset < 0 ) {
			Rt::fail( 'RangeError', 'offset is out of bounds' );
		}
		$room   = $self->validate()->length() - $offset;
		$source = $source instanceof TypedArray ? $source->validate() : Rt::object( $source );
		$length = $source instanceof TypedArray ? $source->length() : Rt::length( $source->get( 'length' ) );
		if ( $source instanceof TypedArray && Binary::isBig( $source->type ) !== Binary::isBig( $self->type ) ) {
			Rt::fail( 'TypeError', 'Cannot mix BigInt and other types, use explicit conversions' );
		}
		if ( $length > $room ) {
			Rt::fail( 'RangeError', 'offset is out of bounds' );
		}
		if ( $source instanceof TypedArray ) {
			$self->write( $offset, self::bytesAs( $source, $self->type ) );
			return;
		}
		for ( $index = 0; $index < $length; $index++ ) {
			$self->set( $offset + $index, $source->get( $index ) );
		}
	}

	/** Returns the bytes for the items of a typed array in one of another type. */
	public static function bytesAs( TypedArray $source, string $type ): string {
		return $type === $source->type ? $source->bytes() : Binary::encodeAll( $type, $source->items() );
	}

	public static function slice( mixed $self, mixed $start = null, mixed $end = null ): TypedArray {
		$self   = self::self( $self );
		$length = $self->length();
		$from   = Rt::position( $start, $length );
		$count  = max( 0, Rt::position( $end, $length, $length ) - $from );
		$result = self::another( $self, $count );
		$count  = $count ? min( $count, $self->validate()->length() - $from ) : 0;
		if ( $count <= 0 ) {
			return $result;
		}
		if ( $result->type === $self->type && $result->buffer !== $self->buffer ) {
			$result->write( 0, $self->bytes( $from, $count ) );
			return $result;
		}
		for ( $index = 0; $index < $count; $index++ ) {
			$result->set( $index, $self->get( $from + $index ) );
		}
		return $result;
	}

	public static function subarray( TypedArray $self, mixed $start = null, mixed $end = null ): TypedArray {
		$length    = $self->length();
		$from      = Rt::position( $start, $length );
		$arguments = array( $self->buffer, $self->start + $from * $self->unit );
		if ( ! $self->isTracking() || null !== $end ) {
			$arguments[] = max( 0, Rt::position( $end, $length, $length ) - $from );
		}
		return self::another( $self, ...$arguments );
	}

	/** @return list<int|float|BigInt> */
	private static function sorted( TypedArray $self, mixed $compare ): array {
		$items = $self->items();
		if ( null !== $compare ) {
			return ArrayProto::sorted( $items, ArrayProto::callback( $compare ) );
		}
		// PHP cannot sort NaN, -0 and objects.
		if ( ! Binary::isBig( $self->type ) && ! in_array( 0.0, $items, true ) && ! is_nan( (float) array_sum( $items ) ) ) {
			sort( $items );
			return $items;
		}
		usort(
			$items,
			static fn ( int|float|BigInt $a, int|float|BigInt $b ): int => match ( true ) {
				$a instanceof BigInt => BigInt::compare( $a, $b ),
				is_nan( (float) $a ), is_nan( (float) $b ) => is_nan( (float) $a ) <=> is_nan( (float) $b ),
				0.0 === (float) $a && 0.0 === (float) $b => fdiv( 1, $a ) <=> fdiv( 1, $b ),
				default => $a <=> $b,
			}
		);
		return $items;
	}

	/** Fails before it looks at the array, if the function to compare is none. */
	private static function comparable( mixed $compare ): void {
		if ( null !== $compare ) {
			ArrayProto::callback( $compare );
		}
	}

	public static function sort( mixed $self, mixed $compare = null ): TypedArray {
		self::comparable( $compare );
		$self  = self::self( $self );
		$items = self::sorted( $self, $compare );
		$self->write( 0, Binary::encodeAll( $self->type, $items ) );
		return $self;
	}

	public static function toReversed( mixed $self ): TypedArray {
		$self = self::self( $self );
		return TypedArray::of( $self->type, Binary::encodeAll( $self->type, array_reverse( $self->items() ) ) );
	}

	public static function toSorted( mixed $self, mixed $compare = null ): TypedArray {
		self::comparable( $compare );
		$self = self::self( $self );
		return TypedArray::of( $self->type, Binary::encodeAll( $self->type, self::sorted( $self, $compare ) ) );
	}

	public static function with( mixed $self, mixed $index = null, mixed $value = null ): TypedArray {
		$self   = self::self( $self );
		$length = $self->length();
		$index  = Rt::int( $index );
		$index  = $index < 0 ? $length + $index : $index;
		$value  = Binary::number( $self->type, $value );
		if ( $index < 0 || $index >= $self->length() ) {
			Rt::fail( 'RangeError', 'Invalid typed array index' );
		}
		$items = array_slice( $self->items(), 0, $length );
		while ( count( $items ) < $length ) {
			$items[] = Binary::number( $self->type, null );
		}
		$items[ $index ] = $value;
		return TypedArray::of( $self->type, Binary::encodeAll( $self->type, array_slice( $items, 0, $length ) ) );
	}
}
