<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Arr, BigInt, Boxed, Buffer, DataViewObj, DateObj, Err, ErrorProto, File, Func, MapObj, Nil, Obj, Realm, RegExp, Rt, SetObj, Sym, TypedArray};

use function is_object;

/** Copies values, for `structuredClone()` and `postMessage()`. */
final class Copy {
	/** @var \SplObjectStorage<Obj, Obj> The copies of objects. */
	private \SplObjectStorage $copies;

	private function __construct() {
		$this->copies = new \SplObjectStorage();
	}

	/**
	 * Reads what a call wants to transfer, which is a list or an option.
	 *
	 * @return list<mixed>
	 */
	public static function transfer( mixed $options ): array {
		if ( $options instanceof Obj && ! Rt::getMethod( $options, Sym::wellKnown( 'iterator' )->key ) ) {
			$options = $options->get( 'transfer' );
		}
		return null === $options || Nil::Null === $options ? array() : Rt::list( $options );
	}

	/**
	 * Copies a value. What it transfers does not work anymore, but the copy does.
	 *
	 * @param list<mixed> $transfer
	 * @return array{0: mixed, 1: list<MessagePort>}
	 */
	public static function message( mixed $value, array $transfer = array() ): array {
		$copy = new self();
		foreach ( $transfer as $index => $object ) {
			if ( ! ( $object instanceof Buffer || $object instanceof MessagePort ) || array_search( $object, $transfer, true ) !== $index ) {
				Rt::fail( 'DataCloneError', 'Value at index ' . $index . ' could not be transferred.' );
			}
		}
		foreach ( $transfer as $object ) {
			// The content follows when the value has no mistakes.
			$copy->copies[ $object ] = $object instanceof Buffer ? new Buffer( $object->bytes, $object->max ) : $object;
		}
		foreach ( $transfer as $object ) {
			if ( $object->is_detached ) {
				Rt::fail( 'DataCloneError', 'An object is detached and could not be transferred.' );
			}
		}
		$ports = array_values( array_filter( $transfer, static fn ( Obj $object ): bool => $object instanceof MessagePort ) );
		$moved = array_map( static fn (): MessagePort => new MessagePort(), $ports );
		foreach ( $ports as $index => $port ) {
			$copy->copies[ $port ] = $moved[ $index ];
		}
		$result = $copy->copy( $value );
		foreach ( $transfer as $object ) {
			$object instanceof Buffer ? $object->detach() : $object->moveTo( $copy->copies[ $object ] );
		}
		return array( $result, $moved );
	}

	private function copy( mixed $value ): mixed {
		if ( $value instanceof Sym ) {
			Rt::fail( 'DataCloneError', "$value could not be cloned." );
		}
		if ( ! $value instanceof Obj ) {
			return $value;
		}
		if ( isset( $this->copies[ $value ] ) ) {
			return $this->copies[ $value ];
		}
		$copy                   = $this->start( $value );
		$this->copies[ $value ] = $copy;
		if ( $value instanceof MapObj ) {
			foreach ( $value->entries as [ $key, $item ] ) {
				$items[] = array( $this->copy( $key ), $this->copy( $item ) );
			}
			array_map( static fn ( array $item ) => $copy->put( ...$item ), $items ?? array() );
		} elseif ( $value instanceof SetObj ) {
			foreach ( $value->entries() as $item ) {
				$copy->put( $this->copy( $item ) );
			}
		} elseif ( $value instanceof Arr || Obj::class === $value::class ) {
			foreach ( $value->keys() as $key ) {
				if ( $value->hasOwn( $key ) ) {
					$copy->set( $key, $this->copy( $value->get( $key ) ) );
				}
			}
			if ( $value instanceof Arr ) {
				$copy->set( 'length', $value->get( 'length' ) );
			}
		} elseif ( $copy instanceof Err && ! $copy instanceof DomException && $value->hasOwn( 'cause' ) ) {
			$copy->define( 'cause', $this->copy( $value->get( 'cause' ) ), Obj::NOT_ENUMERABLE );
		}
		return $copy;
	}

	/** Creates the copy, without what could contain the object itself. */
	private function start( Obj $value ): Obj {
		return match ( true ) {
			$value instanceof Arr => new Arr( array() ),
			$value instanceof MapObj => new MapObj(),
			$value instanceof SetObj => new SetObj(),
			$value instanceof DateObj => new DateObj( $value->time ),
			$value instanceof Boxed => is_object( $value->value ) && ! $value->value instanceof BigInt ? self::refuse( $value ) : new Boxed( $value->value ),
			$value instanceof RegExp => new RegExp( $value->source, $value->flags ),
			// Its content cannot change.
			$value instanceof File => new File( $value->path, $value->type, $value->name, null === $value->path ? $value->content() : '', $value->modified ),
			$value instanceof Buffer => $value->is_detached ? Rt::fail( 'DataCloneError', 'An ArrayBuffer is detached and could not be cloned.' ) : new Buffer( $value->bytes, $value->max ),
			// Those that share a buffer still do.
			$value instanceof TypedArray, $value instanceof DataViewObj => $value->isOutside() ? self::refuse( $value ) : $value->on( $this->copy( $value->buffer ) ),
			$value instanceof DomException => new DomException( $value->message, $value->type ),
			$value instanceof Err => self::error( $value ),
			Obj::class === $value::class => new Obj(),
			default => self::refuse( $value ),
		};
	}

	private static function error( Err $value ): Err {
		$name    = Rt::str( $value->get( 'name' ) ?? 'Error' );
		$message = $value->getOwn( 'message' )[0] ?? null;
		$copy    = new Err( array(), Realm::prototype( isset( ErrorProto::TYPES[ $name ] ) && 'AggregateError' !== $name && 'SuppressedError' !== $name ? $name : 'Error' ) );
		if ( null !== $message ) {
			$copy->define( 'message', Rt::str( $message ), Obj::NOT_ENUMERABLE );
		}
		return $copy;
	}

	private static function refuse( Obj $value ): never {
		Rt::fail( 'DataCloneError', ( $value instanceof Func ? $value->name : Rt::describe( $value ) ) . ' could not be cloned.' );
	}
}
