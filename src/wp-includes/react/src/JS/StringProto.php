<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use WordPress\React\JS\Intl\{CollatorProto, Service};

use function array_key_exists, array_slice, count, explode, implode, in_array, is_int, is_nan, is_string, max, min, ord, preg_replace, str_contains, str_ends_with, str_replace, str_starts_with, strlen, strpos, substr;

/** `String` */
final class StringProto extends Builtin {
	public const LENGTH         = 1;
	public const STATIC_METHODS = array(
		'fromCharCode'  => 1,
		'fromCodePoint' => 1,
		'raw'           => 1,
	);
	public const METHODS        = array(
		'anchor'            => 1,
		'big'               => 0,
		'blink'             => 0,
		'bold'              => 0,
		'fixed'             => 0,
		'fontcolor'         => 1,
		'fontsize'          => 1,
		'italics'           => 0,
		'link'              => 1,
		'small'             => 0,
		'strike'            => 0,
		'sub'               => 0,
		'sup'               => 0,
		'at'                => 1,
		'charAt'            => 1,
		'charCodeAt'        => 1,
		'codePointAt'       => 1,
		'concat'            => 1,
		'endsWith'          => 1,
		'includes'          => 1,
		'indexOf'           => 1,
		'isWellFormed'      => 0,
		'lastIndexOf'       => 1,
		'localeCompare'     => 1,
		'match'             => 1,
		'matchAll'          => 1,
		'normalize'         => 0,
		'padEnd'            => 1,
		'padStart'          => 1,
		'repeat'            => 1,
		'replace'           => 2,
		'replaceAll'        => 2,
		'search'            => 1,
		'slice'             => 2,
		'split'             => 2,
		'startsWith'        => 1,
		'substr'            => 2,
		'substring'         => 2,
		'toLocaleLowerCase' => 0,
		'toLocaleUpperCase' => 0,
		'toLowerCase'       => 0,
		'toString'          => 0,
		'toUpperCase'       => 0,
		'toWellFormed'      => 0,
		'trim'              => 0,
		'trimEnd'           => 0,
		'trimStart'         => 0,
		'valueOf'           => 0,
	);

	public static function setUp( Obj $proto ): void {
		$proto->define( 'length', 0, Obj::NOT_ENUMERABLE | Obj::NOT_WRITABLE | Obj::NOT_CONFIGURABLE );
		$iterator = static function ( mixed $self ): Gen {
			$self = self::self( $self );
			return Gen::native( 'String Iterator', static fn (): \Generator => yield from Str::characters( $self ) );
		};
		$proto->define( Sym::wellKnown( 'iterator' )->key, new Func( $iterator, '[Symbol.iterator]', is_arrow: true ), Obj::NOT_ENUMERABLE );
		// Old names for the same functions.
		$proto->define( 'trimLeft', $proto->get( 'trimStart' ), Obj::NOT_ENUMERABLE );
		$proto->define( 'trimRight', $proto->get( 'trimEnd' ), Obj::NOT_ENUMERABLE );
	}

	// `String`

	public static function make( Obj $target, mixed ...$value ): Boxed {
		$text = $value ? Rt::str( $value[0] ) : '';
		return new Boxed( $text, Rt::targetPrototype( $target, 'String' ) );
	}

	public static function convert( mixed $self, mixed ...$value ): string {
		return $value ? ( $value[0] instanceof Sym ? (string) $value[0] : Rt::str( $value[0] ) ) : '';
	}

	public static function fromCharCode( mixed $self, mixed ...$units ): string {
		return Str::fromUtf16( pack( 'n*', ...array_map( static fn ( mixed $unit ): int => Rt::i32( $unit ) & 0xFFFF, $units ) ) );
	}

