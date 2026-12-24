<?php
// This file is generated. Do not edit it.

namespace WordPress\React\Compiled;

use WordPress\React\{Element, Modules};
use WordPress\React\JS\{Accessor, Arr, ArrayProto, AsyncGen, BigInt, Func, Gen, Json, MathApi, Nil, NumberProto, Obj, ObjectApi, Promise, Realm, RegExp, Rt, StringProto, Sym};

final class Module_d7428e93a954ecb7 {
	public static $Thing = null;
	public static $Suspense = null;
	public static $use = null;
	public static $Box = null;
	public static $Show = null;
	public static $Throws = null;
	public static $H = null;
	public static $thrown = null;
	public static $thrownRoot = null;
	public static $thrownInSuspense = null;
	public static $thrownProp = null;
	public static $functionProp = null;
	public static $eventHandler = null;
	public static $classInstance = null;
	public static $localSymbol = null;
	public static $refProp = null;
	public static $clientCall = null;
	public static $digest = null;
	public static $throwNull = null;

	public static function init(): Obj {
		self::$Throws = new Func( self::Throws( ... ), 'Throws', 0 );
		$_1 = Rt::pattern( Modules::get( 'react' ) );
		self::$Suspense = Rt::get( $_1, 'Suspense' );
		self::$use = Rt::get( $_1, 'use' );
		self::$Box = Rt::call( Modules::get( '@wordpress/react-server' )->get( 'client' ), null, '/clients.js', 'Box' );
		self::$Show = Rt::call( Modules::get( '@wordpress/react-server' )->get( 'client' ), null, '/clients.js', 'Show' );
		self::$Thing = ( static function () {
			$_parent_ = null;
			$_class_ = Rt::defineClass( 'Thing', 0, $_parent_, false );
			$_proto_ = $_class_->props['prototype'];
			$_fields_ = null;
			$_class_->construct = static function ( $target, ...$arguments ) use ( $_parent_, $_fields_ ) {
				$_this = new Obj( array(), Rt::targetPrototype( $target ) );
				if ( $_fields_ ) {
					$_fields_( $_this );
				}
				return $_this;
			};
			return $_class_;
		} )();
		self::$H = new Func( self::H( ... ), 'H', 1, is_arrow: true );
		self::$thrown = new Func( self::thrown( ... ), 'thrown', 0, is_arrow: true );
		self::$thrownRoot = new Func( self::thrownRoot( ... ), 'thrownRoot', 0, is_arrow: true );
		self::$thrownInSuspense = new Func( self::thrownInSuspense( ... ), 'thrownInSuspense', 0, is_arrow: true );
		self::$thrownProp = new Func( self::thrownProp( ... ), 'thrownProp', 0, is_arrow: true );
		self::$functionProp = new Func( self::functionProp( ... ), 'functionProp', 0, is_arrow: true );
		self::$eventHandler = new Func( self::eventHandler( ... ), 'eventHandler', 0, is_arrow: true );
		self::$classInstance = new Func( self::classInstance( ... ), 'classInstance', 0, is_arrow: true );
		self::$localSymbol = new Func( self::localSymbol( ... ), 'localSymbol', 0, is_arrow: true );
		self::$refProp = new Func( self::refProp( ... ), 'refProp', 0, is_arrow: true );
		self::$clientCall = new Func( self::clientCall( ... ), 'clientCall', 0, is_arrow: true );
		self::$digest = new Func( self::digest( ... ), 'digest', 0, is_arrow: true );
		self::$throwNull = new Func( self::throwNull( ... ), 'throwNull', 0, is_arrow: true );
		return new Obj( array( 'classInstance' => self::$classInstance, 'clientCall' => self::$clientCall, 'digest' => self::$digest, 'eventHandler' => self::$eventHandler, 'functionProp' => self::$functionProp, 'localSymbol' => self::$localSymbol, 'refProp' => self::$refProp, 'throwNull' => self::$throwNull, 'thrown' => self::$thrown, 'thrownInSuspense' => self::$thrownInSuspense, 'thrownProp' => self::$thrownProp, 'thrownRoot' => self::$thrownRoot ) );
	}

	public static function Throws( $_this = null ) {
		throw Rt::throwable( Rt::construct( Realm::read( 'Error' ), array( 'server' ) ) );
	}

	public static function H( $_ = null, $_2 = null ) {
		$_3 = Rt::pattern( $_2 );
		$hook = Rt::get( $_3, 'hook' );
		return Rt::call( $hook, null );
	}

	public static function thrown( $_ = null ) {
		return new Element( 'div', array( 'children' => new Element( self::$Throws, array() ) ) );
	}

	public static function thrownRoot( $_ = null ) {
		return new Element( self::$Throws, array() );
	}

	public static function thrownInSuspense( $_ = null ) {
		return new Element( self::$Suspense, array( 'fallback' => 'f', 'children' => new Element( self::$Throws, array() ) ) );
	}

	public static function thrownProp( $_ = null ) {
		return new Element( self::$Show, array( 'a' => new Element( self::$Throws, array() ) ) );
	}

	public static function functionProp( $_ = null ) {
		return new Element( self::$Show, array(
			'a' => new Func( static function ( $_ = null ) {
				return 1;
			}, 'a', 0, is_arrow: true ),
		) );
	}

	public static function eventHandler( $_ = null ) {
		return new Element( self::$Suspense, array(
			'children' => new Element( 'button', array(
				'onClick' => new Func( static function ( $_ = null ) {
					return 1;
				}, 'onClick', 0, is_arrow: true ),
				'children' => 'x',
			) ),
		) );
	}

	public static function classInstance( $_ = null ) {
		return new Element( self::$Show, array( 'a' => Rt::construct( self::$Thing ), 'b' => 1 ) );
	}

	public static function localSymbol( $_ = null ) {
		return new Element( self::$Show, array( 'a' => new Obj( array( 'x' => Rt::call( Realm::read( 'Symbol' ), null, 'local' ) ) ), 'b' => 1 ) );
	}

	public static function refProp( $_ = null ) {
		return new Element( 'div', array( 'ref' => new Obj( array( 'current' => Nil::Null ) ), 'children' => 'x' ) );
	}

	public static function clientCall( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Element( self::$H, array(
				'hook' => new Func( static function ( $_ = null ) {
					return Rt::call( self::$Box, null );
				}, 'hook', 0, is_arrow: true ),
			) ),
		) );
	}

	public static function digest( $_ = null ) {
		return new Obj( array(
			'node' => new Element( 'div', array( 'children' => new Element( self::$Throws, array() ) ) ),
			'options' => new Obj( array(
				'digest' => new Func( static function ( $_ = null, $e = null ) {
					return Rt::add( 'D:', Rt::get( $e, 'message' ) );
				}, 'digest', 1, is_arrow: true ),
			) ),
		) );
	}

	public static function throwNull( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( self::$H, array(
				'hook' => new Func( static function ( $_ = null ) {
					throw Rt::throwable( Nil::Null );
				}, 'hook', 0, is_arrow: true ),
			) ), new Element( self::$H, array(
				'hook' => new Func( static function ( $_ = null ) {
					throw Rt::throwable( 'text' );
				}, 'hook', 0, is_arrow: true ),
			) ) ) ),
		) );
	}

}

return Module_d7428e93a954ecb7::init();
