<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function chr, explode, implode, in_array, is_array, preg_match, str_contains, str_starts_with, strlen, strtr, substr, trim;

/** `TextDecoder` */
final class TextDecoderProto extends Web\Type {
	public const METHODS = array( 'decode' => 0 );
	public const GETTERS = array( 'encoding', 'fatal', 'ignoreBOM' );
	public const TAG     = 'TextDecoder';

	/** The names that encodings with several bytes have in PHP. */
	private const ENCODINGS = array(
		'utf-8'       => 'UTF-8',
		'utf-16le'    => 'UTF-16LE',
		'utf-16be'    => 'UTF-16BE',
		'gbk'         => 'GB18030-2022',
		'gb18030'     => 'GB18030-2022',
		'big5'        => 'CP950',
		'shift_jis'   => 'SJIS-win',
		'euc-kr'      => 'UHC',
		'euc-jp'      => 'eucJP-win',
		'iso-2022-jp' => 'ISO-2022-JP',
	);

	/** The start of a character with several bytes, whose end is in the next part. */
	private const INCOMPLETE = array(
		'utf-8'     => '/(?:[\xC2-\xDF]|\xE0[\xA0-\xBF]?|[\xE1-\xEC\xEE\xEF][\x80-\xBF]?|\xED[\x80-\x9F]?|\xF0(?:[\x90-\xBF][\x80-\xBF]?)?|[\xF1-\xF3][\x80-\xBF]{0,2}|\xF4(?:[\x80-\x8F][\x80-\xBF]?)?)$/D',
		'utf-16le'  => '/^(?:.[^\xD8-\xDB]|.[\xD8-\xDB](?=..))*+\K(?:.[\xD8-\xDB].?|.)$/sD',
		'utf-16be'  => '/^(?:[^\xD8-\xDB].|[\xD8-\xDB].(?=..))*+\K(?:[\xD8-\xDB]..?|.)$/sD',
		'gbk'       => '/^(?:[\x00-\x80\xFF]|(?:[\x81-\xFE][^\x30-\x39])++|[\x81-\xFE](?:[\x30-\x39](?:[\x81-\xFE][\x30-\x39]|(?=[^\x81-\xFE])|[\x81-\xFE](?=[^\x30-\x39]))))*+\K[\x81-\xFE](?:[\x30-\x39][\x81-\xFE]?)?$/sD',
		'big5'      => '/^(?:[\x00-\x80\xFF]|[\x81-\xFE].)*+\K[\x81-\xFE]$/sD',
		'shift_jis' => '/^(?:[\x00-\x80\xA0-\xDF\xFD-\xFF]|[\x81-\x9F\xE0-\xFC].)*+\K[\x81-\x9F\xE0-\xFC]$/sD',
		'euc-kr'    => '/^(?:[\x00-\x80\xFF]|[\x81-\xFE].)*+\K[\x81-\xFE]$/sD',
		'euc-jp'    => '/^(?:[\x00-\x8D\x90-\xA0\xFF]|\x8F[\xA1-\xFE].|[\x8E\xA1-\xFE].)*+\K(?:\x8F[\xA1-\xFE]?|[\x8E\xA1-\xFE])$/sD',
	);

	public static function make( Obj $target, mixed $label = null, mixed $options = null ): TextDecoderObj {
		$name     = null === $label ? 'utf-8' : strtolower( trim( Rt::str( $label ), "\t\n\f\r " ) );
		$encoding = 'utf-8' === $name ? 'UTF-8' : null;
		if ( ! $encoding ) {
			$data = require __DIR__ . '/Web/encodings.php';
			$name = array_find_key( $data['labels'], static fn ( string $labels ): bool => in_array( $name, explode( ' ', $labels ), true ) );
			if ( null === $name || 'replacement' === $name ) {
				Rt::fail( 'RangeError', 'The "' . Rt::str( $label ) . '" encoding is not supported' );
			}
			$encoding = self::ENCODINGS[ $name ] ?? self::table( mb_str_split( $data['tables'][ 'iso-8859-8-i' === $name ? 'iso-8859-8' : $name ] ?? implode( '', array_map( mb_chr( ... ), range( 0xF780, 0xF7FF ) ) ) ) );
		}
		$options = self::options( $options );
		return new TextDecoderObj( $name, $encoding, self::flag( $options, 'fatal' ), self::flag( $options, 'ignoreBOM' ), Rt::targetPrototype( $target, 'TextDecoder' ) );
	}