	public static function fromCodePoint( mixed $self, mixed ...$points ): string {
		$result = '';
		foreach ( $points as $point ) {
			$number = Rt::num( $point );
			if ( ! NumberProto::isInteger( null, $number ) || $number < 0 || $number > 0x10FFFF ) {
				Rt::fail( 'RangeError', 'Invalid code point ' . Rt::display( $point ) );
			}
			$result = Str::join( $result, $number > 0xFFFF ? mb_chr( (int) $number, 'UTF-8' ) : Str::fromUnit( (int) $number ) );
		}
		return $result;
	}

	public static function raw( mixed $self, mixed $template = null, mixed ...$values ): string {
		$parts  = Rt::object( Rt::object( $template )->get( 'raw' ) );
		$length = Rt::length( $parts->get( 'length' ) );
		$result = '';
		for ( $index = 0; $index < $length; $index++ ) {
			$result .= Rt::str( $parts->get( $index ) );
			if ( $index + 1 < $length && array_key_exists( $index, $values ) ) {
				$result .= Rt::str( $values[ $index ] );
			}
		}
		return $result;
	}

	// `String.prototype`

	private static function self( mixed $self ): string {
		if ( is_string( $self ) ) {
			return $self;
		}
		if ( null === $self || Nil::Null === $self ) {
			Rt::fail( 'TypeError', 'String.prototype method called on null or undefined' );
		}
		return Rt::str( $self );
	}

	/** Creates the elements of early HTML, which JavaScript still has methods for. */
	private static function html( mixed $self, string $tag, string $attribute = '', mixed $value = null ): string {
		$text = self::self( $self );
		return "<$tag" . ( '' === $attribute ? '' : " $attribute=\"" . str_replace( '"', '&quot;', Rt::str( $value ) ) . '"' ) . ">$text</$tag>";
	}

	public static function anchor( mixed $self, mixed $name = null ): string {
		return self::html( $self, 'a', 'name', $name );
	}

	public static function big( mixed $self ): string {
		return self::html( $self, 'big' );
	}

	public static function blink( mixed $self ): string {
		return self::html( $self, 'blink' );
	}

	public static function bold( mixed $self ): string {
		return self::html( $self, 'b' );
	}

	public static function fixed( mixed $self ): string {
		return self::html( $self, 'tt' );
	}

	public static function fontcolor( mixed $self, mixed $color = null ): string {
		return self::html( $self, 'font', 'color', $color );
	}

	public static function fontsize( mixed $self, mixed $size = null ): string {
		return self::html( $self, 'font', 'size', $size );
	}

	public static function italics( mixed $self ): string {
		return self::html( $self, 'i' );
	}

	public static function link( mixed $self, mixed $url = null ): string {
		return self::html( $self, 'a', 'href', $url );
	}

	public static function small( mixed $self ): string {
		return self::html( $self, 'small' );
	}

	public static function strike( mixed $self ): string {
		return self::html( $self, 'strike' );
	}

	public static function sub( mixed $self ): string {
		return self::html( $self, 'sub' );
	}

	public static function sup( mixed $self ): string {
		return self::html( $self, 'sup' );
	}

	public static function at( mixed $self, mixed $index = null ): ?string {
		$self  = self::self( $self );
		$index = Rt::int( $index );
		return Str::at( $self, $index < 0 ? Str::length( $self ) + $index : $index );
	}

	public static function charAt( mixed $self, mixed $index = null ): string {
		return Str::at( self::self( $self ), Rt::int( $index ) ) ?? '';
	}

	public static function charCodeAt( mixed $self, mixed $index = null ): int|float {
		if ( is_string( $self ) && is_int( $index ) && $index >= 0 && mb_check_encoding( $self, 'ASCII' ) ) {
			return isset( $self[ $index ] ) ? ord( $self[ $index ] ) : NAN;
		}
		return Str::unitAt( self::self( $self ), Rt::int( $index ) ) ?? NAN;
	}

