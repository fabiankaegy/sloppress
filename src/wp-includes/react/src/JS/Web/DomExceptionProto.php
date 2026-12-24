<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Func, Nil, Obj, Realm, Rt};

/** `DOMException` */
final class DomExceptionProto extends Type {
	public const PARENT    = 'Error';
	public const GETTERS   = array( 'code', 'message', 'name' );
	public const TAG       = 'DOMException';
	public const CONSTANTS = array(
		'INDEX_SIZE_ERR'              => 1,
		'DOMSTRING_SIZE_ERR'          => 2,
		'HIERARCHY_REQUEST_ERR'       => 3,
		'WRONG_DOCUMENT_ERR'          => 4,
		'INVALID_CHARACTER_ERR'       => 5,
		'NO_DATA_ALLOWED_ERR'         => 6,
		'NO_MODIFICATION_ALLOWED_ERR' => 7,
		'NOT_FOUND_ERR'               => 8,
		'NOT_SUPPORTED_ERR'           => 9,
		'INUSE_ATTRIBUTE_ERR'         => 10,
		'INVALID_STATE_ERR'           => 11,
		'SYNTAX_ERR'                  => 12,
		'INVALID_MODIFICATION_ERR'    => 13,
		'NAMESPACE_ERR'               => 14,
		'INVALID_ACCESS_ERR'          => 15,
		'VALIDATION_ERR'              => 16,
		'TYPE_MISMATCH_ERR'           => 17,
		'SECURITY_ERR'                => 18,
		'NETWORK_ERR'                 => 19,
		'ABORT_ERR'                   => 20,
		'URL_MISMATCH_ERR'            => 21,
		'QUOTA_EXCEEDED_ERR'          => 22,
		'TIMEOUT_ERR'                 => 23,
		'INVALID_NODE_TYPE_ERR'       => 24,
		'DATA_CLONE_ERR'              => 25,
	);

	/** The names that have a number. */
	private const CODES = array(
		'IndexSizeError'             => 1,
		'HierarchyRequestError'      => 3,
		'WrongDocumentError'         => 4,
		'InvalidCharacterError'      => 5,
		'NoModificationAllowedError' => 7,
		'NotFoundError'              => 8,
		'NotSupportedError'          => 9,
		'InUseAttributeError'        => 10,
		'InvalidStateError'          => 11,
		'SyntaxError'                => 12,
		'InvalidModificationError'   => 13,
		'NamespaceError'             => 14,
		'InvalidAccessError'         => 15,
		'TypeMismatchError'          => 17,
		'SecurityError'              => 18,
		'NetworkError'               => 19,
		'AbortError'                 => 20,
		'URLMismatchError'           => 21,
		'QuotaExceededError'         => 22,
		'TimeoutError'               => 23,
		'InvalidNodeTypeError'       => 24,
		'DataCloneError'             => 25,
	);

	public static function make( Obj $target, mixed $message = null, mixed $options = null ): DomException {
		$name  = $options instanceof Obj ? $options->get( 'name' ) : $options;
		$error = new DomException( null === $message ? '' : Rt::str( $message ), null === $name || Nil::Null === $options ? 'Error' : Rt::str( $name ), Rt::targetPrototype( $target, 'DOMException' ) );
		if ( $options instanceof Obj && $options->has( 'cause' ) ) {
			$error->define( 'cause', $options->get( 'cause' ), Obj::NOT_ENUMERABLE );
		}
		return $error;
	}

	/** Only the objects inherit from `Error`. */
	public static function setUpConstructor( Func $constructor ): void {
		$constructor->proto = Realm::prototype( 'Function' );
	}

	public static function code( DomException $self ): int {
		return self::CODES[ $self->type ] ?? 0;
	}

	public static function message( DomException $self ): string {
		return $self->message;
	}

	public static function name( DomException $self ): string {
		return $self->type;
	}
}
