<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use WordPress\React\JS\{Arr, BigInt, Func, Obj, Rt, Str};

use function array_slice, count, explode, implode, in_array, is_int, is_nan, is_numeric, is_string, max, preg_match, preg_replace, str_ends_with, str_replace, strlen, substr, trim;

/** `Intl.NumberFormat` */
final class NumberFormatProto extends Service {
	use Digits;

	public const TAG         = 'Intl.NumberFormat';
	public const IS_FUNCTION = true;
	public const METHODS     = array(
		'formatRange'        => 2,
		'formatRangeToParts' => 2,
		'formatToParts'      => 1,
		'resolvedOptions'    => 0,
	);
	public const GETTERS     = array( 'format' );

	/** The units that everything has to support. */
	public const UNITS = array( 'acre', 'bit', 'byte', 'celsius', 'centimeter', 'day', 'degree', 'fahrenheit', 'fluid-ounce', 'foot', 'gallon', 'gigabit', 'gigabyte', 'gram', 'hectare', 'hour', 'inch', 'kilobit', 'kilobyte', 'kilogram', 'kilometer', 'liter', 'megabit', 'megabyte', 'meter', 'microsecond', 'mile', 'mile-scandinavian', 'milliliter', 'millimeter', 'millisecond', 'minute', 'month', 'nanosecond', 'ounce', 'percent', 'petabyte', 'pound', 'second', 'stone', 'terabit', 'terabyte', 'week', 'yard', 'year' );

	protected const HAS_LEGACY = true;

	protected const RESOLVED = array( 'locale', 'numberingSystem', 'style', 'currency', 'currencyDisplay', 'currencySign', 'unit', 'unitDisplay', 'minimumIntegerDigits', 'minimumFractionDigits', 'maximumFractionDigits', 'minimumSignificantDigits', 'maximumSignificantDigits', 'useGrouping', 'notation', 'compactDisplay', 'signDisplay', 'roundingIncrement', 'roundingMode', 'roundingPriority', 'trailingZeroDisplay' );

	/** @var array<string, array<string, mixed>> */
	private static array $formats = array();

	public static function make( Obj $target, mixed $locales = null, mixed $options = null ): Formatter {
		$self          = self::create( $target, array() );
		$self->options = self::options( $locales, $options );
		return $self;
	}

	private static function options( mixed $locales, mixed $options ): array {
		return self::remember( $locales, $options, static fn (): array => self::read( self::locales( $locales ), self::coerce( $options ) ) );
	}

