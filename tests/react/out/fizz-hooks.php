<?php
// This file is generated. Do not edit it.

namespace WordPress\React\Compiled;

use WordPress\React\{Element, Modules};
use WordPress\React\JS\{Accessor, Arr, ArrayProto, AsyncGen, BigInt, Func, Gen, Json, MathApi, Nil, NumberProto, Obj, ObjectApi, Promise, Realm, RegExp, Rt, StringProto, Sym};

final class Module_0fd48a79bcb2884d {
	public static $C = null;
	public static $Theme = null;
	public static $Other = null;
	public static $Show = null;
	public static $context = null;
	public static $classContext = null;
	public static $Id = null;
	public static $Ids = null;
	public static $ids = null;
	public static $Deep = null;
	public static $deepIds = null;
	public static $manyIds = null;
	public static $Counter = null;
	public static $rerender = null;
	public static $Loop = null;
	public static $infinite = null;
	public static $X = null;
	public static $rest = null;
	public static $outside = null;
	public static $noServerSnapshot = null;
	public static $lazyInit = null;
	public static $moreHooks = null;
	public static $useWrong = null;
	public static $compiled = null;

	public static function init(): Obj {
		self::$Counter = new Func( self::Counter( ... ), 'Counter', 0 );
		self::$Loop = new Func( self::Loop( ... ), 'Loop', 0 );
		self::$Theme = \WordPress\React\Api\React::createContext( null, 'light' );
		self::$Other = \WordPress\React\Api\React::createContext( null );
		self::$Show = new Func( self::Show( ... ), 'Show', 0, is_arrow: true );
		self::$context = new Func( self::context( ... ), 'context', 0, is_arrow: true );
		self::$C = ( static function () {
			$_parent_ = Modules::get( 'react' )->get( 'Component' );
			$_class_ = Rt::defineClass( 'C', 0, $_parent_, true );
			$_proto_ = $_class_->props['prototype'];
			Rt::method( $_proto_,'render', new Func( static function ( $_this = null ) {
				return Rt::get( $_this, 'context' );
			}, 'render', 0, is_arrow: true ) );
			$_fields_ = null;
			$_class_->construct = static function ( $target, ...$arguments ) use ( $_parent_, $_fields_ ) {
				$_this = Rt::construct( $_parent_, $arguments, $target );
				if ( $_fields_ ) {
					$_fields_( $_this );
				}
				return $_this;
			};
			( static function ( $_this ) {
				$_this->props[ 'contextType' ] = self::$Theme;
			} )( $_class_ );
			return $_class_;
		} )();
		self::$classContext = new Func( self::classContext( ... ), 'classContext', 0, is_arrow: true );
		self::$Id = new Func( self::Id( ... ), 'Id', 1, is_arrow: true );
		self::$Ids = new Func( self::Ids( ... ), 'Ids', 0, is_arrow: true );
		self::$ids = new Func( self::ids_2( ... ), 'ids', 0, is_arrow: true );
		self::$Deep = new Func( self::Deep( ... ), 'Deep', 1, is_arrow: true );
		self::$deepIds = new Func( self::deepIds( ... ), 'deepIds', 0, is_arrow: true );
		self::$manyIds = new Func( self::manyIds( ... ), 'manyIds', 0, is_arrow: true );
		self::$rerender = new Func( self::rerender( ... ), 'rerender', 0, is_arrow: true );
		self::$infinite = new Func( self::infinite( ... ), 'infinite', 0, is_arrow: true );
		self::$X = \WordPress\React\Api\React::forwardRef( null, new Func( static function ( $_this = null, $p = null, $ref = null ) {
			\WordPress\React\Api\React::useEffect( null, new Func( static function ( $_ = null ) {
				throw Rt::throwable( 1 );
			}, '', 0, is_arrow: true ) );
			\WordPress\React\Api\React::useLayoutEffect( null, new Func( static function ( $_ = null ) {
				throw Rt::throwable( 1 );
			}, '', 0, is_arrow: true ) );
			\WordPress\React\Api\React::useInsertionEffect( null, new Func( static function ( $_ = null ) {
				throw Rt::throwable( 1 );
			}, '', 0, is_arrow: true ) );
			\WordPress\React\Api\React::useImperativeHandle( null, $ref, new Func( static function ( $_ = null ) {
				return 1;
			}, '', 0, is_arrow: true ) );
			\WordPress\React\Api\React::useDebugValue( null, 1 );
			$_10 = Rt::take( \WordPress\React\Api\React::useTransition( null ), 2 );
			$pending = $_10[0] ?? null;
			$start = $_10[1] ?? null;
			$_11 = Rt::take( \WordPress\React\Api\React::useOptimistic( null, 'o', new Func( static function ( $_ = null ) {
				return 'x';
			}, '', 0, is_arrow: true ) ), 1 );
			$o = $_11[0] ?? null;
			$store = \WordPress\React\Api\React::useSyncExternalStore( null, new Func( static function ( $_ = null ) {
			}, '', 0, is_arrow: true ), new Func( static function ( $_ = null ) {
				return 'client';
			}, '', 0, is_arrow: true ), new Func( static function ( $_ = null ) {
				return 'server';
			}, '', 0, is_arrow: true ) );
			$_12 = Rt::take( \WordPress\React\Api\React::useActionState( null, Rt::asyncFunction( Rt::sync( static function ( $_ = null ) {
				return 1;
			} ), '', 0 ), 'init' ), 3 );
			$s_2 = $_12[0] ?? null;
			$action = $_12[1] ?? null;
			$p2 = $_12[2] ?? null;
			$f = Rt::call( Modules::get( 'react-dom' )->get( 'useFormStatus' ), null );
			$e = \WordPress\React\Api\React::useEffectEvent( null, new Func( static function ( $_ = null ) {
			}, '', 0, is_arrow: true ) );
			$errors = Rt::invoke( new Arr( array( new Func( static function ( $_ = null ) use ( $start ) {
				return Rt::call( $start, null, new Func( static function ( $_ = null ) {
				}, '', 0, is_arrow: true ) );
			}, '', 0, is_arrow: true ), $e ) ), 'map', new Func( static function ( $_ = null, $g = null ) {
				try {
					Rt::call( $g, null );
				} catch ( \Throwable $_13 ) {
					$x_3 = Rt::caught( $_13 );
					return Rt::get( $x_3, 'message' );
				}
			}, '', 1, is_arrow: true ) );
			return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
				'children' => new Element( 'form', array(
					'action' => $action,
					'children' => Rt::invoke( Rt::invoke( new Arr( array( $pending, $o, $store, $s_2, $p2, Rt::get( $f, 'pending' ), Rt::get( $f, 'data' ), \WordPress\React\Api\React::useDeferredValue( null, 'a' ), \WordPress\React\Api\React::useDeferredValue( null, 'b', 'c' ), Rt::typeof( $e ), ...Rt::list( $errors ) ) ), 'map', Realm::read( 'String' ) ), 'join', '|' ),
				) ),
			) );
		}, 'X', 2 ) );
		self::$rest = new Func( self::rest( ... ), 'rest', 0, is_arrow: true );
		self::$outside = new Func( self::outside( ... ), 'outside', 0, is_arrow: true );
		self::$noServerSnapshot = new Func( self::noServerSnapshot( ... ), 'noServerSnapshot', 0, is_arrow: true );
		self::$lazyInit = new Func( self::lazyInit( ... ), 'lazyInit', 0, is_arrow: true );
		self::$moreHooks = new Func( self::moreHooks( ... ), 'moreHooks', 0, is_arrow: true );
		self::$useWrong = new Func( self::useWrong( ... ), 'useWrong', 0, is_arrow: true );
		self::$compiled = new Func( self::compiled( ... ), 'compiled', 0, is_arrow: true );
		return new Obj( array( 'classContext' => self::$classContext, 'compiled' => self::$compiled, 'context' => self::$context, 'deepIds' => self::$deepIds, 'ids' => self::$ids, 'infinite' => self::$infinite, 'lazyInit' => self::$lazyInit, 'manyIds' => self::$manyIds, 'moreHooks' => self::$moreHooks, 'noServerSnapshot' => self::$noServerSnapshot, 'outside' => self::$outside, 'rerender' => self::$rerender, 'rest' => self::$rest, 'useWrong' => self::$useWrong ) );
	}

	public static function Counter( $_this = null ) {
		$_1 = Rt::take( \WordPress\React\Api\React::useState( null, 0 ), 2 );
		$n = $_1[0] ?? null;
		$set = $_1[1] ?? null;
		if ( ( Rt::lt( $n, 3 ) ) ) {
			Rt::call( $set, null, new Func( static function ( $_ = null, $x = null ) {
				return Rt::add( $x, 1 );
			}, '', 1, is_arrow: true ) );
		}
		$_2 = Rt::take( \WordPress\React\Api\React::useReducer( null, new Func( static function ( $_ = null, $s = null, $a = null ) {
			return Rt::add( $s, $a );
		}, '', 2, is_arrow: true ), 5, new Func( static function ( $_ = null, $x_2 = null ) {
			return Rt::mul( $x_2, 2 );
		}, '', 1, is_arrow: true ) ), 2 );
		$m = $_2[0] ?? null;
		$dispatch = $_2[1] ?? null;
		if ( ( Rt::lt( $m, 20 ) ) ) {
			Rt::call( $dispatch, null, 3 );
			Rt::call( $dispatch, null, 4 );
		}
		$r = \WordPress\React\Api\React::useRef( null, 0 );
		Rt::set( $_4 = $r, 'current', Rt::increase( Rt::get( $_4, 'current' ), 1 ) );
		$calls = \WordPress\React\Api\React::useRef( null, new Arr() );
		$memo = \WordPress\React\Api\React::useMemo( null, new Func( static function ( $_ = null ) use ( $calls, $n ) {
			Rt::invoke( Rt::get( $calls, 'current' ), 'push', 'm' );
			return $n;
		}, '', 0, is_arrow: true ), new Arr( array( Rt::gt( $n, 2 ) ) ) );
		$cb = \WordPress\React\Api\React::useCallback( null, new Func( static function ( $_ = null ) use ( $n ) {
			return $n;
		}, '', 0, is_arrow: true ), new Arr() );
		$id = \WordPress\React\Api\React::useId( null );
		return new Element( 'p', array(
			'id' => $id,
			'children' => Rt::invoke( new Arr( array( $n, $m, Rt::get( $r, 'current' ), $memo, Rt::get( Rt::get( $calls, 'current' ), 'length' ), Rt::call( $cb, null ) ) ), 'join' ),
		) );
	}

	public static function Loop( $_this = null ) {
		$_5 = Rt::take( \WordPress\React\Api\React::useState( null, 0 ), 2 );
		$n_2 = $_5[0] ?? null;
		$set_2 = $_5[1] ?? null;
		Rt::call( $set_2, null, Rt::add( $n_2, 1 ) );
		return $n_2;
	}

	public static function Show( $_ = null ) {
		return new Element( 'i', array(
			'children' => new Arr( array( \WordPress\React\Api\React::useContext( null, self::$Theme ), Rt::display( \WordPress\React\Api\React::useContext( null, self::$Other ) ), \WordPress\React\Api\React::use( null, self::$Theme ) ) ),
		) );
	}

	public static function context( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( self::$Show, array() ), new Element( self::$Theme, array(
				'value' => 'dark',
				'children' => new Arr( array( new Element( self::$Show, array() ), new Element( Rt::get( self::$Theme, 'Provider' ), array(
					'value' => 'blue',
					'children' => new Arr( array( new Element( self::$Other, array( 'value' => 1, 'children' => new Element( self::$Show, array() ) ) ), new Element( Rt::get( self::$Theme, 'Consumer' ), array(
						'children' => new Func( static function ( $_ = null, $v = null ) {
							return new Element( 'b', array( 'children' => $v ) );
						}, 'children', 1, is_arrow: true ),
					) ) ) ),
				) ), new Element( self::$Show, array() ) ) ),
			) ), new Element( self::$Show, array() ), self::$Theme ) ),
		) );
	}

	public static function classContext( $_ = null ) {
		return new Element( self::$Theme, array(
			'value' => 'x',
			'children' => new Arr( array( new Element( self::$C, array() ), new Element( self::$C, array() ) ) ),
		) );
	}

	public static function Id( $_ = null, $_6 = null ) {
		$_7 = Rt::pattern( $_6 );
		$children = Rt::get( $_7, 'children' );
		return new Element( 'a', array( 'id' => \WordPress\React\Api\React::useId( null ), 'children' => $children ) );
	}

	public static function Ids( $_ = null ) {
		$a_2 = \WordPress\React\Api\React::useId( null );
		$b = \WordPress\React\Api\React::useId( null );
		return new Element( 'p', array(
			'a' => $a_2,
			'b' => $b,
			'children' => new Arr( array( new Element( self::$Id, array() ), new Element( self::$Id, array( 'children' => new Element( self::$Id, array() ) ) ) ) ),
		) );
	}

	public static function ids_2( $_ = null ) {
		return new Obj( array(
			'node' => new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
				'children' => new Arr( array( new Element( self::$Id, array() ), new Element( self::$Ids, array() ), new Arr( array( new Element( self::$Id, array(), 'a' ), new Element( self::$Id, array( 'children' => new Element( self::$Ids, array() ) ), 'b' ), Nil::Null, new Element( self::$Id, array(), 'c' ) ) ), new Element( 'div', array( 'children' => new Element( 'div', array( 'children' => new Element( self::$Ids, array() ) ) ) ) ) ) ),
			) ),
			'options' => new Obj( array( 'identifierPrefix' => 'p"-' ) ),
		) );
	}

	public static function Deep( $_ = null, $_8 = null ) {
		$_9 = Rt::pattern( $_8 );
		$n_3 = Rt::get( $_9, 'n' );
		return ( Rt::truthy( $n_3 ) ? new Arr( array( 'x', new Element( self::$Deep, array( 'n' => Rt::sub( $n_3, 1 ) ), '1' ), ( Rt::truthy( Rt::mod( $n_3, 3 ) ) ? Nil::Null : new Element( self::$Id, array(), '2' ) ) ) ) : new Element( self::$Ids, array() ) );
	}

	public static function deepIds( $_ = null ) {
		return new Element( self::$Deep, array( 'n' => 40 ) );
	}

	public static function manyIds( $_ = null ) {
		return ArrayProto::from( null, new Obj( array( 'length' => 200 ) ), new Func( static function ( $_ = null, $__2 = null, $i = null ) {
			return ( Rt::truthy( Rt::mod( $i, 17 ) ) ? Nil::Null : new Element( self::$Ids, array(), Element::key( $i ) ) );
		}, '', 2, is_arrow: true ) );
	}

	public static function rerender( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( self::$Counter, array() ), new Element( self::$Counter, array() ) ) ),
		) );
	}

	public static function infinite( $_ = null ) {
		return new Element( self::$Loop, array() );
	}

	public static function rest( $_ = null ) {
		return new Element( self::$X, array( 'ref' => Nil::Null ) );
	}

	public static function outside( $_ = null ) {
		try {
			\WordPress\React\Api\React::useState( null, 1 );
		} catch ( \Throwable $_14 ) {
			$e_2 = Rt::caught( $_14 );
			return ( ( $_15 = Rt::instanceof( $e_2, Realm::read( 'Error' ) ) ) ? 'thrown' : $_15 );
		}
		return 'no';
	}

	public static function noServerSnapshot( $_ = null ) {
		return \WordPress\React\Api\React::createElement( null, new Func( static function ( $_ = null ) {
			return \WordPress\React\Api\React::useSyncExternalStore( null, new Func( static function ( $_ = null ) {
			}, '', 0, is_arrow: true ), new Func( static function ( $_ = null ) {
				return 1;
			}, '', 0, is_arrow: true ) );
		}, '', 0, is_arrow: true ) );
	}

	public static function lazyInit( $_ = null ) {
		return \WordPress\React\Api\React::createElement( null, new Func( static function ( $_ = null ) {
			$_16 = Rt::take( \WordPress\React\Api\React::useState( null, new Func( static function ( $_ = null ) {
				return 'lazy';
			}, '', 0, is_arrow: true ) ), 1 );
			$a_3 = $_16[0] ?? null;
			$_17 = Rt::take( \WordPress\React\Api\React::useState( null ), 1 );
			$b_2 = $_17[0] ?? null;
			return Rt::add( $a_3, $b_2 );
		}, '', 0, is_arrow: true ) );
	}

	public static function moreHooks( $_ = null ) {
		return \WordPress\React\Api\React::createElement( null, new Func( static function ( $_ = null ) {
			$_18 = Rt::take( \WordPress\React\Api\React::useState( null, 0 ), 2 );
			$a_4 = $_18[0] ?? null;
			$s_3 = $_18[1] ?? null;
			if ( ! Rt::truthy( $a_4 ) ) {
				Rt::call( $s_3, null, 1 );
			} else {
				\WordPress\React\Api\React::useRef( null, 1 );
			}
			return 'x';
		}, '', 0, is_arrow: true ) );
	}

	public static function useWrong( $_ = null ) {
		return \WordPress\React\Api\React::createElement( null, new Func( static function ( $_ = null ) {
			return \WordPress\React\Api\React::use( null, 5 );
		}, '', 0, is_arrow: true ) );
	}

	public static function compiled( $_ = null ) {
		return \WordPress\React\Api\React::createElement( null, new Func( static function ( $_ = null ) {
			$S_ = Rt::invoke( Rt::get( Modules::get( 'react' ), '__COMPILER_RUNTIME' ), 'c', 2 );
			$t = null;
			if ( ( ( Rt::same( Rt::get( $S_, 0 ), Rt::invoke( Realm::read( 'Symbol' ), 'for', 'react.memo_cache_sentinel' ) ) ) ) ) {
				( $t = new Element( 'b', array( 'children' => 'c' ) ) );
				Rt::set( $S_, 0, $t );
			} else {
				( $t = Rt::get( $S_, 0 ) );
			}
			return $t;
		}, '', 0, is_arrow: true ) );
	}

}

return Module_0fd48a79bcb2884d::init();