	public static function codePointAt( mixed $self, mixed $index = null ): ?int {
		$self  = self::self( $self );
		$index = Rt::int( $index );
		$unit  = Str::unitAt( $self, $index );
		if ( null !== $unit && $unit >= 0xD800 && $unit <= 0xDBFF ) {
			$next = Str::unitAt( $self, $index + 1 );
			if ( $next >= 0xDC00 && $next <= 0xDFFF ) {
				return 0x10000 + ( ( $unit - 0xD800 ) << 10 ) + $next - 0xDC00;
			}
		}
		return $unit;
	}

	public static function concat( mixed $self, mixed ...$values ): string {
		return implode( '', array( self::self( $self ), ...array_map( Rt::str( ... ), $values ) ) );
	}

	/** Converts the text to look for, which cannot be a regular expression. */
	private static function plain( mixed $search ): string {
		if ( is_string( $search ) ) {
			return $search;
		}
		return RegExpProto::isRegExp( $search ) ? Rt::fail( 'TypeError', 'First argument must not be a regular expression' ) : Rt::str( $search );
	}

	public static function endsWith( mixed $self, mixed $search = null, mixed $end = null ): bool {
		$self   = self::self( $self );
		$search = self::plain( $search );
		return str_ends_with( null === $end ? $self : Str::slice( $self, 0, max( 0, Rt::int( $end ) ) ), $search );
	}

	public static function startsWith( mixed $self, mixed $search = null, mixed $start = null ): bool {
		$self   = self::self( $self );
		$search = self::plain( $search );
		return str_starts_with( null === $start ? $self : Str::slice( $self, max( 0, Rt::int( $start ) ), PHP_INT_MAX >> 2 ), $search );
	}

	public static function includes( mixed $self, mixed $search = null, mixed $start = null ): bool {
		$self   = self::self( $self );
		$search = self::plain( $search );
		return null === $start ? str_contains( $self, $search ) : -1 !== self::indexOf( $self, $search, $start );
	}

	public static function indexOf( mixed $self, mixed $search = null, mixed $start = null ): int {
		$self   = self::self( $self );
		$search = Rt::str( $search );
		$found  = strpos( $self, $search, null === $start || 0 === $start ? 0 : Str::toOffset( $self, max( 0, Rt::int( $start ) ) ) );
		return false === $found ? -1 : Str::toIndex( $self, $found );
	}

	public static function lastIndexOf( mixed $self, mixed $search = null, mixed $start = null ): int {
		$self   = self::self( $self );
		$search = Rt::str( $search );
		$number = Rt::num( $start );
		if ( ! is_nan( (float) $number ) ) {
			$self = substr( $self, 0, Str::toOffset( $self, max( 0, Rt::int( $number ) ) ) + strlen( $search ) );
		}
		$found = strrpos( $self, $search );
		return false === $found ? -1 : Str::toIndex( $self, $found );
	}

	public static function isWellFormed( mixed $self ): bool {
		return mb_check_encoding( self::self( $self ), 'UTF-8' );
	}

	public static function toWellFormed( mixed $self ): string {
		return preg_replace( '/\xED[\xA0-\xBF][\x80-\xBF]/', "\u{FFFD}", self::self( $self ) );
	}

	public static function localeCompare( mixed $self, mixed $other = null, mixed $locales = null, mixed $options = null ): int {
		return CollatorProto::texts( self::self( $self ), Rt::str( $other ), $locales, $options );
	}

	/** Calls the method that a pattern has for this, if it is an object. */
	private static function delegate( mixed $pattern, string $symbol, mixed ...$arguments ): ?array {
		if ( ! $pattern instanceof Obj ) {
			return null;
		}
		$method = Rt::getMethod( $pattern, Sym::wellKnown( $symbol )->key );
		return $method ? array( Rt::call( $method, $pattern, ...$arguments ) ) : null;
	}

	private static function present( mixed $self ): void {
		if ( null === $self || Nil::Null === $self ) {
			Rt::fail( 'TypeError', 'String.prototype method called on null or undefined' );
		}
	}

