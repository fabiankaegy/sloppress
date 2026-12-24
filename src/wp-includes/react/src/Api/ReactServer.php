<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use WordPress\React\Flight\{ClientReference, Hooks, ServerReference};
use WordPress\React\{Blocks, Element, Page};
use WordPress\React\JS\{Func, Interop, Obj, Rt};

/** The exports of `@wordpress/react-server`. The build adds `client()`, `reference()` and `server()`, for `"use client"` and `"use server"`. */
final class ReactServer {
	public const METHODS = array(
		'Blocks'        => 1,
		'attributes'    => 0,
		'client'        => 2,
		'reference'     => 1,
		'refresh'       => 0,
		'server'        => 3,
		'useNavigation' => 0,
	);

	public static function constants(): array {
		return array();
	}

	/** A component that renders the content of a `post`, or other `content`. The components of its blocks become a part of the tree. */
	public static function Blocks( mixed $self, mixed $props = null ): Element { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName -- This is the name in JavaScript.
		$content = Rt::get( $props, 'content' );
		return Blocks::content( null === $content ? null : Rt::str( $content ), (int) Rt::get( $props, 'post' ) );
	}

	/** Returns the attributes of the block that a server component is in, for `@wordpress/block-primitives`. */
	public static function attributes(): Obj {
		$attributes = React::$dispatcher instanceof Hooks ? React::$dispatcher->attributes : null;
		return $attributes ?? Rt::fail( 'Error', 'This primitive does not know its block, so it needs a `value`. In the editor, that is always the case in components that use PHP functions. Pass it to them as `children`, so that people can edit it.' );
	}

	/** Creates what a server component gets instead of an export of a client module. */
	public static function client( mixed $self, mixed $module = null, mixed $export = null ): ClientReference {
		return new ClientReference( Rt::str( $module ), Rt::str( $export ) );
	}

	/** Creates what a client component gets instead of a server function. */
	public static function reference( mixed $self, mixed $id = null ): ServerReference {
		return ServerReference::remote( Rt::str( $id ) );
	}

	/** Renders the app again after the current server function, so that the browser shows what it changed. */
	public static function refresh(): void {
		Page::refresh();
	}

	/** Client components can only navigate in the browser. */
	public static function useNavigation(): Obj { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName -- This is the name in JavaScript.
		$browser_only = static fn (): never => Rt::fail( 'Error', 'Pages can only change in the browser, for example in an event handler or an effect.' );
		return Interop::toJs(
			array(
				'url'       => Page::url(),
				'isPending' => false,
				'navigate'  => $browser_only,
				'prefetch'  => $browser_only,
			)
		);
	}

	/** Lets the browser call an export of a module with server functions. */
	public static function server( mixed $self, mixed $function = null, mixed $module = null, mixed $export = null ): ServerReference {
		if ( ! $function instanceof Func ) {
			Rt::fail( 'TypeError', 'A module with "use server" can only export async functions.' );
		}
		return ServerReference::register( Rt::str( $module ) . '#' . Rt::str( $export ), $function );
	}
}
