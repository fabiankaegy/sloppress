<?php
// This file is generated. Do not edit it.

namespace WordPress\React\Compiled;

use WordPress\React\{Element, Modules};
use WordPress\React\JS\{Accessor, Arr, ArrayProto, AsyncGen, BigInt, Func, Gen, Json, MathApi, Nil, NumberProto, Obj, ObjectApi, Promise, Realm, RegExp, Rt, StringProto, Sym};

final class Module_160f767d00ab9025 {
	public static $delay = null;
	public static $W = null;
	public static $Css = null;
	public static $metadata = null;
	public static $sheets = null;
	public static $sheetsDocument = null;
	public static $sheetsInBoundary = null;
	public static $sheetsLater = null;
	public static $sheetsNested = null;
	public static $scripts = null;
	public static $images = null;
	public static $Hints = null;
	public static $hints = null;
	public static $hintsLate = null;
	public static $nonces = null;
	public static $VT = null;
	public static $transitions = null;
	public static $transitionImages = null;
	public static $bootstrapDuplicates = null;

	public static function init(): Obj {
		self::$delay = new Func( self::delay( ... ), 'delay', 2, is_arrow: true );
		self::$W = new Func( self::W( ... ), 'W', 1, is_arrow: true );
		self::$Css = new Func( self::Css( ... ), 'Css', 1, is_arrow: true );
		self::$metadata = new Func( self::metadata( ... ), 'metadata', 0, is_arrow: true );
		self::$sheets = new Func( self::sheets( ... ), 'sheets', 0, is_arrow: true );
		self::$sheetsDocument = new Func( self::sheetsDocument( ... ), 'sheetsDocument', 0, is_arrow: true );
		self::$sheetsInBoundary = new Func( self::sheetsInBoundary( ... ), 'sheetsInBoundary', 0, is_arrow: true );
		self::$sheetsLater = new Func( self::sheetsLater( ... ), 'sheetsLater', 0, is_arrow: true );
		self::$sheetsNested = new Func( self::sheetsNested( ... ), 'sheetsNested', 0, is_arrow: true );
		self::$scripts = new Func( self::scripts( ... ), 'scripts', 0, is_arrow: true );
		self::$images = new Func( self::images( ... ), 'images', 0, is_arrow: true );
		self::$Hints = new Func( self::Hints( ... ), 'Hints', 0, is_arrow: true );
		self::$hints = new Func( self::hints_2( ... ), 'hints', 0, is_arrow: true );
		self::$hintsLate = new Func( self::hintsLate( ... ), 'hintsLate', 0, is_arrow: true );
		self::$nonces = new Func( self::nonces( ... ), 'nonces', 0, is_arrow: true );
		self::$VT = Modules::get( 'react' )->get( 'ViewTransition' );
		self::$transitions = new Func( self::transitions( ... ), 'transitions', 0, is_arrow: true );
		self::$transitionImages = new Func( self::transitionImages( ... ), 'transitionImages', 0, is_arrow: true );
		self::$bootstrapDuplicates = new Func( self::bootstrapDuplicates( ... ), 'bootstrapDuplicates', 0, is_arrow: true );
		return new Obj( array( 'bootstrapDuplicates' => self::$bootstrapDuplicates, 'hints' => self::$hints, 'hintsLate' => self::$hintsLate, 'images' => self::$images, 'metadata' => self::$metadata, 'nonces' => self::$nonces, 'scripts' => self::$scripts, 'sheets' => self::$sheets, 'sheetsDocument' => self::$sheetsDocument, 'sheetsInBoundary' => self::$sheetsInBoundary, 'sheetsLater' => self::$sheetsLater, 'sheetsNested' => self::$sheetsNested, 'transitionImages' => self::$transitionImages, 'transitions' => self::$transitions ) );
	}

	public static function delay( $_ = null, $ms = null, $value = null ) {
		return Rt::construct( Realm::read( 'Promise' ), array( new Func( static function ( $_ = null, $resolve = null ) use ( $ms, $value ) {
			return Rt::call( Realm::read( 'setTimeout' ), null, $resolve, Rt::mul( 5, $ms ), $value );
		}, '', 1, is_arrow: true ) ) );
	}

