<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use WordPress\React\JS\{Func, Obj, Realm, Rt};

use function in_array, str_starts_with;

/** `Intl.Collator` */
final class CollatorProto extends Service {
	public const TAG         = 'Intl.Collator';
	public const IS_FUNCTION = true;
	public const METHODS     = array( 'resolvedOptions' => 0 );
	public const GETTERS     = array( 'compare' );

	protected const RESOLVED = array( 'locale', 'usage', 'sensitivity', 'ignorePunctuation', 'collation', 'numeric', 'caseFirst' );

	public static function make( Obj $target, mixed $locales = null, mixed $options = null ): Formatter {
		$self    = self::create( $target );
		$locales = self::locales( $locales );
		$options = self::coerce( $options );
		$usage   = self::choice( $options, 'usage', array( 'sort', 'search' ), 'sort' );
		self::matcher( $options );
		$collation  = self::keyword( $options, 'collation' );
		$numeric    = self::flag( $options, 'numeric' );
		$case_first = self::choice( $options, 'caseFirst', array( 'upper', 'lower', 'false' ) );
		$resolved   = self::resolve(
			$locales,
			array(
				'co' => $collation,
				'kf' => $case_first,
				'kn' => null === $numeric ? null : ( $numeric ? 'true' : 'false' ),
			),
			array(
				'co' => static fn ( string $value, string $icu ): bool => in_array( $value, self::types( $icu ), true ),
				'kf' => static fn ( string $value ): bool => in_array( $value, array( 'upper', 'lower', 'false' ), true ),
				'kn' => static fn ( string $value ): bool => in_array( $value, array( 'true', 'false' ), true ),
			)
		);

		$self->options = array(
			'locale'            => $resolved['locale'],
			'icu'               => $resolved['icu'],
			'usage'             => $usage,
			'sensitivity'       => self::choice( $options, 'sensitivity', array( 'base', 'accent', 'case', 'variant' ), 'variant' ),
			'ignorePunctuation' => self::flag( $options, 'ignorePunctuation' ) ?? str_starts_with( $resolved['icu'], 'th' ),
			'collation'         => $resolved['co'] ?? 'default',
			'numeric'           => 'true' === $resolved['kn'],
			'caseFirst'         => $resolved['kf'] ?? 'false',
		);
		return $self;
	}

	/** @return list<string> The ways to sort text in a language, or all. */
	public static function types( ?string $icu = null ): array {
		$names = array( 'emoji', 'eor' );
		if ( null === $icu ) {
			$names = array_keys( Data::table( 'keyTypeData', 'typeMap', 'collation' ) ?? array() );
		} else {
			foreach ( array_unique( array( $icu, strtok( $icu, '_' ), 'root' ) ) as $name ) {
				$bundle = Data::isAvailable() ? @\ResourceBundle::create( $name, 'ICUDATA-coll', false )?->get( 'collations', false ) : null;
				foreach ( $bundle ?? array() as $type => $_ ) {
					$names[] = $type;
				}
			}
		}
		$map   = Data::table( 'keyTypeData', 'typeMap', 'collation' ) ?? array();
		$types = array();
		foreach ( $names as $name ) {
			if ( ! in_array( $name, array( 'default', 'standard', 'search', 'searchjl', 'direct', 'ducet', 'big5han', 'gb2312han', 'reformed', 'unihan' ), true ) && ! str_starts_with( $name, 'private-' ) ) {
				$types[] = ( $map[ $name ] ?? '' ) ?: $name;
			}
		}
		sort( $types );
		return array_values( array_unique( $types ) );
	}

	public static function compare( mixed $self ): Func {
		$self = self::self( $self );
		return self::bind( $self, static fn ( mixed $a = null, mixed $b = null ): int => self::order( $self, Rt::str( $a ), Rt::str( $b ) ), 2 );
	}

	/** `localeCompare()` */
	public static function texts( string $a, string $b, mixed $locales = null, mixed $options = null ): int {
		$self = self::remember( $locales, $options, static fn (): Formatter => self::make( Realm::intrinsic( self::TAG ), $locales, $options ) );
		return self::order( $self, $a, $b );
	}

	private static function order( Formatter $self, string $a, string $b ): int {
		if ( ! Data::isAvailable() ) {
			return strcasecmp( $a, $b ) <=> 0 ?: -( strcmp( $a, $b ) <=> 0 );
		}
		static $collators = array();
		$options          = $self->options;
		if ( ! $self->state ) {
			$self->state = $collators[ json_encode( $options ) ] ??= self::collator( $options );
		}
		$order = $self->state->compare( $a, $b );
		// Halves of surrogate pairs are not valid in PHP.
		return false === $order ? strcmp( $a, $b ) <=> 0 : $order;
	}

	private static function collator( array $options ): \Collator {
		$collation = 'search' === $options['usage'] ? 'search' : $options['collation'];
		if ( 'default' !== $collation && 'search' !== $collation ) {
			$collation = array_search( $collation, Data::table( 'keyTypeData', 'typeMap', 'collation' ), true ) ?: $collation;
		}
		$collator  = new \Collator( 'default' === $collation ? $options['icu'] : self::icuName( $options['icu'], array( 'collation' => $collation ) ) );
		$on        = static fn ( bool $value ): int => $value ? \Collator::ON : \Collator::OFF;
		$collator->setStrength(
			match ( $options['sensitivity'] ) {
				'base', 'case' => \Collator::PRIMARY,
				'accent' => \Collator::SECONDARY,
				default => \Collator::TERTIARY,
			}
		);
		$collator->setAttribute( \Collator::NORMALIZATION_MODE, \Collator::ON );
		$collator->setAttribute( \Collator::CASE_LEVEL, $on( 'case' === $options['sensitivity'] ) );
		$collator->setAttribute( \Collator::NUMERIC_COLLATION, $on( $options['numeric'] ) );
		$collator->setAttribute(
			\Collator::CASE_FIRST,
			match ( $options['caseFirst'] ) {
				'upper' => \Collator::UPPER_FIRST,
				'lower' => \Collator::LOWER_FIRST,
				default => \Collator::OFF,
			}
		);
		$collator->setAttribute( \Collator::ALTERNATE_HANDLING, $options['ignorePunctuation'] ? \Collator::SHIFTED : \Collator::NON_IGNORABLE );
		return $collator;
	}
}
