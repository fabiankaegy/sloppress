<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use WordPress\React\JS\Intl\{CollatorProto, Data, DateTimeFormatProto, DisplayNamesProto, DurationFormatProto, ListFormatProto, LocaleProto, NumberFormatProto, PluralRulesProto, RelativeTimeFormatProto, SegmenterProto, Service};

use function preg_match, strtr, substr;

/**
 * `Intl`, with the ICU data of PHP's intl extension.
 *
 * Without it, only what most code needs works, and only for `en-US`.
 */
final class Intl {
	/** @var array<string, class-string<Service>> */
	public const CLASSES = array(
		'Intl.Collator'           => CollatorProto::class,
		'Intl.DateTimeFormat'     => DateTimeFormatProto::class,
		'Intl.DisplayNames'       => DisplayNamesProto::class,
		'Intl.DurationFormat'     => DurationFormatProto::class,
		'Intl.ListFormat'         => ListFormatProto::class,
		'Intl.Locale'             => LocaleProto::class,
		'Intl.NumberFormat'       => NumberFormatProto::class,
		'Intl.PluralRules'        => PluralRulesProto::class,
		'Intl.RelativeTimeFormat' => RelativeTimeFormatProto::class,
		'Intl.Segmenter'          => SegmenterProto::class,
	);

	private const METHODS = array(
		'getCanonicalLocales' => 1,
		'supportedValuesOf'   => 1,
	);

	private static string $locale = 'en-US';

	/** Sets the language that code gets if it does not ask for one. */
	public static function setLocale( string $locale ): void {
		// WordPress has some that are more than a language, such as `de_DE_formal`.
		self::$locale = preg_match( '/^[a-z]{2,3}(?:[_-][A-Z][a-z]{3})?(?:[_-](?:[A-Z]{2}|\d{3}))?(?=[_-]|$)/', $locale, $match ) ? strtr( $match[0], '_', '-' ) : 'en-US';
	}

	public static function locale(): string {
		return self::$locale;
	}

	/** Creates the `Intl` object. */
	public static function create(): Obj {
		$intl = new Native( self::class, self::METHODS, proto: Realm::intrinsic( 'Object' )->get( 'prototype' ), tag: 'Intl' );
		foreach ( self::CLASSES as $name => $_ ) {
			$intl->define( substr( $name, 5 ), Realm::intrinsic( $name ), Obj::NOT_ENUMERABLE );
		}
		return $intl;
	}

	public static function getCanonicalLocales( mixed $self, mixed $locales = null ): Arr {
		return new Arr( Service::locales( $locales ) );
	}

	public static function supportedValuesOf( mixed $self, mixed $key = null ): Arr {
		$key    = Rt::str( $key );
		$values = match ( $key ) {
			'calendar' => DateTimeFormatProto::CALENDARS,
			'collation' => CollatorProto::types(),
			'currency' => array_filter( array_keys( Data::get( 'en', 'ICUDATA-curr', 'Currencies' ) ?? array() ), static fn ( string $code ): bool => 1 === preg_match( '/^[A-Z]{3}$/', $code ) ),
			'numberingSystem' => array_keys( Data::digits() ),
			'timeZone' => array( ...\DateTimeZone::listIdentifiers(), ...preg_grep( '~^Etc/GMT[+-][1-9]~', \DateTimeZone::listIdentifiers( \DateTimeZone::ALL_WITH_BC ) ) ),
			'unit' => NumberFormatProto::UNITS,
			default => Rt::fail( 'RangeError', "Invalid key : $key" ),
		};
		sort( $values, SORT_STRING );
		return new Arr( array_values( array_unique( $values ) ) );
	}
}
