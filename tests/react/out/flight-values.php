<?php
// This file is generated. Do not edit it.

namespace WordPress\React\Compiled;

use WordPress\React\{Element, Modules};
use WordPress\React\JS\{Accessor, Arr, ArrayProto, AsyncGen, BigInt, Func, Gen, Json, MathApi, Nil, NumberProto, Obj, ObjectApi, Promise, Realm, RegExp, Rt, StringProto, Sym};

final class Module_5dcc803c1deda2c0 {
	public static $c = null;
	public static $Counter = null;
	public static $Box = null;
	public static $Show = null;
	public static $Same = null;
	public static $Themed = null;
	public static $ThemeProvider = null;
	public static $Form = null;
	public static $State = null;
	public static $Main = null;
	public static $act = null;
	public static $text = null;
	public static $number = null;
	public static $nul = null;
	public static $undef = null;
	public static $bool = null;
	public static $dollar = null;
	public static $list = null;
	public static $tag = null;
	public static $fragment = null;
	public static $keyedFragment = null;
	public static $Hello = null;
	public static $component = null;
	public static $keyed = null;
	public static $Item = null;
	public static $Two = null;
	public static $arrays = null;
	public static $Nested = null;
	public static $nestedKeys = null;
	public static $Un = null;
	public static $slots = null;
	public static $M = null;
	public static $F = null;
	public static $wrappers = null;
	public static $clients = null;
	public static $suspense = null;
	public static $suspenseKey = null;
	public static $values = null;
	public static $collections = null;
	public static $formData = null;
	public static $iterators = null;
	public static $iterableChild = null;
	public static $shared = null;
	public static $sharedAcross = null;
	public static $sharedElement = null;
	public static $sharedProps = null;
	public static $colonNames = null;
	public static $cycle = null;
	public static $cycleDeep = null;
	public static $cycleMap = null;
	public static $cycleSet = null;
	public static $longText = null;
	public static $longSame = null;
	public static $manyRows = null;
	public static $manyComponents = null;
	public static $manyObjects = null;
	public static $context = null;
	public static $actions = null;
	public static $actionTwice = null;
	public static $Id = null;
	public static $ids = null;
	public static $toJson = null;
	public static $noscript = null;
	public static $links = null;
	public static $lazyElement = null;
	public static $zeroKeys = null;
	public static $unicode = null;
	public static $title = null;

