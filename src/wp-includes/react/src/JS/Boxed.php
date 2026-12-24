<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function is_bool, is_float, is_int, is_string;

/** A primitive value as an object, such as `new String( 'a' )`. */
final class Boxed extends Obj {
	public function __construct( public readonly mixed $value, ?Obj $proto = null ) {
		parent::__construct( array(), $proto ?? Rt::prototypeOf( $value ) );
		if ( is_string( $value ) ) {
			for ( $index = 0, $length = Str::length( $value ); $index < $length; $index++ ) {
				$this->props[ $index ]      = Str::at( $value, $index );
				$this->attributes[ $index ] = self::NOT_WRITABLE | self::NOT_CONFIGURABLE;
			}
			$this->define( 'length', Str::length( $value ), self::NOT_ENUMERABLE | self::NOT_WRITABLE | self::NOT_CONFIGURABLE );
		}
	}

	public function className(): string {
		return match ( true ) {
			is_string( $this->value ) => 'String',
			is_bool( $this->value ) => 'Boolean',
			is_int( $this->value ), is_float( $this->value ) => 'Number',
			default => 'Object',
		};
	}
}
