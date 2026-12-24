<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function strlen;

/** A `File` or a `Blob`, such as an upload. */
final class File extends Obj {
	/** In milliseconds. */
	public readonly int $modified;

	/**
	 * @param string|null $path    The file with the content, or `null` if the content is in memory.
	 * @param string|null $name    The name that it had on the computer of the user. A `Blob` has none.
	 */
	public function __construct( public readonly ?string $path, public readonly string $type = '', public readonly ?string $name = null, private readonly string $content = '', ?int $modified = null, ?Obj $proto = null ) {
		$this->props    = array();
		$this->proto    = $proto ?? Realm::prototype( $this->className() );
		$this->modified = $modified ?? ( null === $path ? (int) ( 1000 * microtime( true ) ) : 1000 * (int) filemtime( $path ) );
	}

	public function className(): string {
		return null === $this->name ? 'Blob' : 'File';
	}

	public function size(): int {
		return null === $this->path ? strlen( $this->content ) : (int) filesize( $this->path );
	}

	public function content(): string {
		return null === $this->path ? $this->content : (string) file_get_contents( $this->path );
	}

	/** Returns the same content with a name. */
	public function named( string $name ): self {
		return new self( $this->path, $this->type, $name, $this->content );
	}
}
