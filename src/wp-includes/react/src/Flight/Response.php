<?php

declare( strict_types = 1 );

namespace WordPress\React\Flight;

use WordPress\React\{Element, Hints, Lazy, Modules};
use WordPress\React\JS\{Arr, BigInt, BlobProto, DateObj, Err, File, FormData, Func, MapObj, Nil, Obj, Promise, Rt, SetObj, Sym};
use WordPress\React\JS\Web\Streams;

use function array_slice, count, explode, implode, is_array, is_float, is_int, is_string, str_starts_with, strlen, strpos, substr;

/**
 * Turns the rows of server components into elements, to render the HTML of the first page.
 *
 * It does what the client of React does in the browser, so that both get the same elements.
 */
final class Response {
	/** Gets the hints from the rows. */
	public ?Hints $hints = null;

	/** @var array<int, Chunk> */
	private array $chunks = array();

	/** @var \WeakMap<Lazy, Chunk> */
	private \WeakMap $lazies;

	/** What the row or element that is being read waits for. */
	private ?Handler $handler = null;

	private string $buffer = '';
	private ?Err $closed   = null;

	/** @param ?\ArrayObject<int, Obj> $local The references, if the rows are from a `Request` with the same object. */
	public function __construct( private readonly ?\ArrayObject $local = null ) {
		$this->lazies = new \WeakMap();
	}

	/** Returns the promise for what the root of the server components rendered. */
	public function root(): Promise {
		return $this->chunk( 0 )->promise;
	}

	/** Adds text from `Request`, which can end anywhere. */
	public function write( string $text ): void {
		$text   = '' === $this->buffer ? $text : $this->buffer . $text;
		$start  = 0;
		$length = strlen( $text );
		while ( $start < $length ) {
			$colon = strpos( $text, ':', $start );
			if ( false === $colon || $colon + 1 >= $length ) {
				break;
			}
			$id  = (int) hexdec( substr( $text, $start, $colon - $start ) );
			$tag = $text[ $colon + 1 ];
			if ( 'T' === $tag || 'b' === $tag || Bytes::is_tag( $tag ) ) {
				$comma = strpos( $text, ',', $colon );
				$size  = false === $comma ? INF : hexdec( substr( $text, $colon + 2, $comma - $colon - 2 ) );
				if ( $comma + 1 + $size > $length ) {
					break;
				}
				$start = $comma + 1 + $size;
				$this->row( $id, $tag, substr( $text, $comma + 1, $size ) );
				continue;
			}
			$end = strpos( $text, "\n", $colon );
			if ( false === $end ) {
				break;
			}
			$start  = $end + 1;
			$is_tag = ctype_upper( $tag ) || 'x' === $tag || 'r' === $tag;
			$from   = $colon + ( $is_tag ? 2 : 1 );
			$this->row( $id, $is_tag ? $tag : '', substr( $text, $from, $end - $from ) );
		}
		$this->buffer = substr( $text, $start );
	}

	/** Ends the response. Everything that is missing fails. */
	public function close(): void {
		$this->closed = Err::create( 'Error', 'Connection closed.' );
		foreach ( $this->chunks as $chunk ) {
			if ( Chunk::PENDING === $chunk->status ) {
				$this->reject( $chunk, $this->closed );
			} elseif ( $chunk->items ) {
				$this->end_items( $chunk, $this->closed );
			}
		}
	}

