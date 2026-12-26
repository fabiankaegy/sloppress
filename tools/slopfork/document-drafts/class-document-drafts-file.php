<?php
declare( strict_types = 1 );

/**
 * Reads a Word or Markdown file into the format of `core/document-get`, so that the import does not know the difference.
 *
 * It reads what something is and not how it looks: styles, numbering and structure, but no fonts and colors.
 */
final class Document_Drafts_File {

	private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
	private const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

	/** How large a part of a file can be when it is unpacked. A small file can have gigabytes in it. */
	private const MAX_SIZE = 30 * MB_IN_BYTES;

	private ZipArchive $zip;

	/** @var array<string, array{ target: string, is_link: bool }> Links and pictures, by their ID. */
	private array $relations = array();

	/** @var array<string, int> Levels of the styles that are headings. The title is 0. */
	private array $headings = array();

	/** @var array<string, bool[]> Whether each level of a list has numbers, by the ID of the list. */
	private array $lists = array();

	/** @var array[] Files, in the format of `core/document-get`, but with their `data`. */
	private array $files = array();

	private int $suggestions = 0;

	/** @var array<string, int> */
	private array $missing = array();

	private string $title = '';

	/**
	 * Reads a file.
	 *
	 * @param string $path Where it is.
	 * @param string $name Its name.
	 * @return array|WP_Error The document.
	 */
	public static function read( string $path, string $name ) {
		$extension = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( 'docx' === $extension ) {
			$document = class_exists( 'ZipArchive' ) ? ( new self() )->read_word( $path ) : null;
		} elseif ( in_array( $extension, array( 'md', 'markdown', 'txt' ), true ) ) {
			$document = filesize( $path ) < self::MAX_SIZE ? Document_Drafts_Markdown::read( file_get_contents( $path ) ) : null;
		} else {
			return new WP_Error( 'wrong_type', __( 'Choose a Word document (.docx) or a Markdown file (.md).', 'document-drafts' ) );
		}
		if ( ! $document ) {
			return new WP_Error( 'unreadable', __( 'This file can not be read. Open it in Word, and save it again as .docx.', 'document-drafts' ) );
		}
		if ( '' === $document['title'] ) {
			$document['title'] = trim( str_replace( array( '-', '_' ), ' ', pathinfo( $name, PATHINFO_FILENAME ) ) );
		}
		return $document + array(
			// The name, so that a newer version of the file is the same document.
			'id'          => sanitize_file_name( $name ),
			'url'         => '',
			'updated'     => null,
			'version'     => md5_file( $path ),
			'footnotes'   => array(),
			'files'       => array(),
			'properties'  => array(),
			'comments'    => null,
			'suggestions' => null,
			'missing'     => array(),
			'connector'   => 'file',
		);
	}

	/**
	 * Reads a Word document.
	 *
	 * @param string $path Where it is.
	 * @return array|null The document, or null if it is not one.
	 */
	private function read_word( string $path ): ?array {
		$this->zip = new ZipArchive();
		if ( true !== $this->zip->open( $path, ZipArchive::RDONLY ) ) {
			return null;
		}
		$document = $this->get_xml( 'word/document.xml' );
		$body     = $document ? self::find( $document->documentElement, 'body' ) : null;
		if ( ! $body ) {
			return null;
		}
		$this->read_relations( 'word/_rels/document.xml.rels' );
		$this->read_styles();
		$this->read_lists();
		$content = $this->get_blocks( $body );

		$footnotes = array();
		$notes     = $this->get_xml( 'word/footnotes.xml' );
		$this->read_relations( 'word/_rels/footnotes.xml.rels' );
		foreach ( $notes ? self::children( $notes->documentElement, 'footnote' ) : array() as $note ) {
			if ( ! $note->getAttributeNS( self::W, 'type' ) ) {
				$footnotes[ $note->getAttributeNS( self::W, 'id' ) ] = $this->get_blocks( $note );
			}
		}

		$comments = $this->get_xml( 'word/comments.xml' );
		$open     = array();
		foreach ( $comments ? self::children( $comments->documentElement, 'comment' ) : array() as $comment ) {
			$open[] = array(
				'id'     => $comment->getAttributeNS( self::W, 'id' ),
				'author' => $comment->getAttributeNS( self::W, 'author' ),
				'text'   => trim( $comment->textContent ),
			);
		}

		return array(
			'title'       => $this->title,
			'content'     => $content,
			'footnotes'   => $footnotes,
			'files'       => $this->files,
			'comments'    => $open,
			'suggestions' => $this->suggestions,
			'missing'     => array_map( static fn( $what, $count ) => array( 'what' => "{$count} × {$what}" ), array_keys( $this->missing ), $this->missing ),
		);
	}

