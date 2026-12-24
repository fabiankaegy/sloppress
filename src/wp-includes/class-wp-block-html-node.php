<?php
/**
 * Blocks API: WP_Block_HTML_Node class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * An element or text in the HTML of a block.
 *
 * Reads block attributes from HTML with the CSS selectors in their schemas, like the block
 * editor does with the DOM.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_HTML_Node {

	/**
	 * Matches a part of a selector that applies to one element, such as `a`, `.name`, or `[name="value"]`.
	 *
	 * @since 7.3.0
	 */
	const SIMPLE_SELECTOR = '(?:\*|[a-zA-Z][\w-]*|\.[\w-]+|\[[\w-]+(?:="[^"]*")?\]|:not\(\[[\w-]+(?:="[^"]*")?\]\))';

	/**
	 * Tag name in lowercase, or null for anything that is not an element.
	 *
	 * @since 7.3.0
	 * @var string|null
	 */
	private $tag;

	/**
	 * Attributes of the element. Attributes without a value are empty strings.
	 *
	 * @since 7.3.0
	 * @var array<string, string>
	 */
	private $attributes = array();

	/**
	 * Text inside of the node, without the text of its children.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	private $text = '';

	/**
	 * HTML of the opening tag, or of the whole node if it cannot have children.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	private $html;

	/**
	 * HTML of the closing tag.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	private $closing_html = '';

	/**
	 * Parent element.
	 *
	 * @since 7.3.0
	 * @var WP_Block_HTML_Node|null
	 */
	private $parent;

	/**
	 * Child nodes.
	 *
	 * @since 7.3.0
	 * @var WP_Block_HTML_Node[]
	 */
	private $children = array();

	/**
	 * Constructor.
	 *
	 * @since 7.3.0
	 *
	 * @param string|null             $tag         Tag name in lowercase, or null for anything that is not an element.
	 * @param string                  $html        HTML of the opening tag, or of the whole node if it cannot have children.
	 * @param WP_Block_HTML_Node|null $parent_node Optional. Parent element. Default null.
	 */
	private function __construct( ?string $tag, string $html, ?WP_Block_HTML_Node $parent_node = null ) {
		$this->tag    = $tag;
		$this->html   = $html;
		$this->parent = $parent_node;
		if ( $parent_node ) {
			$parent_node->children[] = $this;
		}
	}

	/**
	 * Parses HTML like a browser does.
	 *
	 * @since 7.3.0
	 *
	 * @param string $html HTML.
	 * @return WP_Block_HTML_Node|null Body element with the HTML inside of it, or null if the HTML is not supported.
	 */
	public static function parse( string $html ): ?WP_Block_HTML_Node {
		$processor = WP_HTML_Processor::create_fragment( $html );
		$root      = new self( 'body', '' );
		$current   = $root;

		while ( $processor->next_token() ) {
			// Unlike the serializer, browsers only escape quotes where they have to.
			$token   = str_replace( array( '&apos;', "\u{00A0}" ), array( "'", '&nbsp;' ), $processor->serialize_token() );
			$is_text = '#text' === $processor->get_token_type();
			if ( $is_text ) {
				$token = str_replace( '&quot;', '"', $token );
			}

			if ( $processor->is_tag_closer() ) {
				$current->closing_html = $token;
				$current               = $current->parent;
				continue;
			}

			$is_element = '#tag' === $processor->get_token_type();
			$node       = new self( $is_element ? strtolower( $processor->get_tag() ) : null, $token, $current );
			if ( $is_text || $is_element ) {
				$node->text = $processor->get_modifiable_text();
			}
			if ( $is_element ) {
				foreach ( $processor->get_attribute_names_with_prefix( '' ) ?? array() as $name ) {
					$value                     = $processor->get_attribute( $name );
					$node->attributes[ $name ] = true === $value ? '' : $value;
				}
			}
			if ( $processor->expects_closer() ) {
				$current = $node;
			}
		}

		return null === $processor->get_last_error() ? $root : null;
	}

	/**
	 * Checks if a block can save HTML, so that the same block is read again.
	 *
	 * A browser must not move or close tags, and the HTML must not have the comments of other blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param string $html HTML.
	 * @return bool Whether the block can save it.
	 */
	public static function can_be_saved( string $html ): bool {
		if ( ( new WP_Block_Processor( $html ) )->next_delimiter() ) {
			return false;
		}
		$root = self::parse( $html );
		return $root && self::get_tags( $html ) === self::get_tags( $root->get_inner_html() );
	}

	/**
	 * Lists the opening and closing tags in HTML, in their order.
	 *
	 * @since 7.3.0
	 *
	 * @param string $html HTML.
	 * @return string[] Tags.
	 */
	private static function get_tags( string $html ): array {
		$processor = new WP_HTML_Tag_Processor( $html );
		$tags      = array();
		while ( $processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tags[] = ( $processor->is_tag_closer() ? '/' : '' ) . $processor->get_tag();
		}
		return $tags;
	}

	/**
	 * Returns the tag name.
	 *
	 * @since 7.3.0
	 *
	 * @return string|null Tag name in lowercase, or null for anything that is not an element.
	 */
	public function get_tag(): ?string {
		return $this->tag;
	}

	/**
	 * Returns an attribute of the element.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Attribute name.
	 * @return string|null Value, or null if the element does not have it.
	 */
	public function get_attribute( string $name ): ?string {
		return $this->attributes[ $name ] ?? null;
	}

	/**
	 * Returns the child nodes.
	 *
	 * @since 7.3.0
	 *
	 * @return WP_Block_HTML_Node[] Nodes.
	 */
	public function get_children(): array {
		return $this->children;
	}

	/**
	 * Checks if there are elements inside of this one with a tag that is not in a list.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $tags Tag names in lowercase.
	 * @return bool Whether there is such an element.
	 */
	public function has_other_tags( array $tags ): bool {
		foreach ( $this->children as $child ) {
			if ( ( null !== $child->tag && ! in_array( $child->tag, $tags, true ) ) || $child->has_other_tags( $tags ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Returns the HTML inside of the element, as a browser does in `innerHTML`.
	 *
	 * @since 7.3.0
	 *
	 * @return string HTML.
	 */
	public function get_inner_html(): string {
		$html = '';
		foreach ( $this->children as $child ) {
			$html .= $child->get_outer_html();
		}
		return $html;
	}

	/**
	 * Returns the HTML of the node.
	 *
	 * @since 7.3.0
	 *
	 * @return string HTML.
	 */
	public function get_outer_html(): string {
		return $this->html . $this->get_inner_html() . $this->closing_html;
	}

	/**
	 * Returns the text inside of the node.
	 *
	 * @since 7.3.0
	 *
	 * @return string Text.
	 */
	public function get_text(): string {
		$text = $this->text;
		foreach ( $this->children as $child ) {
			$text .= $child->get_text();
		}
		return $text;
	}

	/**
	 * Returns an attribute of the first element inside of this one.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Attribute name.
	 * @return string|null Value, or null without an element or attribute.
	 */
	public function get_root_attribute( string $name ): ?string {
		foreach ( $this->children as $child ) {
			if ( null !== $child->tag ) {
				return $child->attributes[ $name ] ?? null;
			}
		}
		return null;
	}

	/**
	 * Checks if an element inside of this one has an attribute with this value.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name  Attribute name.
	 * @param string $value Value.
	 * @return bool Whether there is such an element.
	 */
	public function has_attribute_value( string $name, string $value ): bool {
		foreach ( $this->children as $child ) {
			if ( ( $child->attributes[ $name ] ?? null ) === $value || $child->has_attribute_value( $name, $value ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Reads a block attribute.
	 *
	 * @since 7.3.0
	 *
	 * @throws LogicException If the source or selector is not supported.
	 *
	 * @param array $schema Attribute schema with a `source`.
	 * @return mixed Value, or null if the HTML does not have it.
	 */
	public function get_value( array $schema ) {
		$selector = $schema['selector'] ?? null;

		if ( 'query' === $schema['source'] ) {
			$values = array();
			foreach ( $this->query( $selector ) as $node ) {
				$value = array();
				foreach ( $schema['query'] as $name => $sub_schema ) {
					$value[ $name ] = $node->get_value( $sub_schema );
				}
				$values[] = $value;
			}
			return $values;
		}

		$node = null === $selector ? $this : ( $this->query( $selector )[0] ?? null );
		switch ( $schema['source'] ) {
			case 'attribute':
				$value = $node ? $node->attributes[ $schema['attribute'] ] ?? null : null;
				return 'boolean' === ( $schema['type'] ?? null ) ? null !== $value : $value;

			case 'tag':
				return $node ? $node->tag : null;

			case 'text':
				return $node ? $node->get_text() : null;

			case 'rich-text':
				$html = $node ? $node->get_inner_html() : '';
				// The editor saves the text as it was, unless there is only white space.
				return empty( $schema['__unstablePreserveWhiteSpace'] ) && '' === trim( $html, " \t\n\r\f" ) ? '' : $html;

			case 'html':
				if ( $node && isset( $schema['multiline'] ) ) {
					$html = '';
					foreach ( $node->children as $child ) {
						$html .= $child->tag === $schema['multiline'] ? $child->get_outer_html() : '';
					}
					return $html;
				}
				// Fall through.

			case 'children':
				return $node ? $node->get_inner_html() : '';
		}
		throw new LogicException( "Unsupported source {$schema['source']}." );
	}

	/**
	 * Finds the elements inside of this one that match a selector.
	 *
	 * @since 7.3.0
	 *
	 * @throws LogicException If the selector is not supported.
	 *
	 * @param string $selector CSS selector.
	 * @return WP_Block_HTML_Node[] Elements, in the order of the document.
	 */
	private function query( string $selector ): array {
		$selectors = array_map( array( self::class, 'parse_selector' ), explode( ',', $selector ) );
		return $this->find( $selectors );
	}

	/**
	 * Finds the elements inside of this one that match one of several selectors.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $selectors Selectors from `parse_selector()`.
	 * @return WP_Block_HTML_Node[] Elements, in the order of the document.
	 */
	private function find( array $selectors ): array {
		$found = array();
		foreach ( $this->children as $child ) {
			if ( null === $child->tag ) {
				continue;
			}
			foreach ( $selectors as $selector ) {
				if ( $child->matches( $selector ) ) {
					$found[] = $child;
					break;
				}
			}
			array_push( $found, ...$child->find( $selectors ) );
		}
		return $found;
	}

	/**
	 * Splits a selector without commas into its parts.
	 *
	 * @since 7.3.0
	 *
	 * @throws LogicException If the selector is not supported.
	 *
	 * @param string $selector CSS selector.
	 * @return array[] List of combinators, ` ` or `>`, each with a list of simple selectors. The last element is first.
	 */
	private static function parse_selector( string $selector ): array {
		$selector = trim( $selector );
		if ( ! preg_match( '~^' . self::SIMPLE_SELECTOR . '+(?:(?:\s*>\s*|\s+)' . self::SIMPLE_SELECTOR . '+)*$~', $selector ) ) {
			throw new LogicException( "Unsupported selector {$selector}." );
		}
		preg_match_all( '~(\s*>\s*|\s+|^)(' . self::SIMPLE_SELECTOR . '+)~', $selector, $matches, PREG_SET_ORDER );

		$parts = array();
		foreach ( $matches as list( , $combinator, $compound ) ) {
			preg_match_all( '~' . self::SIMPLE_SELECTOR . '~', $compound, $simple );
			$parts[] = array( '>' === trim( $combinator ) ? '>' : ' ', $simple[0] );
		}
		return array_reverse( $parts );
	}

	/**
	 * Checks if a selector matches the element.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $selector Selector from `parse_selector()`.
	 * @return bool Whether it matches.
	 */
	private function matches( array $selector ): bool {
		list( $combinator, $compound ) = array_shift( $selector );
		foreach ( $compound as $simple ) {
			if ( ! $this->matches_simple( $simple ) ) {
				return false;
			}
		}
		if ( ! $selector ) {
			return true;
		}
		for ( $node = $this->parent; $node; $node = '>' === $combinator ? null : $node->parent ) {
			if ( $node->matches( $selector ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Checks if a simple selector matches the element.
	 *
	 * @since 7.3.0
	 *
	 * @param string $selector Tag name, class, attribute, or negated attribute.
	 * @return bool Whether it matches.
	 */
	private function matches_simple( string $selector ): bool {
		switch ( $selector[0] ) {
			case '*':
				return true;

			case '.':
				$classes = preg_split( '~\s+~', $this->attributes['class'] ?? '' );
				return in_array( substr( $selector, 1 ), $classes, true );

			case ':':
				return ! $this->matches_simple( substr( $selector, 5, -1 ) );

			case '[':
				$parts = explode( '=', substr( $selector, 1, -1 ), 2 );
				$value = $this->attributes[ $parts[0] ] ?? null;
				return isset( $parts[1] ) ? trim( $parts[1], '"' ) === $value : null !== $value;
		}
		return strtolower( $selector ) === $this->tag;
	}
}
