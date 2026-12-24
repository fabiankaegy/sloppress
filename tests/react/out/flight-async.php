<?php
// This file is generated. Do not edit it.

namespace WordPress\React\Compiled;

use WordPress\React\{Element, Modules};
use WordPress\React\JS\{Accessor, Arr, ArrayProto, AsyncGen, BigInt, Func, Gen, Json, MathApi, Nil, NumberProto, Obj, ObjectApi, Promise, Realm, RegExp, Rt, StringProto, Sym};

final class Module_e5d0fe48826b75fb {
	public static $c = null;
	public static $Await = null;
	public static $Show = null;
	public static $Box = null;
	public static $Form = null;
	public static $wait = null;
	public static $Slow = null;
	public static $Now = null;
	public static $asyncNow = null;
	public static $asyncSlow = null;
	public static $asyncRoot = null;
	public static $suspense = null;
	public static $order = null;
	public static $promiseProp = null;
	public static $promiseShared = null;
	public static $promiseReject = null;
	public static $promiseText = null;
	public static $Uses = null;
	public static $useHook = null;
	public static $calls = null;
	public static $get = null;
	public static $obj = null;
	public static $getObj = null;
	public static $Cached = null;
	public static $cached = null;
	public static $lazyComponent = null;
	public static $throwLate = null;
	public static $Late = null;
	public static $hints = null;
	public static $Hints = null;
	public static $gen = null;
	public static $Iterate = null;
	public static $iterateServer = null;
	public static $actionAfter = null;
	public static $abort = null;
	public static $nestedShared = null;
	public static $asyncInProp = null;

