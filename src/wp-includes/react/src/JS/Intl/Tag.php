<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use WordPress\React\JS\Rt;

use function count, explode, implode, in_array, is_array, preg_match, str_contains, strlen, strtr, substr;

/** A language tag, such as `de-AT-u-ca-buddhist`. */
final class Tag {
	private const LANGUAGE = '[a-z]{2,3}|[a-z]{5,8}';
	private const SCRIPT   = '[a-z]{4}';
	private const REGION   = '[a-z]{2}|\d{3}';
	private const VARIANT  = '[a-z\d]{5,8}|\d[a-z\d]{3}';

	/** What `yes` and similar values mean, which `Data` does not have. */
	private const TYPES = array(
		'kb' => array( 'yes' => 'true' ),
		'kc' => array( 'yes' => 'true' ),
		'kh' => array( 'yes' => 'true' ),
		'kk' => array( 'yes' => 'true' ),
		'kn' => array( 'yes' => 'true' ),
		'ks' => array(
			'primary'  => 'level1',
			'tertiary' => 'level3',
		),
		'ms' => array( 'imperial' => 'uksystem' ),
		'ca' => array(
			'ethiopic-amete-alem' => 'ethioaa',
			'islamicc'            => 'islamic-civil',
		),
	);

	public string $script = '';
	public string $region = '';

	/** @var list<string> */
	public array $variants = array();

	/** @var list<string> Parts of the `u` extension without a key. */
	public array $attributes = array();

	/** @var array<string, string> The `u` extension. */
	public array $keywords = array();

	/** @var array<string, string> The other extensions, and what is private. */
	private array $extensions = array();

	private function __construct( public string $language ) {}

	/** Returns a tag with everything in its standard form, or fails. */
	public static function from( string $text ): self {
		$tag = self::parse( strtolower( $text ) );
		if ( ! $tag ) {
			Rt::fail( 'RangeError', "Incorrect locale information provided: $text" );
		}
		return $tag;
	}

	private static function parse( string $text ): ?self {
		if ( ! preg_match( '/^(' . self::LANGUAGE . ')(?:-(' . self::SCRIPT . '))?(?:-(' . self::REGION . '))?((?:-(?:' . self::VARIANT . '))*)((?:-(?:[a-wyz\d](?:-[a-z\d]{2,8})+))*)(-x(?:-[a-z\d]{1,8})+)?$/D', $text, $match ) ) {
			return null;
		}
		$tag           = new self( $match[1] );
		$tag->script   = ucfirst( $match[2] );
		$tag->region   = strtoupper( $match[3] );
		$tag->variants = array_values( array_filter( explode( '-', $match[4] ) ) );
		if ( array_unique( $tag->variants ) !== $tag->variants ) {
			return null;
		}
		foreach ( preg_split( '/-(?=[a-z\d]-)/', $match[5], -1, PREG_SPLIT_NO_EMPTY ) as $extension ) {
			$name    = $extension[0];
			$content = substr( $extension, 2 );
			if ( isset( $tag->extensions[ $name ] ) || ( 'u' === $name && ( $tag->keywords || $tag->attributes ) ) ) {
				return null;
			}
			if ( 'u' === $name ) {
				if ( ! $tag->readKeywords( $content ) ) {
					return null;
				}
				continue;
			}
			if ( 't' === $name ) {
				$content = self::transform( $content );
				if ( null === $content ) {
					return null;
				}
			}
			$tag->extensions[ $name ] = $content;
		}
		if ( isset( $match[6] ) ) {
			$tag->extensions['x'] = substr( $match[6], 3 );
		}
		$tag->canonicalize();
		return $tag;
	}

	private function readKeywords( string $content ): bool {
		if ( ! preg_match( '/^((?:[a-z\d]{3,8}(?:-|$))*)((?:[a-z\d][a-z](?:-[a-z\d]{3,8})*(?:-|$))*)$/D', $content, $match ) ) {
			return false;
		}
		$this->attributes = array_values( array_unique( array_filter( explode( '-', $match[1] ) ) ) );
		sort( $this->attributes, SORT_STRING );
		foreach ( preg_split( '/(?:^|-)(?=[a-z\d]{2}(?:-|$))/', $match[2], -1, PREG_SPLIT_NO_EMPTY ) as $keyword ) {
			$key                     = substr( $keyword, 0, 2 );
			$this->keywords[ $key ] ??= self::type( $key, rtrim( substr( $keyword, 3 ), '-' ) );
		}
		ksort( $this->keywords, SORT_STRING );
		return true;
	}

