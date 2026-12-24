<?php
// This file is generated. Do not edit it.

namespace WordPress\React\Compiled;

use WordPress\React\{Element, Modules};
use WordPress\React\JS\{Accessor, Arr, ArrayProto, AsyncGen, BigInt, Func, Gen, Json, MathApi, Nil, NumberProto, Obj, ObjectApi, Promise, Realm, RegExp, Rt, StringProto, Sym};

final class Module_99647e0b6015dbb0 {
	public static $Counter = null;
	public static $Box = null;
	public static $Theme = null;
	public static $ThemeProvider = null;
	public static $Themed = null;
	public static $Await = null;
	public static $show = null;
	public static $Show = null;
	public static $Same = null;
	public static $Form = null;
	public static $State = null;
	public static $Main = null;
	public static $Broken = null;

	public static function init(): Obj {
		self::$Counter = new Func( self::Counter( ... ), 'Counter', 1 );
		self::$Box = new Func( self::Box( ... ), 'Box', 1 );
		self::$ThemeProvider = new Func( self::ThemeProvider( ... ), 'ThemeProvider', 1 );
		self::$Themed = new Func( self::Themed( ... ), 'Themed', 0 );
		self::$Await = new Func( self::Await( ... ), 'Await', 1 );
		self::$show = new Func( self::show( ... ), 'show', 1 );
		self::$Show = new Func( self::Show_2( ... ), 'Show', 1 );
		self::$Same = new Func( self::Same( ... ), 'Same', 1 );
		self::$Form = new Func( self::Form( ... ), 'Form', 1 );
		self::$State = new Func( self::State( ... ), 'State', 1 );
		self::$Main = new Func( self::Main( ... ), 'Main', 1 );
		self::$Broken = new Func( self::Broken( ... ), 'Broken', 0 );
		self::$Theme = \WordPress\React\Api\React::createContext( null, 'light' );
		return new Obj( array( 'Await' => self::$Await, 'Box' => self::$Box, 'Broken' => self::$Broken, 'Counter' => self::$Counter, 'Form' => self::$Form, 'Same' => self::$Same, 'Show' => self::$Show, 'State' => self::$State, 'ThemeProvider' => self::$ThemeProvider, 'Themed' => self::$Themed, 'default' => self::$Main ) );
	}

	public static function Counter( $_this = null, $_1 = null ) {
		$_2 = Rt::pattern( $_1 );
		$start = ( Rt::get( $_2, 'start' ) ) ?? 0;
		$children = Rt::get( $_2, 'children' );
		$_3 = Rt::take( \WordPress\React\Api\React::useState( null, $start ), 1 );
		$n = $_3[0] ?? null;
		$id = \WordPress\React\Api\React::useId( null );
		return new Element( 'button', array( 'id' => $id, 'children' => new Arr( array( $n, $children ) ) ) );
	}

	public static function Box( $_this = null, $_4 = null ) {
		$_5 = Rt::pattern( $_4 );
		$children_2 = Rt::get( $_5, 'children' );
		$rest = Rt::rest( $_5, array( 'children' ) );
		return new Element( 'div', array( 'data-props' => Json::stringify( null, $rest ), 'children' => $children_2 ) );
	}

	public static function ThemeProvider( $_this = null, $_6 = null ) {
		$_7 = Rt::pattern( $_6 );
		$value = Rt::get( $_7, 'value' );
		$children_3 = Rt::get( $_7, 'children' );
		return new Element( self::$Theme, array( 'value' => $value, 'children' => $children_3 ) );
	}

	public static function Themed( $_this = null ) {
		return new Element( 'b', array( 'children' => \WordPress\React\Api\React::useContext( null, self::$Theme ) ) );
	}

	public static function Await( $_this = null, $_8 = null ) {
		$_9 = Rt::pattern( $_8 );
		$promise = Rt::get( $_9, 'promise' );
		return new Element( 'i', array( 'children' => self::show( null, \WordPress\React\Api\React::use( null, $promise ) ) ) );
	}

