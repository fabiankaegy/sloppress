<?php
declare( strict_types = 1 );

/**
 * Turns the HTML of a document into blocks.
 *
 * The HTML says what something is and not how it looks, see `core/document-get`. Pasting is different: it has to
 * repair the HTML of the clipboard first, and runs in the browser. For the same HTML, both make the same blocks.
 *
 * Only elements and attributes that are named here get into a block, so the HTML does not have to be safe.
 */
final class Document_Drafts_Converter {

	/**
	 * Elements inside of a text, and what they are in a block.
	 */
	private const INLINE = array(
		'a'      => 'a',
		'b'      => 'strong',
		'br'     => 'br',
		'code'   => 'code',
		'del'    => 's',
		'em'     => 'em',
		'i'      => 'em',
		's'      => 's',
		'span'   => '',
		'strong' => 'strong',
		'sub'    => 'sub',
		'sup'    => 'sup',
		'u'      => 'u',
	);

	/**
	 * What a link in a document can lead to.
	 */
	private const PROTOCOLS = array( 'http', 'https', 'mailto', 'tel' );

	/**
	 * Title of the document.
	 */
	private string $title;

	/**
	 * Title of the document in the last version. People often change it, and not the first line, or the other way round.
	 */
	private string $last_title;

	/**
	 * HTML of the footnotes, by their ID in the document.
	 *
	 * @var array<string, string>
	 */
	private array $footnotes;

	/**
	 * Returns the image block attributes for a file of the document.
	 *
	 * @var callable( string, string ): array<string, mixed>
	 */
	private $get_image;

	/**
	 * Returns the address that a link should have.
	 *
	 * @var callable( string ): string
	 */
	private $get_link;

	/**
	 * How many levels the headings move down.
	 */
	private int $heading_shift = 0;

	/**
	 * Footnotes that the text refers to, in this order: the ID in the document and the one in the post.
	 *
	 * @var array<string, string>
	 */
	private array $used_footnotes = array();

	/**
	 * IDs that footnotes have in the post already, by the one in the document.
	 *
	 * @var array<string, string>
	 */
	private array $note_ids;

	/**
	 * How often something became something simpler, by name.
	 *
	 * @var array<string, int>
	 */
	private array $changes = array();

	/**
	 * Images that were found inside of a text, and go below it.
	 *
	 * @var array[]
	 */
	private array $images = array();

	/**
	 * Constructor.
	 *
	 * @param array    $document  The document, in the format of `core/document-get`.
	 * @param callable $get_image Gets the ID of a file and its alternative text. Returns the attributes of its image block.
	 * @param callable $get_link  Gets the address of a link. Returns the one that it should have.
	 * @param string[] $note_ids  Optional. IDs that footnotes have in the post already, by the one in the document. Default none.
	 */
	public function __construct( array $document, callable $get_image, callable $get_link, array $note_ids = array() ) {
		$this->title      = $document['title'];
		$this->last_title = $document['last_title'] ?? $document['title'];
		$this->footnotes = array_map( 'strval', (array) ( $document['footnotes'] ?? array() ) );
		$this->get_image = $get_image;
		$this->get_link  = $get_link;
		$this->note_ids  = $note_ids;
	}

