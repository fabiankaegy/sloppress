<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function chr, count, explode, implode, in_array, is_array, is_string, max, min, ord, preg_match, sprintf, str_contains, str_replace, str_starts_with, strlen;

/**
 * Translates the pattern of a regular expression to PCRE, which has other rules for many things.
 *
 * Patterns work on whole characters, but without the flags `u` and `v`, JavaScript works on halves of
 * surrogate pairs. So a class of first halves with a class of second halves becomes a class of characters.
 */
final class Pattern {
	/** What a set of characters contains. */
	private const EMPTY = array(
		'ranges'  => array(),
		'classes' => '',
		'matcher' => null,
		'strings' => array(),
	);

	private const DIGIT = array( array( 0x30, 0x39 ) );
	private const WORD  = array( array( 0x30, 0x39 ), array( 0x41, 0x5A ), array( 0x5F, 0x5F ), array( 0x61, 0x7A ) );
	private const SPACE = array( array( 0x9, 0xD ), array( 0x20, 0x20 ), array( 0xA0, 0xA0 ), array( 0x1680, 0x1680 ), array( 0x2000, 0x200A ), array( 0x2028, 0x2029 ), array( 0x202F, 0x202F ), array( 0x205F, 0x205F ), array( 0x3000, 0x3000 ), array( 0xFEFF, 0xFEFF ) );
	private const LINE  = '\n\r\x{2028}\x{2029}';

	/** The groups of characters that PCRE only knows by their letter. */
	private const CATEGORIES = array(
		'Letter'      => 'L',
		'Mark'        => 'M',
		'Number'      => 'N',
		'Punctuation' => 'P',
		'Symbol'      => 'S',
		'Separator'   => 'Z',
		'Other'       => 'C',
	);

	/** The binary properties of Unicode that patterns can use. */
	private const PROPERTIES = array( 'ASCII_Hex_Digit', 'Alphabetic', 'Bidi_Control', 'Bidi_Mirrored', 'Case_Ignorable', 'Cased', 'Changes_When_Casefolded', 'Changes_When_Casemapped', 'Changes_When_Lowercased', 'Changes_When_NFKC_Casefolded', 'Changes_When_Titlecased', 'Changes_When_Uppercased', 'Dash', 'Default_Ignorable_Code_Point', 'Deprecated', 'Diacritic', 'Emoji', 'Emoji_Component', 'Emoji_Modifier', 'Emoji_Modifier_Base', 'Emoji_Presentation', 'Extended_Pictographic', 'Extender', 'Grapheme_Base', 'Grapheme_Extend', 'Hex_Digit', 'IDS_Binary_Operator', 'IDS_Trinary_Operator', 'ID_Continue', 'ID_Start', 'Ideographic', 'Join_Control', 'Logical_Order_Exception', 'Lowercase', 'Math', 'Noncharacter_Code_Point', 'Pattern_Syntax', 'Pattern_White_Space', 'Quotation_Mark', 'Radical', 'Regional_Indicator', 'Sentence_Terminal', 'Soft_Dotted', 'Terminal_Punctuation', 'Unified_Ideograph', 'Uppercase', 'Variation_Selector', 'White_Space', 'XID_Continue', 'XID_Start' );

	private const EMOJI = '(?:\p{Regional_Indicator}{2}|\p{Emoji}(?:\p{Emoji_Modifier}|\x{FE0F}\x{20E3}?|[\x{E0020}-\x{E007E}]+\x{E007F})?(?:\x{200D}\p{Emoji}(?:\p{Emoji_Modifier}|\x{FE0F}\x{20E3}?)?)*(?<![0-9#*]))';

	/** @var array<string, list<int>> The numbers of the groups with a name. */
	public array $names = array();

	/** The number of groups. */
	public int $groups = 0;

	/** @var list<int> The code points of the pattern. */
	private array $chars;
	private int $at = 0;
	private int $group = 0;
	private bool $has_names = false;
	private bool $is_behind = false;
	private readonly bool $unicode;
	private readonly bool $sets;

	/** The flags for the current position, which `(?i:)` changes. */
	private bool $ignore_case;
	private bool $multiline;
	private bool $dot_all;

	/** @param int $limit How often `*` and `+` repeat in a lookbehind, where PCRE needs a limit. */
	public function __construct( private readonly string $source, private readonly string $flags, private readonly int $limit = 100 ) {
		$this->sets        = str_contains( $flags, 'v' );
		$this->unicode     = $this->sets || str_contains( $flags, 'u' );
		$this->ignore_case = str_contains( $flags, 'i' );
		$this->multiline   = str_contains( $flags, 'm' );
		$this->dot_all     = str_contains( $flags, 's' );
		preg_match_all( '/[\x00-\x7F]|[\xC0-\xDF].|[\xE0-\xEF]..|[\xF0-\xF7].../s', $source, $match );
		$this->chars = array_map( self::code( ... ), $match[0] );
		$this->count();
	}

