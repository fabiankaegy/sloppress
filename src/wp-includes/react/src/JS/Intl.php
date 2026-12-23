<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `Intl`, with the ICU data of PHP's intl extension. Without it, everything is formatted for `en-US`. */
final class Intl {
	private static string $locale = 'en-US';

	public static function setLocale( string $locale ): void {
		self::$locale = strtr( $locale, '_', '-' );
	}

	public static function locale( mixed $locales ): string {
		if ( $locales instanceof Arr ) {
			$locales = $locales->list[0] ?? null;
		}
		return is_string( $locales ) ? $locales : self::$locale;
	}

	/** @return array<string, mixed> */
	private static function options( mixed $options ): array {
		return $options instanceof Obj ? Interop::toPhp( $options ) : array();
	}

	private static function requireExtension(): void {
		if ( ! extension_loaded( 'intl' ) ) {
			Rt::fail( 'RangeError', 'This needs the intl extension of PHP' );
		}
	}

	public static function compare( string $a, string $b, mixed $locales = null, mixed $options = null ): int {
		if ( ! class_exists( \Collator::class ) ) {
			return strcasecmp( $a, $b ) <=> 0 ?: -( strcmp( $a, $b ) <=> 0 );
		}
		static $collators = array();
		$options          = self::options( $options );
		$locale           = self::locale( $locales );
		$key              = $locale . json_encode( $options );
		if ( ! isset( $collators[ $key ] ) ) {
			$collator = new \Collator( $locale );
			$collator->setAttribute( \Collator::NUMERIC_COLLATION, ( $options['numeric'] ?? false ) ? \Collator::ON : \Collator::OFF );
			$collator->setStrength(
				match ( $options['sensitivity'] ?? 'variant' ) {
					'base' => \Collator::PRIMARY,
					'accent' => \Collator::SECONDARY,
					default => \Collator::TERTIARY,
				}
			);
			$collators[ $key ] = $collator;
		}
		return $collators[ $key ]->compare( $a, $b );
	}

	public static function formatNumber( int|float $value, mixed $locales = null, mixed $options = null ): string {
		$options  = self::options( $options );
		$style    = $options['style'] ?? 'decimal';
		$notation = $options['notation'] ?? 'standard';
		$currency = $options['currency'] ?? null;
		if ( ! class_exists( \NumberFormatter::class ) ) {
			if ( 'decimal' !== $style || 'standard' !== $notation ) {
				self::requireExtension();
			}
			$digits = $options['maximumFractionDigits'] ?? max( 3, $options['minimumFractionDigits'] ?? 0 );
			$text   = number_format( $value, $digits );
			for ( $extra = $digits - ( $options['minimumFractionDigits'] ?? 0 ); $extra > 0 && str_ends_with( $text, '0' ); $extra-- ) {
				$text = substr( $text, 0, -1 );
			}
			return rtrim( $text, '.' );
		}
		static $formatters = array();
		$locale            = self::locale( $locales );
		$key               = $locale . json_encode( $options );
		if ( ! isset( $formatters[ $key ] ) ) {
			// The number skeletons of ICU have all options of `Intl.NumberFormat`.
			$skeleton = match ( $style ) {
				'percent' => 'percent scale/100',
				'currency' => "currency/$currency" . match ( $options['currencyDisplay'] ?? 'symbol' ) {
					'code' => ' unit-width-iso-code',
					'name' => ' unit-width-full-name',
					'narrowSymbol' => ' unit-width-narrow',
					default => '',
				},
				'unit' => 'unit/' . $options['unit'] . match ( $options['unitDisplay'] ?? 'short' ) {
					'long' => ' unit-width-full-name',
					'narrow' => ' unit-width-narrow',
					default => ' unit-width-short',
				},
				default => '',
			};
			if ( 'compact' === $notation ) {
				$skeleton .= 'long' === ( $options['compactDisplay'] ?? 'short' ) ? ' compact-long' : ' compact-short';
			} elseif ( 'standard' !== $notation ) {
				$skeleton .= ' ' . $notation;
			}
			$minimum = $options['minimumFractionDigits'] ?? null;
			$maximum = $options['maximumFractionDigits'] ?? null;
			if ( isset( $options['maximumSignificantDigits'] ) || isset( $options['minimumSignificantDigits'] ) ) {
				$least     = $options['minimumSignificantDigits'] ?? 1;
				$skeleton .= ' ' . str_repeat( '@', $least ) . str_repeat( '#', ( $options['maximumSignificantDigits'] ?? 21 ) - $least );
			} elseif ( null !== $minimum || null !== $maximum || ( 'currency' !== $style && 'compact' !== $notation ) ) {
				$default   = 'percent' === $style ? 0 : ( 'currency' === $style ? self::currencyDigits( $currency ) : 3 );
				$minimum ??= 'currency' === $style ? min( $default, $maximum ?? $default ) : 0;
				$maximum ??= max( $minimum, $default );
				$skeleton .= ' .' . str_repeat( '0', $minimum ) . str_repeat( '#', $maximum - $minimum );
			}
			if ( isset( $options['minimumIntegerDigits'] ) ) {
				$skeleton .= ' integer-width/+' . str_repeat( '0', $options['minimumIntegerDigits'] );
			}
			if ( false === ( $options['useGrouping'] ?? null ) ) {
				$skeleton .= ' group-off';
			}
			$skeleton .= match ( $options['signDisplay'] ?? 'auto' ) {
				'always' => ' sign-always',
				'never' => ' sign-never',
				'exceptZero' => ' sign-except-zero',
				default => '',
			};
			// PHP only accepts skeletons as part of a message. JavaScript rounds half away from zero.
			$formatters[ $key ] = new \MessageFormatter( $locale, '{0, number, ::' . trim( $skeleton . ' rounding-mode-half-up' ) . '}' );
		}
		return $formatters[ $key ]->format( array( $value ) );
	}

