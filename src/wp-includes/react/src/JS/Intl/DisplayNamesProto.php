<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use WordPress\React\JS\{Obj, Rt};

use function array_slice, implode, is_string, preg_match, strtr;

/** `Intl.DisplayNames` */
final class DisplayNamesProto extends Service {
	public const LENGTH  = 2;
	public const TAG     = 'Intl.DisplayNames';
	public const METHODS = array(
		'of'              => 1,
		'resolvedOptions' => 0,
	);

	protected const RESOLVED = array( 'locale', 'style', 'type', 'fallback', 'languageDisplay' );

	/** The names that ICU has for the parts of a date. */
	private const FIELDS = array(
		'era'          => 'era',
		'year'         => 'year',
		'quarter'      => 'quarter',
		'month'        => 'month',
		'weekOfYear'   => 'week',
		'weekday'      => 'weekday',
		'day'          => 'day',
		'dayPeriod'    => 'dayperiod',
		'hour'         => 'hour',
		'minute'       => 'minute',
		'second'       => 'second',
		'timeZoneName' => 'zone',
	);

	public static function make( Obj $target, mixed $locales = null, mixed $options = null ): Formatter {
		$self    = self::create( $target, array() );
		$locales = self::locales( $locales );
		if ( null === $options ) {
			Rt::fail( 'TypeError', 'The options of Intl.DisplayNames need a type' );
		}
		$options = self::demandObject( $options );
		self::matcher( $options );
		$style = self::choice( $options, 'style', array( 'narrow', 'short', 'long' ), 'long' );
		$type  = self::choice( $options, 'type', array( 'language', 'region', 'script', 'currency', 'calendar', 'dateTimeField' ) );
		if ( null === $type ) {
			Rt::fail( 'TypeError', 'Required option "type" must not be undefined' );
		}
		$fallback = self::choice( $options, 'fallback', array( 'code', 'none' ), 'code' );
		$display  = self::choice( $options, 'languageDisplay', array( 'dialect', 'standard' ), 'dialect' );

		$self->options = array(
			'style'    => $style,
			'type'     => $type,
			'fallback' => $fallback,
		) + ( 'language' === $type ? array( 'languageDisplay' => $display ) : array() ) + self::resolve( $locales );
		return $self;
	}

	public static function of( mixed $self, mixed $code = null ): ?string {
		$options = self::self( $self )->options;
		$code    = Rt::str( $code );
		$fail    = static fn (): never => Rt::fail( 'RangeError', "Invalid argument to Intl.DisplayNames.prototype.of: $code" );
		$demand  = static fn ( string $pattern ): bool => 1 === preg_match( $pattern, $code ) || $fail();
		$icu     = $options['icu'];
		$name    = null;
		switch ( $options['type'] ) {
			case 'language':
				$demand( '/^(?:[a-z]{2,3}|[a-z]{5,8})(?:-[a-z]{4})?(?:-(?:[a-z]{2}|\d{3}))?(?:-(?:[a-z\d]{5,8}|\d[a-z\d]{3}))*$/iD' );
				$tag  = Tag::from( $code );
				$code = (string) $tag;
				$name = self::language( $options, $tag );
				break;
			case 'region':
				$demand( '/^(?:[a-z]{2}|\d{3})$/iD' );
				$code = strtoupper( $code );
				$name = self::named( $options, 'ICUDATA-region', 'Countries', $code );
				break;
			case 'script':
				$demand( '/^[a-z]{4}$/iD' );
				$code = ucfirst( strtolower( $code ) );
				$name = Data::get( $icu, 'ICUDATA-lang', 'Scripts', $code );
				break;
			case 'currency':
				$demand( '/^[a-z]{3}$/iD' );
				// Browsers do not return a symbol such as $ for the other styles.
				$code = strtoupper( $code );
				$name = Data::get( $icu, 'ICUDATA-curr', 'Currencies', $code )[1] ?? null;
				break;
			case 'calendar':
				$demand( '/^[a-z\d]{3,8}(?:-[a-z\d]{3,8})*$/iD' );
				$code = Tag::type( 'ca', strtolower( $code ) );
				$name = Data::get( $icu, 'ICUDATA-lang', 'Types', 'calendar', DateTimeFormatProto::calendarName( $code ) );
				break;
			case 'dateTimeField':
				$field = self::FIELDS[ $code ] ?? $fail();
				$name  = Data::first( $icu, 'ICUDATA', self::widths( $options['style'], static fn ( string $suffix ): array => array( 'fields', $field . $suffix, 'dn' ) ) );
				break;
		}
		if ( is_string( $name ) ) {
			return $name;
		}
		return 'code' === $options['fallback'] ? $code : null;
	}

	/** @return list<list<string>> The places of a name, the best first. */
	private static function widths( string $style, \Closure $path ): array {
		return array_map( $path, array_slice( array( '-narrow', '-short', '' ), array( 'narrow' => 0, 'short' => 1, 'long' => 2 )[ $style ] ) );
	}

	private static function named( array $options, string $package, string $table, string $code ): ?string {
		$paths = array( array( $table, $code ) );
		if ( 'long' !== $options['style'] ) {
			array_unshift( $paths, array( "$table%short", $code ) );
		}
		return Data::first( $options['icu'], $package, $paths );
	}

	private static function language( array $options, Tag $tag ): ?string {
		$rest = array(
			'script' => $tag->script,
			'region' => $tag->region,
		);
		$name = null;
		if ( 'dialect' === $options['languageDisplay'] ) {
			// Some languages have a name for a script or a region, such as "British English".
			$values = array_filter( $rest );
			$name   = $values ? self::named( $options, 'ICUDATA-lang', 'Languages', implode( '_', array( $tag->language, ...array_values( $values ) ) ) ) : null;
			if ( null !== $name ) {
				$rest = array();
			}
		}
		$name ??= self::named( $options, 'ICUDATA-lang', 'Languages', $tag->language );
		if ( null === $name ) {
			return null;
		}
		$details = array();
		if ( ! empty( $rest['script'] ) ) {
			$details[] = Data::get( $options['icu'], 'ICUDATA-lang', 'Scripts', $rest['script'] ) ?? $rest['script'];
		}
		if ( ! empty( $rest['region'] ) ) {
			$details[] = self::named( $options, 'ICUDATA-region', 'Countries', $rest['region'] ) ?? $rest['region'];
		}
		foreach ( $tag->variants as $variant ) {
			$details[] = Data::get( $options['icu'], 'ICUDATA-lang', 'Variants', strtoupper( $variant ) ) ?? strtoupper( $variant );
		}
		if ( ! $details ) {
			return $name;
		}
		$pattern = Data::get( $options['icu'], 'ICUDATA-lang', 'localeDisplayPattern' ) ?? array();
		$list    = array_shift( $details );
		foreach ( $details as $detail ) {
			$list = strtr( $pattern['separator'] ?? '{0}, {1}', array( '{0}' => $list, '{1}' => $detail ) );
		}
		return strtr( $pattern['pattern'] ?? '{0} ({1})', array( '{0}' => $name, '{1}' => $list ) );
	}
}
