<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function max, strlen, substr;

/** The constructors of typed arrays, such as `Float64Array`. */
class TypedArrayType extends Builtin {
	public const LENGTH = 3;
	public const PARENT = 'TypedArray';
	public const NAMED  = true;

	private const FIXED = Obj::NOT_ENUMERABLE | Obj::NOT_WRITABLE | Obj::NOT_CONFIGURABLE;

	public static function setUp( Obj $proto, string $name ): void {
		$proto->define( 'BYTES_PER_ELEMENT', Binary::SIZES[ substr( $name, 0, -5 ) ], self::FIXED );
	}

	public static function setUpConstructor( Func $function, string $name ): void {
		$function->define( 'BYTES_PER_ELEMENT', Binary::SIZES[ substr( $name, 0, -5 ) ], self::FIXED );
	}

	public static function make( string $name, Obj $target, mixed $source = null, mixed $offset = null, mixed $length = null ): TypedArray {
		$type = substr( $name, 0, -5 );
		$unit = Binary::SIZES[ $type ];
		if ( ! $source instanceof Obj ) {
			$count = Rt::index( $source );
			$proto = Rt::targetPrototype( $target, $name );
			return new TypedArray( $type, Buffer::ofLength( $count * $unit ), 0, $count * $unit, $proto );
		}
		$proto = Rt::targetPrototype( $target, $name );
		if ( $source instanceof Buffer ) {
			return self::view( $type, $unit, $source, $offset, $length, $proto );
		}
		if ( $source instanceof TypedArray ) {
			if ( Binary::isBig( $source->validate()->type ) !== Binary::isBig( $type ) ) {
				Rt::fail( 'TypeError', 'Cannot mix BigInt and other types, use explicit conversions' );
			}
			return TypedArray::of( $type, TypedArrayProto::bytesAs( $source, $type ), $proto );
		}
		if ( Rt::getMethod( $source, Sym::wellKnown( 'iterator' )->key ) ) {
			$values = array_map( static fn ( mixed $value ): int|float|BigInt => Binary::number( $type, $value ), Rt::list( $source ) );
		} else {
			$count  = Rt::length( $source->get( 'length' ) );
			$values = array();
			Buffer::ofLength( $count * $unit );
			for ( $index = 0; $index < $count; $index++ ) {
				$values[] = Binary::number( $type, $source->get( $index ) );
			}
		}
		return TypedArray::of( $type, Binary::encodeAll( $type, $values ), $proto );
	}

	/** Creates one that shows a part of a buffer. */
	private static function view( string $type, int $unit, Buffer $buffer, mixed $offset, mixed $length, Obj $proto ): TypedArray {
		$start = Rt::index( $offset );
		if ( $start % $unit ) {
			Rt::fail( 'RangeError', "start offset of {$type}Array should be a multiple of $unit" );
		}
		$size = null === $length ? null : Rt::index( $length ) * $unit;
		if ( $buffer->is_detached ) {
			Rt::fail( 'TypeError', 'Cannot perform Construct on a detached ArrayBuffer' );
		}
		$available = strlen( $buffer->bytes );
		if ( null === $size && null === $buffer->max ) {
			if ( $available % $unit ) {
				Rt::fail( 'RangeError', "byte length of {$type}Array should be a multiple of $unit" );
			}
			$size = $available - $start;
		}
		if ( $start + max( 0, $size ) > $available ) {
			Rt::fail( 'RangeError', null === $length ? "Start offset $start is outside the bounds of the buffer" : 'Invalid typed array length: ' . Rt::display( $length ) );
		}
		return new TypedArray( $type, $buffer, $start, $size, $proto );
	}
}
