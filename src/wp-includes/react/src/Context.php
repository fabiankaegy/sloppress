<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\JS\{Obj, Sym};

/** What `createContext()` returns. It is its own provider. */
final class Context extends Obj {
	public function __construct( public mixed $value ) {
		parent::__construct( array( '$$typeof' => Sym::for( 'react.context' ) ) );
		$this->props['Provider'] = $this;
		$this->props['Consumer'] = new Consumer( $this );
	}

	public function get( int|string $key, mixed $receiver = null ): mixed {
		return '_currentValue' === $key ? $this->value : parent::get( $key, $receiver );
	}
}
