<?php

declare( strict_types = 1 );

namespace WordPress\React\Flight;

use WordPress\React\Api\{Interactivity, React};
use WordPress\React\{Context, Element, ForwardRef, Lazy, Memo, Modules, Suspend};
use WordPress\React\JS\{Arr, BigInt, BlobProto, DateObj, Err, File, FormData, Func, Interop, Json, Loop, MapObj, Nil, Obj, Promise, Realm, Rt, SetObj, Sym, TypedArray};
use WordPress\React\JS\Web\Streams;
use WordPress\React\Server\{RenderError, Request as ClientRequest};

use function array_slice, count, implode, is_array, is_bool, is_float, is_int, is_nan, is_object, is_string, preg_match, str_contains, str_starts_with, strlen;

/**
 * Renders server components to rows of text, which a browser or `Response` turns into elements.
 *
 * This is React's "Flight" protocol, so that the client from React can read it. Each row has an id
 * and JSON, where strings that start with `$` refer to other rows and to values that JSON lacks.
 * A row is sent as soon as it is ready. What has to wait becomes a row that follows later.
 */
final class Request {
	// The tags around an element that decide if its images should load early.
	public const NOSCRIPT = 1;
	public const PICTURE  = 2;

	private const OPENING = 0;
	private const OPEN    = 1;
	private const ABORTED = 2;
	private const CLOSED  = 3;

	/** How much a row can have before the elements after that get rows of their own. */
	private const ROW_SIZE = 3200;

	/** The length from which text is sent as it is, and not as JSON. */
	private const LONG_TEXT = 1024;

	/** The values of `cache()`. */
	public readonly \WeakMap $cache;
	public readonly HintRows $hints;

	private readonly Hooks $hooks;
	private readonly ?\Closure $on_error;

	/** Whether images on the page load early. WordPress decides that itself for its content. */
	private readonly bool $preload_images;

	/** @var ?\ArrayObject<int, Obj> What a `Response` in PHP gets as it is. */
	private readonly ?\ArrayObject $local;

	private int $status           = self::OPENING;
	private bool $is_working      = false;
	private bool $flush_scheduled = false;
	private int $next_id          = 0;
	private int $size             = 0;
	private string $abort_id      = '';
	private ?\Closure $write      = null;
	private ?\Closure $tags;

	/** @var array<string, true> The modules of the client components. */
	private array $clients = array();

	/** The object that the current row is about, until the row has its content. */
	private ?Obj $root = null;

	/** @var array<int, Task> Everything that is not finished. */
	private array $tasks = array();

	/** @var list<Task> */
	private array $ready = array();

	/** @var array<int, \Closure(\Throwable): void> Ends the iterables that are being sent. */
	private array $iterables = array();

	// The rows that are not sent yet, in the order in which they go.
	private string $imports    = '';
	private string $hint_rows  = '';
	private string $rows       = '';
	private string $error_rows = '';

	/** @var \WeakMap<Obj, string> Where each object is, for other references to it. */
	private \WeakMap $written;

	/** @var array<string, string> The names of properties as JSON. */
	private static array $names = array();

	/** @var array<int|string, true>|null The properties that make an object more than data. */
	private static ?array $special = null;

	/** @var array<string, int> The rows of modules, symbols and server functions. */
	private array $shared = array();

	/** @var array<string, string> */
	private array $import_strings    = array();
	private int $import_strings_size = 0;

	/**
	 * @param array{identifierPrefix?: string, cache?: \WeakMap, local?: \ArrayObject, onError?: \Closure(\Throwable): (?string), tags?: \Closure(string): string} $options
	 *        `onError` returns what the browser can know about an error. `tags` returns the HTML of scripts and styles that a client
	 *        module needs, for a page that could be without them. With `local`, the rows are for a `Response` that has the same
	 *        object. References are in it, and stay what they are.
	 */
	public function __construct( mixed $node, array $options = array() ) {
		$this->cache    = $options['cache'] ?? new \WeakMap();
		$this->written  = new \WeakMap();
		$this->hooks    = new Hooks( $options['identifierPrefix'] ?? '' );
		$this->on_error = $options['onError'] ?? null;
		$this->preload_images = $options['preloadImages'] ?? true;
		$this->local    = $options['local'] ?? null;
		$this->tags     = $options['tags'] ?? null;
		$this->hints    = new HintRows(
			function ( string $row ): void {
				$this->hint_rows .= $row;
				$this->enqueue_flush();
			}
		);
		$this->ready[]  = $this->task( $node );
	}

	// The public interface.

	public function start(): void {
		Loop::enqueue( $this->work( ... ) );
		// This can run long after everything is done, and must not keep it in memory until then.
		$request = \WeakReference::create( $this );
		Loop::immediate(
			static function () use ( $request ): void {
				$request = $request->get();
				if ( self::OPENING === $request?->status ) {
					$request->status = self::OPEN;
				}
			}
		);
	}

	/** Whether everything is written. */
	public function is_closed(): bool {
		return self::CLOSED === $this->status;
	}

