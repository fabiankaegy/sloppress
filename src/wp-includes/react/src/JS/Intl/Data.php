<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use WordPress\React\JS\Rt;

use function array_key_exists, explode, implode, is_array, str_contains, substr;

/** Reads the data of ICU, which PHP has as part of its intl extension. */
final class Data {
	/** @var array<string, array<string, mixed>|null> */
	private static array $bundles = array();

	/** @var array<string, mixed> */
	private static array $values = array();

	public static function isAvailable(): bool {
		return extension_loaded( 'intl' );
	}

	public static function demand(): void {
		if ( ! self::isAvailable() ) {
			Rt::fail( 'RangeError', 'This needs the intl extension of PHP' );
		}
	}

	/** Returns data that does not depend on the language, such as `supplementalData`. */
	public static function table( string $name, string ...$path ): mixed {
		$key = $name . '/' . implode( '/', $path );
		return array_key_exists( $key, self::$values ) ? self::$values[ $key ] : self::$values[ $key ] = self::read( $name, 'ICUDATA', $path );
	}

	/**
	 * Returns data of a language, or of the ones that it inherits from.
	 *
	 * @param string $locale  In the format of ICU.
	 * @param string $package Such as `ICUDATA-unit`.
	 */
	public static function get( string $locale, string $package, string ...$path ): mixed {
		return self::find( $locale, $package, $path, true );
	}

	/**
	 * Returns the first data that a language has, such as the short name, or otherwise the long one.
	 *
	 * @param list<list<string>> $paths
	 */
	public static function first( string $locale, string $package, array $paths ): mixed {
		foreach ( $paths as $path ) {
			$value = self::find( $locale, $package, $path, false );
			if ( null !== $value ) {
				return $value;
			}
		}
		return self::find( 'root', $package, end( $paths ), true );
	}

	/** @param list<string> $path */
	private static function find( string $locale, string $package, array $path, bool $with_root ): mixed {
		$locale = strtok( $locale, '@' );
		$key    = "$locale/$package/$with_root/" . implode( '/', $path );
		if ( array_key_exists( $key, self::$values ) ) {
			return self::$values[ $key ];
		}
		$value = null;
		foreach ( self::chain( $locale ) as $name ) {
			$found = 'root' === $name && ! $with_root ? null : self::read( $name, $package, $path );
			if ( is_array( $found ) && is_array( $value ) ) {
				$value = array_replace_recursive( $found, $value );
			} else {
				$value ??= $found;
			}
			if ( null !== $value && ! is_array( $value ) ) {
				break;
			}
		}
		return self::$values[ $key ] = $value;
	}

	/** @return list<string> The names of a locale and the ones that it inherits from. */
	private static function chain( string $locale ): array {
		$chain = array();
		while ( 'root' !== $locale && '' !== $locale ) {
			$chain[] = $locale;
			$locale  = self::read( $locale, 'ICUDATA', array( '%%Parent' ) ) ?? ( str_contains( $locale, '_' ) ? substr( $locale, 0, strrpos( $locale, '_' ) ) : 'root' );
		}
		return array( ...$chain, 'root' );
	}

	/** @param list<string> $path */
	private static function read( string $name, string $package, array $path ): mixed {
		if ( ! self::isAvailable() ) {
			return null;
		}
		$key = "$package/$name";
		if ( ! array_key_exists( $key, self::$bundles ) ) {
			self::$bundles[ $key ] = @\ResourceBundle::create( $name, $package, false );
		}
		$value = self::$bundles[ $key ];
		foreach ( $path as $part ) {
			$value = $value instanceof \ResourceBundle ? $value->get( $part, false ) : null;
		}
		return self::toArray( $value );
	}

	private static function toArray( mixed $value ): mixed {
		return $value instanceof \ResourceBundle ? array_map( self::toArray( ... ), iterator_to_array( $value ) ) : $value;
	}

	/**
	 * Returns the values of a list such as `AL~N`, which is short for `AL`, `AM` and `AN`.
	 *
	 * @param list<string> $ranges
	 * @return list<string>
	 */
	public static function expand( array $ranges ): array {
		$values = array();
		foreach ( $ranges as $range ) {
			[ $first, $last ] = explode( '~', $range ) + array( 1 => null );
			$start            = substr( $first, 0, -1 );
			foreach ( null === $last ? array( substr( $first, -1 ) ) : range( substr( $first, -1 ), $last ) as $end ) {
				$values[] = $start . $end;
			}
		}
		return $values;
	}

	/** @return array<string, list<string>> The digits of each numbering system that has ten. */
	public static function digits(): array {
		static $digits = null;
		if ( null === $digits ) {
			$digits = array();
			foreach ( self::table( 'numberingSystems', 'numberingSystems' ) ?? array() as $name => $system ) {
				if ( ! $system['algorithmic'] && 10 === $system['radix'] ) {
					$digits[ $name ] = mb_str_split( $system['desc'] );
				}
			}
			$digits += array( 'latn' => str_split( '0123456789' ) );
			ksort( $digits );
		}
		return $digits;
	}
}
