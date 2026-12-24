<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Obj, Realm};

/** A `URL`. */
final class Url extends Obj {
	private ?SearchParams $params = null;

	public function __construct( public readonly Address $address, ?Obj $proto = null ) {
		parent::__construct( array(), $proto ?? Realm::prototype( 'URL' ) );
	}

	public function className(): string {
		return 'URL';
	}

	/** Returns the parameters, which change together with the URL. */
	public function params(): SearchParams {
		return $this->params ??= new SearchParams( SearchParams::parse( $this->address->query ?? '' ), $this );
	}

	/** Reads the parameters again after a change of the URL. */
	public function update(): void {
		if ( $this->params ) {
			$this->params->pairs = SearchParams::parse( $this->address->query ?? '' );
		}
	}
}
