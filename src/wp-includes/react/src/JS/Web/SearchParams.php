<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Obj, Realm, TextDecoderProto, TextEncoderProto};

use function explode, implode, str_replace;

/** A `URLSearchParams`. */
final class SearchParams extends Obj {
	/** @param list<array{0: string, 1: string}> $pairs */
	public function __construct( public array $pairs = array(), private readonly ?Url $url = null, ?Obj $proto = null ) {
		parent::__construct( array(), $proto ?? Realm::prototype( 'URLSearchParams' ) );
	}

	public function className(): string {
		return 'URLSearchParams';
	}

	/** @return list<array{0: string, 1: string}> */
	public static function parse( string $query ): array {
		$pairs = array();
		foreach ( explode( '&', TextEncoderProto::utf8( $query ) ) as $part ) {
			if ( '' !== $part ) {
				$pairs[] = array_map( static fn ( string $text ): string => TextDecoderProto::scrub( urldecode( $text ) ), explode( '=', $part, 2 ) + array( '', '' ) );
			}
		}
		return $pairs;
	}

	/** Replaces all parameters, also in the URL that they are from. */
	public function replace( array $pairs ): void {
		$this->pairs = array_values( $pairs );
		if ( $this->url ) {
			$query                     = $this->toText();
			$this->url->address->query = '' === $query ? null : $query;
		}
	}

	public function toText(): string {
		$encode = static fn ( string $text ): string => str_replace( '%2A', '*', urlencode( $text ) );
		return implode( '&', array_map( static fn ( array $pair ): string => $encode( $pair[0] ) . '=' . $encode( $pair[1] ), $this->pairs ) );
	}
}
