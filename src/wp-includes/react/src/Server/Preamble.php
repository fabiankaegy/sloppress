<?php

declare( strict_types = 1 );

namespace WordPress\React\Server;

/** The start tags of `<html>`, `<head>` and `<body>`, which go before everything else. */
final class Preamble {
	public ?string $html = null;
	public ?string $head = null;
	public ?string $body = null;

	/** Takes over the tags that this one does not have yet. */
	public function adopt( Preamble $other ): void {
		$this->html ??= $other->html;
		$this->head ??= $other->head;
		$this->body ??= $other->body;
	}
}
