<?php
/**
 * The functions for writing server components in PHP.
 */

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\Api\React;
use WordPress\React\Flight\ClientReference;
use WordPress\React\JS\{Interop, Promise, Sym};
use WordPress\React\JS\Web\Fetch;

use function count;

/**
 * Creates an element.
 *
 * @param string|object        $type     The name of a tag, a closure that is a component, or what `client()` returns.
 * @param array<string, mixed> $props    The names are those of React, such as `className`. A prop that is null is not set.
 * @param mixed                ...$children
 */
function h( string|object $type, array $props = array(), mixed ...$children ): Element {
	if ( $children ) {
		$props['children'] = 1 === count( $children ) ? $children[0] : new JS\Arr( array_map( Interop::toJs( ... ), array_values( $children ) ) );
	}
	$key = isset( $props['key'] ) ? (string) $props['key'] : null;
	unset( $props['key'] );
	return new Element( $type, array_map( static fn ( mixed $value ): mixed => null === $value ? null : Interop::toJs( $value ), $props ), $key );
}

/** Groups children without a tag around them. */
function fragment( mixed ...$children ): Element {
	return h( Sym::for( 'react.fragment' ), array(), ...$children );
}

/** Shows something else until the children are ready. */
function suspense( mixed $fallback, mixed ...$children ): Element {
	return h( Sym::for( 'react.suspense' ), array( 'fallback' => $fallback ), ...$children );
}

/** Refers to a client component, which is an export of a module with `"use client"`. */
function client( string $module, string $export = 'default' ): ClientReference {
	return new ClientReference( $module, $export );
}

/** Waits for a promise. Other components continue meanwhile. */
function await( mixed $promise ): mixed {
	return Interop::toPhp( Promise::await( $promise ) );
}

/** Starts a request. All requests of a page run at the same time. */
function fetch( string $url, array $options = array() ): Promise {
	return Fetch::fetch( $url, Interop::toJs( $options ) );
}

/** Makes an id that is unique on the page and the same in the browser. */
function use_id(): string {
	return React::useId();
}

/** Returns the value of a context that a component around it sets. */
function use_context( Context $context ): mixed {
	return Interop::toPhp( React::useContext( null, $context ) );
}
