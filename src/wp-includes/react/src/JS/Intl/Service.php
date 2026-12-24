<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use WordPress\React\JS\{Arr, Builtin, DateObj, Func, Intl, Obj, Realm, Rt, Sym};

use function array_key_exists, array_slice, count, explode, implode, in_array, is_scalar, is_string, preg_match;

/** What the constructors of `Intl` have in common. */
abstract class Service extends Builtin {
	public const STATIC_METHODS = array( 'supportedLocalesOf' => 1 );

	/** The name of the constructor, with `Intl.`. */
	public const TAG = '';

	/** Whether a call without `new` can change an existing object. */
	protected const HAS_LEGACY = false;

	/** What `resolvedOptions()` returns. */
	protected const RESOLVED = array( 'locale' );

	/** Creates the object, without options. */
	protected static function create( Obj $target ): Formatter {
		return new Formatter( static::TAG, array(), Rt::targetPrototype( $target, static::TAG ) );
	}

	/** Adds the result of a call without `new` to the object that it was for. Some old code creates its own classes that way. */
	public static function adopt( mixed $self, Formatter $result ): Obj {
		if ( ! static::HAS_LEGACY || ! Rt::hasInstance( Realm::intrinsic( static::TAG ), $self ) ) {
			return $result;
		}
		$self->define( self::legacy(), $result, Obj::NOT_ENUMERABLE | Obj::NOT_WRITABLE | Obj::NOT_CONFIGURABLE );
		return $self;
	}

	private static function legacy(): string {
		static $symbol = null;
		return ( $symbol ??= new Sym( 'IntlLegacyConstructedSymbol' ) )->key;
	}

	/** Checks what a method was called on. */
	protected static function self( mixed $self ): Formatter {
		if ( static::HAS_LEGACY && $self instanceof Obj && ! $self instanceof Formatter && Rt::hasInstance( Realm::intrinsic( static::TAG ), $self ) ) {
			$self = $self->get( self::legacy() );
		}
		return $self instanceof Formatter && $self->tag === static::TAG
			? $self
			: Rt::fail( 'TypeError', 'Method ' . static::TAG . '.prototype called on incompatible receiver ' . Rt::describe( $self ) );
	}

	public static function supportedLocalesOf( mixed $self, mixed $locales = null, mixed $options = null ): Arr {
		$tags = self::locales( $locales );
		self::matcher( self::coerce( $options ) );
		return new Arr( array_values( array_filter( $tags, static fn ( string $tag ): bool => null !== self::available( Tag::from( $tag ) ) ) ) );
	}

	public static function resolvedOptions( mixed $self ): Obj {
		return self::visible( static::self( $self )->options );
	}

	/** Returns the options that code can see, in the order of the specification. */
	protected static function visible( array $options ): Obj {
		$result = array();
		foreach ( static::RESOLVED as $name ) {
			if ( isset( $options[ $name ] ) ) {
				$result[ $name ] = $options[ $name ];
			}
		}
		return new Obj( $result );
	}

	// Locales.

	/** @return list<string> `CanonicalizeLocaleList()` */
	public static function locales( mixed $locales ): array {
		if ( null === $locales ) {
			return array();
		}
		if ( is_string( $locales ) ) {
			return array( (string) Tag::from( $locales ) );
		}
		if ( $locales instanceof LocaleObj ) {
			return array( (string) $locales->tag );
		}
		$tags   = array();
		$object = Rt::object( $locales );
		$length = Rt::length( $object->get( 'length' ) );
		for ( $index = 0; $index < $length; $index++ ) {
			if ( $object->has( $index ) ) {
				$value = $object->get( $index );
				if ( ! is_string( $value ) && ! Rt::isObject( $value ) ) {
					Rt::fail( 'TypeError', 'Language ID should be string or object.' );
				}
				$tags[] = (string) ( $value instanceof LocaleObj ? $value->tag : Tag::from( Rt::str( $value ) ) );
			}
		}
		return array_values( array_unique( $tags ) );
	}

