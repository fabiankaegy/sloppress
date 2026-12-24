<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Err, Obj, Realm};

/** A `DOMException`. */
final class DomException extends Err {
	public function __construct( public readonly string $message, public readonly string $type = 'Error', ?Obj $proto = null ) {
		parent::__construct( array(), $proto ?? Realm::prototype( 'DOMException' ) );
	}
}
