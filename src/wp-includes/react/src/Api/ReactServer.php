<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use WordPress\React\Flight\{ClientReference, ServerReference};
use WordPress\React\JS\{Func, Rt};
use WordPress\React\Page;

/** The exports of `@wordpress/react-server`. The build adds all but `refresh()`, for `"use client"` and `"use server"`. */
final class ReactServer {
	public const METHODS = array(
		'client'    => 2,
		'reference' => 1,
		'refresh'   => 0,
		'server'    => 3,
	);

	public static function constants(): array {
		return array();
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

	/** Lets the browser call an export of a module with server functions. */
	public static function server( mixed $self, mixed $function = null, mixed $module = null, mixed $export = null ): ServerReference {
		if ( ! $function instanceof Func ) {
			Rt::fail( 'TypeError', 'A module with "use server" can only export async functions.' );
		}
		return ServerReference::register( Rt::str( $module ) . '#' . Rt::str( $export ), $function );
	}
}
