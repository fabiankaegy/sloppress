<?php

declare( strict_types = 1 );

namespace WordPress\React\Flight;

use WordPress\React\JS\{Arr, BigInt, DateObj, File, FormData, Func, MapObj, Nil, Obj, Promise, Rt, SetObj};
use WordPress\React\Modules;

/**
 * Reads what the browser sends to call a server function.
 *
 * Anyone can send anything here. The result has only plain values, uploads and functions that are
 * registered as server functions, and its size is limited even if its parts repeat each other.
 */
final class Reply {
	/** How many values the arguments can have, where a value counts each time that it appears. */
	private const MAX_SIZE = 1_000_000;

	private const MAX_BOUND = 1000;
	private const MAX_DEPTH = 512;

	/** @var array<string, string|File> The fields of the form that belong to it. */
	private array $parts = array();

	/** @var array<int, mixed> The parts that are decoded, or that are being decoded. */
	private array $values = array();

	/** @var array<int, string> The bytes of files that are typed arrays. */
	private array $contents = array();

	/** The part that is being decoded. */
	private int $current = 0;

	/** @var array<int, Promise> */
	private array $promises = array();

	/** @var \WeakMap<Obj, int> How many values each object has inside, when it is complete. */
	private \WeakMap $sizes;

	private function __construct( private readonly FormData $body, private readonly string $prefix ) {
		$this->sizes = new \WeakMap();
		foreach ( $body->entries as [ $name, $value ] ) {
			if ( str_starts_with( $name, $prefix ) ) {
				$this->parts[ substr( $name, strlen( $prefix ) ) ] ??= $value;
			}
		}
	}

	/**
	 * Reads the arguments that `encodeReply()` wrote in the browser.
	 *
	 * @throws \InvalidArgumentException If they are not valid.
	 */
	public static function decode( FormData|string $body ): Arr {
		$arguments = self::root( is_string( $body ) ? new FormData( array( array( '0', $body ) ) ) : $body, '' );
		return $arguments instanceof Arr ? $arguments : self::invalid( 'The arguments of a server function have to be an array.' );
	}

	private static function root( FormData $body, string $prefix ): mixed {
		try {
			return new self( $body, $prefix )->part( 0 );
		} catch ( \OutOfBoundsException | \InvalidArgumentException $error ) {
			throw $error;
		} catch ( \Exception $error ) {
			throw new \InvalidArgumentException( 'The arguments of the server function are not valid.', 0, $error );
		}
	}

	/** Returns the server function that a form calls when it is sent without JavaScript, with its arguments. */
	public static function action( FormData $body ): ?ServerReference {
		$fields   = array();
		$function = null;
		foreach ( $body->entries as [ $name, $value ] ) {
			if ( str_starts_with( $name, '$ACTION_ID_' ) ) {
				$function = array( substr( $name, 11 ), null );
			} elseif ( str_starts_with( $name, '$ACTION_REF_' ) ) {
				$function = array( null, substr( $name, 12 ) );
			} elseif ( ! str_starts_with( $name, '$ACTION_' ) ) {
				$fields[] = array( $name, $value );
			}
		}
		if ( ! $function ) {
			return null;
		}
		[ $id, $prefix ] = $function;
		return ( null !== $id ? Modules::server( $id ) : self::bound( $body, $prefix ) )->bind( array( new FormData( $fields ) ) );
	}

	/**
	 * Returns the `formState` for the render after an action, so that `useActionState()` has its result.
	 *
	 * @return array{0: mixed, 1: string, 2: string, 3: int}|null
	 */
	public static function form_state( mixed $result, FormData $body ): ?array {
		$key    = $body->first( '$ACTION_KEY' );
		$prefix = null;
		foreach ( $body->entries as [ $name ] ) {
			if ( str_starts_with( $name, '$ACTION_REF_' ) ) {
				$prefix = substr( $name, 12 );
			}
		}
		if ( ! is_string( $key ) || null === $prefix ) {
			return null;
		}
		$function = self::bound( $body, $prefix );
		return array( $result, $key, $function->id, count( $function->bound->value->list ) - 1 );
	}

	private static function bound( FormData $body, string $prefix ): ServerReference {
		$data = self::root( $body, "\$ACTION_$prefix:" );
		return self::reference( $data );
	}

