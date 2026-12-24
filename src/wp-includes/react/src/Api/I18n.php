<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use WordPress\React\JS\Rt;

use function explode, is_array, is_int, is_string, sprintf;

/** The exports of `@wordpress/i18n`, with the translations that PHP already has. */
final class I18n {
	public static function exports(): array {
		$nothing = static fn (): null => null;
		$exports = array(
			'__'                => static fn ( mixed $text = null, ?string $domain = null ): mixed => is_string( $text ) ? __( $text, $domain ?? 'default' ) : $text,
			'_x'                => static fn ( mixed $text = null, ?string $context = null, ?string $domain = null ): mixed => is_string( $text ) ? _x( $text, (string) $context, $domain ?? 'default' ) : $text,
			'_n'                => static fn ( string $single, string $plural, mixed $number = null, ?string $domain = null ): string => _n( $single, $plural, self::count( $number ), $domain ?? 'default' ),
			'_nx'               => static fn ( string $single, string $plural, mixed $number, string $context, ?string $domain = null ): string => _nx( $single, $plural, self::count( $number ), $context, $domain ?? 'default' ),
			'isRTL'             => is_rtl( ... ),
			'hasTranslation'    => static fn ( string $single, ?string $context = null, ?string $domain = null ): bool => \WP_Translation_Controller::get_instance()->has_translation( $context ? "$context\4$single" : $single, $domain ?? 'default' ),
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
				if ( '' !== $translation ) {
					$data[ $key ] = explode( "\0", $translation );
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
