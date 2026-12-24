<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `String.prototype` */
final class StringProto {
	public const METHODS = array(
		'at'                => 1,
		'charAt'            => 1,
		'charCodeAt'        => 1,
		'codePointAt'       => 1,
		'concat'            => 1,
		'endsWith'          => 1,
		'includes'          => 1,
		'indexOf'           => 1,
		'isWellFormed'      => 0,
		'lastIndexOf'       => 1,
		'localeCompare'     => 1,
		'match'             => 1,
		'matchAll'          => 1,
		'normalize'         => 0,
		'padEnd'            => 1,
		'padStart'          => 1,
		'repeat'            => 1,
		'replace'           => 2,
		'replaceAll'        => 2,
		'search'            => 1,
		'slice'             => 2,
		'split'             => 2,
		'startsWith'        => 1,
		'substr'            => 2,
		'substring'         => 2,
		'toLocaleLowerCase' => 0,
		'toLocaleUpperCase' => 0,
		'toLowerCase'       => 0,
		'toString'          => 0,
		'toUpperCase'       => 0,
		'toWellFormed'      => 0,
		'trim'              => 0,
		'trimEnd'           => 0,
		'trimStart'         => 0,
		'valueOf'           => 0,
	);

	private static function self( mixed $self ): string {
		if ( is_string( $self ) ) {
			return $self;
		}
		if ( null === $self || Nil::Null === $self ) {
			Rt::fail( 'TypeError', 'String.prototype method called on null or undefined' );
		}
		return Rt::str( $self );
	}

	private static function position( mixed $value, int $length, int $default ): int {
		$index = Rt::int( $value, $default );
		return $index < 0 ? max( 0, $length + $index ) : min( $index, $length );
	}

	public static function at( mixed $self, mixed $index = null ): ?string {
		$self  = self::self( $self );
		$index = Rt::int( $index );
		return Str::at( $self, $index < 0 ? Str::length( $self ) + $index : $index );
	}

	public static function charAt( mixed $self, mixed $index = null ): string {
		return Str::at( self::self( $self ), Rt::int( $index ) ) ?? '';
	}

	public static function charCodeAt( mixed $self, mixed $index = null ): int|float {
		return Str::unitAt( self::self( $self ), Rt::int( $index ) ) ?? NAN;
	}

	public static function codePointAt( mixed $self, mixed $index = null ): ?int {
		$self  = self::self( $self );
		$index = Rt::int( $index );
		$unit  = Str::unitAt( $self, $index );
		if ( null !== $unit && $unit >= 0xD800 && $unit <= 0xDBFF ) {
			$next = Str::unitAt( $self, $index + 1 );
			if ( $next >= 0xDC00 && $next <= 0xDFFF ) {
				return 0x10000 + ( ( $unit - 0xD800 ) << 10 ) + $next - 0xDC00;
			}
		}
		return $unit;
	}

	public static function concat( mixed $self, mixed ...$values ): string {
		return implode( '', array( self::self( $self ), ...array_map( Rt::str( ... ), $values ) ) );
	}

	private static function plain( mixed $search ): string {
		if ( $search instanceof RegExp ) {
			Rt::fail( 'TypeError', 'First argument must not be a regular expression' );
		}
		return Rt::str( $search );
	}

	public static function endsWith( mixed $self, mixed $search = null, mixed $end = null ): bool {
		$self = self::self( $self );
		return str_ends_with( null === $end ? $self : Str::slice( $self, 0, max( 0, Rt::int( $end ) ) ), self::plain( $search ) );
	}

	public static function startsWith( mixed $self, mixed $search = null, mixed $start = null ): bool {
		$self = self::self( $self );
		return str_starts_with( null === $start ? $self : Str::slice( $self, Rt::int( $start ), PHP_INT_MAX >> 2 ), self::plain( $search ) );
	}