	private function row( int $id, string $tag, string $row ): void {
		if ( 'H' === $tag ) {
			$this->hint( $row[0], json_decode( substr( $row, 1 ), true, 512, JSON_THROW_ON_ERROR ) );
			return;
		}
		$chunk = $this->chunk( $id );
		switch ( $tag ) {
			case '':
				$chunk->items ? $this->read( $this->next_item( $chunk ), '{"done":false,"value":' . $row . '}' ) : $this->read( $chunk, $row );
				return;

			case 'I':
				try {
					[ $module, $files, $export ] = $this->revive( json_decode( $row, false, 512, JSON_THROW_ON_ERROR ), null, '' )->list;
					for ( $index = 1; $index < count( $files->list ); $index += 2 ) {
						$this->hints?->preload_module( $files->list[ $index ], array() );
					}
					$this->fulfill( $chunk, Modules::client( $module, $export ) );
				} catch ( \Throwable $error ) {
					$this->reject( $chunk, Rt::caught( $error ) );
				}
				return;

			case 'E':
				$error = self::error();
				$error->set( 'digest', json_decode( $row )->digest );
				$chunk->items ? $this->end_items( $chunk, $error ) : $this->reject( $chunk, $error );
				return;

			case 'R':
			case 'r':
			case 'X':
			case 'x':
				$chunk->items = array(
					'chunks'   => array(),
					'received' => 0,
					'closed'   => false,
				);
				$iterate      = new Func( fn (): Obj => $this->iterator( $chunk ) );
				$this->fulfill(
					$chunk,
					match ( $tag ) {
						'x' => $this->iterator( $chunk ),
						'X' => new Obj( array( Sym::wellKnown( 'asyncIterator' )->key => $iterate ) ),
						'R' => Streams::ofValues( $this->iterator( $chunk ) ),
						'r' => self::byte_stream( $this->iterator( $chunk ) ),
					}
				);
				return;

			case 'C':
				if ( $chunk->items ) {
					$this->end_items( $chunk, null, $row );
				}
				return;
		}
		// A long text, or bytes.
		if ( 'T' === $tag || 'b' === $tag || Bytes::is_tag( $tag ) ) {
			$value = 'T' === $tag ? $row : Bytes::decode( 'b' === $tag ? 'o' : $tag, $row );
			if ( $chunk->items ) {
				$this->fulfill( $this->next_item( $chunk ), self::result( $value, false ) );
			} else {
				$this->fulfill( $chunk, $value );
			}
		}
	}

	private function hint( string $code, mixed $values ): void {
		if ( ! $this->hints ) {
			return;
		}
		$values  = (array) $values;
		$options = is_array( end( $values ) ) ? array_pop( $values ) : array();
		match ( $code ) {
			'D' => $this->hints->connect( 'dns-prefetch', $values[0] ),
			'C' => $this->hints->connect( 'preconnect', $values[0], $values[1] ?? null ),
			'L' => $this->hints->preload( $values[0], $values[1], $options ),
			'm' => $this->hints->preload_module( $values[0], $options ),
			'S' => $this->hints->preinit_style( $values[0], is_string( $values[1] ?? null ) ? $values[1] : null, $options ),
			'X' => $this->hints->preinit_script( $values[0], $options ),
			'M' => $this->hints->preinit_script( $values[0], $options, true ),
		};
	}

	private static function error(): Err {
		return Err::create( 'Error', 'An error occurred in the Server Components render. The specific message is omitted in production builds to avoid leaking sensitive details. A digest property is included on this error instance which may provide additional details about the nature of the error.' );
	}

	// Chunks.

	private function chunk( int $id ): Chunk {
		if ( ! isset( $this->chunks[ $id ] ) ) {
			$this->chunks[ $id ] = new Chunk();
			if ( $this->closed ) {
				$this->reject( $this->chunks[ $id ], $this->closed );
			}
		}
		return $this->chunks[ $id ];
	}

	private function lazy( Chunk $chunk ): Lazy {
		$lazy                  = new Lazy( static fn (): Promise => $chunk->promise, false );
		$this->lazies[ $lazy ] = $chunk;
		return $lazy;
	}

	private function fulfill( Chunk $chunk, mixed $value ): void {
		if ( $chunk->status >= Chunk::FULFILLED ) {
			return;
		}
		$references        = $chunk->references;
		$chunk->status     = Chunk::FULFILLED;
		$chunk->value      = $value;
		$chunk->references = array();
		$chunk->promise->fulfill( $value );
		foreach ( $references as $reference ) {
			$this->resolve( $reference, $value );
		}
	}

