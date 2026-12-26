<?php
declare( strict_types = 1 );

/**
 * Reads the Markdown that people and exports of other services write: headings, lists, tables, quotes, code, footnotes
 * and the properties at the top. It is not a complete CommonMark parser.
 */
final class Document_Drafts_Markdown {

	/** @var array<string, string> */
	private array $footnotes = array();

	private int $images = 0;

	/**
	 * Reads a text.
	 *
	 * @param string $text Markdown.
	 * @return array Parts of the format of `core/document-get`.
	 */
	public static function read( string $text ): array {
		$reader     = new self();
		$text       = str_replace( array( "\r\n", "\r", "\t" ), array( "\n", "\n", '    ' ), preg_replace( '~^\x{FEFF}~u', '', wp_check_invalid_utf8( $text, true ) ) );
		$title      = '';
		$properties = array();
		if ( preg_match( '~^---\n(.*?)\n---\n~s', $text, $matches ) ) {
			$text = substr( $text, strlen( $matches[0] ) );
			foreach ( explode( "\n", $matches[1] ) as $line ) {
				list( $name, $value ) = array_map( 'trim', explode( ':', $line, 2 ) + array( 1 => '' ) );
				$value                = trim( $value, '"\'' );
				if ( 'title' === strtolower( $name ) ) {
					$title = $value;
				} elseif ( '' !== $value ) {
					$is_list      = preg_match( '~^\[(.*)\]$~', $value, $list );
					$properties[] = array(
						'name'  => $name,
						'type'  => $is_list ? 'list' : 'text',
						'value' => $is_list ? array_map( static fn( $item ) => trim( $item, " \"'" ), explode( ',', $list[1] ) ) : $value,
					);
				}
			}
		}
		$text = preg_replace_callback(
			'~^\[\^([^\]]+)\]:[ ]*(.+(?:\n {2,}.+)*)\n?~m',
			static function ( $matches ) use ( $reader ) {
				$reader->footnotes[ $matches[1] ] = $reader->get_text( preg_replace( '~\n +~', ' ', $matches[2] ) );
				return '';
			},
			$text
		);

		$html = $reader->get_blocks( explode( "\n", $text ) );
		if ( '' === $title && preg_match( '~^\s*<h1>(.*?)</h1>~', $html, $matches ) ) {
			$title = html_entity_decode( wp_strip_all_tags( $matches[1] ) );
		}
		return array(
			'title'      => $title,
			'content'    => $html,
			'footnotes'  => $reader->footnotes,
			'properties' => $properties,
			'missing'    => $reader->images ? array( array( 'what' => sprintf( /* translators: %d: Number of pictures. */ _n( '%d picture, because a Markdown file only has its address', '%d pictures, because a Markdown file only has their addresses', $reader->images, 'document-drafts' ), $reader->images ) ) ) : array(),
		);
	}

	/**
	 * Converts lines.
	 *
	 * @param string[] $lines Lines.
	 * @return string HTML.
	 */
	private function get_blocks( array $lines ): string {
		$html      = '';
		$paragraph = array();
		$end       = function () use ( &$html, &$paragraph ): void {
			if ( $paragraph ) {
				$html     .= '<p>' . $this->get_text( implode( "\n", $paragraph ) ) . '</p>';
				$paragraph = array();
			}
		};
		// Takes all lines from here on that match.
		$take = static function ( string $pattern, int &$index ) use ( $lines ): array {
			$found = array();
			for ( ; $index < count( $lines ) && preg_match( $pattern, $lines[ $index ] ); ++$index ) {
				$found[] = $lines[ $index ];
			}
			--$index;
			return $found;
		};

		for ( $index = 0; $index < count( $lines ); ++$index ) {
			$line = $lines[ $index ];
			if ( '' === trim( $line ) ) {
				$end();
			} elseif ( preg_match( '~^ {0,3}(`{3,}|\~{3,})\s*([\w+-]*)~', $line, $matches ) ) {
				$end();
				$code = array();
				for ( ++$index; $index < count( $lines ) && ! str_starts_with( ltrim( $lines[ $index ] ), $matches[1] ); ++$index ) {
					$code[] = $lines[ $index ];
				}
				$html .= sprintf( '<pre><code data-language="%s">%s</code></pre>', esc_attr( $matches[2] ), esc_html( implode( "\n", $code ) ) );
			} elseif ( preg_match( '~^ {0,3}(#{1,6})\s+(.+?)\s*#*$~', $line, $matches ) ) {
				$end();
				$html .= sprintf( '<h%1$d>%2$s</h%1$d>', strlen( $matches[1] ), $this->get_text( $matches[2] ) );
			} elseif ( preg_match( '~^ {0,3}([-*_])(?: *\1){2,} *$~', $line ) ) {
				$end();
				$html .= '<hr>';
			} elseif ( preg_match( '~^ {0,3}>~', $line ) ) {
				$end();
				$quote = preg_replace( '~^ {0,3}> ?~', '', $take( '~^ {0,3}>~', $index ) );
				$html .= '<blockquote>' . $this->get_blocks( $quote ) . '</blockquote>';
			} elseif ( str_contains( $line, '|' ) && preg_match( '~^ *\|?(?: *:?-{2,}:? *\|)+ *(?::?-{2,}:? *)?$~', $lines[ $index + 1 ] ?? '' ) ) {
				$end();
				$html .= $this->get_table( $take( '~\|~', $index ) );
			} elseif ( ! $paragraph && preg_match( '~^( {0,3})([-*+]|\d+[.)]) +~', $line ) ) {
				$html .= $this->get_list( $lines, $index );
			} elseif ( $paragraph && preg_match( '~^ {0,3}([-*+]|1[.)]) +\S~', $line ) ) {
				$end();
				$html .= $this->get_list( $lines, $index );
			} else {
				$paragraph[] = $line;
			}
		}
		$end();
		return $html;
	}

