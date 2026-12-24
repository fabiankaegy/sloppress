<?php

declare( strict_types = 1 );

namespace WordPress\React\Flight;

use WordPress\React\Element;
use WordPress\React\JS\{Arr, BigInt, DateObj, File, FormData, Func, Interop, Json, MapObj, Nil, Obj, Promise, Rt, SetObj, Sym};
use WordPress\React\Suspend;

use function implode, is_array, is_object, is_string, str_contains, str_starts_with, trim;

/** Writes arguments of server functions into the fields of a form. `Reply` reads them. */
final class ReplyEncoder {
	/** @var list<array{0: int|string, 1: mixed}> */
	private array $parts = array();
	private int $last_id = 1;

	/** @var \WeakMap<Obj, string> */
	private \WeakMap $written;

	/** @return list<array{0: int|string, 1: mixed}> The parts with their ids. The value has the id 1. */
	public function encode( mixed $value ): array {
		$this->written = new \WeakMap();
		$this->part( 1, $value );
		return $this->parts;
	}

	private function part( int $id, mixed $value ): void {
		if ( $value instanceof Obj && isset( $this->written[ $value ] ) ) {
			$this->parts[] = array( $id, Json::quote( $this->written[ $value ] ) );
			return;
		}
		if ( $value instanceof Obj ) {
			$this->written[ $value ] = '$' . dechex( $id );
		}
		$this->parts[] = array( $id, $this->json( $value, null, '', true ) );
	}

	private function outline( string $prefix, mixed $value ): string {
		$id = ++$this->last_id;
		$this->part( $id, $value );
		return "\"$prefix" . dechex( $id ) . '"';
	}

	private function json( mixed $value, ?Obj $parent, string $name, bool $is_root = false ): string {
		if ( is_string( $value ) ) {
			return Json::quote( str_starts_with( $value, '$' ) ? "\$$value" : $value );
		}
		if ( ! is_object( $value ) || $value instanceof Nil || $value instanceof BigInt ) {
			return is_array( $value ) ? $this->json( Interop::toJs( $value ), $parent, $name ) : Request::scalar( $value );
		}
		if ( $value instanceof DateObj ) {
			return Request::date( $value );
		}
		if ( ! $value instanceof Obj || $value instanceof Element ) {
			Rt::fail( 'Error', 'Only plain objects, and a few built-ins, can be passed to Server Functions.' );
		}
		if ( ! $is_root && isset( $this->written[ $value ] ) ) {
			return Json::quote( $this->written[ $value ] );
		}
		if ( $value instanceof ServerReference ) {
			$bound  = array_combine( array( 'id', 'bound' ), array( $value->id, $value->bound ?? Nil::Null ) );
			$result = $this->outline( '$h', new Obj( $bound ) );
		} elseif ( $value instanceof Promise ) {
			$result = match ( $value->state ) {
				Promise::FULFILLED => $this->outline( '$@', $value->value ),
				Promise::REJECTED => throw Rt::throwable( $value->value ),
				Promise::PENDING => throw new Suspend( $value ),
			};
		} else {
			$result = null;
		}
		if ( null !== $result ) {
			$this->written[ $value ] = trim( $result, '"' );
			return $result;
		}
		if ( ! $is_root && $parent && isset( $this->written[ $parent ] ) && ! str_contains( $name, ':' ) ) {
			$this->written[ $value ] = $this->written[ $parent ] . ':' . $name;
		}
		if ( $value instanceof Arr ) {
			$items = array();
			foreach ( $value->items() as $index => $item ) {
				$items[] = $this->json( $item, $value, (string) $index );
			}
			return '[' . implode( ',', $items ) . ']';
		}
		if ( $value instanceof MapObj ) {
			return $this->outline( '$Q', new Arr( iterator_to_array( $value->entries(), false ) ) );
		}
		if ( $value instanceof SetObj ) {
			return $this->outline( '$W', new Arr( iterator_to_array( $value->entries(), false ) ) );
		}
		if ( $value instanceof FormData ) {
			$id = ++$this->last_id;
			foreach ( $value->entries as [ $key, $item ] ) {
				$this->parts[] = array( "_{$id}_$key", $item );
			}
			return '"$K' . dechex( $id ) . '"';
		}
		$bytes = Bytes::encode( $value );
		if ( $bytes ) {
			$this->parts[] = array( ++$this->last_id, new File( null, '', 'blob', $bytes[1] ) );
			return "\"\$$bytes[0]" . dechex( $this->last_id ) . '"';
		}
		if ( $value instanceof File ) {
			$this->parts[] = array( ++$this->last_id, $value );
			return '"$B' . dechex( $this->last_id ) . '"';
		}
		if ( $value instanceof Func ) {
			Rt::fail( 'Error', 'Client Functions cannot be passed directly to Server Functions. Only Functions passed from the Server can be passed back again.' );
		}
		if ( $value->get( Sym::wellKnown( 'iterator' )->key ) instanceof Func ) {
			return $this->json( new Arr( Rt::list( $value ) ), null, '' );
		}
		if ( ! Request::is_plain( $value ) ) {
			Rt::fail( 'Error', 'Only plain objects, and a few built-ins, can be passed to Server Functions. Classes or null prototypes are not supported.' );
		}
		$items = array();
		foreach ( $value->keys() as $key ) {
			$items[] = Json::quote( $key ) . ':' . $this->json( $value->get( $key ), $value, $key );
		}
		return '{' . implode( ',', $items ) . '}';
	}
}