	public static function includes( mixed $self, mixed $search = null, mixed $start = null ): bool {
		return null === $start ? str_contains( self::self( $self ), self::plain( $search ) ) : -1 !== self::indexOf( $self, self::plain( $search ), $start );
	}

	public static function indexOf( mixed $self, mixed $search = null, mixed $start = null ): int {
		$self  = self::self( $self );
		$found = strpos( $self, Rt::str( $search ), $start ? Str::toOffset( $self, max( 0, Rt::int( $start ) ) ) : 0 );
		return false === $found ? -1 : Str::toIndex( $self, $found );
	}

	public static function lastIndexOf( mixed $self, mixed $search = null, mixed $start = null ): int {
		$self   = self::self( $self );
		$search = Rt::str( $search );
		$number = null === $start ? NAN : Rt::num( $start );
		if ( ! is_nan( (float) $number ) ) {
			$self = substr( $self, 0, Str::toOffset( $self, max( 0, Rt::int( $number ) ) ) + strlen( $search ) );
		}
		$found = strrpos( $self, $search );
		return false === $found ? -1 : Str::toIndex( $self, $found );
	}

	public static function isWellFormed( mixed $self ): bool {
		return mb_check_encoding( self::self( $self ), 'UTF-8' );
	}

	public static function toWellFormed( mixed $self ): string {
		return preg_replace( '/\xED[\xA0-\xBF][\x80-\xBF]/', "\u{FFFD}", self::self( $self ) );
	}

	public static function localeCompare( mixed $self, mixed $other = null, mixed $locales = null, mixed $options = null ): int {
		return Intl::compare( self::self( $self ), Rt::str( $other ), $locales, $options );
	}

	public static function match( mixed $self, mixed $pattern = null ): mixed {
		$self   = self::self( $self );
		$regexp = $pattern instanceof RegExp ? $pattern : new RegExp( null === $pattern ? '' : Rt::str( $pattern ) );
		if ( ! $regexp->global ) {
			return $regexp->exec( $self );
		}
		$matches = array_map( static fn ( array $found ): string => $found[0][0], $regexp->all( $self ) );
		return $matches ? new Arr( $matches ) : Nil::Null;
	}

	public static function matchAll( mixed $self, mixed $pattern = null ): Gen {
		$self   = self::self( $self );
		$regexp = $pattern instanceof RegExp ? $pattern : new RegExp( Rt::str( $pattern ), 'g' );
		if ( ! $regexp->global ) {
			Rt::fail( 'TypeError', 'String.prototype.matchAll called with a non-global RegExp argument' );
		}
		return Gen::from(
			( static function () use ( $regexp, $self ) {
				foreach ( $regexp->all( $self ) as $found ) {
					yield $regexp->result( $found, $self );
				}
			} )()
		);
	}

	public static function normalize( mixed $self, mixed $form = null ): string {
		$self = self::self( $self );
		if ( Str::isAscii( $self ) || ! class_exists( \Normalizer::class ) ) {
			return $self;
		}
		$form = match ( null === $form ? 'NFC' : Rt::str( $form ) ) {
			'NFC' => \Normalizer::FORM_C,
			'NFD' => \Normalizer::FORM_D,
			'NFKC' => \Normalizer::FORM_KC,
			'NFKD' => \Normalizer::FORM_KD,
			default => Rt::fail( 'RangeError', 'The normalization form should be one of NFC, NFD, NFKC, NFKD.' ),
		};
		return \Normalizer::normalize( $self, $form );
	}

	private static function padding( string $self, mixed $length, mixed $fill ): string {
		$missing = Rt::int( $length ) - Str::length( $self );
		$fill    = null === $fill ? ' ' : Rt::str( $fill );
		if ( $missing <= 0 || '' === $fill ) {
			return '';
		}
		return Str::slice( str_repeat( $fill, (int) ceil( $missing / Str::length( $fill ) ) ), 0, $missing );
	}

