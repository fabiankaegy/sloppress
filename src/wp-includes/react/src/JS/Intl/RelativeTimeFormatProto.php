<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use WordPress\React\JS\{Arr, Obj, Rt};

use function array_slice, in_array, str_ends_with, substr;

/** `Intl.RelativeTimeFormat` */
final class RelativeTimeFormatProto extends Service {
	public const TAG     = 'Intl.RelativeTimeFormat';
	public const METHODS = array(
		'format'          => 2,
		'formatToParts'   => 2,
		'resolvedOptions' => 0,
	);

	protected const RESOLVED = array( 'locale', 'style', 'numeric', 'numberingSystem' );

	private const UNITS = array( 'second', 'minute', 'hour', 'day', 'week', 'month', 'quarter', 'year' );

	public static function make( Obj $target, mixed $locales = null, mixed $options = null ): Formatter {
		$self    = self::create( $target, array() );
		$locales = self::locales( $locales );
		$options = self::coerce( $options );
		self::matcher( $options );
		$numbering = self::keyword( $options, 'numberingSystem' );
		$resolved  = self::resolve( $locales, array( 'nu' => $numbering ), array( 'nu' => self::isNumbering( ... ) ) );

		$self->options = array(
			'locale'          => $resolved['locale'],
			'icu'             => $resolved['icu'],
			'style'           => self::choice( $options, 'style', array( 'long', 'short', 'narrow' ), 'long' ),
			'numeric'         => self::choice( $options, 'numeric', array( 'always', 'auto' ), 'always' ),
			'numberingSystem' => $resolved['nu'] ?? self::numbering( $resolved['icu'] ),
		);
		return $self;
	}

	public static function format( mixed $self, mixed $value = null, mixed $unit = null ): string {
		return self::join( self::describe( self::self( $self )->options, $value, $unit ) );
	}

	public static function formatToParts( mixed $self, mixed $value = null, mixed $unit = null ): Arr {
		return self::parts( self::describe( self::self( $self )->options, $value, $unit ) );
	}

	/** @return list<array> */
	private static function describe( array $options, mixed $value, mixed $unit ): array {
		$value = Rt::num( $value );
		$name  = Rt::str( $unit );
		$unit  = str_ends_with( $name, 's' ) ? substr( $name, 0, -1 ) : $name;
		if ( ! in_array( $unit, self::UNITS, true ) ) {
			Rt::fail( 'RangeError', "Invalid unit argument for format() '$name'" );
		}
		if ( ! is_finite( $value ) ) {
			Rt::fail( 'RangeError', 'Invalid time value' );
		}
		Data::demand();
		$paths = static fn ( string ...$path ): array => array_map(
			static fn ( string $suffix ): array => array( 'fields', $unit . $suffix, ...$path ),
			array_slice( array( '-narrow', '-short', '' ), array( 'narrow' => 0, 'short' => 1, 'long' => 2 )[ $options['style'] ] )
		);
		if ( 'auto' === $options['numeric'] ) {
			$text = Data::first( $options['icu'], 'ICUDATA', $paths( 'relative', Rt::str( $value ) ) );
			if ( null !== $text ) {
				return array( array( 'literal', $text ) );
			}
		}
		$is_past = $value < 0 || ( 0.0 === $value && -INF === fdiv( 1, $value ) );
		$amount  = abs( $value );
		$format  = NumberFormatProto::plain( $options['icu'], $options['numberingSystem'] );
		$plural  = Plurals::select( $options['icu'], NumberFormatProto::text( NumberFormatProto::plain( 'en', 'latn', array( 'useGrouping' => false ) ), $amount ) );
		$kind    = $is_past ? 'past' : 'future';
		$pattern = Data::first( $options['icu'], 'ICUDATA', $paths( 'relativeTime', $kind, $plural ) ) ?? Data::first( $options['icu'], 'ICUDATA', $paths( 'relativeTime', $kind, 'other' ) );
		$number  = array_map( static fn ( array $part ): array => array( $part[0], $part[1], array( 'unit' => $unit ) ), NumberFormatProto::split( $format, $amount ) );
		return self::fill( $pattern, $number );
	}
}
