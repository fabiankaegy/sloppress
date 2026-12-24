<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `File` */
final class FileProto extends Builtin {
	public const LENGTH  = 2;
	public const PARENT  = 'Blob';
	public const GETTERS = array( 'lastModified', 'name' );
	public const TAG     = 'File';

	public static function make( Obj $target, mixed $parts = null, mixed $name = null, mixed $options = null ): File {
		$modified = $options instanceof Obj ? $options->get( 'lastModified' ) : null;
		return new File( null, BlobProto::typeFrom( $options ), Rt::str( $name ), BlobProto::join( $parts ), null === $modified ? null : Rt::int( $modified ), Rt::targetPrototype( $target, 'File' ) );
	}

	public static function lastModified( File $self ): int {
		return $self->modified;
	}

	public static function name( File $self ): ?string {
		return $self->name;
	}
}