	private function reject( Chunk $chunk, mixed $reason ): void {
		if ( $chunk->status >= Chunk::FULFILLED ) {
			return;
		}
		$references        = $chunk->references;
		$chunk->status     = Chunk::REJECTED;
		$chunk->value      = $reason;
		$chunk->references = array();
		$chunk->promise->reject( $reason );
		foreach ( $references as $reference ) {
			$this->fail( $reference->handler, $reason );
		}
	}

	private function fail( Handler $handler, mixed $reason ): void {
		if ( ! $handler->failed ) {
			$handler->failed = true;
			$handler->reason = $reason;
			if ( $handler->chunk ) {
				$this->reject( $handler->chunk, $reason );
			}
		}
	}

	/** Reads the JSON of a row. */
	private function read( Chunk $chunk, string $json ): void {
		if ( Chunk::PENDING !== $chunk->status ) {
			return;
		}
		$outer         = $this->handler;
		$this->handler = null;
		$chunk->status = Chunk::BLOCKED;
		try {
			$value   = $this->revive( json_decode( $json, false, 100000, JSON_THROW_ON_ERROR ), null, '' );
			$handler = $this->handler;
		} catch ( \Throwable $error ) {
			$this->reject( $chunk, Rt::caught( $error ) );
			return;
		} finally {
			$this->handler = $outer;
		}
		if ( ! $handler ) {
			$this->fulfill( $chunk, $value );
			return;
		}
		if ( $handler->failed ) {
			$this->reject( $chunk, $handler->reason );
			return;
		}
		$handler->value = $value;
		$handler->chunk = $chunk;

		// Rows can refer to each other, so some of what waits for this row is what it waits for.
		$cyclic            = array();
		$references        = $chunk->references;
		$chunk->references = array();
		foreach ( $references as $reference ) {
			if ( self::cycle( $chunk, $reference->handler ) ) {
				$cyclic[] = $reference;
			} else {
				$chunk->references[] = $reference;
			}
		}
		foreach ( $cyclic as $reference ) {
			$this->resolve( $reference, $value );
		}
	}

	/** Returns the handler of a row if another one waits for it, directly or not. */
	private static function cycle( Chunk $chunk, Handler $handler ): ?Handler {
		if ( ! $handler->chunk || $handler->chunk === $chunk ) {
			return $handler->chunk ? $handler : null;
		}
		foreach ( $handler->chunk->references as $reference ) {
			$found = self::cycle( $chunk, $reference->handler );
			if ( $found ) {
				return $found;
			}
		}
		return null;
	}

	// References.

	/**
	 * Follows the names of properties until the end, or until a row that is missing.
	 *
	 * @param list<string> $path The names. Those that it could follow are removed.
	 */
	private function follow( mixed &$value, array &$path, ?Handler $handler ): ?Chunk {
		while ( true ) {
			while ( $value instanceof Lazy && isset( $this->lazies[ $value ] ) ) {
				$chunk = $this->lazies[ $value ];
				$cycle = Chunk::BLOCKED === $chunk->status && $handler ? self::cycle( $chunk, $handler ) : null;
				if ( $cycle ) {
					$value = $cycle->value;
				} elseif ( Chunk::FULFILLED === $chunk->status ) {
					$value = $chunk->value;
				} else {
					return $path ? $chunk : null;
				}
			}
			if ( ! $path ) {
				return null;
			}
			$name = $path[0];
			if ( ! $value instanceof Obj || ! $value->hasOwn( $name ) ) {
				Rt::fail( 'Error', 'Invalid reference.' );
			}
			$value = $value->get( $name );
			array_shift( $path );
		}
	}

