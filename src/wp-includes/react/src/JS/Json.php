<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `JSON` */
final class Json {
	public const METHODS = array(
		'parse'     => 2,
		'stringify' => 3,
	);

	private const FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS;

	/** Writes a PHP value like `JSON.stringify()`. */
	public static function encode( mixed $value ): string {
		return is_string( $value ) ? self::quote( $value ) : json_encode( $value, self::FLAGS | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR );
	}

	public static function quote( string $value ): string {
		$json = json_encode( $value, self::FLAGS );
		if ( false !== $json ) {
			return $json;
		}
		return '"' . preg_replace_callback(
			'/\xED[\xA0-\xBF][\x80-\xBF]|(?:(?!\xED[\xA0-\xBF]).)+/s',
			static fn ( array $part ): string => 3 === strlen( $part[0] ) && "\xED" === $part[0][0] && $part[0][1] >= "\xA0"
				? sprintf( '\u%04x', unpack( 'n', Str::toUtf16( $part[0] ) )[1] )
				: substr( json_encode( $part[0], self::FLAGS | JSON_INVALID_UTF8_SUBSTITUTE ), 1, -1 ),
			$value
		) . '"';
	}

	public static function stringify( mixed $self, mixed $value = null, mixed $replacer = null, mixed $space = null ): ?string {
		$indent = '';
		if ( is_int( $space ) || is_float( $space ) ) {
			$indent = str_repeat( ' ', max( 0, min( 10, (int) $space ) ) );
		} elseif ( is_string( $space ) ) {
			$indent = Str::slice( $space, 0, 10 );
		}
		$allow = $replacer instanceof Arr ? array_map( Rt::str( ... ), $replacer->items() ) : null;
		return self::write( new Obj( array( '' => $value ) ), '', $value, $replacer instanceof Func ? $replacer : null, $allow, $indent, '', array() );
	}

	private static function write( Obj $holder, string $key, mixed $value, ?Func $replacer, ?array $allow, string $indent, string $margin, array $parents ): ?string {
		if ( $value instanceof Obj || $value instanceof BigInt ) {
			$to_json = Rt::get( $value, 'toJSON' );
			if ( $to_json instanceof Func ) {
				$value = ( $to_json->call )( $value, $key );
			}
		}
		if ( $replacer ) {
			$value = ( $replacer->call )( $holder, $key, $value );
		}
		if ( $value instanceof Boxed ) {
			$value = $value->value;
		}
		if ( is_string( $value ) ) {
			return self::quote( $value );
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return is_float( $value ) && ! is_finite( $value ) ? 'null' : Rt::str( $value );
		}
		if ( is_bool( $value ) || Nil::Null === $value ) {
			return Rt::str( $value );
		}
		if ( $value instanceof BigInt ) {
			Rt::fail( 'TypeError', 'Do not know how to serialize a BigInt' );
		}
		if ( ! $value instanceof Obj || $value instanceof Func ) {
			return null;
		}
		if ( in_array( $value, $parents, true ) ) {
			Rt::fail( 'TypeError', 'Converting circular structure to JSON' );
		}
		$parents[] = $value;
		$inner     = $margin . $indent;
		$parts     = array();
		if ( $value instanceof Arr ) {
			foreach ( $value->items() as $index => $item ) {
				$parts[] = self::write( $value, (string) $index, $item, $replacer, $allow, $indent, $inner, $parents ) ?? 'null';
			}
			[ $open, $close ] = array( '[', ']' );
		} else {
			foreach ( $allow ?? $value->keys() as $name ) {
				$item = self::write( $value, $name, $value->get( $name ), $replacer, $allow, $indent, $inner, $parents );
				if ( null !== $item ) {
					$parts[] = self::quote( $name ) . ( '' === $indent ? ':' : ': ' ) . $item;
				}
			}
			[ $open, $close ] = array( '{', '}' );
		}
		if ( ! $parts || '' === $indent ) {
			return $open . implode( ',', $parts ) . $close;
		}
		return "$open\n$inner" . implode( ",\n$inner", $parts ) . "\n$margin$close";
	}