	public static function W( $_ = null, $_1 = null ) {
		$_2 = Rt::pattern( $_1 );
		$p = Rt::get( $_2, 'p' );
		$children = Rt::get( $_2, 'children' );
		\WordPress\React\Api\React::use( null, $p );
		return $children;
	}

	public static function Css( $_ = null, $_3 = null ) {
		$_4 = Rt::pattern( $_3 );
		$h = Rt::get( $_4, 'h' );
		$p_2 = ( Rt::get( $_4, 'p' ) ) ?? 'low';
		$rest = Rt::rest( $_4, array( 'h', 'p' ) );
		return Element::jsx( 'link', Rt::merge( array( 'rel' => 'stylesheet', 'href' => $h, 'precedence' => $p_2 ), $rest ) );
	}

	public static function metadata( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( 'a', new Element( 'title', array( 'children' => 't' ) ), 'b', new Element( 'meta', array( 'name' => 'd', 'content' => 'x' ) ), new Element( 'meta', array( 'charSet' => 'utf-8' ) ), new Element( 'meta', array( 'name' => 'viewport', 'content' => 'v' ) ), new Element( 'link', array( 'rel' => 'canonical', 'href' => '/c' ) ), 'c', new Element( 'link', array(
				'rel' => 'icon',
				'href' => '/i',
				'onLoad' => new Func( static function ( $_ = null ) {
				}, 'onLoad', 0, is_arrow: true ),
			) ), new Element( 'meta', array( 'itemProp' => 'x', 'content' => 'i' ) ), new Element( 'noscript', array(
				'children' => new Arr( array( new Element( 'meta', array( 'name' => 'n' ) ), new Element( 'link', array( 'rel' => 'x', 'href' => 'y' ) ), new Element( 'style', array( 'children' => 'a' ) ) ) ),
			) ) ) ),
		) );
	}

	public static function sheets( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( self::$Css, array( 'h' => '/a.css' ) ), new Element( self::$Css, array( 'h' => '/b.css', 'p' => 'high', 'media' => 'print' ) ), new Element( self::$Css, array( 'h' => '/a.css' ) ), new Element( self::$Css, array( 'h' => '/c.css' ) ), new Element( 'link', array( 'rel' => 'stylesheet', 'href' => '/d.css' ) ), new Element( self::$Css, array( 'h' => '/e.css', 'disabled' => true ) ), new Element( 'link', array( 'rel' => 'stylesheet', 'precedence' => 'low' ) ), 'x' ) ),
		) );
	}

	public static function sheetsDocument( $_ = null ) {
		return new Element( 'html', array(
			'children' => new Arr( array( new Element( 'head', array(
				'children' => new Arr( array( new Element( self::$Css, array( 'h' => '/a.css' ) ), new Element( 'link', array( 'rel' => 'stylesheet', 'href' => '/n.css' ) ) ) ),
			) ), new Element( 'body', array(
				'children' => new Arr( array( new Element( self::$Css, array( 'h' => '/b.css', 'p' => 'z', 'crossOrigin' => 'anonymous' ) ), new Element( 'style', array( 'href' => 's1', 'precedence' => 'low', 'children' => 'a{}' ) ), new Element( 'style', array( 'href' => 's2', 'precedence' => 'low', 'children' => 'b{}' ) ), new Element( 'style', array( 'href' => 's2', 'precedence' => 'low', 'children' => 'b{}' ) ), new Element( 'style', array(
					'href' => 's3',
					'precedence' => 'new',
					'dangerouslySetInnerHTML' => new Obj( array( '__html' => 'c{}' ) ),
				) ) ) ),
			) ) ) ),
		) );
	}

	public static function sheetsInBoundary( $_ = null ) {
		$p_3 = self::delay( null, 5 );
		return new Element( 'main', array(
			'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => '1',
				'children' => new Arr( array( new Element( self::$Css, array( 'h' => '/a.css' ) ), new Element( 'p', array( 'children' => 'x' ) ) ) ),
			) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => '2',
				'children' => new Element( self::$W, array(
					'p' => $p_3,
					'children' => new Arr( array( new Element( self::$Css, array( 'h' => '/a.css' ) ), new Element( self::$Css, array(
						'h' => '/late.css',
						'media' => 'screen',
						'crossOrigin' => '',
						'className' => 'q',
						'data-x' => '<&',
						'onLoad' => Nil::Null,
					) ), new Element( 'p', array( 'children' => 'y' ) ), new Element( 'style', array( 'href' => 'late', 'precedence' => 'low', 'children' => 'q{}' ) ) ) ),
				) ),
			) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => '3',
				'children' => new Element( self::$W, array(
					'p' => $p_3,
					'children' => new Arr( array( new Element( self::$Css, array( 'h' => '/late.css' ) ), new Element( 'style', array( 'href' => 'late', 'precedence' => 'low', 'children' => 'q{}' ) ) ) ),
				) ),
			) ) ) ),
		) );
	}

	public static function sheetsLater( $_ = null ) {
		$p_4 = self::delay( null, 5 );
		$q = self::delay( null, 20 );
		return new Element( 'main', array(
			'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => '2',
				'children' => new Element( self::$W, array(
					'p' => $p_4,
					'children' => new Arr( array( new Element( self::$Css, array( 'h' => '/one.css' ) ), '1' ) ),
				) ),
			) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => '3',
				'children' => new Element( self::$W, array(
					'p' => $q,
					'children' => new Arr( array( new Element( self::$Css, array( 'h' => '/one.css' ) ), new Element( self::$Css, array( 'h' => '/two.css', 'p' => 'top' ) ), '2', new Element( 'title', array( 'children' => 'late' ) ), new Element( 'meta', array( 'name' => 'late' ) ), new Element( 'script', array( 'async' => true, 'src' => '/late.js' ) ) ) ),
				) ),
			) ) ) ),
		) );
	}

	public static function sheetsNested( $_ = null ) {
		$p_5 = self::delay( null, 5 );
		$q_2 = self::delay( null, 15 );
		return new Element( 'main', array(
			'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => '2',
				'children' => new Element( self::$W, array(
					'p' => $p_5,
					'children' => new Arr( array( new Element( self::$Css, array( 'h' => '/one.css' ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
						'fallback' => new Element( self::$Css, array( 'h' => '/fb.css' ) ),
						'children' => new Element( self::$W, array(
							'p' => $q_2,
							'children' => new Arr( array( new Element( self::$Css, array( 'h' => '/in.css' ) ), 'x' ) ),
						) ),
					) ) ) ),
				) ),
			) ),
		) );
	}

	public static function scripts( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( 'a', new Element( 'script', array( 'async' => true, 'src' => '/a.js' ) ), 'b', new Element( 'script', array( 'async' => true, 'src' => '/a.js' ) ), new Element( 'script', array( 'async' => true, 'src' => '/m.js', 'type' => 'module', 'crossOrigin' => 'anonymous' ) ), new Element( 'script', array( 'src' => '/sync.js' ) ), new Element( 'script', array(
				'async' => true,
				'src' => '/ev.js',
				'onLoad' => new Func( static function ( $_ = null ) {
				}, 'onLoad', 0, is_arrow: true ),
			) ), new Element( 'script', array( 'async' => true, 'src' => '' ) ) ) ),
		) );
	}

	public static function images( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( ArrayProto::from( null, new Obj( array( 'length' => 12 ) ), new Func( static function ( $_ = null, $__2 = null, $i = null ) {
				return new Element( 'img', array( 'src' => ( '/' . Rt::str( $i ) . '.png' ) ), Element::key( $i ) );
			}, '', 2, is_arrow: true ) ), new Element( 'img', array( 'src' => '/0.png' ) ), new Element( 'img', array( 'src' => '/11.png', 'fetchPriority' => 'high' ) ), new Element( 'img', array( 'src' => '/l.png', 'loading' => 'lazy' ) ), new Element( 'img', array( 'src' => 'data:image/png,x' ) ), new Element( 'img', array( 'srcSet' => 'a 1x, b 2x', 'sizes' => '10vw', 'src' => '/s.png', 'crossOrigin' => 'anonymous' ) ), new Element( 'img', array( 'src' => '/low.png', 'fetchPriority' => 'low' ) ), new Element( 'picture', array( 'children' => new Element( 'img', array( 'src' => '/p.png' ) ) ) ), new Element( 'noscript', array( 'children' => new Element( 'img', array( 'src' => '/ns.png' ) ) ) ), new Element( 'img', array( 'src' => '/c.png', 'crossOrigin' => 'use-credentials', 'referrerPolicy' => 'origin' ) ) ) ),
		) );
	}

	public static function Hints( $_ = null ) {
		Rt::call( Modules::get( 'react-dom' )->get( 'prefetchDNS' ), null, '//dns' );
		Rt::call( Modules::get( 'react-dom' )->get( 'prefetchDNS' ), null, '//dns' );
		Rt::call( Modules::get( 'react-dom' )->get( 'preconnect' ), null, '//con' );
		Rt::call( Modules::get( 'react-dom' )->get( 'preconnect' ), null, '//con', new Obj( array( 'crossOrigin' => 'anonymous' ) ) );
		Rt::call( Modules::get( 'react-dom' )->get( 'preconnect' ), null, '//con', new Obj( array( 'crossOrigin' => 'x' ) ) );
		Rt::call( Modules::get( 'react-dom' )->get( 'preload' ), null, '/f.woff2', new Obj( array( 'as' => 'font', 'type' => 'font/woff2' ) ) );
		Rt::call( Modules::get( 'react-dom' )->get( 'preload' ), null, '/s.css', new Obj( array( 'as' => 'style' ) ) );
		Rt::call( Modules::get( 'react-dom' )->get( 'preload' ), null, '/s2.css', new Obj( array( 'as' => 'style', 'integrity' => 'i' ) ) );
		Rt::call( Modules::get( 'react-dom' )->get( 'preload' ), null, '/s.js', new Obj( array( 'as' => 'script', 'crossOrigin' => 'use-credentials', 'nonce' => 'n' ) ) );
		Rt::call( Modules::get( 'react-dom' )->get( 'preload' ), null, '/i.png', new Obj( array( 'as' => 'image', 'fetchPriority' => 'high' ) ) );
		Rt::call( Modules::get( 'react-dom' )->get( 'preload' ), null, '/i2.png', new Obj( array( 'as' => 'image', 'imageSrcSet' => 'q', 'imageSizes' => 'r' ) ) );
		Rt::call( Modules::get( 'react-dom' )->get( 'preload' ), null, '/v.mp4', new Obj( array( 'as' => 'video' ) ) );
		Rt::call( Modules::get( 'react-dom' )->get( 'preload' ), null, '/i.png', new Obj( array( 'as' => 'image' ) ) );
		Rt::call( Modules::get( 'react-dom' )->get( 'preload' ), null, 'x' );
		Rt::call( Modules::get( 'react-dom' )->get( 'preloadModule' ), null, '/mm.js' );
		Rt::call( Modules::get( 'react-dom' )->get( 'preloadModule' ), null, '/mm.js', new Obj( array( 'as' => 'script' ) ) );
		Rt::call( Modules::get( 'react-dom' )->get( 'preloadModule' ), null, '/w.js', new Obj( array( 'as' => 'worker', 'integrity' => 'q' ) ) );
		Rt::call( Modules::get( 'react-dom' )->get( 'preinit' ), null, '/pi.css', new Obj( array( 'as' => 'style', 'precedence' => 'pp' ) ) );
		Rt::call( Modules::get( 'react-dom' )->get( 'preinit' ), null, '/pd.css', new Obj( array( 'as' => 'style' ) ) );
		Rt::call( Modules::get( 'react-dom' )->get( 'preinit' ), null, '/pi.js', new Obj( array( 'as' => 'script', 'fetchPriority' => 'high' ) ) );
		Rt::call( Modules::get( 'react-dom' )->get( 'preinit' ), null, '/s.js', new Obj( array( 'as' => 'script' ) ) );
		Rt::call( Modules::get( 'react-dom' )->get( 'preinitModule' ), null, '/pm.js' );
		Rt::call( Modules::get( 'react-dom' )->get( 'preinitModule' ), null, '/mm.js', new Obj( array( 'as' => 'script' ) ) );
		return 'h';
	}

	public static function hints_2( $_ = null ) {
		return new Element( 'div', array(
			'children' => new Arr( array( new Element( self::$Hints, array() ), new Element( self::$Css, array( 'h' => '/s2.css' ) ), new Element( self::$Css, array( 'h' => '/s.css' ) ), new Element( 'img', array( 'src' => '/i.png' ) ) ) ),
		) );
	}

	public static function hintsLate( $_ = null ) {
		$p_6 = self::delay( null, 5 );
		return new Element( 'div', array(
			'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => 'f',
				'children' => new Element( self::$W, array( 'p' => $p_6, 'children' => new Element( self::$Hints, array() ) ) ),
			) ),
		) );
	}

	public static function nonces( $_ = null ) {
		return new Obj( array(
			'node' => new Element( 'div', array(
				'children' => new Arr( array( new Element( 'script', array( 'async' => true, 'src' => '/a.js', 'nonce' => 'x' ) ), new Element( 'style', array( 'href' => 'a', 'precedence' => 'b', 'nonce' => 'st', 'children' => 'a' ) ), new Element( 'style', array( 'href' => 'c', 'precedence' => 'b', 'children' => 'c' ) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array( 'children' => new Element( self::$W, array( 'p' => self::delay( null, 2 ), 'children' => 'x' ) ) ) ) ) ),
			) ),
			'options' => new Obj( array( 'nonce' => new Obj( array( 'script' => 'sc', 'style' => 'st' ) ), 'bootstrapScriptContent' => 'x' ) ),
		) );
	}

	public static function transitions( $_ = null ) {
		$p_7 = self::delay( null, 5 );
		return new Element( 'main', array(
			'children' => new Arr( array( new Element( self::$VT, array(
				'children' => new Arr( array( new Element( 'div', array( 'children' => 'a' ) ), new Element( 'p', array( 'children' => 'b' ) ) ) ),
			) ), new Element( self::$VT, array(
				'name' => 'n',
				'default' => 'd',
				'enter' => 'e',
				'exit' => new Obj( array( 'default' => 'x', 'back' => 'y' ) ),
				'share' => 's',
				'update' => 'none',
				'children' => new Element( 'div', array( 'children' => 'c' ) ),
			) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => new Element( self::$VT, array( 'children' => new Element( 'i', array( 'children' => 'f' ) ) ) ),
				'children' => new Element( self::$VT, array(
					'name' => 'hero',
					'children' => new Element( self::$W, array(
						'p' => $p_7,
						'children' => new Arr( array( new Element( 'div', array( 'children' => 'd' ) ), new Element( 'div', array( 'children' => 'e' ) ) ) ),
					) ),
				) ),
			) ), new Element( self::$VT, array(
				'children' => new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
					'fallback' => new Element( 'i', array( 'children' => 'g' ) ),
					'children' => new Element( self::$W, array( 'p' => $p_7, 'children' => new Element( 'b', array( 'children' => 'h' ) ) ) ),
				) ),
			) ) ) ),
		) );
	}

	public static function transitionImages( $_ = null ) {
		$p_8 = self::delay( null, 5 );
		return new Element( self::$VT, array(
			'children' => new Arr( array( new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => 'q',
				'children' => new Element( self::$VT, array( 'children' => new Element( 'img', array( 'src' => '/hero.png' ) ) ) ),
			) ), new Element( Modules::get( 'react' )->get( 'Suspense' ), array(
				'fallback' => 'q',
				'children' => new Element( self::$W, array(
					'p' => $p_8,
					'children' => new Element( self::$VT, array( 'children' => new Element( 'img', array( 'src' => '/hero2.png' ) ) ) ),
				) ),
			) ) ) ),
		) );
	}

	public static function bootstrapDuplicates( $_ = null ) {
		return new Obj( array(
			'node' => new Element( 'div', array(
				'children' => new Arr( array( new Element( 'script', array( 'async' => true, 'src' => '/a.js' ) ), new Element( 'script', array( 'async' => true, 'src' => '/m.js', 'type' => 'module' ) ) ) ),
			) ),
			'options' => new Obj( array( 'bootstrapScripts' => new Arr( array( '/a.js' ) ), 'bootstrapModules' => new Arr( array( '/m.js' ) ) ) ),
		) );
	}

}

return Module_160f767d00ab9025::init();
