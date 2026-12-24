<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use WordPress\React\JS\{Arr, DateObj, Func, Obj, Rt};

use function array_slice, count, explode, implode, in_array, is_array, is_int, max, min, preg_match, preg_replace, str_replace, strlen, strtr, substr, trim;

/** `Intl.DateTimeFormat` */
final class DateTimeFormatProto extends Service {
	public const TAG         = 'Intl.DateTimeFormat';
	public const IS_FUNCTION = true;
	public const METHODS     = array(
		'formatRange'        => 2,
		'formatRangeToParts' => 2,
		'formatToParts'      => 1,
		'resolvedOptions'    => 0,
	);
	public const GETTERS     = array( 'format' );

	public const CALENDARS = array( 'buddhist', 'chinese', 'coptic', 'dangi', 'ethioaa', 'ethiopic', 'gregory', 'hebrew', 'indian', 'islamic-civil', 'islamic-tbla', 'islamic-umalqura', 'iso8601', 'japanese', 'persian', 'roc' );

	protected const HAS_LEGACY = true;

	protected const RESOLVED = array( 'locale', 'calendar', 'numberingSystem', 'timeZone', 'hourCycle', 'hour12', 'weekday', 'era', 'year', 'month', 'day', 'dayPeriod', 'hour', 'minute', 'second', 'fractionalSecondDigits', 'timeZoneName', 'dateStyle', 'timeStyle' );

	/** The parts of a date, their possible widths, and the letter that ICU has for them. */
	private const FIELDS = array(
		'weekday'                => array( 'E', array( 'narrow', 'short', 'long' ) ),
		'era'                    => array( 'G', array( 'narrow', 'short', 'long' ) ),
		'year'                   => array( 'y', array( '2-digit', 'numeric' ) ),
		'month'                  => array( 'M', array( '2-digit', 'numeric', 'narrow', 'short', 'long' ) ),
		'day'                    => array( 'd', array( '2-digit', 'numeric' ) ),
		'dayPeriod'              => array( 'B', array( 'narrow', 'short', 'long' ) ),
		'hour'                   => array( 'j', array( '2-digit', 'numeric' ) ),
		'minute'                 => array( 'm', array( '2-digit', 'numeric' ) ),
		'second'                 => array( 's', array( '2-digit', 'numeric' ) ),
		'fractionalSecondDigits' => array( 'S', array() ),
		'timeZoneName'           => array( 'z', array( 'short', 'long', 'shortOffset', 'longOffset', 'shortGeneric', 'longGeneric' ) ),
	);

	private const WIDTHS = array(
		'numeric' => 1,
		'2-digit' => 2,
		'short'   => 3,
		'long'    => 4,
		'narrow'  => 5,
	);

	private const ZONES = array(
		'short'        => 'z',
		'long'         => 'zzzz',
		'shortOffset'  => 'O',
		'longOffset'   => 'OOOO',
		'shortGeneric' => 'v',
		'longGeneric'  => 'vvvv',
	);

	private const CYCLES = array(
		'h11' => 'K',
		'h12' => 'h',
		'h23' => 'H',
		'h24' => 'k',
	);

	/** What each letter of a pattern is. */
	private const TYPES = array(
		'G' => 'era',
		'y' => 'year',
		'Y' => 'year',
		'u' => 'year',
		'r' => 'relatedYear',
		'U' => 'yearName',
		'M' => 'month',
		'L' => 'month',
		'd' => 'day',
		'E' => 'weekday',
		'c' => 'weekday',
		'e' => 'weekday',
		'a' => 'dayPeriod',
		'b' => 'dayPeriod',
		'B' => 'dayPeriod',
		'h' => 'hour',
		'H' => 'hour',
		'K' => 'hour',
		'k' => 'hour',
		'm' => 'minute',
		's' => 'second',
		'S' => 'fractionalSecond',
		'z' => 'timeZoneName',
		'O' => 'timeZoneName',
		'v' => 'timeZoneName',
		'V' => 'timeZoneName',
		'Z' => 'timeZoneName',
		'X' => 'timeZoneName',
		'x' => 'timeZoneName',
	);

	public static function make( Obj $target, mixed $locales = null, mixed $options = null ): Formatter {
		$self          = self::create( $target, array() );
		$self->options = self::options( $locales, $options, 'any', 'date' );
		return $self;
	}