	/** Returns the name of the best data for a language, or `null`. */
	private static function available( Tag $tag ): ?string {
		static $available = null;
		static $found     = array();
		$available      ??= array_flip( Data::isAvailable() ? \ResourceBundle::getLocales( '' ) : array( 'en', 'en_US' ) );

		$name = $tag->base();
		if ( ! array_key_exists( $name, $found ) ) {
			$variants = array( $tag->icu() );
			if ( $tag->script ) {
				$variants[] = "{$tag->language}_{$tag->script}";
			} elseif ( ! isset( $available[ $variants[0] ] ) ) {
				// The region decides about the script if the tag has none.
				$full = clone $tag;
				$full->maximize();
				$variants[]   = $full->icu();
				$full->script = '';
				$variants[]   = $full->icu();
			}
			$variants[]     = $tag->language;
			$found[ $name ] = array_find( $variants, static fn ( string $variant ): bool => isset( $available[ $variant ] ) );
		}
		return $found[ $name ];
	}

	/**
	 * Decides which language to use, and what its keywords mean.
	 *
	 * @param list<string>               $locales
	 * @param array<string, string|null> $options The values from the options, by keyword.
	 * @param array<string, \Closure(string $value, string $icu): bool> $keys Tells whether a value is possible.
	 * @return array<string, mixed> `locale`, `icu`, which is the name for ICU, and the value of each keyword. Those that nobody asks for are `null`.
	 */
	protected static function resolve( array $locales, array $options = array(), array $keys = array() ): array {
		$tag  = null;
		$name = null;
		foreach ( $locales as $locale ) {
			$tag  = Tag::from( $locale );
			$name = self::available( $tag );
			if ( null !== $name ) {
				break;
			}
		}
		if ( null === $name ) {
			$tag  = Tag::from( Intl::locale() );
			$name = self::available( $tag ) ?? 'en';
		}
		$parts    = explode( '_', $name );
		$regions  = preg_grep( '/^([A-Z]{2}|\d{3})$/', $parts );
		$resolved = $tag->language . ( $tag->script && in_array( $tag->script, $parts, true ) ? "-{$tag->script}" : '' ) . ( $tag->region && in_array( $tag->region, $regions, true ) ? "-{$tag->region}" : '' );
		$result   = array();
		$used     = '';
		foreach ( $keys as $key => $is_possible ) {
			$value = $tag->keywords[ $key ] ?? null;
			$value = '' === $value ? 'true' : $value;
			$value = null !== $value && $is_possible( $value, $name ) ? $value : null;
			$own   = isset( $options[ $key ] ) ? Tag::type( $key, strtolower( $options[ $key ] ) ) : null;
			$own   = '' === $own ? 'true' : $own;
			if ( null !== $own && $own !== $value && $is_possible( $own, $name ) ) {
				$value = $own;
			} elseif ( null !== $value ) {
				$used .= "-$key" . ( 'true' === $value ? '' : "-$value" );
			}
			$result[ $key ] = $value;
		}
		return array(
			'locale' => $resolved . ( $used ? "-u$used" : '' ),
			'icu'    => $name,
		) + $result;
	}

	/** Whether a numbering system exists, for `resolve()`. */
	protected static function isNumbering( string $value ): bool {
		return isset( Data::digits()[ $value ] );
	}

	/** Reads the option for the digits, and decides which language to use. The result has the numbering system as `nu`. */
	protected static function resolveNumbering( array $locales, Obj $options ): array {
		$resolved         = self::resolve( $locales, array( 'nu' => self::keyword( $options, 'numberingSystem' ) ), array( 'nu' => self::isNumbering( ... ) ) );
		$resolved['nu'] ??= self::numbering( $resolved['icu'] );
		return $resolved;
	}

	/** Returns the numbering system that a language uses. */
	protected static function numbering( string $icu ): string {
		return Data::get( $icu, 'ICUDATA', 'NumberElements', 'default' ) ?? 'latn';
	}

	/** Returns the name for ICU with keywords. */
	protected static function icuName( string $icu, array $keywords ): string {
		$text = array();
		foreach ( $keywords as $key => $value ) {
			$text[] = "$key=$value";
		}
		return $icu . ( $text ? '@' . implode( ';', $text ) : '' );
	}

	// Options.

	/**
	 * Returns the result of reading options, which is the same for the same ones. Lists often do that for each item.
	 *
	 * @template T
	 * @param \Closure(): T $read
	 * @param string        $use What the result is for, if that makes a difference.
	 * @return T
	 */
	protected static function remember( mixed $locales, mixed $options, \Closure $read, string $use = '' ): mixed {
		static $results = array();
		$key            = static::TAG . " $use " . Intl::locale() . ' ' . DateObj::timezone()->getName();
		if ( null !== $locales ) {
			if ( ! is_string( $locales ) ) {
				return $read();
			}
			$key .= " $locales";
		}
		if ( null !== $options ) {
			// Reading any other object can run code.
			if ( ! $options instanceof Obj || Obj::class !== $options::class || Realm::$object !== $options->proto ) {
				return $read();
			}
			foreach ( $options->props as $value ) {
				if ( null !== $value && ! is_scalar( $value ) ) {
					return $read();
				}
			}
			$json = json_encode( $options->props );
			if ( false === $json ) {
				return $read();
			}
			$key .= ' ' . count( Realm::$object->props ) . $json;
		}
		return $results[ $key ] ??= $read();
	}

