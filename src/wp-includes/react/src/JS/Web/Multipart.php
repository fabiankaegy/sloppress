<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{File, FormData, Rt, TextDecoderProto, TextEncoderProto};

use function max, min, preg_match, preg_replace, str_starts_with, strlen, strpos, strtr, substr;

/** `FormData` as bytes. */
final class Multipart {
	public static function encode( FormData $form, string $boundary ): string {
		$lines = static fn ( string $text ): string => preg_replace( '/\r\n|\r|\n/', "\r\n", TextEncoderProto::utf8( $text ) );
		$name  = static fn ( string $text ): string => strtr(
			$text,
			array(
				"\n" => '%0A',
				"\r" => '%0D',
				'"'  => '%22',
			)
		);
		$body = '';
		foreach ( $form->entries as [ $key, $value ] ) {
			$body .= "--$boundary\r\nContent-Disposition: form-data; name=\"" . $name( $lines( $key ) ) . '"';
			$body .= $value instanceof File
				? '; filename="' . $name( TextEncoderProto::utf8( $value->name ?? 'blob' ) ) . "\"\r\nContent-Type: " . ( '' === $value->type ? 'application/octet-stream' : $value->type ) . "\r\n\r\n" . $value->content()
				: "\r\n\r\n" . $lines( Rt::str( $value ) );
			$body .= "\r\n";
		}
		return "$body--$boundary--\r\n";
	}

	/** Returns `null` if it is not correct. */
	public static function decode( string $body, string $boundary ): ?FormData {
		$entries = array();
		$offset  = 0;
		$size    = strlen( $body );
		while ( true ) {
			if ( ! str_starts_with( substr( $body, $offset, strlen( $boundary ) + 2 ), "--$boundary" ) ) {
				return null;
			}
			$offset += strlen( $boundary ) + 2;
			if ( '--' === substr( $body, $offset, 2 ) ) {
				return new FormData( $entries );
			}
			if ( "\r\n" !== substr( $body, $offset, 2 ) ) {
				return null;
			}
			$offset += 2;
			$start   = strpos( $body, "\r\n\r\n", $offset );
			if ( false === $start ) {
				return null;
			}
			$headers = substr( $body, $offset, $start - $offset );
			$end     = strpos( $body, "\r\n--$boundary", min( $size, $start + 2 ) );
			if ( false === $end || ! preg_match( '/^content-disposition:[\t ]*form-data;[\t ]*name="([^"]*)"(?:;[\t ]*filename="([^"]*)")?/mi', $headers, $match, PREG_UNMATCHED_AS_NULL ) ) {
				return null;
			}
			$text    = static fn ( string $value ): string => TextDecoderProto::scrub( str_ireplace( array( '%0A', '%0D', '%22' ), array( "\n", "\r", '"' ), $value ) );
			$content = substr( $body, $start + 4, max( 0, $end - $start - 4 ) );
			$type    = preg_match( '/^content-type:[\t ]*([^\r]*)/mi', $headers, $found ) ? rtrim( $found[1] ) : 'text/plain';

			$entries[] = array( $text( $match[1] ), null === ( $match[2] ?? null ) ? TextDecoderProto::scrub( $content ) : new File( null, $type, $text( $match[2] ), $content ) );
			$offset    = $end + 2;
		}
	}
}
