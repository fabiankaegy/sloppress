<?php

declare( strict_types = 1 );

namespace WordPress\React\Flight;

use WordPress\React\JS\{Func, Rt, Sym};

use function in_array, str_starts_with;

/** Stands for an export of a module that runs in the browser. Server components can only pass it on. */
class ClientReference extends Func {
	/** What code that looks at any value may ask for. */
	private const HARMLESS = array( 'defaultProps', 'displayName', 'toJSON', 'then', '_debugInfo', 'prototype' );

	public function __construct( public readonly string $module, public readonly string $export ) {
		parent::__construct(
			static fn (): never => Rt::fail( 'Error', "Attempted to call $export() from the server but $export is on the client. It's not possible to invoke a client function from the server, it can only be rendered as a Component or passed to props of a Client Component." ),
			$export
		);
	}

	public function get( int|string $key, mixed $receiver = null ): mixed {
		if ( '$$typeof' === $key ) {
			return Sym::for( 'react.client.reference' );
		}
		if ( '$$id' === $key ) {
			return "$this->module#$this->export";
		}
		if ( 'name' === $key || in_array( $key, self::HARMLESS, true ) || str_starts_with( (string) $key, "\0" ) ) {
			return null;
		}
		if ( 'Provider' === $key ) {
			Rt::fail( 'Error', 'Cannot render a Client Context Provider on the Server. Instead, you can export a Client Component wrapper that itself renders a Client Context Provider.' );
		}
		Rt::fail( 'Error', "Cannot access $this->export.$key on the server. You cannot dot into a client module from a server component. You can only pass the imported name through." );
	}

	public function set( int|string $key, mixed $value, mixed $receiver = null ): void {
		Rt::fail( 'Error', 'Cannot assign to a client module from a server module.' );
	}
}
