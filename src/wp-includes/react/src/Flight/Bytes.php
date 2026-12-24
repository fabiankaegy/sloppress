<?php

declare( strict_types = 1 );

namespace WordPress\React\Flight;

use WordPress\React\JS\{Binary, BlobProto, Buffer, DataViewObj, Obj, TypedArray};

use function strlen;

/** Buffers and typed arrays in the rows of server components, and in the arguments of server functions. */
final class Bytes {
	/** The letters that React has for the types. */
	private const TYPES = array(
		'A' => 'ArrayBuffer',
		'V' => 'DataView',
		'O' => 'Int8',
		'o' => 'Uint8',
		'U' => 'Uint8Clamped',
		'S' => 'Int16',
		's' => 'Uint16',
		'L' => 'Int32',
		'l' => 'Uint32',
		'G' => 'Float32',
		'g' => 'Float64',
		'M' => 'BigInt64',
		'm' => 'BigUint64',
	);

	public static function is_tag( string $tag ): bool {
		return isset( self::TYPES[ $tag ] );
	}

	/** @return array{0: string, 1: string}|null The letter and the bytes, or `null` for other objects. */
	public static function encode( Obj $value ): ?array {
		$type = match ( true ) {
			$value instanceof TypedArray => $value->type,
			$value instanceof Buffer, $value instanceof DataViewObj => $value->className(),
			default => null,
		};
		$tag  = null === $type ? false : array_search( $type, self::TYPES, true );
		return false === $tag ? null : array( $tag, BlobProto::bytesOf( $value ) );
	}

	public static function decode( string $tag, string $bytes ): Obj {
		$type = self::TYPES[ $tag ];
		if ( strlen( $bytes ) % ( Binary::SIZES[ $type ] ?? 1 ) ) {
			throw new \InvalidArgumentException( 'A typed array is not complete.' );
		}
		return match ( $type ) {
			'ArrayBuffer' => new Buffer( $bytes ),
			'DataView' => new DataViewObj( new Buffer( $bytes ), 0, strlen( $bytes ) ),
			default => TypedArray::of( $type, $bytes ),
		};
	}
}