	/** @param list<string> $locales */
	private static function read( array $locales, Obj $options ): array {
		self::matcher( $options );
		$numbering = self::keyword( $options, 'numberingSystem' );
		$resolved  = self::resolve( $locales, array( 'nu' => $numbering ), array( 'nu' => self::isNumbering( ... ) ) );
		$style     = self::choice( $options, 'style', array( 'decimal', 'percent', 'currency', 'unit' ), 'decimal' );
		$currency  = self::choice( $options, 'currency', null );
		if ( null !== $currency && ! preg_match( '/^[a-z]{3}$/iD', $currency ) ) {
			Rt::fail( 'RangeError', "Invalid currency code : $currency" );
		}
		if ( null === $currency && 'currency' === $style ) {
			Rt::fail( 'TypeError', 'Currency code is required with currency style.' );
		}
		$display = self::choice( $options, 'currencyDisplay', array( 'code', 'symbol', 'narrowSymbol', 'name' ), 'symbol' );
		$sign    = self::choice( $options, 'currencySign', array( 'standard', 'accounting' ), 'standard' );
		$unit    = self::choice( $options, 'unit', null );
		if ( null !== $unit ) {
			$units = explode( '-per-', $unit, 2 );
			if ( ! in_array( $units[0], self::UNITS, true ) || ( isset( $units[1] ) && ! in_array( $units[1], self::UNITS, true ) ) ) {
				Rt::fail( 'RangeError', "Invalid unit argument for Intl.NumberFormat() '$unit'" );
			}
		} elseif ( 'unit' === $style ) {
			Rt::fail( 'TypeError', 'Unit is required with unit style.' );
		}
		$width    = self::choice( $options, 'unitDisplay', array( 'short', 'narrow', 'long' ), 'short' );
		$notation = self::choice( $options, 'notation', array( 'standard', 'scientific', 'engineering', 'compact' ), 'standard' );
		$result   = array(
			'locale'          => $resolved['locale'],
			'icu'             => $resolved['icu'],
			'numberingSystem' => $resolved['nu'] ?? self::numbering( $resolved['icu'] ),
			'style'           => $style,
			'notation'        => $notation,
		);
		$minimum  = 0;
		$maximum  = 'percent' === $style ? 0 : 3;
		if ( 'currency' === $style ) {
			$currency = strtoupper( $currency );
			$result  += array(
				'currency'        => $currency,
				'currencyDisplay' => $display,
				'currencySign'    => $sign,
			);
			$minimum  = 'standard' === $notation ? self::currencyDigits( $currency ) : 0;
			$maximum  = 'standard' === $notation ? $minimum : ( 'compact' === $notation ? 0 : 3 );
		}
		if ( 'unit' === $style ) {
			$result += array(
				'unit'        => $unit,
				'unitDisplay' => $width,
			);
		}
		$result += self::digits( $options, $minimum, $maximum, $notation );
		$compact = self::choice( $options, 'compactDisplay', array( 'short', 'long' ), 'short' );
		if ( 'compact' === $notation ) {
			$result['compactDisplay'] = $compact;
		}
		$grouping = $options->get( 'useGrouping' );
		$default  = 'compact' === $notation ? 'min2' : 'auto';
		if ( null === $grouping ) {
			$grouping = $default;
		} elseif ( true === $grouping ) {
			$grouping = 'always';
		} elseif ( ! Rt::truthy( $grouping ) ) {
			$grouping = false;
		} else {
			$grouping = Rt::str( $grouping );
			if ( 'true' === $grouping || 'false' === $grouping ) {
				$grouping = $default;
			} elseif ( ! in_array( $grouping, array( 'min2', 'auto', 'always' ), true ) ) {
				Rt::fail( 'RangeError', "Value $grouping out of range for Intl.NumberFormat options property useGrouping" );
			}
		}
		$result['useGrouping'] = $grouping;
		$result['signDisplay'] = self::choice( $options, 'signDisplay', array( 'auto', 'never', 'always', 'exceptZero', 'negative' ), 'auto' );
		return $result;
	}

	private static function currencyDigits( string $currency ): int {
		$data = Data::get( 'supplementalData', 'ICUDATA-curr', 'CurrencyMeta', $currency ) ?? array( 'JPY' === $currency ? 0 : 2 );
		return $data[0];
	}

	// Formatting.

	/** `toLocaleString()` of numbers. */
	public static function toText( mixed $value, mixed $locales = null, mixed $options = null ): string {
		return self::text( self::options( $locales, $options ), self::value( $value ) );
	}

	/**
	 * Returns the options for a number without special ones.
	 *
	 * @param array<string, mixed> $options Those that are different.
	 */
	public static function plain( string $icu, string $numbering, array $options = array() ): array {
		$key = "$icu $numbering " . json_encode( $options );
		if ( ! isset( self::$formats[ $key ] ) ) {
			self::$formats[ $key ] = array(
				'icu'             => $icu,
				'numberingSystem' => $numbering,
			) + self::read( array(), new Obj( $options ) );
		}
		return self::$formats[ $key ];
	}

	public static function format( mixed $self ): Func {
		$self = self::self( $self );
		return self::bind( $self, static fn ( mixed $value = null ): string => self::text( $self->options, self::value( $value ) ), 1 );
	}

	public static function formatToParts( mixed $self, mixed $value = null ): Arr {
		return self::parts( self::split( self::self( $self )->options, self::value( $value ) ) );
	}

