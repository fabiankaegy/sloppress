<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `FormData` */
final class FormDataProto extends Web\Type {
	use Web\Entries;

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

	public static function set( FormData $self, mixed $name = null, mixed $value = null, mixed $file_name = null ): void {
		$self->entries = self::replaced( $self->entries, Rt::str( $name ), self::value( $value, $file_name ) );
	}

	/** @return list<array{0: string, 1: mixed}> */
	private static function current( FormData $self ): array {
		return $self->entries;
	}
}
