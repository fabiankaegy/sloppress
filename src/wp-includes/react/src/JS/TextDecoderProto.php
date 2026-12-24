<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `TextDecoder` */
final class TextDecoderProto extends Builtin {
	public const METHODS = array( 'decode' => 0 );
	public const GETTERS = array( 'encoding', 'fatal', 'ignoreBOM' );
	public const TAG     = 'TextDecoder';

	/** The names that are not the same in PHP. */
	private const ENCODINGS = array(
		'utf-16le'     => 'UTF-16LE',
		'utf-16be'     => 'UTF-16BE',
		'windows-1252' => 'Windows-1252',
		'gbk'          => 'CP936',
		'gb18030'      => 'GB18030',
		'big5'         => 'BIG-5',
		'shift_jis'    => 'SJIS-win',
		'euc-kr'       => 'UHC',
	);

	private const ALIASES = array(
		'utf8'              => 'utf-8',
		'unicode-1-1-utf-8' => 'utf-8',
		'utf-16'            => 'utf-16le',
		'ucs-2'             => 'utf-16le',
		'ascii'             => 'windows-1252',
		'us-ascii'          => 'windows-1252',
		'latin1'            => 'windows-1252',
		'l1'                => 'windows-1252',
		'iso-8859-1'        => 'windows-1252',
		'iso8859-1'         => 'windows-1252',
		'cp1252'            => 'windows-1252',
		'iso-8859-9'        => 'windows-1254',
		'latin2'            => 'iso-8859-2',
		'cp1251'            => 'windows-1251',
		'gb2312'            => 'gbk',
		'sjis'              => 'shift_jis',
		'windows-31j'       => 'shift_jis',
		'ks_c_5601-1987'    => 'euc-kr',
	);

	public static function make( Obj $target, mixed $label = null, mixed $options = null ): TextDecoderObj {
		$name     = null === $label ? 'utf-8' : strtolower( trim( Rt::str( $label ), "\t\n\f\r " ) );
		$name     = self::ALIASES[ $name ] ?? $name;
		$encoding = self::ENCODINGS[ $name ] ?? $name;
		$is_known = isset( self::ENCODINGS[ $name ] ) || preg_match( '/^(utf-8|iso-8859-([2-8]|1[03-6])|windows-125[14]|koi8-[ru]|euc-jp|iso-2022-jp)$/D', $name );
		if ( ! $is_known ) {
			Rt::fail( 'RangeError', 'The "' . Rt::str( $label ) . '" encoding is not supported' );
		}
		$option = static fn ( string $key ): bool => $options instanceof Obj && Rt::truthy( $options->get( $key ) );
		return new TextDecoderObj( $name, $encoding, $option( 'fatal' ), $option( 'ignoreBOM' ), Rt::targetPrototype( $target, 'TextDecoder' ) );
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
		return self::toText( str_starts_with( $bytes, "\u{FEFF}" ) ? substr( $bytes, 3 ) : $bytes, 'UTF-8' );
	}

	private static function toText( string $bytes, string $encoding ): string {
		if ( mb_check_encoding( $bytes, 'UTF-8' ) && 'utf-8' === strtolower( $encoding ) ) {
			return $bytes;
		}
		$before = mb_substitute_character();
		mb_substitute_character( 0xFFFD );
		$text = mb_convert_encoding( $bytes, 'UTF-8', $encoding );
		mb_substitute_character( $before );
		return $text;
	}

	/** Returns how many bytes at the end are the start of a character. */
	private static function incomplete( string $bytes, string $encoding ): int {
		if ( str_starts_with( $encoding, 'UTF-16' ) ) {
			$odd  = strlen( $bytes ) % 2;
			$last = substr( $bytes, strlen( $bytes ) - $odd - 2, 2 );
			$high = 2 === strlen( $last ) ? ord( $last[ 'UTF-16LE' === $encoding ? 1 : 0 ] ) : 0;
			return $odd + ( 0xD8 === ( $high & 0xFC ) ? 2 : 0 );
		}
		if ( 'utf-8' === $encoding ) {
			return preg_match( '/(?:[\xC2-\xDF]|\xE0[\xA0-\xBF]?|[\xE1-\xEC\xEE\xEF][\x80-\xBF]?|\xED[\x80-\x9F]?|\xF0(?:[\x90-\xBF][\x80-\xBF]?)?|[\xF1-\xF3][\x80-\xBF]{0,2}|\xF4(?:[\x80-\x8F][\x80-\xBF]?)?)$/D', substr( $bytes, -3 ), $match ) ? strlen( $match[0] ) : 0;
		}
		return 0;
	}

	public static function decode( TextDecoderObj $self, mixed $input = null, mixed $options = null ): string {
		$bytes     = null === $input ? '' : BlobProto::bytesOf( $input ) ?? Rt::fail( 'TypeError', 'The input has to be an ArrayBuffer or a view of one' );
		$bytes     = $self->rest . $bytes;
		$is_stream = $options instanceof Obj && Rt::truthy( $options->get( 'stream' ) );
		$more      = $is_stream ? self::incomplete( $bytes, $self->encoding ) : 0;

		$self->rest = $more ? substr( $bytes, -$more ) : '';
		$bytes      = $more ? substr( $bytes, 0, -$more ) : $bytes;
		if ( $self->fatal && ! mb_check_encoding( $bytes, $self->encoding ) ) {
			$self->rest   = '';
			$self->is_new = true;
			Rt::fail( 'TypeError', "The encoded data was not valid for encoding $self->label" );
		}
		$text = self::toText( $bytes, $self->encoding );
		if ( $self->is_new && '' !== $text ) {
			$self->is_new = false;
			if ( ! $self->keeps_mark && str_starts_with( $text, "\u{FEFF}" ) && str_starts_with( $self->label, 'utf' ) ) {
				$text = substr( $text, 3 );
			}
		}
		if ( ! $is_stream ) {
			$self->is_new = true;
		}
		return $text;
	}
}
