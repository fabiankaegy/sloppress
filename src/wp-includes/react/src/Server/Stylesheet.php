<?php

declare( strict_types = 1 );

namespace WordPress\React\Server;

/** A `<link rel="stylesheet">` with a precedence. */
final class Stylesheet {
	public const PENDING   = 0;
	public const PRELOADED = 1;
	public const IN_HEAD   = 2;
	public const LATE      = 3;

	public int $state = self::PENDING;

	/** @param array<string, mixed> $props */
	public function __construct( public array $props ) {}
}