	public static function init(): Obj {
		self::$Hello = new Func( self::Hello( ... ), 'Hello', 1 );
		self::$Item = new Func( self::Item( ... ), 'Item', 1 );
		self::$Two = new Func( self::Two( ... ), 'Two', 0 );
		self::$Nested = new Func( self::Nested( ... ), 'Nested', 1 );
		self::$Un = new Func( self::Un( ... ), 'Un', 0 );
		self::$Id = new Func( self::Id( ... ), 'Id', 0 );
		self::$c = new Func( self::c( ... ), 'c', 1, is_arrow: true );
		self::$Counter = self::c( null, 'Counter' );
		self::$Box = self::c( null, 'Box' );
		self::$Show = self::c( null, 'Show' );
		self::$Same = self::c( null, 'Same' );
		self::$Themed = self::c( null, 'Themed' );
		self::$ThemeProvider = self::c( null, 'ThemeProvider' );
		self::$Form = self::c( null, 'Form' );
		self::$State = self::c( null, 'State' );
		self::$Main = self::c( null, 'default' );
		self::$act = Rt::call( Modules::get( '@wordpress/react-server' )->get( 'server' ), null, Rt::asyncFunction( Rt::sync( static function ( $_ = null, $a = null ) {
			return $a;
		} ), '', 1 ), 'actions', 'act' );
		self::$text = new Func( self::text( ... ), 'text', 0, is_arrow: true );
		self::$number = new Func( self::number( ... ), 'number', 0, is_arrow: true );
		self::$nul = new Func( self::nul( ... ), 'nul', 0, is_arrow: true );
		self::$undef = new Func( self::undef( ... ), 'undef', 0, is_arrow: true );
		self::$bool = new Func( self::bool( ... ), 'bool', 0, is_arrow: true );
		self::$dollar = new Func( self::dollar( ... ), 'dollar', 0, is_arrow: true );
		self::$list = new Func( self::list( ... ), 'list', 0, is_arrow: true );
		self::$tag = new Func( self::tag( ... ), 'tag', 0, is_arrow: true );
		self::$fragment = new Func( self::fragment( ... ), 'fragment', 0, is_arrow: true );
		self::$keyedFragment = new Func( self::keyedFragment( ... ), 'keyedFragment', 0, is_arrow: true );
		self::$component = new Func( self::component( ... ), 'component', 0, is_arrow: true );
		self::$keyed = new Func( self::keyed( ... ), 'keyed', 0, is_arrow: true );
		self::$arrays = new Func( self::arrays( ... ), 'arrays', 0, is_arrow: true );
		self::$nestedKeys = new Func( self::nestedKeys( ... ), 'nestedKeys', 0, is_arrow: true );
		self::$slots = new Func( self::slots( ... ), 'slots', 0, is_arrow: true );
		self::$M = \WordPress\React\Api\React::memo( null, new Func( static function ( $_this = null, $_7 = null ) {
			$_8 = Rt::pattern( $_7 );
			$a_2 = Rt::get( $_8, 'a' );
			return new Element( 'u', array( 'children' => $a_2 ) );
		}, 'M', 1 ) );
		self::$F = \WordPress\React\Api\React::forwardRef( null, new Func( static function ( $_this = null, $_9 = null, $ref = null ) {
			$_10 = Rt::pattern( $_9 );
			$a_3 = Rt::get( $_10, 'a' );
			return new Element( 's', array( 'children' => new Arr( array( $a_3, Rt::display( $ref ) ) ) ) );
		}, 'F', 2 ) );
		self::$wrappers = new Func( self::wrappers( ... ), 'wrappers', 0, is_arrow: true );
		self::$clients = new Func( self::clients( ... ), 'clients', 0, is_arrow: true );
		self::$suspense = new Func( self::suspense( ... ), 'suspense', 0, is_arrow: true );
		self::$suspenseKey = new Func( self::suspenseKey( ... ), 'suspenseKey', 0, is_arrow: true );
		self::$values = new Func( self::values( ... ), 'values', 0, is_arrow: true );
		self::$collections = new Func( self::collections( ... ), 'collections', 0, is_arrow: true );
		self::$formData = new Func( self::formData( ... ), 'formData', 0, is_arrow: true );
		self::$iterators = new Func( self::iterators( ... ), 'iterators', 0, is_arrow: true );
		self::$iterableChild = new Func( self::iterableChild( ... ), 'iterableChild', 0, is_arrow: true );
		self::$shared = new Func( self::shared( ... ), 'shared', 0, is_arrow: true );
		self::$sharedAcross = new Func( self::sharedAcross( ... ), 'sharedAcross', 0, is_arrow: true );
		self::$sharedElement = new Func( self::sharedElement( ... ), 'sharedElement', 0, is_arrow: true );
		self::$sharedProps = new Func( self::sharedProps( ... ), 'sharedProps', 0, is_arrow: true );
		self::$colonNames = new Func( self::colonNames( ... ), 'colonNames', 0, is_arrow: true );
		self::$cycle = new Func( self::cycle( ... ), 'cycle', 0, is_arrow: true );
		self::$cycleDeep = new Func( self::cycleDeep( ... ), 'cycleDeep', 0, is_arrow: true );
		self::$cycleMap = new Func( self::cycleMap( ... ), 'cycleMap', 0, is_arrow: true );
		self::$cycleSet = new Func( self::cycleSet( ... ), 'cycleSet', 0, is_arrow: true );
		self::$longText = new Func( self::longText( ... ), 'longText', 0, is_arrow: true );
		self::$longSame = new Func( self::longSame( ... ), 'longSame', 0, is_arrow: true );
		self::$manyRows = new Func( self::manyRows( ... ), 'manyRows', 0, is_arrow: true );
		self::$manyComponents = new Func( self::manyComponents( ... ), 'manyComponents', 0, is_arrow: true );
		self::$manyObjects = new Func( self::manyObjects( ... ), 'manyObjects', 0, is_arrow: true );
		self::$context = new Func( self::context( ... ), 'context', 0, is_arrow: true );
		self::$actions = new Func( self::actions( ... ), 'actions', 0, is_arrow: true );
		self::$actionTwice = new Func( self::actionTwice( ... ), 'actionTwice', 0, is_arrow: true );
		self::$ids = new Func( self::ids( ... ), 'ids', 0, is_arrow: true );
		self::$toJson = new Func( self::toJson( ... ), 'toJson', 0, is_arrow: true );
		self::$noscript = new Func( self::noscript( ... ), 'noscript', 0, is_arrow: true );
		self::$links = new Func( self::links( ... ), 'links', 0, is_arrow: true );
		self::$lazyElement = new Func( self::lazyElement( ... ), 'lazyElement', 0, is_arrow: true );
		self::$zeroKeys = new Func( self::zeroKeys( ... ), 'zeroKeys', 0, is_arrow: true );
		self::$unicode = new Func( self::unicode( ... ), 'unicode', 0, is_arrow: true );
		self::$title = new Func( self::title( ... ), 'title', 0, is_arrow: true );
		return new Obj( array( 'actionTwice' => self::$actionTwice, 'actions' => self::$actions, 'arrays' => self::$arrays, 'bool' => self::$bool, 'clients' => self::$clients, 'collections' => self::$collections, 'colonNames' => self::$colonNames, 'component' => self::$component, 'context' => self::$context, 'cycle' => self::$cycle, 'cycleDeep' => self::$cycleDeep, 'cycleMap' => self::$cycleMap, 'cycleSet' => self::$cycleSet, 'dollar' => self::$dollar, 'formData' => self::$formData, 'fragment' => self::$fragment, 'ids' => self::$ids, 'iterableChild' => self::$iterableChild, 'iterators' => self::$iterators, 'keyed' => self::$keyed, 'keyedFragment' => self::$keyedFragment, 'lazyElement' => self::$lazyElement, 'links' => self::$links, 'list' => self::$list, 'longSame' => self::$longSame, 'longText' => self::$longText, 'manyComponents' => self::$manyComponents, 'manyObjects' => self::$manyObjects, 'manyRows' => self::$manyRows, 'nestedKeys' => self::$nestedKeys, 'noscript' => self::$noscript, 'nul' => self::$nul, 'number' => self::$number, 'shared' => self::$shared, 'sharedAcross' => self::$sharedAcross, 'sharedElement' => self::$sharedElement, 'sharedProps' => self::$sharedProps, 'slots' => self::$slots, 'suspense' => self::$suspense, 'suspenseKey' => self::$suspenseKey, 'tag' => self::$tag, 'text' => self::$text, 'title' => self::$title, 'toJson' => self::$toJson, 'undef' => self::$undef, 'unicode' => self::$unicode, 'values' => self::$values, 'wrappers' => self::$wrappers, 'zeroKeys' => self::$zeroKeys ) );
	}

