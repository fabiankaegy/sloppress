<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use WordPress\React\JS\{Err, Exotic, Interop, JsThrow, Obj};

/** The module `wordpress`, which gives server components every function of PHP. */
final class WordPress extends Exotic {
	public function __construct() {
		$this->props = array();
		$this->proto = null;
	}

	public function get( int|string $key, mixed $receiver = null ): mixed {
		if ( ! isset( $this->props[ $key ] ) ) {
			if ( ! function_exists( $key ) ) {
				throw new JsThrow( Err::create( 'ReferenceError', "The PHP function $key() does not exist." ) );
			}
			$this->props[ $key ] = Interop::toJs( $key( ... ) );
		}
		return $this->props[ $key ];
	}
}
