<?php
/**
 * WP_Value_Places class
 *
 * @package WordPress
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Finds the places of a value in a post, such as a price or a phone number, and writes another one in some of them.
 *
 * It looks into the title, the excerpt, the texts of all blocks, and links such as `tel:`. A number and the link around it
 * are one place. Blocks are read and written with the block parser, and in their HTML only the text of the value changes.
 *
 * What is not a place: the text of a live value, or of an attribute with a binding. Visitors see the value of its source
 * there. Texts of a synced pattern are places of the pattern, and not of the posts that show it.
 *
 * @since 7.3.0
 *
 * @access private
 *
 * @see WP_Written_Value
 */
final class WP_Value_Places {

	/**
	 * How long the sentence around a place is at most.
	 *
	 * @since 7.3.0
	 */
	private const MAX_SENTENCE = 160;

	/**
	 * Elements that are part of a sentence. All others end it.
	 *
	 * @since 7.3.0
	 */
	private const INLINE = array( 'A', 'ABBR', 'B', 'BDI', 'BDO', 'BIG', 'CITE', 'CODE', 'DATA', 'DEL', 'DFN', 'EM', 'FONT', 'I', 'INS', 'KBD', 'MARK', 'Q', 'S', 'SAMP', 'SMALL', 'SPAN', 'STRIKE', 'STRONG', 'SUB', 'SUP', 'TIME', 'U', 'VAR', 'WBR' );

	/**
	 * What a value in these elements means, see get_reasons().
	 *
	 * @since 7.3.0
	 */
	private const MARKS = array(
		'BLOCKQUOTE' => 'quote',
		'Q'          => 'quote',
		'DEL'        => 'crossed_out',
		'S'          => 'crossed_out',
		'STRIKE'     => 'crossed_out',
		'CODE'       => 'code',
		'KBD'        => 'code',
		'PRE'        => 'code',
		'SAMP'       => 'code',
	);

	/**
	 * Blocks whose HTML is not a text, so that it can have no live value.
	 *
	 * @since 7.3.0
	 */
	private const RAW_BLOCKS = array( 'core/html', 'core/freeform', 'core/shortcode', 'core/code', 'core/preformatted' );

	/**
	 * Finds texts that might have the value, see might_have().
	 *
	 * @since 7.3.0
	 */
	private ?string $pattern = null;

	/**
	 * The key of the site fact that places become, or an empty string.
	 *
	 * @since 7.3.0
	 */
	private string $fact = '';

	/**
	 * How many places became a live value.
	 *
	 * @since 7.3.0
	 */
	private int $live_count = 0;

	/**
	 * What the current post is called in the IDs of places.
	 *
	 * @since 7.3.0
	 */
	private string $post_key = '';

	/**
	 * The places so far, by their ID.
	 *
	 * @since 7.3.0
	 * @var array<string, array<string, mixed>>
	 */
	private array $places = array();

	/**
	 * The next number for the ID of a place in each text, so that a text with many places is quick to read.
	 *
	 * @since 7.3.0
	 * @var array<string, int>
	 */
	private array $numbers = array();

	/**
	 * The new value while it is written, or null while places are only looked for.
	 *
	 * @since 7.3.0
	 */
	private ?WP_Written_Value $new_value = null;

	/**
	 * IDs of the places that change, as keys.
	 *
	 * @since 7.3.0
	 * @var array<string, mixed>
	 */
	private array $chosen = array();

	/**
	 * The last text that is a heading, or that stands for itself. It says what a price on its own is about.
	 *
	 * @since 7.3.0
	 */
	private string $before = '';

	/**
	 * Constructor.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Written_Value $value The value to look for.
	 */
	public function __construct( private readonly WP_Written_Value $value ) {}

	/**
	 * Returns why a place is not chosen unless a person chooses it.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, string> Sentences by the `reason` of a place.
	 */
	public static function get_reasons(): array {
		return array(
			'quote'         => __( 'It is in a quote.' ),
			'crossed_out'   => __( 'It is crossed out, like an old price.' ),
			'code'          => __( 'It is in code.' ),
			'range'         => __( 'It is one end of a range.' ),
			'no_unit'       => __( 'The number has no currency or unit.' ),
			'no_area_code'  => __( 'The number has no area code.' ),
			'longer_number' => __( 'It is the start of a longer number.' ),
			'case'          => __( 'It has other capital letters.' ),
			'draft'         => __( 'It is not published.' ),
			'old'           => __( 'The post is more than a year old, and can be about that time.' ),
		);
	}