	public static function padEnd( mixed $self, mixed $length = null, mixed $fill = null ): string {
		$self = self::self( $self );
		return $self . self::padding( $self, $length, $fill );
	}

	public static function padStart( mixed $self, mixed $length = null, mixed $fill = null ): string {
		$self = self::self( $self );
		return self::padding( $self, $length, $fill ) . $self;
	}

	public static function repeat( mixed $self, mixed $count = null ): string {
		$number = Rt::num( $count );
		if ( $number < 0 || INF === $number ) {
			Rt::fail( 'RangeError', 'Invalid count value: ' . Rt::str( $count ) );
		}
		return str_repeat( self::self( $self ), Rt::int( $number ) );
	}

	/** Fills in `$1` and so on. */
	public static function expand( string $template, string $subject, array $found ): string {
		if ( ! str_contains( $template, '$' ) ) {
			return $template;
		}
		[ $match, $offset ] = $found[0];
		$groups             = count( array_filter( array_keys( $found ), is_int( ... ) ) ) - 1;
		return preg_replace_callback(
			'/\$(?:([$&`\'])|(\d\d?)|<([^>]*)>)/',
			static function ( array $token ) use ( $subject, $found, $match, $offset, $groups ): string {
				if ( isset( $token[3] ) ) {
					return array_any( $found, static fn ( $_, $key ): bool => is_string( $key ) ) ? ( $found[ $token[3] ][0] ?? '' ) : $token[0];
				}
				if ( isset( $token[2] ) ) {
					$number = (int) $token[2];
					$rest   = '';
					if ( $number > $groups && strlen( $token[2] ) > 1 ) {
						$number = (int) $token[2][0];
						$rest   = $token[2][1];
					}
					return $number > 0 && $number <= $groups ? ( $found[ $number ][0] ?? '' ) . $rest : $token[0];
				}
				return match ( $token[1] ) {
					'$' => '$',
					'&' => $match,
					'`' => substr( $subject, 0, $offset ),
					"'" => substr( $subject, $offset + strlen( $match ) ),
				};
			},
			$template
		);
	}

	private static function substitute( string $self, array $matches, mixed $replacement ): string {
		$call   = $replacement instanceof Func || $replacement instanceof \Closure ? ArrayProto::callback( $replacement ) : null;
		$text   = $call ? '' : Rt::str( $replacement );
		$result = '';
		$last   = 0;
		foreach ( $matches as $found ) {
			[ $match, $offset ] = $found[0];
			if ( $call ) {
				$arguments = array();
				$named     = array();
				foreach ( $found as $key => $group ) {
					if ( is_int( $key ) ) {
						$arguments[] = $group[0];
					} else {
						$named[ $key ] = $group[0];
					}
				}
				$arguments[] = Str::toIndex( $self, $offset );
				$arguments[] = $self;
				if ( $named ) {
					$arguments[] = new Obj( $named );
				}
				$value = Rt::str( $call( null, ...$arguments ) );
			} else {
				$value = self::expand( $text, $self, $found );
			}
			$result .= substr( $self, $last, $offset - $last ) . $value;
			$last    = $offset + strlen( $match );
		}
		return $result . substr( $self, $last );
	}

	public static function replace( mixed $self, mixed $pattern = null, mixed $replacement = null ): string {
		$self = self::self( $self );
		if ( $pattern instanceof RegExp ) {
			return self::substitute( $self, $pattern->global ? $pattern->all( $self ) : array_filter( array( $pattern->find( $self ) ) ), $replacement );
		}
		$search = Rt::str( $pattern );
		$found  = strpos( $self, $search );
		return false === $found ? $self : self::substitute( $self, array( array( array( $search, $found ) ) ), $replacement );
	}

