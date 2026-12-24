<?php
// This file is generated. Do not edit it.

namespace WordPress\React\Compiled;

use WordPress\React\{Element, Modules};
use WordPress\React\JS\{Accessor, Arr, ArrayProto, AsyncGen, BigInt, Func, Gen, Json, MathApi, Nil, NumberProto, Obj, ObjectApi, Promise, Realm, RegExp, Rt, StringProto, Sym};

final class Module_e279dea0e91d2b1a {
	public static $List = null;
	public static $Even = null;
	public static $Later = null;
	public static $log = null;
	public static $attempt = null;
	public static $later = null;
	public static $hoisted = null;
	public static $readLater = null;
	public static $value = null;
	public static $count = null;
	public static $next = null;
	public static $copy = null;
	public static $object = null;
	public static $frozen = null;
	public static $holes = null;
	public static $closing = null;
	public static $first = null;
	public static $second = null;
	public static $numbers = null;
	public static $generator = null;
	public static $amount = null;
	public static $sticky = null;
	public static $Old = null;
	public static $bound = null;
	public static $proxy = null;
	public static $map = null;
	public static $promise = null;
	public static $resolve = null;

	public static function init(): Obj {
		self::$hoisted = new Func( self::hoisted( ... ), 'hoisted', 0 );
		self::$numbers = Rt::generator( static function ( $_this = null ) {
			try {
				$received = ( yield 1 );
				self::log( null, 'received', $received );
				( yield from Gen::delegate( new Arr( array( 2, 3 ) ) ) );
				return 4;
			} finally {
				self::log( null, 'finally' );
			}
		}, 'numbers', 0 );
		self::$Old = new Func( self::Old( ... ), 'Old', 1 );
		self::$log = new Func( self::log( ... ), 'log', 0, is_arrow: true );
		self::$attempt = new Func( self::attempt( ... ), 'attempt', 1, is_arrow: true );
		self::log( null, self::hoisted( null ) );
		self::$later = 'later';
		self::$readLater = new Func( self::readLater( ... ), 'readLater', 0, is_arrow: true );
		self::$value = 1;
		++self::$value;
		self::log( null, self::readLater( null ) );
		self::$count = 0;
		self::$next = new Func( self::next( ... ), 'next', 0, is_arrow: true );
		self::log( null, Rt::call( new Func( static function ( $_ = null, ...$all ) {
			$all = new Arr( $all );
			return $all;
		}, '', 0, is_arrow: true ), null, self::next( null ), ...Rt::list( new Arr( array( self::next( null ), self::next( null ) ) ) ), ...array( self::next( null ) ), ...Rt::list( new Arr() ), ...array( self::$count ) ), MathApi::max( null, ...Rt::list( new Arr( array( 1, 5 ) ) ), ...array( 3 ) ) );
		self::$copy = new Obj( Rt::merge( Modules::get( 'react' ) ) );
		self::log( null, Rt::typeof( Rt::get( self::$copy, 'useState' ) ), ( Rt::same( Rt::get( self::$copy, 'createElement' ), Rt::get( Modules::get( 'react' ), 'createElement' ) ) ), Rt::in( 'useId', Modules::get( 'react' ) ), Rt::invoke( ObjectApi::keys( null, self::$copy ), 'includes', 'memo' ) );
		self::$object = ObjectApi::create( null, new Obj( array( 'inherited' => 1 ) ), new Obj( array(
			'hidden' => new Obj( array( 'value' => 2 ) ),
			'shown' => new Obj( array( 'value' => 3, 'enumerable' => true, 'writable' => true ) ),
		) ) );
		ObjectApi::defineProperty( null, self::$object, 'computed', new Obj( array(
			'get' => new Func( static function ( $_ = null ) {
				return 4;
			}, 'get', 0, is_arrow: true ),
			'enumerable' => true,
			'configurable' => true,
		) ) );
		self::log( null, self::$object, ObjectApi::getOwnPropertyNames( null, self::$object ), ObjectApi::getOwnPropertyDescriptor( null, self::$object, 'hidden' ), Rt::in( 'inherited', self::$object ), ObjectApi::hasOwn( null, self::$object, 'inherited' ) );
		self::log( null, self::attempt( null, new Func( static function ( $_ = null ) {
			return Rt::set( self::$object, 'hidden', 5 );
		}, '', 0, is_arrow: true ) ), self::attempt( null, new Func( static function ( $_ = null ) {
			return Rt::set( self::$object, 'computed', 5 );
		}, '', 0, is_arrow: true ) ), self::attempt( null, new Func( static function ( $_ = null ) {
			return Rt::delete( self::$object, 'hidden' );
		}, '', 0, is_arrow: true ) ), Rt::invoke( Realm::read( 'Reflect' ), 'set', self::$object, 'hidden', 5 ), Rt::invoke( Realm::read( 'Reflect' ), 'deleteProperty', self::$object, 'computed' ) );
		self::$frozen = ObjectApi::freeze( null, new Obj( array( 'list' => new Arr( array( 1 ) ) ) ) );
		Rt::invoke( Rt::get( self::$frozen, 'list' ), 'push', 2 );
		self::log( null, self::$frozen, self::attempt( null, new Func( static function ( $_ = null ) {
			return Rt::set( self::$frozen, 'other', 1 );
		}, '', 0, is_arrow: true ) ), ObjectApi::isFrozen( null, self::$frozen ), Rt::invoke( Rt::invoke( Realm::read( 'Reflect' ), 'ownKeys', new Obj( array(
			'b' => 1,
			'2' => 1,
			'a' => 1,
			'1' => 1,
			Rt::key( Rt::get( Realm::read( 'Symbol' ), 'iterator' ) ) => 1,
		) ) ), 'map', Realm::read( 'String' ) ) );
		self::$holes = Arr::sparse( array( 0 => 1, 2 => 3 ), 3 );
		Rt::set( self::$holes, 'length', 5 );
		self::log( null, Rt::get( self::$holes, 'length' ), Rt::in( 1, self::$holes ), Rt::get( Rt::invoke( self::$holes, 'map', new Func( static function ( $_ = null, $x = null ) {
			return Rt::mul( $x, 2 );
		}, '', 1, is_arrow: true ) ), 'length' ), Rt::invoke( self::$holes, 'flat' ), ObjectApi::keys( null, self::$holes ), Rt::invoke( new Arr( array( ...Rt::list( self::$holes ) ) ), 'map', Realm::read( 'String' ) ) );
		self::log( null, Rt::invoke( Rt::get( Rt::get( Realm::read( 'Array' ), 'prototype' ), 'map' ), 'call', 'abc', new Func( static function ( $_ = null, $x_2 = null ) {
			return Rt::add( $x_2, $x_2 );
		}, '', 1, is_arrow: true ) ), Rt::invoke( ArrayProto::from( null, new Obj( array( 'length' => 3, '1' => 'b' ) ) ), 'map', Realm::read( 'String' ) ), Rt::invoke( Rt::get( Rt::get( Realm::read( 'Array' ), 'prototype' ), 'push' ), 'call', new Obj( array( 'length' => 1 ) ), 'x' ) );
		self::$List = ( static function () {
			$_parent_ = Realm::read( 'Array' );
			$_class_ = Rt::defineClass( 'List', 0, $_parent_, true );
			$_proto_ = $_class_->props['prototype'];
			Rt::method( $_proto_,'last', new Func( static function ( $_this = null ) {
				return Rt::invoke( $_this, 'at', -1 );
			}, 'last', 0, is_arrow: true ) );
			$_fields_ = null;
			$_class_->construct = static function ( $target, ...$arguments ) use ( $_parent_, $_fields_ ) {
				$_this = Rt::construct( $_parent_, $arguments, $target );
				if ( $_fields_ ) {
					$_fields_( $_this );
				}
				return $_this;
			};
			return $_class_;
		} )();
		self::log( null, Rt::instanceof( Rt::invoke( Rt::invoke( self::$List, 'from', new Arr( array( 1, 2, 3 ) ) ), 'filter', new Func( static function ( $_ = null, $x_3 = null ) {
			return Rt::gt( $x_3, 1 );
		}, '', 1, is_arrow: true ) ), self::$List ), Rt::invoke( Rt::invoke( Rt::construct( self::$List, array( 1, 2, 3 ) ), 'map', new Func( static function ( $_ = null, $x_4 = null ) {
			return Rt::mul( $x_4, 2 );
		}, '', 1, is_arrow: true ) ), 'last' ), ArrayProto::isArray( null, Rt::construct( self::$List ) ) );
		self::$closing = new Func( self::closing( ... ), 'closing', 1, is_arrow: true );
		foreach ( Rt::each( self::closing( null, 'break' ) ) as $item ) {
			self::log( null, $item );
			break;
		}
		$_2 = Rt::take( self::closing( null, 'pattern' ), 2 );
		self::$first = $_2[0] ?? null;
		self::$second = $_2[1] ?? null;
		self::log( null, self::$first, self::$second );
		self::$generator = ( self::$numbers->call )( null );
		self::log( null, Rt::invoke( self::$generator, 'next' ), Rt::invoke( self::$generator, 'next', 'a' ), Rt::invoke( self::$generator, 'return', 'b' ), Rt::invoke( self::$generator, 'next' ), new Arr( array( ...Rt::list( ( self::$numbers->call )( null ) ) ) ) );
		self::log( null, Rt::invoke( Rt::invoke( Rt::invoke( Rt::invoke( ( self::$numbers->call )( null ), 'map', new Func( static function ( $_ = null, $x_6 = null ) {
			return Rt::mul( $x_6, 2 );
		}, '', 1, is_arrow: true ) ), 'filter', new Func( static function ( $_ = null, $x_5 = null ) {
			return Rt::gt( $x_5, 2 );
		}, '', 1, is_arrow: true ) ), 'take', 1 ), 'toArray' ), Rt::invoke( Rt::invoke( Realm::read( 'Iterator' ), 'from', new Arr( array( 1, 2 ) ) ), 'some', new Func( static function ( $_ = null, $x_7 = null ) {
			return ( Rt::same( $x_7, 2 ) );
		}, '', 1, is_arrow: true ) ) );
		self::$amount = new Obj( array(
			Rt::key( Rt::get( Realm::read( 'Symbol' ), 'toPrimitive' ) ) => new Func( static function ( $_ = null, $hint = null ) {
				return ( ( ( ( $hint ) === ( 'number' ) ) ) ? 42 : $hint );
			}, '', 1, is_arrow: true ),
		) );
		self::$Even = ( static function () {
			$_parent__2 = null;
			$_class__2 = Rt::defineClass( 'Even', 0, $_parent__2, false );
			$_proto__2 = $_class__2->props['prototype'];
			Rt::method( $_class__2,Rt::key( Rt::get( Realm::read( 'Symbol' ), 'hasInstance' ) ), new Func( static function ( $_this = null, $x_8 = null ) {
				return ( Rt::same( Rt::mod( $x_8, 2 ), 0 ) );
			}, '', 1, is_arrow: true ) );
			Rt::accessor( $_proto__2, Rt::key( Rt::get( Realm::read( 'Symbol' ), 'toStringTag' ) ), new Func( static function ( $_this = null ) {
				return 'Even';
			}, '', 0, is_arrow: true ), null, Obj::NOT_ENUMERABLE );
			$_fields__2 = null;
			$_class__2->construct = static function ( $target, ...$arguments ) use ( $_parent__2, $_fields__2 ) {
				$_this = new Obj( array(), Rt::targetPrototype( $target ) );
				if ( $_fields__2 ) {
					$_fields__2( $_this );
				}
				return $_this;
			};
			return $_class__2;
		} )();
		self::log( null, Rt::num( self::$amount ), Rt::str( self::$amount ), Rt::add( self::$amount, '' ), Rt::instanceof( 2, self::$Even ), Rt::instanceof( 3, self::$Even ), Rt::invoke( Rt::get( Rt::get( Realm::read( 'Object' ), 'prototype' ), 'toString' ), 'call', Rt::construct( self::$Even ) ), Rt::invoke( Rt::get( Rt::get( Realm::read( 'Object' ), 'prototype' ), 'toString' ), 'call', Nil::Null ) );
		self::log( null, Rt::invoke( '2026-12-24', 'replace', new RegExp( '(?<year>\\d+)-(?<month>\\d+)-(?<day>\\d+)', '' ), '$<day>.$<month>.$<year> $& $1' ), Rt::invoke( 'a1b22', 'replace', new RegExp( '\\d+', 'g' ), new Func( static function ( $_ = null, $match = null, $index = null ) {
			return ( '[' . Rt::str( $match ) . '@' . Rt::str( $index ) . ']' );
		}, '', 2, is_arrow: true ) ) );
		self::log( null, Rt::invoke( new Arr( array( ...Rt::list( Rt::invoke( 'x1y2', 'matchAll', new RegExp( '([a-z])(\\d)', 'g' ) ) ) ) ), 'map', new Func( static function ( $_ = null, $match_2 = null ) {
			return new Arr( array( Rt::get( $match_2, 'index' ), ...Rt::list( $match_2 ) ) );
		}, '', 1, is_arrow: true ) ), Rt::get( Rt::invoke( '$10 €20', 'match', new RegExp( '(?<=€)\\d+', '' ) ), 0 ), Rt::invoke( 'a, b,c', 'split', new RegExp( '\\s*,\\s*', '' ) ), Rt::invoke( 'aBc', 'split', new RegExp( '(b)', 'i' ) ) );
		self::$sticky = new RegExp( 'a', 'y' );
		self::log( null, Rt::invoke( self::$sticky, 'test', 'aab' ), Rt::get( self::$sticky, 'lastIndex' ), Rt::invoke( self::$sticky, 'test', 'aab' ), Rt::invoke( self::$sticky, 'test', 'aab' ), Rt::get( self::$sticky, 'lastIndex' ), Rt::invoke( new RegExp( '\\p{Lu}\\p{Pd}', 'u' ), 'test', 'Ä–' ), Rt::get( new RegExp( '[^\\w-]', '' ), 'source' ), Rt::display( new RegExp( 'a\\/b', 'gi' ) ) );
		self::log( null, 3, Rt::get( new Arr( array( ...Rt::list( '😀a' ) ) ), 'length' ), Rt::invoke( '😀a', 'charCodeAt', 1 ), Rt::invoke( '😀a', 'replace', new RegExp( '.', 'gu' ), '-' ), Rt::invoke( 'ẞ', 'toLowerCase' ), Rt::get( Rt::invoke( 'İ', 'toLowerCase' ), 'length' ) );
		self::log( null, Rt::invoke( 1.005, 'toFixed', 2 ), Rt::invoke( 2.5, 'toFixed', 0 ), Rt::invoke( 1.45, 'toFixed', 1 ), Rt::invoke( 0.1, 'toFixed', 20 ), Rt::invoke( 255, 'toString', 16 ), Rt::invoke( 0.5, 'toString', 2 ), Rt::invoke( 1234.5678, 'toExponential', 2 ), Rt::invoke( 0.000123, 'toPrecision', 2 ), 31, Rt::call( Realm::read( 'parseInt' ), null, '12px' ), 0, 1000, 5e-324 );
		Rt::set( Rt::get( self::$Old, 'prototype' ), 'greet', new Func( static function ( $_this = null ) {
			return ( 'Hi ' . Rt::str( Rt::get( $_this, 'name' ) ) );
		}, '', 0 ) );
		self::$bound = Rt::invoke( Rt::get( Rt::get( self::$Old, 'prototype' ), 'greet' ), 'bind', new Obj( array( 'name' => 'bound' ) ) );
		self::log( null, Rt::invoke( Rt::construct( self::$Old, array( 'a' ) ), 'greet' ), Rt::call( self::$bound, null ), Rt::get( self::$bound, 'name' ), Rt::get( self::$bound, 'length' ), self::attempt( null, new Func( static function ( $_ = null ) {
			return Rt::construct( new Func( static function ( $_ = null ) {
				return 1;
			}, '', 0, is_arrow: true ) );
		}, '', 0, is_arrow: true ) ), Rt::invoke( Rt::invoke( Realm::read( 'Reflect' ), 'construct', self::$Old, new Arr( array( 'b' ) ) ), 'greet' ), Rt::get( self::$Old, 'length' ) );
		self::$proxy = Rt::construct( Realm::read( 'Proxy' ), array( new Obj(), new Obj( array(
			'get' => new Func( static function ( $_ = null, $target = null, $key = null ) {
				return ( ( Rt::in( $key, $target ) ) ? Rt::get( $target, $key ) : ( 'no ' . ( Rt::display( $key ) ) ) );
			}, 'get', 2, is_arrow: true ),
			'has' => new Func( static function ( $_ = null ) {
				return true;
			}, 'has', 0, is_arrow: true ),
		) ) ) );
		Rt::set( self::$proxy, 'a', 1 );
		self::log( null, Rt::get( self::$proxy, 'a' ), Rt::get( self::$proxy, 'b' ), Rt::in( 'c', self::$proxy ) );
		self::$map = Rt::construct( Realm::read( 'Map' ), array( new Arr( array( new Arr( array( NAN, 'nan' ) ), new Arr( array( 0, 'zero' ) ) ) ) ) );
		foreach ( Rt::iterate( self::$map ) as $_3 ) {
			$_4 = Rt::take( $_3, 1 );
			$key_2 = $_4[0] ?? null;
			if ( ( ( Rt::same( $key_2, 0 ) ) ) ) {
				Rt::invoke( self::$map, 'set', 'added', 1 );
			}
			self::log( null, Rt::display( $key_2 ), Rt::invoke( self::$map, 'get', NAN ), Rt::invoke( self::$map, 'has', -0.0 ) );
		}
		self::log( null, new Arr( array( ...Rt::list( Rt::invoke( Rt::construct( Realm::read( 'Set' ), array( new Arr( array( 1, 2, 3 ) ) ) ), 'intersection', Rt::construct( Realm::read( 'Set' ), array( new Arr( array( 2, 3, 4 ) ) ) ) ) ) ) ), Rt::invoke( Realm::read( 'Object' ), 'groupBy', new Arr( array( 1, 2, 3 ) ), new Func( static function ( $_ = null, $x_9 = null ) {
			return ( Rt::truthy( Rt::mod( $x_9, 2 ) ) ? 'odd' : 'even' );
		}, '', 1, is_arrow: true ) ), new Arr( array( ...Rt::list( Rt::invoke( Rt::invoke( Realm::read( 'Map' ), 'groupBy', new Arr( array( 1, 2 ) ), new Func( static function ( $_ = null, $x_10 = null ) {
			return Rt::mod( $x_10, 2 );
		}, '', 1, is_arrow: true ) ), 'keys' ) ) ) ) );
		self::$Later = ( static function () {
			$_parent__3 = Realm::read( 'Promise' );
			$_class__3 = Rt::defineClass( 'Later', 0, $_parent__3, true );
			$_proto__3 = $_class__3->props['prototype'];
			$_fields__3 = null;
			$_class__3->construct = static function ( $target, ...$arguments ) use ( $_parent__3, $_fields__3 ) {
				$_this = Rt::construct( $_parent__3, $arguments, $target );
				if ( $_fields__3 ) {
					$_fields__3( $_this );
				}
				return $_this;
			};
			return $_class__3;
		} )();
		Rt::invoke( Rt::invoke( Realm::read( 'Promise' ), 'all', new Arr( array( 1, Rt::invoke( Realm::read( 'Promise' ), 'resolve', 2 ), new Obj( array(
			'then' => new Func( static function ( $_ = null, $resolve_2 = null ) {
				return Rt::call( $resolve_2, null, 'thenable' );
			}, 'then', 1, is_arrow: true ),
		) ) ) ) ), 'then', new Func( static function ( $_ = null, $all_2 = null ) {
			return self::log( null, $all_2 );
		}, '', 1, is_arrow: true ) );
		Rt::invoke( Rt::invoke( Realm::read( 'Promise' ), 'allSettled', new Arr( array( Rt::invoke( Realm::read( 'Promise' ), 'reject', Rt::construct( Realm::read( 'Error' ), array( 'no' ) ) ), 1 ) ) ), 'then', new Func( static function ( $_ = null, $all_3 = null ) {
			return self::log( null, Rt::invoke( $all_3, 'map', new Func( static function ( $_ = null, $x_11 = null ) {
				return Rt::get( $x_11, 'status' );
			}, '', 1, is_arrow: true ) ) );
		}, '', 1, is_arrow: true ) );
		Rt::invoke( Rt::invoke( Realm::read( 'Promise' ), 'any', new Arr( array( Rt::invoke( Realm::read( 'Promise' ), 'reject', 1 ) ) ) ), 'catch', new Func( static function ( $_ = null, $error_2 = null ) {
			return self::log( null, Rt::get( $error_2, 'name' ), Rt::get( $error_2, 'errors' ) );
		}, '', 1, is_arrow: true ) );
		self::log( null, Rt::instanceof( Rt::invoke( Rt::invoke( self::$Later, 'resolve', 1 ), 'then', new Func( static function ( $_ = null ) {
		}, '', 0, is_arrow: true ) ), self::$Later ) );
		$_5 = Rt::pattern( Rt::invoke( Realm::read( 'Promise' ), 'withResolvers' ) );
		self::$promise = Rt::get( $_5, 'promise' );
		self::$resolve = Rt::get( $_5, 'resolve' );
		Rt::invoke( Rt::invoke( self::$promise, 'finally', new Func( static function ( $_ = null ) {
			return self::log( null, 'settled' );
		}, '', 0, is_arrow: true ) ), 'then', self::$log );
		Rt::call( self::$resolve, null, 'done' );
		return new Obj( array(  ) );
	}

