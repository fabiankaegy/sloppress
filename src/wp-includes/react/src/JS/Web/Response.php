<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Obj, Promise, Realm};

/** A `Response`. */
final class Response extends Obj {
	public Headers $headers;
	public ?Body $body        = null;
	public string $type       = 'default';
	public string $url        = '';
	public bool $is_redirected = false;

	public function __construct( public int $status = 200, public string $reason = '', ?Obj $proto = null ) {
		parent::__construct( array(), $proto ?? Realm::prototype( 'Response' ) );
		$this->headers = new Headers();
	}

	/**
	 * Returns what PHP code gets.
	 *
	 * @return array{ok: bool, status: int, statusText: string, url: string, redirected: bool, headers: array<string, string>, text: \Closure(): Promise, json: \Closure(): Promise}
	 */
	public function toPhp(): array {
		$headers = array();
		foreach ( $this->headers->entries as [ $name, $value ] ) {
			$headers[ $name ] = isset( $headers[ $name ] ) ? "$headers[$name], $value" : $value;
		}
		return array(
			'ok'         => ResponseProto::ok( $this ),
			'status'     => $this->status,
			'statusText' => $this->reason,
			'url'        => $this->url,
			'redirected' => $this->is_redirected,
			'headers'    => $headers,
			'text'       => fn (): Promise => ResponseProto::text( $this ),
			'json'       => fn (): Promise => ResponseProto::json( $this ),
		);
	}

	public function className(): string {
		return 'Response';
	}
}
