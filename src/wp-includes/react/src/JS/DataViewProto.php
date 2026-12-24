<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function strlen, substr;

/** `DataView` */
final class DataViewProto extends Builtin {
	public const LENGTH  = 1;
	public const METHODS = array(
		'getBigInt64'  => 1,
		'getBigUint64' => 1,
		'getFloat16'   => 1,
		'getFloat32'   => 1,
		'getFloat64'   => 1,
		'getInt16'     => 1,
		'getInt32'     => 1,
		'getInt8'      => 1,
		'getUint16'    => 1,
		'getUint32'    => 1,
		'getUint8'     => 1,
		'setBigInt64'  => 2,
		'setBigUint64' => 2,
		'setFloat16'   => 2,
		'setFloat32'   => 2,
		'setFloat64'   => 2,
		'setInt16'     => 2,
		'setInt32'     => 2,
		'setInt8'      => 2,
		'setUint16'    => 2,
		'setUint32'    => 2,
		'setUint8'     => 2,
	);
	public const GETTERS = array( 'buffer', 'byteLength', 'byteOffset' );
	public const TAG     = 'DataView';

	public static function make( Obj $target, mixed $buffer = null, mixed $offset = null, mixed $length = null ): DataViewObj {
		if ( ! $buffer instanceof Buffer ) {
			Rt::fail( 'TypeError', 'First argument to DataView constructor must be an ArrayBuffer' );
		}
		$start = Rt::index( $offset );
		$check = static function ( ?int $length ) use ( $buffer, $start ): ?int {
			if ( $buffer->is_detached ) {
				Rt::fail( 'TypeError', 'Cannot perform DataView constructor on a detached ArrayBuffer' );
			}
			$size = strlen( $buffer->bytes );
			if ( $start > $size ) {
				Rt::fail( 'RangeError', "Start offset $start is outside the bounds of the buffer" );
			}
			if ( null !== $length && $start + $length > $size ) {
				Rt::fail( 'RangeError', "Invalid DataView length $length" );
			}
			return $length ?? ( null === $buffer->max ? $size - $start : null );
		};
		$check( null );
		$length = null === $length ? null : Rt::index( $length );
		$check( $length );
		$proto = Rt::targetPrototype( $target, 'DataView' );
		// Reading the prototype can have changed the buffer.
		return new DataViewObj( $buffer, $start, $check( $length ), $proto );
	}

	public static function buffer( DataViewObj $self ): Buffer {
		return $self->buffer;
	}

	// These are 0 when the buffer became too small. Methods fail then.

	public static function byteLength( DataViewObj $self ): int {
		return $self->size();
	}

	public static function byteOffset( DataViewObj $self ): int {
		return $self->offset();
	}

	/** All methods, such as `getInt16()` and `setInt16()`. */
	public static function __callStatic( string $name, array $arguments ): mixed {
		$self = $arguments[0] ?? null;
		if ( ! $self instanceof DataViewObj ) {
			Rt::fail( 'TypeError', "Method DataView.prototype.$name called on incompatible receiver " . Rt::describe( $self ) );
		}
		$type      = substr( $name, 3 );
		$size      = Binary::SIZES[ $type ];
		$is_set    = 's' === $name[0];
		$index     = Rt::index( $arguments[1] ?? null );
		$value     = $is_set ? Binary::number( $type, $arguments[2] ?? null ) : null;
		$is_little = Rt::truthy( $arguments[ $is_set ? 3 : 2 ] ?? null );
		if ( $index + $size > $self->validate()->size() ) {
			Rt::fail( 'RangeError', 'Offset is outside the bounds of the DataView' );
		}
		$offset = $self->offset() + $index;
		if ( $is_set ) {
			$bytes = Binary::encode( $type, $value );
			$self->buffer->write( $offset, $is_little ? $bytes : strrev( $bytes ) );
			return null;
		}
		$bytes = substr( $self->buffer->bytes, $offset, $size );
		return Binary::decode( $type, $is_little ? $bytes : strrev( $bytes ) );
	}
}
