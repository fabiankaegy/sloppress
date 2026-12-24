<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\JS\{Obj, Sym};

/** What `forwardRef()` returns. */
final class ForwardRef extends Obj {
	public function __construct( public readonly mixed $render ) {
		parent::__construct(
			array(
				'$$typeof' => Sym::for( 'react.forward_ref' ),
				'render'   => $render,
			)
		);
	}
}
