<?php

declare( strict_types = 1 );

namespace WordPress\React\Server;

use WordPress\React\Api\React;
use WordPress\React\{Bailout, Consumer, Context, Element, ForwardRef, Lazy, Memo, Suspend};
use WordPress\React\JS\{Arr, BigInt, Func, Interop, JsThrow, Loop, MapObj, Nil, Obj, Promise, Rt, SetObj, Sym};

use function count, implode, in_array, is_array, is_bool, is_float, is_int, is_object, is_string, strlen, substr;

/**
 * Renders elements to HTML, in pieces that can be sent as soon as they are ready.
 *
 * This is the algorithm of React's server renderer, "Fizz". Its result can be hydrated, and gets
 * the same small scripts that move late content into place:
 *
 * - A task renders one part of the tree into a segment. When a component has to wait, the rest of
 *   its part becomes a task of its own.
 * - A boundary is a `<Suspense>`. Its content can follow after the HTML around it.
 * - The shell is everything outside of boundaries. Nothing is sent before it is complete.
 */
final class Request {
	// What the HTML contains already, or needs.
	public const SENT_COMPLETE_SEGMENT  = 1;
	public const SENT_COMPLETE_BOUNDARY = 2;
	public const SENT_CLIENT_RENDER     = 4;
	public const SENT_STYLES            = 8;
	public const SENT_FORM_REPLAYING    = 16;
	public const SENT_SHELL_ID          = 32;
	public const SENT_SHELL_TIME        = 64;
	public const NEED_VIEW_TRANSITIONS  = 128;
	public const SENT_VIEW_TRANSITIONS  = 256;

	private const OPENING = 0;
	private const OPEN    = 1;
	private const FAILED  = 2;
	private const CLOSED  = 3;

	/** The tags around a segment that is sent on its own, by the mode of its context. */
	private const CONTAINERS = array(
		FormatContext::SVG      => array( '<svg aria-hidden="true" style="display:none" id="', '</svg>' ),
		FormatContext::MATHML   => array( '<math aria-hidden="true" style="display:none" id="', '</math>' ),
		FormatContext::TABLE    => array( '<table hidden id="', '</table>' ),
		FormatContext::TBODY    => array( '<table hidden><tbody id="', '</tbody></table>' ),
		FormatContext::TR       => array( '<table hidden><tr id="', '</tr></table>' ),
		FormatContext::COLGROUP => array( '<table hidden><colgroup id="', '</colgroup></table>' ),
	);

	/** The render that runs, which `preload()` and similar functions add to. */
	public static ?self $current = null;

	public readonly Resources $resources;
	public readonly string $prefix;

	/** @var array{0: mixed, 1: string, 2: string, 3: int}|null The result of a form that was submitted without JavaScript. */
	public readonly ?array $form_state;

	/** What React would put into `<head>`, and the scripts, if they are not part of the HTML. */
	public ?string $separate_head = null;

	public int $instructions = 0;
	public int $next_form_id = 0;

	/** Whether this is for `renderToString()`, where React has no doctype, view transitions and boundaries around the document. */
	public readonly bool $is_string;

	/** Whether React never continues with the HTML, so that it needs no comments. */
	private readonly bool $is_static;

	private readonly Hooks $hooks;

	/** @var \WeakMap<Element, string> The HTML of elements inside of an `<svg>`. See `shape()`. */
	private \WeakMap $shapes;
	private readonly float $chunk_size;

	private int $status             = self::OPENING;
	private bool $is_working        = false;
	private bool $is_aborted        = false;
	private bool $flush_scheduled   = false;
	private ?\Throwable $error      = null;
	private ?Task $task             = null;
	private int $pending_tasks      = 0;
	private int $pending_root_tasks = 0;
	private int $next_segment_id    = 0;
	private int $size               = 0;
	private bool $has_html          = false;
	private bool $has_body          = false;
	private ?Segment $root          = null;

	/** @var list<list<Segment>>|null The content of `<head>`, when it is known. */
	private ?array $head = null;

	/** @var array<int, Task> Everything that is not finished, except for fallbacks. */
	private array $tasks = array();

	/** @var list<Task> */
	private array $ready = array();

	/** @var list<Boundary> */
	private array $failed_boundaries = array();
	/** @var list<Boundary> */
	private array $completed_boundaries = array();
	/** @var list<Boundary> */
	private array $partial_boundaries = array();

	// While it writes.
	private string $output          = '';
	private int $flushed            = 0;
	private bool $is_shell          = false;
	private bool $is_partial        = false;
	private ?\Closure $write        = null;
	private readonly ?\Closure $on_error;

	/** Whether images on the page load early. WordPress decides that itself for its content. */
	public readonly bool $preload_images;