	private static function currencyDigits( ?string $currency ): int {
		$formatter = new \NumberFormatter( 'en', \NumberFormatter::CURRENCY );
		$formatter->setTextAttribute( \NumberFormatter::CURRENCY_CODE, (string) $currency );
		return $formatter->getAttribute( \NumberFormatter::FRACTION_DIGITS );
	}

	/**
	 * @param string $required The parts that the result must have: `date`, `time` or `any`.
	 * @param string $defaults The parts to add when it has none: `date`, `time` or `all`.
	 */
	public static function formatDate( DateObj $date, mixed $locales, mixed $options, string $required = 'any', string $defaults = 'date' ): string {
		if ( ! is_finite( $date->time ) ) {
			return 'Invalid Date';
		}
		$options = self::options( $options );
		$zone    = isset( $options['timeZone'] ) ? new \DateTimeZone( $options['timeZone'] ) : DateObj::timezone();
		$locale  = self::locale( $locales );
		if ( ! class_exists( \IntlDateFormatter::class ) ) {
			return $date->toPhp()->setTimezone( $zone )->format( 'time' === $defaults ? 'g:i:s A' : ( 'date' === $defaults ? 'n/j/Y' : 'n/j/Y, g:i:s A' ) );
		}
		static $formatters = array();
		$key               = $locale . $zone->getName() . $required . $defaults . json_encode( $options );
		$formatters[ $key ] ??= self::dateFormatter( $locale, $zone, $options, $required, $defaults );
		return $formatters[ $key ]->format( (float) $date->time / 1000 );
	}

	private static function dateFormatter( string $locale, \DateTimeZone $zone, array $options, string $required, string $defaults ): \IntlDateFormatter {
		$styles = array(
			'full'   => \IntlDateFormatter::FULL,
			'long'   => \IntlDateFormatter::LONG,
			'medium' => \IntlDateFormatter::MEDIUM,
			'short'  => \IntlDateFormatter::SHORT,
		);
		if ( isset( $options['dateStyle'] ) || isset( $options['timeStyle'] ) ) {
			return new \IntlDateFormatter( $locale, $styles[ $options['dateStyle'] ?? '' ] ?? \IntlDateFormatter::NONE, $styles[ $options['timeStyle'] ?? '' ] ?? \IntlDateFormatter::NONE, $zone );
		}
		$date_parts = array_intersect_key( $options, array_flip( array( 'weekday', 'year', 'month', 'day' ) ) );
		$time_parts = array_intersect_key( $options, array_flip( array( 'hour', 'minute', 'second', 'fractionalSecondDigits', 'dayPeriod' ) ) );
		if ( ! ( 'time' !== $required && $date_parts ) && ! ( 'date' !== $required && $time_parts ) ) {
			if ( 'time' !== $defaults ) {
				$options += array(
					'year'  => 'numeric',
					'month' => 'numeric',
					'day'   => 'numeric',
				);
			}
			if ( 'date' !== $defaults ) {
				$options += array(
					'hour'   => 'numeric',
					'minute' => 'numeric',
					'second' => 'numeric',
				);
			}
		}
		$hour = 'j';
		if ( isset( $options['hour12'] ) ) {
			$hour = $options['hour12'] ? 'h' : 'H';
		} elseif ( isset( $options['hourCycle'] ) ) {
			$hour = array(
				'h11' => 'K',
				'h12' => 'h',
				'h23' => 'H',
				'h24' => 'k',
			)[ $options['hourCycle'] ];
		}
		$widths   = array(
			'numeric' => 1,
			'2-digit' => 2,
			'short'   => 3,
			'long'    => 4,
			'narrow'  => 5,
		);
		$skeleton = '';
		foreach (
			array(
				'era'          => 'G',
				'year'         => 'y',
				'month'        => 'M',
				'weekday'      => 'E',
				'day'          => 'd',
				'hour'         => $hour,
				'minute'       => 'm',
				'second'       => 's',
				'timeZoneName' => 'z',
			) as $part => $letter
		) {
			if ( isset( $options[ $part ] ) ) {
				$skeleton .= str_repeat( $letter, 'timeZoneName' === $part && 'short' === $options[ $part ] ? 1 : $widths[ $options[ $part ] ] );
			}
		}
		$skeleton .= str_repeat( 'S', (int) ( $options['fractionalSecondDigits'] ?? 0 ) );
		$pattern   = new \IntlDatePatternGenerator( $locale )->getBestPattern( $skeleton );
		return new \IntlDateFormatter( $locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $zone, null, $pattern );
	}

