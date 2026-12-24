<?php

declare( strict_types = 1 );

namespace WordPress\React\Flight;

use WordPress\React\JS\{Arr, FormData, Func, Json, Nil, Obj, Promise, Rt, Sym};
use WordPress\React\Suspend;

use function count, substr;

/**
 * A function that the browser can call, with the arguments that are already set by `bind()`.
 *
 * The arguments are part of the page. They are not secret, and the browser can send different ones.
 */
final class ServerReference extends Func {
	/** @var array<string, self> */
	private static array $all = array();

	/**
	 * @param string       $id    `module#export`
	 * @param \Closure     $call  Gets `this` and then the arguments.
	 * @param Promise|null $bound The arguments that come before those of the call, as an array.
	 */
	public function __construct( public readonly string $id, \Closure $call, public readonly ?Promise $bound = null ) {
		parent::__construct( $call, substr( (string) strrchr( $id, '#' ), 1 ) );
	}

	/** Makes a function available to the browser. */
	public static function register( string $id, Func $function ): self {
		return self::$all[ $id ] = new self( $id, $function->call );
	}

	/** What client components get. They can pass it to a form, but not call it while they render. */
	public static function remote( string $id, ?Promise $bound = null ): self {
		return new self(
			$id,
			static fn (): never => Rt::fail( 'Error', 'Server Functions cannot be called during initial render. This would create a fetch waterfall. Try to use a Server Component to pass data to Client Components instead.' ),
			$bound
		);
	}

	public static function find( string $id ): ?self {
		return self::$all[ $id ] ?? null;
	}

	public function get( int|string $key, mixed $receiver = null ): mixed {
		return match ( $key ) {
			'$$typeof' => Sym::for( 'react.server.reference' ),
			'$$id' => $this->id,
			'$$bound' => $this->bound?->value ?? Nil::Null,
			'$$FORM_ACTION' => new Func( fn ( mixed $self, mixed $prefix = null ): Obj => $this->fields( Rt::str( $prefix ) ) ),
			'$$IS_SIGNATURE_EQUAL' => new Func( fn ( mixed $self, mixed $id = null, mixed $count = null ): bool => $this->id === $id && count( $this->arguments() ) === $count ),
			'bind' => new Func( fn ( mixed $self, mixed $that = null, mixed ...$arguments ): self => $this->bind( $arguments ), 'bind', 1 ),
			default => parent::get( $key, $receiver ),
		};
	}

	/** @param list<mixed> $arguments */
	public function bind( array $arguments ): self {
		if ( ! $this->bound || Promise::FULFILLED === $this->bound->state ) {
			$bound = Promise::of( new Arr( array( ...$this->arguments(), ...$arguments ) ) );
		} else {
			$bound = $this->bound->then( static fn ( Arr $first ): Arr => new Arr( array( ...$first->list, ...$arguments ) ) );
		}
		$call = $this->call;
		return new self( $this->id, static fn ( mixed $self, mixed ...$rest ): mixed => $call( $self, ...$arguments, ...$rest ), $bound );
	}

	/** @return list<mixed> */
	private function arguments(): array {
		if ( ! $this->bound ) {
			return array();
		}
		return match ( $this->bound->state ) {
			Promise::FULFILLED => $this->bound->value->list,
			Promise::REJECTED => throw Rt::throwable( $this->bound->value ),
			Promise::PENDING => throw new Suspend( $this->bound ),
		};
	}

	/** Describes the fields that make a form call the function without JavaScript. */
	private function fields( string $prefix ): Obj {
		$data = null;
		if ( $this->bound ) {
			$data  = new FormData();
			$parts = new ReplyEncoder()->encode( new Arr( $this->arguments() ) );
			foreach ( array( ...$parts, array( 0, '{"id":' . Json::quote( $this->id ) . ',"bound":"$@1"}' ) ) as [ $id, $value ] ) {
				$data->entries[] = array( "\$ACTION_$prefix:$id", $value );
			}
		}
		return new Obj(
			array(
				'name'    => $data ? "\$ACTION_REF_$prefix" : "\$ACTION_ID_$this->id",
				'method'  => 'POST',
				'encType' => 'multipart/form-data',
				'data'    => $data ?? Nil::Null,
			)
		);
	}
}