	/**
	 * @param array{
	 *     identifierPrefix?: string,
	 *     nonce?: string|array{script?: string, style?: string},
	 *     bootstrapScriptContent?: string,
	 *     bootstrapScripts?: list<string|array>,
	 *     bootstrapModules?: list<string|array>,
	 *     importMap?: array,
	 *     progressiveChunkSize?: int|float,
	 *     formState?: array,
	 *     separateHead?: bool,
	 *     preloadImages?: bool,
	 *     string?: 'hydratable'|'static',
	 *     onError?: \Closure(\Throwable, string): (?string),
	 * } $options The options of `renderToPipeableStream()`. `onError` gets the exception and where
	 *            in the tree it happened, and returns what the browser can know about it.
	 */
	public function __construct( mixed $node, array $options = array() ) {
		$this->hooks      = new Hooks( $this );
		$this->shapes     = new \WeakMap();
		$this->prefix     = $options['identifierPrefix'] ?? '';
		$this->chunk_size = (float) ( $options['progressiveChunkSize'] ?? 12800 );
		$this->form_state = $options['formState'] ?? null;
		$this->on_error   = $options['onError'] ?? null;
		$this->preload_images = $options['preloadImages'] ?? true;
		$this->is_string  = isset( $options['string'] );
		$this->is_static  = 'static' === ( $options['string'] ?? null );
		if ( $options['separateHead'] ?? false ) {
			$this->separate_head = '';
		}
		$this->resources  = new Resources( $this, $options['nonce'] ?? null, $options['importMap'] ?? null );
		$this->resources->bootstrap( $options['bootstrapScriptContent'] ?? null, $options['bootstrapScripts'] ?? array(), $options['bootstrapModules'] ?? array() );

		$format  = new FormatContext( FormatContext::ROOT );
		$segment = new Segment( 0, null, $format );

		$segment->parent_flushed = true;
		$this->ready[]           = $this->add_task( new Task( $node, -1, null, $segment, null, null, null, null, $format, null, new TreeContext(), self::stack( $node, null ) ) );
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

	/** Whether everything outside of boundaries is rendered. */
	public function has_shell(): bool {
		return 0 === $this->pending_root_tasks;
	}

	/** Whether everything is rendered. */
	public function is_complete(): bool {
		return 0 === $this->pending_tasks;
	}

	/** Whether everything is written. */
	public function is_closed(): bool {
		return self::CLOSED === $this->status;
	}

	/** The reason why there is no HTML at all. */
	public function error(): ?\Throwable {
		return $this->error instanceof Bailout ? $this->error->fatal() : ( $this->status >= self::FAILED ? $this->error : null );
	}

	/** Starts to write, and continues whenever there is more. */
	public function flow( \Closure $write ): void {
		if ( $this->status < self::FAILED && ! $this->write ) {
			$this->write = $write;
			$this->try_flush();
		}
	}

	/**
	 * Renders without `start()` and `flow()`, for `renderToString()`.
	 *
	 * @return string|null Nothing if something outside of boundaries would have to wait.
	 * @throws \Throwable If something throws outside of boundaries.
	 */
	public function html_without_waiting(): ?string {
		$html = '';
		$this->work();
		if ( ! $this->error() ) {
			$this->status = self::OPEN;
			$reason       = new RenderError( 'The server used "renderToString" or "renderToStaticMarkup", which do not support Suspense.' );
			$this->abort_tasks( $reason );
			$this->finish_abort();
			if ( $reason === $this->error() ) {
				return null;
			}
		}
		if ( $this->error() ) {
			throw $this->error();
		}
		$this->flow(
			static function ( string $part ) use ( &$html ): void {
				$html .= $part;
			}
		);
		return $html;
	}

	/** Leaves everything that is not ready to the browser. */
	public function abort( \Throwable $reason ): void {
		if ( $this->is_aborted || $this->status >= self::FAILED ) {
			return;
		}
		$this->abort_tasks( $reason );
		Loop::immediate( $this->finish_abort( ... ) );
	}

	private function abort_tasks( \Throwable $reason ): void {
		$this->is_aborted = true;
		$this->error      = $reason;
		foreach ( $this->tasks as $task ) {
			$this->abort_task( $task );
		}
	}

	private function finish_abort(): void {
		try {
			foreach ( $this->tasks as $task ) {
				$this->finish_aborted_task( $task );
			}
			$this->tasks = array();
		} catch ( \Throwable $error ) {
			$this->log( $error, null );
			$this->fail( $error );
			return;
		}
		$this->try_flush();
	}

	/** Makes an id that is the same in the browser. */
	public function id( TreeContext $tree, int $local = 0 ): string {
		return "_{$this->prefix}R_$tree" . ( $local ? 'H' . TreeContext::base32( $local ) : '' ) . '_';
	}

	/** Returns whether an instruction was not sent yet, and notes that it is now. */
	public function first( int $instruction ): bool {
		if ( $this->instructions & $instruction ) {
			return false;
		}
		$this->instructions |= $instruction;
		return true;
	}

	public function enqueue_flush(): void {
		if ( ! $this->flush_scheduled && ! $this->ready && $this->write ) {
			$this->flush_scheduled = true;
			Loop::immediate( $this->try_flush( ... ) );
		}
	}

	// Errors.

	/** Returns the promise that something waits for if that is why it was interrupted. */
	public static function thenable( \Throwable $error ): ?Promise {
		if ( $error instanceof Suspend ) {
			return Promise::adopt( $error->thenable );
		}
		$value = $error instanceof JsThrow ? $error->value : null;
		return $value instanceof Obj && $value->get( 'then' ) instanceof Func ? Promise::adopt( $value ) : null;
	}

	/** The name of a component. */
	public static function name( mixed $type ): ?string {
		return match ( true ) {
			is_string( $type ) => $type,
			$type instanceof Func => is_string( $type->get( 'displayName' ) ) ? $type->get( 'displayName' ) : ( is_string( $type->get( 'name' ) ) ? $type->get( 'name' ) : null ),
			$type instanceof \Closure => new \ReflectionFunction( $type )->getShortName(),
			$type instanceof Sym => array(
				'react.fragment'        => 'Fragment',
				'react.profiler'        => 'Profiler',
				'react.strict_mode'     => 'StrictMode',
				'react.suspense'        => 'Suspense',
				'react.suspense_list'   => 'SuspenseList',
				'react.activity'        => 'Activity',
				'react.view_transition' => 'ViewTransition',
			)[ $type->description ] ?? null,
			$type instanceof Memo => self::name( $type->type ),
			$type instanceof ForwardRef => 'ForwardRef(' . self::name( $type->render ) . ')',
			$type instanceof Context => 'Context',
			$type instanceof Consumer => 'Context.Consumer',
			$type instanceof Lazy => 'Lazy',
			is_object( $type ) => $type::class,
			default => null,
		};
	}

	private static function stack( mixed $node, ?array $parent ): ?array {
		return $node instanceof Element ? array( $node->type, $parent ) : $parent;
	}

	/** Passes an error to `onError`, and returns the digest for the browser. */
	private function log( \Throwable $error, ?array $stack ): ?string {
		if ( $error instanceof Bailout ) {
			return '';
		}
		$trace = '';
		for ( ; $stack; $stack = $stack[1] ) {
			if ( ! $stack[0] instanceof Sym || in_array( $stack[0]->description, array( 'react.suspense', 'react.view_transition' ), true ) ) {
				$trace .= "\n    at " . ( self::name( $stack[0] ) ?: '<anonymous>' );
			}
		}
		if ( ! $this->on_error ) {
			error_log( $error . "\n\nIt happened in:$trace" );
			return null;
		}
		$digest = ( $this->on_error )( $error, $trace );
		return '' === $digest ? null : $digest;
	}

	/** Gives up, because nothing around the error can replace it. */
	private function fail( \Throwable $error ): void {
		if ( $this->status < self::FAILED ) {
			$this->status = self::FAILED;
			$this->error  = $error instanceof Bailout ? $error->fatal() : $error;
			$this->write  = null;
		}
	}

	// Tasks.

	private function add_task( Task $task ): Task {
		++$this->pending_tasks;
		if ( $task->boundary ) {
			++$task->boundary->pending_tasks;
		} else {
			++$this->pending_root_tasks;
		}
		if ( $task->fallback_of ) {
			$task->fallback_of->fallback_tasks[ spl_object_id( $task ) ] = $task;
		} else {
			$this->tasks[ spl_object_id( $task ) ] = $task;
		}
		return $task;
	}

	/** Returns whether the task was not finished yet. */
	private function remove_task( Task $task ): bool {
		$id = spl_object_id( $task );
		if ( $task->fallback_of ) {
			$found = isset( $task->fallback_of->fallback_tasks[ $id ] );
			unset( $task->fallback_of->fallback_tasks[ $id ] );
		} else {
			$found = isset( $this->tasks[ $id ] );
			unset( $this->tasks[ $id ] );
		}
		return $found;
	}

	private function ping( Task $task ): void {
		$this->ready[] = $task;
		if ( 1 === count( $this->ready ) && ! $this->is_working ) {
			$this->flush_scheduled = null !== $this->write;
			if ( self::OPENING === $this->status ) {
				Loop::enqueue( $this->work( ... ) );
			} else {
				Loop::immediate( $this->work( ... ) );
			}
		}
	}

	private function wait( Task $task, Promise $promise ): void {
		$promise->subscribe(
			fn () => $this->ping( $task ),
			function () use ( $task ): void {
				if ( ! $this->is_aborted ) {
					$this->ping( $task );
				} elseif ( $this->remove_task( $task ) ) {
					$this->finish_aborted_task( $task );
				}
			}
		);
	}

	private function work(): void {
		// A component can run the event loop, for example to render something else.
		if ( $this->is_aborted || $this->is_working || $this->status >= self::FAILED ) {
			return;
		}
		$context           = Snapshot::$active;
		$dispatcher        = React::$dispatcher;
		$current           = self::$current;
		$this->is_working  = true;
		React::$dispatcher = $this->hooks;
		self::$current     = $this;
		try {
			for ( $index = 0; $index < count( $this->ready ); $index++ ) {
				$this->run( $this->ready[ $index ] );
			}
			$this->ready = array();
		} catch ( \Throwable $error ) {
			$this->log( $error, null );
			$this->fail( $error );
		} finally {
			$this->is_working  = false;
			React::$dispatcher = $dispatcher;
			self::$current     = $current;
			Snapshot::switch( $context );
		}
		$this->try_flush();
	}

	private function run( Task $task ): void {
		$segment = $task->segment;
		if ( Segment::PENDING !== $segment->status ) {
			return;
		}
		$previous   = $this->task;
		$this->task = $task;
		Snapshot::switch( $task->context );
		$length   = strlen( $segment->html );
		$children = count( $segment->children );
		try {
			$this->retry( $task );
			$this->remove_task( $task );
			$this->finish_segment( $segment, $task->boundary );
			$this->finish_task( $task->boundary, $segment );
		} catch ( \Throwable $error ) {
			$this->hooks->reset();
			$segment->reset( $length, $children );
			$promise = self::thenable( $error );
			if ( $this->is_aborted ) {
				$this->task = $previous;
				$this->abort_task( $task );
				$this->remove_task( $task );
				$this->finish_aborted_task( $task );
			} elseif ( $promise ) {
				$task->thenables = $error instanceof Suspend ? $this->hooks->take_thenables() : null;
				$this->wait( $task, $promise );
			} else {
				$this->remove_task( $task );
				$segment->status = Segment::ERRORED;
				$this->finish_failed_task( $task, $error );
			}
		} finally {
			$this->task = $previous;
		}
	}

	private function finish_segment( Segment $segment, ?Boundary $boundary ): void {
		$segment->complete();
		if ( $boundary ) {
			$boundary->size += strlen( $segment->html );
		} else {
			$this->size += strlen( $segment->html );
		}
	}

	private function finish_task( ?Boundary $boundary, ?Segment $segment ): void {
		--$this->pending_tasks;
		if ( ! $boundary ) {
			if ( $segment?->parent_flushed ) {
				$this->root = $segment;
			}
			if ( 0 === --$this->pending_root_tasks ) {
				$this->prepare_head();
			}
		} else {
			--$boundary->pending_tasks;
			if ( Boundary::CLIENT !== $boundary->status ) {
				$is_ready = $segment?->parent_flushed && ( Segment::COMPLETED === $segment->status || Segment::ABORTED === $segment->status );
				if ( $is_ready ) {
					self::queue_segment( $boundary, $segment );
				}
				if ( 0 === $boundary->pending_tasks ) {
					$boundary->status = Boundary::COMPLETED;
					if ( $boundary->parent_flushed ) {
						$this->completed_boundaries[] = $boundary;
					}
					if ( ! $boundary->can_outline() ) {
						// Nobody will see the fallback.
						++$this->pending_tasks;
						foreach ( $boundary->fallback_tasks as $task ) {
							$task->segment->status = Segment::ABORTED;
							$this->finish_task( $task->boundary, $task->segment );
						}
						$boundary->fallback_tasks = array();
						--$this->pending_tasks;
					}
					if ( 0 === $this->pending_root_tasks && $boundary->content_preamble ) {
						$this->prepare_head();
					}
				} elseif ( $is_ready && 1 === count( $boundary->completed_segments ) && $boundary->parent_flushed ) {
					$this->partial_boundaries[] = $boundary;
				}
			}
		}
		if ( 0 === $this->pending_tasks ) {
			$this->prepare_head();
		}
	}

	private static function queue_segment( Boundary $boundary, Segment $segment ): void {
		$child = $segment->children[0] ?? null;
		if ( '' === $segment->html && 1 === count( $segment->children ) && ! $child->boundary && -1 === $child->id ) {
			$child->id             = $segment->id;
			$child->parent_flushed = true;
			if ( in_array( $child->status, array( Segment::COMPLETED, Segment::ABORTED, Segment::ERRORED ), true ) ) {
				self::queue_segment( $boundary, $child );
			}
			return;
		}
		$boundary->completed_segments[] = $segment;
	}

	private function finish_failed_task( Task $task, \Throwable $error ): void {
		--$this->pending_tasks;
		$boundary = $task->boundary;
		if ( ! $boundary ) {
			$error = $error instanceof Bailout ? $error->fatal() : $error;
			$this->log( $error, $task->stack );
			$this->fail( $error );
			return;
		}
		$digest = $this->log( $error, $task->stack );
		--$boundary->pending_tasks;
		$this->fail_boundary( $boundary, $digest );
		if ( 0 === $this->pending_root_tasks && $boundary->content_preamble || 0 === $this->pending_tasks ) {
			$this->prepare_head();
		}
	}

	/** Leaves a boundary to the browser. */
	private function fail_boundary( Boundary $boundary, ?string $digest ): void {
		if ( Boundary::CLIENT === $boundary->status ) {
			return;
		}
		$boundary->status = Boundary::CLIENT;
		$boundary->digest = $digest;
		if ( $boundary->parent_flushed ) {
			$this->failed_boundaries[] = $boundary;
		}
	}

	private function abort_task( Task $task ): void {
		if ( $task === $this->task ) {
			return;
		}
		$task->segment->status = Segment::ABORTED;
		foreach ( $task->boundary->fallback_tasks ?? array() as $fallback ) {
			$this->abort_task( $fallback );
		}
	}

	private function finish_aborted_task( Task $task ): void {
		if ( $task === $this->task || Segment::ABORTED !== $task->segment->status ) {
			return;
		}
		$boundary = $task->boundary;
		if ( ! $boundary ) {
			if ( $this->status < self::FAILED ) {
				$error = $this->error instanceof Bailout ? $this->error->fatal() : $this->error;
				$this->log( $error, $task->stack );
				$this->fail( $error );
			}
			return;
		}
		if ( Boundary::CLIENT !== $boundary->status ) {
			$this->fail_boundary( $boundary, $this->log( $this->error, $task->stack ) );
		}
		--$boundary->pending_tasks;
		foreach ( $boundary->fallback_tasks as $fallback ) {
			$this->finish_aborted_task( $fallback );
		}
		$boundary->fallback_tasks = array();
		if ( 0 === --$this->pending_tasks ) {
			$this->prepare_head();
		}
	}

	// Rendering.

	private function text( Segment $segment, string $text ): void {
		if ( '' !== $text ) {
			$segment->html            .= ( $segment->last_pushed_text ? '<!-- -->' : '' ) . Html::escape( $text );
			$segment->last_pushed_text = ! $this->is_static;
		}
	}

	/** Renders a node. If it has to wait, the caller can continue with what comes after it. */
	private function render( Task $task, mixed $node, int $index = -1 ): void {
		if ( is_string( $node ) ) {
			$this->text( $task->segment, $node );
			return;
		}
		if ( null === $node || Nil::Null === $node || is_bool( $node ) ) {
			return;
		}
		$format   = $task->format;
		$context  = $task->context;
		$key_path = $task->key_path;
		$tree     = $task->tree;
		$stack    = $task->stack;
		$segment  = $task->segment;
		$length   = strlen( $segment->html );
		$children = count( $segment->children );
		try {
			$this->continue( $task, $node, $index );
		} catch ( \Throwable $error ) {
			$this->hooks->reset();
			$segment->reset( $length, $children );
			$promise = $this->is_aborted ? null : self::thenable( $error );
			if ( $promise ) {
				// The rest gets a segment of its own, with a place in this one.
				$rest                      = new Segment( $length, null, $task->format, $segment->last_pushed_text, true );
				$segment->children[]       = $rest;
				$segment->last_pushed_text = false;

				$spawned            = $this->add_task( new Task( $task->node, $task->child_index, $task->boundary, $rest, $task->preamble, $task->hoistables, $task->fallback_of, $task->key_path, $task->format, $task->context, $task->tree, $task->stack ) );
				$spawned->thenables = $error instanceof Suspend ? $this->hooks->take_thenables() : null;
				$task->stack        = $stack;
				$this->wait( $spawned, $promise );
			}
			$task->format   = $format;
			$task->context  = $context;
			$task->key_path = $key_path;
			$task->tree     = $tree;
			Snapshot::switch( $context );
			if ( ! $promise ) {
				throw $error;
			}
		}
	}

	/** Renders a node instead of the current one, which means that both wait together. */
	private function continue( Task $task, mixed $node, int $index = -1 ): void {
		$stack             = $task->stack;
		$task->node        = $node;
		$task->child_index = $index;
		if ( $node instanceof Element ) {
			// The same as `retry()`, with fewer calls, because these are almost all nodes.
			$type        = $node->type;
			$task->stack = array( $type, $stack );
			if ( FormatContext::SVG === $task->format->mode ) {
				$this->shape( $task, $node );
			} elseif ( is_string( $type ) ) {
				$this->tag( $task, array( $task->key_path, $type, $node->key ?? ( -1 === $index ? 0 : $index ) ), $type, $node->props );
			} else {
				$this->element( $task, array( $task->key_path, $type, $node->key ?? ( -1 === $index ? 0 : $index ) ), $type, $node );
			}
			$task->stack = $stack;
			return;
		}
		$this->retry( $task );
	}

	private function retry( Task $task ): void {
		$node = $task->node;
		if ( $node instanceof Element ) {
			if ( FormatContext::SVG === $task->format->mode ) {
				$this->shape( $task, $node );
				return;
			}
			$index = $task->child_index;
			$this->element( $task, array( $task->key_path, $node->type, $node->key ?? ( -1 === $index ? 0 : $index ) ), $node->type, $node );
			return;
		}
		if ( is_string( $node ) ) {
			$this->text( $task->segment, $node );
			return;
		}
		if ( null === $node || Nil::Null === $node || is_bool( $node ) ) {
			return;
		}
		if ( $node instanceof Arr ) {
			$this->children( $task, $node->items(), $task->child_index );
			return;
		}
		if ( is_array( $node ) ) {
			$this->children( $task, array_values( $node ), $task->child_index );
			return;
		}
		if ( is_int( $node ) || is_float( $node ) || $node instanceof BigInt ) {
			$this->text( $task->segment, Rt::str( $node ) );
			return;
		}
		if ( $node instanceof Lazy ) {
			$this->continue( $task, $node->read(), $task->child_index );
			return;
		}
		if ( $node instanceof Func || $node instanceof \Closure || $node instanceof Sym ) {
			return;
		}
		if ( $node instanceof Obj ) {
			if ( $node instanceof MapObj || $node instanceof SetObj || $node->get( Sym::wellKnown( 'iterator' )->key ) instanceof Func ) {
				$this->children( $task, Rt::list( $node ), $task->child_index );
				return;
			}
			if ( $node->get( 'then' ) instanceof Func ) {
				$this->continue( $task, Hooks::unwrap( Promise::adopt( $node ) ), $task->child_index );
				return;
			}
			if ( $node instanceof Context ) {
				$this->continue( $task, $node->value, $task->child_index );
				return;
			}
			if ( Sym::for( 'react.portal' ) === $node->get( '$$typeof' ) ) {
				throw new RenderError( 'Portals are not currently supported by the server renderer. Render them conditionally so that they only appear on the client render.' );
			}
			$found = Obj::class === $node::class ? 'object with keys {' . implode( ', ', $node->keys() ) . '}' : '[object ' . $node->className() . ']';
			throw new RenderError( "Objects are not valid as a React child (found: $found). If you meant to render a collection of children, use an array instead." );
		}
		if ( $node instanceof \Traversable ) {
			$this->children( $task, iterator_to_array( $node, false ), $task->child_index );
			return;
		}
		throw new RenderError( 'Objects are not valid as a React child (found: ' . get_debug_type( $node ) . ').' );
	}

	/**
	 * Renders something inside of an `<svg>`, or repeats the HTML of the same element.
	 *
	 * Icons are constants, and a list shows the same ones in every row. React does not render an element that
	 * did not change either, unless a component in it uses hooks.
	 */
	private function shape( Task $task, Element $element ): void {
		$segment = $task->segment;
		$format  = $task->format;
		$can     = ! $format->scope && ! $format->transition && ! $segment->last_pushed_text;
		if ( $can && isset( $this->shapes[ $element ] ) ) {
			$segment->html .= $this->shapes[ $element ];
			return;
		}
		$length   = strlen( $segment->html );
		$children = count( $segment->children );
		$uses     = $this->hooks->uses;
		$index    = $task->child_index;
		if ( 'foreignObject' === $element->type ) {
			++$this->hooks->uses; // The HTML in it can need styles.
		}
		$this->element( $task, array( $task->key_path, $element->type, $element->key ?? ( -1 === $index ? 0 : $index ) ), $element->type, $element );
		if ( $can && $uses === $this->hooks->uses && count( $segment->children ) === $children && ! $segment->last_pushed_text ) {
			$this->shapes[ $element ] = substr( $segment->html, $length );
		}
	}

	/** @param list<mixed> $children */
	private function children( Task $task, array $children, int $index ): void {
		$key_path = $task->key_path;
		$tree     = $task->tree;
		if ( -1 !== $index ) {
			$task->key_path = array( $key_path, 'Fragment', $index );
		}
		$total = count( $children );
		foreach ( $children as $position => $child ) {
			if ( is_string( $child ) ) {
				$this->text( $task->segment, $child );
				continue;
			}
			$task->tree = new TreeContext( $tree, $total, $position );
			$this->render( $task, $child, $position );
		}
		$task->tree     = $tree;
		$task->key_path = $key_path;
	}

	/** Renders children between two comments, which tell the browser where they are. */
	private function marked( Task $task, array $key_path, string $mark, array $props ): void {
		$segment                   = $task->segment;
		$previous                  = $task->key_path;
		$segment->html            .= $this->is_static ? '' : "<!--$mark-->";
		$segment->last_pushed_text = false;
		$task->key_path            = $key_path;
		$this->render( $task, $props['children'] ?? null );
		$task->key_path            = $previous;
		$segment->html            .= $this->is_static ? '' : "<!--/$mark-->";
		$segment->last_pushed_text = false;
	}

	private function within( Task $task, array $key_path, mixed $children ): void {
		$previous       = $task->key_path;
		$task->key_path = $key_path;
		$this->continue( $task, $children );
		$task->key_path = $previous;
	}

	private function element( Task $task, array $key_path, mixed $type, Element $element ): void {
		if ( is_string( $type ) ) {
			$this->tag( $task, $key_path, $type, $element->props );
			return;
		}
		if ( $type instanceof Func ) {
			if ( ClassComponent::is( $type ) ) {
				++$this->hooks->uses;
				$children = ClassComponent::render( $type, $element );
				$this->check_abort();
				$this->within( $task, $key_path, $children );
				return;
			}
			$this->component( $task, $key_path, $type, $element->object() );
			return;
		}
		if ( $type instanceof \Closure ) {
			$this->component( $task, $key_path, $type, array_map( Interop::toPhp( ... ), $element->props ) );
			return;
		}
		if ( $type instanceof Sym ) {
			switch ( $type->description ) {
				case 'react.fragment':
				case 'react.strict_mode':
				case 'react.profiler':
				case 'react.legacy_hidden':
				case 'react.suspense_list':
					$this->within( $task, $key_path, $element->props['children'] ?? null );
					return;

				case 'react.suspense':
					$this->suspense( $task, $key_path, $element->props );
					return;

				case 'react.activity':
					if ( 'hidden' !== ( $element->props['mode'] ?? null ) ) {
						$this->marked( $task, $key_path, '&', $element->props );
					}
					return;

				case 'wp.marked':
					$this->marked( $task, $key_path, $element->props['mark'], $element->props );
					return;

				case 'react.view_transition':
					$this->view_transition( $task, $key_path, $element->props );
					return;
			}
		}
		if ( $type instanceof Memo ) {
			$this->element( $task, $key_path, $type->type, $element );
			return;
		}
		if ( $type instanceof ForwardRef ) {
			$props = $element->props;
			unset( $props['ref'] );
			$render = $type->render;
			$this->component( $task, $key_path, $render, $render instanceof \Closure ? array_map( Interop::toPhp( ... ), $props ) : new Obj( $props ), $element->props['ref'] ?? Nil::Null );
			return;
		}
		if ( $type instanceof Context ) {
			$previous       = $task->key_path;
			$task->context  = Snapshot::push( $type, $element->props['value'] ?? null );
			$task->key_path = $key_path;
			$this->continue( $task, $element->props['children'] ?? null );
			$task->context  = Snapshot::pop();
			$task->key_path = $previous;
			return;
		}
		if ( $type instanceof Consumer ) {
			++$this->hooks->uses;
			$this->within( $task, $key_path, Rt::call( $element->props['children'] ?? null, null, $type->context->value ) );
			return;
		}
		if ( $type instanceof Lazy ) {
			$component = $type->read();
			$this->check_abort();
			$this->element( $task, $key_path, $component, $element );
			return;
		}
		$found = null === $type ? 'undefined' : ( Nil::Null === $type ? 'null' : ( $type instanceof Obj ? 'object' : get_debug_type( $type ) ) );
		throw new RenderError( "Element type is invalid: expected a string (for built-in components) or a class/function (for composite components) but got: $found." );
	}

	/** Stops a component that aborted its own render. */
	private function check_abort(): void {
		if ( $this->is_aborted ) {
			throw $this->error;
		}
	}

	private function component( Task $task, array $key_path, Func|\Closure $component, mixed $props, mixed $second = null ): void {
		$hooks  = $this->hooks;
		$result = $hooks->render( $task, $key_path, $component, $props, $second );
		$this->check_abort();
		$actions = $this->form_state ? $hooks->actions : 0;
		if ( ! $actions && ! $hooks->ids ) {
			$this->within( $task, $key_path, $result );
			return;
		}
		for ( $index = 0; $index < $actions; $index++ ) {
			$task->segment->html .= $index === $hooks->matching_action ? '<!--F!-->' : '<!--F-->';
		}
		$previous       = $task->key_path;
		$tree           = $task->tree;
		$task->key_path = $key_path;
		$task->tree     = $hooks->ids ? new TreeContext( $tree, 1, 0 ) : $tree;
		$this->render( $task, $result );
		$task->tree     = $tree;
		$task->key_path = $previous;
	}

	/** @param array<int|string, mixed> $props */
	private function tag( Task $task, array $key_path, string $type, array $props ): void {
		$segment                   = $task->segment;
		$children                  = Html::start( $this, $task, $segment, $type, $props );
		$segment->last_pushed_text = false;
		$format                    = $task->format;
		if ( null !== $children ) {
			$previous       = $task->key_path;
			$task->key_path = $key_path;
			$task->format   = $format->child( $type, $props );
			if ( FormatContext::HEAD === $task->format->mode ) {
				$head                = new Segment( 0, null, $task->format );
				$segment->preamble[] = $head;
				$task->segment       = $head;
				try {
					$this->render( $task, $children );
					$this->finish_segment( $head, $task->boundary );
				} finally {
					$task->segment = $segment;
				}
			} else {
				$this->render( $task, $children );
			}
			$task->format              = $format;
			$task->key_path            = $previous;
			$segment->last_pushed_text = false;
		}

		if ( isset( Html::CLOSED[ $type ] ) ) {
			return;
		}
		// The end tags of the document follow after everything else.
		if ( $format->mode <= FormatContext::HTML_ROOT ) {
			if ( 'body' === $type ) {
				$this->has_body = true;
				return;
			}
			if ( 'html' === $type && FormatContext::ROOT === $format->mode ) {
				$this->has_html = true;
				return;
			}
			if ( 'head' === $type ) {
				return;
			}
		}
		$segment->html .= "</$type>";
	}

	private static function transition_class( mixed $default, mixed $event ): ?string {
		$name = static function ( mixed $value ): ?string {
			$value = $value instanceof Obj ? $value->get( 'default' ) : $value;
			return is_string( $value ) ? $value : null;
		};
		$name = $name( $event ) ?? $name( $default );
		return 'auto' === $name ? null : $name;
	}

	/** @param array<int|string, mixed> $props */
	private function view_transition( Task $task, array $key_path, array $props ): void {
		$format    = $task->format;
		$previous  = $task->key_path;
		$has_name  = isset( $props['name'] ) && Nil::Null !== $props['name'];
		$is_named  = $has_name && 'auto' !== $props['name'];
		$auto_name = $is_named ? Rt::str( $props['name'] ) : $this->id( $task->tree );
		$default   = $props['default'] ?? null;
		$update    = self::transition_class( $default, $props['update'] ?? null ) ?? 'auto';
		$enter     = self::transition_class( $default, $props['enter'] ?? null ) ?? 'auto';
		$exit      = self::transition_class( $default, $props['exit'] ?? null ) ?? 'auto';
		if ( $has_name ) {
			$name  = Rt::str( $props['name'] );
			$share = self::transition_class( $default, $props['share'] ?? null ) ?? 'auto';
			if ( $format->scope & FormatContext::FALLBACK ) {
				$this->instructions |= self::NEED_VIEW_TRANSITIONS;
			}
		} else {
			$name  = $format->transition->name ?? 'auto';
			$share = $format->transition->share ?? 'none';
		}
		if ( $format->scope & ( FormatContext::EXIT | FormatContext::ENTER ) ) {
			$this->instructions |= self::NEED_VIEW_TRANSITIONS;
		}
		$exit  = $format->scope & FormatContext::EXIT ? $exit : 'none';
		$enter = $format->scope & FormatContext::ENTER ? $enter : 'none';
		$scope = $format->scope & ~( FormatContext::EXIT | FormatContext::ENTER | FormatContext::UPDATE );
		$scope = $scope | ( 'none' === $update ? 0 : FormatContext::UPDATE ) | ( 'none' === $enter ? 0 : FormatContext::APPEARING );

		if ( ! $this->is_string ) {
			$task->format = new FormatContext( $format->mode, $format->selected, $scope, new ViewTransition( $update, $enter, $exit, $share, $name, $auto_name ) );
		}
		$task->key_path = $key_path;
		if ( $is_named ) {
			$this->continue( $task, $props['children'] ?? null );
		} else {
			$tree       = $task->tree;
			$task->tree = new TreeContext( $tree, 1, 0 );
			$this->render( $task, $props['children'] ?? null );
			$task->tree = $tree;
		}
		$task->format   = $format;
		$task->key_path = $previous;
	}

	/** @param array<int|string, mixed> $props */
	private function suspense( Task $task, array $key_path, array $props ): void {
		$previous   = $task->key_path;
		$format     = $task->format;
		$outer      = $task->boundary;
		$preamble   = $task->preamble;
		$hoistables = $task->hoistables;
		$parent     = $task->segment;
		$stack      = $task->stack;
		$boundary   = new Boundary( ! $this->is_string && $format->mode < FormatContext::HTML, $props['wpDigest'] ?? null );

		$placeholder              = new Segment( strlen( $parent->html ), $boundary, $format );
		$parent->children[]       = $placeholder;
		$parent->last_pushed_text = false;

		$content                 = new Segment( 0, null, $format );
		$content->parent_flushed = true;

		// The content comes first, because there is no need for the fallback if it is ready.
		$task->boundary   = $boundary;
		$task->preamble   = $boundary->content_preamble;
		$task->hoistables = $boundary->content;
		$task->segment    = $content;
		$task->key_path   = $key_path;
		$task->format     = $format->content();
		try {
			$this->render( $task, $props['children'] ?? null );
			$this->finish_segment( $content, $boundary );
			self::queue_segment( $boundary, $content );
			if ( 0 === $boundary->pending_tasks && Boundary::PENDING === $boundary->status ) {
				$boundary->status = Boundary::COMPLETED;
				if ( ! $boundary->can_outline() ) {
					if ( 0 === $this->pending_root_tasks && $task->preamble ) {
						$this->prepare_head();
					}
					return;
				}
			}
		} catch ( \Throwable $error ) {
			$boundary->status = Boundary::CLIENT;
			$content->status  = $this->is_aborted ? Segment::ABORTED : Segment::ERRORED;
			$boundary->digest = $this->log( $this->is_aborted ? $this->error : $error, $task->stack );
		} finally {
			$task->boundary   = $outer;
			$task->preamble   = $preamble;
			$task->hoistables = $hoistables;
			$task->segment    = $parent;
			$task->key_path   = $previous;
			$task->format     = $format;
			$task->stack      = $stack;
		}

		$fallback      = $props['fallback'] ?? null;
		$this->ready[] = $this->add_task(
			new Task(
				$fallback,
				-1,
				$outer,
				$placeholder,
				$boundary->fallback_preamble,
				$boundary->fallback,
				$boundary,
				array( $key_path[0], 'Suspense Fallback', $key_path[2] ),
				$format->fallback( $this ),
				$task->context,
				$task->tree,
				self::stack( $fallback, array( 'Suspense Fallback', $stack[1] ?? null ) )
			)
		);
	}

	// Writing.

	/** Collects what is in `<head>`, unless a boundary around the document is not ready. */
	private function prepare_head(): void {
		if ( ! $this->root || null !== $this->head ) {
			return;
		}
		$size     = $this->size;
		$segments = array();
		$ready    = $this->collect_head( $this->root, $segments );
		if ( $ready || ( null !== $this->resources->preamble->head && null !== $this->resources->preamble->body ) ) {
			$this->head = $segments;
		} else {
			$this->size = $size;
		}
	}

	/** @param list<list<Segment>> $segments */
	private function collect_head( Segment $segment, array &$segments ): bool {
		$boundary = $segment->boundary;
		if ( $boundary ) {
			if ( ! $boundary->content_preamble ) {
				return true;
			}
			if ( Boundary::COMPLETED === $boundary->status ) {
				$this->resources->preamble->adopt( $boundary->content_preamble );
				$this->size += $boundary->size;
				$segment     = $boundary->completed_segments[0];
			} elseif ( Boundary::CLIENT === $boundary->status && Segment::COMPLETED === $segment->status ) {
				$this->resources->preamble->adopt( $boundary->fallback_preamble );
			} else {
				return false;
			}
		}
		if ( $segment->preamble ) {
			$segments[] = $segment->preamble;
		}
		$ready = true;
		foreach ( $segment->children as $child ) {
			$ready = $this->collect_head( $child, $segments ) && $ready;
		}
		return $ready;
	}

	private function try_flush(): void {
		if ( ! $this->write || $this->is_working ) {
			$this->flush_scheduled = false;
			return;
		}
		$write = $this->write;
		try {
			$this->flush();
		} catch ( \Throwable $error ) {
			$this->log( $error, null );
			$this->fail( $error );
		}
		$output       = $this->output;
		$this->output = '';
		if ( '' !== $output ) {
			$write( $output );
		}
	}

	private function flush(): void {
		$this->flush_scheduled = false;
		if ( 0 !== $this->pending_root_tasks || ( $this->root && null === $this->head ) ) {
			return;
		}
		if ( $this->root ) {
			$this->flush_shell();
		}
		$this->output .= $this->resources->take_late();
		foreach ( $this->failed_boundaries as $boundary ) {
			$this->flush_failed( $boundary );
		}
		$this->failed_boundaries = array();
		$this->flush_completed();

		$this->is_partial = true;
		// Writing one can add others.
		for ( $index = 0; $index < count( $this->partial_boundaries ); $index++ ) {
			$this->flushed = $this->partial_boundaries[ $index ]->size;
			$this->flush_segments( $this->partial_boundaries[ $index ] );
		}
		$this->partial_boundaries = array();
		$this->is_partial         = false;
		$this->flush_completed();

		if ( 0 === $this->pending_tasks && ! $this->failed_boundaries && ! $this->completed_boundaries ) {
			$this->output .= ( $this->has_body ? '</body>' : '' ) . ( $this->has_html ? '</html>' : '' );
			$this->status  = self::CLOSED;
			$this->write   = null;
		}
	}

	private function flush_shell(): void {
		$resources     = $this->resources;
		$preamble      = $resources->preamble;
		$has_head      = null !== $preamble->html || null !== $preamble->head;
		$this->flushed = $this->size;
		$this->output .= $preamble->html . ( $preamble->head ?? ( $has_head ? '<head>' : '' ) );
		$head          = $resources->take_head();
		if ( ! $has_head ) {
			$this->instructions |= self::SENT_SHELL_ID;
		}
		$this->write_head( $head );
		foreach ( $this->head as $segments ) {
			foreach ( $segments as $segment ) {
				$this->flush_segment( $segment, null );
			}
		}
		$this->output  .= ( $has_head ? '</head>' : '' ) . $preamble->body;
		$this->is_shell = true;
		$this->flush_segment( $this->root, null );
		$this->is_shell = false;
		$this->root     = null;
		if ( ( $this->pending_tasks || $this->failed_boundaries || $this->completed_boundaries ) && $this->first( self::SENT_SHELL_TIME ) ) {
			$this->output .= $resources->script . $resources->shell_id() . '>' . Runtime::SHELL_TIME . '</script>';
		}
		$this->write_head( $resources->take_bootstrap() );
	}

	private function write_head( string $html ): void {
		if ( null === $this->separate_head ) {
			$this->output .= $html;
		} else {
			$this->separate_head .= $html;
		}
	}

	/** Writes a segment with everything in it. */
	private function flush_subtree( Segment $segment, ?Hoistables $hoistables ): void {
		$segment->parent_flushed = true;
		if ( Segment::PENDING === $segment->status ) {
			$segment->id               = $this->next_segment_id++;
			$segment->last_pushed_text = false;
			$segment->text_embedded    = false;
			$this->output             .= "<template id=\"{$this->html_id( 'P', $segment->id )}\"></template>";
			return;
		}
		if ( Segment::ABORTED === $segment->status ) {
			return;
		}
		if ( Segment::COMPLETED !== $segment->status ) {
			throw new RenderError( 'Aborted, errored or already flushed boundaries should not be flushed again. This is a bug in React.' );
		}
		$segment->status = Segment::FLUSHED;
		$written         = 0;
		foreach ( $segment->children as $child ) {
			$this->output .= substr( $segment->html, $written, $child->index - $written );
			$written       = $child->index;
			$this->flush_segment( $child, $hoistables );
		}
		$this->output  .= $written ? substr( $segment->html, $written ) : $segment->html;
		$segment->html = '';
	}

	private function html_id( string $kind, int $id ): string {
		return Html::escape( $this->prefix ) . "$kind:" . dechex( $id );
	}

	private function flush_segment( Segment $segment, ?Hoistables $hoistables ): void {
		$boundary = $segment->boundary;
		if ( ! $boundary ) {
			$this->flush_subtree( $segment, $hoistables );
			return;
		}
		$segment->boundary        = null;
		$boundary->parent_flushed = true;
		if ( Boundary::CLIENT === $boundary->status ) {
			$digest        = $boundary->digest ?? $boundary->default_digest;
			$this->output .= $this->is_static ? '' : '<!--$!--><template' . ( null === $digest ? '' : ' data-dgst="' . Html::escape( $digest ) . '"' ) . '></template>';
			$this->flush_subtree( $segment, $hoistables );
		} elseif ( Boundary::COMPLETED !== $boundary->status ) {
			$boundary->root_segment_id = $this->next_segment_id++;
			if ( $boundary->completed_segments ) {
				$this->partial_boundaries[] = $boundary;
			}
			$this->output .= "<!--$?--><template id=\"{$this->html_id( 'B', $boundary->root_segment_id )}\"></template>";
			$hoistables?->adopt( $boundary->fallback );
			$this->flush_subtree( $segment, $hoistables );
		} elseif ( ! $this->is_partial && $boundary->can_outline() && ( $this->flushed + $boundary->size > $this->chunk_size || $boundary->content->has_images || ( ! $this->is_shell && $boundary->content->stylesheets ) ) ) {
			$boundary->root_segment_id    = $this->next_segment_id++;
			$this->completed_boundaries[] = $boundary;
			$this->output                .= "<!--$?--><template id=\"{$this->html_id( 'B', $boundary->root_segment_id )}\"></template>";
			$this->flush_subtree( $segment, $hoistables );
		} else {
			$this->flushed += $boundary->size;
			$hoistables?->adopt( $boundary->content );
			$this->output .= $this->is_static ? '' : '<!--$-->';
			$this->flush_segment( $boundary->completed_segments[0], $hoistables );
		}
		$this->output .= $this->is_static ? '' : '<!--/$-->';
	}

	private function flush_failed( Boundary $boundary ): void {
		$this->output .= $this->resources->script . '>' . ( $this->first( self::SENT_CLIENT_RENDER ) ? Runtime::CLIENT_RENDER . ';' : '' )
			. '$RX("' . $this->html_id( 'B', $boundary->root_segment_id ) . '"' . ( null === $boundary->digest ? '' : ',' . Resources::json( $boundary->digest ) ) . ')</script>';
	}

	private function flush_completed(): void {
		// Writing one can complete others, which follow in the same loop.
		for ( $index = 0; $index < count( $this->completed_boundaries ); $index++ ) {
			$this->flush_boundary( $this->completed_boundaries[ $index ] );
		}
		$this->completed_boundaries = array();
	}

	/** Writes the segments of a boundary that are ready, and the styles that they need. */
	private function flush_segments( Boundary $boundary ): void {
		$segments                     = $boundary->completed_segments;
		$boundary->completed_segments = array();
		foreach ( $segments as $segment ) {
			if ( Segment::FLUSHED === $segment->status ) {
				continue;
			}
			$is_root = -1 === $segment->id || $boundary->root_segment_id === $segment->id;
			if ( $is_root ) {
				$segment->id = $boundary->root_segment_id;
			}
			$id            = $segment->id;
			$container     = self::CONTAINERS[ $segment->context->mode ] ?? array( '<div hidden id="', '</div>' );
			$this->output .= "$container[0]{$this->html_id( 'S', $id )}\">";
			$this->flush_segment( $segment, $boundary->content );
			$this->output .= $container[1];
			if ( ! $is_root ) {
				$this->output .= $this->resources->script . '>' . ( $this->first( self::SENT_COMPLETE_SEGMENT ) ? Runtime::COMPLETE_SEGMENT : '$RS("' ) . $this->html_id( 'S', $id ) . '","' . $this->html_id( 'P', $id ) . '")</script>';
			}
		}
		$this->output .= $this->resources->take_styles( $boundary->content );
	}

	private function flush_boundary( Boundary $boundary ): void {
		$this->flushed = $boundary->size;
		$this->flush_segments( $boundary );
		$needs_styles  = $this->resources->take_needs_styles();
		$this->output .= $this->resources->script . '>';
		if ( $needs_styles && $this->first( self::SENT_CLIENT_RENDER ) ) {
			$this->output .= Runtime::CLIENT_RENDER;
		}
		if ( $this->first( self::SENT_COMPLETE_BOUNDARY ) ) {
			$this->output .= Runtime::COMPLETE_BOUNDARY;
		}
		if ( ( $this->instructions & self::NEED_VIEW_TRANSITIONS ) && $this->first( self::SENT_VIEW_TRANSITIONS ) ) {
			$this->output .= Runtime::VIEW_TRANSITIONS;
		}
		if ( $needs_styles ) {
			$this->output .= $this->first( self::SENT_STYLES ) ? Runtime::COMPLETE_BOUNDARY_WITH_STYLES : '$RR("';
		} else {
			$this->output .= '$RC("';
		}
		$this->output .= $this->html_id( 'B', $boundary->root_segment_id ) . '","' . $this->html_id( 'S', $boundary->root_segment_id ) . '"'
			. ( $needs_styles ? ',' . Resources::dependencies( $boundary->content ) : '' ) . ')</script>' . $this->resources->take_bootstrap();
	}
}