	private static function code( string $char ): int {
		return match ( strlen( $char ) ) {
			1 => ord( $char ),
			2 => ( ord( $char[0] ) & 31 ) << 6 | ord( $char[1] ) & 63,
			3 => ( ord( $char[0] ) & 15 ) << 12 | ( ord( $char[1] ) & 63 ) << 6 | ord( $char[2] ) & 63,
			default => ( ord( $char[0] ) & 7 ) << 18 | ( ord( $char[1] ) & 63 ) << 12 | ( ord( $char[2] ) & 63 ) << 6 | ord( $char[3] ) & 63,
		};
	}

	public function translate(): string {
		[ $result ] = $this->disjunction();
		if ( isset( $this->chars[ $this->at ] ) ) {
			$this->fail( 'Unmatched \')\'' );
		}
		return $result;
	}

	private function fail( string $message ): never {
		Rt::fail( 'SyntaxError', "Invalid regular expression: /$this->source/$this->flags: $message" );
	}

	/** Counts the groups, because `\1` depends on groups after it. */
	private function count(): void {
		$in_class = false;
		$count    = count( $this->chars );
		for ( $index = 0; $index < $count; $index++ ) {
			$char = $this->chars[ $index ];
			if ( 0x5C === $char ) {
				++$index;
			} elseif ( 0x5B === $char ) {
				$in_class = true;
			} elseif ( 0x5D === $char ) {
				$in_class = false;
			} elseif ( 0x28 === $char && ! $in_class ) {
				if ( 0x3F !== ( $this->chars[ $index + 1 ] ?? 0 ) ) {
					++$this->groups;
				} elseif ( 0x3C === ( $this->chars[ $index + 2 ] ?? 0 ) && ! in_array( $this->chars[ $index + 3 ] ?? 0, array( 0x3D, 0x21 ), true ) ) {
					++$this->groups;
					$this->has_names = true;
				}
			}
		}
	}

	// Reading.

	private function peek( string $text ): bool {
		foreach ( str_split( $text ) as $index => $char ) {
			if ( ( $this->chars[ $this->at + $index ] ?? -1 ) !== ord( $char ) ) {
				return false;
			}
		}
		return true;
	}

	private function eat( string $text ): bool {
		if ( ! $this->peek( $text ) ) {
			return false;
		}
		$this->at += strlen( $text );
		return true;
	}

	/** Reads as many characters as match, up to a limit. */
	private function read( string $allowed, int $limit = PHP_INT_MAX ): string {
		$result = '';
		while ( strlen( $result ) < $limit && ( $this->chars[ $this->at ] ?? 128 ) < 128 && str_contains( $allowed, chr( $this->chars[ $this->at ] ) ) ) {
			$result .= chr( $this->chars[ $this->at++ ] );
		}
		return $result;
	}

	/** Reads a number of hexadecimal digits, or nothing. */
	private function hex( int $digits ): ?int {
		$start = $this->at;
		$text  = $this->read( '0123456789abcdefABCDEF', $digits );
		if ( strlen( $text ) === $digits ) {
			return hexdec( $text );
		}
		$this->at = $start;
		return null;
	}

	/** Reads what comes after `\u`. */
	private function unicodeEscape( bool $unicode ): ?int {
		if ( $unicode && $this->eat( '{' ) ) {
			$text = $this->read( '0123456789abcdefABCDEF' );
			if ( '' === $text || ! $this->eat( '}' ) || strlen( ltrim( $text, '0' ) ) > 6 || hexdec( $text ) > 0x10FFFF ) {
				$this->fail( 'Invalid Unicode escape' );
			}
			return hexdec( $text );
		}
		$first = $this->hex( 4 );
		if ( $unicode && $first >= 0xD800 && $first <= 0xDBFF && $this->peek( '\\u' ) ) {
			$start     = $this->at;
			$this->at += 2;
			$second    = $this->hex( 4 );
			if ( $second >= 0xDC00 && $second <= 0xDFFF ) {
				return 0x10000 + ( ( $first - 0xD800 ) << 10 ) + $second - 0xDC00;
			}
			$this->at = $start;
		}
		return $first;
	}

	// The structure.

	/** @return array{0: string, 1: array<string, true>} The code, and the names of the groups in it. */
	private function disjunction(): array {
		$parts = array();
		$names = array();
		do {
			[ $parts[], $found ] = $this->alternative();
			$names              += $found;
		} while ( $this->eat( '|' ) );
		return array( implode( '|', $parts ), $names );
	}

	private function alternative(): array {
		$result = '';
		$names  = array();
		while ( isset( $this->chars[ $this->at ] ) && ! $this->peek( '|' ) && ! $this->peek( ')' ) ) {
			[ $code, $found ] = $this->term();
			if ( array_intersect_key( $names, $found ) ) {
				$this->fail( 'Duplicate capture group name' );
			}
			$names  += $found;
			$result .= $code;
		}
		return array( $result, $names );
	}

