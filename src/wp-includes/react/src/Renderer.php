<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\JS\Loop;
use WordPress\React\Server\{Request, RenderError};

/** Turns elements into HTML. */
final class Renderer {
	/**
	 * Returns the complete HTML, after it waited for everything in it.
	 *
	 * @param mixed $node    An element or anything else that a component can return.
	 * @param array $options See `Request::__construct()`.
	 * @throws \Throwable If something throws outside of a `<Suspense>`.
	 */
	public static function html( mixed $node, array $options = array() ): string {
		$html = '';
		self::stream(
			$node,
			static function ( string $part ) use ( &$html ): void {
				$html .= $part;
			},
			$options + array(
				'waitForAll'           => true,
				'progressiveChunkSize' => INF,
			)
		);
		return $html;
	}

	/**
	 * Writes the HTML in parts. The first one has everything outside of `<Suspense>`, and nothing
	 * is written if that fails.
	 *
	 * @param mixed                   $node
	 * @param \Closure(string): void $write
	 * @param array                  $options The options for `Request`, and `timeout`, the number of
	 *                                        seconds after which the rest is left to the browser.
	 * @throws \Throwable If something throws outside of a `<Suspense>`.
	 */
	public static function stream( mixed $node, \Closure $write, array $options = array() ): void {
		$deadline = isset( $options['timeout'] ) ? microtime( true ) + $options['timeout'] : INF;
		$request  = new Request( $node, $options );
		$is_ready = static fn (): bool => null !== $request->error() || ( isset( $options['waitForAll'] ) ? $request->is_complete() : $request->has_shell() );
		$request->start();
		self::run( $request, $is_ready, $deadline );
		if ( $request->error() ) {
			throw $request->error();
		}
		$request->flow( $write );
		self::run( $request, static fn (): bool => $request->is_closed() || null !== $request->error(), $deadline );
	}

	private static function run( Request $request, \Closure $until, float $deadline ): void {
		if ( ! Loop::run( $until, $deadline ) ) {
			$request->abort( new RenderError( microtime( true ) < $deadline ? 'A component waits for a promise that can never settle.' : 'The render took too long.' ) );
			Loop::run( $until );
		}
	}
}
