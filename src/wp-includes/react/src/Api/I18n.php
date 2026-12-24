<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use WordPress\React\JS\Rt;

use function explode, is_array, is_int, is_string, sprintf, strval;

/**
 * The exports of `@wordpress/i18n`, with the translations of PHP.
 *
 * Language packs have the texts of scripts in other files, one for each script. An app contains code of these scripts,
 * so it needs their texts too, on the server and in the browser.
 */
final class I18n {
	/** @var array<string, array<string, array<string, list<string>>>> What only the files for scripts have: the forms, by locale, domain and text. */
	private static array $from_scripts = array();

	/** @var array<string, true> */
	private static array $loaded = array();

	public static function exports(): array {
		$nothing = static fn (): null => null;
		$exports = array(
			'__'                => static fn ( mixed $text = null, ?string $domain = null ): mixed => is_string( $text ) ? self::translate( $text, '', $domain ?? 'default' ) : $text,
			'_x'                => static fn ( mixed $text = null, ?string $context = null, ?string $domain = null ): mixed => is_string( $text ) ? self::translate( $text, (string) $context, $domain ?? 'default' ) : $text,
			'_n'                => static fn ( string $single, string $plural, mixed $number = null, ?string $domain = null ): string => self::translate_plural( $single, $plural, self::count( $number ), '', $domain ?? 'default' ),
			'_nx'               => static fn ( string $single, string $plural, mixed $number, string $context, ?string $domain = null ): string => self::translate_plural( $single, $plural, self::count( $number ), $context, $domain ?? 'default' ),
			'isRTL'             => is_rtl( ... ),
			'hasTranslation'    => static fn ( string $single, ?string $context = null, ?string $domain = null ): bool => \WP_Translation_Controller::get_instance()->has_translation( self::key( $single, (string) $context ), $domain ?? 'default' ) || self::get_forms( $single, (string) $context, $domain ?? 'default' ),
			'sprintf'           => self::sprintf( ... ),
			'setLocaleData'     => $nothing,
			'addLocaleData'     => $nothing,
			'resetLocaleData'   => $nothing,
			'getLocaleData'     => static fn (): array => array(),
			'subscribe'         => static fn (): \Closure => $nothing,
		);
		$exports['defaultI18n'] = $exports;
		return $exports + array( 'default' => $exports );
	}

	private static function key( string $text, string $context ): string {
		return '' === $context ? $text : "$context\4$text";
	}

	private static function translate( string $text, string $context, string $domain ): string {
		$translation = '' === $context ? __( $text, $domain ) : _x( $text, $context, $domain );
		return $translation === $text && self::$from_scripts ? self::get_forms( $text, $context, $domain )[0] ?? $text : $translation;
	}

	private static function translate_plural( string $single, string $plural, int $number, string $context, string $domain ): string {
		$translation = '' === $context ? _n( $single, $plural, $number, $domain ) : _nx( $single, $plural, $number, $context, $domain );
		if ( ! self::$from_scripts || ( $translation !== $single && $translation !== $plural ) ) {
			return $translation;
		}
		$forms = self::get_forms( $single, $context, $domain );
		return $forms ? $forms[ self::get_form( $number, $domain ) ] ?? $forms[0] : $translation;
	}

	/** @return list<string>|null The forms of a text that only the files for scripts have. */
	private static function get_forms( string $text, string $context, string $domain ): ?array {
		return self::$from_scripts[ \WP_Translation_Controller::get_instance()->get_locale() ][ $domain ][ self::key( $text, $context ) ] ?? null;
	}

	/** Which form of a text a number needs. */
	private static function get_form( int $number, string $domain ): int {
		static $rules = array();
		$controller   = \WP_Translation_Controller::get_instance();
		$rule         = $controller->get_headers( $domain )['Plural-Forms'] ?? $controller->get_headers()['Plural-Forms'] ?? '';
		$expression   = preg_match( '/plural\s*=\s*([^;]+);?\s*$/', $rule, $matches ) ? $matches[1] : 'n != 1';
		$rules[ $expression ] ??= new \Plural_Forms( $expression );
		return $rules[ $expression ]->get( $number );
	}

	/**
	 * Finds the texts of an app that PHP does not have in the files for scripts.
	 *
	 * @param string                                                 $name  The name of the app.
	 * @param string                                                 $file  A file that changes with the app.
	 * @param list<array{0: string, 1: string, 2: string, 3: string}> $texts The text domain, the text, its plural and its context.
	 */
	public static function load( string $name, string $file, array $texts ): void {
		$controller = \WP_Translation_Controller::get_instance();
		$locale     = $controller->get_locale();
		if ( 'en_US' === $locale || ! $texts || isset( self::$loaded[ "$locale $name" ] ) || determine_locale() !== $locale ) {
			return;
		}
		self::$loaded[ "$locale $name" ] = true;

		// The time of a folder changes with the files in it, when there is a new version of a language pack.
		$times = array_map( static fn ( string $path ): int => (int) @filemtime( $path ), array( $file, WP_LANG_DIR, WP_LANG_DIR . '/plugins', WP_LANG_DIR . '/themes' ) );
		$key   = 'react_texts_' . md5( "$name $locale " . implode( ' ', $times ) );
		$found = get_transient( $key );
		if ( ! is_array( $found ) ) {
			$found = self::find_in_scripts( $texts );
			set_transient( $key, $found, MONTH_IN_SECONDS );
		}
		foreach ( $found as $domain => $forms ) {
			self::$from_scripts[ $locale ][ $domain ] = $forms + ( self::$from_scripts[ $locale ][ $domain ] ?? array() );
		}
	}

