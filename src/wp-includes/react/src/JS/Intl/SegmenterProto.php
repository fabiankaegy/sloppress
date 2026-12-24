<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use WordPress\React\JS\{Func, Gen, Native, Obj, Rt, Str, Sym};

use function preg_replace, strlen, substr;

/** `Intl.Segmenter` */
final class SegmenterProto extends Service {
	public const TAG     = 'Intl.Segmenter';
	public const METHODS = array(
		'resolvedOptions' => 0,
		'segment'         => 1,
	);

	protected const RESOLVED = array( 'locale', 'granularity' );

	private static ?Obj $segments = null;

	public static function make( Obj $target, mixed $locales = null, mixed $options = null ): Formatter {
		$self    = self::create( $target, array() );
		$locales = self::locales( $locales );
		$options = self::demandObject( $options );
		self::matcher( $options );
		$self->options = array( 'granularity' => self::choice( $options, 'granularity', array( 'grapheme', 'word', 'sentence' ), 'grapheme' ) ) + self::resolve( $locales );
		return $self;
	}

	/** `segment()`, which returns an object that code can iterate over. */
	public static function segment( mixed $self, mixed $text = null ): Obj {
		return new Obj(
			array(
				"\0segmenter" => self::self( $self ),
				"\0text"      => Rt::str( $text ),
			),
			self::$segments ??= self::prototype()
		);
	}

	private static function prototype(): Obj {
		$proto = new Native( self::class, array( 'containing' => 1 ) );
		$proto->define( Sym::wellKnown( 'iterator' )->key, new Func( self::iterate( ... ), '[Symbol.iterator]', is_arrow: true ), Obj::NOT_ENUMERABLE );
		return $proto;
	}

	/** @return array{0: Formatter, 1: string} */
	private static function read( mixed $self ): array {
		return $self instanceof Obj && isset( $self->props["\0segmenter"] )
			? array( $self->props["\0segmenter"], $self->props["\0text"] )
			: Rt::fail( 'TypeError', 'Method %SegmentsPrototype% called on incompatible receiver ' . Rt::describe( $self ) );
	}

	private static function iterate( mixed $self ): Gen {
		[ $segmenter, $text ] = self::read( $self );
		return Gen::native(
			'Segmenter String Iterator',
			static function () use ( $segmenter, $text ): \Generator {
				$index = 0;
				foreach ( self::split( $segmenter, $text ) as [ $segment, $is_word ] ) {
					yield self::data( $segmenter, $text, $segment, $index, $is_word );
					$index += Str::length( $segment );
				}
			}
		);
	}

	/** Returns the segment with the character at a position. */
	public static function containing( mixed $self, mixed $position = null ): ?Obj {
		[ $segmenter, $text ] = self::read( $self );
		$position             = Rt::int( $position );
		$index                = 0;
		if ( $position < 0 ) {
			return null;
		}
		foreach ( self::split( $segmenter, $text ) as [ $segment, $is_word ] ) {
			$end = $index + Str::length( $segment );
			if ( $position < $end ) {
				return self::data( $segmenter, $text, $segment, $index, $is_word );
			}
			$index = $end;
		}
		return null;
	}

	private static function data( Formatter $segmenter, string $text, string $segment, int $index, bool $is_word ): Obj {
		return new Obj(
			array(
				'segment' => $segment,
				'index'   => $index,
				'input'   => $text,
			) + ( 'word' === $segmenter->options['granularity'] ? array( 'isWordLike' => $is_word ) : array() )
		);
	}

	/** @return iterable<array{0: string, 1: bool}> The segments, and whether they are words. */
	private static function split( Formatter $segmenter, string $text ): iterable {
		$granularity = $segmenter->options['granularity'];
		if ( 'grapheme' === $granularity && Str::isAscii( $text ) ) {
			foreach ( preg_split( '/(?<!\r)|(?!\n)/', $text, -1, PREG_SPLIT_NO_EMPTY ) as $segment ) {
				yield array( $segment, false );
			}
			return;
		}
		// Half of a surrogate pair has as many bytes as the replacement character.
		$valid = mb_check_encoding( $text, 'UTF-8' ) ? $text : preg_replace( '/\xED[\xA0-\xBF][\x80-\xBF]/', "\u{FFFD}", $text );
		if ( ! Data::isAvailable() ) {
			if ( 'grapheme' !== $granularity ) {
				Data::demand();
			}
			$offset = 0;
			preg_match_all( '/\X/u', $valid, $matches );
			foreach ( $matches[0] as $segment ) {
				yield array( substr( $text, $offset, strlen( $segment ) ), false );
				$offset += strlen( $segment );
			}
			return;
		}
		$icu      = $segmenter->options['icu'];
		$iterator = match ( $granularity ) {
			'grapheme' => \IntlBreakIterator::createCharacterInstance( $icu ),
			'word' => \IntlBreakIterator::createWordInstance( $icu ),
			default => \IntlBreakIterator::createSentenceInstance( $icu ),
		};
		$iterator->setText( $valid );
		$start = $iterator->first();
		while ( \IntlBreakIterator::DONE !== ( $end = $iterator->next() ) ) {
			yield array( substr( $text, $start, $end - $start ), $iterator instanceof \IntlRuleBasedBreakIterator && 'word' === $granularity && $iterator->getRuleStatus() >= \IntlBreakIterator::WORD_NONE_LIMIT );
			$start = $end;
		}
	}
}