	/**
	 * Returns a part of the file.
	 *
	 * @param string $name Its name.
	 * @return string|null What is in it.
	 */
	private function get_part( string $name ): ?string {
		$info = $this->zip->statName( $name );
		if ( ! $info || $info['size'] > self::MAX_SIZE ) {
			return null;
		}
		$content = $this->zip->getFromName( $name, self::MAX_SIZE );
		return false === $content ? null : $content;
	}

	private function get_xml( string $name ): ?Dom\XMLDocument {
		$xml = $this->get_part( $name );
		// A document has no DTD. One could load other files, or grow without an end.
		if ( null === $xml || str_contains( $xml, '<!DOCTYPE' ) ) {
			return null;
		}
		try {
			return Dom\XMLDocument::createFromString( $xml, LIBXML_NONET | LIBXML_NOERROR );
		} catch ( Exception $error ) {
			return null;
		}
	}

	private function read_relations( string $name ): void {
		$xml             = $this->get_xml( $name );
		$this->relations = array();
		foreach ( $xml ? $xml->documentElement->childNodes : array() as $relation ) {
			if ( $relation instanceof Dom\Element ) {
				$this->relations[ $relation->getAttribute( 'Id' ) ] = array(
					'target'  => (string) $relation->getAttribute( 'Target' ),
					'is_link' => 'External' === $relation->getAttribute( 'TargetMode' ),
				);
			}
		}
	}

	private function read_styles(): void {
		$xml = $this->get_xml( 'word/styles.xml' );
		foreach ( $xml ? self::children( $xml->documentElement, 'style' ) : array() as $style ) {
			// The ID is in the language of Word, and the name is always in English.
			$name = strtolower( self::value( $style, 'name' ) );
			$id   = (string) $style->getAttributeNS( self::W, 'styleId' );
			if ( 'title' === $name ) {
				$this->headings[ $id ] = 0;
			} elseif ( preg_match( '~^heading ([1-6])$~', $name, $matches ) ) {
				$this->headings[ $id ] = (int) $matches[1];
			}
		}
	}

	private function read_lists(): void {
		$xml = $this->get_xml( 'word/numbering.xml' );
		if ( ! $xml ) {
			return;
		}
		$kinds = array();
		foreach ( self::children( $xml->documentElement, 'abstractNum' ) as $kind ) {
			$levels = array();
			foreach ( self::children( $kind, 'lvl' ) as $level ) {
				$levels[ (int) $level->getAttributeNS( self::W, 'ilvl' ) ] = ! in_array( self::value( $level, 'numFmt' ), array( 'bullet', 'none' ), true );
			}
			$kinds[ $kind->getAttributeNS( self::W, 'abstractNumId' ) ] = $levels;
		}
		foreach ( self::children( $xml->documentElement, 'num' ) as $list ) {
			$this->lists[ $list->getAttributeNS( self::W, 'numId' ) ] = $kinds[ self::value( $list, 'abstractNumId' ) ] ?? array();
		}
	}