	// Names.

	/** Returns the name that JavaScript has for a calendar of ICU. */
	public static function calendarType( string $name ): string {
		return 'gregorian' === $name ? 'gregory' : ( Data::table( 'keyTypeData', 'typeMap', 'calendar', $name ) ?: $name );
	}

	/** Returns the name that ICU has for a calendar of JavaScript. */
	public static function calendarName( string $type ): string {
		return array(
			'gregory' => 'gregorian',
			'ethioaa' => 'ethiopic-amete-alem',
		)[ $type ] ?? $type;
	}

	/** Returns the standard form of a time zone, or `null` if there is none with this name. */
	public static function zone( string $name ): ?string {
		static $zones = null;
		if ( preg_match( '/^([+-])([01]\d|2[0-3])(?::?([0-5]\d))?$/D', $name, $match ) ) {
			$zone = "$match[1]$match[2]:" . ( $match[3] ?? '00' );
			return '-00:00' === $zone ? '+00:00' : $zone;
		}
		if ( null === $zones ) {
			$zones = array();
			foreach ( \DateTimeZone::listIdentifiers( \DateTimeZone::ALL_WITH_BC ) as $zone ) {
				$zones[ strtolower( $zone ) ] = $zone;
			}
		}
		return $zones[ strtolower( $name ) ] ?? null;
	}

	// Options.

	private static function options( mixed $locales, mixed $options, string $required, string $defaults ): array {
		return self::remember( $locales, $options, static fn (): array => self::read( self::locales( $locales ), self::coerce( $options ), $required, $defaults ), "$required $defaults" );
	}