	public static function Hello( $_this = null, $_1 = null ) {
		$_2 = Rt::pattern( $_1 );
		$name = Rt::get( $_2, 'name' );
		$children = Rt::get( $_2, 'children' );
		return new Element( 'p', array( 'children' => new Arr( array( 'Hello ', $name, $children ) ) ) );
	}

	public static function Item( $_this = null, $_3 = null ) {
		$_4 = Rt::pattern( $_3 );
		$n = Rt::get( $_4, 'n' );
		return new Element( 'li', array( 'children' => $n ) );
	}

	public static function Two( $_this = null ) {
		return new Arr( array( new Element( 'i', array( 'children' => '1' ), 'a' ), new Element( 'i', array( 'children' => '2' ), 'b' ) ) );
	}

	public static function Nested( $_this = null, $_5 = null ) {
		$_6 = Rt::pattern( $_5 );
		$depth = Rt::get( $_6, 'depth' );
		return ( Rt::truthy( $depth ) ? new Element( self::$Nested, array( 'depth' => Rt::sub( $depth, 1 ) ), Rt::add( 'd', $depth ) ) : new Element( 'em', array( 'children' => 'end' ) ) );
	}

	public static function Un( $_this = null ) {
		return new Element( self::$Two, array() );
	}

	public static function Id( $_this = null ) {
		return new Element( 'label', array(
			'htmlFor' => \WordPress\React\Api\React::useId( null ),
			'children' => new Arr( array( \WordPress\React\Api\React::useId( null ), \WordPress\React\Api\React::useMemo( null, new Func( static function ( $_ = null ) {
				return 4;
			}, '', 0, is_arrow: true ), new Arr() ), Rt::call( \WordPress\React\Api\React::useCallback( null, new Func( static function ( $_ = null ) {
				return 5;
			}, '', 0, is_arrow: true ) ), null ) ) ),
		) );
	}