	private function term(): array {
		$names      = array();
		$repeatable = true;
		if ( $this->eat( '^' ) ) {
			return array( $this->multiline ? '(?<![^' . self::LINE . '])' : '\A', $names );
		}
		if ( $this->eat( '$' ) ) {
			return array( $this->multiline ? '(?![^' . self::LINE . '])' : '\z', $names );
		}
		if ( $this->peek( '\\b' ) || $this->peek( '\\B' ) ) {
			$word      = $this->characters( $this->word() );
			$code      = $this->peek( '\\b' ) ? "(?:(?<=$word)(?!$word)|(?<!$word)(?=$word))" : "(?:(?<=$word)(?=$word)|(?<!$word)(?!$word))";
			$this->at += 2;
			return array( $code, $names );
		}
		if ( $this->eat( '(' ) ) {
			[ $code, $names, $repeatable ] = $this->group();
		} elseif ( $this->eat( '.' ) ) {
			$code = $this->dot_all ? '(?s:.)' : '[^' . self::LINE . ']';
		} elseif ( $this->eat( '[' ) ) {
			$code = $this->characters( $this->pair( $this->characterClass() ) );
		} elseif ( $this->eat( '\\' ) ) {
			$escape = $this->atomEscape();
			$code   = is_string( $escape ) ? $escape : $this->characters( $this->pair( $escape ) );
		} else {
			$char = $this->chars[ $this->at ];
			if ( $char < 128 && str_contains( '*+?', chr( $char ) ) || ( 0x7B === $char && ( $this->unicode || $this->isQuantifier() ) ) ) {
				$this->fail( 'Nothing to repeat' );
			}
			if ( $this->unicode && ( 0x7D === $char || 0x5D === $char ) ) {
				$this->fail( 'Lone quantifier brackets' );
			}
			++$this->at;
			$code = $this->characters( $this->pair( self::range( $char, $char ) ) );
		}
		$quantifier = $this->quantifier();
		if ( '' !== $quantifier && ! $repeatable ) {
			$this->fail( 'Invalid quantifier' );
		}
		return array( $code . $quantifier, $names );
	}

	private function isQuantifier(): bool {
		$start  = $this->at;
		$result = $this->eat( '{' ) && '' !== $this->read( '0123456789' ) && ( ! $this->eat( ',' ) || null !== $this->read( '0123456789' ) ) && $this->eat( '}' );

		$this->at = $start;
		return $result;
	}

	private function quantifier(): string {
		if ( $this->eat( '*' ) ) {
			$range = array( 0, null );
		} elseif ( $this->eat( '+' ) ) {
			$range = array( 1, null );
		} elseif ( $this->eat( '?' ) ) {
			$range = array( 0, 1 );
		} elseif ( $this->isQuantifier() ) {
			$this->eat( '{' );
			$minimum = $this->read( '0123456789' );
			$maximum = $this->eat( ',' ) ? $this->read( '0123456789' ) : $minimum;
			$this->eat( '}' );
			if ( '' !== $maximum && (float) $minimum > (float) $maximum ) {
				$this->fail( 'numbers out of order in {} quantifier' );
			}
			$range = array( (int) min( 65535, (float) $minimum ), '' === $maximum || (float) $maximum > 65535 ? null : (int) $maximum );
		} else {
			if ( $this->unicode && $this->peek( '{' ) ) {
				$this->fail( 'Incomplete quantifier' );
			}
			return '';
		}
		$lazy = $this->eat( '?' ) ? '?' : '';
		if ( $this->is_behind ) {
			$range[1] ??= max( $range[0], $this->limit );
		}
		return match ( $range ) {
			array( 0, null ) => '*',
			array( 1, null ) => '+',
			array( 0, 1 ) => '?',
			default => '{' . $range[0] . ',' . $range[1] . '}',
		} . $lazy;
	}

	/** Reads a group after its `(`. */
	private function group(): array {
		$start = '(';
		if ( $this->eat( '?' ) ) {
			if ( $this->eat( ':' ) ) {
				$start = '(?:';
			} elseif ( $this->eat( '=' ) || $this->eat( '!' ) ) {
				return $this->look( '(?' . chr( $this->chars[ $this->at - 1 ] ), false );
			} elseif ( $this->eat( '<=' ) || $this->eat( '<!' ) ) {
				return $this->look( '(?<' . chr( $this->chars[ $this->at - 1 ] ), true );
			} elseif ( $this->eat( '<' ) ) {
				$name                   = $this->name();
				$this->names[ $name ][] = ++$this->group;
				[ $code, $names ]       = $this->disjunction();
				$this->close();
				if ( isset( $names[ $name ] ) ) {
					$this->fail( 'Duplicate capture group name' );
				}
				return array( "($code)", $names + array( $name => true ), true );
			} else {
				return $this->modifiers();
			}
		} else {
			++$this->group;
		}
		[ $code, $names ] = $this->disjunction();
		$this->close();
		return array( "$start$code)", $names, true );
	}

