<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use WordPress\React\{Element, Lazy};
use WordPress\React\JS\{Arr, Err, Func, JsThrow, Nil, Obj, Promise, Rt, Sym};
use WordPress\React\Server\{Hooks, RenderError};

use function implode, is_array, is_bool, preg_replace, strtr;

/** `React.Children` */
final class Children {
	public const METHODS = array(
		'map'     => 3,
		'forEach' => 3,
		'count'   => 1,
		'toArray' => 1,
		'only'    => 1,
	);

	private static function escape( string $text ): string {
		return preg_replace( '~/+~', '$0/', $text );
	}

	private static function key( mixed $node, int $index ): string {
		$key = $node instanceof Obj ? $node->get( 'key' ) : null;
		return null === $key || Nil::Null === $key ? base_convert( (string) $index, 10, 36 ) : '$' . strtr( Rt::str( $key ), array(
			'=' => '=0',
			':' => '=2',
		) );
	}

	private static function is_element( mixed $node ): bool {
		return $node instanceof Element || $node instanceof Obj && Sym::for( 'react.portal' ) === $node->get( '$$typeof' );
	}

	/**
	 * Calls a function for every child, and adds what it returns to a list.
	 *
	 * The keys of the new elements contain the position and the key of the child.
	 *
	 * @param list<mixed> $result
	 */
	private static function collect( mixed $children, array &$result, string $prefix, string $name, \Closure $callback ): int {
		while ( $children instanceof Lazy ) {
			$children = $children->read();
		}
		if ( null === $children || is_bool( $children ) ) {
			$children = Nil::Null;
		}
		if ( ! $children instanceof Obj && ! is_array( $children ) || self::is_element( $children ) ) {
			if ( $children instanceof Sym ) {
				return 0;
			}
			$child = $callback( $children );
			$name  = '' === $name ? '.' . self::key( $children, 0 ) : $name;
			if ( $child instanceof Arr ) {
				self::collect( $child, $result, self::escape( $name ) . '/', '', static fn ( mixed $node ): mixed => $node );
			} elseif ( null !== $child && Nil::Null !== $child ) {
				if ( $child instanceof Element ) {
					$is_same = null === $child->key || $children instanceof Element && $children->key === $child->key;
					$child   = new Element( $child->type, $child->props, $prefix . ( $is_same ? '' : self::escape( $child->key ) . '/' ) . $name );
				}
				$result[] = $child;
			}
			return 1;
		}
		if ( $children instanceof Func ) {
			return 0;
		}
		$is_iterable = is_array( $children ) || $children instanceof Arr || $children->get( Sym::wellKnown( 'iterator' )->key ) instanceof Func;
		if ( ! $is_iterable ) {
			if ( $children->get( 'then' ) instanceof Func ) {
				$promise = Promise::adopt( $children );
				if ( Promise::PENDING === $promise->state ) {
					throw new JsThrow( $promise );
				}
				return self::collect( Hooks::unwrap( $promise ), $result, $prefix, $name, $callback );
			}
			throw new RenderError( 'Objects are not valid as a React child (found: object with keys {' . implode( ', ', $children->keys() ) . '}). If you meant to render a collection of children, use an array instead.' );
		}
		$count = 0;
		$index = 0;
		$path  = '' === $name ? '.' : $name . ':';
		foreach ( is_array( $children ) ? $children : Rt::iterate( $children ) as $child ) {
			$count += self::collect( $child, $result, $prefix, $path . self::key( $child, $index++ ), $callback );
		}
		return $count;
	}

	public static function map( mixed $self, mixed $children = null, mixed $callback = null, mixed $context = null ): mixed {
		if ( null === $children || Nil::Null === $children ) {
			return $children;
		}
		$result = array();
		$index  = 0;
		self::collect(
			$children,
			$result,
			'',
			'',
			static function ( mixed $child ) use ( $callback, $context, &$index ): mixed {
				return Rt::call( $callback, $context, $child, $index++ );
			}
		);
		return new Arr( $result );
	}

	public static function forEach( mixed $self, mixed $children = null, mixed $callback = null, mixed $context = null ): void {
		if ( null !== $children && Nil::Null !== $children ) {
			$result = array();
			$index  = 0;
			self::collect(
				$children,
				$result,
				'',
				'',
				static function ( mixed $child ) use ( $callback, $context, &$index ): mixed {
					Rt::call( $callback, $context, $child, $index++ );
					return null;
				}
			);
		}
	}

	public static function count( mixed $self, mixed $children = null ): int {
		$result = array();
		return null === $children || Nil::Null === $children ? 0 : self::collect( $children, $result, '', '', static fn (): mixed => null );
	}

	public static function toArray( mixed $self, mixed $children = null ): Arr {
		$result = array();
		if ( null !== $children && Nil::Null !== $children ) {
			self::collect( $children, $result, '', '', static fn ( mixed $child ): mixed => $child );
		}
		return new Arr( $result );
	}

	public static function only( mixed $self, mixed $children = null ): Element {
		return $children instanceof Element ? $children : throw new JsThrow( Err::create( 'Error', 'React.Children.only expected to receive a single React element child.' ) );
	}
}
