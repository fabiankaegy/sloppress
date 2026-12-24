<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function max, strlen, substr;

/** `ArrayBuffer` */
final class ArrayBufferProto extends Builtin {
	public const LENGTH         = 1;
	public const METHODS        = array(
		'resize'                => 1,
		'slice'                 => 2,
		'transfer'              => 0,
		'transferToFixedLength' => 0,
	);
	public const GETTERS        = array( 'byteLength', 'detached', 'maxByteLength', 'resizable' );
	public const STATIC_METHODS = array( 'isView' => 1 );
	public const TAG            = 'ArrayBuffer';
	public const SPECIES        = true;

	public static function make( Obj $target, mixed $length = null, mixed $options = null ): Buffer {
		$length = Rt::index( $length );
		$max    = $options instanceof Obj ? $options->get( 'maxByteLength' ) : null;
		$max    = null === $max ? null : Rt::index( $max );
		if ( null !== $max && $length > $max ) {
			Rt::fail( 'RangeError', 'Invalid array buffer max length' );
		}
		return Buffer::ofLength( $length, $max, Rt::targetPrototype( $target, 'ArrayBuffer' ) );
	}

	public static function isView( mixed $self, mixed $value = null ): bool {
		return $value instanceof TypedArray || $value instanceof DataViewObj;
	}

	private static function attached( Buffer $buffer ): Buffer {
		return $buffer->is_detached ? Rt::fail( 'TypeError', 'Cannot perform the operation on a detached ArrayBuffer' ) : $buffer;
	}

	public static function byteLength( Buffer $self ): int {
		return strlen( $self->bytes );
	}

	public static function detached( Buffer $self ): bool {
		return $self->is_detached;
	}

	public static function maxByteLength( Buffer $self ): int {
		return $self->is_detached ? 0 : $self->max ?? strlen( $self->bytes );
	}

	public static function resizable( Buffer $self ): bool {
		return null !== $self->max;
	}

	public static function resize( Buffer $self, mixed $length = null ): void {
		if ( null === $self->max ) {
			Rt::fail( 'TypeError', 'The ArrayBuffer cannot be resized' );
		}
		$length = Rt::index( $length );
		if ( $length > self::attached( $self )->max ) {
			Rt::fail( 'RangeError', "ArrayBuffer.prototype.resize: Invalid length parameter" );
		}
		$self->resize( $length );
	}

	public static function slice( Buffer $self, mixed $start = null, mixed $end = null ): Buffer {
		$length = strlen( self::attached( $self )->bytes );
		$from   = Rt::position( $start, $length );
		$count  = max( 0, Rt::position( $end, $length, $length ) - $from );
		$result = Rt::construct( Rt::species( $self, 'ArrayBuffer' ), array( $count ) );
		if ( ! $result instanceof Buffer || $result === $self || strlen( self::attached( $result )->bytes ) < $count ) {
			Rt::fail( 'TypeError', 'The species of the ArrayBuffer did not create one that fits' );
		}
		// The constructor can have changed it.
		$result->write( 0, substr( self::attached( $self )->bytes, $from, $count ) );
		return $result;
	}

	private static function move( Buffer $self, mixed $length, bool $can_resize ): Buffer {
		$length = null === $length ? strlen( $self->bytes ) : Rt::index( $length );
		$result = Buffer::ofLength( $length, $can_resize ? self::attached( $self )->max : null );
		$result->write( 0, substr( self::attached( $self )->detach(), 0, $length ) );
		return $result;
	}

	public static function transfer( Buffer $self, mixed $length = null ): Buffer {
		return self::move( $self, $length, true );
	}

	public static function transferToFixedLength( Buffer $self, mixed $length = null ): Buffer {
		return self::move( $self, $length, false );
	}
}