	private function close(): void {
		if ( ! $this->eat( ')' ) ) {
			$this->fail( 'Unterminated group' );
		}
	}

	private function look( string $start, bool $is_behind ): array {
		$outer             = $this->is_behind;
		$this->is_behind   = $is_behind || $outer;
		[ $code, $names ]  = $this->disjunction();
		$this->is_behind   = $outer;
		$this->close();
		return array( "$start$code)", $names, ! $is_behind && ! $this->unicode );
	}

	/** Reads `(?i-m:…)` after the question mark. */
	private function modifiers(): array {
		$add    = $this->read( 'ims' );
		$remove = $this->eat( '-' ) ? $this->read( 'ims' ) : null;
		if ( ! $this->eat( ':' ) || preg_match( '/(.).*\1/', $add . $remove ) || '' === $add . $remove ) {
			$this->fail( 'Invalid group' );
		}
		$outer = array( $this->ignore_case, $this->multiline, $this->dot_all );
		foreach ( array(
			'i' => 'ignore_case',
			'm' => 'multiline',
			's' => 'dot_all',
		) as $flag => $property ) {
			$this->$property = str_contains( $add, $flag ) || ( $this->$property && ! str_contains( (string) $remove, $flag ) );
		}
		$case             = $this->ignore_case ? '(?i:' : '(?-i:';
		[ $code, $names ] = $this->disjunction();
		$this->close();
		[ $this->ignore_case, $this->multiline, $this->dot_all ] = $outer;
		return array( "$case$code)", $names, true );
	}

	/** Reads the name of a group, and the `>`. */
	private function name(): string {
		$name = '';
		while ( ! $this->eat( '>' ) ) {
			$char = $this->chars[ $this->at++ ] ?? $this->fail( 'Invalid capture group name' );
			if ( 0x5C === $char ) {
				$char = $this->eat( 'u' ) ? $this->unicodeEscape( true ) : null;
			}
			if ( null === $char || ( $char >= 0xD800 && $char <= 0xDFFF ) ) {
				$this->fail( 'Invalid capture group name' );
			}
			$name .= mb_chr( $char, 'UTF-8' );
		}
		if ( ! preg_match( '/^[$_\p{L}\p{Nl}][$_\x{200C}\x{200D}\p{L}\p{Nl}\p{Mn}\p{Mc}\p{Nd}\p{Pc}]*$/uD', $name ) ) {
			$this->fail( 'Invalid capture group name' );
		}
		return $name;
	}

	// Characters.

	private static function range( int $first, int $last ): array {
		return array( 'ranges' => array( array( $first, $last ) ) ) + self::EMPTY;
	}

	private static function ranges( array $ranges ): array {
		return array( 'ranges' => $ranges ) + self::EMPTY;
	}

	/** Returns every other character. */
	private static function complement( array $ranges ): array {
		$result = array();
		$next   = 0;
		sort( $ranges );
		foreach ( $ranges as [ $first, $last ] ) {
			if ( $first > $next ) {
				$result[] = array( $next, $first - 1 );
			}
			$next = max( $next, $last + 1 );
		}
		if ( $next <= 0x10FFFF ) {
			$result[] = array( $next, 0x10FFFF );
		}
		return self::ranges( $result );
	}

	private function word(): array {
		return self::ranges( $this->unicode && $this->ignore_case ? array( ...self::WORD, array( 0x17F, 0x17F ), array( 0x212A, 0x212A ) ) : self::WORD );
	}