	/** Whether everything is rendered. */
	public function is_complete(): bool {
		return ! $this->tasks;
	}

	/** @return list<string> The modules of the client components. Without them, the browser has nothing to do. */
	public function clients(): array {
		return array_keys( $this->clients );
	}

	/** Starts to write, and continues whenever there is more. */
	public function flow( \Closure $write ): void {
		if ( ! $this->is_closed() && ! $this->write ) {
			$this->write = $write;
			$this->flush();
		}
	}

	/** Replaces everything that is not ready with an error. */
	public function abort( \Throwable $reason ): void {
		if ( $this->status >= self::ABORTED ) {
			return;
		}
		$this->status = self::ABORTED;
		foreach ( $this->iterables as $stop ) {
			$stop( $reason );
		}
		if ( $this->tasks ) {
			$this->abort_id = $this->error_row( $this->next_id++, $reason );
			foreach ( $this->tasks as $task ) {
				if ( Task::PENDING === $task->status ) {
					$task->status = Task::ABORTED;
				}
			}
		}
		Loop::immediate(
			function (): void {
				foreach ( $this->tasks as $task ) {
					$this->finish_aborted( $task );
				}
				$this->flush();
			}
		);
	}

	// Tasks.

	private function task( mixed $model, ?string $key_path = null, bool $implicit_slot = false, int $format = 0 ): Task {
		$task = new Task( $this->next_id++, $model, $key_path, $implicit_slot, $format, $this->hooks->attributes );
		if ( $model instanceof Obj && null === $key_path && ! $implicit_slot ) {
			$this->written[ $model ] = '$' . dechex( $task->id );
		}
		return $this->tasks[ $task->id ] = $task;
	}

	/** Creates a task for what another one is about to render. */
	private function split( Task $task ): Task {
		return $this->task( $task->model, $task->key_path, $task->implicit_slot, $task->format );
	}

	private function ping( Task $task ): void {
		$this->ready[] = $task;
		if ( 1 === count( $this->ready ) ) {
			$this->flush_scheduled = null !== $this->write;
			if ( self::OPENING === $this->status ) {
				Loop::enqueue( $this->work( ... ) );
			} else {
				Loop::immediate( $this->work( ... ) );
			}
		}
	}

	private function wait( Task $task, Promise $promise ): void {
		$ping = fn () => $this->ping( $task );
		$promise->subscribe( $ping, $ping );
	}

	private function work(): void {
		if ( $this->is_closed() ) {
			return;
		}
		if ( $this->is_working ) {
			// A component runs the event loop. The rest continues after it.
			Loop::immediate( $this->work( ... ) );
			return;
		}
		// `Server\Request` starts after this. It does not have to wait for rows that are already there.
		do {
			$this->run();
			$this->flush();
		} while ( $this->ready && ! $this->is_closed() );
	}

	private function run(): void {
		$dispatcher             = React::$dispatcher;
		$context                = Promise::$context;
		$client                 = ClientRequest::$current;
		$this->is_working       = true;
		React::$dispatcher      = $this->hooks;
		Promise::$context       = $this;
		ClientRequest::$current = null;
		try {
			$ready       = $this->ready;
			$this->ready = array();
			foreach ( $ready as $task ) {
				$this->retry( $task );
			}
		} finally {
			$this->is_working       = false;
			React::$dispatcher      = $dispatcher;
			Promise::$context       = $context;
			ClientRequest::$current = $client;
		}
	}

	private function retry( Task $task ): void {
		if ( Task::PENDING !== $task->status ) {
			return;
		}
		$task->status = Task::RENDERING;
		$size         = $this->size;
		$id           = dechex( $task->id );
		$attributes   = $this->hooks->attributes;

		$this->hooks->attributes = $task->attributes;
		try {
			$this->root = $task->model instanceof Obj ? $task->model : null;
			$result     = $this->render( $task, null, '', $task->model );
			$this->root = null;

			$task->key_path      = null;
			$task->implicit_slot = false;
			if ( $result instanceof Obj ) {
				$this->written[ $result ] = "\$$id";
				$result                   = $this->members( $task, $result );
			}
			$this->rows  .= "$id:$result\n";
			$task->status = Task::COMPLETED;
			unset( $this->tasks[ $task->id ] );
		} catch ( \Throwable $error ) {
			$promise = ClientRequest::thenable( $error );
			if ( self::ABORTED === $this->status ) {
				$task->status = Task::ABORTED;
				$this->finish_aborted( $task );
			} elseif ( $promise ) {
				$task->status     = Task::PENDING;
				$task->attributes = $this->hooks->attributes;
				$task->thenables  = $error instanceof Suspend ? $this->hooks->take_thenables() : null;
				$this->wait( $task, $promise );
			} else {
				$this->fail( $task, $error );
			}
		} finally {
			$this->size              = $size;
			$this->hooks->attributes = $attributes;
		}
	}

	private function fail( Task $task, \Throwable $error ): void {
		$task->status = Task::ERRORED;
		$this->error_row( $task->id, $error );
		unset( $this->tasks[ $task->id ] );
	}

