<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Nil, Obj, Rt};

use function is_array, substr;

/** `URL` */
final class UrlProto extends Type {
	public const LENGTH         = 1;
	public const TAG            = 'URL';
	public const METHODS        = array(
		'toJSON'   => 0,
		'toString' => 0,
	);
	public const GETTERS        = array( 'hash', 'host', 'hostname', 'href', 'origin', 'password', 'pathname', 'port', 'protocol', 'search', 'searchParams', 'username' );
	public const SETTERS        = array( 'hash', 'host', 'hostname', 'href', 'password', 'pathname', 'port', 'protocol', 'search', 'username' );
	public const STATIC_METHODS = array(
		'canParse' => 1,
		'parse'    => 1,
	);

	private static function read( array $arguments ): ?Address {
		self::need( $arguments, 1 );
		$url  = Rt::str( $arguments[0] );
		$base = null;
		if ( isset( $arguments[1] ) ) {
			$base = Address::parse( Rt::str( $arguments[1] ) );
			if ( ! $base ) {
				return null;
			}
		}
		return Address::parse( $url, $base );
	}

	public static function make( Obj $target, mixed ...$arguments ): Url {
		return new Url( self::read( $arguments ) ?? Rt::fail( 'TypeError', 'Invalid URL' ), Rt::targetPrototype( $target, 'URL' ) );
	}

	public static function canParse( mixed $self, mixed ...$arguments ): bool {
		return null !== self::read( $arguments );
	}

	public static function parse( mixed $self, mixed ...$arguments ): Url|Nil {
		$address = self::read( $arguments );
		return $address ? new Url( $address ) : Nil::Null;
	}

	public static function toString( Url $self ): string {
		return $self->address->href();
	}

	public static function toJSON( Url $self ): string {
		return $self->address->href();
	}

	public static function href( Url $self ): string {
		return $self->address->href();
	}

	public static function setHref( Url $self, mixed $value = null ): void {
		$address = Address::parse( Rt::str( $value ) ) ?? Rt::fail( 'TypeError', 'Invalid URL' );
		foreach ( get_object_vars( $address ) as $name => $part ) {
			$self->address->$name = $part;
		}
		$self->update();
	}

	public static function origin( Url $self ): string {
		return $self->address->origin();
	}

	public static function protocol( Url $self ): string {
		return $self->address->scheme . ':';
	}

	public static function setProtocol( Url $self, mixed $value = null ): void {
		$self->address->change( Rt::str( $value ) . ':', 'scheme start' );
	}

	public static function username( Url $self ): string {
		return $self->address->username;
	}

	public static function setUsername( Url $self, mixed $value = null ): void {
		$value = Rt::str( $value );
		if ( $self->address->host && 'file' !== $self->address->scheme ) {
			$self->address->username = Address::user( $value );
		}
	}

	public static function password( Url $self ): string {
		return $self->address->password;
	}

	public static function setPassword( Url $self, mixed $value = null ): void {
		$value = Rt::str( $value );
		if ( $self->address->host && 'file' !== $self->address->scheme ) {
			$self->address->password = Address::user( $value );
		}
	}

	public static function host( Url $self ): string {
		return $self->address->hostAndPort();
	}

	public static function setHost( Url $self, mixed $value = null ): void {
		$value = Rt::str( $value );
		if ( is_array( $self->address->path ) ) {
			$self->address->change( $value, 'host' );
		}
	}

	public static function hostname( Url $self ): string {
		return $self->address->host ?? '';
	}

	public static function setHostname( Url $self, mixed $value = null ): void {
		$value = Rt::str( $value );
		if ( is_array( $self->address->path ) ) {
			$self->address->change( $value, 'hostname' );
		}
	}

	public static function port( Url $self ): string {
		return (string) $self->address->port;
	}

	public static function setPort( Url $self, mixed $value = null ): void {
		$value = Rt::str( $value );
		if ( ! $self->address->host || 'file' === $self->address->scheme ) {
			return;
		}
		if ( '' === $value ) {
			$self->address->port = null;
		} else {
			$self->address->change( $value, 'port' );
		}
	}

	public static function pathname( Url $self ): string {
		return $self->address->pathname();
	}

	public static function setPathname( Url $self, mixed $value = null ): void {
		$value = Rt::str( $value );
		if ( is_array( $self->address->path ) ) {
			$self->address->path = array();
			$self->address->change( $value, 'path start' );
		}
	}

	public static function search( Url $self ): string {
		return ( $self->address->query ?? '' ) === '' ? '' : '?' . $self->address->query;
	}

	public static function setSearch( Url $self, mixed $value = null ): void {
		$value = Rt::str( $value );
		if ( '' === $value ) {
			$self->address->query = null;
		} else {
			$self->address->change( '?' === $value[0] ? substr( $value, 1 ) : $value, 'query' );
		}
		$self->update();
	}

	public static function searchParams( Url $self ): SearchParams {
		return $self->params();
	}

	public static function hash( Url $self ): string {
		return ( $self->address->fragment ?? '' ) === '' ? '' : '#' . $self->address->fragment;
	}

	public static function setHash( Url $self, mixed $value = null ): void {
		$value = Rt::str( $value );
		if ( '' === $value ) {
			$self->address->fragment = null;
		} else {
			$self->address->change( '#' === $value[0] ? substr( $value, 1 ) : $value, 'fragment' );
		}
	}
}
