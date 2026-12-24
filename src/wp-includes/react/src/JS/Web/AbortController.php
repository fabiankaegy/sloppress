<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\Obj;

/** An `AbortController`. */
final class AbortController extends Obj {
	public readonly AbortSignal $signal;

	public function __construct( ?Obj $proto = null ) {
		parent::__construct( array(), $proto );
		$this->signal = new AbortSignal();
	}

	public function className(): string {
		return 'AbortController';
	}
}