	/** Returns the standard value of a keyword. */
	public static function type( string $key, string $type ): string {
		$type = self::TYPES[ $key ][ $type ] ?? Data::table( 'keyTypeData', 'bcpTypeAlias', $key )[ $type ] ?? $type;
		if ( '' !== $type && ( 'rg' === $key || 'sd' === $key ) ) {
			$type = strtolower( explode( ' ', Data::table( 'metadata', 'alias', 'subdivision', $type, 'replacement' ) ?? $type )[0] );
			$type = 2 === strlen( $type ) ? $type . 'zzzz' : $type;
		}
		if ( 'tz' === $key ) {
			$type = self::zones()[ $type ] ?? $type;
		}
		return 'true' === $type ? '' : $type;
	}

	/** @return array<string, string> The short names of time zones, by the names that are also possible in a tag. */
	private static function zones(): array {
		static $zones = null;
		if ( null === $zones ) {
			$types = Data::table( 'keyTypeData', 'typeMap', 'timezone' ) ?? array();
			$zones = array_change_key_case( $types );
			foreach ( Data::table( 'keyTypeData', 'typeAlias', 'timezone' ) ?? array() as $alias => $name ) {
				$zones[ strtolower( $alias ) ] = $types[ strtr( $name, '/', ':' ) ] ?? $name;
			}
		}
		return $zones;
	}

	/** Reads what a text was before someone transformed it. */
	private static function transform( string $content ): ?string {
		$key = '[a-z]\d(?:-[a-z\d]{3,8})+';
		if ( ! preg_match( '/^((?:(?:' . self::LANGUAGE . ')(?:-(?:' . self::SCRIPT . '))?(?:-(?:' . self::REGION . '))?(?:-(?:' . self::VARIANT . "))*)?)((?:(?:^|-)$key)*)$/D", $content, $match ) ) {
			return null;
		}
		$fields = preg_split( '/(?:^|-)(?=[a-z]\d-)/', $match[2], -1, PREG_SPLIT_NO_EMPTY );
		$names  = array_map( static fn ( string $field ): string => substr( $field, 0, 2 ), $fields );
		if ( array_unique( $names ) !== $names ) {
			return null;
		}
		sort( $fields, SORT_STRING );
		$fields = array_map( static fn ( string $field ): string => 'm0-names' === $field ? 'm0-prprname' : $field, $fields );
		if ( '' !== $match[1] ) {
			$language = self::parse( $match[1] );
			if ( ! $language ) {
				return null;
			}
			array_unshift( $fields, strtolower( (string) $language ) );
		}
		return implode( '-', $fields );
	}

	/** Replaces parts that have a new name. */
	private function canonicalize(): void {
		sort( $this->variants, SORT_STRING );
		foreach ( $this->variants as $variant ) {
			foreach ( array( "{$this->language}_$variant", "und_$variant" ) as $name ) {
				$new = self::alias( 'language', $name );
				if ( null !== $new && ( 'und' !== substr( $name, 0, 3 ) || $variant !== $new ) ) {
					$this->variants = array_values( array_diff( $this->variants, array( $variant ) ) );
					$this->replace( $new );
					break;
				}
			}
		}
		if ( in_array( 'hepburn', $this->variants, true ) && in_array( 'heploc', $this->variants, true ) ) {
			$this->variants = array( ...array_diff( $this->variants, array( 'hepburn', 'heploc' ) ), 'alalc97' );
		}
		foreach ( $this->variants as $index => $variant ) {
			$this->variants[ $index ] = self::alias( 'variant', $variant ) ?? $variant;
		}
		$this->variants = array_values( array_unique( $this->variants ) );
		sort( $this->variants, SORT_STRING );

		$new = self::alias( 'language', "{$this->language}_{$this->region}" );
		if ( null !== $new ) {
			$this->region = '';
			$this->replace( $new );
		} else {
			$this->replace( self::alias( 'language', $this->language ) ?? $this->language );
		}
		$this->script = self::alias( 'script', $this->script ) ?? $this->script;
		$regions      = explode( ' ', self::alias( 'territory', $this->region ) ?? $this->region );
		if ( count( $regions ) > 1 ) {
			$likely  = self::likely( $this->language, $this->script, '' )[2];
			$regions = in_array( $likely, $regions, true ) ? array( $likely ) : $regions;
		}
		$this->region = $regions[0];
	}

