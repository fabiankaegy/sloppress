<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function max, strlen, substr;

/** An `ArrayBuffer`. */
final class Buffer extends Obj {
	/** More than this is a mistake on a server. */
	private const LIMIT = 0x7FFFFFFF;

	/** Whether another buffer has the bytes now. */
	public private(set) bool $is_detached = false;

	/** @param int|null $max How large it can become, if its size can change. */
	public function __construct( public private(set) string $bytes = '', public readonly ?int $max = null, ?Obj $proto = null ) {
		$this->props = array();
		$this->proto = $proto ?? Realm::prototype( 'ArrayBuffer' );
	}

	/** Creates a buffer with zeros. */
	public static function ofLength( int $length, ?int $max = null, ?Obj $proto = null ): self {
		if ( max( $length, $max ) > self::LIMIT ) {
			Rt::fail( 'RangeError', 'Array buffer allocation failed' );
		}
		return new self( str_repeat( "\0", $length ), $max, $proto );
	}

	public function className(): string {
		return 'ArrayBuffer';
	}

	/** Replaces bytes. They have to fit. */
	public function write( int $offset, string $bytes ): void {
		$count = strlen( $bytes );
		if ( $count > 8 ) {
			$this->bytes = substr_replace( $this->bytes, $bytes, $offset, $count );
			return;
		}
		// Does not copy all other bytes.
		for ( $index = 0; $index < $count; $index++ ) {
			$this->bytes[ $offset + $index ] = $bytes[ $index ];
		}
	}

	public function resize( int $length ): void {
		$this->bytes = substr( str_pad( $this->bytes, $length, "\0" ), 0, $length );
	}

	/** Takes the bytes out of it. Everything that uses the buffer has no items then. */
	public function detach(): string {
		$bytes             = $this->bytes;
		$this->bytes       = '';
		$this->is_detached = true;
		return $bytes;
	}
}
