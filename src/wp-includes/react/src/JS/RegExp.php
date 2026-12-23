<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** A regular expression, translated to PCRE. */
final class RegExp extends Obj {
	/** @var array<string, string> */
	private static array $translated = array();

	public readonly bool $global;
	public readonly bool $sticky;
	private readonly string $pattern;

	public function __construct( public readonly string $source, public readonly string $flags = '', ?Obj $proto = null ) {
		parent::__construct( array( 'lastIndex' => 0 ), $proto ?? Realm::$regexp ??= Realm::regexp() );
		$this->attributes['lastIndex'] = self::NOT_ENUMERABLE;
		if ( preg_match( '/[^dgimsuvy]|(.).*\1/', $flags ) ) {
			Rt::fail( 'SyntaxError', "Invalid flags supplied to RegExp constructor '$flags'" );
		}
		$this->global  = str_contains( $flags, 'g' );
		$this->sticky  = str_contains( $flags, 'y' );
		$this->pattern = self::$translated[ $flags . '/' . $source ] ??= self::translate( $source, $flags );
	}

	public function className(): string {
		return 'RegExp';
	}

	private static function translate( string $source, string $flags ): string {
		$dot_all   = str_contains( $flags, 's' );
		$multiline = str_contains( $flags, 'm' );
		$unicode   = str_contains( $flags, 'u' ) || str_contains( $flags, 'v' );
		$space     = '\x{9}-\x{D}\x{20}\x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}';
		$result    = '';
		$length    = strlen( $source );
		$in_class  = false;

		// Pairs of surrogates are one character here.
		$source = preg_replace( '/\[\\\\ud800-\\\\udbff\]\[\\\\udc00-\\\\udfff\]/i', '[\u{10000}-\u{10FFFF}]', $source, -1, $replaced );
		$source = preg_replace_callback(
			'/\\\\u(d[89ab][\da-f]{2})\\\\u(d[c-f][\da-f]{2})/i',
			static fn ( array $pair ): string => sprintf( '\u{%X}', 0x10000 + ( ( hexdec( $pair[1] ) - 0xD800 ) << 10 ) + hexdec( $pair[2] ) - 0xDC00 ),
			$source
		);
		$length = strlen( $source );

		for ( $index = 0; $index < $length; $index++ ) {
			$char = $source[ $index ];
			if ( '\\' === $char ) {
				$next = $source[ ++$index ] ?? '\\';
				if ( 'u' === $next && preg_match( '/\G(?:\{([\da-f]+)\}|([\da-f]{4}))/i', $source, $match, 0, $index + 1 ) ) {
					$code    = hexdec( '' !== $match[1] ? $match[1] : $match[2] );
					$index  += strlen( $match[0] );
					$result .= $code >= 0xD800 && $code <= 0xDFFF
						// Strings here cannot have half of a pair, so it never matches.
						? ( $in_class ? ( $code < 0xDC00 ? '\x{D7FF}' : '\x{E000}' ) : '(?!)' )
						: sprintf( '\x{%X}', $code );
				} elseif ( 'x' === $next && preg_match( '/\G[\da-f]{2}/i', $source, $match, 0, $index + 1 ) ) {
					$index  += 2;
					$result .= '\x' . $match[0];
				} elseif ( 'c' === $next && isset( $source[ $index + 1 ] ) && ctype_alpha( $source[ $index + 1 ] ) ) {
					$result .= sprintf( '\x{%X}', ord( $source[ ++$index ] ) & 31 );
				} elseif ( 's' === $next ) {
					$result .= $in_class ? $space : "[$space]";
				} elseif ( 'S' === $next ) {
					$result .= $in_class ? '\S' : "[^$space]";
				} elseif ( '0' === $next ) {
					$result .= '\x{0}';
				} elseif ( 'v' === $next ) {
					$result .= '\x{B}';
				} elseif ( 'b' === $next && $in_class ) {
					$result .= '\x{8}';
				} elseif ( ( 'p' === $next || 'P' === $next ) && $unicode && preg_match( '/\G\{(?:(?:Script|sc|scx|Script_Extensions|General_Category|gc)=)?(\w+)\}/', $source, $match, 0, $index + 1 ) ) {
					$index += strlen( $match[0] );
					$class  = array(
						'Letter'                => 'L',
						'Alphabetic'            => 'L',
						'Uppercase_Letter'      => 'Lu',
						'Uppercase'             => 'Lu',
						'Lowercase_Letter'      => 'Ll',
						'Lowercase'             => 'Ll',
						'Mark'                  => 'M',
						'Number'                => 'N',
						'Decimal_Number'        => 'Nd',
						'Punctuation'           => 'P',
						'Symbol'                => 'S',
						'Separator'             => 'Z',
						'Emoji_Presentation'    => 'So',
						'Extended_Pictographic' => 'So',
						'Emoji'                 => 'So',
					)[ $match[1] ] ?? $match[1];

					$result .= "\\$next\{$class}";
				} elseif ( 'k' === $next && '<' === ( $source[ $index + 1 ] ?? '' ) ) {
					$result .= '\k';
				} elseif ( ctype_alnum( $next ) && ! str_contains( 'dDwWbBtnrf123456789', $next ) ) {
					$result .= $next;
				} else {
					$result .= '\\' . $next;
				}
			} elseif ( $in_class ) {
				if ( ']' === $char ) {
					$in_class = false;
				}
				$result .= '[' === $char || '~' === $char ? '\\' . $char : $char;
			} elseif ( '[' === $char ) {
				if ( str_starts_with( substr( $source, $index, 3 ), '[^]' ) ) {
					$result .= '[\s\S]';
					$index  += 2;
				} elseif ( ']' === ( $source[ $index + 1 ] ?? '' ) ) {
					$result .= '(?!)';
					++$index;
				} else {
					$in_class = true;
					$result  .= '[';
				}
			} elseif ( '.' === $char && ! $dot_all ) {
				$result .= '[^\n\r\x{2028}\x{2029}]';
			} elseif ( '{' === $char && ! preg_match( '/\G\{\d+(?:,\d*)?\}/', $source, $match, 0, $index ) ) {
				$result .= '\{';
			} elseif ( '~' === $char ) {
				$result .= '\~';
			} else {
				$result .= $char;
			}
		}

		$pattern = "~$result~u" . ( str_contains( $flags, 'i' ) ? 'i' : '' ) . ( $dot_all ? 's' : '' ) . ( $multiline ? 'm' : 'D' ) . ( str_contains( $flags, 'y' ) ? 'A' : '' );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- This is how to check a pattern.
		if ( false === @preg_match( $pattern, '' ) ) {
			Rt::fail( 'SyntaxError', "Invalid regular expression: /$source/$flags: " . preg_last_error_msg() );
		}
		return $pattern;
	}

