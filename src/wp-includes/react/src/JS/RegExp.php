<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function count, preg_match, preg_replace, str_contains, str_ends_with, str_replace, strcspn, strlen, substr;

/** A regular expression. PCRE runs it, with the code from `Pattern`. */
final class RegExp extends Obj {
	/** @var array<string, array{0: string, 1: array<string, list<int>>, 2: int}> */
	private static array $translated = array();

	public readonly bool $global;
	public readonly bool $sticky;
	public readonly bool $unicode;

	/** @var array{0: string, 1: array<string, list<int>>, 2: int} The code for PCRE, the numbers of the groups with a name, and how many groups there are. */
	private array $code {
		// Libraries have hundreds of regular expressions, and a page only needs a few.
		get => $this->code ??= self::$translated[ $this->flags . '/' . $this->source ] ??= self::translate( $this->source, $this->flags );
	}

	public function __construct( public readonly string $source, public readonly string $flags = '', ?Obj $proto = null ) {
		$this->props      = array( 'lastIndex' => 0 );
		$this->attributes = array( 'lastIndex' => self::NOT_ENUMERABLE | self::NOT_CONFIGURABLE );
		$this->proto      = $proto ?? Realm::$regexp ??= Realm::prototype( 'RegExp' );
		$this->global     = str_contains( $flags, 'g' );
		$this->sticky     = str_contains( $flags, 'y' );
		$this->unicode    = str_contains( $flags, 'u' ) || str_contains( $flags, 'v' );
	}

	/** Creates one from text that could have mistakes. Compiled code only has those that are correct. */
	public static function parse( string $source, string $flags = '', ?Obj $proto = null ): self {
		if ( preg_match( '/[^dgimsuvy]|(.).*\1|u.*v|v.*u/s', $flags ) ) {
			Rt::fail( 'SyntaxError', "Invalid flags supplied to RegExp constructor '$flags'" );
		}
		$regexp = new self( $source, $flags, $proto );
		// Without these characters it is always correct. Packages create long lists of letters that no page uses.
		if ( strcspn( $source, '\\^$.*+?()[]{}' ) < strlen( $source ) ) {
			$regexp->code;
		}
		return $regexp;
	}

	public function className(): string {
		return 'RegExp';
	}

	/** Whether its methods do what they do for every regular expression, so that there is a faster way. */
	public function isPlain(): bool {
		return 1 === count( $this->props ) && Realm::$regexp === $this->proto && RegExpProto::isUnchanged();
	}

	private static function translate( string $source, string $flags ): array {
		// Without `u`, a few letters outside of ASCII are not the same as those that they look like.
		$case = str_contains( $flags, 'i' ) ? ( str_contains( $flags, 'u' ) || str_contains( $flags, 'v' ) || PHP_VERSION_ID < 80400 ? 'i' : 'ir' ) : '';
		// PCRE limits the length of a lookbehind.
		foreach ( array( 100, 30, 8 ) as $limit ) {
			$pattern = new Pattern( $source, $flags, $limit );
			$code    = '~' . $pattern->translate() . '~u' . $case;
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- This is how to check a pattern.
			if ( false !== @preg_match( $code, '' ) || false !== @preg_match( $code = substr( $code, 0, -1 ), '' ) && str_ends_with( $case, 'r' ) ) {
				return array( $code . ( str_contains( $flags, 'y' ) ? 'A' : '' ), $pattern->names, $pattern->groups );
			}
		}
		Rt::fail( 'SyntaxError', "Invalid regular expression: /$source/$flags: PHP does not support it" );
	}

	/**
	 * Finds the next match.
	 *
	 * @return list<array{0: ?string, 1: int}>|null The groups, with their positions in bytes.
	 */
	public function find( string $subject, int $offset = 0 ): ?array {
		return $this->match( self::valid( $subject ), $offset );
	}

	/** PCRE needs valid characters. The replacement for half of a pair has the same length. */
	private static function valid( string $subject ): string {
		return mb_check_encoding( $subject, 'UTF-8' ) ? $subject : preg_replace( '/\xED[\xA0-\xBF][\x80-\xBF]/', "\u{FFFD}", $subject );
	}

	private function match( string $subject, int $offset ): ?array {
		$result = preg_match( $this->code[0], $subject, $found, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL, $offset );
		if ( false === $result ) {
			Rt::fail( 'RangeError', "The regular expression /$this->source/$this->flags is too complex: " . preg_last_error_msg() );
		}
		return $result ? $found : null;
	}

