<?php

declare( strict_types = 1 );

namespace WordPress\React\Server;

use function strlen;

/**
 * The position in the tree, from which `useId()` makes ids that are the same in the browser.
 *
 * The position in each list of children is a group of bits. When they do not fit into 30 bits, the
 * rest moves to `$overflow`. Most positions never need an id, so they get it when something asks.
 */
final class TreeContext {
	private int $id          = 0;
	private string $overflow = '';

	public function __construct( private readonly ?self $parent = null, private readonly int $total = 0, private readonly int $index = 0 ) {}

	private static function length( int $number ): int {
		return $number > 0 ? strlen( decbin( $number ) ) : 0;
	}

	public static function base32( int $number ): string {
		return base_convert( (string) $number, 10, 32 );
	}

	private function resolve(): void {
		if ( $this->id ) {
			return;
		}
		if ( ! $this->parent ) {
			$this->id = 1;
			return;
		}
		$this->parent->resolve();
		$base   = self::length( $this->parent->id ) - 1;
		$id     = $this->parent->id & ~( 1 << $base );
		$bits   = self::length( $this->total );
		$slot   = $this->index + 1;
		$digits = '';
		if ( $bits + $base > 30 ) {
			$moved  = $base - $base % 5;
			$digits = self::base32( $id & ( ( 1 << $moved ) - 1 ) );
			$id   >>= $moved;
			$base  -= $moved;
		}
		$this->id       = ( 1 << ( $bits + $base ) ) | ( $slot << $base ) | $id;
		$this->overflow = $digits . $this->parent->overflow;
	}

	public function __toString(): string {
		$this->resolve();
		return self::base32( $this->id & ~( 1 << ( self::length( $this->id ) - 1 ) ) ) . $this->overflow;
	}
}
