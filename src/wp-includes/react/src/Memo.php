<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\JS\{Obj, Nil, Sym};

/** What `memo()` returns. */
final class Memo extends Obj {
	public function __construct( public readonly mixed $type, mixed $compare = null ) {
		parent::__construct(
			array(
				'$$typeof' => Sym::for( 'react.memo' ),
				'type'     => $type,
				'compare'  => $compare ?? Nil::Null,
			)
		);
	}
}
