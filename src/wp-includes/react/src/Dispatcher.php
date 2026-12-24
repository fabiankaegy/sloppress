<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\JS\{Arr, Func, Obj, Promise, Rt};

/**
 * What the hooks do, which depends on what renders the component. All values are JavaScript values.
 *
 * These versions are for server components, where most hooks do not work.
 */
abstract class Dispatcher {
	/** @var list<Promise>|null What the component gave to `use()`. */
	protected ?array $thenables   = null;
	protected int $thenable_index = 0;

	/** Returns the promises that the interrupted component used, for its next attempt. */
	public function take_thenables(): ?array {
		$thenables       = $this->thenables;
		$this->thenables = null;
		return $thenables;
	}

	private static function unsupported( string $hook ): never {
		throw new \LogicException( "$hook only works in Client Components. Add the \"use client\" directive at the top of the file to use it." );
	}

	abstract public function use( mixed $usable ): mixed;

	abstract public function useId(): string;

	abstract public function useCallback( mixed $callback, mixed $dependencies ): mixed;

	abstract public function useMemo( mixed $create, mixed $dependencies = null ): mixed;

	public function useContext( Context $context ): mixed {
		self::unsupported( 'useContext' );
	}

	public function useReducer( ?\Closure $reducer, mixed $initial, mixed $init = null ): Arr {
		self::unsupported( $reducer ? 'useReducer' : 'useState' );
	}

	public function useRef( mixed $initial ): Obj {
		self::unsupported( 'useRef' );
	}

	public function useEffect( string $hook ): void {
		self::unsupported( $hook );
	}

	public function useDeferredValue( mixed $value, mixed $initial ): mixed {
		self::unsupported( 'useDeferredValue' );
	}

	public function useTransition(): Arr {
		self::unsupported( 'useTransition' );
	}

	public function useSyncExternalStore( mixed $get_server_snapshot ): mixed {
		self::unsupported( 'useSyncExternalStore' );
	}

	public function useOptimistic( mixed $value ): Arr {
		self::unsupported( 'useOptimistic' );
	}

	public function useActionState( mixed $action, mixed $initial, mixed $permalink ): Arr {
		self::unsupported( 'useActionState' );
	}

	public function useHostTransitionStatus(): Obj {
		self::unsupported( 'useFormStatus' );
	}

	public function useCacheRefresh(): Func {
		return new Func( static fn (): never => Rt::fail( 'Error', 'Refreshing the cache is not supported in Server Components.' ) );
	}

	public function useEffectEvent(): mixed {
		self::unsupported( 'useEffectEvent' );
	}
}