	/**
	 * Finds the next match.
	 *
	 * @return array<int|string, array{0: ?string, 1: int}>|null The groups, with their positions in bytes.
	 */
	public function find( string $subject, int $offset = 0 ): ?array {
		if ( ! mb_check_encoding( $subject, 'UTF-8' ) ) {
			// PCRE needs valid characters. The replacement has the same length.
			$subject = preg_replace( '/\xED[\xA0-\xBF][\x80-\xBF]/', "\u{FFFD}", $subject );
		}
		return preg_match( $this->pattern, $subject, $found, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL, $offset ) ? $found : null;
	}

	/** @return list<array<int|string, array{0: ?string, 1: int}>> */
	public function all( string $subject ): array {
		$this->props['lastIndex'] = 0;
		return preg_match_all( $this->pattern, $subject, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL ) ? $found : array();
	}

	public function result( array $found, string $subject ): Arr {
		$groups = array();
		$named  = array();
		foreach ( $found as $key => $group ) {
			if ( is_int( $key ) ) {
				$groups[] = $group[0];
			} else {
				$named[ $key ] = $group[0];
			}
		}
		$result                  = new Arr( $groups );
		$result->props['index']  = Str::toIndex( $subject, $found[0][1] );
		$result->props['input']  = $subject;
		$result->props['groups'] = $named ? Obj::bare( $named ) : null;
		return $result;
	}

	public function exec( string $subject ): Arr|Nil {
		$stateful = $this->global || $this->sticky;
		$start    = $stateful ? Rt::int( $this->props['lastIndex'] ) : 0;
		$found    = $start > Str::length( $subject ) ? null : $this->find( $subject, Str::toOffset( $subject, $start ) );
		if ( $stateful ) {
			$this->props['lastIndex'] = $found ? Str::toIndex( $subject, $found[0][1] + strlen( $found[0][0] ) ) : 0;
		}
		return $found ? $this->result( $found, $subject ) : Nil::Null;
	}

	/** @return list<?string> */
	public function split( string $subject ): array {
		if ( '' === $subject ) {
			return $this->find( '' ) ? array() : array( '' );
		}
		$parts = array();
		$last  = 0;
		foreach ( $this->all( $subject ) as $found ) {
			[ $match, $offset ] = $found[0];
			if ( '' === $match && ( $offset === $last || $offset >= strlen( $subject ) ) ) {
				continue;
			}
			$parts[] = substr( $subject, $last, $offset - $last );
			foreach ( $found as $key => $group ) {
				if ( is_int( $key ) && $key > 0 ) {
					$parts[] = $group[0];
				}
			}
			$last = $offset + strlen( $match );
		}
		$parts[] = substr( $subject, $last );
		return $parts;
	}
}
