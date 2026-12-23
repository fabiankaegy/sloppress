<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use WordPress\React\{Context, Dispatcher, Element, ForwardRef, Lazy, Memo};
use WordPress\React\JS\{Arr, Err, Func, Interop, JsThrow, MapObj, Native, Nil, Obj, Promise, Rt, Sym};
use WordPress\React\Server\{ClassComponent, RenderError, Runtime};

/** The exports of the module `react`. The first argument of each function is `this`. */
final class React {
	public const METHODS = array(
		'addTransitionType'    => 1,
		'cache'                => 1,
		'cacheSignal'          => 0,
		'cloneElement'         => 3,
		'createContext'        => 1,
		'createElement'        => 3,
		'createRef'            => 0,
		'forwardRef'           => 1,
		'isValidElement'       => 1,
		'lazy'                 => 1,
		'memo'                 => 2,
		'startTransition'      => 1,
		'use'                  => 1,
		'useActionState'       => 3,
		'useCallback'          => 2,
		'useContext'           => 1,
		'useDebugValue'        => 0,
		'useDeferredValue'     => 2,
		'useEffect'            => 2,
		'useEffectEvent'       => 1,
		'useId'                => 0,
		'useImperativeHandle'  => 3,
		'useInsertionEffect'   => 2,
		'useLayoutEffect'      => 2,
		'useMemo'              => 2,
		'useOptimistic'        => 2,
		'useReducer'           => 3,
		'useRef'               => 1,
		'useState'             => 1,
		'useSyncExternalStore' => 3,
		'useTransition'        => 0,
	);

	/** What the hooks do. It is only set while something renders. */
	public static ?Dispatcher $dispatcher = null;

	public static function constants(): array {
		$component = self::component( new Obj( array( 'isReactComponent' => new Obj() ) ) );
		foreach ( array(
			'setState'    => 'enqueueSetState',
			'forceUpdate' => 'enqueueForceUpdate',
		) as $name => $method ) {
			$component->prototype()->define(
				$name,
				new Func( static fn ( mixed $self, mixed ...$arguments ): mixed => Rt::invoke( Rt::get( $self, 'updater' ), $method, $self, ...$arguments ), $name, 2 )
			);
		}
		$pure = self::component( new Obj( array( 'isPureReactComponent' => true ), $component->prototype() ) );
		return array(
			'Activity'           => Sym::for( 'react.activity' ),
			'Children'           => new Native( Children::class, Children::METHODS ),
			'Component'          => $component,
			'Fragment'           => Sym::for( 'react.fragment' ),
			'Profiler'           => Sym::for( 'react.profiler' ),
			'PureComponent'      => $pure,
			'StrictMode'         => Sym::for( 'react.strict_mode' ),
			'Suspense'           => Sym::for( 'react.suspense' ),
			'ViewTransition'     => Sym::for( 'react.view_transition' ),
			'__COMPILER_RUNTIME' => new Obj( array( 'c' => new Func( self::compilerCache( ... ), 'c', 1 ) ) ),
			'version'            => Runtime::VERSION,
		);
	}

	private static function component( Obj $prototype ): Func {
		$init  = static function ( Obj $self, mixed $props = null, mixed $context = null, mixed $updater = null ): void {
			$self->set( 'props', $props );
			$self->set( 'context', $context );
			$self->set( 'refs', new Obj() );
			$self->set( 'updater', $updater ?? ClassComponent::updater() );
		};
		$class = new Func(
			$init,
			isset( $prototype->props['isPureReactComponent'] ) ? 'PureComponent' : 'Component',
			3,
			static function ( Obj $target, mixed ...$arguments ) use ( $init ): Obj {
				$self = new Obj( array(), Rt::targetPrototype( $target ) );
				$init( $self, ...$arguments );
				return $self;
			}
		);
		$prototype->define( 'constructor', $class, Obj::NOT_ENUMERABLE );
		$class->props['prototype'] = $prototype;
		return $class;
	}

	/** The values that components from the React Compiler remember. Nothing renders twice here. */
	private static function compilerCache( mixed $self, mixed $size = null ): Arr {
		return new Arr( array_fill( 0, Rt::int( $size ), Sym::for( 'react.memo_cache_sentinel' ) ) );
	}

	private static function hooks(): Dispatcher {
		return self::$dispatcher ?? throw new RenderError( 'Invalid hook call. Hooks can only be called inside of the body of a function component. See https://react.dev/link/invalid-hook-call for tips about how to debug and fix this problem.' );
	}

	private static function error( string $message ): JsThrow {
		return new JsThrow( Err::create( 'Error', $message ) );
	}

	// Elements.

	/** @param array<int|string, mixed> $props */
	private static function apply( array $props, mixed $config, bool $is_clone ): array {
		if ( $config instanceof Obj ) {
			$config = Rt::merge( $config );
			unset( $config['key'], $config['__self'], $config['__source'] );
			if ( $is_clone && ! isset( $config['ref'] ) ) {
				unset( $config['ref'] );
			}
			$props = $props ? array_replace( $props, $config ) : $config;
		}
		return $props;
	}

	public static function createElement( mixed $self, mixed $type = null, mixed $config = null, mixed ...$children ): Element {
		$props = self::apply( array(), $config, false );
		if ( $children ) {
			$props['children'] = 1 === count( $children ) ? $children[0] : new Arr( $children );
		}
		$defaults = $type instanceof Obj ? $type->get( 'defaultProps' ) : null;
		if ( $defaults instanceof Obj ) {
			foreach ( Rt::merge( $defaults ) as $name => $value ) {
				$props[ $name ] ??= $value;
			}
		}
		return new Element( $type, $props, Element::key( $config instanceof Obj ? $config->get( 'key' ) : null ) );
	}

