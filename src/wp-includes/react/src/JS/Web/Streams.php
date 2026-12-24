<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Func, Obj, Promise, Rt, TypedArray};
use WordPress\React\Modules;

use function substr;

/** The streams of the web platform. The classes are JavaScript, which starts when code needs a stream. */
final class Streams {
	public const NAMES = array(
		'ByteLengthQueuingStrategy',
		'CompressionStream',
		'CountQueuingStrategy',
		'DecompressionStream',
		'ReadableByteStreamController',
		'ReadableStream',
		'ReadableStreamBYOBReader',
		'ReadableStreamBYOBRequest',
		'ReadableStreamDefaultController',
		'ReadableStreamDefaultReader',
		'TextDecoderStream',
		'TextEncoderStream',
		'TransformStream',
		'TransformStreamDefaultController',
		'WritableStream',
		'WritableStreamDefaultController',
		'WritableStreamDefaultWriter',
	);

	private const CHUNK = 65536;

	/** Returns one of the classes, or one of the functions for this class. */
	public static function get( string $name ): Func {
		return Modules::load( __DIR__ . '/stream-classes.php' )->get( $name );
	}

	// These do not load the classes, because without them nothing can be a stream.

	public static function isReadable( mixed $value ): bool {
		return $value instanceof Obj && isset( $value->props['_readableStreamController'] );
	}

	/** Whether it is a stream of bytes, and not of any values. */
	public static function hasBytes( Obj $stream ): bool {
		return $stream->props['_readableStreamController']->get( 'constructor' ) === self::get( 'ReadableByteStreamController' );
	}

	/** Creates a stream of the values that an iterable has. */
	public static function ofValues( Obj $iterable ): Obj {
		return Rt::invoke( self::get( 'ReadableStream' ), 'from', $iterable );
	}

	public static function isDisturbed( Obj $stream ): bool {
		return true === $stream->props['_disturbed'];
	}

	public static function isLocked( Obj $stream ): bool {
		return isset( $stream->props['_reader'] );
	}

	/**
	 * Creates a stream of bytes.
	 *
	 * @param \Closure(): Promise $next   Returns a promise for the next bytes, or `null` at the end.
	 * @param \Closure(): void    $cancel
	 */
	public static function from( \Closure $next, \Closure $cancel ): Obj {
		return Rt::call(
			self::get( 'create' ),
			null,
			new Func( static fn (): Promise => $next()->then( static fn ( ?string $bytes ): ?TypedArray => null === $bytes ? null : TypedArray::of( 'Uint8', $bytes ) ) ),
			new Func( static fn () => $cancel() )
		);
	}

	public static function ofBytes( string $bytes ): Obj {
		$offset = 0;
		return self::from(
			static function () use ( $bytes, &$offset ): Promise {
				$chunk   = substr( $bytes, $offset, self::CHUNK );
				$offset += self::CHUNK;
				return Promise::of( '' === $chunk ? null : $chunk );
			},
			static fn () => null
		);
	}

	/** Returns a promise for all bytes. */
	public static function read( Obj $stream ): Promise {
		$bytes = '';
		$push  = static function ( mixed $self, TypedArray $chunk ) use ( &$bytes ): void {
			$bytes .= $chunk->bytes();
		};
		return Rt::call( self::get( 'drain' ), null, $stream, new Func( $push ) )->then(
			static function () use ( &$bytes ): string {
				return $bytes;
			}
		);
	}

	/** @return array{0: Obj, 1: Obj} */
	public static function tee( Obj $stream ): array {
		return Rt::list( Rt::call( self::get( 'tee' ), null, $stream ) );
	}

	public static function take( Obj $stream ): Obj {
		return Rt::call( self::get( 'take' ), null, $stream );
	}
}