	/** Puts a value from another row in its place. */
	private function resolve( Reference $reference, mixed $value ): void {
		$handler = $reference->handler;
		try {
			$missing = $this->follow( $value, $reference->path, $handler );
			if ( $missing ) {
				if ( Chunk::REJECTED === $missing->status ) {
					$this->fail( $handler, $missing->value );
				} else {
					$missing->references[] = $reference;
				}
				return;
			}
			$value = ( $reference->map )( $value );
		} catch ( \Throwable $error ) {
			$this->fail( $handler, Rt::caught( $error ) );
			return;
		}
		if ( ! $reference->parent ) {
			$handler->value = $value;
		} elseif ( $reference->parent instanceof Tuple && $handler->value instanceof Element && $value instanceof Obj ) {
			$handler->value->fill( $value );
		} else {
			$reference->parent->set( $reference->key, $value );
			if ( $handler->value instanceof Element && $handler->value->object() === $reference->parent ) {
				$handler->value->fill( $reference->parent );
			}
		}
		if ( 0 === --$handler->missing && ! $handler->failed && $handler->chunk ) {
			$this->fulfill( $handler->chunk, $handler->value );
		}
	}

	private function outlined( string $reference, ?Obj $parent, string $key, ?\Closure $map = null ): mixed {
		$path  = explode( ':', $reference );
		$chunk = $this->chunk( (int) hexdec( array_shift( $path ) ) );
		$map ??= static fn ( mixed $value ): mixed => 'then' === $key && $value instanceof Func ? Nil::Null : $value;
		if ( Chunk::FULFILLED === $chunk->status ) {
			$value = $chunk->value;
			$chunk = $this->follow( $value, $path, null );
			if ( ! $chunk ) {
				return $map( $value );
			}
		}
		$this->handler ??= new Handler();
		if ( Chunk::REJECTED === $chunk->status ) {
			$this->fail( $this->handler, $chunk->value );
		} else {
			++$this->handler->missing;
			$chunk->references[] = new Reference( $this->handler, $parent, $key, $map, $path );
		}
		return Nil::Null;
	}

	// Values.

	/** Converts decoded JSON. */
	private function revive( mixed $value, ?Obj $parent, string $key ): mixed {
		if ( is_string( $value ) ) {
			return str_starts_with( $value, '$' ) ? $this->special( $value, $parent, $key ) : $value;
		}
		if ( is_array( $value ) ) {
			if ( '$' === ( $value[0] ?? null ) ) {
				return $this->element( $value );
			}
			$array = new Arr();
			foreach ( $value as $index => $item ) {
				$array->list[ $index ] = $this->revive( $item, $array, (string) $index );
			}
			return $array;
		}
		if ( $value instanceof \stdClass ) {
			$object = new Obj();
			foreach ( (array) $value as $name => $item ) {
				$item = $this->revive( $item, $object, (string) $name );
				if ( null !== $item ) {
					$object->props[ $name ] = $item;
				}
			}
			return $object;
		}
		return null === $value ? Nil::Null : ( is_int( $value ) || is_float( $value ) ? Rt::norm( $value ) : $value );
	}

	/** Creates an element. If a value in it is missing, only the element has to wait. */
	private function element( array $value ): Element|Lazy {
		$outer         = $this->handler;
		$this->handler = null;
		$tuple         = new Tuple();
		$type          = $this->revive( $value[1], $tuple, '1' );
		$key           = $this->revive( $value[2], $tuple, '2' );
		$props         = $this->revive( $value[3], $tuple, '3' );
		$handler       = $this->handler;
		$this->handler = $outer;
		$element       = new Element( $type, array(), is_string( $key ) ? $key : null );
		if ( $props instanceof Obj ) {
			$element->fill( $props );
		}
		if ( ! $handler ) {
			return $element;
		}
		$chunk         = new Chunk();
		$chunk->status = Chunk::BLOCKED;
		if ( $handler->failed ) {
			$this->reject( $chunk, $handler->reason );
		} else {
			$handler->value = $element;
			$handler->chunk = $chunk;
		}
		return $this->lazy( $chunk );
	}