	/** Options that can be anything. */
	protected static function coerce( mixed $options ): Obj {
		return null === $options ? Obj::bare() : Rt::object( $options );
	}

	/** Options that have to be an object. */
	protected static function demandObject( mixed $options ): Obj {
		return match ( true ) {
			null === $options => Obj::bare(),
			Rt::isObject( $options ) => $options,
			default => Rt::fail( 'TypeError', 'The options have to be an object' ),
		};
	}

	protected static function matcher( Obj $options ): void {
		self::choice( $options, 'localeMatcher', array( 'lookup', 'best fit' ) );
	}

	/** @param list<string>|null $values The ones that are possible. */
	public static function choice( Obj $options, string $name, ?array $values, ?string $default = null ): ?string {
		$value = $options->get( $name );
		if ( null === $value ) {
			return $default;
		}
		$value = Rt::str( $value );
		return null === $values || in_array( $value, $values, true ) ? $value : Rt::fail( 'RangeError', "Value $value out of range for " . static::TAG . " options property $name" );
	}

	protected static function flag( Obj $options, string $name ): ?bool {
		$value = $options->get( $name );
		return null === $value ? null : Rt::truthy( $value );
	}

	protected static function number( mixed $value, string $name, int $minimum, int $maximum, ?int $default = null ): ?int {
		if ( null === $value ) {
			return $default;
		}
		$value = Rt::num( $value );
		return $value >= $minimum && $value <= $maximum ? (int) floor( $value ) : Rt::fail( 'RangeError', "$name value is out of range." );
	}

	/** Reads the value of a keyword, such as the name of a calendar. */
	protected static function keyword( Obj $options, string $name ): ?string {
		$value = self::choice( $options, $name, null );
		return null === $value || preg_match( '/^[a-z\d]{3,8}(-[a-z\d]{3,8})*$/iD', $value ) ? $value : Rt::fail( 'RangeError', "Invalid $name : $value" );
	}

	// Results.

	/** @param list<array{0: string, 1: string}|array{0: string, 1: string, 2: array<string, string>}> $parts The type and value of each part, and other properties. */
	protected static function parts( array $parts ): Arr {
		return new Arr(
			array_map(
				static fn ( array $part ): Obj => new Obj(
					array(
						'type'  => $part[0],
						'value' => $part[1],
					) + ( $part[2] ?? array() )
				),
				$parts
			)
		);
	}

	/**
	 * Puts parts into a pattern such as `{0} and {1}`.
	 *
	 * @param list<array> ...$values The parts of each value.
	 * @return list<array>
	 */
	public static function fill( string $pattern, array ...$values ): array {
		$parts = array();
		foreach ( preg_split( '/\{(\d)\}/', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE ) as $index => $text ) {
			if ( $index % 2 ) {
				array_push( $parts, ...$values[ (int) $text ] );
			} elseif ( '' !== $text ) {
				$parts[] = array( 'literal', $text );
			}
		}
		return $parts;
	}

	/** Says which value of a range the parts are from. */
	protected static function mark( array $parts, string $source ): array {
		return array_map( static fn ( array $part ): array => array( $part[0], $part[1], array( 'source' => $source ) ), $parts );
	}

	/** @return list<list<string>> The places of a name with a `style`, the best first. */
	protected static function widths( string $style, \Closure $path ): array {
		return array_map( $path, array_slice( array( '-narrow', '-short', '' ), array( 'narrow' => 0, 'short' => 1, 'long' => 2 )[ $style ] ) );
	}

	/** @param list<array> $parts */
	public static function join( array $parts ): string {
		return implode( '', array_column( $parts, 1 ) );
	}

	/** Returns a function that code can call without the object, as `format` and `compare` are. */
	protected static function bind( Formatter $self, \Closure $function, int $length ): Func {
		return $self->bound ??= new Func( static fn ( mixed $_, mixed ...$arguments ): mixed => $function( ...$arguments ), '', $length, is_arrow: true );
	}
}
