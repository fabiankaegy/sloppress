<?php

declare( strict_types = 1 );

namespace WordPress\React;

/** Remembers hints, to repeat them later. */
final class HintList implements Hints {
	/** @param list<\Closure(Hints): void> $calls */
	public function __construct( private array &$calls ) {}

	public function connect( string $rel, string $href, ?string $cross_origin = null ): void {
		$this->calls[] = static fn ( Hints $hints ) => $hints->connect( $rel, $href, $cross_origin );
	}

	public function preload( string $href, string $as, array $options ): void {
		$this->calls[] = static fn ( Hints $hints ) => $hints->preload( $href, $as, $options );
	}

	public function preload_module( string $href, array $options ): void {
		$this->calls[] = static fn ( Hints $hints ) => $hints->preload_module( $href, $options );
	}

	public function preinit_style( string $href, ?string $precedence, array $options ): void {
		$this->calls[] = static fn ( Hints $hints ) => $hints->preinit_style( $href, $precedence, $options );
	}

	public function preinit_script( string $src, array $options, bool $is_module = false ): void {
		$this->calls[] = static fn ( Hints $hints ) => $hints->preinit_script( $src, $options, $is_module );
	}
}