	private function finish_aborted( Task $task ): void {
		if ( Task::ABORTED === $task->status ) {
			$this->error_rows .= dechex( $task->id ) . ":\"\$$this->abort_id\"\n";
		}
		unset( $this->tasks[ $task->id ] );
	}

	/** Passes an error to `onError`, and returns the digest for the browser. */
	private function log( \Throwable $error ): string {
		if ( ! $this->on_error ) {
			error_log( (string) $error );
			return '';
		}
		return ( $this->on_error )( $error ) ?? '';
	}

	private function error_row( int $id, \Throwable $error ): string {
		$id     = dechex( $id );
		$digest = Json::quote( $this->log( $error ) );
		$local  = '';
		if ( $this->local ) {
			// Only the browser must not know the message.
			$value         = Rt::caught( $error );
			$this->local[] = Err::create( 'Error', Rt::display( $value instanceof Obj ? $value->get( 'message' ) : $value ) );
			$local         = ',"local":' . ( count( $this->local ) - 1 );
		}
		$this->error_rows .= "$id:E{\"digest\":$digest$local}\n";
		return $id;
	}

	// Writing.

	private function enqueue_flush(): void {
		if ( ! $this->flush_scheduled && ! $this->ready && $this->write ) {
			$this->flush_scheduled = true;
			Loop::immediate(
				function (): void {
					$this->flush_scheduled = false;
					$this->flush();
				}
			);
		}
	}

	private function flush(): void {
		$this->flush_scheduled = false;
		if ( ! $this->write ) {
			return;
		}
		$rows             = $this->imports . $this->hint_rows . $this->rows . $this->error_rows;
		$this->imports    = '';
		$this->hint_rows  = '';
		$this->rows       = '';
		$this->error_rows = '';
		try {
			if ( '' !== $rows ) {
				( $this->write )( $rows );
			}
		} catch ( \Throwable $error ) {
			$this->log( $error );
			$this->tasks = array();
		}
		if ( ! $this->tasks ) {
			$this->status = self::CLOSED;
			$this->write  = null;
		}
	}

	// Components and elements.

	private function component( Task $task, ?string $key, Func|\Closure $component, Element $element ): string|Obj {
		$this->hooks->start( $task->thenables );
		$task->thenables = null;
		if ( $component instanceof Func ) {
			$result = ( $component->call )( null, $element->object() );
		} else {
			$result = $this->call( $component, $element->props );
		}
		if ( self::ABORTED === $this->status ) {
			throw new RenderError( 'The render was aborted.' );
		}

		if ( $result instanceof Obj && ! $result instanceof ClientReference && ! $result instanceof Element ) {
			if ( $result->get( 'then' ) instanceof Func ) {
				$promise = Promise::adopt( $result );
				$result  = Promise::FULFILLED === $promise->state ? $promise->value : new Lazy( static fn (): Promise => $promise, false );
			}
			if ( $result instanceof Obj && $result->get( Sym::wellKnown( 'iterator' )->key ) instanceof Func ) {
				$result = new Arr( Rt::list( $result ) );
			}
		}

		return $this->within( $task, $key, $result );
	}

	/** Renders what a component returned. */
	private function within( Task $task, ?string $key, mixed $result ): string|Obj {
		$key_path      = $task->key_path;
		$implicit_slot = $task->implicit_slot;
		if ( null !== $key ) {
			$task->key_path = null === $key_path ? $key : "$key_path,$key";
		} elseif ( null === $key_path ) {
			$task->implicit_slot = true;
		}
		$result              = $this->render( $task, null, '', $result );
		$task->key_path      = $key_path;
		$task->implicit_slot = $implicit_slot;
		return $result;
	}

	/** Calls a component from PHP, which can use `await()`. */
	private function call( \Closure $component, array $props ): mixed {
		$thrown  = null;
		$promise = Promise::async(
			static function () use ( $component, $props, &$thrown ): mixed {
				try {
					return Interop::toJs( $component( array_map( Interop::toPhp( ... ), $props ) ) );
				} catch ( \Throwable $error ) {
					$thrown = $error;
					throw $error;
				}
			}
		);
		return $thrown ? throw $thrown : $promise;
	}

	private function element( Task $task, mixed $type, Element $element ): string|Obj {
		$props = $element->props;
		if ( Nil::Null !== ( $props['ref'] ?? Nil::Null ) ) {
			Rt::fail( 'Error', 'Refs cannot be used in Server Components, nor passed to Client Components.' );
		}
		$key = $element->key;
		if ( $type instanceof LocalReference && ! $this->local ) {
			return $this->within( $task, $key, ( $type->component )() );
		}
		if ( $type instanceof \Closure || $type instanceof Func && ! $type instanceof ClientReference ) {
			return $this->component( $task, $key, $type, $element );
		}
		if ( null === $key && Sym::for( 'react.fragment' ) === $type ) {
			$implicit_slot = $task->implicit_slot;
			if ( null === $task->key_path ) {
				$task->implicit_slot = true;
			}
			$result              = $this->render( $task, null, '', $props['children'] ?? null );
			$task->implicit_slot = $implicit_slot;
			return $result;
		}
		if ( $type instanceof Lazy ) {
			return $this->element( $task, $type->read(), $element );
		}
		if ( $type instanceof ForwardRef ) {
			return $this->component( $task, $key, $type->render, $element );
		}
		if ( $type instanceof Memo ) {
			return $this->element( $task, $type->type, $element );
		}
		if ( is_string( $type ) && ! $this->local ) {
			$this->tag( $task, $type, $props );
		}
		return self::tuple( $task, $type, null === $key ? $task->key_path : ( null === $task->key_path ? $key : "$task->key_path,$key" ), $element->object() );
	}

