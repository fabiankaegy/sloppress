<?php
// This file is generated. Do not edit it.

namespace WordPress\React\Compiled;

use WordPress\React\{Element, Modules};
use WordPress\React\JS\{Accessor, Arr, ArrayProto, AsyncGen, BigInt, Func, Gen, Json, MathApi, Nil, NumberProto, Obj, ObjectApi, Promise, Realm, RegExp, Rt, StringProto, Sym};

final class Module_4ba2eaed41b1fdff {
	public static $vs = null;
	public static $j = null;
	public static $A = null;
	public static $B = null;
	public static $E2 = null;
	public static $hoistedVar = null;
	public static $log = null;
	public static $a = null;
	public static $c = null;
	public static $rest = null;
	public static $others = null;
	public static $x = null;
	public static $y = null;
	public static $zs = null;
	public static $defaults = null;
	public static $fns = null;
	public static $fo = null;
	public static $counter = null;
	public static $inc = null;
	public static $hoisted = null;
	public static $o = null;
	public static $bb = null;
	public static $gen = null;
	public static $g = null;
	public static $outer = null;
	public static $obj = null;
	public static $u = null;
	public static $tag = null;
	public static $m = null;
	public static $ws = null;
	public static $sleep = null;
	public static $p = null;
	public static $Foo = null;
	public static $bar = null;
	public static $template_1 = null;