	/**
	 * Converts the paragraphs and tables in an element.
	 *
	 * @param Dom\Element $parent_node The element.
	 * @return string HTML.
	 */
	private function get_blocks( Dom\Element $parent_node ): string {
		$html = '';
		// The open lists, each with its tag. Items of a list are only paragraphs with a level.
		$open  = array();
		$close = static function ( int $level ) use ( &$open, &$html ): void {
			while ( count( $open ) > $level ) {
				$html .= '</li></' . array_pop( $open ) . '>';
			}
		};

		foreach ( self::children( $parent_node ) as $node ) {
			if ( 'sdt' === $node->localName ) {
				$content = self::find( $node, 'sdtContent' );
				$close( 0 );
				// A table of contents makes no sense on a page without page numbers.
				$html .= $content && 'Table of Contents' !== self::value( $node, 'docPartGallery' ) ? $this->get_blocks( $content ) : '';
			} elseif ( 'tbl' === $node->localName ) {
				$close( 0 );
				$html .= $this->get_table( $node );
			}
			if ( 'p' !== $node->localName ) {
				continue;
			}

			$properties = self::first( $node, 'pPr' );
			$style      = $properties ? self::value( $properties, 'pStyle' ) : '';
			$text       = $this->get_text( $node );
			$numbering  = $properties ? self::first( $properties, 'numPr' ) : null;
			$list       = $numbering ? self::value( $numbering, 'numId' ) : '';
			$heading    = $this->headings[ $style ] ?? null;

			if ( 0 === $heading && '' === $this->title ) {
				$this->title = trim( wp_strip_all_tags( $text ) );
			} elseif ( null !== $heading ) {
				$close( 0 );
				$html .= sprintf( '<h%1$d>%2$s</h%1$d>', max( 1, $heading ), $text );
			} elseif ( '' !== $list && '0' !== $list ) {
				$level = min( count( $open ), (int) self::value( $numbering, 'ilvl' ) );
				$tag   = empty( $this->lists[ $list ][ $level ] ) ? 'ul' : 'ol';
				$close( $level + 1 );
				if ( isset( $open[ $level ] ) && $open[ $level ] !== $tag ) {
					$close( $level );
				}
				if ( isset( $open[ $level ] ) ) {
					$html .= '</li>';
				} else {
					$html  .= "<{$tag}>";
					$open[] = $tag;
				}
				$html .= "<li>{$text}";
			} else {
				$close( 0 );
				if ( preg_match( '~caption~i', $style ) && preg_match( '~<p>(<img [^>]*>)</p>$~', $html, $image ) ) {
					$html = substr( $html, 0, -strlen( $image[0] ) ) . "<figure>{$image[1]}<figcaption>{$text}</figcaption></figure>";
					continue;
				}
				$html .= preg_match( '~quote|^block ?text$~i', $style ) ? "<blockquote><p>{$text}</p></blockquote>" : "<p>{$text}</p>";
			}
		}
		$close( 0 );
		return $html;
	}

	private function get_table( Dom\Element $table ): string {
		$rows = array();
		foreach ( self::children( $table, 'tr' ) as $row ) {
			$properties = self::first( $row, 'trPr' );
			$is_head    = $properties && self::first( $properties, 'tblHeader' );
			$cells      = array();
			$column     = 0;
			foreach ( self::children( $row, 'tc' ) as $cell ) {
				$properties = self::first( $cell, 'tcPr' );
				$merge      = $properties ? self::first( $properties, 'vMerge' ) : null;
				$colspan    = max( 1, (int) ( $properties ? self::value( $properties, 'gridSpan' ) : 1 ) );
				$above      = null;
				if ( $merge && 'restart' !== $merge->getAttributeNS( self::W, 'val' ) ) {
					// This cell belongs to the one above it.
					for ( $index = count( $rows ) - 1; $index >= 0 && null === $above; --$index ) {
						$above = isset( $rows[ $index ]['cells'][ $column ] ) ? $index : null;
					}
				}
				if ( null !== $above ) {
					++$rows[ $above ]['cells'][ $column ]['rowspan'];
				} else {
					$cells[ $column ] = array(
						'html'    => $this->get_blocks( $cell ),
						'colspan' => $colspan,
						'rowspan' => 1,
					);
				}
				$column += $colspan;
			}
			$rows[] = compact( 'is_head', 'cells' );
		}

		$sections = array(
			'thead' => '',
			'tbody' => '',
		);
		foreach ( $rows as $row ) {
			$tag  = $row['is_head'] ? 'th' : 'td';
			$html = '';
			foreach ( $row['cells'] as $cell ) {
				$html .= sprintf( '<%1$s colspan="%2$d" rowspan="%3$d">%4$s</%1$s>', $tag, $cell['colspan'], $cell['rowspan'], $cell['html'] );
			}
			$sections[ $row['is_head'] ? 'thead' : 'tbody' ] .= "<tr>{$html}</tr>";
		}
		return '<table>' . ( $sections['thead'] ? "<thead>{$sections['thead']}</thead>" : '' ) . "<tbody>{$sections['tbody']}</tbody></table>";
	}

	/**
	 * Converts the text in a paragraph or a link.
	 *
	 * @param Dom\Element $parent_node The element.
	 * @return string HTML.
	 */
	private function get_text( Dom\Element $parent_node ): string {
		$html = '';
		foreach ( self::children( $parent_node ) as $node ) {
			switch ( $node->localName ) {
				case 'r':
					$html .= $this->get_run( $node );
					break;
				case 'hyperlink':
					$relation = $this->relations[ $node->getAttributeNS( self::R, 'id' ) ] ?? null;
					$text     = $this->get_text( $node );
					$html    .= $relation && $relation['is_link'] ? sprintf( '<a href="%s">%s</a>', esc_attr( $relation['target'] ), $text ) : $text;
					break;
				case 'ins':
				case 'moveTo':
					// Nobody accepted this yet. What it takes away is still there, see `del`.
					++$this->suggestions;
					break;
				case 'del':
				case 'moveFrom':
					++$this->suggestions;
					$html .= $this->get_text( $node );
					break;
				case 'smartTag':
				case 'fldSimple':
					$html .= $this->get_text( $node );
					break;
				case 'sdt':
					$content = self::first( $node, 'sdtContent' );
					$html   .= $content ? $this->get_text( $content ) : '';
			}
		}
		// Word divides a text into many parts for its own reasons.
		return preg_replace( '~</(strong|em|s|u|sup|sub)><\1>~', '', $html );
	}

