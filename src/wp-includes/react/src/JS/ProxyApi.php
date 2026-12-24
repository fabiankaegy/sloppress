<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** The constructor `Proxy` */
final class ProxyApi extends Builtin {
	public const LENGTH         = 2;
	public const STATIC_METHODS = array( 'revocable' => 2 );

	public static function make( ?Obj $target, mixed $object = null, mixed $handler = null ): Proxy {
		return $object instanceof Obj && $handler instanceof Obj
			? new Proxy( $object, $handler )
			: Rt::fail( 'TypeError', 'Cannot create proxy with a non-object as target or handler' );
	}

	public static function revocable( mixed $self, mixed $object = null, mixed $handler = null ): Obj {
		$proxy = self::make( null, $object, $handler );
		return new Obj(
			array(
				'proxy'  => $proxy,
				'revoke' => new Func( static fn () => $proxy->revoke(), is_arrow: true ),
			)
		);
	}
}