	/**
	 * Converts HTML.
	 *
	 * @param string $html HTML of the document.
	 * @return array {
	 *     The result.
	 *
	 *     @type array[]            $blocks    List of blocks, in the format of `WP_Block_Markup::create()`.
	 *     @type array[]            $footnotes List of footnotes, in the format of the `footnotes` meta.
	 *     @type string[]           $note_ids  IDs of the footnotes in the post, by the one in the document.
	 *     @type array<string, int> $changes   How often something became something simpler: `columns`, `todos`,
	 *                                         `moved_images`, `languages`.
	 *     @type bool               $has_title Whether the document started with its title, which is not in the blocks.
	 * }
	 */
	public function convert( string $html ): array {
		$nodes     = self::get_children( self::parse( $html ) );
		$has_title = false;
		foreach ( $nodes as $index => $node ) {
			if ( '' === self::get_plain_text( $node ) && ! self::find_first( $node, array( 'img', 'hr', 'table' ) ) ) {
				continue;
			}
			// Many documents have their title as the first line, too.
			if ( in_array( self::get_tag( $node ), array( 'h1', 'h2' ), true ) && in_array( self::normalize( self::get_plain_text( $node ) ), array( self::normalize( $this->title ), self::normalize( $this->last_title ) ), true ) ) {
				unset( $nodes[ $index ] );
				$has_title = true;
			}
			break;
		}

		foreach ( $nodes as $node ) {
			if ( 'h1' === self::get_tag( $node ) || self::find_first( $node, array( 'h1' ) ) ) {
				// The title of the post is the only heading of this level.
				$this->heading_shift = 1;
				break;
			}
		}

		$blocks    = $this->get_blocks( $nodes );
		$footnotes = array();
		foreach ( $this->used_footnotes as $id => $new_id ) {
			$footnotes[] = array(
				'content' => $this->get_text_of( self::parse( $this->footnotes[ $id ] ) ),
				'id'      => $new_id,
			);
		}

		return array(
			'blocks'    => $blocks,
			'footnotes' => $footnotes,
			'note_ids'  => $this->used_footnotes,
			'changes'   => $this->changes,
			'has_title' => $has_title,
		);
	}

	/**
	 * Reads HTML as a browser does, which also repairs elements that are closed in the wrong order.
	 *
	 * @param string $html HTML.
	 * @return Dom\Node The body.
	 */
	private static function parse( string $html ): Dom\Node {
		return Dom\HTMLDocument::createFromString( "<!DOCTYPE html><body>{$html}", LIBXML_NOERROR, 'UTF-8' )->body;
	}

	/**
	 * Returns the elements and texts in a node.
	 *
	 * @param Dom\Node $node The node.
	 * @return Dom\Node[] The nodes.
	 */
	private static function get_children( Dom\Node $node ): array {
		return array_filter( iterator_to_array( $node->childNodes ), static fn( $child ) => $child instanceof Dom\Element || $child instanceof Dom\Text );
	}

	/**
	 * Returns the tag name of a node.
	 *
	 * @param Dom\Node $node The node.
	 * @return string|null Tag name in lowercase, or null for a text.
	 */
	private static function get_tag( Dom\Node $node ): ?string {
		return $node instanceof Dom\Element ? strtolower( $node->localName ) : null;
	}

	/**
	 * Converts nodes next to each other.
	 *
	 * @param Dom\Node[] $nodes The nodes.
	 * @return array[] List of blocks.
	 */
	private function get_blocks( array $nodes ): array {
		$blocks = array();
		$text   = array();
		foreach ( $nodes as $node ) {
			$tag = self::get_tag( $node );
			if ( ( null === $tag || isset( self::INLINE[ $tag ] ) ) && ! self::has_blocks( $node ) ) {
				$text[] = $node;
				continue;
			}
			array_push( $blocks, ...$this->get_paragraphs( $text ), ...$this->get_blocks_of_element( $node ) );
			$text = array();
		}
		array_push( $blocks, ...$this->get_paragraphs( $text ) );
		return $blocks;
	}