	private static function tuple( Task $task, mixed $type, ?string $key, Obj $props ): Arr {
		$tuple = new Tuple( array( Sym::for( 'react.transitional.element' ), $type, $key ?? Nil::Null, $props ) );
		return $task->implicit_slot && null !== $key ? new Arr( array( $tuple ) ) : $tuple;
	}

	/** Adds hints for a tag. Children for which other rules apply are rendered on their own. */
	private function tag( Task $task, string $type, array $props ): void {
		$format = $task->format;
		$text   = static fn ( string $name ): ?string => is_string( $props[ $name ] ?? null ) ? $props[ $name ] : null;
		switch ( $type ) {
			case 'noscript':
			case 'picture':
				$inner = $format | ( 'picture' === $type ? self::PICTURE : self::NOSCRIPT );
				if ( $inner !== $format && Nil::Null !== ( $props['children'] ?? Nil::Null ) ) {
					$this->outline( $props['children'], $inner );
				}
				return;

			case 'img':
				if ( ! $this->preload_images ) {
					return;
				}
				$src    = $props['src'] ?? '';
				$srcset = $props['srcSet'] ?? '';
				$is_set = static fn ( mixed $value ): bool => is_string( $value ) && '' !== $value && 0 !== strncasecmp( $value, 'data:', 5 );
				if ( $format || 'lazy' === $text( 'loading' ) || 'low' === $text( 'fetchPriority' )
					|| ! ( $is_set( $src ) || $is_set( $srcset ) ) || ! ( $is_set( $src ) || '' === $src || Nil::Null === $src ) || ! ( $is_set( $srcset ) || '' === $srcset || Nil::Null === $srcset ) ) {
					return;
				}
				$cross_origin = $text( 'crossOrigin' );
				$this->hints->preload(
					is_string( $src ) ? $src : '',
					'image',
					array(
						'imageSrcSet'    => $text( 'srcSet' ),
						'imageSizes'     => $text( 'sizes' ),
						'crossOrigin'    => null === $cross_origin || 'use-credentials' === $cross_origin ? $cross_origin : '',
						'integrity'      => $text( 'integrity' ),
						'type'           => $text( 'type' ),
						'fetchPriority'  => $text( 'fetchPriority' ),
						'referrerPolicy' => $text( 'referrerPolicy' ),
					)
				);
				return;

			case 'link':
				$rel  = $text( 'rel' );
				$href = $text( 'href' );
				if ( $format & self::NOSCRIPT || Nil::Null !== ( $props['itemProp'] ?? Nil::Null ) || null === $rel || null === $href || '' === $href ) {
					return;
				}
				$options = static fn ( string ...$names ): array => array_combine( $names, array_map( $text, $names ) );
				if ( 'preload' === $rel && null !== $text( 'as' ) ) {
					$this->hints->preload( $href, $text( 'as' ), $options( 'crossOrigin', 'integrity', 'nonce', 'type', 'fetchPriority', 'referrerPolicy', 'imageSrcSet', 'imageSizes', 'media' ) );
				} elseif ( 'modulepreload' === $rel ) {
					$this->hints->preload_module( $href, $options( 'as', 'crossOrigin', 'integrity', 'nonce' ) );
				} elseif ( 'stylesheet' === $rel ) {
					$this->hints->preload( $href, 'style', $options( 'crossOrigin', 'integrity', 'nonce', 'type', 'fetchPriority', 'referrerPolicy', 'media' ) );
				}
		}
	}

	// Values.

	/** Writes a value that has no parts. */
	public static function scalar( mixed $value ): string {
		return match ( true ) {
			null === $value => '"$undefined"',
			Nil::Null === $value => 'null',
			is_bool( $value ) => $value ? 'true' : 'false',
			$value instanceof BigInt => "\"\$n$value->digits\"",
			is_float( $value ) && ! is_finite( $value ) => is_nan( $value ) ? '"$NaN"' : ( $value > 0 ? '"$Infinity"' : '"$-Infinity"' ),
			0.0 === $value => 0 > fdiv( 1, $value ) ? '"$-0"' : '0',
			is_int( $value ) || is_float( $value ) => Rt::str( $value ),
			default => Rt::fail( 'Error', 'Type ' . Rt::typeof( $value ) . ' is not supported in Client Component props.' ),
		};
	}

	public static function date( DateObj $date ): string {
		return is_finite( $date->time ) ? '"$D' . Rt::invoke( $date, 'toISOString' ) . '"' : 'null';
	}