	private function get_run( Dom\Element $run ): string {
		$html = '';
		foreach ( self::children( $run ) as $node ) {
			switch ( $node->localName ) {
				case 't':
				case 'delText':
					$html .= esc_html( $node->textContent );
					break;
				case 'tab':
					$html .= ' ';
					break;
				case 'noBreakHyphen':
					$html .= '-';
					break;
				case 'br':
				case 'cr':
					$html .= 'page' === $node->getAttributeNS( self::W, 'type' ) ? '' : '<br>';
					break;
				case 'footnoteReference':
					$html .= sprintf( '<sup data-footnote="%s"></sup>', esc_attr( $node->getAttributeNS( self::W, 'id' ) ) );
					break;
				case 'drawing':
				case 'pict':
				case 'object':
					$html .= $this->get_image( $node );
					break;
				case 'AlternateContent':
					$this->add_missing( __( 'text box or drawing', 'document-drafts' ) );
			}
		}

		$properties = self::first( $run, 'rPr' );
		if ( ! $properties || '' === trim( $html ) ) {
			return $html;
		}
		$is_on = static function ( string $name ) use ( $properties ): bool {
			$node = self::first( $properties, $name );
			return $node && ! in_array( $node->getAttributeNS( self::W, 'val' ), array( '0', 'false', 'none' ), true );
		};
		$tags  = array_filter(
			array(
				'strong' => $is_on( 'b' ),
				'em'     => $is_on( 'i' ),
				's'      => $is_on( 'strike' ),
				// Links are underlined anyway.
				'u'      => $is_on( 'u' ) && 'hyperlink' !== $run->parentNode->localName,
				'sup'    => 'superscript' === self::value( $properties, 'vertAlign' ) && ! str_contains( $html, 'data-footnote' ),
				'sub'    => 'subscript' === self::value( $properties, 'vertAlign' ),
			)
		);
		foreach ( array_keys( $tags ) as $tag ) {
			$html = "<{$tag}>{$html}</{$tag}>";
		}
		return $html;
	}

	private function get_image( Dom\Element $node ): string {
		$image    = $node->getElementsByTagNameNS( '*', 'blip' )->item( 0 );
		$relation = $image ? $this->relations[ $image->getAttributeNS( self::R, 'embed' ) ] ?? null : null;
		$data     = $relation && ! $relation['is_link'] ? $this->get_part( 'word/' . ltrim( $relation['target'], '/' ) ) : null;
		if ( null === $data ) {
			$this->add_missing( __( 'drawing', 'document-drafts' ) );
			return '';
		}
		$id                 = md5( $data );
		$this->files[ $id ] = array(
			'id'   => $id,
			'name' => wp_basename( $relation['target'] ),
			'data' => $data,
		);
		$alt                = $node->getElementsByTagNameNS( '*', 'docPr' )->item( 0 )?->getAttribute( 'descr' );
		return sprintf( '<img data-file="%s" alt="%s">', $id, esc_attr( (string) $alt ) );
	}

	private function add_missing( string $what ): void {
		$this->missing[ $what ] = ( $this->missing[ $what ] ?? 0 ) + 1;
	}

	/** @return Dom\Element[] */
	private static function children( Dom\Element $node, ?string $name = null ): array {
		return array_filter( iterator_to_array( $node->childNodes ), static fn( $child ) => $child instanceof Dom\Element && ( null === $name || $name === $child->localName ) );
	}

	private static function first( Dom\Element $node, string $name ): ?Dom\Element {
		return array_find( self::children( $node ), static fn( $child ) => $name === $child->localName );
	}

	private static function find( Dom\Element $node, string $name ): ?Dom\Element {
		return $node->getElementsByTagNameNS( self::W, $name )->item( 0 );
	}

	private static function value( Dom\Element $node, string $name ): string {
		return (string) self::find( $node, $name )?->getAttributeNS( self::W, 'val' );
	}
}
