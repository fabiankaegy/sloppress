<?php
/**
 * Blocks API: WP_Block_Footnotes class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Puts the footnotes of a post into its text, and takes them out again.
 *
 * WordPress stores a footnote in two places: a number in the text, and the note itself in the post meta `footnotes`.
 * Whoever changes one of them has to change the other. So abilities work with a text that has the notes where they belong:
 *
 *     Raku is old.<sup data-fn="fn-1" class="fn">Since about 1580.</sup>
 *
 * A new one needs no ID: `<sup class="fn">Since about 1580.</sup>`. Reading, searching, comparing and undoing need to know
 * nothing about footnotes then, and there is never a number without a note, or a note without a number.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Footnotes {

	/**
	 * Name of the post meta.
	 *
	 * @since 7.3.0
	 */
	const META_KEY = 'footnotes';

	/**
	 * Checks if posts of a type can have footnotes.
	 *
	 * @since 7.3.0
	 *
	 * @param string $post_type Post type.
	 * @return bool Whether they can.
	 */
	public static function is_supported( string $post_type ): bool {
		// The editor has none in synced patterns, because the note would have to be in each post with the pattern.
		return 'wp_block' !== $post_type && registered_meta_key_exists( 'post', self::META_KEY, $post_type );
	}

	/**
	 * Reads the notes of a post or a revision.
	 *
	 * @since 7.3.0
	 *
	 * @param int $post_id ID.
	 * @return array<string, string> The notes by their ID.
	 */
	public static function get_notes( int $post_id ): array {
		return self::decode( get_metadata( 'post', $post_id, self::META_KEY, true ) );
	}

	/**
	 * Reads the notes in a meta value.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $value Meta value.
	 * @return array<string, string> The notes by their ID.
	 */
	public static function decode( $value ): array {
		$notes = array();
		$value = is_string( $value ) ? json_decode( $value, true ) : null;
		foreach ( is_array( $value ) ? $value : array() as $note ) {
			// Something else may have written it, such as an import.
			if ( is_array( $note ) && is_string( $note['id'] ?? null ) && '' !== $note['id'] ) {
				$notes[ $note['id'] ] = is_string( $note['content'] ?? null ) ? $note['content'] : '';
			}
		}
		return $notes;
	}

	/**
	 * Returns the meta value for notes.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, string> $notes The notes by their ID.
	 * @return string JSON, or an empty string if there are none.
	 */
	public static function encode( array $notes ): string {
		$get_note = static fn( $id, string $content ): array => array(
			'content' => $content,
			'id'      => (string) $id,
		);
		return $notes ? (string) wp_json_encode( array_map( $get_note, array_keys( $notes ), $notes ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : '';
	}

	/**
	 * Returns a copy of a post with the notes in its text.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post Post or revision.
	 * @return WP_Post The same post if it has none.
	 */
	public static function join_post( WP_Post $post ): WP_Post {
		if ( ! $post->ID || ! str_contains( $post->post_content, 'data-fn' ) ) {
			return $post;
		}
		$post               = clone $post;
		$post->post_content = self::join( $post->post_content, self::get_notes( $post->ID ) );
		return $post;
	}

	/**
	 * Puts notes into a text.
	 *
	 * @since 7.3.0
	 *
	 * @param string                $content Block markup, with the numbers.
	 * @param array<string, string> $notes   The notes by their ID.
	 * @return string Block markup with the notes in place of the numbers.
	 */
	public static function join( string $content, array $notes ): string {
		return self::replace(
			$content,
			static fn( array $place ): ?string => self::is_number( $place ) ? '<sup data-fn="' . esc_attr( $place['id'] ) . '" class="fn">' . ( $notes[ $place['id'] ] ?? '' ) . '</sup>' : null
		);
	}

	/**
	 * Takes the notes out of a text, and numbers them.
	 *
	 * The result is what the editor saves.
	 *
	 * @since 7.3.0
	 *
	 * @param string                $content   Block markup with notes. It can have numbers too, as in the content of a post.
	 * @param array<string, string> $notes     Optional. Notes for these numbers, by their ID. Default none.
	 * @param string                $post_type Optional. Post type of the content. Default 'post'.
	 * @return array|WP_Error {
	 *     The parts, or an error if a note can not be there.
	 *
	 *     @type string                $content Block markup with the numbers.
	 *     @type array<string, string> $notes   The notes by their ID, in the order of the text.
	 * }
	 */
	public static function split( string $content, array $notes = array(), string $post_type = 'post' ) {
		$used         = array();
		$errors       = new WP_Error();
		$is_supported = self::is_supported( $post_type );
		// For people without `unfiltered_html`, WordPress writes them in another order. So this is the same text after a save.
		$can_use_all    = current_user_can( 'unfiltered_html' );
		$get_attributes = static fn( string $id ): string => $can_use_all ? "data-fn=\"{$id}\" class=\"fn\"" : "class=\"fn\" data-fn=\"{$id}\"";
		if ( preg_match( '/\\\\u003csup[^<>]*?class=\\\\u0022fn\\\\u0022/', $content ) ) {
			$errors->add( 'footnote_not_supported', __( 'Text in a synced pattern can not have footnotes.' ) );
		}

		$content = self::replace(
			$content,
			static function ( array $place ) use ( $notes, &$used, $errors, $is_supported, $get_attributes ): ?string {
				$id   = $place['id'];
				$note = trim( $place['html'] );
				if ( self::is_number( $place ) ) {
					if ( ! $is_supported ) {
						return null;
					}
					$note = $notes[ $id ] ?? '';
				} elseif ( ! $is_supported ) {
					$errors->add( 'footnote_not_supported', __( 'Only posts and pages can have footnotes.' ) );
				} elseif ( '' === $id && preg_match( '/^[\d*†\[\]()\s]*$/u', wp_strip_all_tags( $note ) ) ) {
					$errors->add( 'footnote_without_text', __( 'Write the text of a footnote into it, and not its number: `<sup class="fn">Text of the note</sup>`. WordPress adds the numbers.' ) );
				}
				if ( ! preg_match( '/^[a-z0-9_-]+$/D', $id ) || isset( $used[ $id ] ) ) {
					// A selector for an ID can not begin with a number, so the editor does the same.
					$id = 'fn-' . wp_generate_uuid4();
				}
				$used[ $id ] = $note;
				$number      = count( $used );
				return "<sup {$get_attributes( $id )}><a href=\"#{$id}\" id=\"{$id}-link\">{$number}</a></sup>";
			}
		);
		if ( $errors->has_errors() ) {
			return $errors;
		}
		if ( $used && ! has_block( 'core/footnotes', $content ) ) {
			// This block shows them.
			$content = rtrim( $content ) . "\n\n<!-- wp:footnotes /-->";
		}
		return array(
			'content' => $content,
			'notes'   => $used,
		);
	}

	/**
	 * Returns the text of HTML, with each note in brackets, so that it does not run into the text around it.
	 *
	 * @since 7.3.0
	 *
	 * @param string $html HTML.
	 * @return string HTML.
	 */
	public static function add_brackets( string $html ): string {
		return self::replace( $html, static fn( array $place ): ?string => self::is_number( $place ) ? null : " [{$place['html']}]" );
	}

	/**
	 * Checks if the element has the number of a footnote, and not its text.
	 *
	 * @since 7.3.0
	 *
	 * @param array{id: string, html: string} $place The footnote in the text.
	 * @return bool Whether it has.
	 */
	private static function is_number( array $place ): bool {
		return '' !== $place['id'] && 1 === preg_match( '~^\s*<a\b[^>]*\bhref="#[^>]*>\s*(?:\d+|\*)\s*</a>\s*$~i', $place['html'] );
	}

	/**
	 * Replaces the footnotes in HTML.
	 *
	 * @since 7.3.0
	 *
	 * @param string   $html     HTML, which can be block markup.
	 * @param callable $callback Gets the `id` and the inner `html` of each. Returns the new HTML, or null to keep it.
	 * @return string HTML.
	 */
	private static function replace( string $html, callable $callback ): string {
		if ( ! preg_match( '/<sup\s[^>]*(?:data-fn|class=["\']?fn\b)/i', $html ) ) {
			return $html;
		}

		$processor = new class( $html ) extends WP_HTML_Tag_Processor {
			/**
			 * Returns where the current token is.
			 *
			 * @return WP_HTML_Span Place.
			 */
			public function get_span(): WP_HTML_Span {
				$this->set_bookmark( 'here' );
				return $this->bookmarks['here'];
			}
		};

		$output = '';
		$at     = 0;
		$depth  = 0;
		$id     = '';
		$start  = 0;
		$inner  = 0;
		while ( $processor->next_token() ) {
			if ( '#comment' === $processor->get_token_name() ) {
				// It does not end in its block.
				$depth = 0;
				continue;
			}
			if ( 'SUP' !== $processor->get_tag() ) {
				continue;
			}
			$span = $processor->get_span();
			if ( ! $processor->is_tag_closer() ) {
				if ( $depth ) {
					++$depth;
				} elseif ( $processor->has_class( 'fn' ) || is_string( $processor->get_attribute( 'data-fn' ) ) ) {
					$depth = 1;
					$id    = (string) $processor->get_attribute( 'data-fn' );
					$start = $span->start;
					$inner = $span->start + $span->length;
				}
				continue;
			}
			if ( ! $depth || --$depth ) {
				continue;
			}
			$new = $callback(
				array(
					'id'   => $id,
					'html' => substr( $html, $inner, $span->start - $inner ),
				)
			);
			if ( null !== $new ) {
				$output .= substr( $html, $at, $start - $at ) . $new;
				$at      = $span->start + $span->length;
			}
		}
		return $output . substr( $html, $at );
	}
}
