<?php
// This file is generated. Do not edit it.

namespace WordPress\React\Compiled;

use WordPress\React\{Element, Modules};
use WordPress\React\JS\{Accessor, Arr, ArrayProto, AsyncGen, BigInt, Func, Gen, Json, MathApi, Nil, NumberProto, Obj, ObjectApi, Promise, Realm, RegExp, Rt, StringProto, Sym};

final class Module_da80e30d93a395ef {
	public static $inputs = null;
	public static $selects = null;
	public static $textareas = null;
	public static $actions = null;
	public static $actionsBootstrap = null;
	public static $serverAction = null;
	public static $server = null;
	public static $FormWithLink = null;
	public static $actionState = null;
	public static $formState = null;
	public static $formStateOther = null;

	public static function init(): Obj {
		self::$serverAction = new Func( self::serverAction( ... ), 'serverAction', 1 );
		self::$FormWithLink = new Func( self::FormWithLink( ... ), 'FormWithLink', 0 );
		self::$inputs = new Func( self::inputs( ... ), 'inputs', 0, is_arrow: true );
		self::$selects = new Func( self::selects( ... ), 'selects', 0, is_arrow: true );
		self::$textareas = new Func( self::textareas( ... ), 'textareas', 0, is_arrow: true );
		self::$actions = new Func( self::actions( ... ), 'actions', 0, is_arrow: true );
		self::$actionsBootstrap = new Func( self::actionsBootstrap( ... ), 'actionsBootstrap', 0, is_arrow: true );
		self::$server = new Func( self::server( ... ), 'server', 0, is_arrow: true );
		self::$actionState = new Func( self::actionState( ... ), 'actionState', 0, is_arrow: true );
		self::$formState = new Func( self::formState( ... ), 'formState', 0, is_arrow: true );
		self::$formStateOther = new Func( self::formStateOther( ... ), 'formStateOther', 0, is_arrow: true );
		return new Obj( array( 'actionState' => self::$actionState, 'actions' => self::$actions, 'actionsBootstrap' => self::$actionsBootstrap, 'formState' => self::$formState, 'formStateOther' => self::$formStateOther, 'inputs' => self::$inputs, 'selects' => self::$selects, 'server' => self::$server, 'textareas' => self::$textareas ) );
	}

	public static function serverAction( $_this = null, $id = null, $bound = null ) {
		$bound ??= new Arr();
		$f = Rt::asyncFunction( Rt::sync( static function ( $_ = null ) {
		} ), 'f', 0 );
		Rt::set( $f, '$$FORM_ACTION', new Func( static function ( $_ = null, $prefix = null ) use ( $bound, $id ) {
			$data = Rt::construct( Realm::read( 'FormData' ) );
			Rt::invoke( $data, 'append', Rt::add( '$ACTION_REF_', $prefix ), '' );
			Rt::invoke( $bound, 'forEach', new Func( static function ( $_ = null, $b = null, $i = null ) use ( $data, $prefix ) {
				return Rt::invoke( $data, 'append', ( '$ACTION_' . Rt::str( $prefix ) . ':' . Rt::str( $i ) ), Rt::display( $b ) );
			}, '', 2, is_arrow: true ) );
			return new Obj( array(
				'name' => Rt::add( '$ACTION_ID_', $id ),
				'method' => 'POST',
				'encType' => 'multipart/form-data',
				'data' => $data,
			) );
		}, '', 1, is_arrow: true ) );
		Rt::set( $f, '$$IS_SIGNATURE_EQUAL', new Func( static function ( $_ = null, $ref = null, $n = null ) use ( $id, $bound ) {
			return ( ( Rt::same( $ref, $id ) ) && ( Rt::same( $n, Rt::get( $bound, 'length' ) ) ) );
		}, '', 2, is_arrow: true ) );
		Rt::set( $f, 'bind', new Func( static function ( $_ = null, $self = null, ...$args ) use ( $id, $bound ) {
			$args = new Arr( $args );
			return self::serverAction( null, $id, new Arr( array( ...Rt::list( $bound ), ...Rt::list( $args ) ) ) );
		}, '', 1, is_arrow: true ) );
		return $f;
	}

	public static function FormWithLink( $_this = null ) {
		$_1 = Rt::take( \WordPress\React\Api\React::useActionState( null, self::serverAction( null, 'z' ), 'start', '/link' ), 2 );
		$state = $_1[0] ?? null;
		$action = $_1[1] ?? null;
		return new Element( 'form', array( 'action' => $action, 'children' => $state ) );
	}