	public static function formatRange( mixed $self, mixed $start = null, mixed $end = null ): string {
		return self::join( self::range( self::self( $self )->options, $start, $end ) );
	}

	public static function formatRangeToParts( mixed $self, mixed $start = null, mixed $end = null ): Arr {
		return self::parts( self::range( self::self( $self )->options, $start, $end ) );
	}

	/** Converts a value to a number. A string has all digits, if a number cannot have them. */
	public static function value( mixed $value ): int|float|string {
		$value = Rt::primitive( $value, 'number' );
		if ( $value instanceof BigInt ) {
			$value = $value->digits;
		} elseif ( is_string( $value ) ) {
			$value = Str::trim( $value );
			if ( ! preg_match( '/^[+-]?(\d+\.?\d*|\.\d+)$/D', $value ) ) {
				return Rt::num( $value );
			}
			$value = ltrim( $value, '+' );
			if ( is_infinite( (float) $value ) ) {
				return (float) $value;
			}
		} else {
			return Rt::num( $value );
		}
		return strlen( preg_replace( '/\D/', '', ltrim( $value, '-0.' ) ) ) > 15 ? $value : Rt::num( $value );
	}

	/** @param array<string, mixed> $options */
	public static function text( array $options, int|float|string $value ): string {
		if ( ! Data::isAvailable() ) {
			return self::simple( $options, (float) $value );
		}
		static $formatters = array();
		$key               = json_encode( array_diff_key( $options, array( 'locale' => true ) ) );
		if ( ! isset( $formatters[ $key ] ) ) {
			$formatter = \MessageFormatter::create( $options['icu'], '{0, number, ::' . self::describe( $options ) . '}' );
			if ( ! $formatter ) {
				Rt::fail( 'RangeError', 'ICU does not support these options: ' . intl_get_error_message() );
			}
			$formatters[ $key ] = $formatter;
		}
		if ( is_int( $value ) && abs( $value ) > 9007199254740991 ) {
			$value = (string) $value;
		}
		$text = $formatters[ $key ]->format( array( is_string( $value ) ? (float) $value : $value ) );
		return is_string( $value ) ? self::exact( $options, $value, $text ) : $text;
	}

	/** Returns the options in the language of ICU, which has all of them. */
	private static function describe( array $options ): string {
		$tokens = array( 'numbering-system/' . $options['numberingSystem'] );
		if ( 'percent' === $options['style'] ) {
			$tokens[] = 'percent scale/100';
		} elseif ( 'currency' === $options['style'] ) {
			$tokens[] = "currency/{$options['currency']} " . array(
				'code'         => 'unit-width-iso-code',
				'name'         => 'unit-width-full-name',
				'narrowSymbol' => 'unit-width-narrow',
				'symbol'       => 'unit-width-short',
			)[ $options['currencyDisplay'] ];
		} elseif ( 'unit' === $options['style'] ) {
			$tokens[] = "unit/{$options['unit']} " . array(
				'long'   => 'unit-width-full-name',
				'narrow' => 'unit-width-narrow',
				'short'  => 'unit-width-short',
			)[ $options['unitDisplay'] ];
		}
		if ( 'compact' === $options['notation'] ) {
			$tokens[] = "compact-{$options['compactDisplay']}";
		} elseif ( 'standard' !== $options['notation'] ) {
			$tokens[] = $options['notation'];
		}
		$tokens[] = self::skeleton( $options );
		$tokens[] = match ( $options['useGrouping'] ) {
			false => 'group-off',
			'min2' => 'group-min2',
			'always' => 'group-on-aligned',
			default => '',
		};
		$sign     = 'accounting' === ( $options['currencySign'] ?? '' ) ? 'sign-accounting' : 'sign';
		$tokens[] = match ( $options['signDisplay'] ) {
			'always' => "$sign-always",
			'never' => 'sign-never',
			'exceptZero' => "$sign-except-zero",
			'negative' => "$sign-negative",
			default => 'sign-accounting' === $sign ? $sign : '',
		};
		return implode( ' ', array_filter( $tokens ) );
	}

