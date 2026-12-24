<?php
// This file is generated. Do not edit it.

namespace WordPress\React\Compiled;

use WordPress\React\{Element, Modules};
use WordPress\React\JS\{Accessor, Arr, ArrayProto, AsyncGen, BigInt, Func, Gen, Json, MathApi, Nil, NumberProto, Obj, ObjectApi, Promise, Realm, RegExp, Rt, StringProto, Sym};

final class Module_75b845c1c5d1494e {
	public static $delay = null;
	public static $fail = null;
	public static $Read = null;
	public static $Throw = null;
	public static $Id = null;
	public static $big = null;
	public static $huge = null;
	public static $digest = null;
	public static $ready = null;
	public static $shellWaits = null;
	public static $textAround = null;
	public static $simple = null;
	public static $several = null;
	public static $partial = null;
	public static $fallbackWaits = null;
	public static $fallbackLate = null;
	public static $bigContent = null;
	public static $bigNested = null;
	public static $chunkSize = null;
	public static $throws = null;
	public static $throwsNoDigest = null;
	public static $throwsLate = null;
	public static $throwsLater = null;
	public static $throwsShell = null;
	public static $throwsShellLate = null;
	public static $throwsFallback = null;
	public static $throwsNested = null;
	public static $throwsValue = null;
	public static $B = null;
	public static $browserOnly = null;
	public static $browserShell = null;
	public static $lazyComponent = null;
	public static $lazyFails = null;
	public static $lazyMemo = null;
	public static $Ctx = null;
	public static $Show = null;
	public static $contexts = null;
	public static $Twice = null;
	public static $twice = null;
	public static $Uncached = null;
	public static $uncached = null;
	public static $promiseChild = null;
	public static $thrown = null;
	public static $abortShell = null;
	public static $abortBoundary = null;
	public static $abortFallback = null;
	public static $table = null;
	public static $options = null;
	public static $documentWaits = null;
	public static $documentInBoundary = null;
	public static $documentInBoundaryFails = null;
	public static $activity = null;
	public static $classWaits = null;
	public static $listWaits = null;
	public static $childless = null;

