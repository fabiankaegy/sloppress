<?php

declare( strict_types = 1 );

namespace WordPress\React\Server;

/** The styles with the same precedence. */
final class StyleQueue {
	public string $rules = '';

	/** @var list<string> */
	public array $hrefs = array();

	/** @var array<string, Stylesheet> */
	public array $sheets = array();

	public function __construct( public readonly string $precedence ) {}
}
