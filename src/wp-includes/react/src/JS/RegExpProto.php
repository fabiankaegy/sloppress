<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function array_slice, count, is_string, max, min, ord, sprintf, str_contains, strlen, substr;

/** `RegExp.prototype`. Objects and classes can replace every step of these methods, but almost none does. */
final class RegExpProto extends Builtin {
	public const LENGTH = 2;
	public const METHODS = array(
		'compile'  => 2,
		'exec'     => 1,
		'test'     => 1,
		'toString' => 0,
	);

	public const STATIC_METHODS = array( 'escape' => 1 );
	public const SPECIES        = true;

	/** The methods whose names are symbols. */
	private const SYMBOL_METHODS = array(
		'match'    => 1,
		'matchAll' => 1,
		'replace'  => 2,
		'search'   => 1,
		'split'    => 2,
	);

	public const FLAGS = array(
		'hasIndices'  => 'd',
		'global'      => 'g',
		'ignoreCase'  => 'i',
		'multiline'   => 'm',
		'dotAll'      => 's',
		'unicode'     => 'u',
		'unicodeSets' => 'v',
		'sticky'      => 'y',
	);

	private static ?Func $exec = null;

	public static function setUp( Obj $proto ): void {
		foreach ( self::SYMBOL_METHODS as $name => $length ) {
			$proto->define( Sym::wellKnown( $name )->key, new Func( self::{$name}( ... ), "[Symbol.$name]", $length, is_arrow: true ), Obj::NOT_ENUMERABLE );
		}
		$source = static fn ( mixed $self = null ): string => $self instanceof RegExp
			? self::escapeSource( $self->source )
			: ( Realm::$regexp === $self ? '(?:)' : Rt::fail( 'TypeError', 'RegExp.prototype.source getter called on non-RegExp object' ) );
		$proto->define( 'source', new Accessor( new Func( $source, 'get source', is_arrow: true ) ), Obj::NOT_ENUMERABLE );
		$proto->define( 'flags', new Accessor( new Func( self::flags( ... ), 'get flags', is_arrow: true ) ), Obj::NOT_ENUMERABLE );
		foreach ( self::FLAGS as $name => $flag ) {
			$getter = static fn ( mixed $self = null ): ?bool => $self instanceof RegExp
				? str_contains( $self->flags, $flag )
				: ( Realm::$regexp === $self ? null : Rt::fail( 'TypeError', "RegExp.prototype.$name getter called on non-RegExp object" ) );
			$proto->define( $name, new Accessor( new Func( $getter, "get $name", is_arrow: true ) ), Obj::NOT_ENUMERABLE );
		}
		self::$exec = $proto->get( 'exec' );
	}

	public static function isUnchanged(): bool {
		return Realm::$regexp->props['exec'] === self::$exec;
	}

	private static function escapeSource( string $source ): string {
		if ( '' === $source ) {
			return '(?:)';
		}
		$escaped = preg_replace_callback(
			'~\\\\.|\[(?:\\\\.|[^\]\\\\])*\]|/|\n|\r|\xE2\x80[\xA8\xA9]~s',
			static fn ( array $match ): string => array(
				'/'            => '\/',
				"\n"           => '\n',
				"\r"           => '\r',
				"\u{2028}"     => '\u2028',
				"\u{2029}"     => '\u2029',
				"\\\n"         => '\n',
				"\\\r"         => '\r',
			)[ $match[0] ] ?? $match[0],
			$source
		);
		return $escaped ?? $source;
	}

	private static function object( mixed $self ): Obj {
		return $self instanceof Obj ? $self : Rt::fail( 'TypeError', 'The method was called on a value that is not an object' );
	}

	public static function flags( mixed $self = null ): string {
		$self  = self::object( $self );
		$flags = '';
		foreach ( self::FLAGS as $name => $flag ) {
			$flags .= Rt::truthy( $self->get( $name ) ) ? $flag : '';
		}
		return $flags;
	}

	/** Makes a new object, of the class that `Symbol.species` names. */
	private static function species( Obj $self, string $flags ): Obj {
		$constructor = Rt::species( $self, 'RegExp' );
		return Rt::construct( $constructor, array( $self, $flags ) );
	}