	private static function invalid( string $message ): never {
		throw new \InvalidArgumentException( $message );
	}

	private static function reference( mixed $data ): ServerReference {
		$id    = $data instanceof Obj ? $data->get( 'id' ) : null;
		$bound = $data instanceof Obj ? $data->get( 'bound' ) : null;
		if ( ! is_string( $id ) ) {
			self::invalid( 'A server function has no id.' );
		}
		$function = Modules::server( $id );
		if ( null === $bound || Nil::Null === $bound ) {
			return $function;
		}
		$arguments = $bound instanceof Promise ? $bound->value : null;
		if ( ! $arguments instanceof Arr || count( $arguments->list ) > self::MAX_BOUND ) {
			self::invalid( 'The bound arguments of a server function are not valid.' );
		}
		return $function->bind( $arguments->list );
	}

	// Parts.

	private function part( int $id ): mixed {
		if ( ! array_key_exists( $id, $this->values ) ) {
			$json = $this->parts[ $id ] ?? null;
			if ( ! is_string( $json ) ) {
				self::invalid( "The part $id is missing." );
			}
			$outer               = $this->current;
			$this->current       = $id;
			$this->values[ $id ] = null;
			$this->values[ $id ] = $this->revive( json_decode( $json, false, self::MAX_DEPTH, JSON_THROW_ON_ERROR ), '', null );
			$this->current       = $outer;
		}
		return $this->values[ $id ];
	}

	private static function id( string $hex ): int {
		return ctype_xdigit( $hex ) && strlen( $hex ) <= 8 ? (int) hexdec( $hex ) : self::invalid( 'A reference is not valid.' );
	}

	/** How many values a value has, with itself. */
	private function size( mixed $value ): int {
		return 1 + ( is_object( $value ) ? $this->sizes[ $value ] ?? 0 : 0 );
	}

	/** Follows a reference such as `1:name:0`. */
	private function outlined( string $reference ): mixed {
		$path  = explode( ':', $reference );
		$value = $this->part( self::id( array_shift( $path ) ) );
		foreach ( $path as $name ) {
			$is_plain = $value instanceof Arr || $value instanceof Obj && Obj::class === $value::class;
			if ( ! $is_plain || ! array_key_exists( $name, $value instanceof Arr ? $value->list : $value->props ) ) {
				self::invalid( 'A reference is not valid.' );
			}
			$value = $value instanceof Arr ? $value->list[ $name ] : $value->props[ $name ];
		}
		if ( ( $value instanceof Arr || $value instanceof Obj && Obj::class === $value::class ) && ! isset( $this->sizes[ $value ] ) ) {
			self::invalid( 'Values that contain themselves are not supported.' );
		}
		return $value;
	}

	private function outlined_list( string $reference ): array {
		$value = $this->outlined( $reference );
		return $value instanceof Arr ? $value->list : self::invalid( 'A collection is not valid.' );
	}

	private function promise( int $id ): Promise {
		if ( ! isset( $this->promises[ $id ] ) ) {
			$this->promises[ $id ] = new Promise();
			$value                 = $this->outlined( dechex( $id ) );
			$this->promises[ $id ]->fulfill( $value );
			$this->sizes[ $this->promises[ $id ] ] = $this->size( $value );
		}
		return $this->promises[ $id ];
	}

	private function form_data( string $id ): FormData {
		$prefix  = "{$this->prefix}_{$id}_";
		$entries = array();
		foreach ( $this->body->entries as [ $name, $value ] ) {
			if ( str_starts_with( $name, $prefix ) ) {
				$entries[] = array( substr( $name, strlen( $prefix ) ), $value );
			}
		}
		return new FormData( $entries );
	}

	/** Reads a buffer or a typed array, which React sends as a file. */
	private function bytes( string $tag, int $id ): Obj {
		$file = $this->parts[ $id ] ?? null;
		if ( ! $file instanceof File ) {
			self::invalid( 'A file is missing.' );
		}
		// PHP copies a string only when it changes, so the same file can be there many times.
		return Bytes::decode( $tag, $this->contents[ $id ] ??= $file->content() );
	}