	/** Whether an object has only properties, and no class. */
	public static function is_plain( Obj $value ): bool {
		return Obj::class === $value::class && $value->proto && ! $value->proto->proto;
	}

	/** Writes a value into the current row, or into another one that the result refers to. */
	/** Whether it is like an array of PHP. Most objects are, and need none of the checks for what else they could be. */
	private static function is_data( Obj $value ): bool {
		if ( Obj::class !== $value::class || $value->proto !== Realm::$object ) {
			return false;
		}
		self::$special ??= array_fill_keys( array( 'then', 'toJSON', '_readableStreamController', Sym::wellKnown( 'iterator' )->key, Sym::wellKnown( 'asyncIterator' )->key ), true );
		return ! array_intersect_key( $value->props, self::$special );
	}

	private function json( Task $task, Obj $parent, string $name, mixed $value ): string {
		$this->size += strlen( $name );
		if ( is_string( $value ) ) {
			return $this->text( $value );
		}
		if ( $value instanceof DateObj ) {
			$date        = self::date( $value );
			$this->size += strlen( $date );
			return $date;
		}
		$key_path      = $task->key_path;
		$implicit_slot = $task->implicit_slot;
		$attributes    = $this->hooks->attributes;
		try {
			if ( $value instanceof Obj && ! $value instanceof Element && ! $value instanceof ClientReference && ! self::is_data( $value ) ) {
				$to_json = $value->get( 'toJSON' );
				if ( $to_json instanceof Func ) {
					$value = ( $to_json->call )( $value, $name );
				}
			}
			$result = $this->render( $task, $parent, $name, $value );
		} catch ( \Throwable $error ) {
			$prefix = $task->model instanceof Element || $task->model instanceof Lazy ? '$L' : '$';
			if ( self::ABORTED === $this->status ) {
				$task->status = Task::ABORTED;
				return "\"$prefix$this->abort_id\"";
			}
			$promise = ClientRequest::thenable( $error );
			if ( $promise ) {
				$rest            = $this->split( $task );
				$rest->thenables = $error instanceof Suspend ? $this->hooks->take_thenables() : null;
				$id              = dechex( $rest->id );
				$this->wait( $rest, $promise );
			} else {
				$id = $this->error_row( $this->next_id++, $error );
			}
			$task->key_path      = $key_path;
			$task->implicit_slot = $implicit_slot;
			$result              = "\"$prefix$id\"";
		}
		$json                    = is_string( $result ) ? $result : $this->members( $task, $result );
		$this->hooks->attributes = $attributes;
		return $json;
	}

	/** Writes the items or properties of an object. */
	private function members( Task $task, Obj $object ): string {
		$json = '';
		if ( $object instanceof Arr ) {
			foreach ( $object->items() as $index => $item ) {
				$json .= ( $index ? ',' : '' ) . $this->json( $task, $object, (string) $index, $item );
			}
			return "[$json]";
		}
		foreach ( $object->keys() as $key ) {
			$value = $object->get( $key );
			$json .= ( '' === $json ? '' : ',' ) . ( self::$names[ $key ] ??= Json::quote( $key ) ) . ':';
			if ( is_string( $value ) ) {
				$this->size += strlen( $key );
				$json       .= $this->text( $value );
			} elseif ( ! is_object( $value ) && ! is_array( $value ) ) {
				$this->size += strlen( $key );
				$json       .= self::scalar( $value );
			} else {
				$json .= $this->json( $task, $object, $key, $value );
			}
		}
		return "{{$json}}";
	}

	private function text( string $text ): string {
		$length      = strlen( $text );
		$this->size += $length;
		if ( $length >= self::LONG_TEXT ) {
			$id          = dechex( $this->next_id++ );
			$text        = mb_scrub( $text, 'UTF-8' );
			$this->rows .= "$id:T" . dechex( strlen( $text ) ) . ",$text";
			return "\"\$$id\"";
		}
		return Json::quote( '' !== $text && '$' === $text[0] ? "\$$text" : $text );
	}

	private static function escape( string $text ): string {
		return str_starts_with( $text, '$' ) ? "\$$text" : $text;
	}

	/** Renders a value to a row of its own, and returns the id. */
	private function outline( mixed $value, int $format = 0 ): string {
		$root = $this->root;
		$task = $this->task( $value, null, false, $format );
		$this->retry( $task );
		$this->root = $root;
		return dechex( $task->id );
	}