	/**
	 * @param list<string> $locales
	 * @param string       $required The parts that it needs to have: `date`, `time` or `any`.
	 * @param string       $defaults The parts to add when it has none: `date`, `time` or `all`.
	 * @return array<string, mixed>
	 */
	private static function read( array $locales, Obj $options, string $required, string $defaults ): array {
		self::matcher( $options );
		$calendar  = self::keyword( $options, 'calendar' );
		$numbering = self::keyword( $options, 'numberingSystem' );
		$hour12    = self::flag( $options, 'hour12' );
		$cycle     = self::choice( $options, 'hourCycle', array_keys( self::CYCLES ) );
		$resolved  = self::resolve(
			$locales,
			array(
				'ca' => $calendar,
				'hc' => $cycle,
				'nu' => $numbering,
			),
			array(
				'ca' => static fn ( string $value ): bool => in_array( $value, self::CALENDARS, true ),
			) + ( null === $hour12 ? array( 'hc' => static fn ( string $value ): bool => isset( self::CYCLES[ $value ] ) ) : array() ) + array(
				'nu' => self::isNumbering( ... ),
			)
		);
		$zone      = $options->get( 'timeZone' );
		$name      = null === $zone ? DateObj::timezone()->getName() : Rt::str( $zone );
		$zone      = self::zone( $name ) ?? Rt::fail( 'RangeError', "Invalid time zone specified: $name" );

		$fields = array();
		foreach ( self::FIELDS as $field => [ , $values ] ) {
			$fields[ $field ] = 'fractionalSecondDigits' === $field ? self::number( $options->get( $field ), $field, 1, 3 ) : self::choice( $options, $field, $values );
		}
		$fields = array_filter( $fields, static fn ( mixed $value ): bool => null !== $value );
		self::choice( $options, 'formatMatcher', array( 'basic', 'best fit' ) );
		$styles     = array( 'full', 'long', 'medium', 'short' );
		$date_style = self::choice( $options, 'dateStyle', $styles );
		$time_style = self::choice( $options, 'timeStyle', $styles );

		$icu       = $resolved['icu'];
		$customs   = Tag::from( strtr( $icu, '_', '-' ) );
		$calendar  = $resolved['ca'] ?? self::defaultCalendar( $customs );
		$numbering = $resolved['nu'] ?? self::numbering( $icu );
		$result    = array(
			'locale'          => $resolved['locale'],
			'icu'             => self::icuName(
				$icu,
				array(
					'calendar' => self::calendarName( $calendar ),
					'numbers'  => $numbering,
				)
			),
			'calendar'        => $calendar,
			'numberingSystem' => $numbering,
			'timeZone'        => $zone,
		);
		$cycle     = $resolved['hc'] ?? null;
		if ( null !== $hour12 ) {
			$cycle = $hour12 ? ( 'JP' === $customs->region || 'ja' === $customs->language ? 'h11' : 'h12' ) : 'h23';
		}

		if ( null !== $date_style || null !== $time_style ) {
			if ( $fields ) {
				Rt::fail( 'TypeError', "Can't set option " . array_key_first( $fields ) . ' when ' . ( null !== $date_style ? 'dateStyle' : 'timeStyle' ) . ' is used' );
			}
			if ( ( 'date' === $required && null !== $time_style ) || ( 'time' === $required && null !== $date_style ) ) {
				Rt::fail( 'TypeError', 'Invalid option : ' . ( 'date' === $required ? 'timeStyle' : 'dateStyle' ) );
			}
			$pattern = self::stylePattern( $result['icu'], $date_style, $time_style, $cycle );
		} else {
			$date = array_flip( array( 'weekday', 'year', 'month', 'day' ) );
			$time = array_flip( array( 'dayPeriod', 'hour', 'minute', 'second', 'fractionalSecondDigits' ) );
			if ( ! ( 'time' !== $required && array_intersect_key( $fields, $date ) ) && ! ( 'date' !== $required && array_intersect_key( $fields, $time ) ) ) {
				$fields += array_fill_keys( array( ...( 'time' !== $defaults ? array( 'year', 'month', 'day' ) : array() ), ...( 'date' !== $defaults ? array( 'hour', 'minute', 'second' ) : array() ) ), 'numeric' );
			}
			$pattern = self::fieldPattern( $result['icu'], $fields, $cycle );
		}

		$result += array(
			'pattern'   => $pattern,
			'numerals'  => null === $date_style ? array() : self::numerals( $result['icu'], $calendar, array_search( $date_style, $styles, true ) ),
			'dateStyle' => $date_style,
			'timeStyle' => $time_style,
		);
		$widths  = array_flip( self::WIDTHS );
		$is_own  = null === $date_style && null === $time_style;
		foreach ( self::tokens( $pattern ) as [ $letter, $length ] ) {
			$field = self::TYPES[ $letter ] ?? '';
			if ( 'hour' === $field ) {
				$result['hourCycle'] = array_search( $letter, self::CYCLES, true );
				$result['hour12']    = 'h' === $letter || 'K' === $letter;
			}
			if ( ! $is_own || '' === $letter ) {
				continue;
			}
			if ( 'fractionalSecond' === $field ) {
				$result['fractionalSecondDigits'] = $length;
			} elseif ( 'timeZoneName' === $field ) {
				$result['timeZoneName'] = $fields['timeZoneName'] ?? 'short';
			} elseif ( 'relatedYear' === $field || 'yearName' === $field ) {
				$result['year'] = $fields['year'] ?? 'numeric';
			} elseif ( 'dayPeriod' !== $field && ( 'era' !== $field || $length > 2 || isset( $fields['era'] ) ) ) {
				$result[ $field ] = $widths[ in_array( $field, array( 'weekday', 'era' ), true ) ? max( 3, $length ) : $length ] ?? 'numeric';
			} elseif ( isset( $fields[ $field ] ) ) {
				$result[ $field ] = $fields[ $field ];
			}
		}
		return $result;
	}

	private static function defaultCalendar( Tag $tag ): string {
		$tag->maximize();
		return self::calendarType( Data::table( 'supplementalData', 'calendarPreferenceData', $tag->region )[0] ?? 'gregorian' );
	}

	// Patterns.

	/** @return list<array{0: string, 1: int, 2: string}> The letter of each field, how often it is there, and the original. Text has no letter. */
	private static function tokens( string $pattern ): array {
		$tokens = array();
		preg_match_all( "/([a-zA-Z])\\1*|(?:'(?:[^']|'')*'|[^a-zA-Z'])+/u", $pattern, $matches );
		foreach ( $matches[0] as $index => $text ) {
			$tokens[] = array( $matches[1][ $index ], strlen( $text ), $text );
		}
		return $tokens;
	}

