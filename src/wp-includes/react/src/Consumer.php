<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\JS\{Obj, Sym};

/** The `Consumer` of a context. */
final class Consumer extends Obj {
	public function __construct( public readonly Context $context ) {
		parent::__construct(
			array(
				'$$typeof' => Sym::for( 'react.consumer' ),
				'_context' => $context,
			)
		);
	}
}
