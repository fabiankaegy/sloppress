<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** A `File` or a `Blob`, such as an upload. */
final class File extends Obj {
	/**
	 * @param string      $path The file with the content.
	 * @param string|null $name The name that it had on the computer of the user. A `Blob` has none.
	 */
	public function __construct( public readonly string $path, public readonly string $type = '', public readonly ?string $name = null ) {
		parent::__construct(
			array(
				'size'        => (int) filesize( $path ),
				'type'        => $type,
				'text'        => new Func( fn (): Promise => Promise::of( file_get_contents( $this->path ) ), 'text' ),
				'arrayBuffer' => new Func( static fn (): never => Rt::fail( 'TypeError', 'Files have no array buffers in PHP. Use `text()`, or handle the file in PHP code.' ), 'arrayBuffer' ),
			) + ( null === $name ? array() : array(
				'name'         => $name,
				'lastModified' => 1000 * (int) filemtime( $path ),
			) )
		);
	}

	public function className(): string {
		return null === $this->name ? 'Blob' : 'File';
	}
}
