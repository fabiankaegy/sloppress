<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use WordPress\React\JS\{Obj, Rt};
use WordPress\React\Server\{Request, Runtime};

/** The exports of `react-dom/server` that also work while a component renders. */
final class ReactDomServer {
	public const METHODS = array(
		'renderToStaticMarkup' => 2,
		'renderToString'       => 2,
	);

	public static function constants(): array {
		return array( 'version' => Runtime::VERSION );
	}

	public static function renderToStaticMarkup( mixed $self, mixed $node = null, mixed $options = null ): string {
		return self::render( $node, $options, true );
	}

	public static function renderToString( mixed $self, mixed $node = null, mixed $options = null ): string {
		return self::render( $node, $options, false );
	}

	private static function render( mixed $node, mixed $options, bool $is_static ): string {
		$prefix  = $options instanceof Obj ? $options->get( 'identifierPrefix' ) : null;
		$request = new Request(
			$node,
			array(
				'identifierPrefix'     => null === $prefix ? '' : Rt::str( $prefix ),
				'progressiveChunkSize' => INF,
				'onError'              => static fn (): ?string => null,
				'string'               => $is_static ? 'static' : 'hydratable',
			)
		);
		return $request->html_without_waiting() ?? Rt::fail( 'Error', 'A component suspended while responding to synchronous input. This will cause the UI to be replaced with a loading indicator. To fix, updates that suspend should be wrapped with startTransition.' );
	}
}
