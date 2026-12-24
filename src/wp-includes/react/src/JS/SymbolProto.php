<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `Symbol` */
final class SymbolProto extends Builtin {
	public const METHODS        = array(
		'toString' => 0,
		'valueOf'  => 0,
	);
	public const GETTERS        = array( 'description' );
	public const STATIC_METHODS = array(
		'for'    => 1,
		'keyFor' => 1,
	);
	public const TAG            = 'Symbol';

	/** The symbols that the language uses. */
	public const WELL_KNOWN = array( 'asyncDispose', 'asyncIterator', 'dispose', 'hasInstance', 'isConcatSpreadable', 'iterator', 'match', 'matchAll', 'replace', 'search', 'species', 'split', 'toPrimitive', 'toStringTag', 'unscopables' );

	public static function setUp( Obj $proto ): void {
		$proto->define( Sym::wellKnown( 'toPrimitive' )->key, new Func( self::toPrimitive( ... ), '[Symbol.toPrimitive]', 1, is_arrow: true ), Obj::NOT_ENUMERABLE | Obj::NOT_WRITABLE );
	}

	public static function setUpConstructor( Func $function ): void {
		foreach ( self::WELL_KNOWN as $name ) {
			$function->define( $name, Sym::wellKnown( $name ), Obj::NOT_ENUMERABLE | Obj::NOT_WRITABLE | Obj::NOT_CONFIGURABLE );
		}
	}

	public static function convert( mixed $self, mixed $description = null ): Sym {
		return new Sym( null === $description ? null : Rt::str( $description ) );
	}

	public static function valueOf( mixed $self ): Sym {
		$value = $self instanceof Boxed ? $self->value : $self;
		return $value instanceof Sym ? $value : Rt::fail( 'TypeError', 'Symbol.prototype method called on something that is not a symbol' );
	}

	public static function toString( mixed $self ): string {
		return (string) self::valueOf( $self );
	}

	/** `Symbol.prototype[ Symbol.toPrimitive ]` */
	public static function toPrimitive( mixed $self, mixed $hint = null ): Sym {
		return self::valueOf( $self );
	}

	public static function description( mixed $self ): ?string {
		return self::valueOf( $self )->description;
	}

	public static function for( mixed $self, mixed $key = null ): Sym {
		return Sym::for( Rt::str( $key ) );
	}

	public static function keyFor( mixed $self, mixed $symbol = null ): ?string {
		if ( ! $symbol instanceof Sym ) {
			Rt::fail( 'TypeError', Rt::display( $symbol ) . ' is not a symbol' );
		}
		return $symbol->registered ? $symbol->description : null;
	}
}
