<?php
/**
 * MCP: WP_MCP_Views class
 *
 * @package WordPress
 * @subpackage MCP
 * @since 7.3.0
 */

/**
 * Gives an ability a view: a small page that an AI app shows in the chat, next to the result of the tool.
 *
 * An ability has one with the meta `view`:
 *
 * - `script`: the path of a file with JavaScript. It gets the result from `wpView`, see `views/bridge.js`.
 * - `style`: optional. The path of a file with CSS. Colors and fonts of the app are in variables, see `views/base.css`.
 * - `data`: optional. A function that returns what the script can read from `wpView.data`, such as translated texts.
 * - `csp`: optional. The origins that the view can use, as `resources` for images, styles and fonts, and `connect` for
 *   requests. By default, it can not load anything.
 * - `abilities`: optional. The names of other abilities that the view can run. The agent does not see these.
 *
 * Not every app can show a view, so the result of the ability has to say everything without it.
 *
 * @since 7.3.0
 * @access private
 */
class WP_MCP_Views {

	const EXTENSION = 'io.modelcontextprotocol/ui';
	const MIME_TYPE = 'text/html;profile=mcp-app';

	/**
	 * Returns the view of an ability.
	 *
	 * @param WP_Ability $ability The ability.
	 * @return array|null The view.
	 */
	public static function get_view( $ability ) {
		$view = $ability->get_meta_item( 'view' );
		return is_array( $view ) && is_string( $view['script'] ?? null ) ? $view : null;
	}

	/**
	 * Returns the address of the view of an ability.
	 *
	 * Apps keep what they got from an address, so it has a version, which is different when the files are.
	 *
	 * @param WP_Ability $ability The ability.
	 * @return string The address.
	 */
	public static function get_uri( $ability ) {
		return 'ui://' . $ability->get_name() . '@' . substr( md5( self::get_document( $ability ) ), 0, 8 );
	}

	/**
	 * Describes the view as a resource.
	 *
	 * @param WP_Ability $ability The ability.
	 * @return array The resource.
	 */
	public static function get_resource( $ability ) {
		return array(
			'uri'      => self::get_uri( $ability ),
			'name'     => $ability->get_name(),
			'title'    => $ability->get_label(),
			'mimeType' => self::MIME_TYPE,
		);
	}

	/**
	 * Returns the content of the view.
	 *
	 * @param WP_Ability $ability The ability.
	 * @param string     $uri     The address that the app asked for. An older version gets the current view.
	 * @return array The content in the format of the protocol.
	 */
	public static function get_content( $ability, $uri ) {
		$csp = self::get_view( $ability )['csp'] ?? array();
		return array(
			'uri'      => $uri,
			'mimeType' => self::MIME_TYPE,
			'text'     => self::get_document( $ability ),
			'_meta'    => array(
				'ui' => array(
					'csp'           => array(
						'connectDomains'  => array_values( $csp['connect'] ?? array() ),
						'resourceDomains' => array_values( $csp['resources'] ?? array() ),
					),
					'prefersBorder' => true,
				),
			),
		);
	}

	/**
	 * Writes the page of a view. Everything is in it, because apps do not load other files for it.
	 *
	 * @param WP_Ability $ability The ability.
	 * @return string The HTML.
	 */
	private static function get_document( $ability ) {
		$view = self::get_view( $ability );
		$data = isset( $view['data'] ) && is_callable( $view['data'] ) ? call_user_func( $view['data'] ) : array();
		$info = array(
			'name'    => $ability->get_name(),
			'version' => wp_get_wp_version(),
			'data'    => (object) $data,
		);
		return sprintf(
			"<!DOCTYPE html>\n<html lang=\"%s\" dir=\"%s\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1\"><title>%s</title><style>%s</style></head><body><script>%s\n%s</script></body></html>",
			esc_attr( get_bloginfo( 'language' ) ),
			is_rtl() ? 'rtl' : 'ltr',
			esc_html( $ability->get_label() ),
			str_replace( '</style', '<\/style', self::read( __DIR__ . '/views/base.css' ) . ( isset( $view['style'] ) ? "\n" . self::read( $view['style'] ) : '' ) ),
			str_replace( '__INFO__', wp_json_encode( $info, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), self::read( __DIR__ . '/views/bridge.js' ) ),
			str_replace( '</script', '<\/script', self::read( $view['script'] ) )
		);
	}

	/**
	 * Reads a file.
	 *
	 * @param string $path The path.
	 * @return string The content, or an empty string when there is no such file.
	 */
	private static function read( $path ) {
		return is_readable( $path ) ? (string) file_get_contents( $path ) : '';
	}
}
