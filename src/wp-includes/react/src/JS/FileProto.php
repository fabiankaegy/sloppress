<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `File` */
final class FileProto extends Web\Type {
	public const LENGTH  = 2;
	public const PARENT  = 'Blob';
	public const GETTERS = array( 'lastModified', 'name' );
	public const TAG     = 'File';

	public static function make( Obj $target, mixed ...$arguments ): File {
		self::need( $arguments, 2 );
		$content  = BlobProto::join( $arguments[0], $arguments[2] ?? null );
		$name     = self::wellFormed( $arguments[1] );
		$options  = self::options( $arguments[2] ?? null );
		$modified = $options->get( 'lastModified' );
		return new File( null, BlobProto::typeFrom( $options ), $name, $content, null === $modified ? null : Rt::int( $modified ), Rt::targetPrototype( $target, 'File' ) );
	}

	public static function lastModified( File $self ): int {
		return $self->modified;
	}

	public static function name( File $self ): ?string {
		return $self->name;
	}
}