	public static function inputs( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( 'input', array(
				'type' => 'text',
				'name' => 'a',
				'value' => '1',
				'defaultValue' => '2',
				'onChange' => new Func( static function ( $_ = null ) {
				}, 'onChange', 0, is_arrow: true ),
			) ), new Element( 'input', array( 'defaultValue' => '2' ) ), new Element( 'input', array( 'type' => 'checkbox', 'checked' => false, 'defaultChecked' => true ) ), new Element( 'input', array( 'type' => 'checkbox', 'defaultChecked' => true, 'value' => 0 ) ), new Element( 'input', array( 'value' => false ) ), new Element( 'input', array( 'value' => '', 'name' => 5 ) ), new Element( 'button', array( 'value' => 'v', 'name' => 'n', 'type' => 'submit', 'children' => 'x' ) ) ) ),
		) );
	}

	public static function selects( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( 'select', array(
				'value' => 'b',
				'onChange' => new Func( static function ( $_ = null ) {
				}, 'onChange', 0, is_arrow: true ),
				'children' => new Arr( array( new Element( 'option', array( 'value' => 'a', 'children' => 'A' ) ), new Element( 'option', array( 'value' => 'b', 'children' => 'B' ) ), new Element( 'option', array( 'children' => 'b' ) ) ) ),
			) ), new Element( 'select', array(
				'defaultValue' => new Arr( array( '1', 2 ) ),
				'multiple' => true,
				'children' => new Arr( array( new Element( 'option', array( 'children' => '1' ) ), new Element( 'optgroup', array( 'label' => 'g', 'children' => new Element( 'option', array( 'value' => 2, 'children' => 'two' ) ) ) ), new Element( 'option', array( 'children' => new Arr( array( 'a', 1 ) ) ) ) ) ),
			) ), new Element( 'select', array( 'children' => new Element( 'option', array( 'selected' => true, 'children' => 'x' ) ) ) ), new Element( 'select', array(
				'defaultValue' => 'a1',
				'children' => new Element( 'option', array( 'children' => new Arr( array( 'a', 1 ) ) ) ),
			) ), new Element( 'select', array(
				'value' => Nil::Null,
				'children' => new Element( 'option', array( 'value' => '', 'children' => 'n' ) ),
			) ) ) ),
		) );
	}

	public static function textareas( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( 'textarea', array(
				'value' => 'a<b',
				'onChange' => new Func( static function ( $_ = null ) {
				}, 'onChange', 0, is_arrow: true ),
			) ), new Element( 'textarea', array( 'defaultValue' => 5 ) ), new Element( 'textarea', array( 'children' => 'child' ) ), new Element( 'textarea', array() ), new Element( 'textarea', array( 'value' => '' ) ) ) ),
		) );
	}

	public static function actions( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Arr( array( new Element( 'form', array(
				'action' => new Func( static function ( $_ = null ) {
				}, 'action', 0, is_arrow: true ),
				'className' => 'x',
				'method' => 'post',
				'children' => new Arr( array( new Element( 'button', array(
					'formAction' => new Func( static function ( $_ = null ) {
					}, 'formAction', 0, is_arrow: true ),
					'name' => 'n',
					'children' => 'x',
				) ), new Element( 'input', array(
					'type' => 'submit',
					'formAction' => Rt::asyncFunction( Rt::sync( static function ( $_ = null ) {
					} ), 'formAction', 0 ),
				) ) ) ),
			) ), new Element( 'form', array( 'action' => '/x', 'encType' => 'multipart/form-data', 'method' => 'post', 'target' => '_blank' ) ), new Element( 'button', array(
				'formAction' => '/y',
				'formMethod' => 'get',
				'formEncType' => 'a',
				'formTarget' => 't',
				'children' => 'y',
			) ) ) ),
		) );
	}

	public static function actionsBootstrap( $_ = null ) {
		return new Obj( array(
			'node' => new Element( 'form', array(
				'action' => new Func( static function ( $_ = null ) {
				}, 'action', 0, is_arrow: true ),
			) ),
			'options' => new Obj( array(
				'bootstrapScripts' => new Arr( array( '/a.js' ) ),
				'bootstrapScriptContent' => 'x("</script>")',
				'nonce' => 'abc',
			) ),
		) );
	}

	public static function server( $_ = null ) {
		return new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
			'children' => new Element( 'form', array(
				'action' => self::serverAction( null, 'a' ),
				'children' => new Arr( array( new Element( 'input', array( 'name' => 'q' ) ), new Element( 'button', array( 'formAction' => self::serverAction( null, 'b', new Arr( array( 1, '<' ) ) ), 'children' => 'x' ) ), new Element( 'input', array( 'type' => 'image', 'formAction' => self::serverAction( null, 'c' ) ) ) ) ),
			) ),
		) );
	}

	public static function actionState( $_ = null ) {
		return new Element( self::$FormWithLink, array() );
	}

	public static function formState( $_ = null ) {
		return new Obj( array(
			'node' => new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
				'children' => new Arr( array( new Element( self::$FormWithLink, array() ), new Element( 'b', array() ) ) ),
			) ),
			'options' => new Obj( array( 'formState' => new Arr( array( 'done', 'p/link', 'z', 0 ) ) ) ),
		) );
	}

	public static function formStateOther( $_ = null ) {
		return new Obj( array(
			'node' => new Element( Modules::get( 'react/jsx-runtime' )->get( 'Fragment' ), array(
				'children' => new Arr( array( new Element( self::$FormWithLink, array() ), new Element( 'b', array() ) ) ),
			) ),
			'options' => new Obj( array( 'formState' => new Arr( array( 'done', 'p/other', 'z', 0 ) ) ) ),
		) );
	}

}

return Module_da80e30d93a395ef::init();