	/** Formats a number for `en-US` without ICU. */
	private static function simple( array $options, float $value ): string {
		$is_simple = 'unit' !== $options['style']
			&& 'symbol' === ( $options['currencyDisplay'] ?? 'symbol' )
			&& 'standard' === ( $options['currencySign'] ?? 'standard' )
			&& array( 'standard', 'auto', 'halfExpand', 1, 1, 'auto' ) === array( $options['notation'], $options['signDisplay'], $options['roundingMode'], $options['roundingIncrement'], $options['minimumIntegerDigits'], $options['trailingZeroDisplay'] )
			&& ! isset( $options['maximumSignificantDigits'] );
		if ( ! $is_simple ) {
			Data::demand();
		}
		if ( ! is_finite( $value ) ) {
			return is_nan( $value ) ? 'NaN' : ( $value < 0 ? '-∞' : '∞' );
		}
		$text = number_format( 'percent' === $options['style'] ? $value * 100 : $value, $options['maximumFractionDigits'], '.', $options['useGrouping'] ? ',' : '' );
		for ( $extra = $options['maximumFractionDigits'] - $options['minimumFractionDigits']; $extra > 0 && str_ends_with( $text, '0' ); $extra-- ) {
			$text = substr( $text, 0, -1 );
		}
		$text = rtrim( $text, '.' );
		return match ( $options['style'] ) {
			'percent' => "$text%",
			'currency' => English::price( $text, $options['currency'] ),
			default => $text,
		};
	}

	/** Puts the digits of a long number into the text, because ICU only got the first ones. */
	private static function exact( array $options, string $value, string $text ): string {
		[ $whole, $fraction ] = explode( '.', ltrim( $value, '-' ) ) + array( 1 => '' );
		$fraction             = rtrim( $fraction, '0' );
		if ( 'standard' !== $options['notation'] || isset( $options['maximumSignificantDigits'] ) || 1 !== $options['roundingIncrement'] ) {
			return $text;
		}
		if ( 'percent' === $options['style'] ) {
			$whole   .= substr( str_pad( $fraction, 2, '0' ), 0, 2 );
			$fraction = substr( $fraction, 2 );
		}
		$whole   = ltrim( $whole, '0' ) ?: '0';
		$maximum = $options['maximumFractionDigits'];
		if ( strlen( $fraction ) > $maximum ) {
			$digits   = $whole . substr( $fraction, 0, $maximum );
			$is_half  = '5' === $fraction[ $maximum ] && '' === rtrim( substr( $fraction, $maximum + 1 ), '0' );
			$is_large = $fraction[ $maximum ] >= '5';
			$is_minus = '-' === $value[0];
			$is_up    = match ( $options['roundingMode'] ) {
				'ceil' => ! $is_minus,
				'floor' => $is_minus,
				'expand' => true,
				'trunc' => false,
				'halfCeil' => $is_half ? ! $is_minus : $is_large,
				'halfFloor' => $is_half ? $is_minus : $is_large,
				'halfTrunc' => $is_large && ! $is_half,
				'halfEven' => $is_half ? (int) substr( $digits, -1 ) % 2 > 0 : $is_large,
				default => $is_large,
			};
			if ( $is_up ) {
				$digits = "0$digits";
				for ( $index = strlen( $digits ) - 1; '9' === $digits[ $index ]; $index-- ) {
					$digits[ $index ] = '0';
				}
				$digits[ $index ] = (string) ( (int) $digits[ $index ] + 1 );
			}
			$fraction = $maximum ? rtrim( substr( $digits, -$maximum ), '0' ) : '';
			$whole    = ltrim( $maximum ? substr( $digits, 0, -$maximum ) : $digits, '0' ) ?: '0';
		}
		// A number with the same length has separators in the same places.
		$model    = array(
			'minimumFractionDigits' => max( strlen( $fraction ), $options['minimumFractionDigits'] ),
			'maximumFractionDigits' => max( strlen( $fraction ), $options['minimumFractionDigits'] ),
		) + $options;
		$scale    = 'percent' === $options['style'] ? 0.01 : 1;
		$text     = self::text( $model, ( '-' === $value[0] ? -1 : 1 ) * $scale * (float) ( '1' . str_repeat( '0', strlen( $whole ) - 1 ) ) );
		$digits   = str_pad( $whole, $options['minimumIntegerDigits'], '0', STR_PAD_LEFT ) . str_pad( $fraction, $model['minimumFractionDigits'], '0' );
		$position = 0;
		$numerals = Data::digits()[ $options['numberingSystem'] ];
		return preg_replace_callback(
			'/' . implode( '|', $numerals ) . '/u',
			static function ( array $match ) use ( $digits, $numerals, &$position ): string {
				return isset( $digits[ $position ] ) ? $numerals[ (int) $digits[ $position++ ] ] : $match[0];
			},
			$text
		);
	}

