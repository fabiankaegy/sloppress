<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use function is_string, str_contains;

/** The exports of `@wordpress/html-entities`, which needs a document in the browser. */
final class HtmlEntities {
	public const METHODS = array( 'decodeEntities' => 1 );

	public static function decodeEntities( mixed $self, mixed $html = null ): mixed {
		return is_string( $html ) && str_contains( $html, '&' ) ? \WP_HTML_Decoder::decode_text_node( $html ) : $html;
	}
}
