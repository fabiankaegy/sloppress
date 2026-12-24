<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `FormData` */
final class FormDataProto extends Web\Type {
	public const METHODS = array(
		'append'  => 2,
		'delete'  => 1,
		'entries' => 0,
		'forEach' => 1,
		'get'     => 1,
		'getAll'  => 1,
		'has'     => 1,
		'keys'    => 0,
		'set'     => 2,
		'values'  => 0,
	);
	public const SYMBOLS = array( 'iterator' => 'entries' );
	public const TAG     = 'FormData';

	public static function make( Obj $target, mixed $form = null ): FormData {
		if ( null !== $form ) {
			Rt::fail( 'TypeError', 'There are no forms on the server. Use `append()` to add values.' );
		}
		return new FormData( array(), Rt::targetPrototype( $target, 'FormData' ) );
	}

	private static function value( mixed $value, mixed $name ): mixed {
		if ( ! $value instanceof File ) {
			return Rt::str( $value );
		}
		return null === $name && null !== $value->name ? $value : $value->named( null === $name ? 'blob' : Rt::str( $name ) );
	}

	public static function append( FormData $self, mixed $name = null, mixed $value = null, mixed $file_name = null ): void {
		$self->entries[] = array( Rt::str( $name ), self::value( $value, $file_name ) );
	}

	public static function delete( FormData $self, mixed $name = null ): void {
		$name          = Rt::str( $name );
		$self->entries = array_values( array_filter( $self->entries, static fn ( array $entry ): bool => $entry[0] !== $name ) );
	}

	public static function get( FormData $self, mixed $name = null ): mixed {
		return $self->first( Rt::str( $name ) ) ?? Nil::Null;
	}

	public static function getAll( FormData $self, mixed $name = null ): Arr {
		$name = Rt::str( $name );
		return new Arr( array_column( array_filter( $self->entries, static fn ( array $entry ): bool => $entry[0] === $name ), 1 ) );
	}

	public static function has( FormData $self, mixed $name = null ): bool {
		return null !== $self->first( Rt::str( $name ) );
	}

	/** Replaces the first entry with this name, and removes the others. */
	public static function set( FormData $self, mixed $name = null, mixed $value = null, mixed $file_name = null ): void {
		$name    = Rt::str( $name );
		$value   = self::value( $value, $file_name );
		$entries = array();
		$is_set  = false;
		foreach ( $self->entries as $entry ) {
			if ( $entry[0] !== $name ) {
				$entries[] = $entry;
			} elseif ( ! $is_set ) {
				$entries[] = array( $name, $value );
				$is_set    = true;
			}
		}
		$self->entries = $is_set ? $entries : array( ...$entries, array( $name, $value ) );
	}

	public static function forEach( FormData $self, mixed $callback = null, mixed $context = null ): void {
		foreach ( $self->entries as [ $name, $value ] ) {
			Rt::call( $callback, $context, $value, $name, $self );
		}
	}

	public static function entries( FormData $self ): Gen {
		return Gen::native( 'FormData Iterator', static fn () => yield from array_map( static fn ( array $entry ): Arr => new Arr( $entry ), $self->entries ) );
	}

	public static function keys( FormData $self ): Gen {
		return Gen::native( 'FormData Iterator', static fn () => yield from array_column( $self->entries, 0 ) );
	}

	public static function values( FormData $self ): Gen {
		return Gen::native( 'FormData Iterator', static fn () => yield from array_column( $self->entries, 1 ) );
	}
}
