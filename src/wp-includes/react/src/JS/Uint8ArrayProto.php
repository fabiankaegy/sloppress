<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function in_array, is_string, min, str_contains, strlen, strtr, substr;

/** `Uint8Array`, which also has methods for Base64 and hexadecimal text. */
final class Uint8ArrayProto extends TypedArrayType {
	public const METHODS        = array(
		'setFromBase64' => 1,
		'setFromHex'    => 1,
		'toBase64'      => 0,
		'toHex'         => 0,
	);
	public const STATIC_METHODS = array(
		'fromBase64' => 1,
		'fromHex'    => 1,
	);

	private static function self( mixed $self ): TypedArray {
		return $self instanceof TypedArray && 'Uint8' === $self->type ? $self : Rt::fail( 'TypeError', 'this is not a Uint8Array' );
	}

	/** Reads an option, which has to be one of some strings. The first one is the default. */
	private static function option( mixed $options, string $name, string ...$values ): string {
		$value = null === $options ? null : $options->get( $name );
		return null === $value ? $values[0] : ( in_array( $value, $values, true ) ? $value : Rt::fail( 'TypeError', "Invalid value for the option \"$name\"" ) );
	}

	private static function options( mixed $options ): ?Obj {
		return null === $options || $options instanceof Obj ? $options : Rt::fail( 'TypeError', 'The options have to be an object' );
	}

	public static function toBase64( mixed $self, mixed $options = null ): string {
		$self    = self::self( $self );
		$options = self::options( $options );
		$is_url  = 'base64url' === self::option( $options, 'alphabet', 'base64', 'base64url' );
		$is_bare = Rt::truthy( $options?->get( 'omitPadding' ) );
		$text    = base64_encode( $self->validate()->bytes() );
		$text    = $is_url ? strtr( $text, '+/', '-_' ) : $text;
		return $is_bare ? rtrim( $text, '=' ) : $text;
	}

	public static function toHex( mixed $self ): string {
		return bin2hex( self::self( $self )->validate()->bytes() );
	}

	private static function text( mixed $value ): string {
		return is_string( $value ) ? $value : Rt::fail( 'TypeError', 'The input has to be a string' );
	}

	public static function fromBase64( mixed $self, mixed $text = null, mixed $options = null ): TypedArray {
		[ , $bytes, $error ] = self::decodeBase64( self::text( $text ), self::options( $options ) );
		return $error ? throw $error : TypedArray::of( 'Uint8', $bytes );
	}

	public static function fromHex( mixed $self, mixed $text = null ): TypedArray {
		[ , $bytes, $error ] = self::decodeHex( self::text( $text ) );
		return $error ? throw $error : TypedArray::of( 'Uint8', $bytes );
	}

	public static function setFromBase64( mixed $self, mixed $text = null, mixed $options = null ): Obj {
		$self = self::self( $self );
		return self::fill( $self, self::decodeBase64( self::text( $text ), self::options( $options ), $self ) );
	}

	public static function setFromHex( mixed $self, mixed $text = null ): Obj {
		$self = self::self( $self );
		return self::fill( $self, self::decodeHex( self::text( $text ), $self->validate()->length() ) );
	}

	/** @param array{0: int, 1: string, 2: ?JsThrow} $decoded */
	private static function fill( TypedArray $self, array $decoded ): Obj {
		[ $read, $bytes, $error ] = $decoded;
		// Also what comes before an error.
		$self->write( 0, $bytes );
		return $error ? throw $error : new Obj(
			array(
				'read'    => $read,
				'written' => strlen( $bytes ),
			)
		);
	}

	private static function error( string $message ): JsThrow {
		return new JsThrow( Err::create( 'SyntaxError', $message ) );
	}

	/** @return array{0: int, 1: string, 2: ?JsThrow} How much of the text it read, the bytes, and what is wrong. */
	private static function decodeHex( string $text, int $limit = PHP_INT_MAX ): array {
		if ( Str::length( $text ) % 2 ) {
			return array( 0, '', self::error( 'The text has to have an even number of characters' ) );
		}
		$valid = strspn( $text, '0123456789abcdefABCDEF' );
		$count = min( $limit, intdiv( $valid, 2 ) );
		$error = $count < $limit && $valid < strlen( $text ) ? self::error( 'The text has characters that are not hexadecimal' ) : null;
		return array( 2 * $count, hex2bin( substr( $text, 0, 2 * $count ) ), $error );
	}

	/** @return array{0: int, 1: string, 2: ?JsThrow} How much of the text it read, the bytes, and what is wrong. */
	private static function decodeBase64( string $text, ?Obj $options, ?TypedArray $target = null ): array {
		$is_url = 'base64url' === self::option( $options, 'alphabet', 'base64', 'base64url' );
		$last   = self::option( $options, 'lastChunkHandling', 'loose', 'strict', 'stop-before-partial' );
		$limit  = $target ? $target->validate()->length() : PHP_INT_MAX;
		if ( 0 === $limit ) {
			return array( 0, '', null );
		}
		$chars   = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789' . ( $is_url ? '-_' : '+/' );
		$convert = static fn ( string $chunk ): string => base64_decode( strtr( $chunk, '-_', '+/' ) );
		$end     = strlen( $text );

		// Almost always, this is everything apart from the last characters.
		$read  = strspn( $text, $chars );
		$read  = min( $read - $read % 4, 4 * intdiv( $limit, 3 ) );
		$bytes = $convert( substr( $text, 0, $read ) );
		$index = $read;
		$chunk = '';
		$skip  = static function () use ( $text, &$index ): void {
			$index += strspn( $text, "\t\n\f\r ", $index );
		};
		while ( strlen( $bytes ) < $limit ) {
			$count = strlen( $chunk );
			$skip();
			if ( $index === $end ) {
				if ( $count && 'stop-before-partial' === $last ) {
					break;
				}
				if ( 1 === $count || ( $count && 'strict' === $last ) ) {
					return array( $read, $bytes, self::error( 'The last characters are not complete' ) );
				}
				return array( $end, $bytes . $convert( $chunk ), null );
			}
			$char = $text[ $index++ ];
			if ( '=' === $char ) {
				$skip();
				if ( 2 === $count && $index === $end && 'stop-before-partial' === $last ) {
					break;
				}
				if ( 2 === $count && '=' === ( $text[ $index ] ?? '' ) ) {
					++$index;
					$skip();
				} elseif ( 3 !== $count ) {
					return array( $read, $bytes, self::error( 'The padding is wrong' ) );
				}
				$rest = $convert( $chunk );
				if ( $index < $end || ( 'strict' === $last && rtrim( base64_encode( $rest ), '=' ) !== strtr( $chunk, '-_', '+/' ) ) ) {
					return array( $read, $bytes, self::error( 'There is something after the last characters' ) );
				}
				return array( $end, $bytes . $rest, null );
			}
			if ( ! str_contains( $chars, $char ) ) {
				return array( $read, $bytes, self::error( 'The text has characters that are not Base64' ) );
			}
			if ( $count > 1 && $limit - strlen( $bytes ) === $count - 1 ) {
				break;
			}
			$chunk .= $char;
			if ( 4 === strlen( $chunk ) ) {
				$bytes .= $convert( $chunk );
				$chunk  = '';
				$read   = $index;
			}
		}
		return array( $read, $bytes, null );
	}
}