	/** Runs the `exec()` of the object, or the one that all regular expressions have. */
	private static function run( Obj $self, string $subject ): Obj|Nil {
		$exec = $self->get( 'exec' );
		if ( Rt::callable( $exec ) && ( $exec !== self::$exec || ! $self instanceof RegExp ) ) {
			$result = Rt::call( $exec, $self, $subject );
			return $result instanceof Obj || Nil::Null === $result ? $result : Rt::fail( 'TypeError', 'The result of exec() is not an object or null' );
		}
		return $self instanceof RegExp ? $self->exec( $subject ) : Rt::fail( 'TypeError', 'The method was called on an object that is not a RegExp' );
	}

	private static function next( string $subject, int $index, bool $unicode ): int {
		$unit = $unicode ? Str::unitAt( $subject, $index ) : null;
		$next = $unit >= 0xD800 && $unit <= 0xDBFF ? Str::unitAt( $subject, $index + 1 ) : null;
		return $index + ( $next >= 0xDC00 && $next <= 0xDFFF ? 2 : 1 );
	}

	public static function compile( mixed $self, mixed $pattern = null, mixed $flags = null ): never {
		Rt::fail( 'TypeError', 'RegExp.prototype.compile() is not supported' );
	}

	public static function exec( mixed $self, mixed $subject = null ): Arr|Nil {
		return $self instanceof RegExp ? $self->exec( Rt::str( $subject ) ) : Rt::fail( 'TypeError', 'RegExp.prototype.exec was called on an object that is not a RegExp' );
	}

	public static function test( mixed $self, mixed $subject = null ): bool {
		$subject = Rt::str( $subject );
		if ( $self instanceof RegExp && ! $self->global && ! $self->sticky && $self->isPlain() ) {
			return null !== $self->find( $subject );
		}
		return Nil::Null !== self::run( self::object( $self ), $subject );
	}

	public static function toString( mixed $self ): string {
		$self = self::object( $self );
		return '/' . Rt::str( $self->get( 'source' ) ) . '/' . Rt::str( $self->get( 'flags' ) );
	}

	public static function match( mixed $self = null, mixed $subject = null ): Obj|Nil {
		$self    = self::object( $self );
		$subject = Rt::str( $subject );
		if ( $self instanceof RegExp && $self->isPlain() ) {
			if ( ! $self->global ) {
				return $self->exec( $subject );
			}
			$self->set( 'lastIndex', 0 );
			$matches = array_map( static fn ( array $found ): string => substr( $subject, $found[0][1], strlen( $found[0][0] ) ), $self->all( $subject ) );
			return $matches ? new Arr( $matches ) : Nil::Null;
		}
		$flags = Rt::str( $self->get( 'flags' ) );
		if ( ! str_contains( $flags, 'g' ) ) {
			return self::run( $self, $subject );
		}
		$matches = array_map( static fn ( Obj $result ): string => Rt::str( $result->get( 0 ) ), self::each( $self, $subject, $flags ) );
		return $matches ? new Arr( $matches ) : Nil::Null;
	}

	/** @return list<Obj> All matches of an object that replaces a step. */
	private static function each( Obj $self, string $subject, string $flags ): array {
		$unicode = str_contains( $flags, 'u' ) || str_contains( $flags, 'v' );
		$results = array();
		$self->set( 'lastIndex', 0 );
		while ( true ) {
			$result = self::run( $self, $subject );
			if ( Nil::Null === $result ) {
				return $results;
			}
			$results[] = $result;
			if ( '' === Rt::str( $result->get( 0 ) ) ) {
				$self->set( 'lastIndex', self::next( $subject, Rt::length( $self->get( 'lastIndex' ) ), $unicode ) );
			}
		}
	}

	public static function matchAll( mixed $self = null, mixed $subject = null ): Gen {
		$self    = self::object( $self );
		$subject = Rt::str( $subject );
		$flags   = Rt::str( $self->get( 'flags' ) );
		$matcher = self::species( $self, $flags );
		$matcher->set( 'lastIndex', Rt::length( $self->get( 'lastIndex' ) ) );
		$unicode = str_contains( $flags, 'u' ) || str_contains( $flags, 'v' );
		$global  = str_contains( $flags, 'g' );
		return Gen::native(
			'RegExp String Iterator',
			static function () use ( $matcher, $subject, $unicode, $global ): \Generator {
				do {
					$result = self::run( $matcher, $subject );
					if ( Nil::Null === $result ) {
						return;
					}
					if ( $global && '' === Rt::str( $result->get( 0 ) ) ) {
						$matcher->set( 'lastIndex', self::next( $subject, Rt::length( $matcher->get( 'lastIndex' ) ), $unicode ) );
					}
					yield $result;
				} while ( $global );
			}
		);
	}