	/** @return array<string, array<string, list<string>>> The forms, by domain and text. */
	private static function find_in_scripts( array $texts ): array {
		$controller = \WP_Translation_Controller::get_instance();
		$missing    = array();
		foreach ( $texts as [ $domain, $single, $plural, $context ] ) {
			$key = self::key( $single, $context );
			if ( ! isset( $missing[ $domain ] ) ) {
				get_translations_for_domain( $domain ); // Loads the file.
				$missing[ $domain ] = array();
			}
			if ( ! $controller->has_translation( '' === $plural ? $key : "$key\0$plural", $domain ) && ! $controller->has_translation( $key, $domain ) ) {
				$missing[ $domain ][ $key ] = true;
			}
		}
		$found = array();
		foreach ( wp_scripts()->registered as $handle => $script ) {
			$domain = $script->textdomain ?? '';
			if ( empty( $missing[ $domain ] ) ) {
				continue;
			}
			$data = json_decode( (string) load_script_textdomain( $handle, $domain, $script->translations_path ?? '' ), true )['locale_data'] ?? array();
			foreach ( array_intersect_key( $data[ $domain ] ?? $data['messages'] ?? array(), $missing[ $domain ] ) as $key => $forms ) {
				if ( is_array( $forms ) && '' !== (string) ( $forms[0] ?? '' ) ) {
					$found[ $domain ][ $key ] ??= array_map( strval( ... ), $forms );
				}
			}
		}
		return $found;
	}

	/** Translations are only for whole numbers. Everything else is not "one", as in the browser. */
	private static function count( mixed $number ): int {
		$number = Rt::num( $number );
		return is_int( $number ) ? $number : 2;
	}

	/**
	 * Returns a script with the translations that client components need.
	 *
	 * @param list<array{0: string, 1: string, 2: string, 3: string}> $texts The text domain, the text, its plural and its context.
	 */
	public static function script( array $texts ): string {
		$script  = '';
		$domains = array();
		foreach ( $texts as [ $domain, $single, $plural, $context ] ) {
			$domains[ $domain ][] = array( $single, $plural, $context );
		}
		foreach ( $domains as $domain => $items ) {
			get_translations_for_domain( $domain ); // Loads the file.
			$controller = \WP_Translation_Controller::get_instance();
			$entries    = $controller->get_entries( $domain );
			$data       = array();
			foreach ( $items as [ $single, $plural, $context ] ) {
				$key         = ( '' === $context ? '' : "$context\4" ) . $single;
				$translation = $entries[ "$key\0$plural" ] ?? $entries[ $key ] ?? '';
				$forms       = '' !== $translation ? explode( "\0", $translation ) : self::get_forms( $single, $context, $domain );
				if ( $forms ) {
					$data[ $key ] = $forms;
				}
			}
			if ( $data ) {
				$data['']['domain'] = $domain;
				$plural_forms       = $controller->get_headers( $domain )['Plural-Forms'] ?? null;
				if ( $plural_forms ) {
					$data['']['plural_forms'] = $plural_forms;
				}
				$script .= sprintf( "wp.i18n.setLocaleData( %s, %s );\n", wp_json_encode( $data, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ), wp_json_encode( $domain, JSON_HEX_TAG ) );
			}
		}
		return $script;
	}

	/** Also has names, as in `%(name)s`. */
	private static function sprintf( string $format, mixed ...$values ): string {
		$named = is_array( $values[0] ?? null ) && ! array_is_list( $values[0] ) ? $values[0] : array();
		$list  = $named ? array() : ( is_array( $values[0] ?? null ) ? $values[0] : $values );
		$next  = 0;
		return (string) preg_replace_callback(
			"/%(?:%|(?:(\d+)\\$|\(([^)]+)\))?((?:[-+0 ]|'.)*\d*(?:\.\d+)?)([bcdeEfFgGosuxX]))/",
			static function ( array $match ) use ( $named, $list, &$next ): string {
				if ( '%%' === $match[0] ) {
					return '%';
				}
				$value = match ( true ) {
					'' !== $match[2] => $named[ $match[2] ] ?? null,
					'' !== $match[1] => $list[ $match[1] - 1 ] ?? null,
					default => $list[ $next++ ] ?? null,
				};
				return sprintf( "%$match[3]$match[4]", 's' === $match[4] && ! $value instanceof \Stringable ? Rt::str( $value ) : $value );
			},
			$format
		);
	}
}