	public static function replaceAll( mixed $self, mixed $pattern = null, mixed $replacement = null ): string {
		$self = self::self( $self );
		if ( $pattern instanceof RegExp ) {
			if ( ! $pattern->global ) {
				Rt::fail( 'TypeError', 'replaceAll must be called with a global RegExp' );
			}
			return self::substitute( $self, $pattern->all( $self ), $replacement );
		}
		$search  = Rt::str( $pattern );
		$matches = array();
		$offset  = 0;
		while ( $offset <= strlen( $self ) ) {
			$found = strpos( $self, $search, $offset );
			if ( false === $found ) {
				break;
			}
			$matches[] = array( array( $search, $found ) );
			$offset    = $found + max( 1, strlen( $search ) );
		}
		return self::substitute( $self, $matches, $replacement );
	}

	public static function search( mixed $self, mixed $pattern = null ): int {
		$self   = self::self( $self );
		$regexp = $pattern instanceof RegExp ? $pattern : new RegExp( null === $pattern ? '' : Rt::str( $pattern ) );
		$found  = $regexp->find( $self );
		return $found ? Str::toIndex( $self, $found[0][1] ) : -1;
	}

	public static function slice( mixed $self, mixed $start = null, mixed $end = null ): string {
		$self   = self::self( $self );
		$length = Str::length( $self );
		return Str::slice( $self, self::position( $start, $length, 0 ), self::position( $end, $length, $length ) );
	}

	public static function split( mixed $self, mixed $separator = null, mixed $limit = null ): Arr {
		$self = self::self( $self );
		if ( null === $separator ) {
			$parts = array( $self );
		} elseif ( $separator instanceof RegExp ) {
			$parts = $separator->split( $self );
		} else {
			$separator = Rt::str( $separator );
			if ( '' !== $separator ) {
				$parts = explode( $separator, $self );
			} elseif ( Str::isAscii( $self ) ) {
				$parts = '' === $self ? array() : str_split( $self );
			} else {
				$parts = array_map( Str::fromUtf16( ... ), str_split( Str::toUtf16( $self ), 2 ) );
			}
		}
		return new Arr( null === $limit ? $parts : array_slice( $parts, 0, Rt::int( $limit ) ) );
	}

	public static function substr( mixed $self, mixed $start = null, mixed $length = null ): string {
		$self  = self::self( $self );
		$total = Str::length( $self );
		$start = self::position( $start, $total, 0 );
		return Str::slice( $self, $start, min( $total, $start + min( $total, Rt::int( $length, $total ) ) ) );
	}

	public static function substring( mixed $self, mixed $start = null, mixed $end = null ): string {
		$self   = self::self( $self );
		$length = Str::length( $self );
		$start  = max( 0, min( Rt::int( $start ), $length ) );
		$end    = max( 0, min( Rt::int( $end, $length ), $length ) );
		return Str::slice( $self, min( $start, $end ), max( $start, $end ) );
	}

	public static function toLowerCase( mixed $self ): string {
		$self = self::self( $self );
		return Str::isAscii( $self ) ? strtolower( $self ) : mb_strtolower( $self, 'UTF-8' );
	}

	public static function toUpperCase( mixed $self ): string {
		$self = self::self( $self );
		return Str::isAscii( $self ) ? strtoupper( $self ) : mb_strtoupper( $self, 'UTF-8' );
	}

	public static function toLocaleLowerCase( mixed $self ): string {
		return self::toLowerCase( $self );
	}

	public static function toLocaleUpperCase( mixed $self ): string {
		return self::toUpperCase( $self );
	}

	public static function toString( mixed $self ): string {
		return $self instanceof Boxed ? Rt::str( $self->value ) : self::self( $self );
	}

	public static function valueOf( mixed $self ): string {
		return self::toString( $self );
	}

	public static function trim( mixed $self ): string {
		return Str::trim( self::self( $self ) );
	}

	public static function trimStart( mixed $self ): string {
		return Str::trim( self::self( $self ), 'start' );
	}

	public static function trimEnd( mixed $self ): string {
		return Str::trim( self::self( $self ), 'end' );
	}
}