	/**
	 * Converts an element that is not part of a text.
	 *
	 * @param Dom\Node $node The element.
	 * @return array[] List of blocks.
	 */
	private function get_blocks_of_element( Dom\Node $node ): array {
		$tag      = self::get_tag( $node );
		$children = self::get_children( $node );

		switch ( $tag ) {
			case 'p':
				return self::has_blocks( $node, false ) ? $this->get_blocks( $children ) : $this->get_paragraphs( $children );

			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				// All of a heading in bold is only about the look of the document.
				$content = preg_replace( '~^<strong>((?:(?!</?strong>).)*)</strong>$~s', '$1', $this->get_text( $children ) );
				$level   = min( 6, (int) $tag[1] + $this->heading_shift );
				$heading = '' === $content ? array() : array( self::block( 'core/heading', compact( 'content', 'level' ) ) );
				return array_merge( $heading, $this->take_images() );

			case 'ul':
			case 'ol':
				return $this->get_list( $node );

			case 'blockquote':
				$blocks = $this->get_blocks( $children );
				return $blocks ? array( self::block( 'core/quote', array(), $blocks ) ) : array();

			case 'pre':
				if ( self::find_first( $node, array( 'code' ) )?->getAttribute( 'data-language' ) ) {
					$this->count( 'languages' );
				}
				$content = esc_html( trim( $node->textContent, "\r\n" ) );
				return '' === trim( $content ) ? array() : array( self::block( 'core/code', compact( 'content' ) ) );

			case 'hr':
				return array( self::block( 'core/separator' ) );

			case 'img':
				$this->add_image( $node );
				return $this->take_images();

			case 'figure':
				return $this->get_figure( $node );

			case 'table':
				return $this->get_table( $node );

			case 'details':
				$summary = '';
				foreach ( $children as $index => $child ) {
					if ( 'summary' === self::get_tag( $child ) ) {
						$summary = $this->get_text( self::get_children( $child ) );
						unset( $children[ $index ] );
						break;
					}
				}
				$blocks = array_merge( $this->take_images(), $this->get_blocks( $children ) );
				return array( self::block( 'core/details', compact( 'summary' ), $blocks ? $blocks : array( self::block( 'core/paragraph' ) ) ) );

			case 'aside':
				$blocks = $this->get_blocks( $children );
				return $blocks ? array( $this->get_callout( $blocks ) ) : array();
		}

		if ( null !== $node->getAttribute( 'data-columns' ) ) {
			$this->count( 'columns' );
		}
		return $this->get_blocks( $children );
	}

	/**
	 * Converts the parts of a text to a paragraph, and the images in it to blocks.
	 *
	 * @param Dom\Node[] $nodes The parts.
	 * @return array[] List of blocks.
	 */
	private function get_paragraphs( array $nodes ): array {
		$blocks = array();
		$text   = array();
		$add    = function () use ( &$blocks, &$text ): void {
			$content = $this->get_text( $text );
			if ( '' !== $content ) {
				$blocks[] = self::block( 'core/paragraph', compact( 'content' ) );
			}
			array_push( $blocks, ...$this->take_images() );
			$text = array();
		};
		foreach ( $nodes as $node ) {
			$text[] = $node;
			if ( 'img' === self::get_tag( $node ) || self::find_first( $node, array( 'img' ) ) ) {
				$add();
			}
		}
		$add();
		return $blocks;
	}

	/**
	 * Converts a list.
	 *
	 * An item can only have text and more lists. What else is in one ends the list, which goes on after that with the
	 * next number, so that a picture stays at its step.
	 *
	 * @param Dom\Node $node The list.
	 * @return array[] List of blocks.
	 */
	private function get_list( Dom\Node $node ): array {
		$ordered = 'ol' === self::get_tag( $node );
		$number  = max( 1, (int) ( $node->getAttribute( 'start' ) ?? 1 ) );
		$first   = $number;
		$blocks  = array();
		$items   = array();
		$add     = static function () use ( &$blocks, &$items, &$first, $ordered ): void {
			if ( $items ) {
				$attributes = $ordered ? array( 'ordered' => true ) + ( $first > 1 ? array( 'start' => $first ) : array() ) : array();
				$blocks[]   = self::block( 'core/list', $attributes, $items );
				$items      = array();
			}
		};

		foreach ( self::get_children( $node ) as $child ) {
			$tag = self::get_tag( $child );
			if ( 'li' !== $tag ) {
				// Some services put a list right into another one, and not into its item.
				if ( in_array( $tag, array( 'ul', 'ol' ), true ) && $items ) {
					foreach ( $this->get_list( $child ) as $block ) {
						$items[ array_key_last( $items ) ]['innerBlocks'][] = $block;
					}
				}
				continue;
			}

			list( $item, $others ) = $this->get_list_item( $child );
			if ( null !== $child->getAttribute( 'data-checked' ) ) {
				$this->count( 'todos' );
			}
			if ( $item ) {
				$items[] = $item;
				++$number;
			}
			if ( $others ) {
				$add();
				array_push( $blocks, ...$others );
				$first = $number;
			}
		}
		$add();
		return $blocks;
	}

