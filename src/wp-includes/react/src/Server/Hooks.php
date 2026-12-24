<?php

declare( strict_types = 1 );

namespace WordPress\React\Server;

use WordPress\React\{Bailout, Context, Dispatcher, Suspend};
use WordPress\React\JS\{Arr, Err, Func, Nil, Obj, Promise, Rt, Sym};

use function array_key_exists, count;

/** The hooks while a component renders to HTML. */
final class Hooks extends Dispatcher {
	private const MAX_RENDERS = 25;

	/** How many bytes of memory a render can use before it collects garbage, without PHP's garbage collector. */
	private const MAX_GARBAGE = 32 * 1024 * 1024;

	/** When to collect garbage. See `pause_garbage_collector()`. */
	private static int $collect_at = PHP_INT_MAX;

	private ?Task $task      = null;
	private ?array $key_path = null;

	/** Identifies the render of a component, so that later calls of its `setState()` do nothing. */
	private int $render = 0;

	/** @var list<mixed> What each hook of the component remembers when it renders again. */
	private array $cells = array();
	private int $cell    = 0;

	/** @var array<int, list<mixed>> The actions that were dispatched during the render, by cell. */
	private array $updates = array();
	private bool $updated  = false;
	private int $renders   = 0;

	/** The number of `useId()` calls. */
	public int $ids = 0;

	/** The number of `useActionState()` calls. */
	public int $actions = 0;

	/** Which `useActionState()` has the result of the form that was submitted. */
	public int $matching_action = -1;

	/** @var list<Promise>|null */
	private ?array $thenables   = null;
	private int $thenable_index = 0;

	public function __construct( private readonly Request $request ) {}

	/**
	 * Turns off PHP's garbage collector for the rest of the request.
	 *
	 * It takes a fifth of the time that a large app needs, because it looks at everything that is still in use,
	 * again and again. Most of the garbage can stay until the end of the request.
	 */
	public static function pause_garbage_collector(): void {
		gc_disable();
		self::$collect_at = memory_get_usage() + self::MAX_GARBAGE;
	}

	/** Calls a component, again if it sets its state while it renders. */
	public function render( Task $task, array $key_path, Func|\Closure $component, mixed $props, mixed $second = null ): mixed {
		$this->task      = $task;
		$this->key_path  = $key_path;
		$this->thenables = $task->thenables;
		$task->thenables = null;
		++$this->render;
		if ( memory_get_usage() > self::$collect_at ) {
			gc_collect_cycles();
			self::$collect_at = memory_get_usage() + self::MAX_GARBAGE;
		}
		do {
			$this->cell            = 0;
			$this->ids             = 0;
			$this->actions         = 0;
			$this->matching_action = -1;
			$this->thenable_index  = 0;
			$this->updated         = false;
			$result                = $component instanceof Func ? ( $component->call )( null, $props, $second ) : $component( $props );
		} while ( $this->updated && ++$this->renders );
		$this->reset();
		return $result;
	}

	public function reset(): void {
		$this->task     = null;
		$this->key_path = null;
		if ( $this->cells ) {
			$this->cells   = array();
			$this->updates = array();
			$this->renders = 0;
		}
	}

	/** Returns the promises that the interrupted component used, for its next attempt. */
	public function take_thenables(): ?array {
		$thenables       = $this->thenables;
		$this->thenables = null;
		return $thenables;
	}

	private function check(): void {
		if ( ! $this->task ) {
			throw new RenderError( "Invalid hook call. Hooks can only be called inside of the body of a function component. This could happen for one of the following reasons:\n1. You might have mismatching versions of React and the renderer (such as React DOM)\n2. You might be breaking the Rules of Hooks\n3. You might have more than one copy of React in the same app\nSee https://react.dev/link/invalid-hook-call for tips about how to debug and fix this problem." );
		}
	}

	/** Moves to the next hook. Returns whether it ran before. */
	private function next(): bool {
		$this->check();
		if ( $this->cell++ < count( $this->cells ) ) {
			return true;
		}
		if ( $this->renders ) {
			throw new RenderError( 'Rendered more hooks than during the previous render' );
		}
		return false;
	}

	public function useContext( Context $context ): mixed {
		$this->check();
		return $context->value;
	}