	// Parts.

	/**
	 * Returns the parts of a formatted number. PHP only gets the text from ICU, so this has to find them in it.
	 *
	 * @param array<string, mixed> $options
	 * @return list<array{0: string, 1: string}>
	 */
	public static function split( array $options, int|float|string $value ): array {
		return array_merge( ...self::sections( $options, $value ) );
	}

	/** @return array{0: list<array>, 1: list<array>, 2: list<array>} What is before the digits, the digits, and what is after them. */
	private static function sections( array $options, int|float|string $value ): array {
		$text    = self::text( $options, $value );
		$symbols = self::symbols( $options );
		$digit   = '(?:' . implode( '|', $symbols['digits'] ) . ')';
		$quote   = static fn ( string $symbol ): string => preg_quote( $symbol, '/' );
		$marks   = implode( '|', array_map( $quote, array_unique( array( $symbols['decimal'], $symbols['group'] ) ) ) );
		$core    = is_numeric( $value ) && is_finite( (float) $value )
			? "$digit(?:$digit|(?:$marks)(?=$digit))*"
			: ( is_nan( (float) $value ) ? $quote( $symbols['nan'] ) : $quote( $symbols['infinity'] ) );
		if ( ! preg_match( "/$core/u", $text, $match, PREG_OFFSET_CAPTURE ) ) {
			return array( array(), array( array( 'literal', $text ) ), array() );
		}
		[ $number, $offset ] = $match[0];
		$after               = substr( $text, $offset + strlen( $number ) );
		$middle              = array();
		if ( ! is_finite( (float) $value ) ) {
			$middle[] = array( is_nan( (float) $value ) ? 'nan' : 'infinity', $number );
		} else {
			$has_decimal = false;
			foreach ( preg_split( "/($marks)/u", $number, -1, PREG_SPLIT_DELIM_CAPTURE ) as $index => $piece ) {
				if ( $index % 2 ) {
					$has_decimal = $has_decimal || $piece === $symbols['decimal'];
					$middle[]    = array( $piece === $symbols['decimal'] ? 'decimal' : 'group', $piece );
				} else {
					$middle[] = array( $has_decimal ? 'fraction' : 'integer', $piece );
				}
			}
			if ( in_array( $options['notation'], array( 'scientific', 'engineering' ), true ) && preg_match( '/^(' . $quote( $symbols['exponential'] ) . ')(' . $quote( $symbols['minus'] ) . ")?((?:$digit)+)/u", $after, $match ) ) {
				$middle[] = array( 'exponentSeparator', $match[1] );
				if ( '' !== $match[2] ) {
					$middle[] = array( 'exponentMinusSign', $match[2] );
				}
				$middle[] = array( 'exponentInteger', $match[3] );
				$after    = substr( $after, strlen( $match[0] ) );
			}
		}
		return array( self::affix( substr( $text, 0, $offset ), $options, $symbols ), $middle, self::affix( $after, $options, $symbols ) );
	}