	/** @param list<array{0: string, 1: int, 2: string}> $tokens */
	private static function pattern( array $tokens ): string {
		return implode( '', array_column( $tokens, 2 ) );
	}

	/** Returns the pattern for a combination of fields. */
	private static function fieldPattern( string $icu, array $fields, ?string $cycle ): string {
		if ( ! Data::isAvailable() ) {
			return English::pattern( $fields, $cycle );
		}
		$skeleton = '';
		$is_long  = in_array( $cycle ?? self::cycle( $icu ), array( 'h23', 'h24' ), true );
		foreach ( $fields as $field => $width ) {
			$letter    = self::FIELDS[ $field ][0];
			$skeleton .= match ( $field ) {
				'fractionalSecondDigits' => str_repeat( 'S', $width ),
				'timeZoneName' => self::ZONES[ $width ],
				'hour' => str_repeat( $is_long ? 'H' : 'h', self::WIDTHS[ $width ] ),
				// Only a clock with twelve hours needs it.
				'dayPeriod' => $is_long && isset( $fields['hour'] ) ? '' : str_repeat( 'B', 'short' === $width ? 1 : self::WIDTHS[ $width ] ),
				default => str_repeat( $letter, self::WIDTHS[ $width ] ),
			};
		}
		$pattern = self::generate( $icu, $skeleton );
		$is_own  = $is_long === in_array( self::cycle( $icu ), array( 'h23', 'h24' ), true );
		$is_own  = $is_own && ( ! isset( $fields['timeZoneName'] ) || isset( $fields['second'] ) );
		$has_two = $is_own && in_array( '2-digit', array( $fields['minute'] ?? '', $fields['second'] ?? '' ), true );
		$hour    = $fields['hour'] ?? '';
		// The pattern decides, unless code asks for exact widths. PHP cannot tell that to ICU.
		return self::adapt( $pattern, $cycle, '2-digit' === $hour ? 2 : ( $has_two ? 1 : null ) );
	}

	/** Returns the best pattern of a language for some fields, such as `d. MMMM` for `MMMMd`. */
	private static function generate( string $icu, string $skeleton ): string {
		static $patterns             = array();
		return $patterns[ $icu ][ $skeleton ] ??= (string) new \IntlDatePatternGenerator( $icu )->getBestPattern( $skeleton );
	}

	/** Returns the hour cycle that a language prefers. */
	private static function cycle( string $icu ): string {
		static $cycles    = array();
		$cycles[ $icu ] ??= (string) array_search( trim( preg_replace( "/'[^']*'|[^hHkK]/", '', self::generate( $icu, 'j' ) ) )[0], self::CYCLES, true );
		return $cycles[ $icu ];
	}

	/** Changes the hours of a pattern. */
	private static function adapt( string $pattern, ?string $cycle, ?int $width = null ): string {
		$tokens = self::tokens( $pattern );
		foreach ( $tokens as $index => [ $letter, $length ] ) {
			if ( 'hour' === ( self::TYPES[ $letter ] ?? '' ) ) {
				$tokens[ $index ][2] = str_repeat( null === $cycle ? $letter : self::CYCLES[ $cycle ], $width ?? $length );
			}
		}
		return self::pattern( $tokens );
	}

	private static function stylePattern( string $icu, ?string $date_style, ?string $time_style, ?string $cycle ): string {
		if ( ! Data::isAvailable() ) {
			return English::stylePattern( $date_style, $time_style, $cycle );
		}
		$styles = array(
			'full'   => \IntlDateFormatter::FULL,
			'long'   => \IntlDateFormatter::LONG,
			'medium' => \IntlDateFormatter::MEDIUM,
			'short'  => \IntlDateFormatter::SHORT,
			''       => \IntlDateFormatter::NONE,
		);
		$get     = static fn ( ?string $date, ?string $time ): string => new \IntlDateFormatter( $icu, $styles[ (string) $date ], $styles[ (string) $time ], 'UTC', \IntlDateFormatter::TRADITIONAL )->getPattern();
		$pattern = $get( $date_style, $time_style );
		if ( null === $time_style || null === $cycle ) {
			return $pattern;
		}
		$time    = $get( null, $time_style );
		$is_long = 'h23' === $cycle || 'h24' === $cycle;
		$is_same = $is_long === ( 1 === preg_match( '/[Hk]/', preg_replace( "/'[^']*'/", '', $time ) ) );
		if ( $is_same ) {
			return self::adapt( $pattern, $cycle );
		}
		$skeleton = ( $is_long ? 'H' : 'h' ) . 'mm' . array(
			'full'   => 'sszzzz',
			'long'   => 'ssz',
			'medium' => 'ss',
			'short'  => '',
		)[ $time_style ];
		return str_replace( $time, self::adapt( self::generate( $icu, $skeleton ), $cycle, preg_match( '/([Hhk])\1/', $time ) ? 2 : null ), $pattern );
	}

