<?php

declare( strict_types = 1 );

namespace WordPress\React\Flight;

use WordPress\React\{Context, Dispatcher};
use WordPress\React\JS\{Func, Obj, Promise, Rt};
use WordPress\React\Server\Hooks as ClientHooks;
use WordPress\React\Server\TreeContext;

/** The hooks that work in server components. */
final class Hooks extends Dispatcher {
	/** The attributes of the block that the current component is in, for `useAttributes()`. */
	public ?Obj $attributes = null;

	private int $next_id = 1;

	/** @var list<Promise>|null */
	private ?array $thenables   = null;
	private int $thenable_index = 0;

	public function __construct( private readonly string $prefix ) {}

	/** Prepares for a component. An interrupted one gets the promises that it used before. */
	public function start( ?array $thenables ): void {
		$this->thenables      = $thenables;
		$this->thenable_index = 0;
	}

	/** Returns the promises that the interrupted component used, for its next attempt. */
	public function take_thenables(): ?array {
		$thenables       = $this->thenables;
		$this->thenables = null;
		return $thenables;
	}

	public function use( mixed $usable ): mixed {
		if ( $usable instanceof Context ) {
			$this->useContext( $usable );
		}
		if ( $usable instanceof ClientReference ) {
			Rt::fail( 'Error', 'Cannot use() an already resolved Client Reference.' );
		}
		if ( $usable instanceof Obj && $usable->get( 'then' ) instanceof Func ) {
			$this->thenables ??= array();
			return ClientHooks::unwrap( $this->thenables[ $this->thenable_index++ ] ??= Promise::adopt( $usable ) );
		}
		Rt::fail( 'Error', 'An unsupported type was passed to use(): ' . Rt::display( $usable ) );
	}

	public function useContext( Context $context ): never {
		Rt::fail( 'Error', 'Cannot read a Client Context from a Server Component.' );
	}

	public function useId(): string {
		return "_{$this->prefix}S_" . TreeContext::base32( $this->next_id++ ) . '_';
	}

	public function useMemo( mixed $create, mixed $dependencies = null ): mixed {
		return Rt::call( $create );
	}
}