	public static function zoneName( \DateTimeImmutable $date ): string {
		return class_exists( \IntlDateFormatter::class )
			? new \IntlDateFormatter( self::$locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $date->getTimezone(), null, 'zzzz' )->format( $date )
			: $date->format( 'T' );
	}

	/** Creates the `Intl` object. */
	public static function create(): Obj {
		$classes = array(
			'NumberFormat'   => static fn ( mixed $locales, mixed $options ): array => array(
				'format' => new Func( static fn ( mixed $self, mixed $value = null ): string => self::formatNumber( Rt::num( $value ), $locales, $options ), 'format', 1 ),
			),
			'DateTimeFormat' => static fn ( mixed $locales, mixed $options ): array => array(
				'format' => new Func(
					static fn ( mixed $self, mixed $value = null ): string => self::formatDate( $value instanceof DateObj ? $value : new DateObj( null === $value ? DateObj::now() : Rt::num( $value ) ), $locales, $options ),
					'format',
					1
				),
			),
			'Collator'       => static fn ( mixed $locales, mixed $options ): array => array(
				'compare' => new Func( static fn ( mixed $self, mixed $a = null, mixed $b = null ): int => self::compare( Rt::str( $a ), Rt::str( $b ), $locales, $options ), 'compare', 2 ),
			),
			'PluralRules'    => static fn ( mixed $locales, mixed $options ): array => array(
				'select' => new Func( static fn ( mixed $self, mixed $value = null ): string => self::plural( Rt::num( $value ), $locales, $options ), 'select', 1 ),
			),
			'ListFormat'     => static fn ( mixed $locales, mixed $options ): array => array(
				'format' => new Func( static fn ( mixed $self, mixed $values = null ): string => self::formatList( Rt::list( $values ), $options ), 'format', 1 ),
			),
		);
		$intl    = new Obj();
		foreach ( $classes as $name => $methods ) {
			$class = new Func( static fn (): mixed => null, $name );

			$class->construct = static function ( Obj $target, mixed $locales = null, mixed $options = null ) use ( $methods ): Obj {
				$object = new Obj( $methods( $locales, $options ), Rt::targetPrototype( $target ) );
				$object->define(
					'resolvedOptions',
					new Func(
						static fn (): Obj => new Obj(
							array(
								'locale'   => self::locale( $locales ),
								'timeZone' => self::options( $options )['timeZone'] ?? DateObj::timezone()->getName(),
							)
						)
					)
				);
				return $object;
			};
			// These also work without `new`.
			$class->call = static fn ( mixed $self, mixed ...$arguments ): Obj => ( $class->construct )( $class, ...$arguments );
			$intl->define( $name, $class, Obj::NOT_ENUMERABLE );
		}
		return $intl;
	}

	private static function plural( int|float $value, mixed $locales, mixed $options ): string {
		$type = 'ordinal' === ( self::options( $options )['type'] ?? 'cardinal' ) ? 'selectordinal' : 'plural';
		if ( ! class_exists( \MessageFormatter::class ) ) {
			return 1 === $value && 'plural' === $type ? 'one' : 'other';
		}
		$cases = implode( ' ', array_map( static fn ( string $case ): string => "$case {{$case}}", array( 'zero', 'one', 'two', 'few', 'many', 'other' ) ) );
		return \MessageFormatter::formatMessage( self::locale( $locales ), "{0, $type, $cases}", array( $value ) );
	}

	/** ICU's lists are not available in PHP, so this only knows English. */
	private static function formatList( array $values, mixed $options ): string {
		$values  = array_map( Rt::str( ... ), $values );
		$options = self::options( $options );
		$word    = 'disjunction' === ( $options['type'] ?? '' ) ? 'or' : 'and';
		$last    = array_pop( $values );
		if ( ! $values ) {
			return (string) $last;
		}
		return implode( ', ', $values ) . ( count( $values ) > 1 ? ',' : '' ) . " $word $last";
	}
}