	/** @return list<array> The parts of the text before or after the digits. */
	private static function affix( string $text, array $options, array $symbols ): array {
		$known = array(
			'minusSign' => $symbols['minus'],
			'plusSign'  => $symbols['plus'],
		);
		if ( 'percent' === $options['style'] ) {
			$known['percentSign'] = $symbols['percent'];
		}
		$other = match ( $options['style'] ) {
			'currency' => 'currency',
			'unit' => 'unit',
			default => 'literal',
		};
		if ( 'compact' === $options['notation'] ) {
			if ( 'literal' !== $other ) {
				// The name of the currency or unit is what is also there without the short form.
				foreach ( self::split( array( 'notation' => 'standard' ) + $options, 1 ) as [ $type, $value ] ) {
					if ( $type === $other ) {
						$known[ $other ] = $value;
					}
				}
			}
			$other = 'compact';
		}
		// The marks for the direction of text are not part of a symbol.
		$known = array_filter( preg_replace( '/[\x{200E}\x{200F}\x{061C}]/u', '', $known ) );
		$parts = array();
		$split = '/(' . implode( '|', array_map( static fn ( string $symbol ): string => preg_quote( $symbol, '/' ), $known ) ) . ( 'accounting' === ( $options['currencySign'] ?? '' ) ? '|[()]' : '' ) . ')/u';
		foreach ( preg_split( $split, $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY ) as $piece ) {
			$type = array_search( $piece, $known, true );
			if ( false !== $type ) {
				$parts[] = array( $type, $piece );
				continue;
			}
			preg_match( '/^([\s\p{Z}\p{Cf}]*)(.*?)([\s\p{Z}\p{Cf}]*)$/usD', $piece, $match );
			foreach ( array( 'literal', '(' === $piece || ')' === $piece ? 'literal' : $other, 'literal' ) as $index => $type ) {
				if ( '' === $match[ $index + 1 ] ) {
					continue;
				}
				if ( 'literal' === $type && 'literal' === ( end( $parts )[0] ?? '' ) ) {
					$parts[ array_key_last( $parts ) ][1] .= $match[ $index + 1 ];
				} else {
					$parts[] = array( $type, $match[ $index + 1 ] );
				}
			}
		}
		return $parts;
	}

	/** @return array<string, mixed> */
	private static function symbols( array $options ): array {
		static $symbols = array();
		$is_currency    = 'currency' === $options['style'];
		$key            = "{$options['icu']} {$options['numberingSystem']} $is_currency";
		if ( ! isset( $symbols[ $key ] ) ) {
			$formatter       = Data::isAvailable() ? new \NumberFormatter( self::icuName( $options['icu'], array( 'numbers' => $options['numberingSystem'] ) ), \NumberFormatter::DECIMAL ) : null;
			$get             = static fn ( string $symbol, string $default ): string => $formatter ? $formatter->getSymbol( constant( "NumberFormatter::{$symbol}_SYMBOL" ) ) : $default;
			$symbols[ $key ] = array(
				'digits'      => Data::digits()[ $options['numberingSystem'] ],
				'decimal'     => $get( $is_currency ? 'MONETARY_SEPARATOR' : 'DECIMAL_SEPARATOR', '.' ),
				'group'       => $get( $is_currency ? 'MONETARY_GROUPING_SEPARATOR' : 'GROUPING_SEPARATOR', ',' ),
				'minus'       => $get( 'MINUS_SIGN', '-' ),
				'plus'        => $get( 'PLUS_SIGN', '+' ),
				'percent'     => $get( 'PERCENT', '%' ),
				'exponential' => $get( 'EXPONENTIAL', 'E' ),
				'infinity'    => $get( 'INFINITY', '∞' ),
				'nan'         => $get( 'NAN', 'NaN' ),
			);
		}
		return $symbols[ $key ];
	}