	/**
	 * Renders a value until something is left that the browser gets.
	 *
	 * @param Obj|null $parent The object that has the value as the property `$name`.
	 * @return string|Obj JSON, or an object or array whose parts still have to be written.
	 */
	private function render( Task $task, ?Obj $parent, string $name, mixed $value ): string|Obj {
		$task->model = $value;
		if ( is_string( $value ) ) {
			return $this->text( $value );
		}
		if ( ! is_object( $value ) || $value instanceof Nil || $value instanceof BigInt ) {
			return is_array( $value ) ? $this->render( $task, $parent, $name, Interop::toJs( $value ) ) : self::scalar( $value );
		}
		if ( $value instanceof Element ) {
			$reference = null;
			if ( null === $task->key_path && ! $task->implicit_slot ) {
				if ( isset( $this->written[ $value ] ) ) {
					if ( $this->root !== $value ) {
						return Json::quote( $this->written[ $value ] );
					}
					$this->root = null;
				} elseif ( $parent && isset( $this->written[ $parent ] ) && ! str_contains( $name, ':' ) ) {
					$reference               = $this->written[ $parent ] . ":$name";
					$this->written[ $value ] = $reference;
				}
			}
			if ( $this->size > self::ROW_SIZE ) {
				return $this->defer( $task );
			}
			$result = $this->element( $task, $value->type, $value );
			if ( null !== $reference && $result instanceof Obj ) {
				$this->written[ $result ] ??= $reference;
			}
			return $result;
		}
		if ( $value instanceof Lazy ) {
			if ( $this->size > self::ROW_SIZE ) {
				return $this->defer( $task );
			}
			$task->thenables = null;
			return $this->render( $task, $parent, $name, $value->read() );
		}
		if ( $this->local && ( $value instanceof ClientReference || $value instanceof ServerReference ) ) {
			return $this->local_reference( $value );
		}
		if ( $value instanceof ClientReference ) {
			return $this->client_reference( $value, $parent instanceof Tuple && '1' === $name );
		}
		if ( $value instanceof ServerReference ) {
			if ( ! isset( $this->written[ $value ] ) ) {
				$props                   = array(
					'id'    => $value->id,
					'bound' => $value->bound ?? Nil::Null,
				);
				$this->written[ $value ] = '$h' . $this->outline( new Obj( $props ) );
			}
			return '"' . $this->written[ $value ] . '"';
		}
		if ( $value instanceof Sym ) {
			return Sym::for( 'react.transitional.element' ) === $value ? '"$"' : $this->symbol( $value, $parent, $name );
		}
		if ( ! $value instanceof Obj ) {
			$converted = Interop::toJs( $value );
			if ( $converted === $value ) {
				Rt::fail( 'Error', 'Objects of the class ' . get_debug_type( $value ) . ' cannot be passed to Client Components. Pass an array with the values that they need.' . self::describe( $parent, $name ) );
			}
			return $this->render( $task, $parent, $name, $converted );
		}
		if ( $value instanceof Func ) {
			$description = self::describe( $parent, $name );
			Rt::fail(
				'Error',
				preg_match( '/^on[A-Z]/', $name )
					? "Event handlers cannot be passed to Client Component props.$description\nIf you need interactivity, consider converting part of this to a Client Component."
					: "Functions cannot be passed directly to Client Components unless you explicitly expose it by marking it with \"use server\". Or maybe you meant to call this function rather than return it.$description"
			);
		}

		$reference = $this->written[ $value ] ?? null;
		$is_data   = self::is_data( $value );
		if ( ! $is_data && $value->get( 'then' ) instanceof Func ) {
			$in_slot = null !== $task->key_path || $task->implicit_slot;
			if ( null !== $reference && ! $in_slot ) {
				if ( $this->root !== $value ) {
					return Json::quote( $reference );
				}
				$this->root = null;
			}
			$result = '$@' . $this->promise( $task, Promise::adopt( $value ) );
			if ( null === $reference || ! $in_slot ) {
				$this->written[ $value ] = $result;
			}
			return "\"$result\"";
		}
		if ( null !== $reference ) {
			if ( $this->root !== $value || '$' . dechex( $task->id ) !== $reference ) {
				return Json::quote( $reference );
			}
			$this->root = null;
		} elseif ( $parent && isset( $this->written[ $parent ] ) && ! str_contains( $name, ':' ) ) {
			$this->written[ $value ] = $this->written[ $parent ] . ':' . ( $parent instanceof Tuple ? Tuple::NAMES[ $name ] : $name );
		}
		if ( $is_data ) {
			return $value;
		}
		if ( $value instanceof Arr ) {
			return $this->fragment( $task, $value );
		}
		if ( $value instanceof MapObj || $value instanceof SetObj ) {
			return ( $value instanceof MapObj ? '"$Q' : '"$W' ) . $this->outline( new Arr( iterator_to_array( $value->entries(), false ) ) ) . '"';
		}
		if ( $value instanceof FormData ) {
			return '"$K' . $this->outline( new Arr( array_map( static fn ( array $entry ): Arr => new Arr( $entry ), $value->entries ) ) ) . '"';
		}
		if ( $value instanceof Err ) {
			return '"$Z"';
		}
		$bytes = Bytes::encode( $value );
		if ( $bytes ) {
			$id          = dechex( $this->next_id++ );
			$this->rows .= "$id:$bytes[0]" . dechex( strlen( $bytes[1] ) ) . ",$bytes[1]";
			return "\"\$$id\"";
		}
		if ( $value instanceof File ) {
			return $this->local ? $this->local_reference( $value ) : $this->file( $value );
		}
		if ( $value instanceof DateObj ) {
			return self::date( $value );
		}
		$iterator = $value->get( Sym::wellKnown( 'iterator' )->key );
		if ( $iterator instanceof Func ) {
			$iterator = ( $iterator->call )( $value );
			$list     = new Arr( Rt::list( $value ) );
			return $iterator === $value ? '"$i' . $this->outline( $list ) . '"' : $this->fragment( $task, $list );
		}
		if ( Streams::isReadable( $value ) ) {
			return $this->local ? $this->local_reference( $value ) : $this->stream( $task, $value );
		}
		$iterator = $value->get( Sym::wellKnown( 'asyncIterator' )->key );
		if ( $iterator instanceof Func ) {
			if ( $this->local ) {
				return $this->local_reference( $value );
			}
			return null === $task->key_path
				? $this->iterable( $task, $value, ( $iterator->call )( $value ) )
				: self::tuple( $task, Sym::for( 'react.fragment' ), $task->key_path, new Obj( array( 'children' => $value ) ) );
		}
		if ( ! self::is_plain( $value ) ) {
			if ( $value instanceof Context ) {
				Rt::fail( 'Error', 'A context cannot be used in Server Components. Create it in a module with "use client".' );
			}
			Rt::fail( 'Error', 'Only plain objects, and a few built-ins, can be passed to Client Components from Server Components. Classes or null prototypes are not supported.' . self::describe( $parent, $name ) );
		}
		return $value;
	}

