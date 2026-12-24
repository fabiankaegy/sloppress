<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function count, is_float, is_int, is_string, max, preg_match;

/** `Function` */
final class FunctionProto extends Builtin {
	public const LENGTH  = 1;
	public const METHODS = array(
		'apply'    => 2,
		'bind'     => 1,
		'call'     => 1,
		'toString' => 0,
	);

	public static function setUp( Obj $proto ): void {
		Realm::$default_has_instance = new Func( self::hasInstance( ... ), '[Symbol.hasInstance]', 1, is_arrow: true );
		$proto->define( Sym::wellKnown( 'hasInstance' )->key, Realm::$default_has_instance, Obj::NOT_ENUMERABLE | Obj::NOT_WRITABLE | Obj::NOT_CONFIGURABLE );
		$proto->define( 'length', 0, Obj::NOT_ENUMERABLE | Obj::NOT_WRITABLE );
		$proto->define( 'name', '', Obj::NOT_ENUMERABLE | Obj::NOT_WRITABLE );
	}

	public static function make( ?Obj $target ): never {
		Rt::fail( 'EvalError', 'Code generation from strings is not supported' );
	}

	public static function convert(): never {
		self::make( null );
	}

	private static function function( mixed $self ): mixed {
		return Rt::callable( $self ) ? $self : Rt::fail( 'TypeError', 'Function.prototype method called on ' . Rt::describe( $self ) . ', which is not a function' );
	}

	public static function call( mixed $self, mixed $this_arg = null, mixed ...$arguments ): mixed {
		return Rt::call( self::function( $self ), $this_arg, ...$arguments );
	}

	public static function apply( mixed $self, mixed $this_arg = null, mixed $arguments = null ): mixed {
		return Rt::call( self::function( $self ), $this_arg, ...( null === $arguments || Nil::Null === $arguments ? array() : Rt::arrayLike( $arguments ) ) );
	}

	public static function bind( mixed $self, mixed $this_arg = null, mixed ...$bound ): Func {
		$self     = Rt::object( self::function( $self ) );
		$function = new Func(
			static fn ( mixed $_, mixed ...$arguments ): mixed => Rt::call( $self, $this_arg, ...$bound, ...$arguments ),
			is_arrow: ! Rt::isConstructor( $self )
		);

		$function->construct = static fn ( Obj $target, mixed ...$arguments ): mixed => Rt::construct( $self, array( ...$bound, ...$arguments ), $target === $function ? $self : $target );
		$function->bound_target = $self;
		$function->proto     = $self->parent();
		if ( $self->hasOwn( 'length' ) ) {
			$length = $self->get( 'length' );
			if ( is_int( $length ) || is_float( $length ) ) {
				$function->length = is_float( $length ) && is_infinite( $length ) ? ( $length > 0 ? $length : 0 ) : max( 0, Rt::int( $length ) - count( $bound ) );
			}
		}
		$name           = $self->get( 'name' );
		$function->name = 'bound ' . ( is_string( $name ) ? $name : '' );
		return $function;
	}

	public static function toString( mixed $self ): string {
		$name = self::function( $self ) instanceof Func ? $self->name : '';
		return $self instanceof Func && $self->is_class ? "class $name { }" : 'function ' . ( preg_match( '/^(?:[gs]et )?[\w$]*$/D', $name ) ? $name : ( preg_match( '/^\[Symbol\.\w+\]$/D', $name ) ? $name : '' ) ) . '() { [native code] }';
	}

	/** `Function.prototype[ Symbol.hasInstance ]` */
	public static function hasInstance( mixed $self, mixed $value = null ): bool {
		return Rt::hasInstance( $self, $value );
	}
}