	public static function init(): Obj {
		self::$delay = new Func( self::delay( ... ), 'delay', 2, is_arrow: true );
		self::$fail = new Func( self::fail( ... ), 'fail', 2, is_arrow: true );
		self::$Read = new Func( self::Read( ... ), 'Read', 1, is_arrow: true );
		self::$Throw = new Func( self::Throw( ... ), 'Throw', 1, is_arrow: true );
		self::$Id = new Func( self::Id( ... ), 'Id', 0, is_arrow: true );
		self::$big = Rt::invoke( 'lorem ipsum ', 'repeat', 100 );
		self::$huge = Rt::invoke( 'lorem ipsum ', 'repeat', 1500 );
		self::$digest = new Func( self::digest( ... ), 'digest', 1, is_arrow: true );
		self::$ready = new Func( self::ready( ... ), 'ready', 0, is_arrow: true );
		self::$shellWaits = new Func( self::shellWaits( ... ), 'shellWaits', 0, is_arrow: true );
		self::$textAround = new Func( self::textAround( ... ), 'textAround', 0, is_arrow: true );
		self::$simple = new Func( self::simple( ... ), 'simple', 0, is_arrow: true );
		self::$several = new Func( self::several( ... ), 'several', 0, is_arrow: true );
		self::$partial = new Func( self::partial( ... ), 'partial', 0, is_arrow: true );
		self::$fallbackWaits = new Func( self::fallbackWaits( ... ), 'fallbackWaits', 0, is_arrow: true );
		self::$fallbackLate = new Func( self::fallbackLate( ... ), 'fallbackLate', 0, is_arrow: true );
		self::$bigContent = new Func( self::bigContent( ... ), 'bigContent', 0, is_arrow: true );
		self::$bigNested = new Func( self::bigNested( ... ), 'bigNested', 0, is_arrow: true );
		self::$chunkSize = new Func( self::chunkSize( ... ), 'chunkSize', 0, is_arrow: true );
		self::$throws = new Func( self::throws( ... ), 'throws', 0, is_arrow: true );
		self::$throwsNoDigest = new Func( self::throwsNoDigest( ... ), 'throwsNoDigest', 0, is_arrow: true );
		self::$throwsLate = new Func( self::throwsLate( ... ), 'throwsLate', 0, is_arrow: true );
		self::$throwsLater = new Func( self::throwsLater( ... ), 'throwsLater', 0, is_arrow: true );
		self::$throwsShell = new Func( self::throwsShell( ... ), 'throwsShell', 0, is_arrow: true );
		self::$throwsShellLate = new Func( self::throwsShellLate( ... ), 'throwsShellLate', 0, is_arrow: true );
		self::$throwsFallback = new Func( self::throwsFallback( ... ), 'throwsFallback', 0, is_arrow: true );
		self::$throwsNested = new Func( self::throwsNested( ... ), 'throwsNested', 0, is_arrow: true );
		self::$throwsValue = new Func( self::throwsValue( ... ), 'throwsValue', 0, is_arrow: true );
		self::$B = new Func( self::B( ... ), 'B', 1, is_arrow: true );
		self::$browserOnly = new Func( self::browserOnly( ... ), 'browserOnly', 0, is_arrow: true );
		self::$browserShell = new Func( self::browserShell( ... ), 'browserShell', 0, is_arrow: true );
		self::$lazyComponent = new Func( self::lazyComponent( ... ), 'lazyComponent', 0, is_arrow: true );
		self::$lazyFails = new Func( self::lazyFails( ... ), 'lazyFails', 0, is_arrow: true );
		self::$lazyMemo = new Func( self::lazyMemo( ... ), 'lazyMemo', 0, is_arrow: true );
		self::$Ctx = \WordPress\React\Api\React::createContext( null, 'none' );
		self::$Show = new Func( self::Show( ... ), 'Show', 1, is_arrow: true );
		self::$contexts = new Func( self::contexts( ... ), 'contexts', 0, is_arrow: true );
		self::$Twice = new Func( self::Twice( ... ), 'Twice', 1, is_arrow: true );
		self::$twice = new Func( self::twice_2( ... ), 'twice', 0, is_arrow: true );
		self::$Uncached = new Func( self::Uncached( ... ), 'Uncached', 0, is_arrow: true );
		self::$uncached = new Func( self::uncached_2( ... ), 'uncached', 0, is_arrow: true );
		self::$promiseChild = new Func( self::promiseChild( ... ), 'promiseChild', 0, is_arrow: true );
		self::$thrown = new Func( self::thrown( ... ), 'thrown', 0, is_arrow: true );
		self::$abortShell = new Func( self::abortShell( ... ), 'abortShell', 0, is_arrow: true );
		self::$abortBoundary = new Func( self::abortBoundary( ... ), 'abortBoundary', 0, is_arrow: true );
		self::$abortFallback = new Func( self::abortFallback( ... ), 'abortFallback', 0, is_arrow: true );
		self::$table = new Func( self::table( ... ), 'table', 0, is_arrow: true );
		self::$options = new Func( self::options( ... ), 'options', 0, is_arrow: true );
		self::$documentWaits = new Func( self::documentWaits( ... ), 'documentWaits', 0, is_arrow: true );
		self::$documentInBoundary = new Func( self::documentInBoundary( ... ), 'documentInBoundary', 0, is_arrow: true );
		self::$documentInBoundaryFails = new Func( self::documentInBoundaryFails( ... ), 'documentInBoundaryFails', 0, is_arrow: true );
		self::$activity = new Func( self::activity( ... ), 'activity', 0, is_arrow: true );
		self::$classWaits = new Func( self::classWaits( ... ), 'classWaits', 0, is_arrow: true );
		self::$listWaits = new Func( self::listWaits( ... ), 'listWaits', 0, is_arrow: true );
		self::$childless = new Func( self::childless( ... ), 'childless', 0, is_arrow: true );
		return new Obj( array( 'abortBoundary' => self::$abortBoundary, 'abortFallback' => self::$abortFallback, 'abortShell' => self::$abortShell, 'activity' => self::$activity, 'bigContent' => self::$bigContent, 'bigNested' => self::$bigNested, 'browserOnly' => self::$browserOnly, 'browserShell' => self::$browserShell, 'childless' => self::$childless, 'chunkSize' => self::$chunkSize, 'classWaits' => self::$classWaits, 'contexts' => self::$contexts, 'documentInBoundary' => self::$documentInBoundary, 'documentInBoundaryFails' => self::$documentInBoundaryFails, 'documentWaits' => self::$documentWaits, 'fallbackLate' => self::$fallbackLate, 'fallbackWaits' => self::$fallbackWaits, 'lazyComponent' => self::$lazyComponent, 'lazyFails' => self::$lazyFails, 'lazyMemo' => self::$lazyMemo, 'listWaits' => self::$listWaits, 'options' => self::$options, 'partial' => self::$partial, 'promiseChild' => self::$promiseChild, 'ready' => self::$ready, 'several' => self::$several, 'shellWaits' => self::$shellWaits, 'simple' => self::$simple, 'table' => self::$table, 'textAround' => self::$textAround, 'thrown' => self::$thrown, 'throws' => self::$throws, 'throwsFallback' => self::$throwsFallback, 'throwsLate' => self::$throwsLate, 'throwsLater' => self::$throwsLater, 'throwsNested' => self::$throwsNested, 'throwsNoDigest' => self::$throwsNoDigest, 'throwsShell' => self::$throwsShell, 'throwsShellLate' => self::$throwsShellLate, 'throwsValue' => self::$throwsValue, 'twice' => self::$twice, 'uncached' => self::$uncached ) );
	}

