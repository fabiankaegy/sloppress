<?php

declare( strict_types = 1 );

namespace WordPress\React\Flight;

/**
 * Stands for something that is still HTML, or that must run later, when `App::evaluate()` runs server components.
 *
 * Afterwards, it is a server component like any other.
 */
final class LocalReference extends ClientReference {
	/**
	 * @param \Closure    $component Renders it. It has no props, and cannot wait for anything.
	 * @param string|null $html      What it is, if that is known.
	 */
	public function __construct( public readonly \Closure $component, public readonly ?string $html = null ) {
		parent::__construct( '', '' );
	}
}