	public static function init(): Obj {
		self::$Slow = Rt::asyncFunction( Rt::async( static function ( $_this = null, $_1 = null ) {
			$_2 = Rt::pattern( $_1 );
			$ms = ( Rt::get( $_2, 'ms' ) ) ?? 5;
			$children = Rt::get( $_2, 'children' );
			$v = ( Rt::get( $_2, 'v' ) ) ?? 'slow';
			Promise::await( self::wait( null, $ms ) );
			return new Element( 'b', array( 'children' => new Arr( array( $v, $children ) ) ) );
		} ), 'Slow', 1 );
		self::$Now = Rt::asyncFunction( Rt::sync( static function ( $_this = null, $_3 = null ) {
			$_4 = Rt::pattern( $_3 );
			$v_2 = Rt::get( $_4, 'v' );
			return new Element( 'u', array( 'children' => $v_2 ) );
		} ), 'Now', 1 );
		self::$Uses = new Func( self::Uses( ... ), 'Uses', 1 );
		self::$Cached = Rt::asyncFunction( Rt::async( static function ( $_this = null, $_7 = null ) {
			$_8 = Rt::pattern( $_7 );
			$k = Rt::get( $_8, 'k' );
			$a_2 = Rt::call( self::$get, null, $k );
			Promise::await( self::wait( null, 1 ) );
			$b_2 = Rt::call( self::$get, null, $k );
			return new Element( 'q', array(
				'children' => new Arr( array( Rt::display( ( Rt::same( $a_2, $b_2 ) ) ), Rt::display( ( Rt::same( Rt::call( self::$getObj, null, self::$obj, 1 ), Rt::call( self::$getObj, null, self::$obj, 1 ) ) ) ), Rt::display( ( Rt::same( Rt::call( self::$getObj, null, self::$obj, 1 ), Rt::call( self::$getObj, null, self::$obj, 2 ) ) ) ) ) ),
			) );
		} ), 'Cached', 1 );
		self::$Late = Rt::asyncFunction( Rt::async( static function ( $_this = null ) {
			Promise::await( self::wait( null, 1 ) );
			throw Rt::throwable( Rt::construct( Realm::read( 'Error' ), array( 'late' ) ) );
		} ), 'Late', 0 );
		self::$Hints = Rt::asyncFunction( Rt::async( static function ( $_this = null ) {
			Rt::call( Modules::get( 'react-dom' )->get( 'preload' ), null, '/a.js', new Obj( array( 'as' => 'script' ) ) );
			Rt::call( Modules::get( 'react-dom' )->get( 'preload' ), null, '/a.js', new Obj( array( 'as' => 'script' ) ) );
			Rt::call( Modules::get( 'react-dom' )->get( 'preload' ), null, '/i.png', new Obj( array( 'as' => 'image', 'imageSrcSet' => '/i2.png 2x', 'imageSizes' => '5px', 'fetchPriority' => 'high' ) ) );
			Rt::call( Modules::get( 'react-dom' )->get( 'preload' ), null, '/f.woff', new Obj( array( 'as' => 'font', 'type' => 'font/woff2' ) ) );
			Rt::call( Modules::get( 'react-dom' )->get( 'preinit' ), null, '/s.css', new Obj( array( 'as' => 'style' ) ) );
			Rt::call( Modules::get( 'react-dom' )->get( 'preinit' ), null, '/t.css', new Obj( array( 'as' => 'style', 'precedence' => 'high', 'crossOrigin' => 'anonymous' ) ) );
			Rt::call( Modules::get( 'react-dom' )->get( 'preinit' ), null, '/u.css', new Obj( array( 'as' => 'style', 'integrity' => 'x' ) ) );
			Rt::call( Modules::get( 'react-dom' )->get( 'preinit' ), null, '/b.js', new Obj( array( 'as' => 'script' ) ) );
			Rt::call( Modules::get( 'react-dom' )->get( 'preinit' ), null, '/c.js', new Obj( array( 'as' => 'script', 'crossOrigin' => 'use-credentials' ) ) );
			Rt::call( Modules::get( 'react-dom' )->get( 'preconnect' ), null, 'https://a.test' );
			Rt::call( Modules::get( 'react-dom' )->get( 'preconnect' ), null, 'https://a.test', new Obj( array( 'crossOrigin' => '' ) ) );
			Rt::call( Modules::get( 'react-dom' )->get( 'prefetchDNS' ), null, 'https://b.test' );
			Rt::call( Modules::get( 'react-dom' )->get( 'preloadModule' ), null, '/m.js' );
			Rt::call( Modules::get( 'react-dom' )->get( 'preloadModule' ), null, '/n.js', new Obj( array( 'as' => 'serviceworker', 'integrity' => 'q' ) ) );
			Rt::call( Modules::get( 'react-dom' )->get( 'preinitModule' ), null, '/o.js' );
			Rt::call( Modules::get( 'react-dom' )->get( 'preinitModule' ), null, '/p.js', new Obj( array( 'nonce' => 'n' ) ) );
			Promise::await( self::wait( null, 1 ) );
			Rt::call( Modules::get( 'react-dom' )->get( 'prefetchDNS' ), null, 'https://late.test' );
			return 'h';
		} ), 'Hints', 0 );
		self::$gen = Rt::asyncGenerator( static function ( $_this = null ) {
			( yield 1 );
			Promise::await( self::wait( null, 1 ) );
			( yield new Obj( array( 'a' => 'b' ) ) );
			( yield 'text' );
			return 'end';
		}, 'gen', 0 );
		self::$Iterate = Rt::asyncFunction( Rt::async( static function ( $_this = null, $_9 = null ) {
			$_10 = Rt::pattern( $_9 );
			$of = Rt::get( $_10, 'of' );
			$out = new Arr();
			foreach ( AsyncGen::iterate( $of ) as $x ) {
				Rt::invoke( $out, 'push', Json::stringify( null, $x ) );
			}
			return Rt::invoke( $out, 'join' );
		} ), 'Iterate', 1 );
		self::$c = new Func( self::c( ... ), 'c', 1, is_arrow: true );
		self::$Await = self::c( null, 'Await' );
		self::$Show = self::c( null, 'Show' );
		self::c( null, 'Same' );
		self::$Box = self::c( null, 'Box' );
		self::$Form = self::c( null, 'Form' );
		self::$wait = new Func( self::wait( ... ), 'wait', 2, is_arrow: true );
		self::$asyncNow = new Func( self::asyncNow( ... ), 'asyncNow', 0, is_arrow: true );
		self::$asyncSlow = new Func( self::asyncSlow( ... ), 'asyncSlow', 0, is_arrow: true );
		self::$asyncRoot = new Func( self::asyncRoot( ... ), 'asyncRoot', 0, is_arrow: true );
		self::$suspense = new Func( self::suspense( ... ), 'suspense', 0, is_arrow: true );
		self::$order = new Func( self::order( ... ), 'order', 0, is_arrow: true );
		self::$promiseProp = new Func( self::promiseProp( ... ), 'promiseProp', 0, is_arrow: true );
		self::$promiseShared = new Func( self::promiseShared( ... ), 'promiseShared', 0, is_arrow: true );
		self::$promiseReject = new Func( self::promiseReject( ... ), 'promiseReject', 0, is_arrow: true );
		self::$promiseText = new Func( self::promiseText( ... ), 'promiseText', 0, is_arrow: true );
		self::$useHook = new Func( self::useHook( ... ), 'useHook', 0, is_arrow: true );
		self::$calls = 0;
		self::$get = \WordPress\React\Api\React::cache( null, new Func( static function ( $_ = null, $k_2 = null ) {
			++self::$calls;
			return Rt::add( $k_2, self::$calls );
		}, '', 1, is_arrow: true ) );
		self::$obj = new Obj();
		self::$getObj = \WordPress\React\Api\React::cache( null, new Func( static function ( $_ = null, $o = null, $k_3 = null ) {
			return new Obj( array( 'k' => $k_3 ) );
		}, '', 2, is_arrow: true ) );
		self::$cached = new Func( self::cached( ... ), 'cached', 0, is_arrow: true );
		self::$lazyComponent = new Func( self::lazyComponent( ... ), 'lazyComponent', 0, is_arrow: true );
		self::$throwLate = new Func( self::throwLate( ... ), 'throwLate', 0, is_arrow: true );
		self::$hints = new Func( self::hints( ... ), 'hints', 0, is_arrow: true );
		self::$iterateServer = new Func( self::iterateServer( ... ), 'iterateServer', 0, is_arrow: true );
		self::$actionAfter = new Func( self::actionAfter( ... ), 'actionAfter', 0, is_arrow: true );
		self::$abort = new Func( self::abort( ... ), 'abort', 0, is_arrow: true );
		self::$nestedShared = new Func( self::nestedShared( ... ), 'nestedShared', 0, is_arrow: true );
		self::$asyncInProp = new Func( self::asyncInProp( ... ), 'asyncInProp', 0, is_arrow: true );
		return new Obj( array( 'abort' => self::$abort, 'actionAfter' => self::$actionAfter, 'asyncInProp' => self::$asyncInProp, 'asyncNow' => self::$asyncNow, 'asyncRoot' => self::$asyncRoot, 'asyncSlow' => self::$asyncSlow, 'cached' => self::$cached, 'hints' => self::$hints, 'iterateServer' => self::$iterateServer, 'lazyComponent' => self::$lazyComponent, 'nestedShared' => self::$nestedShared, 'order' => self::$order, 'promiseProp' => self::$promiseProp, 'promiseReject' => self::$promiseReject, 'promiseShared' => self::$promiseShared, 'promiseText' => self::$promiseText, 'suspense' => self::$suspense, 'throwLate' => self::$throwLate, 'useHook' => self::$useHook ) );
	}

