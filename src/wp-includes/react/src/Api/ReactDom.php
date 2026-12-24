<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use WordPress\React\Hints;
use WordPress\React\JS\{Err, JsThrow, Nil, Obj, Promise, Rt, Sym};
use WordPress\React\Server\{Request, Runtime};

use function is_string;

/** The exports of the module `react-dom`. */
final class ReactDom {
	public const METHODS = array(
		'browser'                 => 1,
		'createPortal'            => 2,
		'flushSync'               => 1,
		'preconnect'              => 2,
		'prefetchDNS'             => 1,
		'preinit'                 => 2,
		'preinitModule'           => 2,
		'preload'                 => 2,
		'preloadModule'           => 2,
		'requestFormReset'        => 1,
		'unstable_batchedUpdates' => 2,
		'useFormState'            => 3,
		'useFormStatus'           => 0,
	);

	public static function constants(): array {
		return array( 'version' => Runtime::VERSION );
	}

	/** Makes `use( browser() )` leave the closest `<Suspense>` to the browser. */
	public static function browser( mixed $self, mixed $reason = null ): Obj {
		return new Obj(
			array(
				'$$typeof' => Sym::for( 'react.recoverable' ),
				'_reason'  => $reason,
			)
		);
	}

	public static function createPortal( mixed $self, mixed $children = null, mixed $container = null, mixed $key = null ): Obj {
		return new Obj(
			array(
				'$$typeof'       => Sym::for( 'react.portal' ),
				'key'            => null === $key || Nil::Null === $key ? Nil::Null : Rt::str( $key ),
				'children'       => $children,
				'containerInfo'  => $container,
				'implementation' => Nil::Null,
			)
		);
	}

	public static function flushSync( mixed $self, mixed $callback = null ): mixed {
		return Rt::truthy( $callback ) ? Rt::call( $callback ) : null;
	}

	public static function requestFormReset(): never {
		throw new JsThrow( Err::create( 'Error', 'Invalid form element. requestFormReset must be passed a form that was rendered by React.' ) );
	}

	public static function unstable_batchedUpdates( mixed $self, mixed $callback = null, mixed $argument = null ): mixed {
		return Rt::call( $callback, null, $argument );
	}

	public static function useFormState( mixed $self, mixed $action = null, mixed $initial = null, mixed $permalink = null ): mixed {
		return React::useActionState( null, $action, $initial, $permalink );
	}

	public static function useFormStatus(): Obj {
		return ( React::$dispatcher ?? throw new JsThrow( Err::create( 'Error', 'Invalid hook call. Hooks can only be called inside of the body of a function component.' ) ) )->useHostTransitionStatus();
	}

	// Hints about what the browser needs.

	private static function hints(): ?Hints {
		return Request::$current?->resources ?? Promise::$context?->hints;
	}

	/**
	 * Returns the options that are strings, in the order in which React writes them.
	 *
	 * @param list<string> $names
	 * @return array<string, ?string>
	 */
	private static function options( mixed $options, array $names, ?string $as = null ): array {
		$cross_origin = Rt::isObject( $options ) ? Rt::get( $options, 'crossOrigin' ) : null;
		$result       = array( 'crossOrigin' => 'font' === $as ? '' : ( is_string( $cross_origin ) ? ( 'use-credentials' === $cross_origin ? $cross_origin : '' ) : null ) );
		foreach ( $names as $name ) {
			$value           = $options instanceof Obj ? $options->get( $name ) : null;
			$result[ $name ] = is_string( $value ) ? $value : null;
		}
		return $result;
	}

	public static function prefetchDNS( mixed $self, mixed $href = null ): void {
		if ( is_string( $href ) ) {
			self::hints()?->connect( 'dns-prefetch', $href );
		}
	}

	public static function preconnect( mixed $self, mixed $href = null, mixed $options = null ): void {
		if ( is_string( $href ) ) {
			self::hints()?->connect( 'preconnect', $href, self::options( $options, array() )['crossOrigin'] );
		}
	}

	public static function preload( mixed $self, mixed $href = null, mixed $options = null ): void {
		$as = $options instanceof Obj ? $options->get( 'as' ) : null;
		if ( is_string( $href ) && '' !== $href && is_string( $as ) && '' !== $as ) {
			self::hints()?->preload( $href, $as, self::options( $options, array( 'integrity', 'nonce', 'type', 'fetchPriority', 'referrerPolicy', 'imageSrcSet', 'imageSizes', 'media' ), $as ) );
		}
	}

	public static function preloadModule( mixed $self, mixed $href = null, mixed $options = null ): void {
		if ( ! is_string( $href ) || '' === $href ) {
			return;
		}
		$as      = $options instanceof Obj ? $options->get( 'as' ) : null;
		$as      = is_string( $as ) && 'script' !== $as ? $as : null;
		$options = $options instanceof Obj ? array( 'as' => $as ) + self::options( $options, array( 'integrity', 'nonce', 'fetchPriority' ), $as ) : array();
		self::hints()?->preload_module( $href, $options );
	}

	public static function preinit( mixed $self, mixed $href = null, mixed $options = null ): void {
		$as = $options instanceof Obj ? $options->get( 'as' ) : null;
		if ( ! is_string( $href ) || '' === $href ) {
			return;
		}
		if ( 'style' === $as ) {
			$precedence = $options->get( 'precedence' );
			self::hints()?->preinit_style( $href, is_string( $precedence ) ? $precedence : null, self::options( $options, array( 'integrity', 'fetchPriority' ) ) );
		} elseif ( 'script' === $as ) {
			self::hints()?->preinit_script( $href, self::options( $options, array( 'integrity', 'fetchPriority', 'nonce' ) ) );
		}
	}

	public static function preinitModule( mixed $self, mixed $href = null, mixed $options = null ): void {
		if ( ! is_string( $href ) || '' === $href ) {
			return;
		}
		$as = $options instanceof Obj ? $options->get( 'as' ) : null;
		if ( null === $as || Nil::Null === $as || 'script' === $as ) {
			self::hints()?->preinit_script( $href, $options instanceof Obj ? self::options( $options, array( 'integrity', 'nonce', 'fetchPriority' ) ) : array(), true );
		}
	}
}
