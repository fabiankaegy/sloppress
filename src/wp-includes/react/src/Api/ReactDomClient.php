<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use WordPress\React\JS\Rt;

/** The exports of `react-dom/client`. Modules can import them on the server, but only call them in the browser. */
final class ReactDomClient {
	public const METHODS = array(
		'createRoot'  => 1,
		'hydrateRoot' => 2,
	);

	public static function constants(): array {
		return array();
	}

	public static function createRoot(): never {
		Rt::fail( 'Error', 'createRoot() only works in the browser.' );
	}

	public static function hydrateRoot(): never {
		Rt::fail( 'Error', 'hydrateRoot() only works in the browser.' );
	}
}