	public static function search( mixed $self = null, mixed $subject = null ): mixed {
		$self    = self::object( $self );
		$subject = Rt::str( $subject );
		$last    = $self->get( 'lastIndex' );
		if ( ! Rt::is( $last, 0 ) ) {
			$self->set( 'lastIndex', 0 );
		}
		$result = self::run( $self, $subject );
		if ( ! Rt::is( $self->get( 'lastIndex' ), $last ) ) {
			$self->set( 'lastIndex', $last );
		}
		return Nil::Null === $result ? -1 : $result->get( 'index' );
	}

	public static function replace( mixed $self = null, mixed $subject = null, mixed $replacement = null ): string {
		$self    = self::object( $self );
		$subject = Rt::str( $subject );
		$call    = Rt::callable( $replacement );
		$text    = $call ? '' : Rt::str( $replacement );
		if ( $self instanceof RegExp && $self->isPlain() && ! $self->sticky ) {
			if ( $self->global ) {
				$self->set( 'lastIndex', 0 );
				$matches = $self->all( $subject );
			} else {
				Rt::length( $self->props['lastIndex'] );
				$found   = $self->find( $subject );
				$matches = $found ? array( $found ) : array();
			}
			$result = '';
			$last   = 0;
			foreach ( $matches as $found ) {
				[ $match, $offset ] = $found[0];
				$end                = $offset + strlen( $match );
				if ( $call ) {
					$arguments   = $self->texts( $found, $subject );
					$groups      = $self->named( $arguments );
					$arguments[] = Str::toIndex( $subject, $offset );
					$arguments[] = $subject;
					if ( $groups ) {
						$arguments[] = $groups;
					}
					$value = Rt::str( Rt::call( $replacement, null, ...$arguments ) );
				} elseif ( str_contains( $text, '$' ) ) {
					$arguments = $self->texts( $found, $subject );
					$value     = StringProto::expand( $text, $subject, $offset, $end, $arguments, $self->named( $arguments ) );
				} else {
					$value = $text;
				}
				$result .= substr( $subject, $last, $offset - $last ) . $value;
				$last    = $end;
			}
			return $result . substr( $subject, $last );
		}

		$flags   = Rt::str( $self->get( 'flags' ) );
		$results = str_contains( $flags, 'g' ) ? self::each( $self, $subject, $flags ) : array_filter( array( self::run( $self, $subject ) ), static fn ( mixed $result ): bool => $result instanceof Obj );
		$output  = '';
		$last    = 0;
		$length  = Str::length( $subject );
		foreach ( $results as $result ) {
			$captures = array();
			$count    = max( 1, Rt::length( $result->get( 'length' ) ) );
			for ( $index = 0; $index < $count; $index++ ) {
				$capture    = $result->get( $index );
				$captures[] = 0 === $index || null !== $capture ? Rt::str( $capture ) : null;
			}
			$position = max( 0, min( $length, Rt::int( $result->get( 'index' ) ) ) );
			$groups   = $result->get( 'groups' );
			$offset   = Str::toOffset( $subject, $position );
			if ( $call ) {
				$value = Rt::str( Rt::call( $replacement, null, ...$captures, ...array( $position, $subject ), ...( null !== $groups ? array( $groups ) : array() ) ) );
			} else {
				$value = StringProto::expand( $text, $subject, $offset, min( strlen( $subject ), $offset + strlen( $captures[0] ) ), $captures, null === $groups ? null : Rt::object( $groups ) );
			}
			if ( $offset >= $last ) {
				$output .= substr( $subject, $last, $offset - $last ) . $value;
				$last    = $offset + strlen( $captures[0] );
			}
		}
		return $output . substr( $subject, min( $last, strlen( $subject ) ) );
	}