	/** Remembers how large an object is. */
	private function sized( Obj $object, int $size ): Obj {
		if ( $size > self::MAX_SIZE ) {
			self::invalid( 'The arguments of the server function are too large.' );
		}
		$this->sizes[ $object ] = $size;
		return $object;
	}

	// Values.

	/**
	 * Converts decoded JSON.
	 *
	 * @param mixed    $value
	 * @param string   $key
	 * @param Obj|null $parent The object that gets it, or null for the part itself.
	 */
	private function revive( mixed $value, string $key, ?Obj $parent ): mixed {
		if ( is_string( $value ) ) {
			return str_starts_with( $value, '$' ) ? $this->special( $value, $key ) : $value;
		}
		$size = 0;
		if ( is_array( $value ) ) {
			$array = new Arr();
			$this->place( $array, $key, $parent );
			foreach ( $value as $index => $item ) {
				$item                  = $this->revive( $item, (string) $index, $array );
				$size                 += $this->size( $item );
				$array->list[ $index ] = $item;
			}
			return $this->sized( $array, $size );
		}
		if ( $value instanceof \stdClass ) {
			$object = new Obj();
			$this->place( $object, $key, $parent );
			foreach ( (array) $value as $name => $item ) {
				$item = $this->revive( $item, (string) $name, $object );
				if ( null !== $item ) {
					$size                  += $this->size( $item );
					$object->props[ $name ] = $item;
				}
			}
			return $this->sized( $object, $size );
		}
		return null === $value ? Nil::Null : ( is_float( $value ) ? Rt::norm( $value ) : $value );
	}

	/** Puts an object in its place before it is complete, because its parts can refer to each other. */
	private function place( Obj $object, string $key, ?Obj $parent ): void {
		if ( $parent instanceof Arr ) {
			$parent->list[ (int) $key ] = $object;
		} elseif ( $parent ) {
			$parent->props[ $key ] = $object;
		} else {
			$this->values[ $this->current ] = $object;
		}
	}

	/** Converts a string that starts with `$`. */
	private function special( string $value, string $key ): mixed {
		$rest = substr( $value, 2 );
		switch ( $value[1] ?? '' ) {
			case '$':
				return substr( $value, 1 );
			case '@':
				return $this->promise( self::id( $rest ) );
			case 'h':
				$function = self::reference( $this->outlined( $rest ) );
				// Something with a function `then` would be a promise.
				return 'then' === $key ? Nil::Null : $function;
			case 'Q':
				$map  = new MapObj();
				$size = 0;
				foreach ( $this->outlined_list( $rest ) as $entry ) {
					if ( ! $entry instanceof Arr || 2 !== count( $entry->list ) ) {
						self::invalid( 'A map is not valid.' );
					}
					$size += $this->size( $entry );
					$map->put( ...$entry->list );
				}
				return $this->sized( $map, $size );
			case 'W':
			case 'i':
				$values = $this->outlined_list( $rest );
				$size   = array_sum( array_map( $this->size( ... ), $values ) );
				return $this->sized( 'W' === $value[1] ? SetObj::of( $values ) : Rt::iterator( new Arr( $values ) ), $size );
			case 'K':
				return $this->form_data( (string) self::id( $rest ) );
			case 'B':
				$file = $this->parts[ self::id( $rest ) ] ?? null;
				return $file instanceof File ? $file : self::invalid( 'A file is missing.' );
			case 'I':
				return INF;
			case '-':
				return '$-0' === $value ? -0.0 : -INF;
			case 'N':
				return NAN;
			case 'u':
				return null;
			case 'D':
				return new DateObj( DateObj::parse( $rest ) );
			case 'n':
				return strlen( $rest ) <= 300 && preg_match( '/^-?\d+$/D', $rest ) ? new BigInt( $rest ) : self::invalid( 'A BigInt is not valid.' );
		}
		if ( Bytes::is_tag( $value[1] ?? '' ) ) {
			return $this->bytes( $value[1], self::id( $rest ) );
		}
		if ( ! ctype_xdigit( $value[1] ?? '' ) ) {
			self::invalid( 'Streams are not supported as arguments of server functions. Send a file or a string.' );
		}
		$value = $this->outlined( substr( $value, 1 ) );
		return 'then' === $key && $value instanceof Func ? Nil::Null : $value;
	}
}
