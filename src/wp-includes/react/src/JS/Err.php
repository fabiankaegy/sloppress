<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function array_key_exists;

/** An `Error`. */
class Err extends Obj {
	/** The PHP exception that it stands for. */
	public ?\Throwable $native = null;

	public function className(): string {
		return 'Error';
	}

	/** @param string $type The name of a class, or else the name of a `DOMException`. */
	public static function create( string $type, string $message ): self {
		if ( ! isset( ErrorProto::TYPES[ $type ] ) ) {
			return new Web\DomException( $message, $type );
		}
		$error = new self( array( 'message' => $message ), Realm::prototype( $type ) );

		$error->attributes['message'] = self::NOT_ENUMERABLE;
		return $error;
	}

	public function get( int|string $key, mixed $receiver = null ): mixed {
		if ( 'stack' === $key && ! array_key_exists( 'stack', $this->props ) ) {
			return Rt::str( $this->get( 'name' ) ) . ': ' . Rt::str( $this->get( 'message' ) );
		}
		return parent::get( $key, $receiver );
	}
}
