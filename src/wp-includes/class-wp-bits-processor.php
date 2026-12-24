<?php
/**
 * Bits: WP_Bits_Processor class.
 *
 * @package WordPress
 * @subpackage Bits
 * @since 7.3.0
 */

/**
 * Finds the bits in a piece of HTML.
 *
 * Bits do not nest. A bit ends at the first `</data>` after it, and what is
 * inside counts as text.
 *
 * @since 7.3.0
 * @access private
 *
 * @see _wp_render_block_bits()
 */
final class WP_Bits_Processor extends WP_HTML_Tag_Processor {

	/**
	 * Whether the current position is inside a link.
	 *
	 * @since 7.3.0
	 * @var bool
	 */
	private $is_inside_link = false;

	/**
	 * Whether a closing tag can still follow.
	 *
	 * @since 7.3.0
	 * @var bool
	 */
	private $has_closers = true;

	/**
	 * Moves past the next bit.
	 *
	 * @since 7.3.0
	 *
	 * @return array|null {
	 *     The bit, or null when there are no more.
	 *
	 *     @type string   $name       Name of the block bindings source. Empty for a bit without
	 *                                a closing tag, of which only the opening tag counts.
	 *     @type string[] $attributes Arguments of the source, keyed by attribute name without `data-`.
	 *     @type string   $fallback   The text inside the bit, not escaped.
	 *     @type bool     $is_linked  Whether the bit is inside a link.
	 *     @type int      $start      Byte offset where the bit starts.
	 *     @type int      $end        Byte offset after the bit.
	 * }
	 */
	public function next_bit(): ?array {
		while ( $this->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			if ( 'A' === $this->get_tag() ) {
				$this->is_inside_link = ! $this->is_tag_closer();
			} elseif ( 'DATA' === $this->get_tag() && ! $this->is_tag_closer() && $this->has_class( 'wp-bit' ) ) {
				return $this->read_bit();
			}
		}

		return null;
	}

	/**
	 * Reads the bit whose opening tag is the current token, up to its closing tag.
	 *
	 * @since 7.3.0
	 *
	 * @return array The bit.
	 */
	private function read_bit(): array {
		$this->set_bookmark( 'opener' );
		$opener = $this->bookmarks['opener'];

		$name       = $this->get_attribute( 'value' );
		$attributes = array();
		foreach ( $this->get_attribute_names_with_prefix( 'data-' ) as $attribute ) {
			$value = $this->get_attribute( $attribute );

			// An attribute without a value is a boolean.
			$attributes[ substr( $attribute, strlen( 'data-' ) ) ] = true === $value ? 'true' : $value;
		}

		$bit = array(
			'name'       => is_string( $name ) ? $name : '',
			'attributes' => $attributes,
			'fallback'   => '',
			'is_linked'  => $this->is_inside_link,
			'start'      => $opener->start,
		);

		while ( $this->has_closers && $this->next_token() ) {
			if ( '#text' === $this->get_token_type() ) {
				$bit['fallback'] .= $this->get_modifiable_text();
			} elseif ( 'DATA' === $this->get_tag() && $this->is_tag_closer() ) {
				$this->set_bookmark( 'closer' );
				$closer     = $this->bookmarks['closer'];
				$bit['end'] = $closer->start + $closer->length;
				return $bit;
			}
		}

		// Without a closing tag, the text that follows is not part of the bit.
		if ( $this->has_closers ) {
			$this->has_closers = false;
			$this->seek( 'opener' );
		}

		return array_merge(
			$bit,
			array(
				'name'     => '',
				'fallback' => '',
				'end'      => $opener->start + $opener->length,
			)
		);
	}
}