	/** Returns the code that matches a set. */
	private function characters( array $set, bool $is_negated = false ): string {
		$matcher = $set['matcher'];
		if ( $set['strings'] ) {
			$strings = array_unique( $set['strings'] );
			usort( $strings, static fn ( string $a, string $b ): int => strlen( $b ) <=> strlen( $a ) );
			$parts = array_map( static fn ( string $text ): string => preg_quote( $text, '~' ), $strings );
			$rest  = $this->characters( array( 'strings' => array() ) + $set );
			if ( '(?!)' !== $rest ) {
				// The longest one wins.
				array_splice( $parts, count( array_filter( $strings, static fn ( string $text ): bool => mb_strlen( $text, 'UTF-8' ) > 1 ) ), 0, array( $rest ) );
			}
			return '(?:' . implode( '|', $parts ) . ')';
		}
		if ( null !== $matcher ) {
			$parts = array( $matcher );
			if ( $set['ranges'] || '' !== $set['classes'] ) {
				$parts[] = $this->characters( array( 'matcher' => null ) + $set );
			}
			$code = 1 === count( $parts ) ? $matcher : '(?:' . implode( '|', $parts ) . ')';
			return $is_negated ? "(?:(?!$code)(?s:.))" : $code;
		}
		$code = $set['classes'];
		foreach ( $set['ranges'] as [ $first, $last ] ) {
			if ( ! $this->unicode && $first <= 0xD800 && $last >= 0xDFFF && $last < 0x10000 ) {
				// Both halves are in it, so the whole character is too.
				$code .= '\x{10000}-\x{10FFFF}';
			}
			// Strings cannot have half of a character here, so it does not match.
			foreach ( $first <= 0xDFFF && $last >= 0xD800 ? array( array( $first, 0xD7FF ), array( 0xE000, $last ) ) : array( array( $first, $last ) ) as [ $from, $to ] ) {
				if ( $from <= $to ) {
					$code .= $from === $to ? sprintf( '\x{%X}', $from ) : sprintf( '\x{%X}-\x{%X}', $from, $to );
				}
			}
		}
		if ( '' === $code ) {
			return $is_negated ? '(?s:.)' : '(?!)';
		}
		if ( ! $is_negated && 1 === count( $set['ranges'] ) && $set['ranges'][0][0] === $set['ranges'][0][1] && '' === $set['classes'] ) {
			$char = $set['ranges'][0][0];
			return $char > 0x20 && $char < 0x7F ? preg_quote( chr( $char ), '~' ) : $code;
		}
		return ( $is_negated ? '[^' : '[' ) . $code . ']';
	}

	private static function isWithin( array $set, int $first, int $last ): bool {
		return $set['ranges'] && '' === $set['classes'] && null === $set['matcher'] && array_all( $set['ranges'], static fn ( array $range ): bool => $range[0] >= $first && $range[1] <= $last );
	}

	/** Joins first halves of surrogate pairs with the second halves after them. */
	private function pair( array $set ): array {
		if ( $this->unicode || ! self::isWithin( $set, 0xD800, 0xDBFF ) ) {
			return $set;
		}
		$start = $this->at;
		if ( $this->eat( '[' ) ) {
			$next = $this->characterClass();
		} elseif ( $this->peek( '\\u' ) ) {
			++$this->at;
			$next = $this->atomEscape();
		} elseif ( isset( $this->chars[ $this->at ] ) ) {
			$next = self::range( $this->chars[ $this->at ], $this->chars[ $this->at ] );
			++$this->at;
		}
		if ( ! is_array( $next ?? null ) || ! self::isWithin( $next, 0xDC00, 0xDFFF ) ) {
			$this->at = $start;
			return $set;
		}
		$ranges = array();
		$point  = static fn ( int $high, int $low ): int => 0x10000 + ( ( $high - 0xD800 ) << 10 ) + $low - 0xDC00;
		foreach ( $set['ranges'] as [ $first, $last ] ) {
			foreach ( $next['ranges'] as [ $from, $to ] ) {
				if ( 0xDC00 === $from && 0xDFFF === $to ) {
					$ranges[] = array( $point( $first, $from ), $point( $last, $to ) );
					continue;
				}
				for ( $high = $first; $high <= $last; $high++ ) {
					$ranges[] = array( $point( $high, $from ), $point( $high, $to ) );
				}
			}
		}
		return self::ranges( $ranges );
	}

	/** Reads an escape outside of a class, after the backslash. Returns code or a set. */
	private function atomEscape(): string|array {
		$start  = $this->at;
		$number = $this->peek( '0' ) ? '' : $this->read( '0123456789' );
		if ( '' !== $number ) {
			if ( (float) $number <= $this->groups ) {
				return $this->reference( array( (int) $number ) );
			}
			if ( $this->unicode ) {
				$this->fail( 'Invalid escape' );
			}
			$this->at = $start;
		}
		if ( $this->peek( 'k' ) && ( $this->unicode || $this->has_names ) ) {
			++$this->at;
			if ( ! $this->eat( '<' ) ) {
				$this->fail( 'Invalid named reference' );
			}
			// Groups with this name can still follow.
			return $this->reference( $this->numbers( $this->name() ) );
		}
		return $this->classEscape( false );
	}

	/** Matches what a group found. A group that did not match is like an empty string. */
	private function reference( array $numbers ): string {
		return '(?:' . implode( '', array_map( static fn ( int $number ): string => '(?(' . $number . ')\g{' . $number . '})', $numbers ) ) . ')';
	}

