<?php

declare( strict_types = 1 );

namespace WordPress\React\Flight;

use WordPress\React\JS\{Arr, AsyncGen, BigInt, BlobProto, DateObj, File, FormData, Func, Gen, MapObj, Nil, Obj, Promise, Rt, SetObj, Sym};
use WordPress\React\JS\Web\Streams;
use WordPress\React\Modules;

use function array_key_exists, count, explode, implode, is_array, is_float, is_int, is_object, is_string, preg_match, str_starts_with, strlen, substr;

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

	/** @var array<string, list<string|File>> The items of streams and async iterables, which have the same name. */
	private array $streams = array();

	/** @var \WeakMap<Obj, \ArrayObject> What is not decoded yet of each array and object. Something can refer to a value that comes later. */
	private \WeakMap $json;

	/** @var array<int, mixed> The parts that are decoded, or that are being decoded. */
	private array $values = array();

	/** @var array<string, true> The collections that exist already. */
	private array $used = array();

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
		$this->json  = new \WeakMap();
		foreach ( $body->entries as [ $name, $value ] ) {
			if ( str_starts_with( $name, $prefix ) ) {
				$name = substr( $name, strlen( $prefix ) );
				if ( str_starts_with( $name, 'S' ) ) {
					$this->streams[ substr( $name, 1 ) ][] = $value;
				} else {
					$this->parts[ $name ] ??= $value;
				}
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
			$value    = $is_plain ? $this->member( $value, $name ) : self::invalid( 'A reference is not valid.' );
		}
		if ( ( $value instanceof Arr || $value instanceof Obj && Obj::class === $value::class ) && ! isset( $this->sizes[ $value ] ) ) {
			self::invalid( 'Values that contain themselves are not supported.' );
		}
		return $value;
	}

	/** Returns a value of an array or an object, and decodes it if that did not happen yet. */
	private function member( Obj $object, string $name ): mixed {
		$members = $object instanceof Arr ? $object->list : $object->props;
		if ( array_key_exists( $name, $members ) ) {
			return $members[ $name ];
		}
		$rest = $this->json[ $object ] ?? null;
		if ( ! $rest?->offsetExists( $name ) ) {
			self::invalid( 'A reference is not valid.' );
		}
		$json = $rest[ $name ];
		unset( $rest[ $name ] ); // It cannot be a part of itself.
		$value = $this->revive( $json, $name, $object );
		if ( $object instanceof Arr ) {
			$object->list[ $name ] = $value;
		} else {
			$object->props[ $name ] = $value;
		}
		return $value;
	}

	/** Returns the items of a collection. */
	private function outlined_list( string $reference ): array {
		$value = $this->outlined( $reference );
		if ( ! $value instanceof Arr ) {
			self::invalid( 'A collection is not valid.' );
		}
		$this->use_once( 'list ' . spl_object_id( $value ) );
		return $value->list;
	}

	/** React sends each collection once. Using it more often would copy it, so a small request could fill the memory. */
	private function use_once( string $source ): void {
		if ( isset( $this->used[ $source ] ) ) {
			self::invalid( 'A collection is used twice.' );
		}
		$this->used[ $source ] = true;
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
		$this->use_once( "form $id" );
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

	/** Reads a stream or an async iterable. The browser waits for its end before it sends anything. */
	private function iterable( string $tag, int $id ): Obj {
		$items  = $this->streams[ $id ] ?? self::invalid( 'A stream is missing.' );
		$values = array();
		$size   = 0;
		$last   = null;
		unset( $this->streams[ $id ] );
		foreach ( $items as $item ) {
			if ( ! is_string( $item ) ) {
				self::invalid( 'A stream is not valid.' );
			}
			$is_end = str_starts_with( $item, 'C' );
			$json   = $is_end ? substr( $item, 1 ) : $item;
			$list   = new Arr();
			$value  = '' === $json ? null : $this->revive( json_decode( $json, false, self::MAX_DEPTH, JSON_THROW_ON_ERROR ), '0', $list );
			$size  += $this->size( $value );
			if ( $is_end ) {
				$last = $value;
				break;
			}
			$values[] = $value;
		}
		if ( 'r' === $tag ) {
			$parts = array_map( static fn ( mixed $value ): string => BlobProto::bytesOf( $value ) ?? self::invalid( 'A stream has something else than bytes.' ), $values );
			return $this->sized( Streams::ofBytes( implode( '', $parts ) ), $size );
		}
		$iterate = static function () use ( $values, $last ): Obj {
			$index = 0;
			$next  = static function () use ( $values, $last, &$index ): Promise {
				$count = count( $values );
				$value = $index === $count ? $last : ( $values[ $index ] ?? null );
				return Promise::of( Gen::result( $value, $index++ >= $count ) );
			};
			return new Obj( array( 'next' => new Func( $next ) ), AsyncGen::iteratorPrototype() );
		};
		$result  = match ( $tag ) {
			'R' => Streams::ofValues( $iterate() ),
			'X' => new Obj( array( Sym::wellKnown( 'asyncIterator' )->key => new Func( $iterate ) ) ),
			'x' => $iterate(),
		};
		return $this->sized( $result, $size );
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
			$items = array();
			$this->place( $array, $key, $parent );
			$this->json[ $array ] = new \ArrayObject( $value );
			foreach ( array_keys( $value ) as $index ) {
				$item    = $this->member( $array, (string) $index );
				$size   += $this->size( $item );
				$items[] = $item;
			}
			$array->list = $items; // In the right order.
			return $this->sized( $array, $size );
		}
		if ( $value instanceof \stdClass ) {
			$object = new Obj();
			$props  = array();
			$this->place( $object, $key, $parent );
			$this->json[ $object ] = new \ArrayObject( (array) $value );
			foreach ( array_keys( (array) $value ) as $name ) {
				$item = $this->member( $object, (string) $name );
				if ( null !== $item ) {
					$size          += $this->size( $item );
					$props[ $name ] = $item;
				}
			}
			$object->props = $props;
			return $this->sized( $object, $size );
		}
		return null === $value ? Nil::Null : ( is_int( $value ) || is_float( $value ) ? Rt::norm( $value ) : $value );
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
			case 'R':
			case 'r':
			case 'X':
			case 'x':
				return $this->iterable( $value[1], self::id( $rest ) );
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
			self::invalid( 'A value has an unknown type.' );
		}
		$value = $this->outlined( substr( $value, 1 ) );
		return 'then' === $key && $value instanceof Func ? Nil::Null : $value;
	}
}