	private static function checkGlobal( mixed $pattern, string $method ): void {
		if ( $pattern instanceof Obj && RegExpProto::isRegExp( $pattern ) ) {
			$flags = $pattern->get( 'flags' );
			self::present( $flags );
			if ( ! str_contains( Rt::str( $flags ), 'g' ) ) {
				Rt::fail( 'TypeError', "String.prototype.$method called with a non-global RegExp argument" );
			}
		}
	}

	public static function match( mixed $self, mixed $pattern = null ): mixed {
		self::present( $self );
		$result = self::delegate( $pattern, 'match', $self );
		if ( $result ) {
			return $result[0];
		}
		$self = Rt::str( $self );
		return Rt::invoke( RegExp::parse( null === $pattern ? '' : Rt::str( $pattern ) ), Sym::wellKnown( 'match' ), $self );
	}

	public static function matchAll( mixed $self, mixed $pattern = null ): mixed {
		self::present( $self );
		self::checkGlobal( $pattern, 'matchAll' );
		$result = self::delegate( $pattern, 'matchAll', $self );
		if ( $result ) {
			return $result[0];
		}
		$self = Rt::str( $self );
		return Rt::invoke( RegExp::parse( null === $pattern ? '' : Rt::str( $pattern ), 'g' ), Sym::wellKnown( 'matchAll' ), $self );
	}

	public static function search( mixed $self, mixed $pattern = null ): mixed {
		self::present( $self );
		$result = self::delegate( $pattern, 'search', $self );
		if ( $result ) {
			return $result[0];
		}
		$self = Rt::str( $self );
		return Rt::invoke( RegExp::parse( null === $pattern ? '' : Rt::str( $pattern ) ), Sym::wellKnown( 'search' ), $self );
	}

	public static function normalize( mixed $self, mixed $form = null ): string {
		$self = self::self( $self );
		$form = null === $form ? 'NFC' : Rt::str( $form );
		if ( ! in_array( $form, array( 'NFC', 'NFD', 'NFKC', 'NFKD' ), true ) ) {
			Rt::fail( 'RangeError', 'The normalization form should be one of NFC, NFD, NFKC, NFKD.' );
		}
		if ( Str::isAscii( $self ) || ! class_exists( \Normalizer::class ) ) {
			return $self;
		}
		$forms = array(
			'NFC'  => \Normalizer::FORM_C,
			'NFD'  => \Normalizer::FORM_D,
			'NFKC' => \Normalizer::FORM_KC,
			'NFKD' => \Normalizer::FORM_KD,
		);
		return \Normalizer::normalize( $self, $forms[ $form ] );
	}

	private static function padding( string $self, mixed $length, mixed $fill ): string {
		$missing = Rt::length( $length ) - Str::length( $self );
		$fill    = null === $fill ? ' ' : Rt::str( $fill );
		if ( $missing <= 0 || '' === $fill ) {
			return '';
		}
		if ( $missing > 0x1FFFFFFF ) {
			Rt::fail( 'RangeError', 'Invalid string length' );
		}
		return Str::slice( str_repeat( $fill, (int) ceil( $missing / Str::length( $fill ) ) ), 0, $missing );
	}

	public static function padEnd( mixed $self, mixed $length = null, mixed $fill = null ): string {
		$self = self::self( $self );
		return $self . self::padding( $self, $length, $fill );
	}

	public static function padStart( mixed $self, mixed $length = null, mixed $fill = null ): string {
		$self = self::self( $self );
		return self::padding( $self, $length, $fill ) . $self;
	}

	public static function repeat( mixed $self, mixed $count = null ): string {
		$self   = self::self( $self );
		$number = Rt::num( $count );
		if ( $number <= -1 || INF === $number || strlen( $self ) * $number > 0x3FFFFFFF ) {
			Rt::fail( 'RangeError', 'Invalid count value: ' . Rt::display( $count ) );
		}
		return str_repeat( $self, Rt::int( $number ) );
	}

