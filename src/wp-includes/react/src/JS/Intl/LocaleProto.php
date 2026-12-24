<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use WordPress\React\JS\{Arr, Obj, Rt};

use function array_slice, explode, implode, in_array, is_string, preg_match, strlen, substr;

/** `Intl.Locale` */
final class LocaleProto extends Service {
	public const LENGTH         = 1;
	public const TAG            = 'Intl.Locale';
	public const STATIC_METHODS = array();
	public const METHODS        = array(
		'getCalendars'        => 0,
		'getCollations'       => 0,
		'getHourCycles'       => 0,
		'getNumberingSystems' => 0,
		'getTextInfo'         => 0,
		'getTimeZones'        => 0,
		'getWeekInfo'         => 0,
		'maximize'            => 0,
		'minimize'            => 0,
		'toString'            => 0,
	);
	public const GETTERS        = array( 'baseName', 'calendar', 'caseFirst', 'collation', 'firstDayOfWeek', 'hourCycle', 'language', 'numberingSystem', 'numeric', 'region', 'script', 'variants' );

	/** The scripts that go from right to left. */
	private const RIGHT_TO_LEFT = array( 'Adlm', 'Arab', 'Aran', 'Armi', 'Avst', 'Chrs', 'Cprt', 'Elym', 'Gara', 'Hatr', 'Hebr', 'Hung', 'Khar', 'Lydi', 'Mand', 'Mani', 'Mend', 'Merc', 'Mero', 'Narb', 'Nbat', 'Nkoo', 'Orkh', 'Ougr', 'Palm', 'Phli', 'Phlp', 'Phnx', 'Prti', 'Rohg', 'Samr', 'Sarb', 'Sidt', 'Sogd', 'Sogo', 'Syrc', 'Thaa', 'Yezi' );

