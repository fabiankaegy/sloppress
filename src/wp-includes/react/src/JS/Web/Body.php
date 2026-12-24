<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{BlobProto, File, FormData, Obj, Promise, Rt, TextEncoderProto};

use function is_string;

/** The content of a request or a response. It only becomes a stream when code asks for one. */
final class Body {
	private ?Obj $stream  = null;
	private bool $is_used = false;

	/** @param string|null $type The type that it has if there is no header. */
	public function __construct( private readonly string|Incoming $content = '', public readonly ?string $type = null ) {}

	/** Reads everything that can be a body. */
	public static function from( mixed $value ): self {
		if ( Streams::isReadable( $value ) ) {
			if ( Streams::isDisturbed( $value ) || Streams::isLocked( $value ) ) {
				Rt::fail( 'TypeError', 'Something else already reads the stream' );
			}
			$body         = new self();
			$body->stream = $value;
			return $body;
		}
		if ( $value instanceof FormData ) {
			$boundary = '----formdata-' . bin2hex( random_bytes( 12 ) );
			return new self( Multipart::encode( $value, $boundary ), "multipart/form-data; boundary=$boundary" );
		}
		if ( $value instanceof SearchParams ) {
			return new self( $value->toText(), 'application/x-www-form-urlencoded;charset=UTF-8' );
		}
		$bytes = BlobProto::bytesOf( $value );
		if ( null !== $bytes ) {
			return new self( $bytes, $value instanceof File && '' !== $value->type ? $value->type : null );
		}
		return new self( TextEncoderProto::utf8( Rt::str( $value ) ), 'text/plain;charset=UTF-8' );
	}

	/** Whether the length is only known at the end. */
	public function isStream(): bool {
		return null !== $this->stream;
	}

	public function isUsed(): bool {
		return $this->stream ? Streams::isDisturbed( $this->stream ) : $this->is_used;
	}

	public function isUnusable(): bool {
		return $this->isUsed() || ( $this->stream && Streams::isLocked( $this->stream ) );
	}

	/** Returns a promise for all bytes. */
	public function read(): Promise {
		if ( $this->isUnusable() ) {
			Rt::fail( 'TypeError', 'Body is unusable: Body has already been read' );
		}
		if ( $this->stream ) {
			return Streams::read( $this->stream );
		}
		$this->is_used = true;
		return is_string( $this->content ) ? Promise::of( $this->content ) : $this->content->all();
	}

	public function stream(): Obj {
		if ( ! $this->stream ) {
			$this->stream = $this->content instanceof Incoming ? Streams::from( $this->content->next( ... ), $this->content->cancel( ... ) ) : Streams::ofBytes( $this->content );
			if ( $this->is_used ) {
				Streams::read( $this->stream );
			}
		}
		return $this->stream;
	}

	/** Returns another body with the same content. */
	public function copy(): self {
		if ( $this->isUnusable() ) {
			Rt::fail( 'TypeError', 'The body is already in use' );
		}
		if ( ! $this->stream ) {
			return new self( $this->content instanceof Incoming ? $this->content->copy() : $this->content, $this->type );
		}
		$copy                                = new self( '', $this->type );
		[ $this->stream, $copy->stream ] = Streams::tee( $this->stream );
		return $copy;
	}

	/** Moves the content to a new body, so that this one is used. */
	public function take(): self {
		$body = new self( $this->content, $this->type );
		if ( $this->stream ) {
			$body->stream = Streams::take( $this->stream );
		}
		$this->is_used = true;
		return $body;
	}
}