	/** Keeps an object for the `Response`, because it would lose something as a row. */
	private function local_reference( Obj $value ): string {
		$this->local[] = $value;
		return '"$l' . dechex( count( $this->local ) - 1 ) . '"';
	}

	private function defer( Task $task ): string {
		$rest = $this->split( $task );
		$this->ping( $rest );
		return '"$L' . dechex( $rest->id ) . '"';
	}

	private function fragment( Task $task, Arr $children ): Arr {
		return null === $task->key_path ? $children : self::tuple( $task, Sym::for( 'react.fragment' ), $task->key_path, new Obj( array( 'children' => $children ) ) );
	}

	private function promise( Task $task, Promise $promise ): string {
		$rest = $this->task( null, $task->key_path, $task->implicit_slot, $task->format );
		if ( Promise::REJECTED === $promise->state ) {
			$this->fail( $rest, Rt::throwable( $promise->value ) );
		} elseif ( self::ABORTED === $this->status ) {
			$rest->status = Task::ABORTED;
			$this->finish_aborted( $rest );
		} else {
			$promise->subscribe(
				function ( mixed $value ) use ( $rest ): void {
					$rest->model = $value;
					$this->ping( $rest );
				},
				function ( mixed $reason ) use ( $rest ): void {
					if ( Task::PENDING === $rest->status ) {
						$this->fail( $rest, Rt::throwable( $reason ) );
						$this->enqueue_flush();
					}
				}
			);
		}
		return dechex( $rest->id );
	}

	/** Sends the values of an async iterable, each one when it is there. */
	private function iterable( Task $task, Obj $iterable, mixed $iterator ): string {
		return $this->items(
			$task,
			$iterable === $iterator ? 'x' : 'X',
			static fn (): mixed => Rt::invoke( $iterator, 'next' ),
			static fn ( mixed $reason ): mixed => Rt::get( $iterator, 'throw' ) instanceof Func ? Rt::invoke( $iterator, 'throw', $reason ) : null
		);
	}

	private function stream( Task $task, Obj $stream ): string {
		$reader = Rt::invoke( $stream, 'getReader' );
		return $this->items(
			$task,
			Streams::hasBytes( $stream ) ? 'r' : 'R',
			static fn (): mixed => Rt::invoke( $reader, 'read' ),
			static fn ( mixed $reason ): mixed => Rt::invoke( $reader, 'cancel', $reason )
		);
	}

	/**
	 * Sends one value after the other.
	 *
	 * @param string                   $tag    What the browser gets.
	 * @param \Closure(): mixed        $read   Returns a promise for the next result of an iterator.
	 * @param \Closure(mixed): mixed   $cancel Gets the reason why nothing needs the rest.
	 */
	private function items( Task $task, string $tag, \Closure $read, \Closure $cancel ): string {
		$rest        = $this->task( null, $task->key_path, $task->implicit_slot, $task->format );
		$id          = dechex( $rest->id );
		$this->rows .= "$id:$tag\n";
		$stop        = function ( \Throwable $error ) use ( $rest, $cancel ): void {
			if ( Task::PENDING === $rest->status ) {
				unset( $this->iterables[ $rest->id ] );
				$this->fail( $rest, $error );
				$this->enqueue_flush();
				Promise::sync( static fn (): mixed => $cancel( Rt::caught( $error ) ) );
			}
		};

		$this->iterables[ $rest->id ] = $stop;

		$next = function () use ( &$next, $rest, $id, $tag, $read, $stop ): void {
			Promise::of( $read() )->subscribe(
				function ( mixed $result ) use ( &$next, $rest, $id, $tag, $stop ): void {
					if ( Task::PENDING !== $rest->status ) {
						return;
					}
					try {
						$value = Rt::get( $result, 'value' );
						if ( Rt::truthy( Rt::get( $result, 'done' ) ) ) {
							$this->rows  .= "$id:C" . ( null === $value || 'R' === strtoupper( $tag ) ? '' : '"$' . $this->outline( $value ) . '"' ) . "\n";
							$rest->status = Task::COMPLETED;
							unset( $this->tasks[ $rest->id ], $this->iterables[ $rest->id ] );
						} else {
							$this->rows .= $this->item( $rest, $id, $value, 'r' === $tag );
							$next();
						}
					} catch ( \Throwable $error ) {
						$stop( $error );
						return;
					}
					$this->enqueue_flush();
				},
				static fn ( mixed $reason ) => $stop( Rt::throwable( $reason ) )
			);
		};
		$next();
		return "\"\$$id\"";
	}