	public static function delay( $_ = null, $ms = null, $value = null ) {
		return Rt::construct( Realm::read( 'Promise' ), array( new Func( static function ( $_ = null, $resolve = null ) use ( $ms, $value ) {
			return Rt::call( Realm::read( 'setTimeout' ), null, $resolve, Rt::mul( 5, $ms ), $value );
		}, '', 1, is_arrow: true ) ) );
	}

	public static function fail( $_ = null, $ms_2 = null, $message = null ) {
		return Rt::construct( Realm::read( 'Promise' ), array( new Func( static function ( $_ = null, $__2 = null, $reject = null ) use ( $message, $ms_2 ) {
			return Rt::call( Realm::read( 'setTimeout' ), null, new Func( static function ( $_ = null ) use ( $reject, $message ) {
				return Rt::call( $reject, null, Rt::construct( Realm::read( 'Error' ), array( $message ) ) );
			}, '', 0, is_arrow: true ), Rt::mul( 5, $ms_2 ) );
		}, '', 2, is_arrow: true ) ) );
	}

	public static function Read( $_ = null, $_1 = null ) {
		$_2 = Rt::pattern( $_1 );
		$p = Rt::get( $_2, 'p' );
		$children = Rt::get( $_2, 'children' );
		return new Element( 'b', array( 'children' => new Arr( array( \WordPress\React\Api\React::use( null, $p ), $children ) ) ) );
	}

	public static function Throw( $_ = null, $_3 = null ) {
		$_4 = Rt::pattern( $_3 );
		$m = Rt::get( $_4, 'm' );
		throw Rt::throwable( Rt::construct( Realm::read( 'Error' ), array( $m ) ) );
	}

	public static function Id( $_ = null ) {
		return new Element( 'i', array( 'id' => \WordPress\React\Api\React::useId( null ) ) );
	}

	public static function digest( $_ = null, $e = null ) {
		return ( Rt::add( 'D-', Rt::get( $e, 'message' ) ) . '"<' );
	}

