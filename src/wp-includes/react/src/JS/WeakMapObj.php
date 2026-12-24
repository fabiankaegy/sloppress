<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** A `WeakMap`, or a `WeakSet`, which only uses the keys. */
final class WeakMapObj extends Obj {
	/** @var \WeakMap<object, array{0: mixed}> */
	public readonly \WeakMap $entries;

	public function __construct( Obj $proto, public readonly bool $is_set = false ) {
		$this->props   = array();
		$this->proto   = $proto;
		$this->entries = new \WeakMap();
	}
}