	public static function hoisted( $_this = null ) {
		$read = new Func( static function ( $_this = null ) {
			return self::$later;
		}, 'read', 0 );
		return Rt::typeof( $read );
	}

	public static function Old( $_this = null, $name = null ) {
		Rt::set( $_this, 'name', $name );
	}

	public static function log( $_ = null, ...$values ) {
		$values = new Arr( $values );
		return Rt::invoke( Realm::read( 'console' ), 'log', ...Rt::list( Rt::invoke( $values, 'map', new Func( static function ( $_ = null, $value_2 = null ) {
			return ( ( ( ( ( Rt::typeof( $value_2 ) ) === ( 'object' ) ) ) && ( ! ( ( $value_2 ) === ( Nil::Null ) ) ) ) ? Json::stringify( null, $value_2 ) : Rt::display( $value_2 ) );
		}, '', 1, is_arrow: true ) ) ) );
	}

	public static function attempt( $_ = null, $callback = null ) {
		try {
			return Rt::call( $callback, null );
		} catch ( \Throwable $_1 ) {
			$error = Rt::caught( $_1 );
			return ( Rt::str( Rt::get( $error, 'name' ) ) . ': ' . Rt::str( Rt::instanceof( $error, Realm::read( 'Error' ) ) ) );
		}
	}

	public static function readLater( $_ = null ) {
		return self::$value;
	}

	public static function next( $_ = null ) {
		return ++self::$count;
	}

	public static function closing( $_ = null, $name_2 = null ) {
		return new Obj( array(
			Rt::key( Rt::get( Realm::read( 'Symbol' ), 'iterator' ) ) => new Func( static function ( $_ = null ) use ( $name_2 ) {
				return new Obj( array(
					'next' => new Func( static function ( $_ = null ) use ( $name_2 ) {
						return new Obj( array( 'value' => $name_2, 'done' => false ) );
					}, 'next', 0, is_arrow: true ),
					'return' => new Func( static function ( $_this = null ) use ( $name_2 ) {
						self::log( null, 'closed', $name_2 );
						return new Obj();
					}, 'return', 0 ),
				) );
			}, '', 0, is_arrow: true ),
		) );
	}

}

return Module_e279dea0e91d2b1a::init();
