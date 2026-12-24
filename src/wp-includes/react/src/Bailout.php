<?php

declare( strict_types = 1 );

namespace WordPress\React;

/** Leaves the closest `<Suspense>` to the browser, because a component used `browser()`. */
final class Bailout extends \Exception {
	public function __construct( public readonly mixed $cause = null ) {
		parent::__construct( 'Browser-only rendering was requested by `browser()`.', 0, $cause instanceof \Throwable ? $cause : null );
	}

	/** The error for a bailout that no `<Suspense>` is around. */
	public function fatal(): \Exception {
		return new Server\RenderError( "The server render could not complete because client rendering was requested outside a Suspense boundary. See this error's cause for additional details.", 0, $this );
	}
}