	/** @return array<string, string> The numerals of a calendar that are not those of the language, by the letter of the field. */
	private static function numerals( string $icu, string $calendar, int $style ): array {
		$name    = self::calendarName( $calendar );
		$pattern = Data::first( $icu, 'ICUDATA', array( array( 'calendar', $name, 'DateTimePatterns' ) ) )[ 4 + $style ] ?? '';
		$result  = array();
		foreach ( is_array( $pattern ) ? explode( ';', $pattern[1] ) : array() as $rule ) {
			[ $numbers, $letter ] = array( ...array_reverse( explode( '=', $rule ) ), '' );
			$result[ $letter ]    = $numbers;
		}
		return $result;
	}

	// Formatting.

	/** `toLocaleString()` and similar methods of dates. */
	public static function toText( DateObj $date, mixed $locales, mixed $options, string $required, string $defaults ): string {
		if ( ! is_finite( $date->time ) ) {
			return 'Invalid Date';
		}
		return self::text( self::options( $locales, $options, $required, $defaults ), $date->time );
	}

	/** Returns the name of a time zone, such as "Central European Standard Time". */
	public static function zoneName( \DateTimeImmutable $date ): string {
		return Data::isAvailable()
			? new \IntlDateFormatter( \WordPress\React\JS\Intl::locale(), \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $date->getTimezone(), null, 'zzzz' )->format( $date )
			: $date->format( 'T' );
	}

	private static function time( mixed $value ): int {
		$time = DateObj::clip( null === $value ? DateObj::now() : Rt::num( $value ) );
		return is_int( $time ) ? $time : Rt::fail( 'RangeError', 'Invalid time value' );
	}

	public static function format( mixed $self ): Func {
		$self = self::self( $self );
		return self::bind( $self, static fn ( mixed $value = null ): string => self::text( $self->options, self::time( $value ) ), 1 );
	}

	public static function formatToParts( mixed $self, mixed $value = null ): Arr {
		$options = self::self( $self )->options;
		return self::parts( self::fields( $options, $options['pattern'], self::time( $value ) ) );
	}

	public static function formatRange( mixed $self, mixed $start = null, mixed $end = null ): string {
		return self::join( self::range( self::self( $self )->options, $start, $end ) );
	}

	public static function formatRangeToParts( mixed $self, mixed $start = null, mixed $end = null ): Arr {
		return self::parts( self::range( self::self( $self )->options, $start, $end ) );
	}

	private static function text( array $options, int $time ): string {
		return $options['numerals']
			? self::join( self::fields( $options, $options['pattern'], $time ) )
			: self::plain( self::formatter( $options, $options['pattern'] )->format( $time / 1000 ) );
	}

	/** Browsers do not use the narrow spaces of ICU, because too much code expects normal ones. Node.js keeps U+2009. */
	private static function plain( string $text ): string {
		return str_replace( array( "\u{202F}", "\u{2009}" ), ' ', $text );
	}

	/** Returns the formatter of ICU, or something that works like it. */
	private static function formatter( array $options, string $pattern ): object {
		static $formatters = array();
		$key               = "{$options['icu']} {$options['timeZone']} $pattern";
		if ( isset( $formatters[ $key ] ) ) {
			return $formatters[ $key ];
		}
		if ( ! Data::isAvailable() ) {
			return $formatters[ $key ] = English::formatter( self::tokens( $pattern ), new \DateTimeZone( $options['timeZone'] ) );
		}
		// Some calendars have their own numerals, but only for the day, for example.
		$icu     = $options['icu'];
		$numbers = $options['numerals'][ $pattern[0] ] ?? $options['numerals'][''] ?? null;
		if ( null !== $numbers && 1 === count( self::tokens( $pattern ) ) ) {
			$icu = preg_replace( '/(?<=numbers=)\w+/', $numbers, $icu );
		}
		return $formatters[ $key ] = new \IntlDateFormatter( $icu, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, self::icuZone( $options ), self::calendar( $options ), $pattern );
	}

