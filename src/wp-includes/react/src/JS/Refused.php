<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** An object did not allow a change. Code in strict mode sees a `TypeError`, and `Reflect` returns `false`. */
final class Refused extends JsThrow {
	public function __construct( string $message ) {
		parent::__construct( Err::create( 'TypeError', $message ) );
	}
}
