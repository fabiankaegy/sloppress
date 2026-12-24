<?php
// This file is generated. Do not edit it.

namespace WordPress\React\Compiled;

use WordPress\React\{Element, Modules};
use WordPress\React\JS\{Accessor, Arr, ArrayProto, AsyncGen, BigInt, Func, Gen, Json, MathApi, Nil, NumberProto, Obj, ObjectApi, Promise, Realm, RegExp, Rt, StringProto, Sym};

final class Module_252cb3dbd10e3f36 {
	public static $C = null;
	public static $c = null;
	public static $i = null;
	public static $f = null;
	public static $d = null;
	public static $g = null;
	public static $it = null;

	public static function init(): Obj {
		self::$d = new Func( self::d( ... ), 'd', 0 );
		self::$g = Rt::generator( static function ( $_this = null, $a_2 = null, $_3 = null ) {
			$a_2 ??= 3;
			$_3 ??= new Arr( array( 4 ) );
			$_4 = Rt::take( $_3, 1 );
			$x = $_4[0] ?? null;
			return ( static function () use ( $_this, &$a_2, &$x ) {
				return ( yield Rt::add( $a_2, $x ) );
			} )();
		}, 'g', 0 );
		self::$C = ( static function () {
			$_parent_ = null;
			$_class_ = Rt::defineClass( 'C', 0, $_parent_, false );
			$_proto_ = $_class_->props['prototype'];
			Rt::method( $_class_,'gen', Rt::asyncGenerator( static function ( $_this = null ) {
				( yield new Obj( array( 'a' => 1, 'b' => 2 ) ) );
			}, 'gen', 0 ) );
			Rt::accessor( $_proto_, 'd', new Func( static function ( $_this = null ) {
				return Rt::getPrivate( $_this, "\x00#\$_:1" );
			}, 'd', 0, is_arrow: true ), null, Obj::NOT_ENUMERABLE );
			$_5 = new Func( static function ( $_this = null ) {
				return 42;
			}, '#m', 0, is_arrow: true );
			$_6 = Rt::generator( static function ( $_this = null ) {
				( yield 1 );
			}, '#g', 0 );
			Rt::accessor( $_proto_, 'm', new Func( static function ( $_this = null ) {
				return Rt::call( Rt::getPrivate( $_7 = $_this, "\x00#m:1" ), $_7 );
			}, 'm', 0, is_arrow: true ), null, Obj::NOT_ENUMERABLE );
			Rt::accessor( $_proto_, 'g', new Func( static function ( $_this = null ) {
				return Rt::get( Rt::invoke( Rt::call( Rt::getPrivate( $_8 = $_this, "\x00#g:1" ), $_8 ), 'next' ), 'value' );
			}, 'g', 0, is_arrow: true ), null, Obj::NOT_ENUMERABLE );
			Rt::accessor( $_proto_, 'p', new Func( static function ( $_this = null ) {
				return [ Rt::setPrivate( $_10 = $_this, "\x00#p:1", Rt::increase( $_9 = Rt::numeric( Rt::getPrivate( $_10, "\x00#p:1" ) ), 1 ) ), $_9 ][1];
			}, 'p', 0, is_arrow: true ), null, Obj::NOT_ENUMERABLE );
			$_fields_ = static function ( $_this ) use ( $_5, $_6 ) {
				Rt::privateMethod( $_this, "\x00#g:1", $_6 );
				Rt::privateMethod( $_this, "\x00#m:1", $_5 );
				$_this->props[ "\x00#\$_:1" ] = 7;
				$_this->props[ "\x00#p:1" ] = 3;
			};
			$_class_->construct = static function ( $target, ...$arguments ) use ( $_parent_, $_fields_ ) {
				$_this = new Obj( array(), Rt::targetPrototype( $target ) );
				if ( $_fields_ ) {
					$_fields_( $_this );
				}
				return $_this;
			};
			return $_class_;
		} )();
		Rt::invoke( Rt::invoke( Rt::invoke( self::$C, 'gen' ), 'next' ), 'then', new Func( static function ( $_ = null, $_11 = null ) {
			$_12 = Rt::pattern( $_11 );
			$value = Rt::get( $_12, 'value' );
			$done = Rt::get( $_12, 'done' );
			Rt::invoke( Realm::read( 'console' ), 'log', Rt::get( $value, 'a' ), Rt::get( $value, 'b' ), $done );
		}, '', 1, is_arrow: true ) );
		self::$c = Rt::construct( self::$C );
		Rt::invoke( Realm::read( 'console' ), 'log', Rt::get( self::$c, 'm' ), Rt::get( self::$c, 'g' ), Rt::get( self::$c, 'p' ), Rt::get( self::$c, 'p' ), Rt::get( self::$c, 'd' ) );
		Rt::invoke( Realm::read( 'console' ), 'log', ( Rt::same( Rt::get( new Arr(), 'constructor' ), Realm::read( 'Array' ) ) ), ( Rt::same( Rt::get( 'a', 'constructor' ), Realm::read( 'String' ) ) ), ( Rt::same( Rt::get( new Obj(), 'constructor' ), Realm::read( 'Object' ) ) ), ( Rt::same( Rt::get( new Func( static function ( $_ = null ) {
			return 1;
		}, '', 0, is_arrow: true ), 'constructor' ), Realm::read( 'Function' ) ) ), ( Rt::same( Rt::get( Rt::construct( Realm::read( 'Map' ) ), 'constructor' ), Realm::read( 'Map' ) ) ), ( Rt::same( Rt::get( Rt::get( Realm::read( 'Array' ), 'prototype' ), 'constructor' ), Realm::read( 'Array' ) ) ) );
		Rt::invoke( Realm::read( 'console' ), 'log', Rt::invoke( ArrayProto::from( null, Rt::invoke( Rt::invoke( Realm::read( 'Map' ), 'groupBy', new Arr( array( 1, 2, 3 ) ), new Func( static function ( $_ = null, $x_2 = null ) {
			return ( Rt::truthy( Rt::mod( $x_2, 2 ) ) ? 'odd' : 'even' );
		}, '', 1, is_arrow: true ) ), 'keys' ) ), 'join' ) );
		self::$i = 1.5;
		self::$f = new Func( self::f( ... ), 'f', 0, is_arrow: true );
		self::f( null );
		Rt::invoke( Realm::read( 'console' ), 'log', self::$i );
		try {
			( Realm::assign( 'nope', 1 ) );
		} catch ( \Throwable $_13 ) {
			$e = Rt::caught( $_13 );
			Rt::invoke( Realm::read( 'console' ), 'log', Rt::get( $e, 'name' ), Rt::get( $e, 'message' ) );
		}
		Rt::invoke( Realm::read( 'console' ), 'log', self::d( null ), self::d( null, null, new Obj( array( 'b' => 1, 'z' => 1, 'y' => 2 ) ) ) );
		self::$it = ( self::$g->call )( null );
		Rt::invoke( Realm::read( 'console' ), 'log', Rt::get( Rt::invoke( self::$it, 'next' ), 'value' ), Rt::get( Rt::invoke( self::$it, 'next', 9 ), 'value' ) );
		Rt::invoke( Realm::read( 'console' ), 'log', -6, 3, Rt::neg( new BigInt( '6' ) ) );
		return new Obj( array(  ) );
	}

	public static function d( $_this = null, $a = null, $_1 = null ) {
		$_arguments_ = new Arr( array_slice( func_get_args(), 1 ) );
		$a ??= Rt::get( $_arguments_, 'length' );
		$_1 ??= new Obj();
		$_2 = Rt::pattern( $_1 );
		$b = ( Rt::get( $_2, 'b' ) ) ?? 2;
		$r = Rt::rest( $_2, array( 'b' ) );
		return Rt::invoke( new Arr( array( $a, $b, Rt::get( ObjectApi::keys( null, $r ), 'length' ) ) ), 'join' );
	}

	public static function f( $_ = null ) {
		return self::$i++;
	}

}

return Module_252cb3dbd10e3f36::init();
