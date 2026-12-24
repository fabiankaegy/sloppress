<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Buffer, File, FormData, Json, Nil, Obj, Promise, Rt, TextDecoderProto, TypedArray};

/** What `Request` and `Response` have in common. */
abstract class HasBody extends Type {
	protected const READERS = array(
		'arrayBuffer' => 0,
		'blob'        => 0,
		'bytes'       => 0,
		'formData'    => 0,
		'json'        => 0,
		'text'        => 0,
	);

	/** Returns a promise for the content. Mistakes also reject it. */
	private static function consume( mixed $self, \Closure $convert ): Promise {
		return Promise::sync(
			static function () use ( $self, $convert ): mixed {
				if ( ! $self instanceof Request && ! $self instanceof Response ) {
					Rt::fail( 'TypeError', 'Illegal invocation' );
				}
				return $self->body ? $self->body->read()->then( $convert ) : $convert( '' );
			}
		);
	}

	public static function body( Request|Response $self ): Obj|Nil {
		return $self->body?->stream() ?? Nil::Null;
	}

	public static function bodyUsed( Request|Response $self ): bool {
		return $self->body?->isUsed() ?? false;
	}

	public static function headers( Request|Response $self ): Headers {
		return $self->headers;
	}

	public static function arrayBuffer( mixed $self ): Promise {
		return self::consume( $self, static fn ( string $bytes ): Buffer => new Buffer( $bytes ) );
	}

	public static function blob( mixed $self ): Promise {
		return self::consume( $self, static fn ( string $bytes ): File => new File( null, strtolower( (string) Mime::of( $self->headers ) ), null, $bytes ) );
	}

	public static function bytes( mixed $self ): Promise {
		return self::consume( $self, static fn ( string $bytes ): TypedArray => TypedArray::of( 'Uint8', $bytes ) );
	}

	public static function formData( mixed $self ): Promise {
		return self::consume(
			$self,
			static function ( string $bytes ) use ( $self ): FormData {
				$type = Mime::of( $self->headers );
				return match ( $type?->name ) {
					'multipart/form-data' => Multipart::decode( $bytes, $type->parameters['boundary'] ?? "\0" ),
					'application/x-www-form-urlencoded' => new FormData( SearchParams::parse( $bytes ) ),
					default => null,
				} ?? Rt::fail( 'TypeError', 'The body is not a form' );
			}
		);
	}

	public static function json( mixed $self ): Promise {
		return self::consume( $self, static fn ( string $bytes ): mixed => Json::parse( null, TextDecoderProto::decodeUtf8( $bytes ) ) );
	}

	public static function text( mixed $self ): Promise {
		return self::consume( $self, TextDecoderProto::decodeUtf8( ... ) );
	}
}