	/**
	 * Finds all matches.
	 *
	 * @return list<list<array{0: ?string, 1: int}>>
	 */
	public function all( string $subject ): array {
		$valid = self::valid( $subject );
		$count = preg_match_all( $this->code[0], $valid, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL );
		foreach ( $all as $found ) {
			if ( '' === $found[0][0] ) {
				$count = null;
				break;
			}
		}
		if ( $count ) {
			return $all;
		}
		// PHP looks for a longer match after an empty one, and JavaScript continues with the next character.
		$all    = array();
		$offset = 0;
		$length = strlen( $valid );
		while ( ( 0 !== $count ) && $offset <= $length ) {
			$found = $this->match( $valid, $offset );
			if ( ! $found ) {
				break;
			}
			$all[]  = $found;
			$offset = $found[0][1] + strlen( $found[0][0] );
			if ( '' === $found[0][0] ) {
				$offset += $offset < $length ? strlen( mb_substr( substr( $valid, $offset, 4 ), 0, 1, 'UTF-8' ) ) : 1;
			}
		}
		return $all;
	}

	/** Returns the values of the groups with names, or `undefined` if there are none. */
	public function named( array $values ): ?Obj {
		if ( ! $this->code[1] ) {
			return null;
		}
		return Obj::bare( array_map( static fn ( array $numbers ): mixed => array_find( array_map( static fn ( int $number ): mixed => $values[ $number ] ?? null, $numbers ), static fn ( mixed $value ): bool => null !== $value ), $this->code[1] ) );
	}

	/**
	 * Returns the text of a match and its groups. The text that PCRE got can be different.
	 *
	 * @return list<?string>
	 */
	public function texts( array $found, string $subject ): array {
		$texts = array();
		foreach ( $found as [ $text, $offset ] ) {
			$texts[] = null === $text ? null : substr( $subject, $offset, strlen( $text ) );
		}
		return array_pad( $texts, $this->code[2] + 1, null );
	}

	public function result( array $found, string $subject ): Arr {
		$texts  = $this->texts( $found, $subject );
		$result = new Arr( $texts );

		$result->props['index']  = Str::toIndex( $subject, $found[0][1] );
		$result->props['input']  = $subject;
		$result->props['groups'] = $this->named( $texts );
		if ( str_contains( $this->flags, 'd' ) ) {
			$positions = array_pad( array_map( static fn ( array $group ): ?Arr => null === $group[0] ? null : new Arr( array( Str::toIndex( $subject, $group[1] ), Str::toIndex( $subject, $group[1] + strlen( $group[0] ) ) ) ), $found ), $this->code[2] + 1, null );
			$indices   = new Arr( $positions );

			$indices->props['groups'] = $this->named( $positions );
			$result->props['indices'] = $indices;
		}
		return $result;
	}

	public function exec( string $subject ): Arr|Nil {
		$stateful = $this->global || $this->sticky;
		$last     = Rt::length( $this->props['lastIndex'] );
		$start    = $stateful ? $last : 0;
		$found    = $start > Str::length( $subject ) ? null : $this->find( $subject, $start ? $this->offset( $subject, $start ) : 0 );
		if ( $found && $stateful ) {
			$this->set( 'lastIndex', Str::toIndex( $subject, $found[0][1] + strlen( $found[0][0] ) ) );
		} elseif ( ! $found && $stateful ) {
			$this->set( 'lastIndex', 0 );
		}
		return $found ? $this->result( $found, $subject ) : Nil::Null;
	}

	/** Returns a position in bytes. In the middle of a pair, it moves to an end of the character. */
	private function offset( string $subject, int $index ): int {
		if ( ! Str::isAscii( $subject ) ) {
			$unit = Str::unitAt( $subject, $index );
			$last = Str::unitAt( $subject, $index - 1 );
			if ( $unit >= 0xDC00 && $unit <= 0xDFFF && $last >= 0xD800 && $last <= 0xDBFF ) {
				$index += $this->unicode ? -1 : 1;
			}
		}
		return Str::toOffset( $subject, $index );
	}

	/** @return list<?string> */
	public function split( string $subject ): array {
		if ( '' === $subject ) {
			return $this->find( '' ) ? array() : array( '' );
		}
		$parts = array();
		$last  = 0;
		foreach ( ( $this->sticky ? new self( $this->source, str_replace( 'y', '', $this->flags ) ) : $this )->all( $subject ) as $found ) {
			[ $match, $offset ] = $found[0];
			if ( '' === $match && ( $offset === $last || $offset >= strlen( $subject ) ) ) {
				continue;
			}
			$parts[] = substr( $subject, $last, $offset - $last );
			for ( $index = 1; $index <= $this->code[2]; $index++ ) {
				$parts[] = $found[ $index ][0] ?? null;
			}
			$last = $offset + strlen( $match );
		}
		$parts[] = substr( $subject, $last );
		return $parts;
	}
}