	private function item( Task $task, string $id, mixed $value, bool $is_bytes ): string {
		if ( is_string( $value ) ) {
			$value = mb_scrub( $value, 'UTF-8' );
			return "$id:T" . dechex( strlen( $value ) ) . ",$value";
		}
		$bytes = $value instanceof Obj ? Bytes::encode( $value ) : null;
		if ( $bytes ) {
			return "$id:" . ( $is_bytes ? 'b' : $bytes[0] ) . dechex( strlen( $bytes[1] ) ) . ",$bytes[1]";
		}
		$size = $this->size;
		try {
			$json = $this->json( $task, new Obj(), '', $value );
			return "$id:$json\n";
		} finally {
			$this->size = $size;
		}
	}

	/** Sends a file as its type and its content. */
	private function file( File $file ): string {
		$content = $file->size() ? array( TypedArray::of( 'Uint8', $file->content() ) ) : array();
		$rest    = $this->task( new Arr( array( BlobProto::type( $file ), ...$content ) ) );
		$this->ping( $rest );
		return '"$B' . dechex( $rest->id ) . '"';
	}

	private function client_reference( ClientReference $reference, bool $is_type ): string {
		$key = "client $reference->module#$reference->export";
		if ( ! isset( $this->shared[ $key ] ) ) {
			$module = $this->import_string( $reference->module );
			$files  = '';
			// This one is in the runtime. Without other components, the HTML does not need React.
			if ( Interactivity::MODULE !== $reference->module ) {
				$this->clients[ $reference->module ] = true;
				$tags = $this->tags ? ( $this->tags )( $reference->module ) : '';
				if ( '' !== $tags ) {
					$files = $this->import_string( "tags:$reference->module" ) . ',' . $this->import_string( $tags ) . ',';
				}
				// The browser loads all of them at the same time.
				foreach ( Modules::client_urls( $reference->module ) as $index => $url ) {
					$url    = $this->import_string( $url );
					$files .= ( $index ? ",$url" : $module ) . ",$url";
				}
			}
			$row                  = "[$module,[$files]," . $this->import_string( $reference->export ) . ']';
			$this->shared[ $key ] = $this->next_id++;
			$this->imports       .= dechex( $this->shared[ $key ] ) . ":I$row\n";
		}
		return ( $is_type ? '"$L' : '"$' ) . dechex( $this->shared[ $key ] ) . '"';
	}

	/** Writes a name or URL, which gets a row of its own when others can use it too. */
	private function import_string( string $value ): string {
		if ( isset( $this->import_strings[ $value ] ) ) {
			return $this->import_strings[ $value ];
		}
		$json = Json::quote( self::escape( $value ) );
		if ( strlen( $value ) < 16 || $this->import_strings_size + strlen( $value ) > 32768 ) {
			return $json;
		}
		$this->import_strings_size += strlen( $value );
		$id                         = dechex( $this->next_id++ );
		$this->imports             .= "$id:$json\n";
		return $this->import_strings[ $value ] = "\"\$$id\"";
	}

	private function symbol( Sym $symbol, ?Obj $parent, string $name ): string {
		if ( ! $symbol->registered ) {
			Rt::fail( 'Error', "Only global symbols received from Symbol.for(...) can be passed to Client Components. The symbol Symbol.for($symbol->description) cannot be found among global symbols." . self::describe( $parent, $name ) );
		}
		if ( ! isset( $this->shared[ $symbol->key ] ) ) {
			$this->shared[ $symbol->key ] = $this->next_id++;
			$this->imports               .= dechex( $this->shared[ $symbol->key ] ) . ':' . Json::quote( "\$S$symbol->description" ) . "\n";
		}
		return '"$' . dechex( $this->shared[ $symbol->key ] ) . '"';
	}

	/** Says which property of which object an error is about. */
	private static function describe( ?Obj $parent, string $name ): string {
		if ( ! $parent ) {
			return '';
		}
		$names = $parent instanceof Arr ? array() : array_slice( $parent->keys(), 0, 10 );
		return "\n  It is " . ( $names ? "`$name` in {" . implode( ', ', $names ) . '}.' : "the item $name of an array." );
	}
}
