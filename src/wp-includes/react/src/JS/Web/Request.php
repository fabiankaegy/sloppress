<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Obj, Realm};

/** A `Request`. */
final class Request extends Obj {
	public string $method  = 'GET';
	public Headers $headers;
	public ?Body $body     = null;
	public AbortSignal $signal;

	/** @var array<string, string|bool> What the browser needs, and what decides about redirects. */
	public array $settings = array(
		'cache'          => 'default',
		'credentials'    => 'same-origin',
		'integrity'      => '',
		'keepalive'      => false,
		'mode'           => 'cors',
		'redirect'       => 'follow',
		'referrer'       => 'about:client',
		'referrerPolicy' => '',
	);

	public function __construct( public Address $address, ?Obj $proto = null ) {
		parent::__construct( array(), $proto ?? Realm::prototype( 'Request' ) );
		$this->headers = new Headers();
		$this->signal  = new AbortSignal();
	}

	public function className(): string {
		return 'Request';
	}
}