	public static function Uses( $_this = null, $_5 = null ) {
		$_6 = Rt::pattern( $_5 );
		$p = Rt::get( $_6, 'p' );
		$a = \WordPress\React\Api\React::use( null, $p );
		$b = \WordPress\React\Api\React::use( null, self::wait( null, 1, 'two' ) );
		return new Element( 'i', array( 'children' => new Arr( array( $a, $b ) ) ) );
	}

	public static function c( $_ = null, $name = null ) {
		return Rt::call( Modules::get( '@wordpress/react-server' )->get( 'client' ), null, '/clients.js', $name );
	}

	public static function wait( $_ = null, $ms_2 = null, $v_3 = null ) {
		return Rt::construct( Realm::read( 'Promise' ), array( new Func( static function ( $_ = null, $r = null ) use ( $v_3, $ms_2 ) {
			return Rt::call( Realm::read( 'setTimeout' ), null, new Func( static function ( $_ = null ) use ( $r, $v_3 ) {
				return Rt::call( $r, null, $v_3 );
			}, '', 0, is_arrow: true ), Rt::mul( 5, $ms_2 ) );
		}, '', 1, is_arrow: true ) ) );
	}

	public static function asyncNow( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( self::$Now, array( 'v' => 'a' ) ), new Element( self::$Now, array( 'v' => 'b' ), 'k' ) ) ),
		) );
	}

	public static function asyncSlow( $_ = null ) {
		return new Element( 'div', array( 'children' => new Arr( array( 'x', new Element( self::$Slow, array( 'children' => 'y' ) ) ) ) ) );
	}

	public static function asyncRoot( $_ = null ) {
		return new Element( self::$Slow, array( 'children' => new Element( self::$Slow, array( 'ms' => 2, 'children' => 'inner' ) ) ) );
	}

	public static function suspense( $_ = null ) {
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'wait', 'children' => new Element( self::$Slow, array() ) ) );
	}

	public static function order( $_ = null ) {
		return new Element( 'div', array(
			'children' => Rt::invoke( new Arr( array( 9, 3, 6 ) ), 'map', new Func( static function ( $_ = null, $ms_3 = null ) {
				return new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => '…', 'children' => new Element( self::$Slow, array( 'ms' => $ms_3, 'v' => $ms_3 ) ) ), Element::key( $ms_3 ) );
			}, '', 1, is_arrow: true ) ),
		) );
	}

	public static function promiseProp( $_ = null ) {
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
			'fallback' => 'w',
			'children' => new Element( self::$Await, array(
				'promise' => self::wait( null, 4, new Obj( array( 'a' => new Arr( array( 1, Rt::construct( Realm::read( 'Date' ), array( 5 ) ) ) ) ) ) ),
			) ),
		) );
	}

	public static function promiseShared( $_ = null ) {
		$p_2 = self::wait( null, 3, new Obj( array( 'x' => 1 ) ) );
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
			'children' => new Arr( array( new Element( self::$Await, array( 'promise' => $p_2 ) ), new Element( self::$Await, array( 'promise' => $p_2 ) ) ) ),
		) );
	}

	public static function promiseReject( $_ = null ) {
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
			'fallback' => 'w',
			'children' => new Element( self::$Await, array(
				'promise' => Rt::invoke( self::wait( null, 1 ), 'then', new Func( static function ( $_ = null ) {
					throw Rt::throwable( Rt::construct( Realm::read( 'Error' ), array( 'no' ) ) );
				}, '', 0, is_arrow: true ) ),
			) ),
		) );
	}

	public static function promiseText( $_ = null ) {
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
			'children' => new Element( self::$Await, array( 'promise' => self::wait( null, 1, Rt::invoke( 'z', 'repeat', 1200 ) ) ) ),
		) );
	}

	public static function useHook( $_ = null ) {
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
			'fallback' => 'u',
			'children' => new Element( self::$Uses, array( 'p' => self::wait( null, 2, 'one' ) ) ),
		) );
	}

	public static function cached( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( self::$Cached, array( 'k' => 'a' ) ), new Element( self::$Cached, array( 'k' => 'b' ) ) ) ),
		) );
	}

	public static function lazyComponent( $_ = null ) {
		$L = \WordPress\React\Api\React::lazy( null, Rt::asyncFunction( Rt::async( static function ( $_ = null ) {
			Promise::await( self::wait( null, 1 ) );
			return new Obj( array( 'default' => self::$Slow ) );
		} ), '', 0 ) );
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'children' => new Element( $L, array() ) ) );
	}

	public static function throwLate( $_ = null ) {
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'f', 'children' => new Element( self::$Late, array() ) ) );
	}

	public static function hints( $_ = null ) {
		return new Element( self::$Hints, array() );
	}

	public static function iterateServer( $_ = null ) {
		return new Element( self::$Iterate, array( 'of' => ( self::$gen->call )( null ) ) );
	}

	public static function actionAfter( $_ = null ) {
		$f = Rt::call( Modules::get( '@wordpress/react-server' )->get( 'server' ), null, Rt::asyncFunction( Rt::sync( static function ( $_ = null ) {
			return 1;
		} ), '', 0 ), 'actions', 'late' );
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
			'children' => new Element( self::$Slow, array(
				'children' => new Element( self::$Form, array( 'action' => Rt::invoke( $f, 'bind', Nil::Null, self::wait( null, 1, 'x' ) ) ) ),
			) ),
		) );
	}

	public static function abort( $_ = null ) {
		return new Obj( array(
			'node' => new Element( 'div', array(
				'children' => new Arr( array( 'a', new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'never', 'children' => new Element( self::$Slow, array( 'ms' => 100000 ) ) ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
					'fallback' => 'p',
					'children' => new Element( self::$Await, array(
						'promise' => Rt::construct( Realm::read( 'Promise' ), array( new Func( static function ( $_ = null ) {
						}, '', 0, is_arrow: true ) ) ),
					) ),
				) ) ) ),
			) ),
			'abort' => 20,
		) );
	}

	public static function nestedShared( $_ = null ) {
		$o_2 = new Obj( array( 'q' => 1 ) );
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( self::$Show, array( 'o' => $o_2 ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'children' => new Element( self::$Slow, array( 'children' => new Element( self::$Show, array( 'o' => $o_2 ) ) ) ),
			) ) ) ),
		) );
	}

	public static function asyncInProp( $_ = null ) {
		return new Element( self::$Box, array(
			'x' => 1,
			'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => 's',
				'children' => new Element( self::$Slow, array( 'v' => new Element( self::$Slow, array( 'ms' => 1 ) ) ) ),
			) ),
		) );
	}

}

return Module_e5d0fe48826b75fb::init();