	public static function c( $_ = null, $name_2 = null ) {
		return Rt::call( Modules::get( '@wordpress/react-server' )->get( 'client' ), null, '/clients.js', $name_2 );
	}

	public static function text( $_ = null ) {
		return 'hello';
	}

	public static function number( $_ = null ) {
		return 5;
	}

	public static function nul( $_ = null ) {
		return Nil::Null;
	}

	public static function undef( $_ = null ) {
		return null;
	}

	public static function bool( $_ = null ) {
		return true;
	}

	public static function dollar( $_ = null ) {
		return '$money';
	}

	public static function list( $_ = null ) {
		return new Arr( array( 'a', 1, Nil::Null, new Element( 'b', array( 'children' => 'x' ), 'x' ) ) );
	}

	public static function tag( $_ = null ) {
		return new Element( 'div', array(
			'className' => 'a',
			'id' => null,
			'data-x' => Nil::Null,
			'children' => new Arr( array( new Element( 'span', array( 'children' => '1' ) ), 2, '$3' ) ),
		) );
	}

	public static function fragment( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( 'i', array( 'children' => '1' ) ), new Element( 'i', array( 'children' => '2' ) ) ) ),
		) );
	}

	public static function keyedFragment( $_ = null ) {
		return new Element( Modules::get( 'react' )->get( 'Fragment' ), array( 'children' => new Element( 'i', array( 'children' => '1' ) ) ), 'k' );
	}

	public static function component( $_ = null ) {
		return new Element( self::$Hello, array( 'name' => 'you', 'children' => new Element( 'b', array( 'children' => '!' ) ) ) );
	}

	public static function keyed( $_ = null ) {
		return new Element( 'ul', array(
			'children' => Rt::invoke( new Arr( array( 1, 2, 3 ) ), 'map', new Func( static function ( $_ = null, $n_2 = null ) {
				return new Element( self::$Item, array( 'n' => $n_2 ), Element::key( $n_2 ) );
			}, '', 1, is_arrow: true ) ),
		) );
	}

	public static function arrays( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( self::$Two, array() ), new Element( self::$Two, array(), 'z' ), new Element( self::$Item, array( 'n' => new Element( self::$Two, array(), 'w' ) ), 'q' ) ) ),
		) );
	}

	public static function nestedKeys( $_ = null ) {
		return new Element( self::$Nested, array( 'depth' => 4 ) );
	}

	public static function slots( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( self::$Un, array() ), new Element( self::$Un, array(), 'u' ), new Element( self::$Hello, array( 'name' => 'a', 'children' => new Element( self::$Un, array() ) ) ) ) ),
		) );
	}

	public static function wrappers( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( self::$M, array( 'a' => 1 ) ), new Element( self::$F, array( 'a' => 2 ) ), new Element( Modules::get( 'react' )->get( 'StrictMode' ), array( 'children' => new Element( self::$M, array( 'a' => 3 ) ) ) ) ) ),
		) );
	}

	public static function clients( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( self::$Counter, array( 'start' => 3, 'children' => 'c' ) ), new Element( self::$Counter, array(), 'k' ), new Element( self::$Box, array(
				'a' => 1,
				'b' => 'two',
				'c' => new Arr( array( 1, new Obj( array( 'd' => Nil::Null ) ) ) ),
				'children' => new Element( self::$Hello, array( 'name' => 'in' ) ),
			) ), new Element( self::$Main, array( 'title' => 't' ) ) ) ),
		) );
	}

	public static function suspense( $_ = null ) {
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
			'fallback' => new Element( 'i', array( 'children' => 'wait' ) ),
			'children' => new Element( self::$Hello, array( 'name' => 's' ) ),
		) );
	}

	public static function suspenseKey( $_ = null ) {
		return new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'fallback' => Nil::Null, 'children' => new Element( self::$Un, array() ) ), 's' );
	}

	public static function values( $_ = null ) {
		return new Element( self::$Show, array(
			'a' => null,
			'b' => Nil::Null,
			'c' => -0.0,
			'd' => 0,
			'e' => INF,
			'f' => -INF,
			'g' => NAN,
			'h' => 1.5,
			'i' => 1e+21,
			'j' => true,
			'k' => '$x',
			'l' => new BigInt( '12345678901234567890' ),
			'm' => Rt::construct( Realm::read( 'Date' ), array( 1700000000123 ) ),
			'n' => Rt::construct( Realm::read( 'Date' ), array( NAN ) ),
			'o' => Rt::invoke( Realm::read( 'Symbol' ), 'for', 'hi' ),
			'p' => Rt::construct( Realm::read( 'Error' ), array( 'secret' ) ),
			'q' => 1e-7,
			'r' => ( 0.1 + 0.2 ),
		) );
	}

	public static function collections( $_ = null ) {
		return new Element( self::$Show, array(
			'a' => Rt::construct( Realm::read( 'Map' ), array( new Arr( array( new Arr( array( 'x', 1 ) ), new Arr( array( new Obj( array( 'y' => 1 ) ), Rt::construct( Realm::read( 'Set' ), array( new Arr( array( 1, 'b' ) ) ) ) ) ) ) ) ) ),
			'b' => Rt::construct( Realm::read( 'Set' ), array( new Arr( array( '$a', Nil::Null, null ) ) ) ),
			'c' => new Arr( array( new Arr(), new Obj(), new Arr( array( new Arr() ) ) ) ),
		) );
	}

	public static function formData( $_ = null ) {
		$f = Rt::construct( Realm::read( 'FormData' ) );
		Rt::invoke( $f, 'append', 'a', '1' );
		Rt::invoke( $f, 'append', 'a', '2' );
		Rt::invoke( $f, 'append', 'b', '$' );
		return new Element( self::$Show, array( 'f' => $f ) );
	}

	public static function iterators( $_ = null ) {
		$it = Rt::invoke( new Arr( array( 1, 2 ) ), Rt::get( Realm::read( 'Symbol' ), 'iterator' ) );
		return new Element( self::$Show, array(
			'a' => $it,
			'b' => Rt::call( Rt::generator( static function ( $_this = null ) {
				( yield 'x' );
				( yield 'y' );
			}, '', 0 ), null ),
		) );
	}

	public static function iterableChild( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( Rt::construct( Realm::read( 'Set' ), array( new Arr( array( 'a', 'b' ) ) ) ), Rt::call( Rt::generator( static function ( $_this = null ) {
				( yield 'x' );
				( yield 'y' );
			}, '', 0 ), null ) ) ),
		) );
	}

	public static function shared( $_ = null ) {
		$o = new Obj( array( 'deep' => new Obj( array( 'x' => 1 ) ) ) );
		return new Element( self::$Same, array(
			'a' => $o,
			'b' => $o,
			'list' => new Arr( array( Rt::get( $o, 'deep' ), Rt::get( $o, 'deep' ), Rt::get( $o, 'deep' ) ) ),
		) );
	}

	public static function sharedAcross( $_ = null ) {
		$o_2 = new Obj( array( 'x' => new Arr( array( 1 ) ) ) );
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( self::$Show, array( 'v' => $o_2 ) ), new Element( self::$Show, array( 'v' => $o_2, 'w' => Rt::get( $o_2, 'x' ) ) ) ) ),
		) );
	}

	public static function sharedElement( $_ = null ) {
		$e = new Element( 'b', array( 'children' => 'same' ) );
		return new Element( 'div', array(
			'children' => new Arr( array( $e, $e, new Element( self::$Box, array( 'x' => 1, 'children' => $e ) ) ) ),
		) );
	}

	public static function sharedProps( $_ = null ) {
		$p = new Obj( array( 'style' => new Obj( array( 'color' => 'red' ) ) ) );
		return new Element( 'div', array(
			'children' => new Arr( array( Element::jsx( 'p', Rt::merge( $p ) ), Element::jsx( 'p', Rt::merge( $p ) ) ) ),
		) );
	}

	public static function colonNames( $_ = null ) {
		$o_3 = new Obj( array( 'z' => 1 ) );
		return new Element( self::$Show, array( 'v' => new Obj( array( 'a:b' => $o_3, 'c' => $o_3, 'q\'"' => $o_3, 'd' => $o_3 ) ) ) );
	}

	public static function cycle( $_ = null ) {
		$o_4 = new Obj( array( 'name' => 'o' ) );
		Rt::set( $o_4, 'self', $o_4 );
		return new Element( self::$Same, array( 'a' => $o_4, 'b' => Rt::get( $o_4, 'self' ) ) );
	}

	public static function cycleDeep( $_ = null ) {
		$a_4 = new Obj( array( 'n' => 1 ) );
		$b = new Obj( array( 'a' => $a_4, 'n' => 2 ) );
		Rt::set( $a_4, 'b', $b );
		return new Element( self::$Same, array( 'a' => $a_4, 'b' => Rt::get( $b, 'a' ) ) );
	}

	public static function cycleMap( $_ = null ) {
		$m = Rt::construct( Realm::read( 'Map' ) );
		$o_5 = new Obj( array( 'm' => $m, 'n' => 1 ) );
		Rt::invoke( $m, 'set', 'o', $o_5 );
		return new Element( self::$Same, array( 'a' => $o_5, 'b' => $o_5 ) );
	}

	public static function cycleSet( $_ = null ) {
		$o_6 = new Obj( array( 'n' => 1 ) );
		Rt::set( $o_6, 's', Rt::construct( Realm::read( 'Set' ), array( new Arr( array( $o_6 ) ) ) ) );
		return new Element( self::$Same, array( 'a' => $o_6, 'b' => $o_6 ) );
	}

	public static function longText( $_ = null ) {
		return new Element( 'p', array( 'title' => Rt::invoke( 'x', 'repeat', 2000 ), 'children' => Rt::invoke( 'é', 'repeat', 1500 ) ) );
	}

	public static function longSame( $_ = null ) {
		$t = Rt::invoke( 'y', 'repeat', 1100 );
		return new Element( 'div', array( 'children' => new Arr( array( $t, $t ) ) ) );
	}

	public static function manyRows( $_ = null ) {
		return new Element( 'ul', array(
			'children' => ArrayProto::from( null, new Obj( array( 'length' => 200 ) ), new Func( static function ( $_ = null, $__2 = null, $i = null ) {
				return new Element( 'li', array( 'className' => 'item', 'children' => Rt::add( 'text number ', $i ) ), Element::key( $i ) );
			}, '', 2, is_arrow: true ) ),
		) );
	}

	public static function manyComponents( $_ = null ) {
		return new Element( 'ul', array(
			'children' => ArrayProto::from( null, new Obj( array( 'length' => 120 ) ), new Func( static function ( $_ = null, $__3 = null, $i_2 = null ) {
				return new Element( self::$Hello, array(
					'name' => Rt::add( 'person number ', $i_2 ),
					'children' => new Element( self::$Counter, array( 'start' => $i_2 ) ),
				), Element::key( $i_2 ) );
			}, '', 2, is_arrow: true ) ),
		) );
	}

	public static function manyObjects( $_ = null ) {
		$all = ArrayProto::from( null, new Obj( array( 'length' => 150 ) ), new Func( static function ( $_ = null, $__4 = null, $i_3 = null ) {
			return new Obj( array( 'id' => $i_3, 'label' => Rt::add( 'object ', $i_3 ) ) );
		}, '', 2, is_arrow: true ) );
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( self::$Show, array( 'all' => $all ) ), new Element( self::$Show, array( 'some' => Rt::invoke( $all, 'slice', 100, 105 ) ) ) ) ),
		) );
	}

	public static function context( $_ = null ) {
		return new Element( self::$ThemeProvider, array( 'value' => 'dark', 'children' => new Element( self::$Themed, array() ) ) );
	}

	public static function actions( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( self::$Form, array( 'action' => self::$act, 'children' => 'x' ) ), new Element( self::$Form, array(
				'action' => Rt::invoke( self::$act, 'bind', Nil::Null, 1, new Obj( array( 'a' => new Arr( array( 2 ) ) ) ) ),
			) ), new Element( self::$State, array( 'action' => self::$act ) ), new Element( self::$State, array(
				'action' => Rt::invoke( self::$act, 'bind', Nil::Null, Rt::construct( Realm::read( 'Map' ), array( new Arr( array( new Arr( array( 1, 'x' ) ) ) ) ) ), '$y' ),
			) ) ) ),
		) );
	}

	public static function actionTwice( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( self::$Show, array( 'a' => self::$act, 'b' => self::$act ) ), new Element( 'form', array( 'action' => self::$act ) ) ) ),
		) );
	}

	public static function ids( $_ = null ) {
		return new Obj( array(
			'node' => new Element( 'div', array(
				'children' => new Arr( array( new Element( self::$Id, array() ), new Element( self::$Id, array() ) ) ),
			) ),
			'options' => new Obj( array( 'identifierPrefix' => 'p-' ) ),
		) );
	}

	public static function toJson( $_ = null ) {
		return new Element( self::$Show, array(
			'v' => new Obj( array(
				'toJSON' => new Func( static function ( $_this = null ) {
					return new Obj( array( 'shown' => 1 ) );
				}, 'toJSON', 0 ),
			) ),
		) );
	}

	public static function noscript( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( 'noscript', array( 'children' => new Element( 'img', array( 'src' => '/a.png' ) ) ) ), new Element( 'picture', array( 'children' => new Element( 'img', array( 'src' => '/b.png' ) ) ) ), new Element( 'img', array( 'src' => '/c.png' ) ), new Element( 'img', array( 'src' => '/c.png' ) ), new Element( 'img', array( 'src' => '/d.png', 'loading' => 'lazy' ) ), new Element( 'img', array( 'src' => 'data:x' ) ), new Element( 'img', array( 'srcSet' => '/e.png 2x', 'sizes' => '1px', 'crossOrigin' => 'anonymous' ) ) ) ),
		) );
	}

	public static function links( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( 'link', array( 'rel' => 'preload', 'href' => '/a.woff', 'as' => 'font', 'type' => 'font/woff2' ) ), new Element( 'link', array( 'rel' => 'stylesheet', 'href' => '/s.css', 'precedence' => 'default' ) ), new Element( 'link', array( 'rel' => 'modulepreload', 'href' => '/m.js' ) ), new Element( 'link', array( 'rel' => 'stylesheet', 'href' => '/t.css', 'itemProp' => 'x' ) ) ) ),
		) );
	}

	public static function lazyElement( $_ = null ) {
		return new Element( 'div', array(
			'children' => \WordPress\React\Api\React::lazy( null, new Func( static function ( $_ = null ) {
				return new Obj( array(
					'then' => new Func( static function ( $_this = null, $r = null ) {
						Rt::call( $r, null, new Obj( array( 'default' => new Element( 'b', array( 'children' => 'lazy' ) ) ) ) );
					}, 'then', 1 ),
				) );
			}, '', 0, is_arrow: true ) ),
		) );
	}

	public static function zeroKeys( $_ = null ) {
		return new Element( self::$Show, array( 'v' => new Obj( array( '2' => 'b', '1' => 'a', 'z' => 0, '__proto' => 1 ) ) ) );
	}

	public static function unicode( $_ = null ) {
		return new Element( self::$Show, array( 'v' => "a\u{2028}b\x00c😀</script>" ) );
	}

	public static function title( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( 'title', array( 'children' => 'x' ) ), new Element( 'meta', array( 'name' => 'a', 'content' => 'b' ) ) ) ),
		) );
	}

}

return Module_5dcc803c1deda2c0::init();
