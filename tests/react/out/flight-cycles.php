<?php
// This file is generated. Do not edit it.

namespace WordPress\React\Compiled;

use WordPress\React\{Element, Modules};
use WordPress\React\JS\{Accessor, Arr, ArrayProto, AsyncGen, BigInt, Func, Gen, Json, MathApi, Nil, NumberProto, Obj, ObjectApi, Promise, Realm, RegExp, Rt, StringProto, Sym};

final class Module_64a7656f77bd8b44 {
	public static $c = null;
	public static $Await = null;
	public static $Show = null;
	public static $Same = null;
	public static $Box = null;
	public static $wait = null;
	public static $promiseCycle = null;
	public static $mapInMap = null;
	public static $deepRef = null;
	public static $refAcrossSuspense = null;
	public static $lateValue = null;
	public static $sharedPromiseObject = null;
	public static $elementInObject = null;

	public static function init(): Obj {
		self::$c = new Func( self::c( ... ), 'c', 1, is_arrow: true );
		self::$Await = self::c( null, 'Await' );
		self::$Show = self::c( null, 'Show' );
		self::$Same = self::c( null, 'Same' );
		self::$Box = self::c( null, 'Box' );
		self::$wait = new Func( self::wait( ... ), 'wait', 2, is_arrow: true );
		self::$promiseCycle = new Func( self::promiseCycle( ... ), 'promiseCycle', 0, is_arrow: true );
		self::$mapInMap = new Func( self::mapInMap( ... ), 'mapInMap', 0, is_arrow: true );
		self::$deepRef = new Func( self::deepRef( ... ), 'deepRef', 0, is_arrow: true );
		self::$refAcrossSuspense = new Func( self::refAcrossSuspense( ... ), 'refAcrossSuspense', 0, is_arrow: true );
		self::$lateValue = new Func( self::lateValue( ... ), 'lateValue', 0, is_arrow: true );
		self::$sharedPromiseObject = new Func( self::sharedPromiseObject( ... ), 'sharedPromiseObject', 0, is_arrow: true );
		self::$elementInObject = new Func( self::elementInObject( ... ), 'elementInObject', 0, is_arrow: true );
		return new Obj( array( 'deepRef' => self::$deepRef, 'elementInObject' => self::$elementInObject, 'lateValue' => self::$lateValue, 'mapInMap' => self::$mapInMap, 'promiseCycle' => self::$promiseCycle, 'refAcrossSuspense' => self::$refAcrossSuspense, 'sharedPromiseObject' => self::$sharedPromiseObject ) );
	}

	public static function c( $_ = null, $name = null ) {
		return Rt::call( Modules::get( '@wordpress/react-server' )->get( 'client' ), null, '/clients.js', $name );
	}

	public static function wait( $_ = null, $ms = null, $v = null ) {
		return Rt::construct( Realm::read( 'Promise' ), array( new Func( static function ( $_ = null, $r = null ) use ( $v, $ms ) {
			return Rt::call( Realm::read( 'setTimeout' ), null, new Func( static function ( $_ = null ) use ( $r, $v ) {
				return Rt::call( $r, null, $v );
			}, '', 0, is_arrow: true ), Rt::mul( 5, $ms ) );
		}, '', 1, is_arrow: true ) ) );
	}

	public static function promiseCycle( $_ = null ) {
		$o = new Obj( array( 'n' => 1 ) );
		Rt::set( $o, 'p', self::wait( null, 1, $o ) );
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
			'children' => new Arr( array( new Element( self::$Await, array( 'promise' => Rt::get( $o, 'p' ) ) ), new Element( self::$Same, array( 'a' => $o, 'b' => $o ) ) ) ),
		) );
	}

	public static function mapInMap( $_ = null ) {
		$m = Rt::construct( Realm::read( 'Map' ), array( new Arr( array( new Arr( array( 'a', 1 ) ) ) ) ) );
		return new Element( self::$Same, array( 'a' => new Obj( array( 'm' => $m, 'list' => new Arr( array( $m ) ) ) ), 'b' => $m ) );
	}

	public static function deepRef( $_ = null ) {
		$o_2 = new Obj( array( 'q' => new Obj( array( 'r' => new Obj( array( 's' => 1 ) ) ) ) ) );
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( self::$Show, array( 'o' => $o_2 ) ), ArrayProto::from( null, new Obj( array( 'length' => 90 ) ), new Func( static function ( $_ = null, $__2 = null, $i = null ) use ( $o_2 ) {
				return new Element( self::$Box, array(
					'n' => ( Rt::add( 'padding text ', $i ) . Rt::invoke( 'x', 'repeat', 40 ) ),
					'children' => new Element( self::$Show, array( 's' => Rt::get( Rt::get( $o_2, 'q' ), 'r' ), 'o' => Rt::get( $o_2, 'q' ) ) ),
				), Element::key( $i ) );
			}, '', 2, is_arrow: true ) ) ) ),
		) );
	}

	public static function refAcrossSuspense( $_ = null ) {
		$A = Rt::asyncFunction( Rt::async( static function ( $_this = null ) use ( &$o_3 ) {
			Promise::await( self::wait( null, 3 ) );
			return new Element( self::$Show, array( 'v' => Rt::get( $o_3, 'q' ) ) );
		} ), 'A', 0 );
		$B = Rt::asyncFunction( Rt::async( static function ( $_this = null ) use ( &$o_3 ) {
			Promise::await( self::wait( null, 1 ) );
			return new Element( self::$Show, array( 'v' => $o_3, 'w' => Rt::get( $o_3, 'q' ) ) );
		} ), 'B', 0 );
		$o_3 = new Obj( array( 'q' => new Obj( array( 'r' => 1 ) ) ) );
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'a', 'children' => new Element( $A, array() ) ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'b', 'children' => new Element( $B, array() ) ) ) ) ),
		) );
	}

	public static function lateValue( $_ = null ) {
		$L = \WordPress\React\Api\React::lazy( null, Rt::asyncFunction( Rt::async( static function ( $_ = null ) {
			Promise::await( self::wait( null, 2 ) );
			return new Obj( array( 'default' => 'late' ) );
		} ), '', 0 ) );
		return new Element( self::$Box, array(
			'a' => new Obj( array(
				'text' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'z', 'children' => $L ) ),
			) ),
			'children' => $L,
		) );
	}

	public static function sharedPromiseObject( $_ = null ) {
		$o_4 = new Obj( array( 'k' => 5 ) );
		$p = self::wait( null, 2, new Obj( array( 'inner' => $o_4, 'again' => new Arr( array( $o_4, $o_4 ) ) ) ) );
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'children' => new Element( self::$Await, array( 'promise' => $p ) ) ) ), new Element( self::$Show, array( 'o' => $o_4 ) ) ) ),
		) );
	}

	public static function elementInObject( $_ = null ) {
		$e = new Element( 'i', array( 'children' => 'shared' ) );
		return new Element( self::$Box, array(
			'a' => 1,
			'children' => new Arr( array( new Element( 'b', array( 'children' => $e ), '1' ), new Element( 'b', array( 'children' => $e ), '2' ) ) ),
		) );
	}

}

return Module_64a7656f77bd8b44::init();
