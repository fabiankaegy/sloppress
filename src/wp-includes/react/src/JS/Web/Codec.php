<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{BlobProto, File, Obj, Rt, TypedArray};

use function strlen;

/** Compresses or decompresses bytes, for the streams that do that. Its static methods are the module `wordpress:codec`. */
final class Codec extends Obj {
	public const METHODS = array(
		'add'   => 2,
		'check' => 1,
		'end'   => 1,
		'open'  => 2,
	);

	private const FORMATS = array(
		'deflate'     => ZLIB_ENCODING_DEFLATE,
		'deflate-raw' => ZLIB_ENCODING_RAW,
		'gzip'        => ZLIB_ENCODING_GZIP,
	);

	private readonly \DeflateContext|\InflateContext $context;

	/** Whether there is something after the end of the data. */
	private bool $has_rest = false;

	private function __construct( int $format, private readonly bool $is_decompressing ) {
		parent::__construct();
		$this->context = $is_decompressing ? inflate_init( $format ) : deflate_init( $format );
	}

	public static function open( mixed $self, string $format, bool $is_decompressing ): self {
		return new self( self::FORMATS[ $format ] ?? Rt::fail( 'TypeError', "The format '$format' is not supported" ), $is_decompressing );
	}

	public static function add( mixed $self, self $codec, mixed $chunk = null ): TypedArray {
		$bytes = BlobProto::bytesOf( $chunk instanceof File ? null : $chunk ) ?? Rt::fail( 'TypeError', 'The chunk has to be an ArrayBuffer or a view of one' );
		return TypedArray::of( 'Uint8', $codec->is_decompressing ? $codec->inflate( $bytes ) : deflate_add( $codec->context, $bytes, ZLIB_NO_FLUSH ) );
	}

	private function inflate( string $bytes ): string {
		if ( '' === $bytes ) {
			return '';
		}
		$before = inflate_get_read_len( $this->context );
		$is_end = ZLIB_STREAM_END === inflate_get_status( $this->context );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- It throws an error instead.
		$result = $is_end ? '' : @inflate_add( $this->context, $bytes );
		if ( false === $result ) {
			Rt::fail( 'TypeError', 'The compressed data is not valid' );
		}
		$this->has_rest = ZLIB_STREAM_END === inflate_get_status( $this->context ) && ( $is_end || inflate_get_read_len( $this->context ) - $before < strlen( $bytes ) );
		return $result;
	}

	/** Fails if there was more than the data. The stream calls this after it has the bytes of the data. */
	public static function check( mixed $self, self $codec ): void {
		if ( $codec->has_rest ) {
			Rt::fail( 'TypeError', 'There is something after the end of the compressed data' );
		}
	}

	public static function end( mixed $self, self $codec ): TypedArray {
		if ( ! $codec->is_decompressing ) {
			return TypedArray::of( 'Uint8', deflate_add( $codec->context, '', ZLIB_FINISH ) );
		}
		if ( ZLIB_STREAM_END !== inflate_get_status( $codec->context ) ) {
			Rt::fail( 'TypeError', 'The compressed data is not complete' );
		}
		return TypedArray::of( 'Uint8', '' );
	}
}
