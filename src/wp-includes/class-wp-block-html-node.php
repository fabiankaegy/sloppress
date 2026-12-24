<?php
/**
 * Blocks API: WP_Block_HTML_Node class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * An element or text in the HTML of a block, like in the DOM of a browser.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_HTML_Node {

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
	 * @param string                  $html        HTML of the opening tag, or of the whole node if it cannot have children.
	 * @param WP_Block_HTML_Node|null $parent_node Optional. Parent element. Default null.
	 */
	private function __construct( string $html, ?WP_Block_HTML_Node $parent_node = null ) {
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
		$root      = new self( '' );
		$current   = $root;

		while ( $processor->next_token() ) {
			// Unlike the serializer, browsers only escape quotes where they have to.
			$token = str_replace( array( '&apos;', "\u{00A0}" ), array( "'", '&nbsp;' ), $processor->serialize_token() );
			if ( '#text' === $processor->get_token_type() ) {
				$token = str_replace( '&quot;', '"', $token );
			}

			if ( $processor->is_tag_closer() ) {
				$current->closing_html = $token;
				$current               = $current->parent;
				continue;
			}

			$node = new self( $token, $current );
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
	private function get_outer_html(): string {
		return $this->html . $this->get_inner_html() . $this->closing_html;
	}
}
