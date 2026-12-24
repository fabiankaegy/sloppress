<?php

declare( strict_types = 1 );

namespace WordPress\React\Server;

/** The styles that a boundary needs before it can appear. */
final class Hoistables {
	/** @var array<int, StyleQueue> */
	public array $styles = array();

	/** @var array<int, Stylesheet> */
	public array $stylesheets = array();

	public bool $has_images = false;

	public function adopt( Hoistables $other ): void {
		$this->styles      += $other->styles;
		$this->stylesheets += $other->stylesheets;
		$this->has_images   = $this->has_images || $other->has_images;
	}
}