	/**
	 * Converts an item of a list.
	 *
	 * @param Dom\Node $node The item.
	 * @return array{ 0: array|null, 1: array[] } The item, and the blocks that can not be in it.
	 */
	private function get_list_item( Dom\Node $node ): array {
		$content = '';
		$lists   = array();
		$others  = array();
		foreach ( $this->get_blocks( self::get_children( $node ) ) as $block ) {
			if ( 'core/list' === $block['name'] ) {
				$lists[] = $block;
			} elseif ( in_array( $block['name'], array( 'core/paragraph', 'core/heading' ), true ) && ! $others ) {
				$content .= ( '' === $content ? '' : '<br>' ) . $block['attributes']['content'];
			} else {
				$others[] = $block;
			}
		}
		$is_empty = '' === $content && ! $lists;
		return array( $is_empty ? null : self::block( 'core/list-item', compact( 'content' ), $lists ), $others );
	}

	/**
	 * Converts a picture or an embed.
	 *
	 * @param Dom\Node $node The figure.
	 * @return array[] List of blocks.
	 */
	private function get_figure( Dom\Node $node ): array {
		$children = self::get_children( $node );
		$caption  = '';
		foreach ( $children as $index => $child ) {
			if ( 'figcaption' === self::get_tag( $child ) ) {
				$caption = $this->get_text( self::get_children( $child ) );
				unset( $children[ $index ] );
			}
		}

		$url = $node->getAttribute( 'data-embed' );
		if ( null !== $url ) {
			$url = esc_url_raw( $url, array( 'http', 'https' ) );
			return '' === $url ? array() : array( self::block( 'core/embed', array( 'url' => $url ) + ( '' === $caption ? array() : compact( 'caption' ) ) ) );
		}

		$blocks = $this->get_blocks( $children );
		if ( '' === $caption ) {
			return $blocks;
		}
		$last = array_key_last( $blocks );
		if ( null !== $last && in_array( $blocks[ $last ]['name'], array( 'core/image', 'core/table' ), true ) ) {
			$blocks[ $last ]['attributes']['caption'] = $caption;
		} else {
			$blocks[] = self::block( 'core/paragraph', array( 'content' => $caption ) );
		}
		return $blocks;
	}

	/**
	 * Converts a table.
	 *
	 * @param Dom\Node $node The table.
	 * @return array[] The table, and the pictures that were in it.
	 */
	private function get_table( Dom\Node $node ): array {
		$sections = array(
			'head' => array(),
			'body' => array(),
			'foot' => array(),
		);
		$names    = array(
			'thead' => 'head',
			'tbody' => 'body',
			'tfoot' => 'foot',
		);
		$caption  = '';
		foreach ( self::get_children( $node ) as $section ) {
			$tag = self::get_tag( $section );
			if ( 'caption' === $tag ) {
				$caption = $this->get_text_of( $section );
			}
			foreach ( isset( $names[ $tag ] ) ? self::get_children( $section ) : array() as $row ) {
				$cells = array();
				foreach ( self::get_children( $row ) as $cell ) {
					if ( ! in_array( self::get_tag( $cell ), array( 'td', 'th' ), true ) ) {
						continue;
					}
					$attributes = array(
						'content' => $this->get_text_of( $cell ),
						'tag'     => self::get_tag( $cell ),
					);
					foreach ( array( 'colspan', 'rowspan' ) as $name ) {
						$value = (int) $cell->getAttribute( $name );
						if ( $value > 1 ) {
							$attributes[ $name ] = (string) $value;
						}
					}
					$cells[] = $attributes;
				}
				if ( $cells ) {
					$sections[ $names[ $tag ] ][] = array( 'cells' => $cells );
				}
			}
		}

		$images = $this->take_images();
		if ( $images ) {
			$this->count( 'moved_images', count( $images ) );
		}
		$sections = array_filter( $sections );
		if ( ! $sections ) {
			return $images;
		}
		$attributes = $sections + ( '' === $caption ? array() : compact( 'caption' ) );
		return array_merge( array( self::block( 'core/table', $attributes ) ), $images );
	}

