<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use function explode, preg_match, preg_replace, trim;

/** A type such as `text/html; charset=utf-8`, https://mimesniff.spec.whatwg.org. */
final class Mime {
	private const TOKEN = '[!#$%&\'*+\-.^_`|~\da-zA-Z]+';

	/** @param array<string, string> $parameters */
	private function __construct( public readonly string $name, public readonly array $parameters ) {}

	public static function parse( string $text ): ?self {
		$parts = explode( ';', trim( $text, "\t\n\r " ), 2 );
		if ( ! preg_match( '{^' . self::TOKEN . '/' . self::TOKEN . '$}D', rtrim( $parts[0], "\t\n\r " ) ) ) {
			return null;
		}
		$parameters = array();
		preg_match_all( '/[\t\n\r ]*([^;=]*)(?:=(?:"((?:[^"\\\\]|\\\\.)*)"?[^;]*|([^;]*)))?(?:;|$)/s', $parts[1] ?? '', $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL );
		foreach ( $matches as [ , $name, $quoted, $value ] ) {
			$name  = strtolower( (string) $name );
			$value = null !== $quoted ? preg_replace( '/\\\\(.)/s', '$1', $quoted ) : rtrim( (string) $value, "\t\n\r " );
			if ( ( '' !== $value || null !== $quoted ) && ! isset( $parameters[ $name ] ) && preg_match( '/^' . self::TOKEN . '$/D', $name ) && preg_match( '/^[\t\x20-\x7E\x{80}-\x{FF}]*$/uD', $value ) ) {
				$parameters[ $name ] = $value;
			}
		}
		return new self( strtolower( rtrim( $parts[0], "\t\n\r " ) ), $parameters );
	}

	/** Returns the type of a header with all its values, or `null`. */
	public static function of( Headers $headers ): ?self {
		$type = null;
		foreach ( $headers->entries as [ $name, $value ] ) {
			if ( 'content-type' !== $name ) {
				continue;
			}
			// Commas separate several types, but not in quotes.
			preg_match_all( '/(?:[^,"]|"(?:[^"\\\\]|\\\\.)*"?)+/s', $value, $values );
			foreach ( $values[0] as $item ) {
				$next = self::parse( $item );
				if ( ! $next || '*/*' === $next->name ) {
					continue;
				}
				$charset = $type && $type->name === $next->name ? $type->parameters['charset'] ?? null : null;
				$type    = null !== $charset && ! isset( $next->parameters['charset'] ) ? new self( $next->name, $next->parameters + array( 'charset' => $charset ) ) : $next;
			}
		}
		return $type;
	}

	public function __toString(): string {
		$text = $this->name;
		foreach ( $this->parameters as $name => $value ) {
			$text .= ";$name=" . ( preg_match( '/^' . self::TOKEN . '$/D', $value ) ? $value : '"' . addcslashes( $value, '"\\' ) . '"' );
		}
		return $text;
	}
}
