<?php
declare( strict_types = 1 );

/**
 * Compares the text of a document with the one of a post.
 *
 * It reads both on its own and knows nothing about the conversion, so it also finds the mistakes of that.
 */
final class Document_Drafts_Text {

	/**
	 * Elements that are inside of a word or between words. All others end a word.
	 */
	private const INLINE = array( 'A', 'B', 'CODE', 'DEL', 'EM', 'I', 'IMG', 'MARK', 'S', 'SPAN', 'STRONG', 'SUB', 'SUP', 'U' );

	/**
	 * From how many words in a row it is the same text in another place, and not a coincidence.
	 */
	private const MOVED_WORDS = 4;

	/**
	 * Returns the text of a document.
	 *
	 * @param array $document The document, in the format of `core/document-get`.
	 * @return string Text.
	 */
	public static function get_text_of_document( array $document ): string {
		return self::get_text( $document['content'] . '<p>' . implode( '</p><p>', (array) ( $document['footnotes'] ?? array() ) ) . '</p>' );
	}

	/**
	 * Returns the text of a post, with its title and its footnotes.
	 *
	 * @param WP_Post $post The post.
	 * @return string Text.
	 */
	public static function get_text_of_post( WP_Post $post ): string {
		$footnotes = json_decode( (string) get_post_meta( $post->ID, 'footnotes', true ), true );
		$footnotes = is_array( $footnotes ) ? array_column( $footnotes, 'content' ) : array();

		return implode(
			' ',
			array(
				self::get_text( "<p>{$post->post_title}</p>" ),
				self::get_text( $post->post_content ),
				self::get_text_of_instances( parse_blocks( $post->post_content ) ),
				self::get_text( '<p>' . implode( '</p><p>', $footnotes ) . '</p>' ),
			)
		);
	}

	/**
	 * Finds the parts of a document that a post does not have.
	 *
	 * Another order is fine, because a picture or a text can be in another place on the page. Everything else counts,
	 * also a comma.
	 *
	 * @param string $document Text of the document.
	 * @param string $post     Text of the post.
	 * @return string[] The parts, in the order of the document.
	 */
	public static function find_left_out( string $document, string $post ): array {
		$document = self::get_words( $document );
		$post     = self::get_words( $post );
		if ( $document === $post ) {
			return array();
		}

		require_once ABSPATH . WPINC . '/wp-diff.php';

		$added   = array();
		$removed = array();
		foreach ( ( new Text_Diff( 'auto', array( $document, $post ) ) )->getDiff() as $change ) {
			if ( $change instanceof Text_Diff_Op_copy ) {
				continue;
			}
			if ( $change->orig ) {
				$removed[] = $change->orig;
			}
			if ( $change->final ) {
				array_push( $added, ...$change->final );
			}
		}

		// Several words in a row that are somewhere else on the page have only moved.
		$all   = ' ' . implode( ' ', $post ) . ' ';
		$added = array_count_values( $added );
		$parts = array();
		foreach ( $removed as $words ) {
			$part  = array();
			$count = count( $words );
			for ( $index = 0; $index < $count; ++$index ) {
				$length = 0;
				while ( $index + $length < $count && str_contains( $all, ' ' . implode( ' ', array_slice( $words, $index, $length + 1 ) ) . ' ' ) ) {
					++$length;
				}
				$has_moved = $length >= self::MOVED_WORDS;
				if ( $has_moved ) {
					$index += $length - 1;
				} elseif ( ! empty( $added[ $words[ $index ] ] ) ) {
					--$added[ $words[ $index ] ];
				} else {
					$part[] = $words[ $index ];
					continue;
				}
				if ( $part ) {
					$parts[] = implode( ' ', $part );
					$part    = array();
				}
			}
			if ( $part ) {
				$parts[] = implode( ' ', $part );
			}
		}
		return $parts;
	}

	/**
	 * Finds numbers and quotes in a post that its document does not have.
	 *
	 * Someone may have made them up. Many are right, such as the phone number of the site, so this is only a hint.
	 *
	 * @param string $document Text of the document.
	 * @param string $post     Text of the post.
	 * @return string[] Numbers and quotes, each once.
	 */
	public static function find_new_facts( string $document, string $post ): array {
		$new     = array();
		$numbers = array_flip( self::get_numbers( $document ) );
		foreach ( self::get_numbers( $post ) as $number ) {
			if ( ! isset( $numbers[ $number ] ) ) {
				$new[] = $number;
			}
		}

		$plain = self::without_marks( $document );
		preg_match_all( '~[“„«"]([^“”„«»"]{12,}?)[”“»"]~u', $post, $matches );
		foreach ( $matches[1] as $quote ) {
			if ( ! str_contains( $plain, self::without_marks( $quote ) ) ) {
				$new[] = "“{$quote}”";
			}
		}
		return array_values( array_unique( $new ) );
	}