	public function use( mixed $usable ): mixed {
		if ( $usable instanceof Context ) {
			return $usable->value;
		}
		if ( $usable instanceof Promise || $usable instanceof Obj && $usable->get( 'then' ) instanceof Func ) {
			$this->thenables ??= array();
			$promise           = $this->thenables[ $this->thenable_index++ ] ??= Promise::adopt( $usable );
			return self::unwrap( $promise );
		}
		if ( $usable instanceof Obj && Sym::for( 'react.recoverable' ) === $usable->get( '$$typeof' ) ) {
			throw self::bailout( $usable );
		}
		throw new RenderError( 'An unsupported type was passed to use(): ' . Rt::display( $usable ) );
	}

	/** Returns the value of a promise, or interrupts the component until there is one. */
	public static function unwrap( Promise $promise ): mixed {
		return match ( $promise->state ) {
			Promise::FULFILLED => $promise->value,
			Promise::REJECTED => throw Rt::throwable( $promise->value ),
			Promise::PENDING => throw new Suspend( $promise ),
		};
	}

	public static function bailout( Obj $recoverable ): Bailout {
		$reason = $recoverable->get( '_reason' );
		if ( $reason instanceof Func ) {
			try {
				$reason = Rt::call( $reason );
			} catch ( \Throwable ) {
				$reason = 'The reason for browser-only rendering could not be determined because its initializer threw.';
			}
		}
		return new Bailout( $reason instanceof Err ? Rt::throwable( $reason ) : $reason );
	}

	public function useReducer( ?\Closure $reducer, mixed $initial, mixed $init = null ): Arr {
		if ( $this->next() ) {
			$cell = $this->cell - 1;
			if ( isset( $this->updates[ $cell ] ) ) {
				$actions = $this->updates[ $cell ];
				unset( $this->updates[ $cell ] );
				$state = $this->cells[ $cell ]->list[0];
				foreach ( $actions as $action ) {
					$state = $reducer ? $reducer( $state, $action ) : ( $action instanceof Func ? ( $action->call )( null, $state ) : $action );
				}
				$this->cells[ $cell ] = new Arr( array( $state, $this->cells[ $cell ]->list[1] ) );
			}
			return $this->cells[ $cell ];
		}
		$cell = $this->cell - 1;
		if ( $reducer ) {
			$state = $init instanceof Func ? ( $init->call )( null, $initial ) : $initial;
		} else {
			$state = $initial instanceof Func ? ( $initial->call )( null ) : $initial;
		}
		$render   = $this->render;
		$dispatch = new Func(
			function ( mixed $self, mixed $action = null ) use ( $render, $cell ): void {
				if ( $this->renders >= self::MAX_RENDERS ) {
					throw new RenderError( 'Too many re-renders. React limits the number of renders to prevent an infinite loop.' );
				}
				if ( $this->task && $render === $this->render ) {
					$this->updates[ $cell ][] = $action;
					$this->updated            = true;
				}
			}
		);
		return $this->cells[ $cell ] = new Arr( array( $state, $dispatch ) );
	}

	public function useCallback( mixed $callback, mixed $dependencies ): mixed {
		$cell = $this->next() ? $this->cells[ $this->cell - 1 ] : null;
		if ( $cell && self::is_unchanged( $cell[1], $dependencies ) ) {
			return $cell[0];
		}
		$this->cells[ $this->cell - 1 ] = array( $callback, $dependencies );
		return $callback;
	}

	private static function is_unchanged( mixed $before, mixed $dependencies ): bool {
		if ( ! $before instanceof Arr || ! $dependencies instanceof Arr ) {
			return false;
		}
		foreach ( $dependencies->list as $index => $value ) {
			if ( array_key_exists( $index, $before->list ) && ! Rt::is( $value, $before->list[ $index ] ) ) {
				return false;
			}
		}
		return true;
	}

	public function useMemo( mixed $create, mixed $dependencies = null ): mixed {
		$cell = $this->next() ? $this->cells[ $this->cell - 1 ] : null;
		if ( $cell && self::is_unchanged( $cell[1], $dependencies ) ) {
			return $cell[0];
		}
		$index                 = $this->cell - 1;
		$this->cells[ $index ] = null;
		$value                 = Rt::call( $create );
		$this->cells[ $index ] = array( $value, $dependencies );
		return $value;
	}