	/**
	 * Fills in `$1` and so on.
	 *
	 * @param int           $offset   Where the match starts, in bytes.
	 * @param int           $end      Where it ends.
	 * @param list<?string> $captures The match and its groups.
	 */
	public static function expand( string $text, string $subject, int $offset, int $end, array $captures, ?Obj $groups = null ): string {
		if ( ! str_contains( $text, '$' ) ) {
			return $text;
		}
		$count = count( $captures ) - 1;
		return preg_replace_callback(
			'/\$(?:([$&`\'])|(\d\d?)|<([^>]*)>)/',
			static function ( array $token ) use ( $subject, $captures, $groups, $offset, $end, $count ): string {
				if ( isset( $token[3] ) ) {
					if ( ! $groups ) {
						return $token[0];
					}
					$value = $groups->get( $token[3] );
					return null === $value ? '' : Rt::str( $value );
				}
				if ( isset( $token[2] ) ) {
					$number = (int) $token[2];
					$rest   = '';
					if ( ( $number > $count || 0 === $number ) && strlen( $token[2] ) > 1 ) {
						$number = (int) $token[2][0];
						$rest   = $token[2][1];
					}
					return $number > 0 && $number <= $count ? $captures[ $number ] . $rest : $token[0];
				}
				return match ( $token[1] ) {
					'$' => '$',
					'&' => $captures[0],
					'`' => substr( $subject, 0, $offset ),
					"'" => substr( $subject, $end ),
				};
			},
			$text
		);
	}

	public static function replace( mixed $self, mixed $pattern = null, mixed $replacement = null ): mixed {
		self::present( $self );
		$result = self::delegate( $pattern, 'replace', $self, $replacement );
		return $result ? $result[0] : self::substitute( Rt::str( $self ), Rt::str( $pattern ), $replacement, false );
	}

	public static function replaceAll( mixed $self, mixed $pattern = null, mixed $replacement = null ): mixed {
		self::present( $self );
		self::checkGlobal( $pattern, 'replaceAll' );
		$result = self::delegate( $pattern, 'replace', $self, $replacement );
		return $result ? $result[0] : self::substitute( Rt::str( $self ), Rt::str( $pattern ), $replacement, true );
	}

	private static function substitute( string $self, string $search, mixed $replacement, bool $all ): string {
		$call = Rt::callable( $replacement );
		if ( ! $call ) {
			$replacement = Rt::str( $replacement );
			if ( $all && '' !== $search && ! str_contains( $replacement, '$' ) ) {
				return str_replace( $search, $replacement, $self );
			}
		}
		$size   = strlen( $search );
		$found  = array();
		$offset = 0;
		while ( $offset <= strlen( $self ) ) {
			$offset = strpos( $self, $search, $offset );
			if ( false === $offset ) {
				break;
			}
			$found[] = $offset;
			if ( ! $all ) {
				break;
			}
			$offset += max( 1, $size );
			while ( ! $size && isset( $self[ $offset ] ) && ( ord( $self[ $offset ] ) & 0xC0 ) === 0x80 ) {
				++$offset;
			}
		}
		$result = '';
		$last   = 0;
		foreach ( $found as $offset ) {
			$value   = $call ? Rt::str( Rt::call( $replacement, null, $search, Str::toIndex( $self, $offset ), $self ) ) : self::expand( $replacement, $self, $offset, $offset + $size, array( $search ) );
			$result .= substr( $self, $last, $offset - $last ) . $value;
			$last    = $offset + $size;
		}
		return $result . substr( $self, $last );
	}

	public static function slice( mixed $self, mixed $start = null, mixed $end = null ): string {
		$self   = self::self( $self );
		$length = Str::length( $self );
		return Str::slice( $self, Rt::position( $start, $length ), Rt::position( $end, $length, $length ) );
	}

