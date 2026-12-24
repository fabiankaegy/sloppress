<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use WordPress\React\JS\{Arr, Obj, Rt};

use function count, in_array, is_string, preg_match, str_contains, str_replace;

/** `Intl.ListFormat` */
final class ListFormatProto extends Service {
	public const TAG     = 'Intl.ListFormat';
	public const METHODS = array(
		'format'          => 1,
		'formatToParts'   => 1,
		'resolvedOptions' => 0,
	);

	protected const RESOLVED = array( 'locale', 'type', 'style' );

	private const NAMES = array(
		'conjunction' => 'standard',
		'disjunction' => 'or',
		'unit'        => 'unit',
	);

	public static function make( Obj $target, mixed $locales = null, mixed $options = null ): Formatter {
		$self    = self::create( $target, array() );
		$locales = self::locales( $locales );
		$options = self::demandObject( $options );
		self::matcher( $options );
		$self->options = array(
			'type'  => self::choice( $options, 'type', array_keys( self::NAMES ), 'conjunction' ),
			'style' => self::choice( $options, 'style', array( 'long', 'short', 'narrow' ), 'long' ),
		) + self::resolve( $locales );
		return $self;
	}

	public static function format( mixed $self, mixed $list = null ): string {
		return self::join( self::items( self::self( $self )->options, $list ) );
	}

	public static function formatToParts( mixed $self, mixed $list = null ): Arr {
		return self::parts( self::items( self::self( $self )->options, $list ) );
	}

	/** @return list<array> */
	private static function items( array $options, mixed $list ): array {
		$items = array();
		if ( null !== $list ) {
			$values = Rt::iterate( $list );
			foreach ( $values as $value ) {
				if ( ! is_string( $value ) ) {
					try {
						Rt::fail( 'TypeError', 'Iterable yielded ' . Rt::display( $value ) . ' which is not a string' );
					} catch ( \Throwable $error ) {
						Rt::abort( $values, $error );
					}
				}
				$items[] = array( array( 'element', $value ) );
			}
		}
		return self::combine( $options['icu'], $options['type'], $options['style'], $items );
	}

	/**
	 * Joins the parts of several values to a list.
	 *
	 * @param list<list<array>> $items
	 * @return list<array>
	 */
	public static function combine( string $icu, string $type, string $style, array $items ): array {
		$count = count( $items );
		if ( $count < 2 ) {
			return $items[0] ?? array();
		}
		if ( 2 === $count ) {
			return self::fill( self::pattern( $icu, $type, $style, '2', $items[1] ), ...$items );
		}
		$result = self::fill( self::pattern( $icu, $type, $style, 'end', $items[ $count - 1 ] ), $items[ $count - 2 ], $items[ $count - 1 ] );
		for ( $index = $count - 3; $index >= 0; $index-- ) {
			$result = self::fill( self::pattern( $icu, $type, $style, $index ? 'middle' : 'start', $result ), $items[ $index ], $result );
		}
		return $result;
	}

	/** @param list<array> $next What comes after the word in the pattern. */
	private static function pattern( string $icu, string $type, string $style, string $position, array $next ): string {
		if ( ! Data::isAvailable() ) {
			$word = 'disjunction' === $type ? 'or' : 'and';
			return 'unit' === $type || ! in_array( $position, array( '2', 'end' ), true ) ? '{0}, {1}' : ( '2' === $position ? "{0} $word {1}" : "{0}, $word {1}" );
		}
		$name  = self::NAMES[ $type ];
		$paths = array( array( 'listPattern', $name, $position ) );
		if ( 'long' !== $style ) {
			array_unshift( $paths, array( 'listPattern', "$name-short", $position ) );
		}
		if ( 'narrow' === $style ) {
			array_unshift( $paths, array( 'listPattern', "$name-narrow", $position ) );
		}
		if ( 'unit' === $type ) {
			$paths[] = array( 'listPattern', 'standard', $position );
		}
		$pattern = Data::first( $icu, 'ICUDATA', $paths );
		$text    = self::join( $next );
		// Some words are different before the same sound.
		return match ( strtok( $icu, '_' ) ) {
			'es' => str_contains( $pattern, ' y ' ) && preg_match( '/^(?:i|hi(?!a|e))/i', $text ) ? str_replace( ' y ', ' e ', $pattern )
				: ( str_contains( $pattern, ' o ' ) && preg_match( '/^(?:h?o|8|11(?:\D|$))/i', $text ) ? str_replace( ' o ', ' u ', $pattern ) : $pattern ),
			'he' => str_contains( $pattern, 'ו{1}' ) && ! preg_match( '/^\p{Hebrew}/u', $text ) ? str_replace( 'ו{1}', 'ו-{1}', $pattern ) : $pattern,
			default => $pattern,
		};
	}
}