	/** @return list<int> */
	private function numbers( string $name ): array {
		$copy    = new self( $this->source, $this->flags );
		$numbers = array();
		$index   = 0;
		$count   = count( $copy->chars );
		for ( $in_class = false; $copy->at < $count; ) {
			if ( $copy->eat( '\\' ) ) {
				++$copy->at;
			} elseif ( $in_class ) {
				$in_class = ! $copy->eat( ']' );
				$copy->at += $in_class ? 1 : 0;
			} elseif ( $copy->eat( '[' ) ) {
				$in_class = true;
			} elseif ( $copy->peek( '(?<' ) && ! $copy->peek( '(?<=' ) && ! $copy->peek( '(?<!' ) ) {
				$copy->at += 3;
				++$index;
				if ( $copy->name() === $name ) {
					$numbers[] = $index;
				}
			} else {
				$index += $copy->peek( '(' ) && ! $copy->peek( '(?' ) ? 1 : 0;
				++$copy->at;
			}
		}
		return $numbers ? $numbers : $this->fail( 'Invalid named capture referenced' );
	}

	/** Reads an escape for one character or a set of them, after the backslash. */
	private function classEscape( bool $in_class ): array {
		$char = $this->chars[ $this->at++ ] ?? $this->fail( '\\ at end of pattern' );
		$name = $char < 128 ? chr( $char ) : '';
		switch ( $name ) {
			case 'd':
				return self::ranges( self::DIGIT );
			case 'D':
				return self::complement( self::DIGIT );
			case 'w':
				return $this->word();
			case 'W':
				return self::complement( $this->word()['ranges'] );
			case 's':
				return self::ranges( self::SPACE );
			case 'S':
				return self::complement( self::SPACE );
			case 'p':
			case 'P':
				if ( $this->unicode ) {
					return $this->property( 'P' === $name );
				}
				break;
			case 'f':
			case 'n':
			case 'r':
			case 't':
			case 'v':
				$code = array(
					'f' => 0xC,
					'n' => 0xA,
					'r' => 0xD,
					't' => 0x9,
					'v' => 0xB,
				)[ $name ];
				return self::range( $code, $code );
			case 'b':
				if ( $in_class ) {
					return self::range( 8, 8 );
				}
				break;
			case '-':
				if ( $in_class && $this->unicode ) {
					return self::range( $char, $char );
				}
				break;
			case 'c':
				$letter = $this->read( 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ' . ( $in_class && ! $this->unicode ? '0123456789_' : '' ), 1 );
				if ( '' !== $letter ) {
					return self::range( ord( $letter ) & 31, ord( $letter ) & 31 );
				}
				if ( ! $this->unicode ) {
					--$this->at;
					return self::range( 0x5C, 0x5C );
				}
				break;
			case 'x':
				$code = $this->hex( 2 );
				if ( null !== $code ) {
					return self::range( $code, $code );
				}
				break;
			case 'u':
				$code = $this->unicodeEscape( $this->unicode );
				if ( null !== $code ) {
					return self::range( $code, $code );
				}
				break;
		}
		if ( $char >= 0x30 && $char <= 0x39 ) {
			if ( $this->unicode ) {
				if ( 0x30 === $char && '' === $this->read( '0123456789', 1 ) ) {
					return self::range( 0, 0 );
				}
				$this->fail( 'Invalid decimal escape' );
			}
			if ( $char < 0x38 ) {
				$digits = $name . $this->read( '01234567', $char < 0x34 ? 2 : 1 );
				return self::range( octdec( $digits ), octdec( $digits ) );
			}
		}
		if ( $this->unicode && ( '' === $name || ! str_contains( '^$\\.*+?()[]{}|/', $name ) ) ) {
			$this->fail( 'Invalid escape' );
		}
		return self::range( $char, $char );
	}

	/** Reads `{…}` after `\p`. */
	private function property( bool $is_negated ): array {
		$text = '';
		if ( $this->eat( '{' ) ) {
			$text = $this->read( 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_=' );
			$text = $this->eat( '}' ) ? $text : '';
		}
		$parts = explode( '=', $text );
		$code  = 1 === count( $parts ) ? $this->lone( $text, $is_negated ) : ( 2 === count( $parts ) ? $this->value( ...$parts ) : null );
		if ( null === $code ) {
			$this->fail( 'Invalid property name' );
		}
		if ( is_array( $code ) ) {
			return $code;
		}
		$is_negated = $is_negated !== str_starts_with( $code, '^' );
		return array( 'classes' => ( $is_negated ? '\P{' : '\p{' ) . ltrim( $code, '^' ) . '}' ) + self::EMPTY;
	}

	private function lone( string $name, bool $is_negated ): string|array|null {
		if ( 'ASCII' === $name ) {
			return $is_negated ? self::range( 0x80, 0x10FFFF ) : self::range( 0, 0x7F );
		}
		if ( 'Any' === $name ) {
			return $is_negated ? self::EMPTY : self::range( 0, 0x10FFFF );
		}
		if ( 'Assigned' === $name ) {
			return '^Cn';
		}
		if ( $this->sets && ! $is_negated && in_array( $name, array( 'RGI_Emoji', 'Basic_Emoji', 'Emoji_Keycap_Sequence', 'RGI_Modifier_Sequence', 'RGI_Flag_Sequence', 'RGI_Emoji_Modifier_Sequence', 'RGI_Emoji_Flag_Sequence', 'RGI_Emoji_Tag_Sequence', 'RGI_Emoji_ZWJ_Sequence' ), true ) ) {
			return array( 'matcher' => self::EMOJI ) + self::EMPTY;
		}
		if ( ! class_exists( \IntlChar::class ) ) {
			return in_array( $name, self::PROPERTIES, true ) ? $name : self::known( self::CATEGORIES[ $name ] ?? $name );
		}
		$property = \IntlChar::getPropertyEnum( $name );
		if ( -1 !== $property ) {
			foreach ( array( \IntlChar::LONG_PROPERTY_NAME, \IntlChar::SHORT_PROPERTY_NAME ) as $type ) {
				if ( \IntlChar::getPropertyName( $property, $type ) === $name ) {
					$long = (string) \IntlChar::getPropertyName( $property );
					return in_array( $long, self::PROPERTIES, true ) ? $long : null;
				}
			}
		}
		return $this->value( 'gc', $name );
	}

	/** Returns a name that PCRE knows, for servers without the intl extension, which knows all of them. */
	private static function known( string $name ): ?string {
		return false === @preg_match( '/\p{' . $name . '}/u', '' ) ? null : $name;
	}

	private function value( string $property, string $name ): ?string {
		if ( ! class_exists( \IntlChar::class ) ) {
			return match ( $property ) {
				'General_Category', 'gc' => self::known( self::CATEGORIES[ $name ] ?? $name ),
				'Script', 'sc' => self::known( 'sc:' . str_replace( '_', '', $name ) ),
				'Script_Extensions', 'scx' => self::known( 'scx:' . str_replace( '_', '', $name ) ),
				default => null,
			};
		}
		$types = array(
			'General_Category'  => \IntlChar::PROPERTY_GENERAL_CATEGORY_MASK,
			'gc'                => \IntlChar::PROPERTY_GENERAL_CATEGORY_MASK,
			'Script'            => \IntlChar::PROPERTY_SCRIPT,
			'sc'                => \IntlChar::PROPERTY_SCRIPT,
			'Script_Extensions' => \IntlChar::PROPERTY_SCRIPT,
			'scx'               => \IntlChar::PROPERTY_SCRIPT,
		);
		$type  = $types[ $property ] ?? null;
		if ( null === $type || '' === $name ) {
			return null;
		}
		$value = \IntlChar::getPropertyValueEnum( $type, $name );
		if ( -1 === $value ) {
			return null;
		}
		$short = null;
		$valid = false;
		for ( $index = \IntlChar::SHORT_PROPERTY_NAME; $index < 4; $index++ ) {
			$alias = \IntlChar::getPropertyValueName( $type, $value, $index );
			$short = 0 === $index ? $alias : $short;
			$valid = $valid || $alias === $name;
		}
		if ( ! $valid ) {
			return null;
		}
		if ( \IntlChar::PROPERTY_SCRIPT === $type ) {
			return ( str_starts_with( $property, 'S' ) && 'Script' !== $property || 'scx' === $property ? 'scx:' : 'sc:' ) . str_replace( '_', '', (string) \IntlChar::getPropertyValueName( $type, $value, \IntlChar::LONG_PROPERTY_NAME ) );
		}
		return 'LC' === $short ? 'L&' : ( $short ? $short : $name );
	}

	/** Reads a class after its `[`. */
	private function characterClass(): array {
		$is_negated = $this->eat( '^' );
		$set        = $this->sets ? $this->setExpression() : $this->union();
		if ( ! $is_negated ) {
			return $set;
		}
		if ( $set['strings'] || self::EMOJI === $set['matcher'] ) {
			$this->fail( 'Negated character class may contain strings' );
		}
		return array( 'matcher' => $this->characters( $set, true ) ) + self::EMPTY;
	}

	private static function merge( array $a, array $b ): array {
		return array(
			'ranges'  => array( ...$a['ranges'], ...$b['ranges'] ),
			'classes' => $a['classes'] . $b['classes'],
			'matcher' => null !== $a['matcher'] && null !== $b['matcher'] ? "(?:{$a['matcher']}|{$b['matcher']})" : $a['matcher'] ?? $b['matcher'],
			'strings' => array( ...$a['strings'], ...$b['strings'] ),
		);
	}

	/** Returns the character of a set that has only one. */
	private static function single( array $set ): ?int {
		return 1 === count( $set['ranges'] ) && $set['ranges'][0][0] === $set['ranges'][0][1] && '' === $set['classes'] && null === $set['matcher'] && ! $set['strings'] ? $set['ranges'][0][0] : null;
	}

	private function classAtom(): array {
		if ( $this->eat( '\\' ) ) {
			return $this->classEscape( true );
		}
		$char = $this->chars[ $this->at++ ] ?? $this->fail( 'Unterminated character class' );
		return self::range( $char, $char );
	}

	private function union(): array {
		$result = self::EMPTY;
		while ( ! $this->eat( ']' ) ) {
			$first = $this->classAtom();
			if ( ! $this->peek( '-' ) || $this->peek( '-]' ) ) {
				$result = self::merge( $result, $first );
				continue;
			}
			++$this->at;
			$last            = $this->classAtom();
			[ $from, $to ]   = array( self::single( $first ), self::single( $last ) );
			if ( null === $from || null === $to ) {
				if ( $this->unicode ) {
					$this->fail( 'Invalid character class' );
				}
				$result = self::merge( self::merge( self::merge( $result, $first ), self::range( 0x2D, 0x2D ) ), $last );
				continue;
			}
			if ( $from > $to ) {
				$this->fail( 'Range out of order in character class' );
			}
			$result = self::merge( $result, self::range( $from, $to ) );
		}
		return $result;
	}

	// The flag `v`, with classes in classes.

	private function setExpression(): array {
		if ( $this->eat( ']' ) ) {
			return self::EMPTY;
		}
		$result   = $this->setOperand();
		$operator = $this->peek( '&&' ) ? '&&' : ( $this->peek( '--' ) ? '--' : '' );
		if ( '' === $operator ) {
			$result = $this->setRange( $result );
			while ( ! $this->eat( ']' ) ) {
				if ( $this->peek( '&&' ) || $this->peek( '--' ) ) {
					$this->fail( 'Invalid set operation in character class' );
				}
				$result = self::merge( $result, $this->setRange( $this->setOperand() ) );
			}
			return $result;
		}
		while ( ! $this->eat( ']' ) ) {
			if ( ! $this->eat( $operator ) || $this->peek( '&' ) ) {
				$this->fail( 'Invalid set operation in character class' );
			}
			$operand = $this->setOperand();
			$texts   = array_diff( $operand['strings'], array_filter( $operand['strings'], static fn ( string $text ): bool => 1 === mb_strlen( $text, 'UTF-8' ) ) );
			$other   = $this->characters( array( 'strings' => array() ) + $operand );
			$current = $this->characters( array( 'strings' => array() ) + $result );
			$result  = array(
				'matcher' => '&&' === $operator ? "(?:(?=$other)$current)" : "(?:(?!$other)$current)",
				'strings' => array_values( '&&' === $operator ? array_intersect( $result['strings'], $texts ) : array_diff( $result['strings'], $texts ) ),
			) + self::EMPTY;
		}
		return $result;
	}

	private function setRange( array $first ): array {
		if ( ! $this->peek( '-' ) || $this->peek( '--' ) ) {
			return $first;
		}
		++$this->at;
		$from = self::single( $first );
		$to   = self::single( $this->setOperand() );
		if ( null === $from || null === $to || $from > $to ) {
			$this->fail( 'Invalid character class' );
		}
		return self::range( $from, $to );
	}

	private function setOperand(): array {
		if ( $this->eat( '[' ) ) {
			return $this->characterClass();
		}
		if ( $this->eat( '\\q{' ) ) {
			$result = self::EMPTY;
			do {
				$text = '';
				while ( ! $this->peek( '|' ) && ! $this->peek( '}' ) ) {
					$char  = self::single( $this->setCharacter() ) ?? $this->fail( 'Invalid escape' );
					$text .= mb_chr( $char, 'UTF-8' );
				}
				$result = 1 === mb_strlen( $text, 'UTF-8' ) ? self::merge( $result, self::range( mb_ord( $text, 'UTF-8' ), mb_ord( $text, 'UTF-8' ) ) ) : array( 'strings' => array( ...$result['strings'], $text ) ) + $result;
			} while ( $this->eat( '|' ) );
			$this->eat( '}' );
			return $result;
		}
		return $this->setCharacter();
	}

	private function setCharacter(): array {
		if ( $this->eat( '\\' ) ) {
			$punctuation = $this->read( '&-!#%,:;<=>@`~', 1 );
			return '' !== $punctuation ? self::range( ord( $punctuation ), ord( $punctuation ) ) : $this->classEscape( true );
		}
		$char = $this->chars[ $this->at ] ?? $this->fail( 'Unterminated character class' );
		if ( $char < 128 && ( str_contains( '()[]{}/-|', chr( $char ) ) || ( str_contains( '&!#$%*+,.:;<=>?@^`~', chr( $char ) ) && ( $this->chars[ $this->at + 1 ] ?? 0 ) === $char ) ) ) {
			$this->fail( 'Invalid character in character class' );
		}
		++$this->at;
		return self::range( $char, $char );
	}
}
