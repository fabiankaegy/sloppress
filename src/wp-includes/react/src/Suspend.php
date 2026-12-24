<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\JS\Obj;

/** Interrupts a component that needs the value of a promise. The renderer catches it. */
final class Suspend extends \Exception {
	public function __construct( public readonly Obj $thenable ) {
		parent::__construct( 'This is not a real error. `use()` throws it to interrupt the render. Rethrow it, or move the call out of the `try` block.' );
	}
}
