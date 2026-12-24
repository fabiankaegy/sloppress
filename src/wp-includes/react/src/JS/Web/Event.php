<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Accessor, Func, Obj, Realm, Web};

/** An `Event`. */
class Event extends Obj {
	public bool $is_initialized  = true;
	public bool $is_dispatching  = false;
	public bool $is_stopped      = false;
	public bool $is_stopped_now  = false;
	public bool $is_canceled     = false;
	public bool $is_passive      = false;
	public bool $is_trusted      = false;
	public ?Obj $target          = null;
	public ?Obj $current         = null;
	public readonly float $time;

	private static ?Accessor $trusted = null;

	/** @param array<string, mixed> $details What subclasses have. */
	public function __construct( public string $type, public bool $bubbles = false, public bool $cancelable = false, public readonly bool $composed = false, public array $details = array(), ?Obj $proto = null ) {
		parent::__construct( array(), $proto ?? Realm::prototype( 'Event' ) );
		$this->time = Web::now();
		// Every event has its own, so that no code can pretend that it is trusted.
		self::$trusted ??= new Accessor( new Func( static fn ( Event $self ): bool => $self->is_trusted, 'get isTrusted', is_arrow: true ) );
		$this->define( 'isTrusted', self::$trusted, self::NOT_CONFIGURABLE );
	}

	/** Creates an event of the platform. */
	public static function trusted( string $type, string $class_name = 'Event', array $details = array() ): self {
		$event             = new self( $type, details: $details, proto: Realm::prototype( $class_name ) );
		$event->is_trusted = true;
		return $event;
	}

	public function className(): string {
		return 'Event';
	}
}