	public static function split( mixed $self, mixed $separator = null, mixed $limit = null ): mixed {
		self::present( $self );
		$result = self::delegate( $separator, 'split', $self, $limit );
		if ( $result ) {
			return $result[0];
		}
		$self   = Rt::str( $self );
		$limit  = null === $limit ? 4294967295 : Rt::i32( $limit ) & 0xFFFFFFFF;
		$is_all = null === $separator;
		$text   = Rt::str( $separator );
		if ( 0 === $limit ) {
			return new Arr();
		}
		if ( $is_all ) {
			$parts = array( $self );
		} elseif ( '' !== $text ) {
			$parts = explode( $text, $self );
		} elseif ( Str::isAscii( $self ) ) {
			$parts = '' === $self ? array() : str_split( $self );
		} else {
			$parts = array_map( Str::fromUtf16( ... ), str_split( Str::toUtf16( $self ), 2 ) );
		}
		return new Arr( count( $parts ) > $limit ? array_slice( $parts, 0, $limit ) : $parts );
	}

	public static function substr( mixed $self, mixed $start = null, mixed $length = null ): string {
		$self  = self::self( $self );
		$total = Str::length( $self );
		$start = Rt::position( $start, $total );
		return Str::slice( $self, $start, min( $total, $start + min( $total, Rt::int( $length, $total ) ) ) );
	}

	public static function substring( mixed $self, mixed $start = null, mixed $end = null ): string {
		$self   = self::self( $self );
		$length = Str::length( $self );
		$start  = max( 0, min( Rt::int( $start ), $length ) );
		$end    = max( 0, min( Rt::int( $end, $length ), $length ) );
		return Str::slice( $self, min( $start, $end ), max( $start, $end ) );
	}

	public static function toLowerCase( mixed $self ): string {
		$self = self::self( $self );
		return Str::isAscii( $self ) ? strtolower( $self ) : Str::map( $self, static fn ( string $text ): string => mb_strtolower( $text, 'UTF-8' ) );
	}

	public static function toUpperCase( mixed $self ): string {
		$self = self::self( $self );
		return Str::isAscii( $self ) ? strtoupper( $self ) : Str::map( $self, static fn ( string $text ): string => mb_strtoupper( $text, 'UTF-8' ) );
	}

	public static function toLocaleLowerCase( mixed $self, mixed $locales = null ): string {
		$self     = self::self( $self );
		$language = self::casing( $locales );
		return $language ? Str::map( $self, static fn ( string $text ): string => \Transliterator::create( "$language-Lower" )->transliterate( $text ) ) : self::toLowerCase( $self );
	}

	public static function toLocaleUpperCase( mixed $self, mixed $locales = null ): string {
		$self     = self::self( $self );
		$language = self::casing( $locales );
		return $language ? Str::map( $self, static fn ( string $text ): string => \Transliterator::create( "$language-Upper" )->transliterate( $text ) ) : self::toUpperCase( $self );
	}

	/** Returns the language if it has its own rules for the case of letters. */
	private static function casing( mixed $locales ): ?string {
		$locale   = null === $locales ? Intl::locale() : ( Service::locales( $locales )[0] ?? Intl::locale() );
		$language = strtok( $locale, '-' );
		return in_array( $language, array( 'az', 'lt', 'tr' ), true ) && class_exists( \Transliterator::class ) ? $language : null;
	}

	public static function toString( mixed $self ): string {
		$value = $self instanceof Boxed ? $self->value : ( Realm::$string === $self ? '' : $self );
		return is_string( $value ) ? $value : Rt::fail( 'TypeError', 'String.prototype.toString requires that this is a String' );
	}

	public static function valueOf( mixed $self ): string {
		return self::toString( $self );
	}

	public static function trim( mixed $self ): string {
		return Str::trim( self::self( $self ) );
	}

	public static function trimStart( mixed $self ): string {
		return Str::trim( self::self( $self ), 'start' );
	}

	public static function trimEnd( mixed $self ): string {
		return Str::trim( self::self( $self ), 'end' );
	}
}