	public static function init(): Obj {
		self::$defaults = new Func( self::defaults( ... ), 'defaults', 0 );
		self::$hoisted = new Func( self::hoisted( ... ), 'hoisted', 0 );
		self::$gen = Rt::generator( static function ( $_this = null, $n = null ) {
			$r_2 = 0;
			try {
				while ( ( Rt::lt( $r_2, $n ) ) ) {
					$got = ( yield [ ( $r_2 = Rt::increase( $_3 = Rt::numeric( $r_2 ), 1 ) ), $_3 ][1] );
					if ( Rt::truthy( $got ) ) {
						( $r_2 = $got );
					}
				}
				return 'done';
			} finally {
				self::log( null, 'cleanup' );
			}
		}, 'gen', 1 );
		self::$outer = Rt::generator( static function ( $_this = null ) {
			( yield ( yield from Gen::delegate( ( self::$gen->call )( null, 2 ) ) ) );
			( yield from Gen::delegate( new Arr( array( 7, 8 ) ) ) );
		}, 'outer', 0 );
		self::$Foo = new Func( self::Foo( ... ), 'Foo', 0 );
		self::$log = new Func( self::log( ... ), 'log', 0, is_arrow: true );
		self::log( null, '12', 12, Rt::div( 1, 0 ), Rt::div( -1, 0 ), NAN, 1, -1, 1024, Rt::div( 1, 3 ), 1e+21, 2.5, ( 0.1 + 0.2 ), true, ObjectApi::is( null, -0.0, 0 ) );
		self::log( null, 'a', 'b', 0, 'd', '', 'truthy', 1, 2, false, false );
		self::log( null, true, false, true, false, ( Rt::loose( new Arr( array( 1 ) ), 1 ) ), false, true, true );
		self::log( null, 'object', 'undefined', 'number', 'string', 'function', 'object', Rt::typeof( Rt::call( Realm::read( 'Symbol' ), null ) ), 'bigint', Rt::typeof( Realm::has( 'notDefined' ) ? Realm::global( 'notDefined' ) : null ) );
		$_4 = Rt::pattern( new Obj( array( 'a' => 1, 'b' => new Obj( array( 'd' => 2, 'e' => 3 ) ), 'f' => 4, 'g' => Nil::Null ) ) );
		self::$a = Rt::get( $_4, 'a' );
		$_5 = Rt::pattern( Rt::get( $_4, 'b' ) );
		self::$c = ( Rt::get( $_5, 'c' ) ) ?? 5;
		self::$rest = Rt::rest( $_5, array( 'c' ) );
		self::$others = Rt::rest( $_4, array( 'a', 'b' ) );
		self::log( null, self::$a, self::$c, self::$rest, self::$others );
		$_6 = Rt::list( new Arr( array( 1, 2, null, 4, 5 ) ) );
		self::$x = $_6[0] ?? null;
		self::$y = ( $_6[2] ?? null ) ?? 9;
		self::$zs = new Arr( array_slice( $_6, 3 ) );
		self::log( null, self::$x, self::$y, self::$zs );
		$_7 = Rt::take( new Arr( array( self::$y, self::$x ) ), 2 );
		self::$x = $_7[0] ?? null;
		self::$y = $_7[1] ?? null;
		self::log( null, self::$x, self::$y );
		self::log( null, self::defaults( null ), self::defaults( null, 5, new Obj( array( 'r' => Nil::Null ) ), 1, 2 ), Rt::get( self::$defaults, 'length' ), Rt::get( self::$defaults, 'name' ) );
		self::$fns = new Arr();
		$i = 0;
		$_8 = true;
		while ( true ) {
			if ( ! $_8 ) {
				$_10 = $i;
				unset( $i );
				$i = $_10;
				( $i = Rt::increase( $i, 1 ) );
			}
			$_8 = false;
			if ( ! ( ( Rt::lt( $i, 3 ) ) ) ) {
				break;
			}
			Rt::invoke( self::$fns, 'push', new Func( static function ( $_ = null ) use ( &$i ) {
				return $i;
			}, '', 0, is_arrow: true ) );
		}
		self::log( null, Rt::invoke( self::$fns, 'map', new Func( static function ( $_ = null, $f = null ) {
			return Rt::call( $f, null );
		}, '', 1, is_arrow: true ) ) );
		self::$vs = new Arr();
		self::$j = 0;
		for ( ; ( Rt::lt( self::$j, 3 ) ); ( self::$j = Rt::increase( self::$j, 1 ) ) ) {
			Rt::invoke( self::$vs, 'push', new Func( static function ( $_ = null ) {
				return self::$j;
			}, '', 0, is_arrow: true ) );
		}
		self::log( null, Rt::invoke( self::$vs, 'map', new Func( static function ( $_ = null, $f_2 = null ) {
			return Rt::call( $f_2, null );
		}, '', 1, is_arrow: true ) ) );
		self::$fo = new Arr();
		foreach ( Rt::iterate( new Arr( array( 'a', 'b' ) ) ) as $k ) {
			unset( $n_2 );
			$n_2 = $k;
			( $n_2 = Rt::add( $n_2, '!' ) );
			Rt::invoke( self::$fo, 'push', new Func( static function ( $_ = null ) use ( &$n_2, $k ) {
				return Rt::add( $n_2, $k );
			}, '', 0, is_arrow: true ) );
		}
		self::log( null, Rt::invoke( self::$fo, 'map', new Func( static function ( $_ = null, $f_3 = null ) {
			return Rt::call( $f_3, null );
		}, '', 1, is_arrow: true ) ) );
		self::$counter = 0;
		self::$inc = new Func( self::inc( ... ), 'inc', 0, is_arrow: true );
		self::inc( null );
		self::inc( null );
		self::log( null, self::$counter, self::$counter++, self::$counter--, --self::$counter, 5, Rt::neg( '5' ), -6, ! Rt::truthy( 0 ) );
		self::log( null, self::hoisted( null ) );
		self::$A = ( static function () {
			$_parent_ = null;
			$_class_ = Rt::defineClass( 'A', 1, $_parent_, false );
			$_proto_ = $_class_->props['prototype'];
			Rt::accessor( $_proto_, 'p', new Func( static function ( $_this = null ) {
				return Rt::getPrivate( $_this, "\x00#p:1" );
			}, 'p', 0, is_arrow: true ), null, Obj::NOT_ENUMERABLE );
			Rt::accessor( $_proto_, 'p', null, new Func( static function ( $_this = null, $v_2 = null ) {
				Rt::setPrivate( $_this, "\x00#p:1", Rt::mul( $v_2, 2 ) );
			}, 'p', 1, is_arrow: true ), Obj::NOT_ENUMERABLE );
			$_12 = new Func( static function ( $_this = null ) {
				return Rt::add( 'private', Rt::getPrivate( $_this, "\x00#p:1" ) );
			}, '#m', 0, is_arrow: true );
			Rt::method( $_proto_,'m', new Func( static function ( $_this = null ) {
				return Rt::call( Rt::getPrivate( $_13 = $_this, "\x00#m:1" ), $_13 );
			}, 'm', 0, is_arrow: true ) );
			Rt::method( $_class_,'s', new Func( static function ( $_this = null ) use ( $_class_ ) {
				return Rt::getPrivate( $_class_, "\x00#s:1" );
			}, 's', 0, is_arrow: true ) );
			Rt::method( $_proto_,'toString', new Func( static function ( $_this = null ) {
				return ( 'A(' . Rt::str( Rt::get( $_this, 'v' ) ) . ')' );
			}, 'toString', 0, is_arrow: true ) );
			Rt::method( $_class_,'isA', new Func( static function ( $_this = null, $o_2 = null ) {
				return Rt::hasPrivate( $o_2, "\x00#p:1" );
			}, 'isA', 1, is_arrow: true ) );
			$_fields_ = static function ( $_this ) use ( $_12 ) {
				Rt::privateMethod( $_this, "\x00#m:1", $_12 );
				$_this->props[ "\x00#p:1" ] = 1;
				$_this->define( 'y', Rt::add( Rt::getPrivate( $_this, "\x00#p:1" ), 1 ) );
			};
			$_class_->construct = static function ( $_target_, $v_3 = null ) use ( $_class_, $_fields_, $_parent_ ) {
				$_this = new Obj( array(), Rt::targetPrototype( $_target_ ) );
				if ( $_fields_ ) {
					$_fields_( $_this );
				}
				Rt::set( $_this, 'v', $v_3 );
				Rt::set( $_15 = $_class_, 'count', Rt::increase( Rt::get( $_15, 'count' ), 1 ) );
				return $_this;
			};
			( static function ( $_this ) {
				$_this->props[ 'count' ] = 0;
			} )( $_class_ );
			( static function ( $_this ) {
				$_this->props[ "\x00#s:1" ] = 7;
			} )( $_class_ );
			return $_class_;
		} )();
		self::$B = ( static function () {
			$_parent__2 = self::$A;
			$_class__2 = Rt::defineClass( 'B', 0, $_parent__2, true );
			$_proto__2 = $_class__2->props['prototype'];
			Rt::method( $_proto__2,'m', new Func( static function ( $_this = null ) use ( $_proto__2, $_class__2 ) {
				return Rt::add( 'B', Rt::call( Rt::superGet( $_proto__2, 'm', $_this ), $_this ) );
			}, 'm', 0, is_arrow: true ) );
			Rt::accessor( $_proto__2, 'p', new Func( static function ( $_this = null ) use ( $_proto__2, $_class__2 ) {
				return Rt::add( Rt::superGet( $_proto__2, 'p', $_this ), 100 );
			}, 'p', 0, is_arrow: true ), null, Obj::NOT_ENUMERABLE );
			Rt::method( $_class__2,'s', new Func( static function ( $_this = null ) use ( $_proto__2, $_class__2 ) {
				return Rt::add( Rt::call( Rt::superGet( $_class__2, 's', $_this ), $_this ), 1 );
			}, 's', 0, is_arrow: true ) );
			$_fields__2 = static function ( $_this ) {
				$_this->define( 'z', 3 );
			};
			$_class__2->construct = static function ( $_target__2 ) use ( $_parent__2, $_fields__2 ) {
				$_this = null;
				[ $_this = Rt::construct( $_parent__2, array( 'b' ), $_target__2 ), $_fields__2 ? $_fields__2( $_this ) : null, $_this ][2];
				Rt::set( $_this, 'w', 1 );
				return $_this;
			};
			return $_class__2;
		} )();
		self::$o = Rt::construct( self::$A, array( 1 ) );
		Rt::set( self::$o, 'p', 5 );
		self::$bb = Rt::construct( self::$B );
		self::log( null, self::$o, Rt::get( self::$o, 'p' ), Rt::invoke( self::$o, 'm' ), Rt::str( self::$o ), Rt::get( self::$A, 'count' ), Rt::invoke( self::$A, 's' ), self::$bb, Rt::invoke( self::$bb, 'm' ), Rt::get( self::$bb, 'p' ), Rt::invoke( self::$B, 's' ), Rt::instanceof( self::$bb, self::$A ), Rt::instanceof( self::$o, self::$B ), Rt::invoke( self::$A, 'isA', self::$bb ), Rt::invoke( self::$A, 'isA', new Obj() ), Rt::get( self::$B, 'name' ), ObjectApi::keys( null, self::$bb ) );
		self::$E2 = ( static function () {
			$_parent__3 = Realm::read( 'Error' );
			$_class__3 = Rt::defineClass( 'E2', 1, $_parent__3, true );
			$_proto__3 = $_class__3->props['prototype'];
			$_fields__3 = null;
			$_class__3->construct = static function ( $_target__3, $m_2 = null ) use ( $_parent__3, $_fields__3 ) {
				$_this = null;
				[ $_this = Rt::construct( $_parent__3, array( $m_2 ), $_target__3 ), $_fields__3 ? $_fields__3( $_this ) : null, $_this ][2];
				Rt::set( $_this, 'name', 'E2' );
				return $_this;
			};
			return $_class__3;
		} )();
		try {
			throw Rt::throwable( Rt::construct( self::$E2, array( 'boom' ) ) );
		} catch ( \Throwable $_16 ) {
			$e = Rt::caught( $_16 );
			self::log( null, Rt::instanceof( $e, self::$E2 ), Rt::instanceof( $e, Realm::read( 'Error' ) ), Rt::get( $e, 'message' ), Rt::display( $e ) );
		} finally {
			self::log( null, 'finally' );
		}
		try {
			Rt::get( Nil::Null, 'x' );
		} catch ( \Throwable $_17 ) {
			$e_2 = Rt::caught( $_17 );
			self::log( null, Rt::get( $e_2, 'name' ), Rt::get( $e_2, 'message' ) );
		}
		try {
			Rt::call( Realm::read( 'undefinedFn' ), null );
		} catch ( \Throwable $_18 ) {
			$_19 = Rt::pattern( Rt::caught( $_18 ) );
			$name = Rt::get( $_19, 'name' );
			$message = Rt::get( $_19, 'message' );
			self::log( null, $name, $message );
		}
		try {
			Rt::invoke( new Obj(), 'foo' );
		} catch ( \Throwable $_20 ) {
			$e_3 = Rt::caught( $_20 );
			self::log( null, Rt::get( $e_3, 'name' ) );
		}
		self::log( null, new Arr( array( ...Rt::list( ( self::$gen->call )( null, 3 ) ) ) ) );
		self::$g = ( self::$gen->call )( null, 10 );
		self::log( null, Rt::invoke( self::$g, 'next' ), Rt::invoke( self::$g, 'next', 5 ), Rt::invoke( self::$g, 'return', 'early' ), Rt::invoke( self::$g, 'next' ) );
		foreach ( Rt::each( ( self::$gen->call )( null, 5 ) ) as $v_4 ) {
			if ( ( ( Rt::same( $v_4, 1 ) ) ) ) {
				break;
			}
		}
		self::log( null, new Arr( array( ...Rt::list( ( self::$outer->call )( null ) ) ) ) );
		self::log( null, Rt::call( new Func( static function ( $_ = null, $a_2 = null, $b = null ) {
			return Rt::add( $a_2, $b );
		}, '', 2, is_arrow: true ), null, ...Rt::list( new Arr( array( 1, 2 ) ) ) ), MathApi::max( null, ...Rt::list( new Arr( array( 1, 5, 3 ) ) ) ), Rt::get( new Arr( array( ...Rt::list( 'héllo😀' ) ) ), 'length' ), 7, Rt::invoke( '😀', 'charCodeAt', 1 ), ( ( Rt::invoke( '😀', 'slice', 0, 1 ) ) === ( "\xed\xa0\xbd" ) ), Rt::invoke( 'abc', 'at', -1 ) );
		$_21 = 3;
		switch ( true ) {
			case Rt::same( $_21, 3 ):
				self::log( null, 'three' );
				self::log( null, 'four' );
		}
		$_22 = 'z';
		switch ( true ) {
			default:
				self::log( null, 'default' );
				self::log( null, 'fall' );
		}
		$i_2 = 0;
		for ( ; ( ( $i_2 < 3 ) ); ++$i_2 ) {
			$k_2 = 0;
			for ( ; ( ( $k_2 < 3 ) ); ++$k_2 ) {
				if ( ( ( Rt::same( $k_2, 1 ) ) ) ) {
					continue 2;
				}
				if ( ( ( Rt::same( $i_2, 2 ) ) ) ) {
					break 2;
				}
				self::log( null, $i_2, $k_2 );
			}
		}
		$i_3 = 0;
		for ( ; ( ( $i_3 < 4 ) ); ++$i_3 ) {
			$_23 = $i_3;
			switch ( true ) {
				case Rt::same( $_23, 1 ):
					continue 2;
				case Rt::same( $_23, 2 ):
					break;
				default:
					self::log( null, 'sw', $i_3 );
			}
		}
		self::$obj = new Obj( array(
			'full' => new Accessor( new Func( static function ( $_this = null ) {
				return Rt::add( Rt::get( $_this, 'first' ), 1 );
			}, 'full', 0 ), null ),
			'first' => 1,
			Rt::key( 'comp' ) => 2,
			'm' => new Func( static function ( $_this = null ) {
				return Rt::get( $_this, 'first' );
			}, 'm', 0 ),
			'2' => 'two',
			'1' => 'one',
		) );
		self::log( null, self::$obj, Rt::get( self::$obj, 'full' ), Rt::get( ObjectApi::entries( null, self::$obj ), 'length' ), Rt::in( 'first', self::$obj ), Rt::delete( self::$obj, 'first' ), Rt::get( self::$obj, 'first' ) );
		self::log( null, ( null === ( $_24 = Rt::nn( self::$obj ) ) ? null : ( null === ( $_25 = Rt::nn( Rt::get( $_24, 'nope' ) ) ) ? null : Rt::get( Rt::get( $_25, 'deep' ), 'er' ) ) ), ( null === ( $_27 = Rt::nn( Rt::get( $_26 = self::$obj, 'nope' ) ) ) ? null : Rt::call( $_27, $_26 ) ), ! ( ( ( null === ( $_28 = Rt::nn( self::$obj ) ) ? null : Rt::get( $_28, 'm' ) ) ) === ( null ) ), ( null === ( $_30 = Rt::nn( Rt::get( $_29 = self::$obj, 'm' ) ) ) ? null : Rt::call( $_30, $_29 ) ) );
		( self::$u = Rt::nn( self::$u ) ?? 4 );
		( self::$u = ( Rt::truthy( $_31 = self::$u ) ? $_31 : 5 ) );
		( self::$u = ( Rt::truthy( $_32 = self::$u ) ? 6 : $_32 ) );
		self::log( null, self::$u );
		Rt::set( $_33 = self::$obj, 'cnt', Rt::nn( Rt::get( $_33, 'cnt' ) ) ?? 1 );
		Rt::set( $_34 = self::$obj, 'cnt', Rt::add( Rt::get( $_34, 'cnt' ), 2 ) );
		Rt::set( $_36 = self::$obj, 'cnt', Rt::increase( Rt::get( $_36, 'cnt' ), 1 ) );
		self::log( null, Rt::get( self::$obj, 'cnt' ) );
		self::$tag = new Func( self::tag( ... ), 'tag', 1, is_arrow: true );
		self::log( null, Rt::call( self::$tag, null, self::$template_1 ??= Rt::template( array( 'a', "\n", 'c' ), array( 'a', '\\n', 'c' ) ), 1, 2 ), 'x1,2y[object Object]' );
		self::log( null, Rt::invoke( new Arr( array( 3, 1, 2 ) ), 'sort' ), Rt::invoke( new Arr( array( 10, 9, 1 ) ), 'sort' ), Rt::invoke( new Arr( array( 10, 9, 1 ) ), 'sort', new Func( static function ( $_ = null, $a_3 = null, $b_2 = null ) {
			return Rt::sub( $a_3, $b_2 );
		}, '', 2, is_arrow: true ) ), Rt::invoke( new Arr( array( 1, 2, 3 ) ), 'reduce', new Func( static function ( $_ = null, $a_4 = null, $b_3 = null ) {
			return Rt::add( $a_4, $b_3 );
		}, '', 2, is_arrow: true ) ), Rt::invoke( new Arr( array( new Arr( array( 1, new Arr( array( 2 ) ) ) ), 3 ) ), 'flat', INF ), Rt::invoke( new Arr( array( 1, 2, 3, 4 ) ), 'splice', 1, 2 ), Rt::invoke( new Arr( array( 1, 2, 3 ) ), 'includes', 2 ), ArrayProto::from( null, new Obj( array( 'length' => 3 ) ), new Func( static function ( $_ = null, $__2 = null, $i_4 = null ) {
			return Rt::mul( $i_4, 2 );
		}, '', 2, is_arrow: true ) ) );
		self::log( null, Rt::invoke( 'a-b-c', 'split', '-' ), Rt::invoke( 'aXbX', 'replace', new RegExp( 'x', 'gi' ), new Func( static function ( $_ = null, $m_3 = null ) {
			return Rt::add( $m_3, '!' );
		}, '', 1, is_arrow: true ) ), Rt::invoke( 'John Smith', 'replace', new RegExp( '(\\w+)\\s(\\w+)', '' ), '$2, $1' ), Rt::invoke( 'x', 'padStart', 3, 'ab' ), ( null === ( $_37 = Rt::nn( Rt::invoke( new RegExp( '(?<y>\\d{4})-(?<m>\\d\\d)', '' ), 'exec', 'on 2024-05' ) ) ) ? null : Rt::get( Rt::get( $_37, 'groups' ), 'y' ) ), Rt::invoke( 'a1b2', 'match', new RegExp( '\\d', 'g' ) ), Rt::invoke( 'test', 'search', new RegExp( 's', '' ) ) );
		self::$m = Rt::construct( Realm::read( 'Map' ), array( new Arr( array( new Arr( array( 'a', 1 ) ), new Arr( array( NAN, 2 ) ) ) ) ) );
		Rt::invoke( self::$m, 'set', 'b', new Obj( array( 'x' => 1 ) ) );
		self::log( null, Rt::invoke( self::$m, 'get', NAN ), Rt::get( self::$m, 'size' ), Rt::get( new Arr( array( ...Rt::list( Rt::invoke( self::$m, 'keys' ) ) ) ), 'length' ), new Arr( array( ...Rt::list( Rt::construct( Realm::read( 'Set' ), array( new Arr( array( 1, 1, 2, '1' ) ) ) ) ) ) ) );
		Rt::invoke( self::$m, 'forEach', new Func( static function ( $_ = null, $v_6 = null, $k_3 = null ) {
			return self::log( null, $k_3 );
		}, '', 2, is_arrow: true ) );
		self::$ws = Rt::construct( Realm::read( 'WeakMap' ) );
		Rt::invoke( self::$ws, 'set', self::$m, 1 );
		self::log( null, Rt::invoke( self::$ws, 'get', self::$m ), Rt::invoke( self::$ws, 'has', new Obj() ) );
		self::log( null, Json::stringify( null, new Obj( array(
			'a' => new Arr( array( 1, new Obj( array(
				'b' => null,
				'c' => Nil::Null,
				'd' => new Func( static function ( $_ = null ) {
					return 1;
				}, 'd', 0, is_arrow: true ),
				'e' => NAN,
				'f' => Rt::construct( Realm::read( 'Date' ), array( 0 ) ),
			) ) ) ),
			'k"' => "v\n</script>",
		) ) ), Json::stringify( null, new Arr( array( 1, new Obj( array( 'a' => 2 ) ) ) ), Nil::Null, 2 ), Json::parse( null, '{"a":[1,2,{"b":null}],"1":1.0}' ) );
		self::$sleep = new Func( self::sleep( ... ), 'sleep', 2, is_arrow: true );
		Rt::invoke( Rt::invoke( Rt::call( Rt::asyncFunction( Rt::async( static function ( $_ = null ) {
			self::log( null, 'start' );
			$r_4 = Promise::await( Rt::invoke( Realm::read( 'Promise' ), 'all', new Arr( array( self::sleep( null, 20, 'slow' ), self::sleep( null, 5, 'fast' ), 3 ) ) ) );
			self::log( null, $r_4 );
			try {
				Promise::await( Rt::invoke( Realm::read( 'Promise' ), 'reject', Rt::construct( Realm::read( 'TypeError' ), array( 'no' ) ) ) );
			} catch ( \Throwable $_38 ) {
				$e_4 = Rt::caught( $_38 );
				self::log( null, Rt::get( $e_4, 'name' ) );
			}
			foreach ( AsyncGen::iterate( Rt::call( Rt::asyncGenerator( static function ( $_this = null ) {
				( yield 1 );
				Promise::await( self::sleep( null, 1 ) );
				( yield 2 );
			}, '', 0 ), null ) ) as $v_8 ) {
				self::log( null, 'av', $v_8 );
			}
			return 'end';
		} ), '', 0 ), null ), 'then', self::$log ), 'finally', new Func( static function ( $_ = null ) {
			return self::log( null, 'fin' );
		}, '', 0, is_arrow: true ) );
		Rt::invoke( Rt::invoke( Realm::read( 'Promise' ), 'resolve' ), 'then', new Func( static function ( $_ = null ) {
			return self::log( null, 'micro' );
		}, '', 0, is_arrow: true ) );
		Rt::call( Realm::read( 'setTimeout' ), null, new Func( static function ( $_ = null ) {
			return self::log( null, 'macro' );
		}, '', 0, is_arrow: true ), 0 );
		self::log( null, 'sync' );
		self::$p = Rt::construct( Realm::read( 'Proxy' ), array( new Obj(), new Obj( array(
			'get' => new Func( static function ( $_ = null, $t = null, $k_4 = null ) {
				return ( 'prop:' . ( Rt::display( $k_4 ) ) );
			}, 'get', 2, is_arrow: true ),
			'has' => new Func( static function ( $_ = null ) {
				return true;
			}, 'has', 0, is_arrow: true ),
		) ) ) );
		self::log( null, Rt::get( self::$p, 'foo' ), Rt::in( 'x', self::$p ) );
		self::log( null, Rt::invoke( 1234.5678, 'toFixed', 2 ), Rt::invoke( 255, 'toString', 2 ), Rt::invoke( 0.000001234, 'toString' ), Rt::call( Realm::read( 'parseInt' ), null, '12px' ), Rt::call( Realm::read( 'parseFloat' ), null, '1.5e3x' ), 0, 31, Rt::invoke( 25, 'toString', 36 ), Rt::invoke( 1e-7, 'toFixed', 10 ) );
		self::log( null, Rt::invoke( Rt::construct( Realm::read( 'Date' ), array( Rt::invoke( Realm::read( 'Date' ), 'UTC', 2024, 0, 31 ) ) ), 'toISOString' ), ( ( Rt::truthy( $_39 = Rt::invoke( Rt::construct( Realm::read( 'Date' ), array( '2024-02-30T00:00:00Z' ) ), 'getTime' ) ) ) ? $_39 : 'x' ), Rt::invoke( Rt::construct( Realm::read( 'Date' ), array( 2024, 0, 31 ) ), 'getMonth' ), Rt::invoke( Rt::construct( Realm::read( 'Date' ), array( '2024-03-05' ) ), 'getUTCDate' ) );
		self::log( null, Rt::invoke( new Arr( array( 1, 2, 3 ) ), 'toString' ), Rt::display( new Arr( array( 1, new Arr( array( 2, 3 ) ) ) ) ), Rt::display( new Obj() ), Rt::display( Nil::Null ), Rt::invoke( new Arr( array( null, Nil::Null, 1 ) ), 'join' ), '', '', '[object Object]', 1, NAN, 2 );
		do {
			self::log( null, 'in' );
			if ( Rt::truthy( self::$a ) ) {
				break;
			}
			self::log( null, 'never' );
		} while ( false );
		do {
			( self::$a = Rt::increase( self::$a, 1 ) );
		} while ( ( Rt::lt( self::$a, 5 ) ) );
		self::log( null, self::$a, null, 3 );
		self::log( null, self::$hoistedVar );
		self::$bar = new Func( self::bar( ... ), 'bar', 0, is_arrow: true );
		self::log( null, self::Foo( null ), self::bar( null ), Rt::get( self::$Foo, 'name' ), Rt::get( self::$bar, 'name' ) );
		return new Obj( array( 'bar' => self::$bar, 'default' => self::$Foo, 'renamed' => self::$a ) );
	}