	private const DAYS = array( 'sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );

	public static function make( Obj $target, mixed $tag = null, mixed $options = null ): LocaleObj {
		$proto = Rt::targetPrototype( $target, self::TAG );
		if ( ! is_string( $tag ) && ! Rt::isObject( $tag ) ) {
			Rt::fail( 'TypeError', 'First argument to Intl.Locale constructor can\'t be empty or missing' );
		}
		$text    = $tag instanceof LocaleObj ? (string) $tag->tag : Rt::str( $tag );
		$options = self::coerce( $options );
		$tag     = Tag::from( $text );
		foreach (
			array(
				'language' => '/^([a-z]{2,3}|[a-z]{5,8})$/iD',
				'script'   => '/^[a-z]{4}$/iD',
				'region'   => '/^([a-z]{2}|\d{3})$/iD',
				'variants' => '/^([a-z\d]{5,8}|\d[a-z\d]{3})(-([a-z\d]{5,8}|\d[a-z\d]{3}))*$/iD',
			) as $name => $pattern
		) {
			$value = self::choice( $options, $name, null );
			if ( null === $value ) {
				continue;
			}
			if ( ! preg_match( $pattern, $value ) ) {
				Rt::fail( 'RangeError', "Incorrect $name information provided" );
			}
			$variants = explode( '-', strtolower( $value ) );
			if ( array_unique( $variants ) !== $variants ) {
				Rt::fail( 'RangeError', 'Incorrect variants information provided' );
			}
			$tag->$name = 'variants' === $name ? $variants : $value;
		}
		$tag = Tag::from( (string) $tag );

		$keywords = array(
			'ca' => self::keyword( $options, 'calendar' ),
			'co' => self::keyword( $options, 'collation' ),
		);
		$day      = self::choice( $options, 'firstDayOfWeek', null );
		if ( null !== $day ) {
			$day = self::DAYS[ $day ] ?? $day;
			if ( ! preg_match( '/^[a-z\d]{3,8}(-[a-z\d]{3,8})*$/iD', $day ) ) {
				Rt::fail( 'RangeError', "Invalid firstDayOfWeek : $day" );
			}
		}
		$keywords['fw'] = $day;
		$keywords['hc'] = self::choice( $options, 'hourCycle', array( 'h11', 'h12', 'h23', 'h24' ) );
		$keywords['kf'] = self::choice( $options, 'caseFirst', array( 'upper', 'lower', 'false' ) );
		$numeric        = self::flag( $options, 'numeric' );
		$keywords['kn'] = null === $numeric ? null : ( $numeric ? 'true' : 'false' );
		$keywords['nu'] = self::keyword( $options, 'numberingSystem' );
		foreach ( $keywords as $key => $value ) {
			if ( null !== $value ) {
				$tag->keywords[ $key ] = Tag::type( $key, strtolower( $value ) );
			}
		}
		ksort( $tag->keywords, SORT_STRING );
		return new LocaleObj( $tag, $proto );
	}

	private static function tag( mixed $self ): Tag {
		return $self instanceof LocaleObj ? $self->tag : Rt::fail( 'TypeError', 'Method Intl.Locale.prototype called on incompatible receiver ' . Rt::describe( $self ) );
	}

	public static function toString( mixed $self ): string {
		return (string) self::tag( $self );
	}

	public static function maximize( mixed $self ): LocaleObj {
		$tag = clone self::tag( $self );
		$tag->maximize();
		return new LocaleObj( $tag, \WordPress\React\JS\Realm::prototype( self::TAG ) );
	}

	public static function minimize( mixed $self ): LocaleObj {
		$tag = clone self::tag( $self );
		$tag->minimize();
		return new LocaleObj( $tag, \WordPress\React\JS\Realm::prototype( self::TAG ) );
	}

	public static function baseName( mixed $self ): string {
		return self::tag( $self )->base();
	}

	public static function language( mixed $self ): string {
		return self::tag( $self )->language;
	}

	public static function script( mixed $self ): ?string {
		return self::tag( $self )->script ?: null;
	}

	public static function region( mixed $self ): ?string {
		return self::tag( $self )->region ?: null;
	}

	public static function variants( mixed $self ): ?string {
		return implode( '-', self::tag( $self )->variants ) ?: null;
	}

	public static function calendar( mixed $self ): ?string {
		return self::tag( $self )->keywords['ca'] ?? null;
	}

	public static function collation( mixed $self ): ?string {
		return self::tag( $self )->keywords['co'] ?? null;
	}

	public static function caseFirst( mixed $self ): ?string {
		return self::tag( $self )->keywords['kf'] ?? null;
	}

	public static function firstDayOfWeek( mixed $self ): ?string {
		return self::tag( $self )->keywords['fw'] ?? null;
	}

	public static function hourCycle( mixed $self ): ?string {
		return self::tag( $self )->keywords['hc'] ?? null;
	}

	public static function numberingSystem( mixed $self ): ?string {
		return self::tag( $self )->keywords['nu'] ?? null;
	}

	public static function numeric( mixed $self ): bool {
		return '' === ( self::tag( $self )->keywords['kn'] ?? null );
	}

	/** Returns the region whose customs apply. */
	private static function customs( Tag $tag ): string {
		$override = strtoupper( substr( $tag->keywords['rg'] ?? '', 0, 2 ) );
		if ( '' !== $override && null !== Data::table( 'supplementalData', 'timeData', $override ) ) {
			return $override;
		}
		if ( '' === $tag->region && isset( $tag->keywords['sd'] ) ) {
			return strtoupper( substr( $tag->keywords['sd'], 0, 2 ) );
		}
		$tag = clone $tag;
		$tag->maximize();
		return $tag->region ?: '001';
	}

	public static function getCalendars( mixed $self ): Arr {
		$tag = self::tag( $self );
		if ( isset( $tag->keywords['ca'] ) ) {
			return new Arr( array( $tag->keywords['ca'] ) );
		}
		$calendars = Data::table( 'supplementalData', 'calendarPreferenceData', self::customs( $tag ) ) ?? array( 'gregorian' );
		return new Arr( array_values( array_unique( array_map( static fn ( string $calendar ): string => DateTimeFormatProto::calendarType( $calendar ), $calendars ) ) ) );
	}

	public static function getCollations( mixed $self ): Arr {
		$tag = self::tag( $self );
		return new Arr( isset( $tag->keywords['co'] ) ? array( $tag->keywords['co'] ) : CollatorProto::types( $tag->icu() ) );
	}

	public static function getHourCycles( mixed $self ): Arr {
		$tag = self::tag( $self );
		if ( isset( $tag->keywords['hc'] ) ) {
			return new Arr( array( $tag->keywords['hc'] ) );
		}
		$data = Data::table( 'supplementalData', 'timeData' ) ?? array();
		$time = $data[ $tag->language . '_' . self::customs( $tag ) ] ?? $data[ self::customs( $tag ) ] ?? $data['001'] ?? array( 'preferred' => 'H' );
		return new Arr(
			array(
				match ( $time['preferred'][0] ) {
					'h' => 'h12',
					'K' => 'h11',
					'k' => 'h24',
					default => 'h23',
				},
			)
		);
	}

	public static function getNumberingSystems( mixed $self ): Arr {
		$tag = self::tag( $self );
		if ( isset( $tag->keywords['nu'] ) ) {
			return new Arr( array( $tag->keywords['nu'] ) );
		}
		$numbering = self::numbering( $tag->icu() );
		return new Arr( array_values( array_unique( array( $numbering, Data::get( $tag->icu(), 'ICUDATA', 'NumberElements', 'native' ) ?? $numbering ) ) ) );
	}

	public static function getTimeZones( mixed $self ): ?Arr {
		$tag = self::tag( $self );
		if ( '' === $tag->region ) {
			return null;
		}
		$zones = 2 === strlen( $tag->region ) ? \DateTimeZone::listIdentifiers( \DateTimeZone::PER_COUNTRY, $tag->region ) : array();
		sort( $zones );
		return new Arr( $zones );
	}

	public static function getTextInfo( mixed $self ): Obj {
		$tag = clone self::tag( $self );
		if ( '' === $tag->script ) {
			$tag->maximize();
		}
		if ( in_array( $tag->script, self::RIGHT_TO_LEFT, true ) ) {
			return new Obj( array( 'direction' => 'rtl' ) );
		}
		// Some are not for a language, and Braille is the same for all of them.
		$is_known = 'Brai' !== $tag->script && in_array( $tag->script, Data::expand( Data::table( 'supplementalData', 'idValidity', 'script', 'regular' ) ?? array() ), true );
		return new Obj( array( 'direction' => $is_known ? 'ltr' : null ) );
	}

	public static function getWeekInfo( mixed $self ): Obj {
		$tag  = self::tag( $self );
		$data = Data::table( 'supplementalData', 'weekData' ) ?? array();
		$week = $data[ self::customs( $tag ) ] ?? $data['001'] ?? array( 2, 1, 7, 0, 1, 86400000 );
		$day  = array_search( $tag->keywords['fw'] ?? '', array_slice( self::DAYS, 1 ), true );
		// ICU starts to count with Sunday, and a weekend can go over the end of the week.
		$weekend = array();
		for ( $index = $week[2]; ; $index = $index % 7 + 1 ) {
			$weekend[] = 1 === $index ? 7 : $index - 1;
			if ( $index === $week[4] ) {
				break;
			}
		}
		return new Obj(
			array(
				'firstDay' => false === $day ? ( 1 === $week[0] ? 7 : $week[0] - 1 ) : $day + 1,
				'weekend'  => new Arr( $weekend ),
			)
		);
	}
}
