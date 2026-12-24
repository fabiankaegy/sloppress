<?php
/**
 * Blocks API: WP_Block_Design_Tokens class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Reads the colors, font sizes, spacing, and other presets that blocks can use.
 *
 * They come from `theme.json`, WordPress, and the user.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Design_Tokens {

	/**
	 * Returns the types of tokens, by the name in their CSS custom property.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, array{path: string[], prevent_override: string[]|false, value_key: string}> Types.
	 */
	public static function get_types(): array {
		$types = array();
		foreach ( WP_Theme_JSON::PRESETS_METADATA as $preset ) {
			// The presets without a custom property or a key for the value are the duotones and font sizes.
			$type           = $preset['css_vars'] ? str_replace( array( '--wp--preset--', '--$slug' ), '', $preset['css_vars'] ) : end( $preset['path'] );
			$types[ $type ] = array(
				'path'             => $preset['path'],
				'prevent_override' => $preset['prevent_override'],
				'value_key'        => $preset['value_key'] ?? ( 'duotone' === $type ? 'colors' : 'size' ),
			);
		}
		return $types;
	}

	/**
	 * Returns the tokens of a type that people can choose in the editor.
	 *
	 * @since 7.3.0
	 *
	 * @param string $type Type of the tokens.
	 * @return array<string, array> Presets by slug.
	 */
	public static function get( string $type ): array {
		$metadata = self::get_types()[ $type ];
		$settings = wp_get_global_settings();
		$origins  = _wp_array_get( $settings, $metadata['path'], array() );
		// Themes can hide the default ones in the editor.
		if ( $metadata['prevent_override'] && ! _wp_array_get( $settings, $metadata['prevent_override'], true ) ) {
			unset( $origins['default'] );
		}

		// The later ones replace the ones before.
		$presets = array();
		foreach ( array( 'default', 'theme', 'custom' ) as $origin ) {
			$presets = array_replace( $presets, array_column( $origins[ $origin ] ?? array(), null, 'slug' ) );
		}
		return $presets;
	}

	/**
	 * Checks if a token exists, also if it is hidden in the editor or only made for some blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param string $type Type of the token.
	 * @param string $slug Slug of the token.
	 * @return bool Whether there is CSS for it.
	 */
	public static function exists( string $type, string $slug ): bool {
		$metadata = self::get_types()[ $type ] ?? null;
		if ( ! $metadata ) {
			return false;
		}

		$settings = wp_get_global_settings();
		foreach ( array_merge( array( $settings ), array_values( $settings['blocks'] ?? array() ) ) as $source ) {
			foreach ( _wp_array_get( $source, $metadata['path'], array() ) as $presets ) {
				foreach ( $presets as $preset ) {
					// The names of the classes and custom properties are in kebab case.
					if ( isset( $preset['slug'] ) && _wp_to_kebab_case( $preset['slug'] ) === _wp_to_kebab_case( $slug ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}
}
