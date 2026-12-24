<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use WordPress\React\Element;
use WordPress\React\JS\{Obj, Rt, Sym};

/** The exports of the modules `react/jsx-runtime` and `react/jsx-dev-runtime`. */
final class JsxRuntime {
	public const METHODS = array(
		'jsx'    => 3,
		'jsxs'   => 3,
		'jsxDEV' => 3,
	);

	public static function constants(): array {
		return array( 'Fragment' => Sym::for( 'react.fragment' ) );
	}

	public static function jsx( mixed $self, mixed $type = null, mixed $props = null, mixed $key = null ): Element {
		return Element::jsx( $type, $props instanceof Obj ? Rt::merge( $props ) : array(), Element::key( $key ) );
	}

	public static function jsxs( mixed $self, mixed $type = null, mixed $props = null, mixed $key = null ): Element {
		return self::jsx( $self, $type, $props, $key );
	}

	public static function jsxDEV( mixed $self, mixed $type = null, mixed $props = null, mixed $key = null ): Element {
		return self::jsx( $self, $type, $props, $key );
	}
}