	/**
	 * Returns the text in HTML or block markup, with single spaces.
	 *
	 * @param string $html HTML.
	 * @return string Text.
	 */
	public static function get_plain_text( string $html ): string {
		return implode( ' ', self::get_words( self::get_text( $html ) ) );
	}

	/**
	 * Returns the text in HTML or block markup, with a space where a block ends.
	 *
	 * @param string $html HTML.
	 * @return string Text.
	 */
	private static function get_text( string $html ): string {
		$processor = new WP_HTML_Tag_Processor( $html );
		$text      = '';
		$is_mark   = false;
		$is_icon   = false;
		while ( $processor->next_token() ) {
			if ( '#text' === $processor->get_token_type() ) {
				$text .= $is_mark || $is_icon ? '' : $processor->get_modifiable_text();
				continue;
			}
			$tag = $processor->get_tag();
			if ( null === $tag ) {
				continue;
			}
			if ( 'SPAN' === $tag ) {
				// Such as the plus of an accordion.
				$is_icon = ! $processor->is_tag_closer() && 'true' === $processor->get_attribute( 'aria-hidden' );
			} elseif ( 'SUP' === $tag ) {
				// The number of a footnote is not a part of the text.
				$is_mark = ! $processor->is_tag_closer() && ( null !== $processor->get_attribute( 'data-footnote' ) || null !== $processor->get_attribute( 'data-fn' ) );
			} elseif ( ! in_array( $tag, self::INLINE, true ) ) {
				$text .= ' ';
			}
		}
		return $text;
	}

	/**
	 * Returns the texts that instances of synced patterns have, which are not in the HTML.
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @return string Text.
	 */
	private static function get_text_of_instances( array $blocks ): string {
		$text = '';
		foreach ( $blocks as $block ) {
			if ( 'core/block' === $block['blockName'] ) {
				foreach ( (array) ( $block['attrs']['content'] ?? array() ) as $attributes ) {
					foreach ( (array) $attributes as $name => $value ) {
						if ( is_string( $value ) && ! in_array( $name, array( 'url', 'href', 'linkTarget', 'rel', 'alt' ), true ) ) {
							$text .= ' ' . self::get_text( $value );
						}
					}
				}
			}
			$text .= self::get_text_of_instances( $block['innerBlocks'] );
		}
		return $text;
	}

	/**
	 * Compares two short texts word by word.
	 *
	 * @param string $before HTML or a text.
	 * @param string $after  HTML or a text.
	 * @return array[] Parts, each with its `type` (`same`, `gone` or `new`) and its `text`.
	 */
	public static function get_difference( string $before, string $after ): array {
		require_once ABSPATH . WPINC . '/wp-diff.php';

		$parts = array();
		$add   = static function ( string $type, $words ) use ( &$parts ): void {
			if ( $words ) {
				$parts[] = array(
					'type' => $type,
					'text' => implode( ' ', $words ),
				);
			}
		};
		foreach ( ( new Text_Diff( 'auto', array( self::get_words( self::get_text( $before ) ), self::get_words( self::get_text( $after ) ) ) ) )->getDiff() as $change ) {
			if ( $change instanceof Text_Diff_Op_copy ) {
				$add( 'same', $change->orig );
				continue;
			}
			$add( 'gone', $change->orig );
			$add( 'new', $change->final );
		}
		return $parts;
	}

	/**
	 * Returns the words of a text, each with its punctuation.
	 *
	 * @param string $text Text.
	 * @return string[] Words.
	 */
	private static function get_words( string $text ): array {
		return preg_split( '~[\s\x{00A0}]+~u', $text, -1, PREG_SPLIT_NO_EMPTY );
	}

	/**
	 * Returns the numbers in a text, such as "1,200" or "10:30".
	 *
	 * @param string $text Text.
	 * @return string[] Numbers.
	 */
	private static function get_numbers( string $text ): array {
		preg_match_all( '~\d+(?:[.,:/-]\d+)*~', $text, $matches );
		return $matches[0];
	}

	/**
	 * Returns a text with only its letters and numbers, to find a quote with other quotation marks or spaces.
	 *
	 * @param string $text Text.
	 * @return string Text in lowercase.
	 */
	private static function without_marks( string $text ): string {
		return mb_strtolower( preg_replace( '~[^\p{L}\p{N}]+~u', '', $text ) );
	}
}