	/**
	 * Finds all places in a post.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post Post, which can be one without an ID for a file.
	 * @return array[] {
	 *     The places, by their ID. An ID stays the same as long as the block of the place does.
	 *
	 *     @type string $id       The ID.
	 *     @type string $where    `title`, `excerpt`, or the name of the block.
	 *     @type string $written  How the value is written there.
	 *     @type string $sentence The sentence around it.
	 *     @type ?int   $position Where the value starts in it, counted as in JavaScript. All white space there is one
	 *                            space. Null for an address that nobody sees.
	 *     @type string $before   What comes before it, when there is no sentence. Often a heading.
	 *     @type bool   $has_link Whether a link leads to the value, too.
	 *     @type string $reason   Why it is not chosen from the start, see get_reasons(). Empty if it is.
	 *     @type string $blocked  Why it can not be changed here, or an empty string.
	 * }
	 */
	public function find( WP_Post $post ): array {
		return $this->find_in( $post, $this->get_texts( $post ) );
	}

	/**
	 * Writes another value in some places, without saving it.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post          $post  Post.
	 * @param WP_Written_Value $value The new value.
	 * @param string[]         $ids   IDs of the places.
	 * @param string           $fact  Optional. The key of a site fact with the new value. Texts that can have a live value then
	 *                                get it. A title, an alternative text, and a number with a link can not. Default empty string.
	 * @return array<string, mixed>|WP_Error The new `title`, `excerpt`, `content` and `fields`, with the number of `live` places,
	 *                                       or an error if one of the places is not there anymore, or can not be changed.
	 */
	public function change( WP_Post $post, WP_Written_Value $value, array $ids, string $fact = '' ) {
		$texts  = $this->get_texts( $post );
		$before = $this->find_in( $post, $texts );
		$places = array_intersect_key( $before, array_flip( $ids ) );
		if ( count( $places ) !== count( $ids ) ) {
			return new WP_Error( 'content_changed', __( 'Somebody changed the text there in the meantime.' ) );
		}
		$blocked = array_filter( array_column( $places, 'blocked' ) );
		if ( $blocked ) {
			return new WP_Error( 'place_blocked', reset( $blocked ) );
		}
		$this->new_value  = $value;
		$this->chosen     = $places;
		$this->fact       = $fact;
		$this->live_count = 0;
		$changed          = $this->go( $post, $texts );
		if ( is_wp_error( $changed ) ) {
			return $changed;
		}
		$live = $this->live_count;
		// An old block can change more than its text when it is saved. The new value can contain the old one, such as "Studio"
		// in "Studio Nord".
		$still_there = ( count( $places ) - $live ) * count( $this->value->find( $value->text ) );
		$expected    = count( $before ) - count( $places ) + $still_there;
		if ( count( $this->find_in( $post, $changed ) ) !== $expected ) {
			return new WP_Error( 'place_blocked', __( 'This block can only be changed in the editor.' ) );
		}
		return $changed + compact( 'live' );
	}

	/**
	 * Returns the texts of a post.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post Post.
	 * @return array<string, mixed> The `title`, `excerpt`, `content`, and the `fields` by their meta key.
	 */
	private function get_texts( WP_Post $post ): array {
		$fields = array();
		foreach ( $post->ID ? self::get_fields( $post->post_type ) : array() as $key => $label ) {
			$value = get_post_meta( $post->ID, $key, true );
			if ( is_string( $value ) && '' !== $value ) {
				$fields[ $key ] = $value;
			}
		}
		return array(
			'title'   => $post->post_title,
			'excerpt' => $post->post_excerpt,
			'content' => $post->post_content,
			'fields'  => $fields,
		);
	}

	/**
	 * Returns the fields of a post type that have one text: registered meta with a label.
	 *
	 * @since 7.3.0
	 *
	 * @param string $post_type Post type.
	 * @return array<string, string> Labels by the meta key.
	 */
	public static function get_fields( string $post_type ): array {
		$fields = array();
		foreach ( get_registered_meta_keys( 'post', $post_type ) + get_registered_meta_keys( 'post' ) as $key => $args ) {
			if ( ! empty( $args['single'] ) && 'string' === $args['type'] && wp_get_post_meta_field( $key, $args ) ) {
				$fields[ $key ] = $args['label'];
			}
		}
		return $fields;
	}

	/**
	 * Finds all places in the texts of a post.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post              $post  Post.
	 * @param array<string, mixed> $texts See get_texts().
	 * @return array[] See find().
	 */
	private function find_in( WP_Post $post, array $texts ): array {
		$this->new_value = null;
		$this->chosen    = array();
		$this->fact      = '';
		$this->go( $post, $texts );
		return $this->places;
	}