	public static function show( $_this = null, $v = null ) {
		if ( ( ( ( $v ) === ( null ) ) ) ) {
			return 'undefined';
		}
		if ( ( ( ( $v ) === ( Nil::Null ) ) ) ) {
			return 'null';
		}
		if ( ( ( ( Rt::typeof( $v ) ) === ( 'bigint' ) ) ) ) {
			return Rt::add( $v, 'n' );
		}
		if ( ( ( ( Rt::typeof( $v ) ) === ( 'symbol' ) ) ) ) {
			return Rt::display( $v );
		}
		if ( ( ( ( Rt::typeof( $v ) ) === ( 'function' ) ) ) ) {
			return 'function';
		}
		if ( ( ( ( Rt::typeof( $v ) ) === ( 'number' ) ) ) ) {
			return ( Rt::truthy( ObjectApi::is( null, $v, -0.0 ) ) ? '-0' : Rt::display( $v ) );
		}
		if ( ( ! ( ( Rt::typeof( $v ) ) === ( 'object' ) ) ) ) {
			return Json::stringify( null, $v );
		}
		if ( ( Rt::instanceof( $v, Realm::read( 'Date' ) ) ) ) {
			return Rt::add( 'Date ', Rt::invoke( $v, 'getTime' ) );
		}
		if ( ( Rt::instanceof( $v, Realm::read( 'Map' ) ) ) ) {
			return Rt::add( 'Map ', self::show( null, new Arr( array( ...Rt::list( $v ) ) ) ) );
		}
		if ( ( Rt::instanceof( $v, Realm::read( 'Set' ) ) ) ) {
			return Rt::add( 'Set ', self::show( null, new Arr( array( ...Rt::list( $v ) ) ) ) );
		}
		if ( ( Rt::instanceof( $v, Realm::read( 'Error' ) ) ) ) {
			return 'Error';
		}
		if ( ( Rt::instanceof( $v, Realm::read( 'FormData' ) ) ) ) {
			return Rt::add( 'FormData ', self::show( null, new Arr( array( ...Rt::list( $v ) ) ) ) );
		}
		if ( Rt::truthy( ArrayProto::isArray( null, $v ) ) ) {
			return ( Rt::add( '[', Rt::invoke( Rt::invoke( $v, 'map', self::$show ), 'join' ) ) . ']' );
		}
		if ( Rt::truthy( Rt::get( $v, Rt::get( Realm::read( 'Symbol' ), 'iterator' ) ) ) ) {
			return Rt::add( 'Iterator ', self::show( null, new Arr( array( ...Rt::list( $v ) ) ) ) );
		}
		if ( Rt::truthy( Rt::get( $v, '$$typeof' ) ) ) {
			return 'node';
		}
		return ( Rt::add( '{', Rt::invoke( Rt::invoke( ObjectApi::keys( null, $v ), 'map', new Func( static function ( $_ = null, $k = null ) use ( $v ) {
			return Rt::add( Rt::add( $k, ':' ), self::show( null, Rt::get( $v, $k ) ) );
		}, '', 1, is_arrow: true ) ), 'join' ) ) . '}' );
	}

	public static function Show_2( $_this = null, $props = null ) {
		$_10 = Rt::pattern( $props );
		$children_4 = Rt::get( $_10, 'children' );
		$rest_2 = Rt::rest( $_10, array( 'children' ) );
		return new Element( 'pre', array( 'children' => new Arr( array( self::show( null, $rest_2 ), $children_4 ) ) ) );
	}

	public static function Same( $_this = null, $_11 = null ) {
		$_12 = Rt::pattern( $_11 );
		$a = Rt::get( $_12, 'a' );
		$b = Rt::get( $_12, 'b' );
		$list = Rt::get( $_12, 'list' );
		return new Element( 'p', array(
			'children' => new Arr( array( Rt::display( ( Rt::same( $a, $b ) ) ), ( Rt::truthy( $list ) ? Rt::invoke( Rt::invoke( $list, 'map', new Func( static function ( $_ = null, $x = null ) use ( $list ) {
				return Rt::display( ( Rt::same( $x, Rt::get( $list, 0 ) ) ) );
			}, '', 1, is_arrow: true ) ), 'join' ) : '' ) ) ),
		) );
	}

	public static function Form( $_this = null, $_13 = null ) {
		$_14 = Rt::pattern( $_13 );
		$action = Rt::get( $_14, 'action' );
		$children_5 = Rt::get( $_14, 'children' );
		return new Element( 'form', array(
			'action' => $action,
			'children' => new Arr( array( $children_5, new Element( 'button', array( 'formAction' => $action, 'children' => 'go' ) ) ) ),
		) );
	}

	public static function State( $_this = null, $_15 = null ) {
		$_16 = Rt::pattern( $_15 );
		$action_2 = Rt::get( $_16, 'action' );
		$_17 = Rt::take( \WordPress\React\Api\React::useActionState( null, $action_2, 'first' ), 2 );
		$state = $_17[0] ?? null;
		$dispatch = $_17[1] ?? null;
		return new Element( 'form', array( 'action' => $dispatch, 'children' => self::show( null, $state ) ) );
	}

	public static function Main( $_this = null, $_18 = null ) {
		$_19 = Rt::pattern( $_18 );
		$title = Rt::get( $_19, 'title' );
		return new Element( 'main', array( 'children' => $title ) );
	}

	public static function Broken( $_this = null ) {
		throw Rt::throwable( Rt::construct( Realm::read( 'Error' ), array( 'client' ) ) );
	}

}

return Module_99647e0b6015dbb0::init();
