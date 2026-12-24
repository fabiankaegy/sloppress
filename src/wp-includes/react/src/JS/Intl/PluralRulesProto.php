<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use WordPress\React\JS\{Arr, Obj, Rt};

use function in_array, is_nan;

/** `Intl.PluralRules` */
final class PluralRulesProto extends Service {
	use Digits;

	public const TAG     = 'Intl.PluralRules';
	public const METHODS = array(
		'resolvedOptions' => 0,
		'select'          => 1,
		'selectRange'     => 2,
	);

	protected const RESOLVED = array( 'locale', 'type', 'notation', 'compactDisplay', 'minimumIntegerDigits', 'minimumFractionDigits', 'maximumFractionDigits', 'minimumSignificantDigits', 'maximumSignificantDigits', 'pluralCategories', 'roundingIncrement', 'roundingMode', 'roundingPriority', 'trailingZeroDisplay' );

	public static function make( Obj $target, mixed $locales = null, mixed $options = null ): Formatter {
		$self    = self::create( $target, array() );
		$locales = self::locales( $locales );
		$options = self::coerce( $options );
		self::matcher( $options );
		$type     = self::choice( $options, 'type', array( 'cardinal', 'ordinal' ), 'cardinal' );
		$notation = self::choice( $options, 'notation', array( 'standard', 'scientific', 'engineering', 'compact' ), 'standard' );
		$compact  = self::choice( $options, 'compactDisplay', array( 'short', 'long' ), 'short' );
		$resolved = self::resolve( $locales );

		$self->options = array(
			'type'     => $type,
			'notation' => $notation,
		) + ( 'compact' === $notation ? array( 'compactDisplay' => $compact ) : array() ) + $resolved + self::digits( $options, 0, 3, $notation );
		return $self;
	}

	public static function resolvedOptions( mixed $self ): Obj {
		$options    = self::self( $self )->options;
		$categories = array_keys( Plurals::rules( $options['icu'], 'ordinal' === $options['type'] ) );
		return self::visible( array( 'pluralCategories' => new Arr( array_values( array_intersect( Plurals::CATEGORIES, $categories ) ) ) ) + $options );
	}

	public static function select( mixed $self, mixed $value = null ): string {
		return self::category( self::self( $self )->options, NumberFormatProto::value( $value ) );
	}

	public static function selectRange( mixed $self, mixed $start = null, mixed $end = null ): string {
		$options = self::self( $self )->options;
		if ( null === $start || null === $end ) {
			Rt::fail( 'TypeError', 'start and end must not be undefined' );
		}
		$start = NumberFormatProto::value( $start );
		$end   = NumberFormatProto::value( $end );
		if ( is_nan( (float) $start ) || is_nan( (float) $end ) ) {
			Rt::fail( 'RangeError', 'Invalid number value' );
		}
		return Plurals::range( $options['icu'], self::category( $options, $start ), self::category( $options, $end ) );
	}

	private static function category( array $options, int|float|string $value ): string {
		// The rules look at the digits after rounding.
		$plain    = array(
			'icu'             => 'en',
			'numberingSystem' => 'latn',
			'style'           => 'decimal',
			'useGrouping'     => false,
			'signDisplay'     => 'auto',
		) + $options;
		$number   = '';
		$exponent = 0;
		foreach ( NumberFormatProto::split( $plain, $value ) as [ $type, $text ] ) {
			if ( in_array( $type, array( 'integer', 'decimal', 'fraction', 'infinity', 'nan' ), true ) ) {
				$number .= $text;
			} elseif ( 'compact' === $type ) {
				$exponent = array(
					'K' => 3,
					'M' => 6,
					'B' => 9,
					'T' => 12,
				)[ strtoupper( $text[0] ) ] ?? 0;
				$exponent = 'thousand' === $text ? 3 : ( 'trillion' === $text ? 12 : $exponent );
			} elseif ( 'exponentInteger' === $type ) {
				$exponent = (int) $text;
			}
		}
		return Plurals::select( $options['icu'], $number, 'ordinal' === $options['type'], $exponent );
	}
}
