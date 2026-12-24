<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\Obj;

/** What `addEventListener()` adds. */
final class Listener {
	public bool $is_removed = false;

	public function __construct(
		public readonly string $type,
		public readonly Obj $callback,
		public readonly bool $is_capture = false,
		public readonly bool $is_once = false,
		public readonly bool $is_passive = false,
	) {}
}