	/**
	 * Returns the group for a callout.
	 *
	 * @param array[] $blocks The blocks in it.
	 * @return array The block.
	 */
	private function get_callout( array $blocks ): array {
		$space = 'var:preset|spacing|40';
		return self::block(
			'core/group',
			array(
				'metadata' => array( 'name' => __( 'Callout', 'document-drafts' ) ),
				'style'    => array(
					'border'  => array( 'width' => '1px' ),
					'spacing' => array( 'padding' => array_fill_keys( array( 'top', 'right', 'bottom', 'left' ), $space ) ),
				),
				'layout'   => array( 'type' => 'constrained' ),
			),
			$blocks
		);
	}

	/**
	 * Converts everything in an element to one text, such as a cell of a table. Each block in it is a line.
	 *
	 * @param Dom\Node $node The element.
	 * @return string HTML.
	 */
	private function get_text_of( Dom\Node $node ): string {
		$lines = array();
		$text  = array();
		foreach ( self::get_children( $node ) as $child ) {
			if ( null === self::get_tag( $child ) || ! self::has_blocks( $child ) ) {
				$text[] = $child;
				continue;
			}
			array_push( $lines, $this->get_text( $text ), $this->get_text_of( $child ) );
			$text = array();
		}
		$lines[] = $this->get_text( $text );
		$html    = implode( '<br>', array_filter( $lines, static fn( string $line ): bool => '' !== $line ) );
		return 'li' === self::get_tag( $node ) && '' !== $html ? "• {$html}" : $html;
	}

	/**
	 * Converts parts of a text to the HTML of a block. Keeps the images for take_images().
	 *
	 * @param Dom\Node[] $nodes The parts.
	 * @return string HTML.
	 */
	private function get_text( array $nodes ): string {
		$html = $this->get_inline_html( $nodes );
		$html = preg_replace( '~[ \t\r\n\x{00A0}]+~u', ' ', $html );
		// Spaces and line breaks at the start and the end are only about the look of the document.
		return preg_replace( '~^(?: |<br>)+|(?: |<br>)+$~', '', $html );
	}

	/**
	 * Converts parts of a text to HTML with only the elements that a text can have.
	 *
	 * @param Dom\Node[] $nodes The parts.
	 * @return string HTML.
	 */
	private function get_inline_html( array $nodes ): string {
		$html = '';
		foreach ( $nodes as $node ) {
			$tag = self::get_tag( $node );
			if ( null === $tag ) {
				$html .= htmlspecialchars( $node->textContent, ENT_NOQUOTES, 'UTF-8' );
				continue;
			}
			if ( 'img' === $tag ) {
				$this->add_image( $node );
				continue;
			}
			if ( 'br' === $tag ) {
				$html .= '<br>';
				continue;
			}
			$footnote = $node->getAttribute( 'data-footnote' );
			if ( null !== $footnote ) {
				$html .= $this->get_footnote( $footnote );
				continue;
			}

			$content = $this->get_inline_html( self::get_children( $node ) );
			$new_tag = self::INLINE[ $tag ] ?? '';
			if ( '' === $new_tag || '' === trim( $content ) ) {
				$html .= $content;
			} elseif ( 'a' === $new_tag ) {
				$url   = self::get_url( (string) $node->getAttribute( 'href' ) );
				$url   = '' === $url ? '' : ( $this->get_link )( $url );
				$html .= '' === $url ? $content : sprintf( '<a href="%s">%s</a>', esc_url( $url, self::PROTOCOLS ), $content );
			} elseif ( 'u' === $new_tag ) {
				// The format of the editor.
				$html .= "<span style=\"text-decoration: underline;\">{$content}</span>";
			} else {
				$html .= "<{$new_tag}>{$content}</{$new_tag}>";
			}
		}
		return $html;
	}

	/**
	 * Returns the address of a link that visitors can use.
	 *
	 * @param string $url Address in the document.
	 * @return string Address, or an empty string, for example for a link to a heading of the document.
	 */
	private static function get_url( string $url ): string {
		$url = trim( $url );
		return preg_match( '~^(?:' . implode( '|', self::PROTOCOLS ) . '):~i', $url ) ? esc_url_raw( $url, self::PROTOCOLS ) : '';
	}

