<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use WordPress\React\JS\{Arr, Rt, Sym};

/** The export of `react/compiler-runtime`, which code from the React Compiler uses. */
final class CompilerRuntime {
	public const METHODS = array( 'c' => 1 );

	/** The values that a component remembers. Nothing renders twice here. */
	public static function c( mixed $self, mixed $size = null ): Arr {
		return new Arr( array_fill( 0, Rt::int( $size ), Sym::for( 'react.memo_cache_sentinel' ) ) );
	}
}
