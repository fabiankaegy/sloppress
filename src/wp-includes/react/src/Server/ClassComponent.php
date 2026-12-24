<?php

declare( strict_types = 1 );

namespace WordPress\React\Server;

use WordPress\React\{Context, Element};
use WordPress\React\JS\{Arr, Func, Native, Nil, Obj, Rt};

use function array_key_exists;

/** Renders components that are classes. Only what happens before the first render is relevant here. */
final class ClassComponent {
	private static ?Obj $updater = null;

	/** @var ?\WeakMap<Obj, list<array{0: mixed, 1: bool}>> The state changes from `componentWillMount()`. */
	private static ?\WeakMap $updates = null;

	public static function is( Func $type ): bool {
		return ( $type->is_class || isset( $type->props['prototype'] ) ) && Rt::truthy( $type->prototype()->get( 'isReactComponent' ) );
	}

	/** What `setState()` and similar methods call. */
	public static function updater(): Obj {
		$add = static fn ( bool $replaces ): Func => new Func(
			static function ( mixed $self, mixed $instance = null, mixed $state = null ) use ( $replaces ): void {
				if ( isset( self::$updates[ $instance ] ) ) {
					self::$updates[ $instance ][] = array( $state, $replaces );
				}
			}
		);
		return self::$updater ??= new Obj(
			array(
				'isMounted'           => new Func( static fn (): bool => false ),
				'enqueueSetState'     => $add( false ),
				'enqueueReplaceState' => $add( true ),
				'enqueueForceUpdate'  => new Func( static fn (): mixed => null ),
			)
		);
	}

	private static function props( Func $type, Element $element ): Obj {
		$defaults = $type->get( 'defaultProps' );
		if ( ! array_key_exists( 'ref', $element->props ) && ! $defaults instanceof Obj ) {
			return $element->object();
		}
		$props = $element->props;
		unset( $props['ref'] );
		if ( $defaults instanceof Obj ) {
			foreach ( Rt::merge( $defaults ) as $name => $value ) {
				$props[ $name ] ??= $value;
			}
		}
		return new Obj( $props );
	}

	/** Returns what the `render()` method of a new instance returns. */
	public static function render( Func $type, Element $element ): mixed {
		$props    = self::props( $type, $element );
		$context  = $type->get( 'contextType' );
		$context  = $context instanceof Context ? $context->value : new Obj();
		$instance = Rt::construct( $type, array( $props, $context ) );
		$state    = $instance->get( 'state' ) ?? Nil::Null;
		$instance->set( 'updater', self::updater() );
		$instance->set( 'props', $props );
		$instance->set( 'context', $context );

		$derive = $type->get( 'getDerivedStateFromProps' );
		if ( $derive instanceof Func ) {
			$partial = ( $derive->call )( $type, $props, $state );
			$state   = $partial instanceof Obj ? new Obj( Rt::merge( $state, $partial ) ) : $state;
		}
		$instance->set( 'state', $state );

		if ( ! $derive instanceof Func && ! $instance->get( 'getSnapshotBeforeUpdate' ) instanceof Func ) {
			self::mount( $instance, $props );
		}
		return Rt::invoke( $instance, 'render' );
	}

	/** Runs `componentWillMount()`, and applies the state that it sets. */
	private static function mount( Obj $instance, Obj $props ): void {
		$methods = array_filter( array( 'componentWillMount', 'UNSAFE_componentWillMount' ), static fn ( string $name ): bool => $instance->get( $name ) instanceof Func );
		if ( ! $methods ) {
			return;
		}
		$state                      = $instance->get( 'state' );
		self::$updates            ??= new \WeakMap();
		self::$updates[ $instance ] = array();
		try {
			foreach ( $methods as $name ) {
				Rt::invoke( $instance, $name );
			}
			$updates = self::$updates[ $instance ];
		} finally {
			unset( self::$updates[ $instance ] );
		}
		if ( $instance->get( 'state' ) !== $state ) {
			$updates[] = array( $instance->get( 'state' ), true );
		}
		$state = $instance->get( 'state' );
		foreach ( $updates as [ $partial, $replaces ] ) {
			$partial = $partial instanceof Func ? ( $partial->call )( $instance, $state, $props ) : $partial;
			if ( $partial instanceof Obj ) {
				$state = $replaces ? $partial : new Obj( Rt::merge( $state, $partial ) );
			}
		}
		$instance->set( 'state', $state );
	}
}
