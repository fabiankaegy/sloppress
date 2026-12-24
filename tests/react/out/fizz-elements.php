<?php
// This file is generated. Do not edit it.

namespace WordPress\React\Compiled;

use WordPress\React\{Element, Modules};
use WordPress\React\JS\{Accessor, Arr, ArrayProto, AsyncGen, BigInt, Func, Gen, Json, MathApi, Nil, NumberProto, Obj, ObjectApi, Promise, Realm, RegExp, Rt, StringProto, Sym};

final class Module_15f5daef9d465a8c {
	public static $A = null;
	public static $B = null;
	public static $NoState = null;
	public static $text = null;
	public static $numbers = null;
	public static $attributes = null;
	public static $styles = null;
	public static $voids = null;
	public static $booleans = null;
	public static $svg = null;
	public static $math = null;
	public static $urls = null;
	public static $customElement = null;
	public static $isAttribute = null;
	public static $innerHTML = null;
	public static $pre = null;
	public static $texts = null;
	public static $nested = null;
	public static $iterables = null;
	public static $title = null;
	public static $titleOne = null;
	public static $wrappers = null;
	public static $Memo = null;
	public static $Ref = null;
	public static $Plain = null;
	public static $components = null;
	public static $M2 = null;
	public static $memoRef = null;
	public static $classes = null;
	public static $Old = null;
	public static $oldClass = null;
	public static $Kids = null;
	public static $children = null;
	public static $keys = null;
	public static $create = null;
	public static $unicode = null;
	public static $longText = null;
	public static $documentCase = null;
	public static $documentNoHead = null;
	public static $headOnly = null;

