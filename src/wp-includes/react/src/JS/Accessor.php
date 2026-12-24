<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** A property with a getter or a setter. */
final class Accessor {
	public function __construct( public ?Func $get = null, public ?Func $set = null ) {}
}