	public static function ready( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( 'a', new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => 'no',
				'children' => new Arr( array( 'b', new Element( 'p', array( 'children' => 'c' ) ) ) ),
			) ), 'd', new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'children' => 'e' ) ) ) ),
		) );
	}

	public static function shellWaits( $_ = null ) {
		$p_2 = self::delay( null, 5, 'v' );
		return new Element( 'div', array(
			'children' => new Arr( array( 'x', 'y', new Element( self::$Read, array( 'p' => $p_2, 'children' => 'z' ) ), 'w', new Element( self::$Id, array() ) ) ),
		) );
	}

	public static function textAround( $_ = null ) {
		$p_3 = self::delay( null, 5, 'v' );
		$T = new Func( static function ( $_ = null ) use ( $p_3 ) {
			return \WordPress\React\Api\React::use( null, $p_3 );
		}, 'T', 0, is_arrow: true );
		return new Element( 'div', array(
			'children' => new Arr( array( 'a', new Element( $T, array() ), 'b', new Element( $T, array() ), 'c' ) ),
		) );
	}

	public static function simple( $_ = null ) {
		$p_4 = self::delay( null, 5, 'v' );
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => new Element( 'i', array( 'children' => new Arr( array( 'load', new Element( self::$Id, array() ) ) ) ) ),
				'children' => new Arr( array( new Element( self::$Read, array( 'p' => $p_4 ) ), new Element( self::$Id, array() ) ) ),
			) ), new Element( self::$Id, array() ), 'after' ) ),
		) );
	}

	public static function several( $_ = null ) {
		$p_5 = self::delay( null, 5, 'one' );
		$q = self::delay( null, 15, 'two' );
		$r = self::delay( null, 25, self::$big );
		return new Element( 'main', array(
			'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => '1', 'children' => new Element( self::$Read, array( 'p' => $p_5 ) ) ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => '2',
				'children' => new Arr( array( new Element( self::$Read, array( 'p' => $q ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => '3', 'children' => new Element( self::$Read, array( 'p' => $r ) ) ) ) ) ),
			) ) ) ),
		) );
	}

	public static function partial( $_ = null ) {
		$p_6 = self::delay( null, 5, 'one' );
		$q_2 = self::delay( null, 20, 'two' );
		$r_2 = self::delay( null, 35, 'three' );
		return new Element( 'main', array(
			'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => '1',
				'children' => new Arr( array( new Element( 'p', array( 'children' => 'first' ) ), new Element( self::$Read, array( 'p' => $p_6 ) ), new Element( 'section', array(
					'children' => new Arr( array( new Element( self::$Read, array( 'p' => $q_2 ) ), 'x', new Element( self::$Read, array( 'p' => $r_2 ) ) ) ),
				) ) ) ),
			) ),
		) );
	}

	public static function fallbackWaits( $_ = null ) {
		$p_7 = self::delay( null, 25, 'content' );
		$q_3 = self::delay( null, 5, 'fallback' );
		return new Element( 'main', array(
			'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => new Element( self::$Read, array( 'p' => $q_3 ) ),
				'children' => new Element( self::$Read, array( 'p' => $p_7 ) ),
			) ),
		) );
	}

	public static function fallbackLate( $_ = null ) {
		$p_8 = self::delay( null, 5, 'content' );
		$q_4 = self::delay( null, 25, 'fallback' );
		return new Element( 'main', array(
			'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => new Element( self::$Read, array( 'p' => $q_4 ) ),
				'children' => new Element( self::$Read, array( 'p' => $p_8 ) ),
			) ),
		) );
	}

	public static function bigContent( $_ = null ) {
		return new Element( 'main', array(
			'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'f', 'children' => new Element( 'p', array( 'children' => self::$big ) ) ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'g', 'children' => new Element( 'p', array( 'children' => self::$huge ) ) ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'h', 'children' => new Element( 'p', array( 'children' => self::$huge ) ) ) ), 'x' ) ),
		) );
	}

	public static function bigNested( $_ = null ) {
		return new Element( 'main', array(
			'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => 'f',
				'children' => new Arr( array( new Element( 'p', array( 'children' => self::$huge ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
					'fallback' => 'g',
					'children' => new Arr( array( new Element( 'p', array( 'children' => self::$huge ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'h', 'children' => new Element( 'p', array( 'children' => self::$huge ) ) ) ) ) ),
				) ) ) ),
			) ),
		) );
	}

	public static function chunkSize( $_ = null ) {
		return new Obj( array(
			'node' => new Element( 'main', array(
				'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'f', 'children' => new Element( 'p', array( 'children' => self::$big ) ) ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'g', 'children' => new Element( 'p', array( 'children' => self::$big ) ) ) ) ) ),
			) ),
			'options' => new Obj( array( 'progressiveChunkSize' => 1000 ) ),
		) );
	}

	public static function throws( $_ = null ) {
		return new Obj( array(
			'node' => new Element( 'div', array(
				'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
					'fallback' => new Element( 'i', array( 'children' => 'oops' ) ),
					'children' => new Arr( array( 'a', new Element( self::$Throw, array( 'm' => 'bad' ) ), 'b' ) ),
				) ), 'c' ) ),
			) ),
			'options' => new Obj( array( 'digest' => self::$digest ) ),
		) );
	}

	public static function throwsNoDigest( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => new Element( 'i', array( 'children' => 'oops' ) ),
				'children' => new Element( 'p', array( 'children' => new Element( self::$Throw, array( 'm' => 'bad' ) ) ) ),
			) ), 'c' ) ),
		) );
	}

	public static function throwsLate( $_ = null ) {
		$p_9 = self::fail( null, 5, 'late' );
		return new Obj( array(
			'node' => new Element( 'div', array(
				'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
					'fallback' => new Element( 'i', array( 'children' => 'oops' ) ),
					'children' => new Arr( array( 'a', new Element( self::$Read, array( 'p' => $p_9 ) ), 'b' ) ),
				) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'x', 'children' => new Element( self::$Read, array( 'p' => $p_9 ) ) ) ) ) ),
			) ),
			'options' => new Obj( array( 'digest' => self::$digest ) ),
		) );
	}

	public static function throwsLater( $_ = null ) {
		$p_10 = self::delay( null, 5, 'x' );
		$q_5 = self::fail( null, 15, 'late' );
		return new Element( 'div', array(
			'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => new Element( 'i', array( 'children' => 'oops' ) ),
				'children' => new Arr( array( 'a', new Element( self::$Read, array( 'p' => $p_10 ) ), new Element( self::$Read, array( 'p' => $q_5 ) ), 'b' ) ),
			) ),
		) );
	}

	public static function throwsShell( $_ = null ) {
		return new Element( 'div', array( 'children' => new Element( self::$Throw, array( 'm' => 'shell' ) ) ) );
	}

	public static function throwsShellLate( $_ = null ) {
		$p_11 = self::fail( null, 5, 'shell' );
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( self::$Read, array( 'p' => $p_11 ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'x', 'children' => 'y' ) ) ) ),
		) );
	}

	public static function throwsFallback( $_ = null ) {
		$p_12 = self::delay( null, 5, 'x' );
		return new Element( 'div', array(
			'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => 'outer',
				'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
					'fallback' => new Element( self::$Throw, array( 'm' => 'fb' ) ),
					'children' => new Element( self::$Read, array( 'p' => $p_12 ) ),
				) ),
			) ),
		) );
	}

	public static function throwsNested( $_ = null ) {
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
			'fallback' => 'outer',
			'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'inner', 'children' => new Element( self::$Throw, array( 'm' => 'x' ) ) ) ), 'ok' ) ),
		) );
	}

	public static function throwsValue( $_ = null ) {
		$T_2 = new Func( static function ( $_ = null ) {
			throw Rt::throwable( 'str' );
		}, 'T', 0, is_arrow: true );
		$N = new Func( static function ( $_ = null ) {
			throw Rt::throwable( Nil::Null );
		}, 'N', 0, is_arrow: true );
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => '1', 'children' => new Element( $T_2, array() ) ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => '2', 'children' => new Element( $N, array() ) ) ) ) ),
		) );
	}

	public static function B( $_ = null, $_5 = null ) {
		$_6 = Rt::pattern( $_5 );
		$r_3 = Rt::get( $_6, 'r' );
		\WordPress\React\Api\React::use( null, Rt::call( Modules::get( 'react-dom' )->get( 'browser' ), null, $r_3 ) );
		return 'x';
	}

	public static function browserOnly( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => 'b',
				'children' => new Arr( array( 'a', new Element( self::$B, array( 'r' => 'why' ) ) ) ),
			) ),
		) );
	}

	public static function browserShell( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Element( self::$B, array(
				'r' => new Func( static function ( $_ = null ) {
					return 'why';
				}, 'r', 0, is_arrow: true ),
			) ),
		) );
	}

	public static function lazyComponent( $_ = null ) {
		$L = \WordPress\React\Api\React::lazy( null, new Func( static function ( $_ = null ) {
			return self::delay( null, 5, new Obj( array(
				'default' => new Func( static function ( $_ = null, $_7 = null ) {
					$_8 = Rt::pattern( $_7 );
					$a = Rt::get( $_8, 'a' );
					return new Element( 'u', array( 'children' => $a ) );
				}, 'default', 1, is_arrow: true ),
			) ) );
		}, '', 0, is_arrow: true ) );
		return new Element( 'div', array(
			'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => 'l',
				'children' => new Arr( array( new Element( $L, array( 'a' => '1' ) ), new Element( $L, array( 'a' => '2' ) ) ) ),
			) ),
		) );
	}

	public static function lazyFails( $_ = null ) {
		$L_2 = \WordPress\React\Api\React::lazy( null, new Func( static function ( $_ = null ) {
			return self::fail( null, 5, 'no module' );
		}, '', 0, is_arrow: true ) );
		return new Element( 'div', array(
			'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'l', 'children' => new Element( $L_2, array( 'a' => '1' ) ) ) ),
		) );
	}

	public static function lazyMemo( $_ = null ) {
		$L_3 = \WordPress\React\Api\React::lazy( null, new Func( static function ( $_ = null ) {
			return self::delay( null, 2, new Obj( array(
				'default' => \WordPress\React\Api\React::memo( null, new Func( static function ( $_ = null, $_9 = null ) {
					$_10 = Rt::pattern( $_9 );
					$a_2 = Rt::get( $_10, 'a' );
					return new Element( 'u', array( 'children' => $a_2 ) );
				}, '', 1, is_arrow: true ) ),
			) ) );
		}, '', 0, is_arrow: true ) );
		return new Element( 'div', array( 'children' => new Element( $L_3, array( 'a' => '1' ) ) ) );
	}

	public static function Show( $_ = null, $_11 = null ) {
		$_12 = Rt::pattern( $_11 );
		$p_13 = Rt::get( $_12, 'p' );
		$v = ( ( Rt::truthy( $p_13 ) ) ? \WordPress\React\Api\React::use( null, $p_13 ) : $p_13 );
		return new Element( 'em', array( 'children' => new Arr( array( \WordPress\React\Api\React::useContext( null, self::$Ctx ), $v ) ) ) );
	}

	public static function contexts( $_ = null ) {
		$p_14 = self::delay( null, 5, 'p' );
		$q_6 = self::delay( null, 10, 'q' );
		return new Element( self::$Ctx, array(
			'value' => 'a',
			'children' => new Arr( array( new Element( self::$Show, array( 'p' => $p_14 ) ), new Element( self::$Ctx, array(
				'value' => 'b',
				'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
					'fallback' => new Element( self::$Show, array() ),
					'children' => new Arr( array( new Element( self::$Show, array( 'p' => $q_6 ) ), new Element( self::$Ctx, array( 'value' => 'c', 'children' => new Element( self::$Show, array( 'p' => $p_14 ) ) ) ), new Element( self::$Show, array( 'p' => $p_14 ) ) ) ),
				) ),
			) ), new Element( self::$Show, array() ) ) ),
		) );
	}

	public static function Twice( $_ = null, $_13 = null ) {
		$_14 = Rt::pattern( $_13 );
		$p_15 = Rt::get( $_14, 'p' );
		$q_7 = Rt::get( $_14, 'q' );
		$_15 = Rt::take( \WordPress\React\Api\React::useState( null, new Func( static function ( $_ = null ) {
			return 'init';
		}, '', 0, is_arrow: true ) ), 1 );
		$n = $_15[0] ?? null;
		$a_3 = \WordPress\React\Api\React::use( null, $p_15 );
		$m_2 = \WordPress\React\Api\React::useMemo( null, new Func( static function ( $_ = null ) use ( $a_3 ) {
			return Rt::add( $a_3, '!' );
		}, '', 0, is_arrow: true ), new Arr( array( $a_3 ) ) );
		$b = \WordPress\React\Api\React::use( null, $q_7 );
		$id = \WordPress\React\Api\React::useId( null );
		return new Element( 'p', array( 'id' => $id, 'children' => new Arr( array( $n, $a_3, $m_2, $b ) ) ) );
	}

	public static function twice_2( $_ = null ) {
		$p_16 = self::delay( null, 5, 'p' );
		$q_8 = self::delay( null, 10, 'q' );
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
			'fallback' => 't',
			'children' => new Arr( array( new Element( self::$Twice, array( 'p' => $p_16, 'q' => $q_8 ) ), new Element( self::$Id, array() ) ) ),
		) );
	}

	public static function Uncached( $_ = null ) {
		return new Element( 'b', array( 'children' => \WordPress\React\Api\React::use( null, self::delay( null, 3, 'u' ) ) ) );
	}

	public static function uncached_2( $_ = null ) {
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 't', 'children' => new Element( self::$Uncached, array() ) ) );
	}

	public static function promiseChild( $_ = null ) {
		$p_17 = self::delay( null, 5, new Element( 'b', array( 'children' => 'x' ) ) );
		$q_9 = self::delay( null, 5, new Arr( array( 'l', new Element( 'i', array( 'children' => 'm' ), '1' ) ) ) );
		return new Element( 'div', array(
			'children' => new Arr( array( 'a', $p_17, 'b', new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'c', 'children' => new Arr( array( $q_9, 'd' ) ) ) ) ) ),
		) );
	}

	public static function thrown( $_ = null ) {
		$v_2 = null;
		$p_18 = Rt::invoke( self::delay( null, 5 ), 'then', new Func( static function ( $_ = null ) use ( &$v_2 ) {
			( $v_2 = 'done' );
		}, '', 0, is_arrow: true ) );
		$T_3 = new Func( static function ( $_ = null ) use ( &$v_2, $p_18 ) {
			if ( ! Rt::truthy( $v_2 ) ) {
				throw Rt::throwable( $p_18 );
			}
			return $v_2;
		}, 'T', 0, is_arrow: true );
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 't', 'children' => new Arr( array( 'a', new Element( $T_3, array() ) ) ) ) );
	}

	public static function abortShell( $_ = null ) {
		$p_19 = self::delay( null, 500, 'x' );
		return new Obj( array(
			'node' => new Element( 'div', array( 'children' => new Element( self::$Read, array( 'p' => $p_19 ) ) ) ),
			'abort' => 5,
		) );
	}

	public static function abortBoundary( $_ = null ) {
		$p_20 = self::delay( null, 500, 'x' );
		$q_10 = self::delay( null, 3, 'q' );
		return new Obj( array(
			'node' => new Element( 'div', array(
				'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'f', 'children' => new Element( self::$Read, array( 'p' => $p_20 ) ) ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
					'fallback' => 'g',
					'children' => new Arr( array( new Element( self::$Read, array( 'p' => $q_10 ) ), new Element( self::$Read, array( 'p' => $p_20 ) ) ) ),
				) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => new Element( self::$Read, array( 'p' => $p_20 ) ), 'children' => 'ok' ) ) ) ),
			) ),
			'abort' => 10,
			'options' => new Obj( array( 'digest' => self::$digest ) ),
		) );
	}

	public static function abortFallback( $_ = null ) {
		$p_21 = self::delay( null, 500, 'x' );
		return new Obj( array(
			'node' => new Element( 'div', array(
				'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
					'fallback' => 'outer',
					'children' => new Arr( array( new Element( 'p', array( 'children' => '1' ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
						'fallback' => new Element( self::$Read, array( 'p' => $p_21 ) ),
						'children' => new Element( self::$Read, array( 'p' => $p_21 ) ),
					) ) ) ),
				) ),
			) ),
			'abort' => 10,
		) );
	}

	public static function table( $_ = null ) {
		$p_22 = self::delay( null, 5, 'c' );
		$W = new Func( static function ( $_ = null, $_16 = null ) use ( $p_22 ) {
			$_17 = Rt::pattern( $_16 );
			$children_2 = Rt::get( $_17, 'children' );
			\WordPress\React\Api\React::use( null, $p_22 );
			return $children_2;
		}, 'W', 1, is_arrow: true );
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( 'table', array(
				'children' => new Arr( array( new Element( 'tbody', array(
					'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
						'fallback' => new Element( 'tr', array( 'children' => new Element( 'td', array( 'children' => 'f' ) ) ) ),
						'children' => new Element( $W, array(
							'children' => new Element( 'tr', array( 'children' => new Element( 'td', array( 'children' => 'r' ) ) ) ),
						) ),
					) ), new Element( 'tr', array(
						'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
							'fallback' => new Element( 'td', array( 'children' => 'f' ) ),
							'children' => new Element( $W, array( 'children' => new Element( 'td', array( 'children' => 't' ) ) ) ),
						) ),
					) ) ) ),
				) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
					'fallback' => new Element( 'tbody', array() ),
					'children' => new Element( $W, array( 'children' => new Element( 'tbody', array() ) ) ),
				) ), new Element( 'colgroup', array(
					'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'children' => new Element( $W, array( 'children' => new Element( 'col', array() ) ) ) ) ),
				) ) ) ),
			) ), new Element( 'svg', array(
				'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'children' => new Element( $W, array( 'children' => new Element( 'path', array() ) ) ) ) ),
			) ), new Element( 'math', array(
				'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'children' => new Element( $W, array( 'children' => new Element( 'mi', array() ) ) ) ) ),
			) ) ) ),
		) );
	}

	public static function options( $_ = null ) {
		$p_23 = self::delay( null, 5, 'c' );
		return new Obj( array(
			'node' => new Element( 'main', array(
				'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'x', 'children' => new Element( self::$Read, array( 'p' => $p_23 ) ) ) ),
			) ),
			'options' => new Obj( array(
				'identifierPrefix' => 'pre-',
				'nonce' => 'n1',
				'bootstrapScripts' => new Arr( array( '/a.js', new Obj( array( 'src' => '/b.js', 'integrity' => 'i', 'crossOrigin' => 'anonymous' ) ) ) ),
				'bootstrapModules' => new Arr( array( '/m.js', new Obj( array( 'src' => '/n.js', 'crossOrigin' => 'use-credentials' ) ) ) ),
				'bootstrapScriptContent' => 'go()',
				'importMap' => new Obj( array( 'imports' => new Obj( array( 'a' => '/<a.js' ) ) ) ),
			) ),
		) );
	}

	public static function documentWaits( $_ = null ) {
		$p_24 = self::delay( null, 5, 'c' );
		return new Element( 'html', array(
			'children' => new Arr( array( new Element( 'head', array( 'children' => new Element( 'title', array( 'children' => 't' ) ) ) ), new Element( 'body', array(
				'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'x', 'children' => new Element( self::$Read, array( 'p' => $p_24 ) ) ) ),
			) ) ) ),
		) );
	}

	public static function documentInBoundary( $_ = null ) {
		$p_25 = self::delay( null, 5, 'c' );
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
			'fallback' => new Element( 'html', array( 'children' => new Element( 'body', array( 'children' => 'loading' ) ) ) ),
			'children' => new Element( 'html', array(
				'lang' => 'x',
				'children' => new Arr( array( new Element( 'head', array( 'children' => new Element( 'meta', array( 'name' => 'a' ) ) ) ), new Element( 'body', array( 'children' => new Element( self::$Read, array( 'p' => $p_25 ) ) ) ) ) ),
			) ),
		) );
	}

	public static function documentInBoundaryFails( $_ = null ) {
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
			'fallback' => new Element( 'html', array( 'children' => new Element( 'body', array( 'children' => 'error' ) ) ) ),
			'children' => new Element( 'html', array(
				'lang' => 'x',
				'children' => new Element( 'body', array( 'children' => new Element( self::$Throw, array( 'm' => 'doc' ) ) ) ),
			) ),
		) );
	}

	public static function activity( $_ = null ) {
		$p_26 = self::delay( null, 5, 'c' );
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Activity' ), array( 'children' => new Element( self::$Read, array( 'p' => $p_26 ) ) ) ), new Element( Modules::get( 'react' )->get( 'Activity' ), array( 'mode' => 'hidden', 'children' => new Element( self::$Throw, array() ) ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => 'q',
				'children' => new Element( Modules::get( 'react' )->get( 'Activity' ), array( 'children' => new Arr( array( 't', new Element( self::$Read, array( 'p' => $p_26 ) ) ) ) ) ),
			) ) ) ),
		) );
	}

	public static function classWaits( $_ = null ) {
		$p_27 = self::delay( null, 5, 'c' );
		$K = ( static function () use ( $p_27 ) {
			$_parent_ = Modules::get( 'react' )->get( 'Component' );
			$_class_ = Rt::defineClass( 'K', 0, $_parent_, true );
			$_proto_ = $_class_->props['prototype'];
			Rt::method( $_proto_,'render', new Func( static function ( $_this = null ) use ( $p_27 ) {
				return new Element( 'p', array(
					'children' => new Arr( array( new Element( self::$Read, array( 'p' => $p_27 ) ), Rt::get( Rt::get( $_this, 'props' ), 'x' ) ) ),
				) );
			}, 'render', 0, is_arrow: true ) );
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
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'q', 'children' => new Element( $K, array( 'x' => '1' ) ) ) );
	}

	public static function listWaits( $_ = null ) {
		$ps = Rt::invoke( new Arr( array( 9, 3, 6, 1 ) ), 'map', new Func( static function ( $_ = null, $n_2 = null ) {
			return self::delay( null, Rt::mul( $n_2, 4 ), Rt::add( 'v', $n_2 ) );
		}, '', 1, is_arrow: true ) );
		return new Element( 'ul', array(
			'children' => Rt::invoke( $ps, 'map', new Func( static function ( $_ = null, $p_28 = null, $i = null ) {
				return new Element( 'li', array(
					'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
						'fallback' => $i,
						'children' => new Arr( array( new Element( self::$Read, array( 'p' => $p_28 ) ), new Element( self::$Id, array() ) ) ),
					) ),
				), Element::key( $i ) );
			}, '', 2, is_arrow: true ) ),
		) );
	}

	public static function childless( $_ = null ) {
		$p_29 = self::delay( null, 5, Nil::Null );
		$N_2 = new Func( static function ( $_ = null ) use ( $p_29 ) {
			return \WordPress\React\Api\React::use( null, $p_29 );
		}, 'N', 0, is_arrow: true );
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => 'f', 'children' => new Element( $N_2, array() ) ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => 'f',
				'children' => new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array( 'children' => new Element( $N_2, array() ) ) ),
			) ) ) ),
		) );
	}

}

return Module_75b845c1c5d1494e::init();