	/** @param list<string> $characters */
	private static function table( array $characters ): array {
		return array_combine( array_map( chr( ... ), range( 0x80, 0xFF ) ), $characters );
	}

	public static function encoding( TextDecoderObj $self ): string {
		return $self->label;
	}

	public static function fatal( TextDecoderObj $self ): bool {
		return $self->fatal;
	}

	public static function ignoreBOM( TextDecoderObj $self ): bool {
		return $self->keeps_mark;
	}

	/** Decodes a complete text, without the mark at its start. */
	public static function decodeUtf8( string $bytes ): string {
		return self::scrub( str_starts_with( $bytes, "\u{FEFF}" ) ? substr( $bytes, 3 ) : $bytes );
	}

	/** Returns the bytes as text. Replaces what is wrong. */
	public static function scrub( string $bytes ): string {
		return mb_check_encoding( $bytes, 'UTF-8' ) ? $bytes : self::toText( $bytes, 'UTF-8' );
	}

	/** @param array<string, string>|string $encoding */
	private static function toText( string $bytes, array|string $encoding ): string {
		if ( is_array( $encoding ) ) {
			return strtr( $bytes, $encoding );
		}
		$before = mb_substitute_character();
		mb_substitute_character( 0xFFFD );
		$text = mb_convert_encoding( $bytes, 'UTF-8', $encoding );
		mb_substitute_character( $before );
		return $text;
	}

	private static function isValid( string $bytes, array|string $encoding ): bool {
		return is_array( $encoding ) ? ! array_filter( count_chars( $bytes, 1 ), static fn ( int $byte ): bool => $byte > 127 && "\u{FFFD}" === $encoding[ chr( $byte ) ], ARRAY_FILTER_USE_KEY ) : mb_check_encoding( $bytes, $encoding );
	}

	/** Returns how many bytes at the end are the start of a character. */
	private static function incomplete( string $bytes, string $label ): int {
		$pattern = self::INCOMPLETE[ 'gb18030' === $label ? 'gbk' : $label ] ?? null;
		return $pattern && preg_match( $pattern, 'utf-8' === $label ? substr( $bytes, -3 ) : $bytes, $match ) ? strlen( $match[0] ) : 0;
	}

	public static function decode( TextDecoderObj $self, mixed $input = null, mixed $options = null ): string {
		$is_gbk    = 'gbk' === $self->label || 'gb18030' === $self->label;
		$is_stream = self::flag( self::options( $options ), 'stream' );
		$bytes     = null === $input ? '' : ( $input instanceof File ? null : BlobProto::bytesOf( $input ) ) ?? Rt::fail( 'TypeError', 'The input has to be an ArrayBuffer or a view of one' );
		$bytes     = $self->rest . $bytes;
		$more      = $is_stream ? self::incomplete( $bytes, $self->label ) : 0;

		$self->rest = $more ? substr( $bytes, -$more ) : '';
		$bytes      = $more ? substr( $bytes, 0, -$more ) : $bytes;
		if ( $is_gbk && str_contains( $bytes, "\x80" ) ) {
			// Only browsers know this byte. It is an old euro sign, if it does not belong to another character.
			$bytes = preg_replace_callback( '/[\x81-\xFE](?:[\x30-\x39][\x81-\xFE][\x30-\x39]|.)?|\x80/s', static fn ( array $character ): string => "\x80" === $character[0] ? "\xA2\xE3" : $character[0], $bytes );
		}
		if ( $self->fatal && ! self::isValid( $bytes, $self->encoding ) ) {
			$self->rest   = '';
			$self->is_new = true;
			Rt::fail( 'TypeError', "The encoded data was not valid for encoding $self->label" );
		}
		$text = 'utf-8' === $self->label ? self::scrub( $bytes ) : self::toText( $bytes, $self->encoding );
		if ( $self->is_new && '' !== $text ) {
			$self->is_new = false;
			if ( ! $self->keeps_mark && str_starts_with( $self->label, 'utf' ) && str_starts_with( $text, "\u{FEFF}" ) ) {
				$text = substr( $text, 3 );
			}
		}
		if ( ! $is_stream ) {
			$self->is_new = true;
		}
		return $text;
	}
}
