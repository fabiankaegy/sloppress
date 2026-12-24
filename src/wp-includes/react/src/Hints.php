<?php

declare( strict_types = 1 );

namespace WordPress\React;

/**
 * Collects what the browser can load early. The functions of `react-dom` call it.
 *
 * Options are strings, and null when they are not set.
 */
interface Hints {
	/** @param string $rel `dns-prefetch` or `preconnect`. */
	public function connect( string $rel, string $href, ?string $cross_origin = null ): void;

	/** @param array<string, ?string> $options */
	public function preload( string $href, string $as, array $options ): void;

	/** @param array<string, ?string> $options */
	public function preload_module( string $href, array $options ): void;

	/** @param array<string, ?string> $options */
	public function preinit_style( string $href, ?string $precedence, array $options ): void;

	/** @param array<string, ?string> $options */
	public function preinit_script( string $src, array $options, bool $is_module = false ): void;
}
