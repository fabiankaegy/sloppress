<?php
/**
 * WP_Written_Value class
 *
 * @package WordPress
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * A value that people write in several ways, such as "240 €", "€240" and "240,00 €".
 *
 * It finds the value in a text, however it is written there, and writes another one in the same way. So "€240" becomes
 * "€260" and "240,00 €" becomes "260,00 €".
 *
 * There are amounts with a currency or a percent sign, phone numbers, times and opening hours, and email addresses.
 * Everything else is a text, where only spaces, quotes and dashes can be different.
 *
 * It knows nothing about HTML or WordPress.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Written_Value {

	/**
	 * What can be between two parts of a value. Also a space that does not break, which is `\s` with the modifier `u`.
	 *
	 * @since 7.3.0
	 */
	private const SPACE = '\s';

	/**
	 * How people write currencies, the way that is used most first.
	 *
	 * @since 7.3.0
	 */
	private const UNITS = array(
		'EUR' => array( '€', 'EUR', 'Euros', 'Euro' ),
		'USD' => array( 'US$', 'USD', '$', 'dollars', 'dollar' ),
		'GBP' => array( '£', 'GBP', 'pounds', 'pound' ),
		'CHF' => array( 'CHF', 'SFr.', 'Fr.', 'Franken' ),
		'JPY' => array( '¥', 'JPY', 'yen' ),
		'PLN' => array( 'zł', 'PLN' ),
		'SEK' => array( 'SEK' ),
		'NOK' => array( 'NOK' ),
		'DKK' => array( 'DKK' ),
		'CZK' => array( 'Kč', 'CZK' ),
		'%'   => array( '%', 'Prozent', 'percent' ),
	);

	/**
	 * A number with or without separators.
	 *
	 * @since 7.3.0
	 */
	private const NUMBER = '(?:[0-9]{1,3}(?:[.,\'’\s][0-9]{3})+|[0-9]+)(?:[.,][0-9]{1,2}(?![0-9]))?';

	/**
	 * A time, which can also be only an hour.
	 *
	 * @since 7.3.0
	 */
	private const TIME = '(?:2[0-4]|[01]?[0-9])(?:[:.][0-5][0-9])?(?:\s?(?:Uhr|h|[ap]m|[ap]\.\s?m\.|o[\'’]clock)(?![\p{L}]))?';

	/**
	 * What is between the two times of opening hours.
	 *
	 * @since 7.3.0
	 */
	private const TO = '\s?(?:[-–—]|bis|to|until|till|und|and)\s?';

	/**
	 * What can be between the digits of a phone number.
	 *
	 * @since 7.3.0
	 */
	private const PHONE_SPACE = '[\s()\/.\-–]{0,3}';

	/**
	 * Codes of countries with two digits. The other ones have three, except for 1 and 7.
	 *
	 * @since 7.3.0
	 */
	private const COUNTRY_CODES = '/^(?:1|7|2[07]|3[0-469]|4[013-9]|5[1-8]|6[0-6]|8[1246]|9[0-58])/';

	/**
	 * Constructor. Use parse().
	 *
	 * @since 7.3.0
	 *
	 * @param string               $text  The value as somebody wrote it.
	 * @param string               $kind  `amount`, `phone`, `hours`, `email`, or `text`.
	 * @param array<string, mixed> $parts What it means, see the function for its kind.
	 */
	private function __construct(
		public readonly string $text,
		public readonly string $kind,
		private readonly array $parts
	) {}

	/**
	 * Reads a value.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text One line of text.
	 */
	public static function parse( string $text ): self {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		foreach ( array( 'email', 'amount', 'hours', 'phone' ) as $kind ) {
			$parts = self::{"read_$kind"}( $text );
			if ( $parts ) {
				return new self( $text, $kind, $parts );
			}
		}
		return new self( $text, 'text', array() );
	}

	/**
	 * Finds the value in a text.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text without HTML.
	 * @return array[] {
	 *     The places, in their order.
	 *
	 *     @type int    $start   Where it starts, in bytes.
	 *     @type string $written How it is written there.
	 *     @type string $doubt   Why this could be something else, or an empty string: `range` for one end of a range of prices,
	 *                           `no_unit` for a number on its own, `no_area_code` and `longer_number` for a phone number, and
	 *                           `case` for a text with other capitals.
	 * }
	 */
	public function find( string $text ): array {
		if ( '' === $this->text || ! wp_is_valid_utf8( $text ) ) {
			return array();
		}
		return $this->{"find_$this->kind"}( $text );
	}

	/**
	 * Writes another value in the way that this one is written somewhere.
	 *
	 * @since 7.3.0
	 *
	 * @param string $written How this value is written there.
	 * @param self   $value   The other value.
	 * @return string The other value.
	 */
	public function convert( string $written, self $value ): string {
		return $this->kind === $value->kind && 'text' !== $this->kind && 'email' !== $this->kind
			? $this->{"convert_$this->kind"}( $written, $value ) ?? $value->text
			: $value->text;
	}

	/**
	 * Checks if a link leads to the value, such as `tel:+49305550100`.
	 *
	 * @since 7.3.0
	 *
	 * @param string $url Address of the link.
	 */
	public function is_link( string $url ): bool {
		$parts = self::split_link( $url );
		if ( ! $parts || $parts['kind'] !== $this->kind ) {
			return false;
		}
		if ( 'email' === $this->kind ) {
			return 0 === strcasecmp( $parts['value'], $this->text );
		}
		// WhatsApp has the code of the country without a sign in front of it.
		$value = str_contains( $parts['start'], '//' ) ? '+' . ltrim( $parts['value'], '+0' ) : $parts['value'];
		$found = $this->find_phone( $value );
		return $found && '' === $found[0]['doubt'] && $found[0]['written'] === $value;
	}

	/**
	 * Returns the address of a link to another value of the same kind.
	 *
	 * @since 7.3.0
	 *
	 * @param string $url   Address of a link to this value.
	 * @param self   $value The other value.
	 * @return string|null Address, or null if there is none, because the other value is something else.
	 */
	public function convert_link( string $url, self $value ): ?string {
		$parts = self::split_link( $url );
		if ( ! $parts || $value->kind !== $this->kind ) {
			return null;
		}
		if ( 'email' === $this->kind ) {
			return $parts['start'] . str_replace( '%40', '@', rawurlencode( $value->text ) ) . $parts['end'];
		}
		$is_plain = str_contains( $parts['start'], '//' );
		$written  = $is_plain ? '+' . ltrim( $parts['value'], '+0' ) : $parts['value'];
		$number   = (string) preg_replace( '/[^0-9+]/', '', $this->convert_phone( $written, $value ) ?? $value->text );
		return $parts['start'] . ( $is_plain ? ltrim( $number, '+' ) : $number ) . $parts['end'];
	}

	/**
	 * Splits the address of a link to a phone number or an email address.
	 *
	 * @since 7.3.0
	 *
	 * @param string $url Address.
	 * @return array<string, string>|null The `kind` and `value`, and the `start` and `end` of the address around it.
	 */
	private static function split_link( string $url ): ?array {
		if ( ! preg_match( '~^(\s*(?:(tel|sms|callto|mailto):|https?://(?:wa\.me/|api\.whatsapp\.com/send/?\?phone=)))([^?&#;]+)(.*)$~is', $url, $matches ) ) {
			return null;
		}
		return array(
			'kind'  => 'mailto' === strtolower( $matches[2] ) ? 'email' : 'phone',
			'start' => $matches[1],
			'value' => trim( rawurldecode( $matches[3] ) ),
			'end'   => $matches[4],
		);
	}

	/**
	 * Returns parts that every text with the value has, in their order. Anything can be between them, also HTML.
	 *
	 * This is for a first look, for example in the database. Many texts have them without the value.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string[]> One or more lists. A text has all parts of one of them.
	 */
	public function get_parts_to_search(): array {
		switch ( $this->kind ) {
			case 'amount':
				$number = (string) $this->parts['whole'];
				// "1240" can be "1.240".
				return array( strlen( $number ) > 3 ? str_split( $number ) : array( $number ) );
			case 'phone':
				return array( str_split( $this->parts['local'] ) );
			case 'hours':
				$parts = array();
				foreach ( array_unique( array( intdiv( $this->parts['times'][0], 60 ), ( intdiv( $this->parts['times'][0], 60 ) + 11 ) % 12 + 1 ) ) as $hour ) {
					$parts[] = array( (string) $hour );
				}
				return $parts;
		}
		preg_match_all( '/[a-z0-9]+/i', $this->text, $matches );
		// Letters with accents can be escaped in the comment of a block.
		return array( $matches[0] ? $matches[0] : array( $this->text ) );
	}

	/**
	 * Reads an email address.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return array<string, mixed>|null Its parts, or null if it is something else.
	 */
	private static function read_email( string $text ): ?array {
		return preg_match( '/^[^\s@<>()"]+@[^\s@<>()"]+\.[\p{L}]{2,}$/u', $text ) ? array( 'address' => $text ) : null;
	}

	/**
	 * Finds an email address.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return array[] See find().
	 */
	private function find_email( string $text ): array {
		return self::match_all( '/(?<![\p{L}\p{N}._%+-])' . preg_quote( $this->text, '/' ) . '(?![\p{L}\p{N}-]|\.[\p{L}\p{N}])/iu', $text );
	}

	/**
	 * Reads an amount.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return array<string, mixed>|null The `unit`, the `whole` number and its `cents`, or null if it is something else.
	 */
	private static function read_amount( string $text ): ?array {
		$found = self::match_amounts( $text );
		return 1 === count( $found ) && $found[0]['written'] === $text && null !== $found[0]['unit'] ? $found[0] : null;
	}

	/**
	 * Finds all numbers with their currency.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return array[] List of places with `start`, `written`, the `unit` or null, the `whole` number and its `cents`, and
	 *                 the `number` as it is written with its place `at` in `written`.
	 */
	private static function match_amounts( string $text ): array {
		static $units = null, $pattern = null;
		if ( ! $pattern ) {
			foreach ( self::UNITS as $unit => $names ) {
				foreach ( $names as $name ) {
					$units[ mb_strtolower( $name ) ] = $unit;
				}
			}
			// The longest one first.
			$names = array_keys( $units );
			usort( $names, static fn( string $a, string $b ): int => strlen( $b ) - strlen( $a ) );
			$names   = implode( '|', array_map( static fn( string $name ): string => preg_quote( $name, '/' ), $names ) );
			$pattern = '/(?<![0-9])(?<![0-9][.,\'’])(?:(?<!\p{L})(?P<before>' . $names . ')\s?)?(?P<number>' . self::NUMBER . ')(?P<dash>[.,][-–—]+)?(?:[\s-]?(?P<after>' . $names . ')(?!\p{L}))?(?![0-9]|[.,\'’][0-9])/iu';
		}
		preg_match_all( $pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL );
		$found = array();
		foreach ( $matches as $match ) {
			$number = $match['number'][0];
			// The last part is cents if it has one or two digits. "1.240" has none.
			preg_match( '/^(.*?)(?:[.,]([0-9]{1,2}))?$/su', $number, $parts );
			$unit    = $match['before'][0] ?? $match['after'][0] ?? null;
			$found[] = array(
				'start'   => $match[0][1],
				'written' => $match[0][0],
				'unit'    => null === $unit ? null : $units[ mb_strtolower( $unit ) ],
				'whole'   => (int) preg_replace( '/[^0-9]/', '', $parts[1] ),
				'cents'   => (int) str_pad( $parts[2] ?? '', 2, '0' ),
				'number'  => $number . ( $match['dash'][0] ?? '' ),
				'at'      => $match['number'][1] - $match[0][1],
			);
		}
		return $found;
	}

	/**
	 * Finds an amount.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return array[] See find().
	 */
	private function find_amount( string $text ): array {
		$places  = array();
		$amounts = self::match_amounts( $text );
		foreach ( $amounts as $index => $amount ) {
			if ( $amount['whole'] !== $this->parts['whole'] || $amount['cents'] !== $this->parts['cents'] ) {
				continue;
			}
			$end  = $amount['start'] + strlen( $amount['written'] );
			$next = $amounts[ $index + 1 ] ?? null;
			$last = $amounts[ $index - 1 ] ?? null;
			// In "240–300 €", only the second number has a currency.
			$is_start = $next && preg_match( '/^' . self::TO . '$/iu', substr( $text, $end, $next['start'] - $end ) );
			$is_end   = $last && preg_match( '/^' . self::TO . '$/iu', substr( $text, $last['start'] + strlen( $last['written'] ), $amount['start'] - $last['start'] - strlen( $last['written'] ) ) );
			$unit     = $amount['unit'] ?? ( $is_start ? $next['unit'] : null ) ?? ( $is_end ? $last['unit'] : null );
			$is_alone = null === $unit && trim( $text ) === $amount['written'];
			if ( $unit === $this->parts['unit'] || $is_alone ) {
				$places[] = array(
					'start'   => $amount['start'],
					'written' => $amount['written'],
					'doubt'   => $is_alone ? 'no_unit' : ( $is_start || $is_end ? 'range' : '' ),
				);
			}
		}
		return $places;
	}

	/**
	 * Writes another amount like this one.
	 *
	 * @since 7.3.0
	 *
	 * @param string $written How this one is written.
	 * @param self   $value   The other one.
	 * @return string|null The other amount, or null to write it as somebody did.
	 */
	private function convert_amount( string $written, self $value ): ?string {
		$old = self::match_amounts( $written )[0] ?? null;
		if ( ! $old || $value->parts['unit'] !== $this->parts['unit'] ) {
			return null;
		}
		preg_match( '/^[0-9]+(?:([.,\'’\s])[0-9]{3})*(?:([.,])([0-9]{1,2}|[-–—]+))?$/u', $old['number'], $style );
		preg_match( '/^[0-9]+(?:([.,\'’\s])[0-9]{3})*(?:([.,])([0-9]{1,2}|[-–—]+))?$/u', $value->parts['number'], $new_style );
		// What is not there to see comes from how somebody wrote the new one.
		$has_group = $this->parts['whole'] >= 1000;
		$group     = $has_group ? $style[1] ?? '' : $new_style[1] ?? '';
		$point     = ( $style[2] ?? '' ) . ( $new_style[2] ?? '' );
		$point     = '' === $point ? ( '.' === $group ? ',' : '.' ) : $point[0];
		if ( $group === $point ) {
			$group = '.' === $point ? ',' : '.';
		}
		$number = '' === $group ? (string) $value->parts['whole'] : (string) preg_replace( '/(?<=[0-9])(?=(?:[0-9]{3})+$)/', $group, (string) $value->parts['whole'] );
		$cents  = $style[3] ?? '';
		if ( $value->parts['cents'] ) {
			$number .= $point . str_pad( (string) $value->parts['cents'], 2, '0', STR_PAD_LEFT );
		} elseif ( '' !== $cents ) {
			$number .= $point . ( is_numeric( $cents ) ? str_repeat( '0', strlen( $cents ) ) : $cents );
		}
		return substr_replace( $written, $number, $old['at'], strlen( $old['number'] ) );
	}

	/**
	 * Reads a phone number.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return array<string, mixed>|null Null if it is something else. Otherwise:
	 *                                   - `country`: The code of the country without a sign, or an empty string.
	 *                                   - `number`:  All digits after that, without the zero in front of the area code.
	 *                                   - `local`:   The digits without the area code, if somebody wrote it on its own.
	 *                                   - `has_zero`: Whether a number inside of the country starts with a zero.
	 *                                   - `rest`:    How the number is written after the country and the zero.
	 */
	private static function read_phone( string $text ): ?array {
		if ( ! preg_match( '/^(?:\+|\(\+)?[0-9(][0-9\s()\/.\-–]*[0-9]$/u', $text ) || preg_match( '/^[0-9]{1,4}[.\-\/][0-9]{1,2}[.\-\/][0-9]{1,4}$/', $text ) ) {
			return null;
		}
		$country = '';
		$rest    = $text;
		if ( preg_match( '/^\(?(?:\+|00)[\s]?(.+)$/u', $text, $matches ) ) {
			$digits  = (string) preg_replace( '/[^0-9]/', '', $matches[1] );
			$country = preg_match( self::COUNTRY_CODES, $digits, $code ) ? $code[0] : substr( $digits, 0, 3 );
			// Everything after the digits of the code.
			$rest = (string) preg_replace( '/^(?:[^0-9]*[0-9]){' . strlen( $country ) . '}[^0-9(]*/u', '', $matches[1] );
			$rest = (string) preg_replace( '/^\(0\)\s?/', '', $rest );
		}
		$has_zero = '' !== $country ? '1' !== $country : (bool) preg_match( '/^\(?0/', $rest );
		// "(030) 555" without the zero is "(30) 555", and nobody writes that.
		$rest   = (string) preg_replace( '/^\((0?)([0-9]+)\)/', '$1$2', $rest );
		$rest   = '' === $country && $has_zero ? substr( $rest, 1 ) : $rest;
		$number = (string) preg_replace( '/[^0-9]/', '', $rest );
		if ( strlen( $number ) < 6 || strlen( $number ) > 14 ) {
			return null;
		}
		$groups = preg_split( '/[^0-9]+/', $rest, -1, PREG_SPLIT_NO_EMPTY );
		$local  = count( $groups ) > 1 && ( $has_zero || '1' === $country || 10 === strlen( $number ) ) ? implode( '', array_slice( $groups, 1 ) ) : $number;
		return array(
			'country'  => $country,
			'number'   => $number,
			'local'    => strlen( $local ) >= 5 ? $local : $number,
			'has_zero' => $has_zero,
			'rest'     => $rest,
		);
	}

	/**
	 * Finds a phone number.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return array[] See find().
	 */
	private function find_phone( string $text ): array {
		$country = '' === $this->parts['country'] ? '[0-9]{1,3}' : $this->parts['country'];
		$start   = '\(?(?:\+|00)\s?' . $country . self::PHONE_SPACE . '(?:0\)\s?)?|\(?0' . self::PHONE_SPACE;
		// Inside of North America, people write the number without anything in front of it.
		$start  = $this->parts['has_zero'] ? "(?:$start)" : "(?:$start|1" . self::PHONE_SPACE . '|\()?';
		$digits = static fn( string $number ): string => implode( self::PHONE_SPACE, str_split( $number ) );
		$end    = '(?P<more>\s?[-–]\s?[0-9]{1,4})?(?![0-9])';
		$before = '(?<![0-9+])(?<![0-9][.,\/-])';
		$places = self::match_all( '/' . $before . $start . $digits( $this->parts['number'] ) . $end . '/u', $text, 'longer_number' );
		if ( $this->parts['local'] === $this->parts['number'] ) {
			return $places;
		}
		foreach ( self::match_all( '/' . $before . $digits( $this->parts['local'] ) . $end . '/u', $text, 'longer_number' ) as $local ) {
			$is_part = array_filter( $places, static fn( array $place ): bool => $local['start'] >= $place['start'] && $local['start'] < $place['start'] + strlen( $place['written'] ) );
			// The digits before it are another area code.
			if ( ! $is_part && ! preg_match( '/[0-9][\s()\/]{0,3}$/u', substr( $text, 0, $local['start'] ) ) ) {
				$places[] = array( 'doubt' => 'no_area_code' ) + $local;
			}
		}
		usort( $places, static fn( array $a, array $b ): int => $a['start'] - $b['start'] );
		return $places;
	}

	/**
	 * Writes another phone number like this one.
	 *
	 * @since 7.3.0
	 *
	 * @param string $written How this one is written.
	 * @param self   $value   The other one.
	 * @return string|null The other number, or null to write it as somebody did.
	 */
	private function convert_phone( string $written, self $value ): ?string {
		$old = $this->parts;
		$new = $value->parts;
		if ( ! preg_match( '/^\(?(?:\+|00)/', $written ) ) {
			// Inside of the same country.
			$is_same = '' === $new['country'] || '' === $old['country'] || $new['country'] === $old['country'];
			$code    = '';
		} else {
			// The code is everything that is not part of the number.
			$code    = substr( (string) preg_replace( array( '/\(0\)/', '/^\(?(?:\+|00)/', '/[^0-9]/' ), '', $written ), 0, -strlen( $old['number'] ) );
			$is_same = '' === $new['country'] || $new['country'] === $code;
		}
		if ( ! $is_same ) {
			return null;
		}
		$get_area = static fn( array $parts ): int => strlen( $parts['number'] ) - strlen( $parts['local'] );
		if ( strlen( $new['number'] ) === strlen( $old['number'] ) && $get_area( $new ) === $get_area( $old ) ) {
			// Digit by digit, so everything around them stays.
			$digits = str_split( $new['number'] );
			$result = '';
			foreach ( array_reverse( mb_str_split( $written ) ) as $character ) {
				$result = ( $digits && ctype_digit( $character ) ? array_pop( $digits ) : $character ) . $result;
			}
			return $result;
		}
		if ( '' !== $code ) {
			preg_match( '/^\(?(?:\+|00)/', $written, $sign );
			return ltrim( $sign[0], '(' ) . $code . ' ' . $new['rest'];
		}
		return ( $new['has_zero'] ? '0' : '' ) . $new['rest'];
	}

	/**
	 * Reads a time, or opening hours.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return array<string, mixed>|null One or two `times` in minutes, or null if it is something else.
	 */
	private static function read_hours( string $text ): ?array {
		$found = self::match_hours( $text );
		return 1 === count( $found ) && $found[0]['written'] === $text ? $found[0] : null;
	}

	/**
	 * Finds all times and opening hours.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return array[] List of places with `start`, `written`, and one or two `times` in minutes.
	 */
	private static function match_hours( string $text ): array {
		preg_match_all( '/(?<![\p{L}\p{N}:.,\/-])(?P<from>' . self::TIME . ')(?:' . self::TO . '(?P<to>' . self::TIME . '))?(?![0-9:%€$£]|[.,\/-][0-9])/iu', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL );
		$found = array();
		foreach ( $matches as $match ) {
			$written = array_filter( array( $match['from'], $match['to'] ?? null ), static fn( $part ): bool => null !== ( $part[0] ?? null ) );
			$times   = array_map( static fn( array $part ): array => self::read_time( $part[0] ), $written );
			$last    = $times[1] ?? $times[0];
			// "10.30" and "10" are only times when something says so. "9–17 Uhr" does, for both of them.
			if ( ! $last['has_word'] && ! $times[0]['has_word'] && ! array_filter( array_column( $times, 'has_colon' ) ) ) {
				continue;
			}
			if ( '' === $times[0]['half'] && isset( $times[1] ) && '' !== $times[1]['half'] && $times[0]['hour'] <= 12 ) {
				// "2–5 pm" are both in the afternoon, and "9–5 pm" are not.
				$is_same          = $times[0]['hour'] % 12 < $times[1]['hour'] % 12;
				$times[0]['half'] = $is_same ? $times[1]['half'] : 'am';
			}
			$found[] = array(
				'start'   => $match[0][1],
				'written' => $match[0][0],
				'times'   => array_map(
					static function ( array $time ): int {
						$hour = '' === $time['half'] ? $time['hour'] : $time['hour'] % 12 + ( 'pm' === $time['half'] ? 12 : 0 );
						return $hour * 60 + $time['minutes'];
					},
					$times
				),
			);
		}
		return $found;
	}

	/**
	 * Reads one time.
	 *
	 * @since 7.3.0
	 *
	 * @param string $written How it is written.
	 * @return array<string, mixed> The `hour` and `minutes` as they are written, `am`, `pm` or nothing as the `half`, and
	 *                              what says that it is a time.
	 */
	private static function read_time( string $written ): array {
		preg_match( '/^([0-9]+)(?:([:.])([0-9]{2}))?\s?(.*)$/su', $written, $parts );
		$word = strtolower( (string) preg_replace( '/[^a-z]/i', '', $parts[4] ) );
		return array(
			'hour'      => (int) $parts[1],
			'minutes'   => (int) $parts[3],
			'half'      => in_array( $word, array( 'am', 'pm' ), true ) ? $word : '',
			'has_word'  => '' !== $word,
			'has_colon' => ':' === $parts[2],
		);
	}

	/**
	 * Finds a time or opening hours. One time is also found in opening hours.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return array[] See find().
	 */
	private function find_hours( string $text ): array {
		$places = array();
		foreach ( self::match_hours( $text ) as $hours ) {
			if ( $hours['times'] === $this->parts['times'] ) {
				$places[] = array( 'doubt' => '' ) + array_intersect_key( $hours, array_flip( array( 'start', 'written' ) ) );
				continue;
			}
			if ( 1 === count( $this->parts['times'] ) && in_array( $this->parts['times'][0], $hours['times'], true ) ) {
				$places[] = array( 'doubt' => 'range' ) + array_intersect_key( $hours, array_flip( array( 'start', 'written' ) ) );
			}
		}
		return $places;
	}

	/**
	 * Writes another time like this one.
	 *
	 * @since 7.3.0
	 *
	 * @param string $written How this one is written.
	 * @param self   $value   The other one.
	 * @return string|null The other time, or null to write it as somebody did.
	 */
	private function convert_hours( string $written, self $value ): ?string {
		$times = self::match_hours( $written )[0]['times'] ?? array();
		if ( count( $value->parts['times'] ) !== count( $this->parts['times'] ) || ! $times ) {
			return null;
		}
		// "18 Uhr" is also a part of "9–18 Uhr", where the other time stays.
		$new_times = count( $times ) > count( $this->parts['times'] ) ? array_map( fn( int $time ): int => $time === $this->parts['times'][0] ? $value->parts['times'][0] : $time, $times ) : $value->parts['times'];
		preg_match_all( '/' . self::TIME . '/iu', $written, $matches, PREG_OFFSET_CAPTURE );
		$has_half = (bool) preg_match( '/[ap]\.?\s?m/i', $written );
		// How somebody separates minutes, if this one has none.
		preg_match( '/[0-9]([:.])[0-9]{2}/', $written . ' ' . $value->text . ' 0:00', $point );
		$result = $written;
		foreach ( array_reverse( $matches[0], true ) as $index => list( $time, $start ) ) {
			$old  = self::read_time( $time );
			$new  = $new_times[ $index ];
			$last = $new_times[1] ?? 0;
			$hour = intdiv( $new, 60 );
			$text = (string) ( $has_half ? ( $hour + 11 ) % 12 + 1 : $hour );
			if ( preg_match( '/^0[0-9]/', $time ) || ( ! $has_half && $old['hour'] >= 10 && preg_match( '/(?<![0-9])0[0-9]/', $written . ' ' . $value->text ) ) ) {
				$text = str_pad( $text, 2, '0', STR_PAD_LEFT );
			}
			if ( preg_match( '/^[0-9]+[:.]/', $time ) || $new % 60 ) {
				$text .= $point[1] . str_pad( (string) ( $new % 60 ), 2, '0', STR_PAD_LEFT );
			}
			preg_match( '/^[0-9]+(?:[:.][0-9]{2})?(.*)$/su', $time, $word );
			$end = $word[1];
			if ( '' !== $old['half'] ) {
				$end = (string) preg_replace_callback( '/[ap](?=\.?\s?m)/i', static fn( array $letter ): string => ctype_upper( $letter[0] ) ? ( $hour >= 12 ? 'P' : 'A' ) : ( $hour >= 12 ? 'p' : 'a' ), $end, 1 );
			} elseif ( $has_half && ( $hour >= 12 ) !== ( $hour % 12 < intdiv( $last, 60 ) % 12 && $last >= 720 ) ) {
				// "2–5 pm" is not enough for a new one that starts in the morning. See match_hours().
				$end = $hour >= 12 ? ' pm' : ' am';
			}
			$result = substr_replace( $result, $text . $end, $start, strlen( $time ) );
		}
		return $result;
	}

	/**
	 * Finds a text, also with other spaces, quotes and dashes.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return array[] See find().
	 */
	private function find_text( string $text ): array {
		$pattern = '';
		foreach ( mb_str_split( $this->text ) as $character ) {
			if ( ' ' === $character ) {
				$pattern .= self::SPACE . '+';
			} elseif ( preg_match( '/[\'’‘]/u', $character ) ) {
				$pattern .= '[\'’‘]';
			} elseif ( preg_match( '/["“”„]/u', $character ) ) {
				$pattern .= '["“”„]';
			} elseif ( preg_match( '/[-–—‑]/u', $character ) ) {
				$pattern .= '[-–—‑]';
			} else {
				$pattern .= preg_quote( $character, '/' );
			}
		}
		// Not a part of another word or number.
		$before = preg_match( '/^[\p{L}\p{N}]/u', $this->text ) ? '(?<![\p{L}\p{N}])' . ( preg_match( '/^[0-9]/', $this->text ) ? '(?<![0-9][.,])' : '' ) : '';
		$after  = preg_match( '/[\p{L}\p{N}]$/u', $this->text ) ? '(?![\p{L}\p{N}])' . ( preg_match( '/[0-9]$/', $this->text ) ? '(?![.,][0-9])' : '' ) : '';
		$places = self::match_all( "/$before$pattern$after/iu", $text );
		foreach ( $places as $index => $place ) {
			if ( ! preg_match( "/^$pattern$/u", $place['written'] ) ) {
				$places[ $index ]['doubt'] = 'case';
			}
		}
		return $places;
	}

	/**
	 * Finds all matches of a pattern.
	 *
	 * @since 7.3.0
	 *
	 * @param string $pattern Pattern.
	 * @param string $text    Text.
	 * @param string $doubt   Optional. The doubt when the group `more` is there. This part does not belong to the value.
	 * @return array[] See find().
	 */
	private static function match_all( string $pattern, string $text, string $doubt = '' ): array {
		preg_match_all( $pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL );
		return array_map(
			static function ( array $match ) use ( $doubt ): array {
				$more = $match['more'][0] ?? '';
				return array(
					'start'   => $match[0][1],
					'written' => substr( $match[0][0], 0, strlen( $match[0][0] ) - strlen( $more ) ),
					'doubt'   => '' === $more ? '' : $doubt,
				);
			},
			$matches
		);
	}
}