	/**
	 * Returns the mark of a footnote.
	 *
	 * @param string $id ID in the document.
	 * @return string HTML.
	 */
	private function get_footnote( string $id ): string {
		if ( ! isset( $this->footnotes[ $id ] ) ) {
			return '';
		}
		$is_first                    = ! isset( $this->used_footnotes[ $id ] );
		$new_id                      = $this->used_footnotes[ $id ] ?? $this->note_ids[ $id ] ?? wp_generate_uuid4();
		$this->used_footnotes[ $id ] = $new_id;

		$number = array_search( $id, array_map( 'strval', array_keys( $this->used_footnotes ) ), true ) + 1;
		// The way back leads to the first mark.
		$own_id = $is_first ? " id=\"{$new_id}-link\"" : '';
		return "<sup data-fn=\"{$new_id}\" class=\"fn\"><a href=\"#{$new_id}\"{$own_id}>{$number}</a></sup>";
	}

	/**
	 * Remembers an image that is in a text.
	 *
	 * @param Dom\Node $node The image.
	 */
	private function add_image( Dom\Node $node ): void {
		$id = $node->getAttribute( 'data-file' );
		if ( null !== $id && '' !== $id ) {
			$this->images[] = self::block( 'core/image', ( $this->get_image )( $id, trim( (string) $node->getAttribute( 'alt' ) ) ) );
		}
	}

	/**
	 * Returns the images that were in the last text.
	 *
	 * @return array[] List of blocks.
	 */
	private function take_images(): array {
		$images       = $this->images;
		$this->images = array();
		return $images;
	}

	/**
	 * Counts something that became something simpler.
	 *
	 * @param string $name   Name.
	 * @param int    $number Optional. How many. Default 1.
	 */
	private function count( string $name, int $number = 1 ): void {
		$this->changes[ $name ] = ( $this->changes[ $name ] ?? 0 ) + $number;
	}

	/**
	 * Checks if there is anything that can not be part of a text.
	 *
	 * @param Dom\Node $node        The node.
	 * @param bool               $with_itself Optional. Whether the node itself counts. Default true.
	 * @return bool Whether there is.
	 */
	private static function has_blocks( Dom\Node $node, bool $with_itself = true ): bool {
		$inline = array_merge( array_keys( self::INLINE ), array( 'img' ) );
		return ( $with_itself && null !== self::get_tag( $node ) && ! in_array( self::get_tag( $node ), $inline, true ) ) || array_any( self::get_children( $node ), static fn( $child ) => self::has_blocks( $child ) );
	}

	/**
	 * Finds the first element with one of these tags inside of a node.
	 *
	 * @param Dom\Node $node The node.
	 * @param string[]           $tags Tag names in lowercase.
	 * @return Dom\Node|null The element.
	 */
	private static function find_first( Dom\Node $node, array $tags ): ?Dom\Node {
		if ( in_array( self::get_tag( $node ), $tags, true ) ) {
			return $node;
		}
		foreach ( self::get_children( $node ) as $child ) {
			$found = self::find_first( $child, $tags );
			if ( $found ) {
				return $found;
			}
		}
		return null;
	}

	/**
	 * Returns the text of a node.
	 *
	 * @param Dom\Node $node The node.
	 * @return string Text.
	 */
	private static function get_plain_text( Dom\Node $node ): string {
		return trim( $node->textContent, " \t\r\n\u{00A0}" );
	}

	/**
	 * Prepares a text to compare it with another one.
	 *
	 * @param string $text Text.
	 * @return string Text in lowercase, with single spaces.
	 */
	private static function normalize( string $text ): string {
		return mb_strtolower( trim( preg_replace( '~[\s\x{00A0}]+~u', ' ', $text ) ) );
	}

	/**
	 * Returns a block in the format of `WP_Block_Markup::create()`.
	 *
	 * @param string  $name         Name.
	 * @param array   $attributes   Optional. Attributes. Default empty array.
	 * @param array[] $inner_blocks Optional. Blocks inside of it. Default empty array.
	 * @return array Block.
	 */
	private static function block( string $name, array $attributes = array(), array $inner_blocks = array() ): array {
		return array(
			'name'        => $name,
			'attributes'  => $attributes,
			'innerBlocks' => $inner_blocks,
		);
	}
}