	/** @return list<array> The parts of a range such as `$3 – $5`. */
	private static function range( array $options, mixed $start, mixed $end ): array {
		if ( null === $start || null === $end ) {
			Rt::fail( 'TypeError', 'start and end must not be undefined' );
		}
		$start = self::value( $start );
		$end   = self::value( $end );
		if ( is_nan( (float) $start ) || is_nan( (float) $end ) ) {
			Rt::fail( 'RangeError', 'Invalid number value' );
		}
		$mark     = static fn ( array $parts, string $source ): array => array_map( static fn ( array $part ): array => array( $part[0], $part[1], array( 'source' => $source ) ), $parts );
		$first    = self::sections( $options, $start );
		$last     = self::sections( $options, $end );
		$patterns = Data::get( $options['icu'], 'ICUDATA', 'NumberElements', 'latn', 'miscPatterns' ) ?? array();
		if ( $first === $last ) {
			$pattern = explode( '{0}', $patterns['approximately'] ?? '~{0}' );
			$sign    = static fn ( string $text ): array => '' === $text ? array() : array( array( 'approximatelySign', $text ) );
			return $mark( array( ...$sign( $pattern[0] ), ...array_merge( ...$first ), ...$sign( $pattern[1] ) ), 'shared' );
		}
		$separator = str_replace( array( '{0}', '{1}' ), '', $patterns['range'] ?? '{0}–{1}' );

		// As in ICU: The unit is only there once. What is around the number too, if it is the same and more than one character.
		[ $unit_before, $before_first, $after_first ]             = self::affixes( $options, $first );
		[ , $before_last, $after_last, $unit_after ]              = self::affixes( $options, $last );
		$around    = self::join( $before_first ) . self::join( $after_first );
		$is_shared = mb_strlen( $around ) > 1 && $before_first === $before_last && $after_first === $after_last;
		if ( trim( $separator ) === $separator && ( ( ! $is_shared && '' !== $around ) || in_array( 'exponentInteger', array_column( $first[1], 0 ), true ) ) ) {
			$separator = " $separator ";
		}
		return array(
			...$mark( $unit_before, 'shared' ),
			...$mark( $before_first, $is_shared ? 'shared' : 'startRange' ),
			...$mark( $first[1], 'startRange' ),
			...$mark( $is_shared ? array() : $after_first, 'startRange' ),
			...$mark( array( array( 'literal', $separator ) ), 'shared' ),
			...$mark( $is_shared ? array() : $before_last, 'endRange' ),
			...$mark( $last[1], 'endRange' ),
			...$mark( $after_last, $is_shared ? 'shared' : 'endRange' ),
			...$mark( $unit_after, 'shared' ),
		);
	}

	/**
	 * Separates the unit from the rest of what is around a number, such as its sign.
	 *
	 * @param array{0: list<array>, 1: list<array>, 2: list<array>} $sections
	 * @return array{0: list<array>, 1: list<array>, 2: list<array>, 3: list<array>} The unit before the number, what is before it, what is after it, and the unit after it.
	 */
	private static function affixes( array $options, array $sections ): array {
		$type   = match ( true ) {
			'unit' === $options['style'] && 'percent' !== $options['unit'] => 'unit',
			'currency' === $options['style'] && 'name' === $options['currencyDisplay'] => 'currency',
			default => null,
		};
		$before = array_reverse( $sections[0] );
		$after  = $sections[2];
		$places = array();
		foreach ( array( $before, $after ) as $parts ) {
			$place = array_search( $type, array_column( $parts, 0 ), true );
			$place = false === $place ? count( $parts ) : $place;
			// The space between the number and its unit belongs to the unit.
			$places[] = $place > 0 && $place < count( $parts ) && 'literal' === $parts[ $place - 1 ][0] ? $place - 1 : $place;
		}
		return array(
			array_reverse( array_slice( $before, $places[0] ) ),
			array_reverse( array_slice( $before, 0, $places[0] ) ),
			array_slice( $after, 0, $places[1] ),
			array_slice( $after, $places[1] ),
		);
	}
}