	private static function icuZone( array $options ): \IntlTimeZone {
		$zone = $options['timeZone'];
		return \IntlTimeZone::createTimeZone( '+' === $zone[0] || '-' === $zone[0] ? "GMT$zone" : $zone );
	}

	private static function calendar( array $options ): \IntlCalendar {
		// The one of ISO only has other weeks.
		$calendar = \IntlCalendar::createInstance( self::icuZone( $options ), str_replace( 'calendar=iso8601', 'calendar=gregorian', $options['icu'] ) );
		if ( $calendar instanceof \IntlGregorianCalendar ) {
			// JavaScript has no Julian calendar for the time before 1582.
			$calendar->setGregorianChange( -8.64e15 );
		}
		return $calendar;
	}

	/** @return list<array{0: string, 1: string}> */
	private static function fields( array $options, string $pattern, int $time ): array {
		$parts = array();
		foreach ( self::tokens( $pattern ) as [ $letter, , $text ] ) {
			if ( '' === $letter ) {
				$parts[] = array( 'literal', strtr( preg_replace( "/'((?:[^']|'')+)'/", '$1', $text ), array( "''" => "'" ) ) );
			} else {
				$parts[] = array( self::TYPES[ $letter ] ?? 'unknown', (string) self::formatter( $options, $text )->format( $time / 1000 ) );
			}
		}
		return array_map( static fn ( array $part ): array => array( $part[0], self::plain( $part[1] ) ), $parts );
	}

	// Ranges.

	/** @return list<array> */
	private static function range( array $options, mixed $start, mixed $end ): array {
		if ( null === $start || null === $end ) {
			Rt::fail( 'TypeError', 'startDate or endDate cannot be undefined' );
		}
		$start = Rt::num( $start );
		$end   = Rt::num( $end );
		$start = self::time( $start );
		$end   = self::time( $end );
		Data::demand();

		$mark       = static fn ( array $parts, string $source ): array => array_map( static fn ( array $part ): array => array( $part[0], $part[1], array( 'source' => $source ) ), $parts );
		$difference = self::difference( $options, $start, $end );
		[ $single, $patterns ] = null === $difference ? array( '', array() ) : self::interval( $options, $difference );
		if ( self::fields( $options, $single, $start ) === self::fields( $options, $single, $end ) ) {
			return $mark( self::fields( $options, $options['pattern'], $start ), 'shared' );
		}
		return array(
			...$mark( self::fields( $options, $patterns[0], $start ), 'shared' ),
			...$mark( self::fields( $options, $patterns[1], $start ), 'startRange' ),
			...$mark( self::fields( $options, $patterns[2], $end ), 'shared' ),
			...$mark( self::fields( $options, $patterns[3], $end ), 'endRange' ),
			...$mark( self::fields( $options, $patterns[4], $end ), 'shared' ),
		);
	}

	/** Returns the letter of the largest field that two dates do not share. */
	private static function difference( array $options, int $start, int $end ): ?string {
		$calendar = self::calendar( $options );
		$values   = array();
		foreach ( array( $start, $end ) as $time ) {
			$calendar->setTime( (float) $time );
			$values[] = array_map(
				$calendar->get( ... ),
				array(
					'G' => \IntlCalendar::FIELD_ERA,
					'y' => \IntlCalendar::FIELD_YEAR,
					'M' => \IntlCalendar::FIELD_MONTH,
					'd' => \IntlCalendar::FIELD_DATE,
					'a' => \IntlCalendar::FIELD_AM_PM,
					'h' => \IntlCalendar::FIELD_HOUR,
					'm' => \IntlCalendar::FIELD_MINUTE,
					's' => \IntlCalendar::FIELD_SECOND,
					'S' => \IntlCalendar::FIELD_MILLISECOND,
				)
			);
		}
		foreach ( $values[0] as $letter => $value ) {
			if ( $value !== $values[1][ $letter ] ) {
				return $letter;
			}
		}
		return null;
	}