	/**
	 * Goes through all texts of a post.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post              $post  Post.
	 * @param array<string, mixed> $texts See get_texts().
	 * @return array<string, mixed>|WP_Error The texts with the changes, or an error.
	 */
	private function go( WP_Post $post, array $texts ) {
		$this->places   = array();
		$this->numbers  = array();
		$this->before   = '';
		$this->post_key = $post->post_type . ' ' . WP_Abilities_Design_Content::get_id( $post );

		$texts['title']   = $this->read_plain( 'title', md5( $texts['title'] ), $texts['title'], '' );
		$texts['excerpt'] = $this->read_html( 'excerpt', md5( $texts['excerpt'] ), $texts['excerpt'], '', '' )[0];
		foreach ( $texts['fields'] as $key => $value ) {
			if ( ! current_user_can( 'edit_post_meta', $post->ID, $key ) ) {
				// The REST API does not show it to this person either.
				continue;
			}
			$this->before            = self::get_fields( $post->post_type )[ $key ];
			$texts['fields'][ $key ] = $this->read_plain( 'field', "$key " . md5( $value ), $value, '', '', $this->before );
		}
		$this->before = '';
		if ( $this->might_have( $texts['content'] ) ) {
			$editor  = new WP_Block_Markup_Editor( $texts['content'], $post->post_type );
			$content = $editor->map_texts( fn( array $block, array $texts, string $blocked, array $parents ): array => $this->read_block( $block, $texts, $blocked, $parents ) );
			if ( is_wp_error( $content ) ) {
				return $content;
			}
			$texts['content'] = $content;
		}
		return $texts;
	}

	/**
	 * Checks if markup has the parts of the value, so that most texts need no closer look.
	 *
	 * @since 7.3.0
	 *
	 * @param string $markup Markup.
	 */
	private function might_have( string $markup ): bool {
		if ( null === $this->pattern ) {
			$lists = array();
			foreach ( $this->value->get_parts_to_search() as $parts ) {
				// Only tags, spaces and signs can be between the digits of a number.
				$lists[] = implode( count( $parts ) > 1 && ctype_digit( implode( '', $parts ) ) ? '[^0-9]{0,80}' : '.*?', array_map( static fn( string $part ): string => preg_quote( $part, '/' ), $parts ) );
			}
			$this->pattern = '/' . implode( '|', $lists ) . '/is';
		}
		// Without characters that are written as a number. When it is too much for the pattern, the closer look decides.
		return 0 !== preg_match( $this->pattern, (string) preg_replace( '/&#x?[0-9a-f]+;|\\\\u[0-9a-f]{4}/i', ' ', $markup ) );
	}

