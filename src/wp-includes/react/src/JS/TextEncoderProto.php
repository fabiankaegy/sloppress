<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function strlen;

/** `TextEncoder` */
final class TextEncoderProto extends Web\Type {
	public const METHODS = array(
		'encode'     => 0,
		'encodeInto' => 2,
	);
	public const GETTERS = array( 'encoding' );
	public const TAG     = 'TextEncoder';

	public static function make( Obj $target ): Obj {
		return new Obj( array(), Rt::targetPrototype( $target, 'TextEncoder' ) );
	}

	/** Returns text as it is outside of JavaScript, where characters are always complete. */
	public static function utf8( string $text ): string {
		return StringProto::toWellFormed( $text );
	}

	public static function encoding(): string {
		return 'utf-8';
	}

	public static function encode( mixed $self, mixed $text = null ): TypedArray {
		return TypedArray::of( 'Uint8', null === $text ? '' : self::utf8( Rt::str( $text ) ) );
	}

	/** Writes as many characters as fit. */
	public static function encodeInto( mixed $self, mixed $text, TypedArray $target ): Obj {
		if ( 'Uint8' !== $target->type ) {
			Rt::fail( 'TypeError', 'The target has to be a Uint8Array' );
		}
		$bytes = mb_strcut( self::utf8( Rt::str( $text ) ), 0, $target->length(), 'UTF-8' );
		$target->write( 0, $bytes );
		return new Obj(
			array(
				'read'    => Str::length( $bytes ),
				'written' => strlen( $bytes ),
			)
		);
	}
}
