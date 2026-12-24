<?php

declare( strict_types = 1 );

namespace WordPress\React\Server;

/** Tags that are written once, although they can be in several lists. */
final class Resource {
	public function __construct( public string $html = '' ) {}

	public function take(): string {
		$html       = $this->html;
		$this->html = '';
		return $html;
	}
}
