<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function max, preg_match, str_replace, substr;

/** `Blob` */
final class BlobProto extends Web\Type {
	public const METHODS = array(
		'arrayBuffer' => 0,
		'bytes'       => 0,
		'slice'       => 0,
		'stream'      => 0,
		'text'        => 0,
		'textStream'  => 0,
	);
	public const GETTERS = array( 'size', 'type' );
	public const TAG     = 'Blob';

	public static function make( Obj $target, mixed $parts = null, mixed $options = null ): File {
		$content = self::join( $parts, $options );
		return new File( null, self::typeFrom( $options ), null, $content, null, Rt::targetPrototype( $target, 'Blob' ) );
	}

	public static function typeFrom( mixed $options ): string {
		$type = self::options( $options )->get( 'type' );
		return self::cleanType( null === $type ? '' : Rt::str( $type ) );
	}

	private static function cleanType( string $type ): string {
		return preg_match( '/[^\x20-\x7E]/', $type ) ? '' : strtolower( $type );
	}

	/** Returns the bytes of all parts. */
	public static function join( mixed $parts, mixed $options ): string {
		if ( null !== $parts && ( ! $parts instanceof Obj || ! Rt::getMethod( $parts, Sym::wellKnown( 'iterator' )->key ) ) ) {
			Rt::fail( 'TypeError', 'The parts have to be a list' );
		}
		$pieces = array();
		foreach ( null === $parts ? array() : Rt::iterate( $parts ) as $part ) {
			$bytes    = self::bytesOf( $part );
			$pieces[] = array( $bytes ?? self::wellFormed( $part ), null === $bytes );
		}
		$is_native = 'native' === self::choice( self::options( $options ), 'endings', array( 'transparent', 'native' ), 'transparent' );
		$content   = '';
		foreach ( $pieces as [ $bytes, $is_text ] ) {
			$content .= $is_native && $is_text ? str_replace( array( "\r\n", "\r" ), "\n", $bytes ) : $bytes;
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

	public static function stream( File $self ): Obj {
		return Web\Streams::ofBytes( $self->content() );
	}

	public static function textStream( File $self ): Obj {
		return Rt::invoke( self::stream( $self ), 'pipeThrough', Rt::construct( Web\Streams::get( 'TextDecoderStream' ) ) );
	}

	public static function text( File $self ): Promise {
		return Promise::of( TextDecoderProto::decodeUtf8( $self->content() ) );
	}

	public static function slice( File $self, mixed $start = null, mixed $end = null, mixed $type = null ): File {
		$size = $self->size();
		// Unlike in arrays, 1.5 becomes 2.
		$round = static fn ( mixed $value ): mixed => null === $value ? null : round( Rt::num( $value ), 0, PHP_ROUND_HALF_EVEN );
		$from  = Rt::position( $round( $start ), $size );
		$to    = Rt::position( $round( $end ), $size, $size );
		return new File( null, self::cleanType( null === $type ? '' : Rt::str( $type ) ), null, substr( $self->content(), $from, max( 0, $to - $from ) ) );
	}
}