	public function useRef( mixed $initial ): Obj {
		return $this->next() ? $this->cells[ $this->cell - 1 ] : ( $this->cells[] = new Obj( array( 'current' => $initial ) ) );
	}

	public function useEffect( string $hook ): void {}

	public function useDeferredValue( mixed $value, mixed $initial ): mixed {
		$this->check();
		return $initial ?? $value;
	}

	private static function refuse( string $message ): Func {
		return new Func( static fn (): mixed => throw new RenderError( $message ) );
	}

	public function useCacheRefresh(): Func {
		return self::refuse( 'Cache cannot be refreshed during server rendering.' );
	}

	public function useTransition(): Arr {
		$this->check();
		return new Arr( array( false, self::refuse( 'startTransition cannot be called during server rendering.' ) ) );
	}

	public function useId(): string {
		$this->check();
		$local = $this->ids++;
		return $this->request->id( $this->task->tree, $local );
	}

	public function useSyncExternalStore( mixed $get_server_snapshot ): mixed {
		if ( null === $get_server_snapshot ) {
			throw new RenderError( 'Missing getServerSnapshot, which is required for server-rendered content. Will revert to client rendering.' );
		}
		return Rt::call( $get_server_snapshot );
	}

	public function useOptimistic( mixed $value ): Arr {
		$this->check();
		return new Arr( array( $value, self::refuse( 'Cannot update optimistic state while rendering.' ) ) );
	}

	public function useHostTransitionStatus(): Obj {
		$this->check();
		return new Obj(
			array(
				'pending' => false,
				'data'    => Nil::Null,
				'method'  => Nil::Null,
				'action'  => Nil::Null,
			)
		);
	}

	public function useEffectEvent(): mixed {
		return self::refuse( "A function wrapped in useEffectEvent can't be called during rendering." );
	}

	/** Identifies a `useActionState()`, to find the one whose form was submitted. */
	private static function action_key( mixed $permalink, ?array $key_path, int $index ): string {
		if ( null !== $permalink ) {
			return 'p' . Rt::str( $permalink );
		}
		$path = array( $index );
		for ( ; $key_path; $key_path = $key_path[0] ) {
			$path[] = array( Request::name( $key_path[1] ), $key_path[2] );
		}
		return 'k' . md5( json_encode( $path, JSON_INVALID_UTF8_SUBSTITUTE ) );
	}

	public function useActionState( mixed $action, mixed $initial, mixed $permalink ): Arr {
		$this->check();
		$index    = $this->actions++;
		$key_path = $this->key_path;
		$state    = $initial;
		$key      = null;
		if ( Rt::get( $action, '$$FORM_ACTION' ) instanceof Func ) {
			$submitted = $this->request->form_state;
			$is_equal  = Rt::get( $action, '$$IS_SIGNATURE_EQUAL' );
			if ( $submitted && $is_equal instanceof Func && Rt::truthy( ( $is_equal->call )( $action, $submitted[2], $submitted[3] ) ) ) {
				$key = self::action_key( $permalink, $key_path, $index );
				if ( $key === $submitted[1] ) {
					$this->matching_action = $index;
					$state                 = $submitted[0];
				}
			}
		}
		$bound       = Rt::invoke( $action, 'bind', Nil::Null, $state );
		$dispatch    = new Func(
			static function ( mixed $self, mixed $payload = null ) use ( $bound ): void {
				Rt::call( $bound, null, $payload );
			}
		);
		$form_action = Rt::get( $bound, '$$FORM_ACTION' );
		if ( $form_action instanceof Func ) {
			$dispatch->set(
				'$$FORM_ACTION',
				new Func(
					static function ( mixed $self, mixed $prefix = null ) use ( $form_action, $bound, $permalink, $key, $key_path, $index ): mixed {
						$fields = ( $form_action->call )( $bound, $prefix );
						if ( null !== $permalink ) {
							$fields->set( 'action', Rt::str( $permalink ) );
						}
						$data = $fields->get( 'data' );
						if ( $data instanceof Obj ) {
							Rt::invoke( $data, 'append', '$ACTION_KEY', $key ?? self::action_key( $permalink, $key_path, $index ) );
						}
						return $fields;
					}
				)
			);
		}
		return new Arr( array( $state, $dispatch, false ) );
	}
}