	/**
	 * Reads the texts of a block, and changes them.
	 *
	 * @since 7.3.0
	 *
	 * @param array   $block   Block in the format of `WP_Block_Markup_Tree`.
	 * @param array[] $texts   Its texts, see WP_Block_Markup_Editor::map_texts().
	 * @param string  $blocked Why it can not be changed, or an empty string.
	 * @param array   $parents Names of the blocks around it.
	 * @return array<int, string> The new texts by the index of the old ones.
	 */
	private function read_block( array $block, array $texts, string $blocked, array $parents ): array {
		$name = $block['name'] ?? '';
		$mark = array(
			'core/quote'        => 'quote',
			'core/pullquote'    => 'quote',
			'core/code'         => 'code',
			'core/preformatted' => 'code',
		)[ $name ] ?? '';
		if ( array_intersect( $parents, array( 'core/quote', 'core/pullquote' ) ) ) {
			$mark = 'quote';
		}

		if ( ! $texts && null !== $block['name'] && $this->might_have( implode( ' ', array_filter( $block['markup'], 'is_string' ) ) ) ) {
			// Only the plugin knows what the attributes mean. Its HTML has the same texts as them.
			$count = count( $this->places );
			$this->read_html( $name, $block['ref'], $block['originalContent'], $mark, '' === $blocked ? __( 'This block can only be changed in the editor.' ) : $blocked );
			if ( count( $this->places ) === $count ) {
				array_walk_recursive(
					$block['attributes'],
					function ( $value, $key ) use ( $name, $block, $blocked ): void {
						if ( is_string( $value ) ) {
							$this->read_html( $name, "{$block['ref']} $key", $value, '', '' === $blocked ? __( 'This block can only be changed in the editor.' ) : $blocked );
						}
					}
				);
			}
			return array();
		}

		$new      = array();
		$links    = array();
		$bindings = $block['attributes']['metadata']['bindings'] ?? array();
		$last     = count( $this->places );
		$rows     = self::get_rows( $texts );
		foreach ( $texts as $index => list( $path, $value, $format ) ) {
			$source = $bindings[ $path[0] ?? '' ]['source'] ?? '';
			if ( '' !== $source && 'core/pattern-overrides' !== $source ) {
				// Visitors see the value of the source, and not this one.
				continue;
			}
			if ( 'url' === $format ) {
				if ( $this->value->is_link( $value ) ) {
					$links[ $index ] = $value;
				}
				continue;
			}
			$key = $block['ref'] . ' ' . implode( '/', $path );
			if ( 'plain' === $format ) {
				$changed = $this->read_plain( $name, $key, $value, $blocked, $mark );
			} else {
				list( $row, $cell )     = $rows[ $index ] ?? array( '', 0 );
				list( $changed, $text ) = $this->read_html( $name, $key, $value, $mark, $blocked, $row, $cell );
				if ( 'core/heading' === $name || ( '' !== $text && mb_strlen( $text ) <= 60 ) ) {
					$this->before = $text;
				}
			}
			if ( $changed !== $value ) {
				$new[ $index ] = $changed;
			}
		}

		// The address of a button belongs to its text, if that is the same number.
		$ids = array_slice( array_keys( $this->places ), $last );
		foreach ( $links as $index => $url ) {
			$id = $ids[0] ?? null;
			if ( null === $id ) {
				$id = $this->add( $name, $block['ref'] . ' ' . implode( '/', $texts[ $index ][0] ), self::read_link( $url ), self::get_plain( $texts ), $mark, '', $blocked );
			}
			$this->places[ $id ]['has_link'] = true;
			$url_after                       = isset( $this->chosen[ $id ] ) ? $this->value->convert_link( $url, $this->new_value ) : null;
			if ( null !== $url_after ) {
				$new[ $index ] = $url_after;
			}
		}
		return $new;
	}

	/**
	 * Returns the whole row for each cell of a table, because the price alone says nothing.
	 *
	 * All at once, because a table can have thousands of cells.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $texts Texts of a block. The path of a cell is such as `body/2/cells/1/content`.
	 * @return array<int, array{0: string, 1: int}> The text of the row, and where the cell starts in it, in bytes. By the
	 *                                              index of the text. A long row is empty, because each of its places
	 *                                              would have all of it.
	 */
	private static function get_rows( array $texts ): array {
		$rows  = array();
		$cells = array();
		foreach ( $texts as $index => list( $path, $value ) ) {
			if ( ! in_array( 'cells', $path, true ) ) {
				continue;
			}
			$key  = implode( '/', array_slice( $path, 0, 2 ) );
			$text = self::to_line( wp_strip_all_tags( $value ) );

			$rows[ $key ]  ??= '';
			$rows[ $key ]   .= '' === $rows[ $key ] || '' === $text ? '' : ' | ';
			$cells[ $index ] = array( $key, strlen( $rows[ $key ] ) );
			$rows[ $key ]   .= $text;
		}
		$rows = array_map( static fn( string $row ): string => mb_strlen( $row ) > 2 * self::MAX_SENTENCE ? '' : $row, $rows );
		return array_map( static fn( array $cell ): array => array( $rows[ $cell[0] ], $cell[1] ), $cells );
	}

	/**
	 * Returns where a value is in the row of a table.
	 *
	 * @since 7.3.0
	 *
	 * @param string $row     Text of the row.
	 * @param int    $from    Where to look, in bytes. The value is there, or a bit after it when the cell has several lines.
	 * @param string $written How the value is written.
	 * @return ?int Position as in `get_sentence()`, or null.
	 */
	private static function get_position_in_row( string $row, int $from, string $written ): ?int {
		$start = strpos( $row, self::to_line( htmlspecialchars( $written ) ), min( $from, strlen( $row ) ) );
		return false === $start ? null : self::count_characters( substr( $row, 0, $start ) );
	}

	/**
	 * Counts characters as JavaScript does, because a screen marks the value in its sentence.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return int Number. An emoji can be two or more.
	 */
	public static function count_characters( string $text ): int {
		return intdiv( strlen( mb_convert_encoding( $text, 'UTF-16LE', 'UTF-8' ) ), 2 );
	}