	/** Converts a string that starts with `$`. */
	private function special( string $value, ?Obj $parent, string $key ): mixed {
		$rest = substr( $value, 2 );
		return match ( $value[1] ?? '' ) {
			''  => Sym::for( 'react.transitional.element' ),
			'$' => substr( $value, 1 ),
			'L' => $this->lazy( $this->chunk( (int) hexdec( $rest ) ) ),
			'@' => $this->chunk( (int) hexdec( $rest ) )->promise,
			'S' => Sym::for( $rest ),
			'l' => $this->local[ (int) hexdec( $rest ) ],
			'h' => $this->outlined( $rest, $parent, $key, self::server_reference( ... ) ),
			'Q' => $this->outlined( $rest, $parent, $key, self::map( ... ) ),
			'W' => $this->outlined( $rest, $parent, $key, static fn ( Arr $values ): SetObj => SetObj::of( $values->list ) ),
			'B' => $this->outlined( $rest, $parent, $key, self::blob( ... ) ),
			'K' => $this->outlined( $rest, $parent, $key, static fn ( Arr $entries ): FormData => new FormData( array_map( static fn ( Arr $entry ): array => $entry->list, $entries->list ) ) ),
			'i' => $this->outlined( $rest, $parent, $key, static fn ( Arr $values ): mixed => Rt::iterator( $values ) ),
			'Z' => self::error(),
			'I' => INF,
			'-' => '$-0' === $value ? -0.0 : -INF,
			'N' => NAN,
			'u' => null,
			'D' => new DateObj( DateObj::parse( $rest ) ),
			'n' => new BigInt( $rest ),
			default => $this->outlined( substr( $value, 1 ), $parent, $key ),
		};
	}

	private static function map( Arr $entries ): MapObj {
		$map = new MapObj();
		foreach ( $entries->list as $entry ) {
			$map->put( ...$entry->list );
		}
		return $map;
	}

	/** Creates a blob from its type and the parts of its content. */
	private static function blob( Arr $parts ): File {
		$content = array_map( BlobProto::bytesOf( ... ), array_slice( $parts->list, 1 ) );
		return new File( null, $parts->list[0], null, implode( '', $content ) );
	}

	private static function byte_stream( Obj $iterator ): Obj {
		$next = static fn (): Promise => Promise::of( Rt::invoke( $iterator, 'next' ) )->then(
			static fn ( Obj $result ): ?string => $result->get( 'done' ) ? null : $result->get( 'value' )->bytes()
		);
		return Streams::from( $next, static fn () => null );
	}

	private static function server_reference( Obj $data ): ServerReference {
		$bound = $data->get( 'bound' );
		return ServerReference::remote( $data->get( 'id' ), $bound instanceof Promise ? $bound : null );
	}

	// Async iterables.

	/** Creates what the iterators of JavaScript return. */
	public static function result( mixed $value, bool $done ): Obj {
		return new Obj(
			array(
				'done'  => $done,
				'value' => $value,
			)
		);
	}

	private function next_item( Chunk $chunk ): Chunk {
		return $chunk->items['chunks'][ $chunk->items['received']++ ] ??= new Chunk();
	}

	private function end_items( Chunk $chunk, ?Err $error, string $last = '' ): void {
		if ( $chunk->items['closed'] ) {
			return;
		}
		$chunk->items['closed'] = true;
		do {
			$item = $this->next_item( $chunk );
			if ( $error ) {
				$this->reject( $item, $error );
			} else {
				$this->read( $item, '{"done":true,"value":' . ( '' === $last ? '"$undefined"' : $last ) . '}' );
				$last = '';
			}
		} while ( $chunk->items['received'] < count( $chunk->items['chunks'] ) );
	}

	private function iterator( Chunk $chunk ): Obj {
		$index    = 0;
		$iterator = new Obj();
		$iterator->set(
			'next',
			new Func(
				static function () use ( $chunk, &$index ): Promise {
					if ( $chunk->items['closed'] && $index >= count( $chunk->items['chunks'] ) ) {
						return Promise::of( self::result( null, true ) );
					}
					$chunk->items['chunks'][ $index ] ??= new Chunk();
					return $chunk->items['chunks'][ $index++ ]->promise;
				}
			)
		);
		$iterator->set( Sym::wellKnown( 'asyncIterator' )->key, new Func( static fn (): Obj => $iterator ) );
		return $iterator;
	}
}