	private static function intervals( array $options, string ...$path ): mixed {
		$name = substr( strrchr( strtok( $options['icu'], ';' ), '=' ), 1 );
		foreach ( array_unique( array( $name, 'generic', 'gregorian' ) ) as $calendar ) {
			$value = Data::first( $options['icu'], 'ICUDATA', array( array( 'calendar', $calendar, 'intervalFormats', ...$path ) ) );
			if ( null !== $value ) {
				return $value;
			}
		}
		return null;
	}

	/**
	 * Returns the patterns for a range, in the way of ICU. PHP does not have that part of it.
	 *
	 * @param string $difference The letter of the largest field that is different.
	 * @return array{0: string, 1: list<string>} The pattern for only one date, and the ones for what is before the first
	 *                                           date, the first date, what is between them, the second date, and the rest.
	 */
	private static function interval( array $options, string $difference ): array {
		$date = array();
		$time = array();
		foreach ( self::tokens( $options['pattern'] ) as [ $letter, $length ] ) {
			$letter = array(
				'L' => 'M',
				'c' => 'E',
				'r' => 'y',
				'U' => 'y',
				'K' => 'h',
				'k' => 'H',
			)[ $letter ] ?? $letter;
			if ( in_array( $letter, array( 'G', 'y', 'M', 'E', 'd' ), true ) ) {
				$date[ $letter ] = $length;
			} elseif ( '' !== $letter && 'a' !== $letter ) {
				$time[ $letter ] = in_array( $letter, array( 'h', 'H', 'm', 's' ), true ) ? 1 : $length;
			}
		}

		$is_other_day = in_array( $difference, array( 'G', 'y', 'M', 'd' ), true );
		if ( $time ) {
			$is_unclear = ! $date || ( ! isset( $date['y'], $date[ $difference ] ) && ( isset( $time['h'] ) || isset( $time['H'] ) ) );
		} else {
			$is_unclear = isset( $date['d'] ) && ! isset( $date['y'] ) && ( isset( $date['M'] ) || ! isset( $date['E'] ) );
		}
		if ( $is_other_day && $is_unclear ) {
			// It has to say what is different.
			$letters = array( 'd', 'M', 'y' );
			$place   = array_search( $difference, $letters, true );
			$date   += array_fill_keys( $date && false !== $place ? array_slice( $letters, 0, $place + 1 ) : $letters, 1 );
		}

		// Other calendars have it in the pattern, or do not show it.
		if ( 'G' === $difference && 'gregory' === $options['calendar'] && isset( $date['y'] ) ) {
			$date += array( 'G' => 1 );
		}

		$single   = self::bestPattern( $options, $date + $time );
		$fallback = self::intervals( $options, 'fallback' ) ?? '{0} – {1}';
		$join     = static function ( string $pattern ) use ( $fallback ): array {
			// Text before the first field and after the last one is not part of a date.
			$tokens = self::tokens( $pattern );
			$places = array_keys( array_filter( array_column( $tokens, 0 ) ) );
			$before = self::pattern( array_slice( $tokens, 0, $places[0] ) );
			$date   = self::pattern( array_slice( $tokens, $places[0], end( $places ) - $places[0] + 1 ) );
			$after  = self::pattern( array_slice( $tokens, end( $places ) + 1 ) );
			// Two quotes in a row would be an apostrophe.
			$middle = str_replace( "''", '', $after . "'" . str_replace( array( '{0}', '{1}' ), '', $fallback ) . "'" . $before );
			return array( $before, $date, $middle, $date, $after );
		};
		if ( ! $time ) {
			return array( $single, self::findInterval( $options, $date, $difference ) ?? $join( $single ) );
		}
		if ( $is_other_day ) {
			return array( $single, $join( $single ) );
		}
		$patterns = self::findInterval( $options, $time, $difference ) ?? $join( self::bestPattern( $options, $time ) );
		if ( $date ) {
			// The date is the same, so only the time is a range.
			$calendar     = self::calendarName( $options['calendar'] );
			$paths        = array_map( static fn ( string $name ): array => array( 'calendar', $name, 'DateTimePatterns' ), array( $calendar, 'generic', 'gregorian' ) );
			$join         = Data::first( $options['icu'], 'ICUDATA', $paths )[8] ?? '{1}, {0}';
			$join         = explode( '{0}', str_replace( '{1}', self::bestPattern( $options, $date ), $join ) );
			$patterns[0]  = $join[0] . $patterns[0];
			$patterns[4] .= $join[1];
		}
		return array( $single, $patterns );
	}

