<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use WordPress\React\JS\{Obj, Rt};

use function implode, in_array, max, min, substr;

/** The options for rounding, which numbers and plurals have. */
trait Digits {
	/**
	 * Reads the options, as `SetNumberFormatDigitOptions()` does.
	 *
	 * @return array<string, mixed>
	 */
	protected static function digits( Obj $options, int $minimum, int $maximum, string $notation ): array {
		$integer  = self::number( $options->get( 'minimumIntegerDigits' ), 'minimumIntegerDigits', 1, 21, 1 );
		$least    = $options->get( 'minimumFractionDigits' );
		$most     = $options->get( 'maximumFractionDigits' );
		$shortest = $options->get( 'minimumSignificantDigits' );
		$longest  = $options->get( 'maximumSignificantDigits' );
		$step     = self::number( $options->get( 'roundingIncrement' ), 'roundingIncrement', 1, 5000, 1 );
		if ( ! in_array( $step, array( 1, 2, 5, 10, 20, 25, 50, 100, 200, 250, 500, 1000, 2000, 2500, 5000 ), true ) ) {
			Rt::fail( 'RangeError', 'roundingIncrement value is out of range.' );
		}
		$mode     = self::choice( $options, 'roundingMode', array( 'ceil', 'floor', 'expand', 'trunc', 'halfCeil', 'halfFloor', 'halfExpand', 'halfTrunc', 'halfEven' ), 'halfExpand' );
		$priority = self::choice( $options, 'roundingPriority', array( 'auto', 'morePrecision', 'lessPrecision' ), 'auto' );
		$zeros    = self::choice( $options, 'trailingZeroDisplay', array( 'auto', 'stripIfInteger' ), 'auto' );
		if ( 1 !== $step ) {
			$maximum = $minimum;
		}

		$has_significant = null !== $shortest || null !== $longest;
		$has_fraction    = null !== $least || null !== $most;
		$is_auto         = 'auto' === $priority;
		$significant     = ! $is_auto || $has_significant;
		$fraction        = ! $is_auto || ( ! $has_significant && ( $has_fraction || 'compact' !== $notation ) );
		$result          = array( 'minimumIntegerDigits' => $integer );
		if ( $significant ) {
			$shortest = self::number( $shortest, 'minimumSignificantDigits', 1, 21, 1 );
			$longest  = self::number( $longest, 'maximumSignificantDigits', $shortest, 21, 21 );
		}
		if ( $fraction ) {
			$least = self::number( $least, 'minimumFractionDigits', 0, 100 );
			$most  = self::number( $most, 'maximumFractionDigits', 0, 100 );
			if ( null !== $least && null !== $most && $least > $most ) {
				Rt::fail( 'RangeError', 'maximumFractionDigits value is out of range.' );
			}
			$most  ??= max( $maximum, $least ?? 0 );
			$least ??= min( $minimum, $most );
			$result += array(
				'minimumFractionDigits' => $least,
				'maximumFractionDigits' => $most,
			);
		}
		if ( ! $significant && ! $fraction ) {
			$result  += array(
				'minimumFractionDigits' => 0,
				'maximumFractionDigits' => 0,
			);
			$shortest = 1;
			$longest  = 2;
			$priority = 'morePrecision';
		}
		if ( $significant || ! $fraction ) {
			$result += array(
				'minimumSignificantDigits' => $shortest,
				'maximumSignificantDigits' => $longest,
			);
		}
		if ( 1 !== $step ) {
			if ( isset( $result['maximumSignificantDigits'] ) ) {
				Rt::fail( 'TypeError', 'roundingIncrement value is invalid.' );
			}
			if ( $result['minimumFractionDigits'] !== $result['maximumFractionDigits'] ) {
				Rt::fail( 'RangeError', 'roundingIncrement value is out of range.' );
			}
		}
		return $result + array(
			'roundingIncrement'   => $step,
			'roundingMode'        => $mode,
			'roundingPriority'    => $priority,
			'trailingZeroDisplay' => $zeros,
		);
	}

	/** Returns the options for rounding in the language of ICU. */
	protected static function skeleton( array $options ): string {
		$mode      = array(
			'ceil'       => 'ceiling',
			'floor'      => 'floor',
			'expand'     => 'up',
			'trunc'      => 'down',
			'halfCeil'   => 'half-ceiling',
			'halfFloor'  => 'half-floor',
			'halfExpand' => 'half-up',
			'halfTrunc'  => 'half-down',
			'halfEven'   => 'half-even',
		)[ $options['roundingMode'] ];
		$precision = array();
		$digits    = $options['maximumFractionDigits'] ?? 0;
		if ( 1 !== $options['roundingIncrement'] ) {
			$step        = str_pad( (string) $options['roundingIncrement'], $digits + 1, '0', STR_PAD_LEFT );
			$precision[] = 'precision-increment/' . ( $digits ? substr( $step, 0, -$digits ) . '.' . substr( $step, -$digits ) : $step );
		} elseif ( isset( $options['maximumFractionDigits'] ) ) {
			$precision[] = '.' . str_repeat( '0', $options['minimumFractionDigits'] ) . str_repeat( '#', $digits - $options['minimumFractionDigits'] );
		}
		if ( isset( $options['maximumSignificantDigits'] ) ) {
			$precision[] = str_repeat( '@', $options['minimumSignificantDigits'] ) . str_repeat( '#', $options['maximumSignificantDigits'] - $options['minimumSignificantDigits'] )
				. ( isset( $precision[0] ) ? ( 'morePrecision' === $options['roundingPriority'] ? 'r' : 's' ) : '' );
		}
		return implode( '/', $precision ) . ( 'stripIfInteger' === $options['trailingZeroDisplay'] ? '/w' : '' ) . " rounding-mode-$mode"
			. ( $options['minimumIntegerDigits'] > 1 ? ' integer-width/+' . str_repeat( '0', $options['minimumIntegerDigits'] ) : '' );
	}
}
