<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** A primitive value as an object, such as `new String( 'a' )`. */
final class Boxed extends Obj {
	public function __construct( public readonly mixed $value, ?Obj $proto = null ) {
		parent::__construct( is_string( $value ) ? Rt::list( $value ) : array(), $proto ?? Rt::prototypeOf( $value ) );
		if ( is_string( $value ) ) {
			$this->define( 'length', Str::length( $value ), self::NOT_ENUMERABLE | self::NOT_WRITABLE );
		}
	}

	public function className(): string {
		return is_string( $this->value ) ? 'String' : ( is_bool( $this->value ) ? 'Boolean' : 'Number' );
	}
}