	/** @param array<string, int> $fields The width of each field, by its letter. */
	private static function bestPattern( array $options, array $fields ): string {
		$pattern = self::generate( $options['icu'], implode( '', array_map( str_repeat( ... ), array_keys( $fields ), $fields ) ) );
		return self::adapt( $pattern, $options['hourCycle'] ?? null );
	}

	/**
	 * Returns the patterns that the language has for a range with these fields.
	 *
	 * @param array<string, int> $fields
	 * @return list<string>|null
	 */
	private static function findInterval( array $options, array $fields, string $difference ): ?array {
		$difference = isset( $fields['H'] ) && 'a' === $difference || 'h' === $difference && isset( $fields['H'] ) ? 'H' : $difference;
		$zones      = array_intersect_key( $fields, array_flip( array( 'z', 'O', 'v' ) ) );
		$zone       = (string) key( $zones );
		$known      = $zones ? array( 'v' => 1 ) + $fields : $fields;
		$found      = null;
		// Numbers have the width that is usual for ranges.
		$month      = $fields['M'] ?? 0;
		$month      = 2 === $month ? 1 : $month;
		foreach ( array_unique( array( $month, min( 3, $month ) ) ) as $width ) {
			$skeleton = '';
			foreach ( array( 'G', 'y', 'M', 'E', 'd', 'B', 'h', 'H', 'm', 's', 'S', 'v' ) as $letter ) {
				$skeleton .= str_repeat( $letter, 'M' === $letter ? $width : (int) isset( $known[ $letter ] ) );
			}
			$found = self::intervals( $options, $skeleton, $difference );
			if ( null !== $found ) {
				break;
			}
		}
		if ( null === $found ) {
			return null;
		}

		$tokens = self::tokens( $found );
		$types  = array();
		foreach ( $tokens as $index => [ $letter, $length ] ) {
			$types[ $index ] = self::TYPES[ $letter ] ?? '';
			if ( 'h' === $letter || 'H' === $letter ) {
				$tokens[ $index ][2] = str_repeat( self::CYCLES[ $options['hourCycle'] ], $length );
			} elseif ( 'timeZoneName' === $types[ $index ] ) {
				$tokens[ $index ][2] = str_repeat( $zone, $fields[ $zone ] );
			} elseif ( ( 'month' === $types[ $index ] && $length === $width && $length > 2 ) || in_array( $letter, array( 'E', 'c', 'G' ), true ) || ( 'y' === $letter && 2 === $fields['y'] ) ) {
				// Names have the one that code asked for.
				$tokens[ $index ][2] = str_repeat( $letter, max( $length, $fields[ 'L' === $letter ? 'M' : ( 'c' === $letter ? 'E' : $letter ) ] ?? 0 ) );
			}
		}

		// The second date starts with the first field that is there again. What is only there once is about both.
		$middle = count( $tokens );
		foreach ( $types as $index => $type ) {
			if ( '' !== $type && in_array( $type, array_slice( $types, 0, $index ), true ) ) {
				$middle = $index;
				break;
			}
		}
		$twice  = array_intersect( array_filter( array_slice( $types, 0, $middle ) ), array_slice( $types, $middle ) );
		$places = array_keys( array_intersect( $types, $twice ) );
		$before = array_filter( $places, static fn ( int $place ): bool => $place < $middle );
		$after  = array_filter( $places, static fn ( int $place ): bool => $place >= $middle );
		if ( ! $before ) {
			return null;
		}
		$slice = static fn ( int $from, int $to ): string => self::pattern( array_slice( $tokens, $from, $to - $from ) );
		return array(
			$slice( 0, min( $before ) ),
			$slice( min( $before ), max( $before ) + 1 ),
			$slice( max( $before ) + 1, min( $after ) ),
			$slice( min( $after ), max( $after ) + 1 ),
			$slice( max( $after ) + 1, count( $tokens ) ),
		);
	}
}
