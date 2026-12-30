<?php
/**
 * WP_Removed_Html class
 *
 * @package WordPress
 * @subpackage OAuth
 * @since 7.3.0
 */

/**
 * Finds out what a filter such as wp_kses() has removed from content.
 *
 * The filter also writes harmless markup in another way, such as `&` as `&amp;`. So this does not compare the text,
 * but what is in it: tags, attributes, styles, the attributes of blocks, and the text between them.
 *
 * @since 7.3.0
 * @access private
 */
final class WP_Removed_Html {

	/**
	 * Returns what is missing in content after a filter.
	 *
	 * @since 7.3.0
	 *
	 * @param string $before The content before.
	 * @param string $after  The content after.
	 * @return string[]|null Names of what is missing, such as `<iframe>`. Empty when it is all there, and null when
	 *                       something is different, but it is not possible to say what.
	 */
	public static function find( $before, $after ) {
		$missing = self::get_missing( $before, $after );
		return null === $missing ? null : array_values( array_unique( array_column( $missing, 'name' ) ) );
	}

	/**
	 * Returns what is missing in content after a filter, except for what was missing in older content too.
	 *
	 * @since 7.3.0
	 *
	 * @param string $before     The content before.
	 * @param string $after      The content after.
	 * @param string $old_before The older content before.
	 * @param string $old_after  The older content after.
	 * @return string[]|null The same as for find().
	 */
	public static function find_new( $before, $after, $old_before, $old_after ) {
		$missing = self::get_missing( $before, $after );
		if ( null === $missing ) {
			return null;
		}
		$count = array_count_values( array_column( self::get_missing( $old_before, $old_after ) ?? array(), 'id' ) );
		$names = array();
		foreach ( $missing as $part ) {
			if ( empty( $count[ $part['id'] ] ) ) {
				$names[] = $part['name'];
			} else {
				--$count[ $part['id'] ];
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Returns what has to stay in front of some code, so that the code still does what it does now.
	 *
	 * A script in a `<template>` does not run, for example. Which elements are open depends on many rules, such as that a
	 * paragraph ends an `<svg>`, so the HTML parser decides.
	 *
	 * @since 7.3.0
	 *
	 * @param string $html All HTML before the code.
	 * @return string Empty when no such element is around the code. Otherwise the HTML from
	 *                there on, and all of it when nobody knows.
	 */
	public static function get_context( string $html ): string {
		$wrappers  = array( 'FIELDSET', 'FRAMESET', 'MATH', 'NOSCRIPT', 'OBJECT', 'PLAINTEXT', 'SELECT', 'SVG', 'TEMPLATE' );
		$processor = new WP_HTML_Tag_Processor( $html );
		$has_any   = false;
		while ( ! $has_any && $processor->next_tag() ) {
			$has_any = in_array( $processor->get_tag(), $wrappers, true );
		}
		if ( ! $has_any && ! $processor->paused_at_incomplete_token() ) {
			return '';
		}

		// A browser with scripts reads everything up to the end tag of a `<noscript>` as text, and the parser does not.
		if ( 0 !== preg_match( '~<noscript[\s/>](?!.*</noscript[\s/>])~is', $html ) ) {
			return $html;
		}

		// The parser does not get to this when a comment, a tag or a text area is still open, or when it gives up.
		$mark    = 'wp-' . md5( $html );
		$parser  = WP_HTML_Processor::create_fragment( "$html<wbr id=\"$mark\">" );
		$context = '';
		while ( $parser && $parser->next_token() ) {
			if ( 'WBR' === $parser->get_tag() && $mark === $parser->get_attribute( 'id' ) ) {
				return $context;
			}
			$context = array_intersect( $wrappers, $parser->get_breadcrumbs() ) ? $context . $parser->serialize_token() : '';
		}
		return $html;
	}

	/**
	 * Returns the parts that are missing after a filter.
	 *
	 * @since 7.3.0
	 *
	 * @param string $before The content before.
	 * @param string $after  The content after.
	 * @return array[]|null The parts. Null when it is not possible to say what is different.
	 */
	private static function get_missing( $before, $after ) {
		if ( $before === $after ) {
			return array();
		}

		$before_parts = self::get_parts( $before );
		$after_parts  = self::get_parts( $after );
		if ( null === $before_parts || null === $after_parts ) {
			// Markup that ends in the middle of a tag has no parts that could be compared.
			return null;
		}
		if ( $before_parts === $after_parts ) {
			return array();
		}

		$count   = array_count_values( array_column( $after_parts, 'id' ) );
		$missing = array();
		foreach ( $before_parts as $part ) {
			if ( ! empty( $count[ $part['id'] ] ) ) {
				--$count[ $part['id'] ];
			} elseif ( '' !== $part['name'] ) {
				$missing[] = $part;
			}
		}
		return $missing ? $missing : null;
	}

	/**
	 * Splits content into its parts.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content The content.
	 * @return array[]|null The parts in their order, each with an `id` to compare and a `name` for people, which is
	 *                      empty for text. Null when the markup is broken.
	 */
	private static function get_parts( $content ) {
		$json = json_decode( $content, true );
		if ( is_array( $json ) ) {
			// Global styles. The order of the keys has no meaning.
			$parts = self::get_parts_of_data( $json, '' );
			sort( $parts );
			return $parts;
		}

		$parts     = array();
		$text      = '';
		$processor = new WP_HTML_Tag_Processor( $content );
		while ( $processor->next_token() ) {
			$type = $processor->get_token_type();
			if ( '#text' === $type ) {
				$text .= $processor->get_modifiable_text();
				continue;
			}
			self::add_text( $parts, $text );
			if ( '#tag' === $type ) {
				self::add_tag( $parts, $processor );
			} else {
				self::add_comment( $parts, (string) $processor->get_modifiable_text() );
			}
		}
		self::add_text( $parts, $text );
		return $processor->paused_at_incomplete_token() ? null : $parts;
	}

	/**
	 * Adds the text since the last tag.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $parts The parts.
	 * @param string  $text  The text. It is empty after this.
	 */
	private static function add_text( &$parts, &$text ) {
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		if ( '' !== $text ) {
			$parts[] = array(
				'id'   => "text $text",
				'name' => '',
			);
		}
		$text = '';
	}

	/**
	 * Adds a tag with its attributes.
	 *
	 * @since 7.3.0
	 *
	 * @param array[]               $parts     The parts.
	 * @param WP_HTML_Tag_Processor $processor The processor, at the tag.
	 */
	private static function add_tag( &$parts, $processor ) {
		$tag = strtolower( $processor->get_tag() );
		if ( $processor->is_tag_closer() ) {
			$parts[] = array(
				'id'   => "/$tag",
				'name' => "</$tag>",
			);
			return;
		}
		// Of elements such as `script`, this is all that is in them.
		$parts[] = array(
			'id'   => "$tag " . trim( (string) $processor->get_modifiable_text() ),
			'name' => "<$tag>",
		);

		$names = (array) $processor->get_attribute_names_with_prefix( '' );
		sort( $names );
		foreach ( $names as $name ) {
			$value = $processor->get_attribute( $name );
			$label = self::shorten( $name );
			if ( 'style' !== $name || true === $value ) {
				$parts[] = array(
					'id'   => "$tag $name=" . ( true === $value ? '' : trim( $value ) ),
					'name' => "$label (<$tag>)",
				);
				continue;
			}
			foreach ( explode( ';', $value ) as $style ) {
				$style = preg_replace( '/\s+/', '', $style );
				if ( '' !== $style ) {
					// An address in a style can have a semicolon too.
					$property = preg_match( '/^-*[a-z][a-z-]*(?=:)/i', $style, $matches ) ? $matches[0] : $label;
					$parts[]  = array(
						'id'   => "$tag style $style",
						'name' => self::shorten( $property ) . " (<$tag>)",
					);
				}
			}
		}
	}

	/**
	 * Adds a comment, which can be the start or the end of a block.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $parts   The parts.
	 * @param string  $comment The text of the comment.
	 */
	private static function add_comment( &$parts, $comment ) {
		if ( ! preg_match( '#^\s*(/?)wp:(?:core/)?([a-z0-9/-]+)\s*(\{.*\})?\s*(/?)\s*$#Ds', $comment, $matches ) ) {
			$parts[] = array(
				'id'   => 'comment ' . trim( html_entity_decode( $comment, ENT_QUOTES | ENT_HTML5 ) ),
				'name' => '<!-- -->',
			);
			return;
		}

		$block   = $matches[2];
		$parts[] = array(
			'id'   => "block {$matches[1]}$block{$matches[4]}",
			'name' => $block,
		);
		$json    = $matches[3] ?? '';
		if ( '' === $json ) {
			return;
		}
		$attributes = json_decode( $json, true );
		if ( ! is_array( $attributes ) ) {
			$parts[] = array(
				'id'   => "block $block $json",
				'name' => $block,
			);
			return;
		}
		array_push( $parts, ...self::get_parts_of_data( $attributes, $block ) );
	}

	/**
	 * Returns the parts of data from JSON.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $data  The data.
	 * @param string $block The block that has it, or an empty string.
	 * @param string $path  Optional. Where the data is. Default empty.
	 * @return array[] The parts.
	 */
	private static function get_parts_of_data( $data, $block, $path = '' ) {
		$parts = array();
		foreach ( $data as $key => $value ) {
			$name = '' === $path ? (string) $key : "$path.$key";
			if ( is_array( $value ) && $value ) {
				array_push( $parts, ...self::get_parts_of_data( $value, $block, $name ) );
				continue;
			}
			// An empty list is the same as nothing.
			if ( array() !== $value ) {
				$value   = is_string( $value ) ? html_entity_decode( $value, ENT_QUOTES | ENT_HTML5 ) : wp_json_encode( $value );
				$parts[] = array(
					'id'   => "data $block $name=$value",
					'name' => self::shorten( $name ) . ( '' === $block ? '' : " ($block)" ),
				);
			}
		}
		return $parts;
	}

	/**
	 * Shortens a name from the content.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name The name.
	 * @return string At most 40 characters.
	 */
	private static function shorten( $name ) {
		return mb_substr( $name, 0, 40 );
	}
}
