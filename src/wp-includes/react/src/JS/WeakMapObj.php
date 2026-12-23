<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** A `WeakMap`, or a `WeakSet`, which only uses the keys. */
final class WeakMapObj extends Obj {
	public \WeakMap $entries;

	public function __construct( Obj $proto ) {
		$this->props   = array();
		$this->proto   = $proto;
		$this->entries = new \WeakMap();
	}
}