	/** Returns what replaces an old name. */
	private static function alias( string $type, string $name ): ?string {
		return '' === $name ? null : Data::table( 'metadata', 'alias', $type, $name, 'replacement' );
	}

	private function replace( string $replacement ): void {
		$parts    = explode( '_', $replacement );
		$language = array_shift( $parts );
		if ( 'und' !== $language ) {
			$this->language = $language;
		}
		foreach ( $parts as $part ) {
			if ( 4 === strlen( $part ) && ctype_alpha( $part ) ) {
				$this->script = $this->script ?: $part;
			} elseif ( strlen( $part ) <= 3 ) {
				$this->region = $this->region ?: $part;
			} else {
				$this->variants[] = strtolower( $part );
			}
		}
	}

	/** The tag without extensions. */
	public function base(): string {
		return implode( '-', array_filter( array( $this->language, $this->script, $this->region, ...$this->variants ) ) );
	}

	public function __toString(): string {
		$extensions = $this->extensions;
		if ( $this->attributes || $this->keywords ) {
			$parts = $this->attributes;
			foreach ( $this->keywords as $key => $type ) {
				$parts[] = $key . ( '' === $type ? '' : "-$type" );
			}
			$extensions['u'] = implode( '-', $parts );
		}
		// What is private comes last.
		uksort( $extensions, static fn ( int|string $a, int|string $b ): int => ( 'x' === $a ) <=> ( 'x' === $b ) ?: strcmp( (string) $a, (string) $b ) );
		$text = $this->base();
		foreach ( $extensions as $name => $content ) {
			$text .= "-$name-$content";
		}
		return $text;
	}

	/** Returns the name that ICU has for the language. */
	public function icu(): string {
		return implode( '_', array_filter( array( $this->language, $this->script, $this->region ) ) );
	}

	// What most people mean.

	public function maximize(): void {
		[ $this->language, $this->script, $this->region ] = self::likely( $this->language, $this->script, $this->region );
	}

	public function minimize(): void {
		$full = self::likely( $this->language, $this->script, $this->region );
		foreach ( array( array( $full[0], '', '' ), array( $full[0], '', $full[2] ), array( $full[0], $full[1], '' ), $full ) as $parts ) {
			if ( self::likely( ...$parts ) === $full ) {
				break;
			}
		}
		[ $this->language, $this->script, $this->region ] = $parts;
	}

	/** @return array{0: string, 1: string, 2: string} */
	private static function likely( string $language, string $script, string $region ): array {
		$parts = array( $language, $script, $region );
		if ( ! Data::isAvailable() || ( 'und' !== $language && '' !== $script && '' !== $region ) ) {
			return $parts;
		}
		if ( method_exists( \Locale::class, 'addLikelySubtags' ) ) {
			$full = \Locale::parseLocale( (string) \Locale::addLikelySubtags( implode( '_', array_filter( $parts ) ) ) );
			return array( $full['language'] ?? $language, $full['script'] ?? $script, $full['region'] ?? $region );
		}

		// Before PHP 8.5, only parts of the data are available: the languages with a translation, and their scripts.
		static $defaults = null;
		if ( null === $defaults ) {
			$defaults = array();
			foreach ( Data::table( 'metadata', 'defaultContent' ) as $name ) {
				$default = \Locale::parseLocale( $name );
				$key     = $default['language'] . ( isset( $default['script'], $default['region'] ) ? "_{$default['script']}" : '' );
				if ( isset( $default['region'] ) ) {
					$defaults[ $key ] = $default['region'];
				} elseif ( isset( $default['script'] ) ) {
					$defaults[ $default['language'] . '_' ] = $default['script'];
				}
			}
		}
		if ( 'und' === $language ) {
			$language = 'en';
			foreach ( $defaults as $key => $default ) {
				if ( '' !== $region && $default === $region && ! str_contains( $key, '_' ) ) {
					$language = $key;
					break;
				}
			}
		}
		if ( '' === $script ) {
			$scripts = Data::table( 'supplementalData', 'languageData', $language, 'primary', 'scripts' );
			$script  = $defaults[ "{$language}_" ] ?? ( is_array( $scripts ) ? $scripts[0] : $scripts ) ?? '';
			if ( 'zh' === $language && in_array( $region, array( 'TW', 'HK', 'MO' ), true ) ) {
				$script = 'Hant';
			}
		}
		return array( $language, $script, $region ?: $defaults[ "{$language}_$script" ] ?? $defaults[ $language ] ?? '' );
	}
}