	public static function defaults( $_this = null, $p_2 = null, $_1 = null, ...$more ) {
		$_arguments_ = new Arr( array_slice( func_get_args(), 1 ) );
		$p_2 ??= 1;
		$_1 ??= new Obj();
		$_2 = Rt::pattern( $_1 );
		$q = ( Rt::get( $_2, 'q' ) ) ?? Rt::add( $p_2, 1 );
		$r = Rt::get( $_2, 'r' );
		$more = new Arr( $more );
		return new Arr( array( $p_2, $q, $r, $more, Rt::get( $_arguments_, 'length' ) ) );
	}

	public static function hoisted( $_this = null ) {
		$later = new Func( static function ( $_this = null ) {
			return 'hoisted';
		}, 'later', 0 );
		return ( $later->call )( null );
	}

	public static function Foo( $_this = null ) {
		return self::$a;
	}

	public static function log( $_ = null, ...$v ) {
		$v = new Arr( $v );
		return Rt::invoke( Realm::read( 'console' ), 'log', ...Rt::list( Rt::invoke( $v, 'map', new Func( static function ( $_ = null, $x_2 = null ) {
			return ( ( ( ( ( ( Rt::typeof( $x_2 ) ) === ( 'object' ) ) ) && ( ! ( ( $x_2 ) === ( Nil::Null ) ) ) ) && ! ( Rt::instanceof( $x_2, Realm::read( 'Error' ) ) ) ) ? Json::stringify( null, $x_2 ) : Rt::display( $x_2 ) );
		}, '', 1, is_arrow: true ) ) ) );
	}

	public static function inc( $_ = null ) {
		return ++self::$counter;
	}

	public static function tag( $_ = null, $s = null, ...$v_5 ) {
		$v_5 = new Arr( $v_5 );
		return Rt::add( Rt::invoke( Rt::get( $s, 'raw' ), 'join', '|' ), Rt::invoke( $v_5, 'join', ',' ) );
	}

	public static function sleep( $_ = null, $ms = null, $v_7 = null ) {
		return Rt::construct( Realm::read( 'Promise' ), array( new Func( static function ( $_ = null, $r_3 = null ) use ( $v_7, $ms ) {
			return Rt::call( Realm::read( 'setTimeout' ), null, new Func( static function ( $_ = null ) use ( $r_3, $v_7 ) {
				return Rt::call( $r_3, null, $v_7 );
			}, '', 0, is_arrow: true ), $ms );
		}, '', 1, is_arrow: true ) ) );
	}

	public static function bar( $_ = null ) {
		return self::Foo( null );
	}

}

return Module_4ba2eaed41b1fdff::init();