	private function get_list( array $lines, int &$index ): string {
		preg_match( '~^( *)([-*+]|(\d+)[.)]) +~', $lines[ $index ], $first );
		$is_ordered = isset( $first[3] );
		$items      = array();
		for ( ; $index < count( $lines ); ++$index ) {
			$line = $lines[ $index ];
			if ( preg_match( '~^( *)([-*+]|\d+[.)])( +)(.*)~', $line, $matches ) && strlen( $matches[1] ) < strlen( $first[0] ) ) {
				if ( $is_ordered !== is_numeric( $matches[2][0] ) ) {
					break;
				}
				$items[] = array( $matches[4] );
				$indent  = strlen( $matches[1] . $matches[2] . $matches[3] );
			} elseif ( '' === trim( $line ) ) {
				// The list goes on when the next line belongs to it.
				if ( ! preg_match( '~^(?: {2,}\S| *(?:[-*+]|\d+[.)]) )~', $lines[ $index + 1 ] ?? '' ) ) {
					break;
				}
				$items[ array_key_last( $items ) ][] = '';
			} elseif ( str_starts_with( $line, '  ' ) ) {
				$items[ array_key_last( $items ) ][] = preg_replace( "~^ {0,{$indent}}~", '', $line );
			} elseif ( '' === end( $items[ array_key_last( $items ) ] ) ) {
				break;
			} else {
				$items[ array_key_last( $items ) ][] = $line;
			}
		}
		--$index;

		$html = '';
		foreach ( $items as $item ) {
			$checked = '';
			if ( preg_match( '~^\[([ xX])\] ~', $item[0], $matches ) ) {
				$checked = sprintf( ' data-checked="%s"', ' ' === $matches[1] ? 'false' : 'true' );
				$item[0] = substr( $item[0], 4 );
			}
			$html .= "<li{$checked}>" . $this->get_blocks( $item ) . '</li>';
		}
		return $is_ordered ? sprintf( '<ol start="%d">%s</ol>', $first[3], $html ) : "<ul>{$html}</ul>";
	}

	private function get_table( array $rows ): string {
		$html = array();
		foreach ( $rows as $index => $row ) {
			if ( 1 === $index ) {
				continue;
			}
			$tag   = $index ? 'td' : 'th';
			$cells = preg_split( '~(?<!\\\\)\|~', trim( trim( $row ), '|' ) );
			$html[] = '<tr>' . implode( '', array_map( fn( $cell ) => "<{$tag}>" . $this->get_text( str_replace( '\|', '|', trim( $cell ) ) ) . "</{$tag}>", $cells ) ) . '</tr>';
		}
		return '<table><thead>' . array_shift( $html ) . '</thead><tbody>' . implode( '', $html ) . '</tbody></table>';
	}

	/**
	 * Converts the text of a block.
	 *
	 * @param string $text Markdown.
	 * @return string HTML.
	 */
	private function get_text( string $text ): string {
		// Code and links wait at the side, so that nothing in them counts as Markdown.
		$parts = array();
		$keep  = static function ( string $html ) use ( &$parts ): string {
			$parts[] = $html;
			return "\x02" . ( count( $parts ) - 1 ) . "\x03";
		};
		$text  = str_replace( array( "\x02", "\x03" ), '', $text );
		$text  = preg_replace_callback( '~(`+)(.+?)\1~s', static fn( $m ) => $keep( '<code>' . esc_html( trim( $m[2] ) ) . '</code>' ), $text );
		$text  = preg_replace_callback( '~\\\\([\\\\`*_{}\[\]()#+.!|<>\~-])~', static fn( $m ) => $keep( esc_html( $m[1] ) ), $text );
		$text  = preg_replace_callback( '~\[\^([^\]]+)\]~', fn( $m ) => isset( $this->footnotes[ $m[1] ] ) ? $keep( sprintf( '<sup data-footnote="%s"></sup>', esc_attr( $m[1] ) ) ) : $m[0], $text );
		$text  = preg_replace_callback(
			'~!\[([^\]]*)\]\([^)]*\)~',
			function () {
				++$this->images;
				return '';
			},
			$text
		);
		$text  = preg_replace_callback( '~<((?:https?://|mailto:)[^>\s]+)>~', static fn( $m ) => $keep( sprintf( '<a href="%s">%s</a>', esc_attr( $m[1] ), esc_html( $m[1] ) ) ), $text );
		$text  = preg_replace_callback( '~\[([^\]]+)\]\((\S+?)(?:\s+"[^"]*")?\)~', static fn( $m ) => $keep( '<a href="' . esc_attr( $m[2] ) . '">' ) . $m[1] . $keep( '</a>' ), $text );
		$text  = htmlspecialchars( $text, ENT_NOQUOTES, 'UTF-8' );
		$text  = preg_replace(
			array( '~(\*\*|__)(?=\S)(.+?)(?<=\S)\1~s', '~(?<![\w*])\*(?=\S)(.+?)(?<=\S)\*(?!\w)~s', '~(?<!\w)_(?=\S)(.+?)(?<=\S)_(?!\w)~s', '~\~\~(?=\S)(.+?)(?<=\S)\~\~~s', '~(?: {2,}|\x0B)\n~' ),
			array( '<strong>$2</strong>', '<em>$1</em>', '<em>$1</em>', '<s>$1</s>', '<br>' ),
			$text
		);
		return preg_replace_callback( "~\x02(\d+)\x03~", static fn( $m ) => $parts[ (int) $m[1] ], $text );
	}
}