	public static function init(): Obj {
		self::$Plain = new Func( self::Plain( ... ), 'Plain', 1 );
		self::$Old = new Func( self::Old( ... ), 'Old', 1 );
		self::$text = new Func( self::text( ... ), 'text', 0, is_arrow: true );
		self::$numbers = new Func( self::numbers( ... ), 'numbers', 0, is_arrow: true );
		self::$attributes = new Func( self::attributes( ... ), 'attributes', 0, is_arrow: true );
		self::$styles = new Func( self::styles( ... ), 'styles', 0, is_arrow: true );
		self::$voids = new Func( self::voids( ... ), 'voids', 0, is_arrow: true );
		self::$booleans = new Func( self::booleans( ... ), 'booleans', 0, is_arrow: true );
		self::$svg = new Func( self::svg( ... ), 'svg', 0, is_arrow: true );
		self::$math = new Func( self::math( ... ), 'math', 0, is_arrow: true );
		self::$urls = new Func( self::urls( ... ), 'urls', 0, is_arrow: true );
		self::$customElement = new Func( self::customElement( ... ), 'customElement', 0, is_arrow: true );
		self::$isAttribute = new Func( self::isAttribute( ... ), 'isAttribute', 0, is_arrow: true );
		self::$innerHTML = new Func( self::innerHTML( ... ), 'innerHTML', 0, is_arrow: true );
		self::$pre = new Func( self::pre( ... ), 'pre', 0, is_arrow: true );
		self::$texts = new Func( self::texts( ... ), 'texts', 0, is_arrow: true );
		self::$nested = new Func( self::nested( ... ), 'nested', 0, is_arrow: true );
		self::$iterables = new Func( self::iterables( ... ), 'iterables', 0, is_arrow: true );
		self::$title = new Func( self::title( ... ), 'title', 0, is_arrow: true );
		self::$titleOne = new Func( self::titleOne( ... ), 'titleOne', 0, is_arrow: true );
		self::$wrappers = new Func( self::wrappers( ... ), 'wrappers', 0, is_arrow: true );
		self::$Memo = \WordPress\React\Api\React::memo( null, new Func( static function ( $_ = null, $_1 = null ) {
			$_2 = Rt::pattern( $_1 );
			$a = Rt::get( $_2, 'a' );
			return new Element( 'i', array( 'children' => $a ) );
		}, '', 1, is_arrow: true ) );
		self::$Ref = \WordPress\React\Api\React::forwardRef( null, new Func( static function ( $_ = null, $props_3 = null, $ref = null ) {
			return Element::jsx( 'b', Rt::merge( array( 'ref' => $ref ), $props_3, array(
				'children' => new Arr( array( Rt::display( ( ( $ref ) === ( Nil::Null ) ) ), ( ( Rt::in( 'ref', $props_3 ) ) ? 'has' : 'no' ) ) ),
			) ) );
		}, '', 2, is_arrow: true ) );
		self::$components = new Func( self::components( ... ), 'components', 0, is_arrow: true );
		self::$M2 = \WordPress\React\Api\React::memo( null, self::$Ref );
		self::$memoRef = new Func( self::memoRef( ... ), 'memoRef', 0, is_arrow: true );
		self::$A = ( static function () {
			$_parent_ = Modules::get( 'react' )->get( 'Component' );
			$_class_ = Rt::defineClass( 'A', 0, $_parent_, true );
			$_proto_ = $_class_->props['prototype'];
			Rt::method( $_class_,'getDerivedStateFromProps', new Func( static function ( $_this = null, $props_4 = null, $state = null ) {
				return new Obj( array( 'm' => Rt::add( Rt::get( $props_4, 'd' ), Rt::get( $state, 'n' ) ) ) );
			}, 'getDerivedStateFromProps', 2, is_arrow: true ) );
			Rt::method( $_proto_,'render', new Func( static function ( $_this = null ) {
				return new Element( 'p', array(
					'children' => new Arr( array( Rt::get( Rt::get( $_this, 'props' ), 'd' ), Rt::get( Rt::get( $_this, 'state' ), 'n' ), Rt::get( Rt::get( $_this, 'state' ), 'm' ), Rt::display( ( ( Rt::truthy( $_3 = Rt::get( $_this, 'context' ) ) ) ? Rt::get( ObjectApi::keys( null, Rt::get( $_this, 'context' ) ), 'length' ) : $_3 ) ) ) ),
				) );
			}, 'render', 0, is_arrow: true ) );
			$_fields_ = static function ( $_this ) {
				$_this->define( 'state', new Obj( array( 'n' => 1 ) ) );
			};
			$_class_->construct = static function ( $target, ...$arguments ) use ( $_parent_, $_fields_ ) {
				$_this = Rt::construct( $_parent_, $arguments, $target );
				if ( $_fields_ ) {
					$_fields_( $_this );
				}
				return $_this;
			};
			( static function ( $_this ) {
				$_this->props[ 'defaultProps' ] = new Obj( array( 'd' => 'def' ) );
			} )( $_class_ );
			return $_class_;
		} )();
		self::$B = ( static function () {
			$_parent__2 = Modules::get( 'react' )->get( 'PureComponent' );
			$_class__2 = Rt::defineClass( 'B', 1, $_parent__2, true );
			$_proto__2 = $_class__2->props['prototype'];
			Rt::method( $_proto__2,'h', new Func( static function ( $_this = null ) {
				return Rt::get( Rt::get( $_this, 'state' ), 'a' );
			}, 'h', 0, is_arrow: true ) );
			Rt::method( $_proto__2,'UNSAFE_componentWillMount', new Func( static function ( $_this = null ) {
				Rt::invoke( $_this, 'setState', new Obj( array( 'b' => 2 ) ) );
				Rt::invoke( $_this, 'setState', new Func( static function ( $_ = null, $s = null, $p = null ) {
					return new Obj( array( 'a' => Rt::add( Rt::add( Rt::get( $s, 'a' ), Rt::get( $s, 'b' ) ), Rt::get( $p, 'x' ) ) ) );
				}, '', 2, is_arrow: true ) );
			}, 'UNSAFE_componentWillMount', 0, is_arrow: true ) );
			Rt::method( $_proto__2,'componentDidMount', new Func( static function ( $_this = null ) {
				throw Rt::throwable( Rt::construct( Realm::read( 'Error' ), array( 'no' ) ) );
			}, 'componentDidMount', 0, is_arrow: true ) );
			Rt::method( $_proto__2,'render', new Func( static function ( $_this = null ) {
				return Rt::invoke( Rt::invoke( new Arr( array( Rt::invoke( $_this, 'h' ), Rt::get( Rt::get( $_this, 'state' ), 'b' ), Rt::instanceof( $_this, Modules::get( 'react' )->get( 'PureComponent' ) ), Rt::instanceof( $_this, Modules::get( 'react' )->get( 'Component' ) ), Rt::get( $_this, 'isPureReactComponent' ) ) ), 'map', Realm::read( 'String' ) ), 'join' );
			}, 'render', 0, is_arrow: true ) );
			$_fields__2 = null;
			$_class__2->construct = static function ( $_target_, $props_5 = null ) use ( $_parent__2, $_fields__2 ) {
				$_this = null;
				[ $_this = Rt::construct( $_parent__2, array( $props_5 ), $_target_ ), $_fields__2 ? $_fields__2( $_this ) : null, $_this ][2];
				Rt::set( $_this, 'state', new Obj( array( 'a' => 1 ) ) );
				Rt::set( $_this, 'h', Rt::invoke( Rt::get( $_this, 'h' ), 'bind', $_this ) );
				return $_this;
			};
			return $_class__2;
		} )();
		self::$NoState = ( static function () {
			$_parent__3 = Modules::get( 'react' )->get( 'Component' );
			$_class__3 = Rt::defineClass( 'NoState', 0, $_parent__3, true );
			$_proto__3 = $_class__3->props['prototype'];
			Rt::method( $_proto__3,'render', new Func( static function ( $_this = null ) {
				return new Element( 'i', array(
					'children' => new Arr( array( Rt::display( Rt::get( $_this, 'state' ) ), Rt::get( Rt::get( $_this, 'props' ), 'children' ) ) ),
				) );
			}, 'render', 0, is_arrow: true ) );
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
		self::$classes = new Func( self::classes( ... ), 'classes', 0, is_arrow: true );
		Rt::set( self::$Old, 'prototype', ObjectApi::create( null, Rt::get( Modules::get( 'react' )->get( 'Component' ), 'prototype' ) ) );
		Rt::set( Rt::get( self::$Old, 'prototype' ), 'render', new Func( static function ( $_this = null ) {
			return Rt::get( Rt::get( $_this, 'props' ), 'x' );
		}, '', 0 ) );
		self::$oldClass = new Func( self::oldClass( ... ), 'oldClass', 0, is_arrow: true );
		self::$Kids = new Func( self::Kids( ... ), 'Kids', 1, is_arrow: true );
		self::$children = new Func( self::children( ... ), 'children', 0, is_arrow: true );
		self::$keys = new Func( self::keys( ... ), 'keys', 0, is_arrow: true );
		self::$create = new Func( self::create( ... ), 'create', 0, is_arrow: true );
		self::$unicode = new Func( self::unicode( ... ), 'unicode', 0, is_arrow: true );
		self::$longText = new Func( self::longText( ... ), 'longText', 0, is_arrow: true );
		self::$documentCase = new Func( self::documentCase( ... ), 'documentCase', 0, is_arrow: true );
		self::$documentNoHead = new Func( self::documentNoHead( ... ), 'documentNoHead', 0, is_arrow: true );
		self::$headOnly = new Func( self::headOnly( ... ), 'headOnly', 0, is_arrow: true );
		return new Obj( array( 'attributes' => self::$attributes, 'booleans' => self::$booleans, 'children' => self::$children, 'classes' => self::$classes, 'components' => self::$components, 'create' => self::$create, 'customElement' => self::$customElement, 'documentCase' => self::$documentCase, 'documentNoHead' => self::$documentNoHead, 'headOnly' => self::$headOnly, 'innerHTML' => self::$innerHTML, 'isAttribute' => self::$isAttribute, 'iterables' => self::$iterables, 'keys' => self::$keys, 'longText' => self::$longText, 'math' => self::$math, 'memoRef' => self::$memoRef, 'nested' => self::$nested, 'numbers' => self::$numbers, 'oldClass' => self::$oldClass, 'pre' => self::$pre, 'styles' => self::$styles, 'svg' => self::$svg, 'text' => self::$text, 'texts' => self::$texts, 'title' => self::$title, 'titleOne' => self::$titleOne, 'unicode' => self::$unicode, 'urls' => self::$urls, 'voids' => self::$voids, 'wrappers' => self::$wrappers ) );
	}

	public static function Plain( $_this = null, $props = null ) {
		return new Element( 'u', array(
			'children' => new Arr( array( Rt::invoke( ObjectApi::keys( null, $props ), 'join' ), Rt::typeof( Rt::get( $props, 'ref' ) ) ) ),
		) );
	}

	public static function Old( $_this = null, $props_2 = null ) {
		Rt::set( $_this, 'props', $props_2 );
	}

	public static function text( $_ = null ) {
		return 'a < b & "c" \'d\'';
	}

	public static function numbers( $_ = null ) {
		return new Arr( array( 1, 2.5, -0.0, 1e+21, NAN, new BigInt( '10' ), 'x', '', Nil::Null, null, true, false, 'y' ) );
	}

	public static function attributes( $_ = null ) {
		return new Element( 'div', array(
			'className' => 'a b',
			'id' => 'x',
			'title' => 'a"b',
			'tabIndex' => 0,
			'hidden' => true,
			'aria-hidden' => false,
			'aria-label' => 'l',
			'data-foo' => true,
			'data-n' => 5,
			'data-u' => null,
			'role' => 'button',
			'onClick' => new Func( static function ( $_ = null ) {
			}, 'onClick', 0, is_arrow: true ),
			'foo' => 'bar',
			'bool' => true,
			'fn' => new Func( static function ( $_ = null ) {
			}, 'fn', 0, is_arrow: true ),
			'sym' => Rt::call( Realm::read( 'Symbol' ), null, 'x' ),
			'dir' => 'ltr',
			'contentEditable' => true,
			'draggable' => false,
			'spellCheck' => 'true',
			'lang' => 'en',
			'itemScope' => true,
			'itemProp' => 'x',
			'suppressHydrationWarning' => true,
			'children' => new Arr( array( new Element( 'b', array( 'children' => '1' ) ), ' 2 ', 3, 4 ) ),
		) );
	}

	public static function styles( $_ = null ) {
		return new Element( 'div', array(
			'style' => new Obj( array(
				'color' => 'red',
				'fontSize' => 12,
				'lineHeight' => 1.5,
				'--foo' => 3,
				'--bar' => 'a"b',
				'WebkitTransition' => 'all',
				'msTransform' => 'x',
				'marginTop' => 0,
				'flexGrow' => 2,
				'padding' => Nil::Null,
				'margin' => null,
				'border' => false,
				'display' => '',
				'width' => ' 10px ',
				'gridRow' => 3,
				'zIndex' => 5,
				'opacity' => 0.5,
				'height' => -5,
			) ),
			'children' => new Element( 'p', array( 'style' => new Obj() ) ),
		) );
	}

	public static function voids( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( 'br', array() ), new Element( 'hr', array( 'className' => 'x' ) ), new Element( 'img', array( 'src' => 'a.png', 'alt' => '' ) ), new Element( 'input', array() ), new Element( 'col', array( 'span' => 2 ) ), new Element( 'wbr', array() ), new Element( 'source', array( 'src' => 'x' ) ), new Element( 'track', array() ), new Element( 'area', array() ), new Element( 'embed', array() ), new Element( 'param', array( 'name' => 'x' ) ) ) ),
		) );
	}

	public static function booleans( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( 'input', array(
				'disabled' => true,
				'checked' => true,
				'readOnly' => true,
				'required' => true,
				'multiple' => true,
				'autoFocus' => true,
			) ), new Element( 'button', array( 'disabled' => false, 'formNoValidate' => true, 'children' => 'x' ) ), new Element( 'video', array( 'controls' => true, 'autoPlay' => true, 'loop' => true, 'muted' => true, 'playsInline' => false ) ), new Element( 'details', array( 'open' => true, 'children' => new Element( 'summary', array( 'children' => 's' ) ) ) ), new Element( 'script', array(
				'async' => true,
				'src' => 'a.js',
				'onLoad' => new Func( static function ( $_ = null ) {
				}, 'onLoad', 0, is_arrow: true ),
			) ), new Element( 'ol', array( 'start' => 3, 'reversed' => true ) ), new Element( 'td', array( 'rowSpan' => 0, 'colSpan' => 2 ) ), new Element( 'textarea', array( 'rows' => 0, 'cols' => 5 ) ), new Element( 'a', array( 'download' => true ) ), new Element( 'a', array( 'download' => 'x' ) ), new Element( 'a', array( 'download' => false ) ), new Element( 'input', array( 'capture' => 'user', 'size' => 0 ) ) ) ),
		) );
	}

	public static function svg( $_ = null ) {
		return new Element( 'svg', array(
			'viewBox' => '0 0 10 10',
			'xmlns' => 'http://www.w3.org/2000/svg',
			'xmlnsXlink' => 'x',
			'strokeWidth' => 2,
			'fillOpacity' => '.5',
			'preserveAspectRatio' => 'none',
			'focusable' => 'false',
			'children' => new Arr( array( new Element( 'path', array( 'd' => 'M0', 'strokeLinecap' => 'round', 'clipPath' => 'url(#a)' ) ), new Element( 'use', array( 'xlinkHref' => '#a', 'href' => '#b' ) ), new Element( 'linearGradient', array(
				'gradientTransform' => 'x',
				'id' => 'g',
				'children' => new Element( 'stop', array( 'stopColor' => 'red' ) ),
			) ), new Element( 'foreignObject', array( 'children' => new Element( 'div', array( 'tabIndex' => -1, 'children' => 'x' ) ) ) ), new Element( 'title', array( 'children' => 't' ) ), new Element( 'style', array( 'children' => 'a > b {}' ) ) ) ),
		) );
	}

	public static function math( $_ = null ) {
		return new Element( 'math', array(
			'children' => new Arr( array( new Element( 'mi', array( 'children' => 'x' ) ), new Element( 'annotation-xml', array( 'encoding' => 'x', 'children' => new Element( 'p', array( 'children' => 'y' ) ) ) ) ) ),
		) );
	}

	public static function urls( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( 'a', array( 'href' => 'javascript:alert(1)', 'children' => 'x' ) ), new Element( 'a', array( 'href' => ' java\\nscript:alert(1)', 'children' => 'x' ) ), new Element( 'a', array( 'href' => '', 'children' => 'e' ) ), new Element( 'a', array( 'href' => '/a?b=1&c=2', 'children' => 'x' ) ), new Element( 'img', array( 'src' => '', 'alt' => 'x' ) ), new Element( 'form', array( 'action' => 'javascript:x' ) ), new Element( 'iframe', array( 'src' => 'javascript:x' ) ), new Element( 'object', array( 'data' => '' ) ), new Element( 'object', array( 'data' => 'x' ) ), new Element( 'a', array( 'href' => Nil::Null ) ), new Element( 'a', array( 'href' => '', 'className' => 'b', 'title' => 'c', 'children' => 'k' ) ) ) ),
		) );
	}

	public static function customElement( $_ = null ) {
		return new Element( 'my-el', array(
			'className' => 'a',
			'foo' => 'bar',
			'fooBar' => 'x',
			'bool' => true,
			'no' => false,
			'obj' => new Obj( array( 'a' => 1 ) ),
			'fn' => new Func( static function ( $_ = null ) {
			}, 'fn', 0, is_arrow: true ),
			'onClick' => new Func( static function ( $_ = null ) {
			}, 'onClick', 0, is_arrow: true ),
			'num' => 3,
			'style' => new Obj( array( 'color' => 'red' ) ),
			'nil' => Nil::Null,
			'ref' => Nil::Null,
			'children' => 'x',
		) );
	}

	public static function isAttribute( $_ = null ) {
		return new Element( 'button', array( 'is' => 'x-y', 'className' => 'a', 'children' => 'x' ) );
	}

	public static function innerHTML( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( 'div', array( 'dangerouslySetInnerHTML' => new Obj( array( '__html' => '<b>x</b>' ) ) ) ), new Element( 'p', array( 'dangerouslySetInnerHTML' => new Obj( array( '__html' => Nil::Null ) ) ) ), new Element( 'script', array( 'dangerouslySetInnerHTML' => new Obj( array( '__html' => 'a</script>' ) ) ) ), new Element( 'script', array( 'children' => 'if (a < b) "</script><SCRIPT>"' ) ), new Element( 'style', array( 'children' => '</style><STYLE> a > b' ) ), new Element( 'style', array( 'dangerouslySetInnerHTML' => new Obj( array( '__html' => 'x' ) ) ) ) ) ),
		) );
	}

	public static function pre( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( 'pre', array( 'children' => "\nx" ) ), new Element( 'pre', array( 'children' => 'x' ) ), new Element( 'pre', array( 'children' => new Arr( array( "\n", 'y' ) ) ) ), new Element( 'listing', array( 'children' => "\nz" ) ), new Element( 'textarea', array( 'defaultValue' => "\nq" ) ), new Element( 'pre', array( 'dangerouslySetInnerHTML' => new Obj( array( '__html' => "\nx" ) ) ) ) ) ),
		) );
	}

	public static function texts( $_ = null ) {
		return new Element( 'p', array(
			'children' => new Arr( array( 'a', 'b', new Element( 'b', array( 'children' => 'c' ) ), 'd', '', 'e', 0, new Arr( array( 'f', new Arr( array( 'g', new Element( 'i', array( 'children' => 'h' ), '1' ), 'i' ) ) ) ) ) ),
		) );
	}

	public static function nested( $_ = null ) {
		return new Element( 'ul', array(
			'children' => Rt::invoke( new Arr( array( 1, 2, 3 ) ), 'map', new Func( static function ( $_ = null, $n = null ) {
				return new Element( 'li', array( 'children' => new Arr( array( $n, ' ', Rt::mul( $n, 2 ) ) ) ), Element::key( $n ) );
			}, '', 1, is_arrow: true ) ),
		) );
	}

	public static function iterables( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( Rt::construct( Realm::read( 'Set' ), array( new Arr( array( 'a', 'b' ) ) ) ), Rt::construct( Realm::read( 'Map' ), array( new Arr( array( new Arr( array( 'k', 'v' ) ) ) ) ) ), Rt::call( Rt::generator( static function ( $_this = null ) {
				( yield 'x' );
				( yield new Element( 'b', array( 'children' => 'y' ), '1' ) );
			}, '', 0 ), null ) ) ),
		) );
	}

	public static function title( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( 'title', array( 'children' => new Arr( array( 'a < ', 'b' ) ) ) ), new Element( 'p', array( 'children' => 'x' ) ) ) ),
		) );
	}

	public static function titleOne( $_ = null ) {
		return new Element( 'div', array( 'children' => new Arr( array( new Element( 'title', array( 'children' => 'a 1 < b' ) ), 'x' ) ) ) );
	}

	public static function wrappers( $_ = null ) {
		return new Element( Modules::get( 'react' )->get( 'StrictMode' ), array(
			'children' => new Element( Modules::get( 'react' )->get( 'Profiler' ), array(
				'id' => 'x',
				'onRender' => new Func( static function ( $_ = null ) {
				}, 'onRender', 0, is_arrow: true ),
				'children' => new Element( Modules::get( 'react' )->get( 'Fragment' ), array(
					'children' => new Arr( array( 'x', new Element( Modules::get( 'react' )->get( 'Activity' ), array( 'children' => 'y' ) ), new Element( Modules::get( 'react' )->get( 'Activity' ), array( 'mode' => 'hidden', 'children' => 'z' ) ), new Element( Modules::get( 'react' )->get( 'Activity' ), array( 'mode' => 'visible', 'children' => new Element( 'b', array( 'children' => 'w' ) ) ) ) ) ),
				), 'a' ),
			) ),
		) );
	}

	public static function components( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( self::$Memo, array( 'a' => 1 ) ), new Element( self::$Ref, array( 'id' => 'x' ) ), new Element( self::$Ref, array( 'id' => 'x', 'ref' => new Obj( array( 'current' => Nil::Null ) ) ) ), new Element( self::$Plain, array(
				'a' => 1,
				'ref' => new Func( static function ( $_ = null ) {
				}, 'ref', 0, is_arrow: true ),
				'children' => 'c',
			), 'k' ), new Element( self::$Plain, array() ) ) ),
		) );
	}

	public static function memoRef( $_ = null ) {
		return new Element( self::$M2, array( 'id' => '1' ) );
	}

	public static function classes( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( self::$A, array() ), new Element( self::$A, array( 'd' => 'z' ) ), new Element( self::$B, array( 'x' => 10 ) ), new Element( self::$NoState, array( 'children' => 'q' ) ) ) ),
		) );
	}

	public static function oldClass( $_ = null ) {
		return new Element( self::$Old, array( 'x' => 'old' ) );
	}

	public static function Kids( $_ = null, $_4 = null ) {
		$_5 = Rt::pattern( $_4 );
		$children_2 = Rt::get( $_5, 'children' );
		return new Element( 'ul', array(
			'data-count' => Rt::invoke( Modules::get( 'react' )->get( 'Children' ), 'count', $children_2 ),
			'children' => new Arr( array( Rt::invoke( Modules::get( 'react' )->get( 'Children' ), 'map', $children_2, new Func( static function ( $_ = null, $c = null, $i = null ) {
				return ( Rt::truthy( \WordPress\React\Api\React::isValidElement( null, $c ) ) ? \WordPress\React\Api\React::cloneElement( null, $c, new Obj( array( 'i' => $i, 'className' => 'c' ) ), Rt::get( $c, 'key' ), Rt::get( Rt::get( $c, 'props' ), 'children' ) ) : new Arr( array( $c, $i ) ) );
			}, '', 2, is_arrow: true ) ), new Element( 'li', array(
				'children' => Rt::invoke( Rt::invoke( Rt::invoke( Modules::get( 'react' )->get( 'Children' ), 'toArray', $children_2 ), 'map', new Func( static function ( $_ = null, $c_2 = null ) {
					return ( Rt::truthy( \WordPress\React\Api\React::isValidElement( null, $c_2 ) ) ? Rt::get( $c_2, 'key' ) : Rt::typeof( $c_2 ) );
				}, '', 1, is_arrow: true ) ), 'join', '|' ),
			) ) ) ),
		) );
	}

	public static function children( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( self::$Kids, array(
				'children' => new Arr( array( new Element( 'li', array( 'children' => '1' ) ), 'text', Nil::Null, false, 5, new Element( 'li', array( 'children' => '2' ), 'a/b=:' ), new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array( 'children' => 'x' ) ), new Arr( array( new Element( 'li', array( 'children' => '3' ), '1' ), new Arr( array( new Element( 'li', array( 'children' => '4' ), '1' ) ) ) ) ) ) ),
			) ), new Element( self::$Kids, array() ), new Element( self::$Kids, array( 'children' => new Arr() ) ) ) ),
		) );
	}

	public static function keys( $_ = null ) {
		$out = new Arr();
		Rt::invoke( Modules::get( 'react' )->get( 'Children' ), 'forEach', new Arr( array( new Element( 'a', array(), 'x' ), 'a', Nil::Null, null ) ), new Func( static function ( $_ = null, $c_3 = null, $i_2 = null ) use ( $out ) {
			return Rt::invoke( $out, 'push', Rt::add( Rt::display( ( Rt::nn( ( null === ( $_6 = Rt::nn( $c_3 ) ) ? null : Rt::get( $_6, 'key' ) ) ) ?? $c_3 ) ), $i_2 ) );
		}, '', 2, is_arrow: true ) );
		$l = Rt::invoke( Rt::invoke( Modules::get( 'react' )->get( 'Children' ), 'map', new Arr( array( new Element( 'a', array(), 'x' ), new Element( 'b', array() ) ) ), new Func( static function ( $_ = null, $c_5 = null ) {
			return new Arr( array( $c_5, new Element( 'i', array(), 'y' ), new Element( 'i', array(), '/' ) ) );
		}, '', 1, is_arrow: true ) ), 'map', new Func( static function ( $_ = null, $c_4 = null ) {
			return Rt::get( $c_4, 'key' );
		}, '', 1, is_arrow: true ) );
		$e = null;
		try {
			Rt::invoke( Modules::get( 'react' )->get( 'Children' ), 'only', new Arr() );
		} catch ( \Throwable $_7 ) {
			$x = Rt::caught( $_7 );
			( $e = Rt::get( $x, 'message' ) );
		}
		return Rt::invoke( new Arr( array( ...Rt::list( $out ), ...Rt::list( $l ), $e, Rt::get( Rt::invoke( Modules::get( 'react' )->get( 'Children' ), 'only', new Element( 'b', array() ) ), 'type' ) ) ), 'join', ' ' );
	}

	public static function create( $_ = null ) {
		return \WordPress\React\Api\React::createElement( null, 'div', new Obj( array( 'id' => 'a', 'key' => 'k', 'children' => 'no' ) ), 'x', \WordPress\React\Api\React::createElement( null, 'b', Nil::Null ), \WordPress\React\Api\React::createElement( null, self::$Plain, new Obj( array( 'key' => 1 ) ), 1, 2 ) );
	}

	public static function unicode( $_ = null ) {
		return new Element( 'p', array( 'title' => '日本語 😀', 'children' => '日本語 😀 é \\u0000' ) );
	}

	public static function longText( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( Rt::invoke( 'lorem ', 'repeat', 3000 ), new Element( 'p', array( 'children' => Rt::invoke( 'x', 'repeat', 20 ) ) ) ) ),
		) );
	}

	public static function documentCase( $_ = null ) {
		return new Element( 'html', array(
			'lang' => 'en',
			'children' => new Arr( array( new Element( 'head', array(
				'children' => new Arr( array( new Element( 'title', array( 'children' => 't' ) ), new Element( 'meta', array( 'name' => 'a', 'content' => 'b' ) ) ) ),
			) ), new Element( 'body', array( 'className' => 'x', 'children' => new Element( 'p', array( 'children' => 'hi' ) ) ) ) ) ),
		) );
	}

	public static function documentNoHead( $_ = null ) {
		return new Element( 'html', array(
			'children' => new Element( 'body', array(
				'children' => new Arr( array( new Element( 'title', array( 'children' => 't' ) ), new Element( 'meta', array( 'charSet' => 'utf-8' ) ), new Element( 'meta', array( 'name' => 'viewport', 'content' => 'w' ) ), new Element( 'link', array( 'rel' => 'icon', 'href' => 'i' ) ), 'x' ) ),
			) ),
		) );
	}

	public static function headOnly( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( 'head', array( 'children' => new Element( 'meta', array( 'name' => 'x' ) ) ) ), new Element( 'p', array( 'children' => '1' ) ) ) ),
		) );
	}

}

return Module_15f5daef9d465a8c::init();