	public static function cloneElement( mixed $self, mixed $element = null, mixed $config = null, mixed ...$children ): Element {
		if ( ! $element instanceof Element ) {
			throw self::error( 'The argument must be a React element, but you passed ' . Rt::display( $element ) . '.' );
		}
		$props = self::apply( $element->props, $config, true );
		if ( $children ) {
			$props['children'] = 1 === count( $children ) ? $children[0] : new Arr( $children );
		}
		return new Element( $element->type, $props, Element::key( $config instanceof Obj ? $config->get( 'key' ) : null ) ?? $element->key );
	}

	public static function isValidElement( mixed $self, mixed $value = null ): bool {
		return $value instanceof Element;
	}

	public static function createContext( mixed $self, mixed $value = null ): Context {
		return new Context( $value );
	}

	public static function createRef(): Obj {
		return new Obj( array( 'current' => Nil::Null ) );
	}

	public static function forwardRef( mixed $self, mixed $render = null ): ForwardRef {
		return new ForwardRef( $render );
	}

	public static function memo( mixed $self, mixed $type = null, mixed $compare = null ): Memo {
		return new Memo( $type, $compare );
	}

	public static function lazy( mixed $self, mixed $load = null ): Lazy {
		return new Lazy( static fn (): mixed => Rt::call( $load ) );
	}

	// Functions that are not hooks.

	/** Remembers the results of a function while one request renders server components. */
	public static function cache( mixed $self, mixed $function = null ): Func {
		$identity = new \stdClass();
		return new Func(
			static function ( mixed $self, mixed ...$arguments ) use ( $function, $identity ): mixed {
				$cache = Promise::$context?->cache;
				if ( ! $cache ) {
					return Rt::call( $function, null, ...$arguments );
				}
				$cache[ $identity ] ??= new \ArrayObject();
				$key                  = serialize( array_map( MapObj::hash( ... ), $arguments ) );
				$entry                = $cache[ $identity ][ $key ] ?? null;
				if ( ! $entry ) {
					try {
						$entry = array( Rt::call( $function, null, ...$arguments ), null, $arguments );
					} catch ( \Throwable $error ) {
						$entry = array( null, $error, $arguments );
					}
					$cache[ $identity ][ $key ] = $entry;
				}
				return $entry[1] ? throw $entry[1] : $entry[0];
			}
		);
	}

	/** Returns nothing, because requests end when the process does. */
	public static function cacheSignal(): Nil {
		return Nil::Null;
	}

	public static function startTransition( mixed $self, mixed $scope = null ): void {
		Rt::call( $scope );
	}

	public static function addTransitionType(): void {}

	// Hooks.

	public static function use( mixed $self, mixed $usable = null ): mixed {
		return self::hooks()->use( $usable );
	}

	public static function useActionState( mixed $self, mixed $action = null, mixed $initial = null, mixed $permalink = null ): Arr {
		return self::hooks()->useActionState( $action, $initial, $permalink );
	}

	public static function useCallback( mixed $self, mixed $callback = null, mixed $dependencies = null ): mixed {
		return self::hooks()->useMemo( new Func( static fn (): mixed => $callback ), $dependencies );
	}

	public static function useContext( mixed $self, mixed $context = null ): mixed {
		return self::hooks()->useContext( $context instanceof Context ? $context : throw self::error( 'useContext() needs a context, but got ' . Rt::display( $context ) . '.' ) );
	}

	public static function useDebugValue(): void {}

	public static function useDeferredValue( mixed $self, mixed $value = null, mixed $initial = null ): mixed {
		return self::hooks()->useDeferredValue( $value, $initial );
	}

	public static function useEffect(): void {
		self::hooks()->useEffect( 'useEffect' );
	}

	public static function useEffectEvent(): mixed {
		return self::hooks()->useEffectEvent();
	}

	public static function useId(): string {
		return self::hooks()->useId();
	}

	public static function useImperativeHandle(): void {
		self::hooks()->useEffect( 'useImperativeHandle' );
	}

	public static function useInsertionEffect(): void {
		self::hooks()->useEffect( 'useInsertionEffect' );
	}

	public static function useLayoutEffect(): void {
		self::hooks()->useEffect( 'useLayoutEffect' );
	}

	public static function useMemo( mixed $self, mixed $create = null, mixed $dependencies = null ): mixed {
		return self::hooks()->useMemo( $create, $dependencies );
	}

	public static function useOptimistic( mixed $self, mixed $value = null ): Arr {
		return self::hooks()->useOptimistic( $value );
	}

	public static function useReducer( mixed $self, mixed $reducer = null, mixed $initial = null, mixed $init = null ): Arr {
		return self::hooks()->useReducer( static fn ( mixed $state, mixed $action ): mixed => Rt::call( $reducer, null, $state, $action ), $initial, $init );
	}

	public static function useRef( mixed $self, mixed $initial = null ): Obj {
		return self::hooks()->useRef( $initial );
	}

	public static function useState( mixed $self, mixed $initial = null ): Arr {
		return self::hooks()->useReducer( null, $initial );
	}

	public static function useSyncExternalStore( mixed $self, mixed $subscribe = null, mixed $get_snapshot = null, mixed $get_server_snapshot = null ): mixed {
		return self::hooks()->useSyncExternalStore( $get_server_snapshot );
	}

	public static function useTransition(): Arr {
		return self::hooks()->useTransition();
	}
}