	public static function split( mixed $self = null, mixed $subject = null, mixed $limit = null ): Arr {
		$self    = self::object( $self );
		$subject = Rt::str( $subject );
		if ( $self instanceof RegExp && $self->isPlain() && Rt::species( $self, 'RegExp' ) === Realm::intrinsic( 'RegExp' ) ) {
			$limit = null === $limit ? 4294967295 : Rt::i32( $limit ) & 0xFFFFFFFF;
			return new Arr( 0 === $limit ? array() : array_slice( $self->split( $subject ), 0, $limit ) );
		}
		$constructor = Rt::species( $self, 'RegExp' );
		$flags       = Rt::str( $self->get( 'flags' ) );
		$unicode     = str_contains( $flags, 'u' ) || str_contains( $flags, 'v' );
		$splitter    = Rt::construct( $constructor, array( $self, str_contains( $flags, 'y' ) ? $flags : $flags . 'y' ) );
		$limit       = null === $limit ? 4294967295 : Rt::i32( $limit ) & 0xFFFFFFFF;
		if ( 0 === $limit ) {
			return new Arr();
		}
		if ( '' === $subject ) {
			return new Arr( Nil::Null === self::run( $splitter, '' ) ? array( '' ) : array() );
		}
		$parts    = array();
		$length   = Str::length( $subject );
		$start    = 0;
		$position = 0;
		while ( $position < $length ) {
			$splitter->set( 'lastIndex', $position );
			$result = self::run( $splitter, $subject );
			$end    = Nil::Null === $result ? $start : min( $length, Rt::length( $splitter->get( 'lastIndex' ) ) );
			if ( $end === $start ) {
				$position = self::next( $subject, $position, $unicode );
				continue;
			}
			$parts[] = Str::slice( $subject, $start, $position );
			$start   = $end;
			$count   = Rt::length( $result->get( 'length' ) );
			for ( $index = 1; $index < $count && count( $parts ) < $limit; $index++ ) {
				$parts[] = $result->get( $index );
			}
			if ( count( $parts ) >= $limit ) {
				return new Arr( $parts );
			}
			$position = $start;
		}
		$parts[] = Str::slice( $subject, $start, $length );
		return new Arr( $parts );
	}

	// `RegExp`

	public static function convert( mixed $self, mixed $pattern = null, mixed $flags = null ): Obj {
		return self::make( null, $pattern, $flags );
	}

	public static function make( ?Obj $target, mixed $pattern = null, mixed $flags = null ): Obj {
		$is_regexp = self::isRegExp( $pattern );
		if ( ! $target ) {
			$target = Realm::intrinsic( 'RegExp' );
			if ( $is_regexp && null === $flags && $pattern->get( 'constructor' ) === $target ) {
				return $pattern;
			}
		}
		if ( $pattern instanceof RegExp ) {
			$source = $pattern->source;
			$flags ??= $pattern->flags;
		} elseif ( $is_regexp ) {
			$source = $pattern->get( 'source' );
			$flags ??= $pattern->get( 'flags' );
		} else {
			$source = $pattern;
		}
		$proto = Rt::targetPrototype( $target, 'RegExp' );
		return RegExp::parse( null === $source ? '' : Rt::str( $source ), null === $flags ? '' : Rt::str( $flags ), $proto );
	}

	public static function isRegExp( mixed $value ): bool {
		if ( ! $value instanceof Obj ) {
			return false;
		}
		$match = $value->get( Sym::wellKnown( 'match' )->key );
		return null === $match ? $value instanceof RegExp : Rt::truthy( $match );
	}

	/** `RegExp.escape()` */
	public static function escape( mixed $self = null, mixed $text = null ): string {
		if ( ! is_string( $text ) ) {
			Rt::fail( 'TypeError', 'RegExp.escape() needs a string' );
		}
		$result = '';
		preg_match_all( '/[\x00-\x7F]|[\xC0-\xDF].|[\xE0-\xEF]..|[\xF0-\xF7].../s', $text, $match );
		foreach ( $match[0] as $index => $char ) {
			$result .= match ( true ) {
				0 === $index && ctype_alnum( $char ) => sprintf( '\x%02x', ord( $char ) ),
				str_contains( '^$\\.*+?()[]{}|/', $char ) => '\\' . $char,
				"\t" === $char => '\t',
				"\n" === $char => '\n',
				"\v" === $char => '\v',
				"\f" === $char => '\f',
				"\r" === $char => '\r',
				str_contains( ",-=<>#&!%:;@~'`\" ", $char ) => sprintf( '\x%02x', ord( $char ) ),
				"\u{A0}" === $char => '\xa0',
				"\xED" === $char[0] && $char[1] >= "\xA0", '' === Str::trim( $char ) => sprintf( '\u%04x', Str::unitAt( $char, 0 ) ),
				default => $char,
			};
		}
		return $result;
	}
}