	public static function parse( mixed $self, mixed $text = null, mixed $reviver = null ): mixed {
		$text = Rt::str( $text );
		try {
			$value = preg_match( '/-0(?![\d.])/', $text ) ? self::read( $text ) : self::convert( json_decode( $text, false, 512, JSON_THROW_ON_ERROR ) );
		} catch ( \JsonException $error ) {
			$value = in_array( $error->getCode(), array( JSON_ERROR_DEPTH, JSON_ERROR_INVALID_PROPERTY_NAME, JSON_ERROR_UTF16 ), true )
				? self::read( $text )
				: Rt::fail( 'SyntaxError', 'Unexpected token in JSON: ' . $error->getMessage() );
		}
		return $reviver instanceof Func ? self::revive( new Obj( array( '' => $value ) ), '', $reviver ) : $value;
	}

	private static function convert( mixed $value ): mixed {
		if ( is_array( $value ) ) {
			return new Arr( array_map( self::convert( ... ), $value ) );
		}
		if ( $value instanceof \stdClass ) {
			return new Obj( array_map( self::convert( ... ), (array) $value ) );
		}
		return null === $value ? Nil::Null : ( is_float( $value ) ? Rt::norm( $value ) : $value );
	}

	/** Reads text with something that `json_decode()` does not have, such as `-0` or one half of a character. */
	private static function read( string $text ): mixed {
		preg_match_all( '/\G[ \t\n\r]*+(?:([{}\[\],:]|true|false|null)|("(?:[^"\\\\\x00-\x1F]|\\\\(?:["\\\\\/bfnrt]|u[\da-fA-F]{4}))*+")|(-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?))[ \t\n\r]*+/', $text, $tokens, PREG_SET_ORDER );
		$fail  = static fn (): never => Rt::fail( 'SyntaxError', 'Unexpected token in JSON' );
		$index = 0;
		$next  = static function () use ( $tokens, &$index ): string {
			return trim( $tokens[ $index++ ][0] ?? '', " \t\n\r" );
		};
		$string = static fn ( string $token ): string => preg_replace_callback(
			'/(?:\\\\u[\da-fA-F]{4})+|\\\\(.)/',
			static fn ( array $match ): string => isset( $match[1] )
				? strtr( $match[1], 'bfnrt', "\x08\f\n\r\t" )
				: Str::fromUtf16( pack( 'H*', str_replace( '\\u', '', $match[0] ) ) ),
			substr( $token, 1, -1 )
		);
		$value  = static function ( string $token ) use ( &$value, $next, $string, $fail ): mixed {
			if ( '[' === $token || '{' === $token ) {
				$is_list = '[' === $token;
				$items   = array();
				$token   = $next();
				while ( ( $is_list ? ']' : '}' ) !== $token ) {
					if ( $items ) {
						$token = ',' === $token ? $next() : $fail();
					}
					if ( $is_list ) {
						$items[] = $value( $token );
					} else {
						$key           = '"' === ( $token[0] ?? '' ) && ':' === $next() ? Rt::key( $string( $token ) ) : $fail();
						$items[ $key ] = $value( $next() );
					}
					$token = $next();
				}
				return $is_list ? new Arr( $items ) : new Obj( $items );
			}
			return match ( true ) {
				'true' === $token => true,
				'false' === $token => false,
				'null' === $token => Nil::Null,
				'"' === ( $token[0] ?? '' ) => $string( $token ),
				is_numeric( $token ) => '-0' === $token ? -0.0 : Rt::norm( $token + 0 ),
				default => $fail(),
			};
		};
		$result = $value( $next() );
		return count( $tokens ) === $index && strlen( implode( '', array_column( $tokens, 0 ) ) ) === strlen( $text ) ? $result : $fail();
	}

	private static function revive( Obj $holder, string $key, Func $reviver ): mixed {
		$value = $holder->get( $key );
		if ( $value instanceof Obj ) {
			foreach ( $value->keys() as $name ) {
				$item = self::revive( $value, $name, $reviver );
				if ( null === $item ) {
					$value->delete( $name );
				} else {
					$value->set( $name, $item );
				}
			}
		}
		return ( $reviver->call )( $holder, $key, $value );
	}
}
