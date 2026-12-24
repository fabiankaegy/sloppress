<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function count, implode, in_array, is_array, is_bool, is_float, is_int, is_numeric, is_string, max, min, preg_match, sprintf, str_replace, strlen, strtr, substr, trim;

/** `JSON` */
final class Json {
	public const METHODS = array(
		'isRawJSON' => 1,
		'parse'     => 2,
		'rawJSON'   => 1,
		'stringify' => 3,
	);

	/** @var \WeakMap<Obj, true>|null What `rawJSON()` created. */
	private static ?\WeakMap $raw = null;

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
		$space  = $space instanceof Boxed ? Rt::primitive( $space ) : $space;
		if ( is_int( $space ) || is_float( $space ) ) {
			$indent = str_repeat( ' ', max( 0, min( 10, Rt::int( $space ) ) ) );
		} elseif ( is_string( $space ) ) {
			$indent = Str::slice( $space, 0, 10 );
		}
		$allow = $replacer instanceof Arr ? self::names( $replacer->items() ) : null;
		return self::write( new Obj( array( '' => $value ) ), '', $value, $replacer instanceof Func ? $replacer : null, $allow, $indent, '', array() );
	}

	/** Returns the names in a list of properties. Everything but text and numbers is ignored. */
	private static function names( array $items ): array {
		$names = array_filter( $items, static fn ( mixed $item ): bool => in_array( Rt::typeof( $item instanceof Boxed ? $item->value : $item ), array( 'string', 'number' ), true ) );
		return array_values( array_unique( array_map( Rt::str( ... ), $names ) ) );
	}

	/** Creates a value that `stringify()` writes as it is, such as a number with more digits than a float has. */
	public static function rawJSON( mixed $self, mixed $text = null ): Obj {
		$text = Rt::str( $text );
		if ( ! preg_match( '/^[^\t\n\r [{](?:.*[^\t\n\r ])?$/Ds', $text ) ) {
			Rt::fail( 'SyntaxError', 'Invalid value for JSON.rawJSON' );
		}
		self::parse( null, $text );
		$raw = new Obj( array( 'rawJSON' => $text ) );
		$raw->proto = null;
		self::$raw ??= new \WeakMap();
		self::$raw[ $raw ] = true;
		return ObjectApi::freeze( null, $raw );
	}

	public static function isRawJSON( mixed $self, mixed $value = null ): bool {
		return $value instanceof Obj && isset( self::$raw[ $value ] );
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
		if ( self::$raw && isset( self::$raw[ $value ] ) ) {
			return $value->props['rawJSON'];
		}
		if ( in_array( $value, $parents, true ) ) {
			Rt::fail( 'TypeError', 'Converting circular structure to JSON' );
		}
		$parents[] = $value;
		$inner     = $margin . $indent;
		$parts     = array();
		if ( ArrayProto::isArray( null, $value ) ) {
			foreach ( Rt::arrayLike( $value ) as $index => $item ) {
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
		if ( $reviver instanceof Func ) {
			$sources = new \WeakMap();
			$value   = self::read( $text, $sources );
			$root    = new Obj( array( '' => $value ) );

			$sources[ $root ] = array( '' => array( $value, trim( $text, " \t\n\r" ) ) );
			return self::revive( $root, '', $reviver, $sources );
		}
		try {
			return preg_match( '/-0(?![\d.])/', $text ) ? self::read( $text ) : self::convert( json_decode( $text, false, 512, JSON_THROW_ON_ERROR ) );
		} catch ( \JsonException $error ) {
			return in_array( $error->getCode(), array( JSON_ERROR_DEPTH, JSON_ERROR_INVALID_PROPERTY_NAME, JSON_ERROR_UTF16 ), true )
				? self::read( $text )
				: Rt::fail( 'SyntaxError', 'Unexpected token in JSON: ' . $error->getMessage() );
		}
	}

	private static function convert( mixed $value ): mixed {
		if ( is_array( $value ) ) {
			return new Arr( array_map( self::convert( ... ), $value ) );
		}
		if ( $value instanceof \stdClass ) {
			return new Obj( array_map( self::convert( ... ), (array) $value ) );
		}
		return null === $value ? Nil::Null : ( is_int( $value ) || is_float( $value ) ? Rt::norm( $value ) : $value );
	}

	/**
	 * Reads text with something that `json_decode()` does not have, such as `-0` or one half of a character.
	 *
	 * @param \WeakMap<Obj, array<array{mixed, string}>>|null $sources Gets the values in every object, and their text.
	 */
	private static function read( string $text, ?\WeakMap $sources = null ): mixed {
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
		$value  = static function ( string $token ) use ( &$value, $next, $string, $fail, $sources ): mixed {
			if ( '[' === $token || '{' === $token ) {
				$is_list = '[' === $token;
				$items   = array();
				$texts   = array();
				$token   = $next();
				while ( ( $is_list ? ']' : '}' ) !== $token ) {
					if ( $items ) {
						$token = ',' === $token ? $next() : $fail();
					}
					if ( $is_list ) {
						$texts[] = $token;
						$items[] = $value( $token );
					} else {
						$key           = '"' === ( $token[0] ?? '' ) && ':' === $next() ? Rt::key( $string( $token ) ) : $fail();
						$texts[ $key ] = $next();
						$items[ $key ] = $value( $texts[ $key ] );
					}
					$token = $next();
				}
				$object = $is_list ? new Arr( $items ) : new Obj( $items );
				if ( $sources ) {
					$sources[ $object ] = array_combine( array_keys( $items ), array_map( null, $items, $texts ) );
				}
				return $object;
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

	private static function revive( Obj $holder, string $key, Func $reviver, \WeakMap $sources ): mixed {
		$value = $holder->get( $key );
		if ( $value instanceof Obj ) {
			foreach ( $value->keys() as $name ) {
				$item = self::revive( $value, $name, $reviver, $sources );
				if ( null === $item ) {
					$value->delete( $name );
				} else {
					$value->set( $name, $item );
				}
			}
		}
		$context = new Obj();
		$source  = $sources[ $holder ][ $key ] ?? null;
		if ( $source && ! $value instanceof Obj && Rt::is( $source[0], $value ) ) {
			$context->set( 'source', $source[1] );
		}
		return ( $reviver->call )( $holder, $key, $value, $context );
	}
}
