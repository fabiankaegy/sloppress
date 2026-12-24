<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `Blob` */
final class BlobProto extends Builtin {
	public const METHODS = array(
		'arrayBuffer' => 0,
		'bytes'       => 0,
		'slice'       => 0,
		'text'        => 0,
	);
	public const GETTERS = array( 'size', 'type' );
	public const TAG     = 'Blob';

	public static function make( Obj $target, mixed $parts = null, mixed $options = null ): File {
		return new File( null, self::typeFrom( $options ), null, self::join( $parts ), null, Rt::targetPrototype( $target, 'Blob' ) );
	}

	public static function typeFrom( mixed $options ): string {
		$type = $options instanceof Obj ? $options->get( 'type' ) : null;
		return self::cleanType( null === $type ? '' : Rt::str( $type ) );
	}

	private static function cleanType( string $type ): string {
		return preg_match( '/[^\x20-\x7E]/', $type ) ? '' : strtolower( $type );
	}

	/** Returns the bytes of all parts. */
	public static function join( mixed $parts ): string {
		$content = '';
		foreach ( null === $parts ? array() : Rt::list( $parts ) as $part ) {
			$content .= self::bytesOf( $part ) ?? TextEncoderProto::utf8( Rt::str( $part ) );
		}
		return $content;
	}

	/** Returns the bytes of an object that has some. */
	public static function bytesOf( mixed $value ): ?string {
		return match ( true ) {
			$value instanceof Buffer => $value->bytes,
			$value instanceof TypedArray => $value->bytes(),
			$value instanceof DataViewObj => substr( $value->buffer->bytes, $value->offset(), $value->size() ),
			$value instanceof File => $value->content(),
			default => null,
		};
	}

	public static function size( File $self ): int {
		return $self->size();
	}

	public static function type( File $self ): string {
		return $self->type;
	}

	public static function arrayBuffer( File $self ): Promise {
		return Promise::of( new Buffer( $self->content() ) );
	}

	public static function bytes( File $self ): Promise {
		return Promise::of( TypedArray::of( 'Uint8', $self->content() ) );
	}

	public static function text( File $self ): Promise {
		return Promise::of( TextDecoderProto::decodeUtf8( $self->content() ) );
	}

	public static function slice( File $self, mixed $start = null, mixed $end = null, mixed $type = null ): File {
		$size = $self->size();
		$from = Rt::position( $start, $size );
		$to   = Rt::position( $end, $size, $size );
		return new File( null, self::cleanType( null === $type ? '' : Rt::str( $type ) ), null, substr( $self->content(), $from, max( 0, $to - $from ) ) );
	}
}