	/**
	 * Returns what is in front of a value in one line.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return string Text, which can end with a space.
	 */
	private static function to_start( string $text ): string {
		return ltrim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Returns the text of a block without HTML.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $texts Its texts.
	 * @return string Text.
	 */
	private static function get_plain( array $texts ): string {
		foreach ( $texts as list( , $value, $format ) ) {
			if ( 'url' !== $format && '' !== trim( $value ) ) {
				return self::to_line( wp_strip_all_tags( $value ) );
			}
		}
		return '';
	}

	/**
	 * Returns the part of an address that people know.
	 *
	 * @since 7.3.0
	 *
	 * @param string $url Address, such as `tel:+49305550100`.
	 * @return string Text.
	 */
	private static function read_link( string $url ): string {
		return trim( rawurldecode( (string) preg_replace( '/[?&].*$/s', '', $url ) ) );
	}

	/**
	 * Turns text into one line.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text, which can have character references.
	 * @return string Text.
	 */
	private static function to_line( string $text ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( $text, ENT_QUOTES | ENT_HTML5 ) ) );
	}

	/**
	 * Adds a place.
	 *
	 * @since 7.3.0
	 *
	 * @param string $where    Name of the block, `title`, or `excerpt`.
	 * @param string $key      Identifies the place in the post. A second one with the same key gets a number.
	 * @param string $written  How the value is written.
	 * @param string $sentence The sentence around it.
	 * @param string $reason   Why it is not chosen from the start.
	 * @param string $before   What comes before it.
	 * @param string $blocked  Why it can not be changed.
	 * @param ?int   $position Optional. Where the value starts in the sentence. Default null, when it is not in there.
	 * @return string ID.
	 */
	private function add( string $where, string $key, string $written, string $sentence, string $reason, string $before, string $blocked, ?int $position = null ): string {
		for ( $number = $this->numbers[ $key ] ?? 0; ! isset( $id ) || isset( $this->places[ $id ] ); ++$number ) {
			$id = 'v' . substr( md5( "$this->post_key $key $number" ), 0, 9 );
		}
		$this->numbers[ $key ] = $number;
		$this->places[ $id ]   = array( 'has_link' => false ) + compact( 'id', 'where', 'written', 'sentence', 'position', 'before', 'reason', 'blocked' );
		return $id;
	}

	/**
	 * Reads a text without HTML, and changes it.
	 *
	 * @since 7.3.0
	 *
	 * @param string $where   Name of the block, `title`, or `excerpt`.
	 * @param string $key     Identifies the text in the post.
	 * @param string $text    Text.
	 * @param string $blocked Why it can not be changed, or an empty string.
	 * @param string $mark    Optional. Why it is not chosen. Default empty string.
	 * @param string $before  Optional. What it is about. Default empty string.
	 * @return string The text with the changes.
	 */
	private function read_plain( string $where, string $key, string $text, string $blocked, string $mark = '', string $before = '' ): string {
		$changes = array();
		foreach ( $this->value->find( $text ) as $found ) {
			list( $sentence, $position ) = self::get_sentence( $text, $found['start'], strlen( $found['written'] ) );

			$id = $this->add( $where, $key, $found['written'], $sentence, '' === $mark ? $found['doubt'] : $mark, $before, $blocked, $position );
			if ( isset( $this->chosen[ $id ] ) ) {
				$changes[] = array( $found['start'], strlen( $found['written'] ), $this->value->convert( $found['written'], $this->new_value ) );
			}
		}
		foreach ( array_reverse( $changes ) as list( $start, $length, $new ) ) {
			$text = substr_replace( $text, $new, $start, $length );
		}
		return $text;
	}

	/**
	 * Reads HTML, and changes it.
	 *
	 * @since 7.3.0
	 *
	 * @param string $where   Name of the block, `title`, or `excerpt`.
	 * @param string $key     Identifies the text in the post.
	 * @param string $html    HTML.
	 * @param string $mark    Why nothing in it is chosen, or an empty string.
	 * @param string $blocked Why it can not be changed, or an empty string.
	 * @param string $row     Optional. What to show in place of the sentence. Default empty string.
	 * @param int    $cell    Optional. Where the HTML starts in that. Default 0.
	 * @return array{0: string, 1: string} The HTML with the changes, and the text of its last line.
	 */
	private function read_html( string $where, string $key, string $html, string $mark, string $blocked, string $row = '', int $cell = 0 ): array {
		list( $lines, $links, $code ) = self::split_html( $html );

		$changes = array();
		$urls    = array();
		$before  = $this->before;
		$used    = array();
		foreach ( $lines as $line ) {
			$text   = $line['text'];
			$quotes = self::find_quotes( $text );
			foreach ( $this->value->find( $text ) as $found ) {
				$start = $found['start'];
				$end   = $start + strlen( $found['written'] );
				$marks = array();
				foreach ( $line['marks'] as list( $from, $to, $name ) ) {
					if ( $from < $end && $to > $start ) {
						$marks[] = $name;
					}
				}
				if ( in_array( 'live', $marks, true ) ) {
					continue;
				}
				if ( ! $marks && self::is_in_quotes( $quotes, $start, $end ) ) {
					$marks[] = 'quote';
				}
				$is_alone                    = trim( $text ) === $found['written'];
				list( $sentence, $position ) = '' === $row
					? self::get_sentence( $text, $start, $end - $start )
					: array( $row, self::get_position_in_row( $row, $cell + strlen( self::to_start( substr( $text, 0, $start ) ) ), $found['written'] ) );

				$id     = $this->add( $where, $key, $found['written'], $sentence, '' === $mark ? $marks[0] ?? $found['doubt'] : $mark, $is_alone && '' === $row ? $before : '', '' === $blocked && self::is_in_shortcode( $text, $start ) ? __( 'This is in a shortcode. Only a person can change it.' ) : $blocked, $position );
				$is_new = isset( $this->chosen[ $id ] );
				foreach ( $line['links'] as list( $from, $to, $index ) ) {
					if ( $from < $end && $to > $start && $this->value->is_link( $links[ $index ] ) ) {
						$used[ $index ]                  = true;
						$this->places[ $id ]['has_link'] = true;
						if ( $is_new ) {
							$urls[ $index ] = $this->value->convert_link( $links[ $index ], $this->new_value );
						}
					}
				}
				if ( $is_new ) {
					$written = $this->value->convert( $found['written'], $this->new_value );
					// All live values are written in the same way. And the address of a link would not follow the fact.
					$is_live = '' !== $this->fact && str_contains( $where, '/' ) && ! in_array( $where, self::RAW_BLOCKS, true ) && ! $this->places[ $id ]['has_link'] && $written === $this->new_value->text;
					if ( $is_live ) {
						++$this->live_count;
					}
					array_push( $changes, ...self::replace_in_line( $line, $start, $found['written'], $written, $is_live ? $this->fact : '' ) );
				}
			}
			$text = self::to_line( htmlspecialchars( $text ) );
			if ( '' !== $text ) {
				$before = $text;
				$cell  += strlen( $text );
			}
		}
		foreach ( $links as $index => $url ) {
			if ( isset( $used[ $index ] ) || ! $this->value->is_link( $url ) ) {
				continue;
			}
			// A link such as "Call us", where nobody sees the number.
			$text = '';
			foreach ( $lines as $line ) {
				foreach ( $line['links'] as list( , , $inner_index ) ) {
					$text = $inner_index === $index ? $line['text'] : $text;
				}
			}
			$id = $this->add( $where, "$key link", self::read_link( $url ), self::get_sentence( $text, 0, 0 )[0], $mark, '', $blocked );

			$this->places[ $id ]['has_link'] = true;
			if ( isset( $this->chosen[ $id ] ) ) {
				$urls[ $index ] = $this->value->convert_link( $url, $this->new_value );
			}
		}
		foreach ( $code as $text ) {
			// Such as data for search engines.
			foreach ( $this->value->find( $text ) as $found ) {
				list( $sentence, $position ) = self::get_sentence( $text, $found['start'], strlen( $found['written'] ) );
				$this->add( $where, "$key code", $found['written'], $sentence, 'code', '', __( 'This is in a script or a style. Only a person can change it.' ), $position );
			}
		}

		usort( $changes, static fn( array $a, array $b ): int => $b[0] - $a[0] );
		foreach ( $changes as list( $start, $length, $new ) ) {
			$html = substr_replace( $html, $new, $start, $length );
		}
		if ( array_filter( $urls ) ) {
			$tags  = new WP_HTML_Tag_Processor( $html );
			$index = -1;
			while ( $tags->next_tag( 'A' ) ) {
				if ( isset( $urls[ ++$index ] ) ) {
					$tags->set_attribute( 'href', $urls[ $index ] );
				}
			}
			$html = $tags->get_updated_html();
		}
		return array( $html, '' === $before ? '' : $before );
	}

	/**
	 * Splits HTML into lines of text, which end where a paragraph or a cell ends.
	 *
	 * @since 7.3.0
	 *
	 * @param string $html HTML.
	 * @return array{0: array[], 1: string[], 2: string[]} The lines, the addresses of all links, and the texts of scripts and
	 *                                                     styles. A line has its `text`, the `parts` that it is made of, and
	 *                                                     where `marks` and `links` start and end in it.
	 */
	private static function split_html( string $html ): array {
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

		$empty = array(
			'text'  => '',
			'parts' => array(),
			'marks' => array(),
			'links' => array(),
		);
		$lines = array();
		$links = array();
		$code  = array();
		$line  = $empty;
		// Elements that are open: the tag, and what they mean.
		$open = array();
		$link = null;
		$end  = static function () use ( &$line, &$lines, $empty ): void {
			if ( '' !== $line['text'] ) {
				$lines[] = $line;
			}
			$line = $empty;
		};
		while ( $processor->next_token() ) {
			if ( '#text' === $processor->get_token_type() ) {
				$span = $processor->get_span();
				$from = strlen( $line['text'] );
				foreach ( self::decode( substr( $html, $span->start, $span->length ) ) as list( $text, $raw, $at ) ) {
					$line['parts'][] = array( strlen( $line['text'] ), strlen( $text ), $span->start + $at, strlen( $raw ), $text === $raw );
					$line['text']   .= $text;
				}
				$to = strlen( $line['text'] );
				foreach ( $open as list( , $mark ) ) {
					if ( '' !== $mark ) {
						$line['marks'][] = array( $from, $to, $mark );
					}
				}
				if ( null !== $link ) {
					$line['links'][] = array( $from, $to, $link );
				}
				continue;
			}
			$tag = $processor->get_tag();
			if ( '#tag' !== $processor->get_token_type() || null === $tag ) {
				continue;
			}
			$is_closer = $processor->is_tag_closer();
			$is_note   = 'SUP' === $tag && ( $is_closer ? in_array( array( 'SUP', 'note' ), $open, true ) : $processor->has_class( 'fn' ) );
			if ( $is_note || ! in_array( $tag, self::INLINE, true ) ) {
				$end();
			}
			if ( in_array( $tag, array( 'SCRIPT', 'STYLE', 'TEXTAREA', 'NOSCRIPT', 'IFRAME', 'TITLE' ), true ) ) {
				$code[] = $processor->get_modifiable_text();
				continue;
			}
			if ( 'A' === $tag ) {
				$link = null;
				if ( ! $is_closer ) {
					$link    = count( $links );
					$url     = $processor->get_attribute( 'href' );
					$links[] = is_string( $url ) ? $url : '';
				}
				continue;
			}
			if ( $is_closer ) {
				for ( $index = count( $open ) - 1; $index >= 0; --$index ) {
					if ( $open[ $index ][0] === $tag ) {
						array_splice( $open, $index, 1 );
						break;
					}
				}
				continue;
			}
			$mark = self::MARKS[ $tag ] ?? '';
			if ( 'DATA' === $tag && $processor->has_class( 'wp-bit' ) ) {
				$mark = 'live';
			}
			if ( '' !== $mark || $is_note ) {
				$open[] = array( $tag, $is_note ? 'note' : $mark );
			}
		}
		$end();
		return array( $lines, $links, $code );
	}

	/**
	 * Decodes a text of HTML, and remembers where each part comes from.
	 *
	 * @since 7.3.0
	 *
	 * @param string $raw Text as it is in the HTML.
	 * @return array[] List of parts: the text, the HTML of it, and where that starts.
	 */
	private static function decode( string $raw ): array {
		$parts = array();
		$at    = 0;
		foreach ( preg_split( '/(&(?:#x?[0-9a-f]+|[a-z][a-z0-9]*);?)/i', $raw, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY ) as $part ) {
			$parts[] = array( WP_HTML_Decoder::decode_text_node( $part ), $part, $at );
			$at     += strlen( $part );
		}
		return $parts;
	}

	/**
	 * Returns the changes of the HTML that replace a text in a line.
	 *
	 * Only what is different changes, so "<b>240</b> €" becomes "<b>260</b> €".
	 *
	 * @since 7.3.0
	 *
	 * @param array  $line Line.
	 * @param int    $at   Where the text starts in the line.
	 * @param string $old  The text.
	 * @param string $new  The new text.
	 * @param string $fact The key of a site fact, or an empty string for a text that does not change on its own.
	 * @return array[] List of changes: where each starts in the HTML, how long the old HTML is, and the new one.
	 */
	private static function replace_in_line( array $line, int $at, string $old, string $new, string $fact ): array {
		$old_letters = mb_str_split( $old );
		$new_letters = mb_str_split( $new );
		while ( '' === $fact && $old_letters && $new_letters && $old_letters[0] === $new_letters[0] ) {
			$at += strlen( array_shift( $old_letters ) );
			array_shift( $new_letters );
		}
		while ( '' === $fact && count( $old_letters ) > 1 && $new_letters && end( $old_letters ) === end( $new_letters ) ) {
			array_pop( $old_letters );
			array_pop( $new_letters );
		}
		$end     = $at + strlen( implode( '', $old_letters ) );
		$html    = htmlspecialchars( implode( '', $new_letters ), ENT_NOQUOTES );
		$changes = array();
		if ( '' !== $fact ) {
			// In the order in which kses writes attributes, so that the content is the same for all users.
			$html = sprintf( '<data class="wp-bit" data-key="%s" value="core/site-facts">%s</data>', esc_attr( $fact ), $html );
		}
		foreach ( $line['parts'] as list( $start, $length, $raw_start, $raw_length, $is_same ) ) {
			// Without anything to remove, the new text goes to the end of the part before it.
			$is_place = $at === $end ? $at > $start && $at <= $start + $length : $at < $start + $length && $end > $start;
			if ( ! $is_place ) {
				continue;
			}
			$from      = max( 0, $at - $start );
			$to        = min( $length, $end - $start );
			$changes[] = $is_same ? array( $raw_start + $from, $to - $from, $html ) : array( $raw_start, $raw_length, $html );
			$html      = '';
		}
		return $changes;
	}

	/**
	 * Returns the quotes of a text.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return array[] Each quote, and where it starts.
	 */
	private static function find_quotes( string $text ): array {
		preg_match_all( '/„[^“”]*[“”]|“[^”]*”|»[^«]*«|«[^»]*»|"[^"]*"/u', $text, $matches, PREG_OFFSET_CAPTURE );
		return $matches[0];
	}

	/**
	 * Checks whether a place is in one of the quotes, and is not all of it.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $quotes Quotes of the text.
	 * @param int     $start  Where the place starts.
	 * @param int     $end    Where it ends.
	 */
	private static function is_in_quotes( array $quotes, int $start, int $end ): bool {
		foreach ( $quotes as list( $quote, $at ) ) {
			if ( $at < $start && $at + strlen( $quote ) > $end ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Checks whether a place is in an attribute of a shortcode, which can be one without a name. A new value could add another
	 * attribute there.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text  Text.
	 * @param int    $start Where the place starts.
	 */
	private static function is_in_shortcode( string $text, int $start ): bool {
		// A shortcode ends at the first `]`, and there can be a `[` in its attributes.
		$text  = substr( $text, 0, $start );
		$close = strrpos( $text, ']' );
		$text  = substr( $text, false === $close ? 0 : $close + 1 );
		$open  = strpos( $text, '[' );
		if ( false === $open ) {
			return false;
		}
		preg_match_all( '/\[([^\s\[\]=\/"\']+)/', substr( $text, $open ), $matches );
		return array_any( array_unique( $matches[1] ), 'shortcode_exists' ) || (bool) preg_match( '/\[[^\s\[\]=\/"\']+[^\[\]=]*=/', $text );
	}

	/**
	 * Returns the sentence around a place.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text   Text.
	 * @param int    $start  Where the place starts.
	 * @param int    $length How long it is.
	 * @return array{0: string, 1: ?int} Sentence in one line. When it is too long, only what is close to the place. And
	 *                                   where the place starts in it, see count_characters().
	 */
	private static function get_sentence( string $text, int $start, int $length ): array {
		// What is further away does not show.
		$before = mb_strcut( $text, max( 0, $start - 1000 ), min( $start, 1000 ) );
		$place  = substr( $text, $start, $length );
		$after  = mb_strcut( $text, $start + $length, 1000 );
		// A sentence ends with a space and a capital letter after it. "approx. 240" does not.
		$before = (string) preg_replace( '/^.*[.!?…]["”“)]?\s+(?=[\p{Lu}„"“])/su', '', $before );
		$after  = preg_match( '/^.*?[.!?…]["”“)]?(?=\s+[\p{Lu}„"“]|\s*$)/su', $after, $matches ) ? $matches[0] : $after;
		$room   = max( 20, intdiv( self::MAX_SENTENCE - mb_strlen( $place ), 2 ) );
		if ( mb_strlen( $before ) > $room ) {
			$before = '…' . preg_replace( '/^\S*\s+/u', '', mb_substr( $before, -$room ) );
		}
		if ( mb_strlen( $after ) > $room ) {
			$after = preg_replace( '/\s+\S*$/u', '', mb_substr( $after, 0, $room ) ) . '…';
		}
		return array(
			trim( (string) preg_replace( '/\s+/u', ' ', $before . $place . $after ) ),
			$length ? self::count_characters( self::to_start( $before ) ) : null,
		);
	}
}
