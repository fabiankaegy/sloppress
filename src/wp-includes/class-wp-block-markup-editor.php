<?php
/**
 * Blocks API: WP_Block_Markup_Editor class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Reads and changes single blocks in block markup.
 *
 * Each block has a reference that is made from its markup. So a reference stays the same when
 * other blocks change, and stops working when the block itself changes. This is how a change
 * that is based on old content fails, instead of overwriting something.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Markup_Editor {

	/**
	 * How long the texts in the outline and in search results are.
	 *
	 * @since 7.3.0
	 */
	const TEXT_LENGTH = 100;

	/**
	 * How long the texts of blocks in a summary are.
	 *
	 * @since 7.3.0
	 */
	const TITLE_LENGTH = 40;

	/**
	 * How many changes a summary names.
	 *
	 * @since 7.3.0
	 */
	const SUMMARY_LENGTH = 3;

	/**
	 * The content before the changes.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	private $content;

	/**
	 * Post type of the content, or an empty string.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	private $post_type;

	/**
	 * The blocks, in the format of `WP_Block_Markup_Tree::parse()`, with a `ref`.
	 *
	 * @since 7.3.0
	 * @var array
	 */
	private $tree;

	/**
	 * Reads the attributes of blocks.
	 *
	 * @since 7.3.0
	 * @var WP_Block_Markup_Validator
	 */
	private $validator;

	/**
	 * Markup that may have the problems that the new content has too.
	 *
	 * This is the old content, and what people did not write as part of a change.
	 *
	 * @since 7.3.0
	 * @var string[]
	 */
	private $accepted;

	/**
	 * Problems with the changes.
	 *
	 * @since 7.3.0
	 * @var WP_Error
	 */
	private $errors;

	/**
	 * The HTML of blocks before and after they were repaired, and whether they were broken, by where the change is.
	 *
	 * @since 7.3.0
	 * @var array<string, array{0: string, 1: string, 2: bool}>
	 */
	private $repaired = array();

	/**
	 * The texts of all blocks before and after the changes, or null as long as nobody needs them.
	 *
	 * @since 7.3.0
	 * @var string[]|null
	 */
	private $texts = null;

	/**
	 * The changes with `replace` that found their text, as keys.
	 *
	 * @since 7.3.0
	 * @var array<int, true>
	 */
	private $replaced = array();

	/**
	 * Constructor.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content   Block markup.
	 * @param string $post_type Post type of the content, or an empty string.
	 */
	public function __construct( string $content, string $post_type ) {
		$this->content   = $content;
		$this->post_type = $post_type;
		$this->validator = new WP_Block_Markup_Validator();
		$this->tree      = WP_Block_Markup_Tree::parse( $content );

		$counts     = array_count_values( self::get_hashes( $this->tree ) );
		$this->tree = self::add_refs( $this->tree, $counts, md5( $content ) );
	}

	/**
	 * Returns the hashes of all blocks inside of a block.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Block.
	 * @return string[] Hashes.
	 */
	private static function get_hashes( array $block ): array {
		$hashes = array();
		foreach ( $block['innerBlocks'] as $inner_block ) {
			array_push( $hashes, self::get_hash( WP_Block_Markup_Tree::serialize( $inner_block ) ), ...self::get_hashes( $inner_block ) );
		}
		return $hashes;
	}

	/**
	 * Returns a short hash. It starts with a letter, so that it is never read as a number.
	 *
	 * @since 7.3.0
	 *
	 * @param string $value Value.
	 * @return string Hash.
	 */
	private static function get_hash( string $value ): string {
		return 'b' . substr( md5( $value ), 0, 7 );
	}

	/**
	 * Adds references to the blocks inside of a block.
	 *
	 * Blocks with the same markup as another one also depend on where they are inside of the closest
	 * block that exists only once. Otherwise, the reference to one of them could become the reference
	 * to another one.
	 *
	 * @since 7.3.0
	 *
	 * @param array              $block  Block.
	 * @param array<string, int> $counts How often each hash exists.
	 * @param string             $place  What identifies the block.
	 * @return array Block.
	 */
	private static function add_refs( array $block, array $counts, string $place ): array {
		foreach ( $block['innerBlocks'] as $index => $inner_block ) {
			$hash = self::get_hash( WP_Block_Markup_Tree::serialize( $inner_block ) );
			$ref  = 1 === $counts[ $hash ] ? $hash : self::get_hash( "{$place}/{$index}/{$hash}" );

			$inner_block['ref']             = $ref;
			$block['innerBlocks'][ $index ] = self::add_refs( $inner_block, $counts, $ref );
		}
		return $block;
	}

	/**
	 * Returns the references of the blocks at the top level.
	 *
	 * @since 7.3.0
	 *
	 * @return string[] References.
	 */
	public function get_refs(): array {
		return array_column( $this->tree['innerBlocks'], 'ref' );
	}

	/**
	 * Reads blocks.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_Block_Markup::read()
	 *
	 * @param string[]|null $refs References of the blocks to read, or null for the outline.
	 * @return array[]|WP_Error Blocks, or an error if a reference does not exist.
	 */
	public function read( ?array $refs ) {
		$problems = $this->get_problems();
		if ( null === $refs ) {
			return $this->describe_blocks( $this->tree, '', $problems, false );
		}

		$this->errors = new WP_Error();
		$blocks       = array();
		foreach ( array_values( $refs ) as $index => $ref ) {
			$path = $this->find( $ref, "refs[{$index}]" );
			if ( null !== $path ) {
				$blocks[] = $this->describe_block( $this->get_block( $path ), '/' . implode( '/', $path ), $problems, true );
			}
		}
		return $this->errors->has_errors() ? $this->errors : $blocks;
	}

	/**
	 * Returns the problems of all blocks.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, string[]> Problems by the path of the block, such as `/2/0`.
	 */
	private function get_problems(): array {
		$problems = array();
		foreach ( WP_Block_Markup::validate( $this->content, $this->post_type ) as $problem ) {
			preg_match( '/^blocks\[\d+\](?: \([^)]*\)\.innerBlocks\[\d+\])*/', $problem['path'], $matches );
			preg_match_all( '/\[(\d+)\]/', $matches[0], $matches );
			$attribute = strrchr( $problem['path'], ')' );
			$attribute = $attribute && strlen( $attribute ) > 2 ? substr( $attribute, 2 ) . ': ' : '';

			$problems[ '/' . implode( '/', $matches[1] ) ][] = "{$problem['code']}: {$attribute}{$problem['message']}";
		}
		return $problems;
	}

	/**
	 * Finds blocks by their text.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_Block_Markup::search()
	 *
	 * @param string $search Words.
	 * @return array[] Blocks.
	 */
	public function search( string $search ): array {
		return self::search_in( $this->tree['innerBlocks'], $search, 'blocks' );
	}

	/**
	 * Finds blocks in a list of blocks, and in their inner blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $blocks Blocks.
	 * @param string  $search Words.
	 * @param string  $path   Where the list is.
	 * @return array[] Blocks.
	 */
	private static function search_in( array $blocks, string $search, string $path ): array {
		$found = array();
		foreach ( $blocks as $index => $block ) {
			$block_path = "{$path}[{$index}]" . ( null === $block['name'] ? '' : " ({$block['name']})" );
			$text       = self::get_text( $block );
			$position   = self::find_words( $text, $search );
			if ( null !== $position ) {
				// Some words before the first match show what it is about.
				$start  = max( 0, $position - (int) ( self::TEXT_LENGTH / 4 ) );
				$before = mb_substr( $text, $start, $position - $start );
				if ( $start ) {
					$before = '…' . preg_replace( '/^\S*\s+/u', '', $before );
				}
				$found[] = array(
					'ref'  => $block['ref'],
					'path' => $block_path,
					'text' => self::shorten( $before . mb_substr( $text, $position ) ),
				);
			}
			array_push( $found, ...self::search_in( $block['innerBlocks'], $search, "{$block_path}.innerBlocks" ) );
		}
		return $found;
	}

	/**
	 * Finds the smallest blocks of a type that have a text in them, also in their inner blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Name of the block type. Any type if it is empty.
	 * @param string $text Words. All blocks of the type if it is empty.
	 * @return string[] References.
	 */
	public function find_blocks( string $name, string $text ): array {
		$found = array();
		// Returns whether the text is somewhere in the block, and collects from the inside.
		$walk = static function ( array $block ) use ( &$walk, &$found, $name, $text ): bool {
			$count   = count( $found );
			$has     = in_array( true, array_map( $walk, $block['innerBlocks'] ), true );
			$has     = '' === $text || $has || null !== self::find_words( self::get_text( $block ), $text );
			$is_type = null !== $block['name'] && ( '' === $name || $name === $block['name'] );
			if ( $has && $is_type && count( $found ) === $count ) {
				$found[] = $block['ref'];
			}
			return $has;
		};
		array_map( $walk, $this->tree['innerBlocks'] );
		return $found;
	}

	/**
	 * Finds blocks that someone should look at.
	 *
	 * @since 7.3.0
	 *
	 * @param string $what `problems` for blocks with a problem from `WP_Block_Markup::validate()`, `no_alt_text` for
	 *                     images without an alternative text, or `unfinished` for what `WP_Block_Unfinished_Finder` finds.
	 * @return array[] Blocks, in the format of `search()`, with their `problems`.
	 */
	public function check_blocks( string $what ): array {
		// The editor updates outdated markup on its own, so nobody has to repair it. Raw HTML can be there on purpose.
		$is_wrong = static fn( string $problem ): bool => ! preg_match( '/^(?:outdated_markup|ignored_attribute|not_checked|raw_html|hidden_with_css):/', $problem );
		$problems = 'problems' === $what ? array_filter( array_map( static fn( array $list ): array => array_values( array_filter( $list, $is_wrong ) ), $this->get_problems() ) ) : array();
		$finder   = new WP_Block_Unfinished_Finder();
		$walk     = function ( array $blocks, string $path, string $key ) use ( &$walk, $what, $problems, $finder ): array {
			$found = array();
			foreach ( $blocks as $index => $block ) {
				$block_path = "{$path}[{$index}]" . ( null === $block['name'] ? '' : " ({$block['name']})" );
				$text       = self::get_text( $block );
				$wrong      = $problems[ "{$key}/{$index}" ] ?? array();
				if ( 'unfinished' === $what && null !== $block['name'] ) {
					$slots = array_column( array_column( $block['innerBlocks'], 'attributes' ), 'name' );
					$wrong = $finder->check( $block['name'], $this->read_attributes( $block )['attributes'], $block['originalContent'], $slots );
				}
				$is_found = (bool) $wrong;
				if ( 'no_alt_text' === $what && 'core/image' === $block['name'] ) {
					// The rules are the ones of the editor, in `core-checks.tsx`.
					$attributes = $this->read_attributes( $block )['attributes'];
					$bindings   = $attributes['metadata']['bindings'] ?? array();
					$is_found   = ! empty( $attributes['url'] ) && '' === trim( $attributes['alt'] ?? '' ) && empty( $attributes['isDecorative'] ) && ! isset( $bindings['alt'] ) && ! isset( $bindings['__default'] );
					$text       = $is_found ? wp_basename( $attributes['url'] ) : $text;
				}
				if ( $is_found ) {
					$found[] = array(
						'ref'  => $block['ref'],
						'path' => $block_path,
						'text' => self::shorten( $text ),
					) + ( $wrong ? array( 'problems' => $wrong ) : array() );
				}
				array_push( $found, ...$walk( $block['innerBlocks'], "{$block_path}.innerBlocks", "{$key}/{$index}" ) );
			}
			return $found;
		};
		return $walk( $this->tree['innerBlocks'], 'blocks', '' );
	}

	/**
	 * Checks if a text has all words.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text   Text.
	 * @param string $search Words.
	 * @return int|null Position of the first one, or null if one is missing.
	 */
	public static function find_words( string $text, string $search ): ?int {
		// People do not know which quotes a text has.
		list( $text, $search ) = str_replace( array( '’', '‘', '“', '”' ), array( "'", "'", '"', '"' ), array( $text, $search ) );

		$words     = preg_split( '/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY );
		$positions = array_map( static fn( $word ) => mb_stripos( $text, $word ), $words );
		return ! $positions || in_array( false, $positions, true ) ? null : min( $positions );
	}

	/**
	 * Describes the blocks inside of a block.
	 *
	 * @since 7.3.0
	 *
	 * @param array                   $block        Block.
	 * @param string                  $path         Where the block is.
	 * @param array<string, string[]> $problems     Problems by the path of the block.
	 * @param bool                    $has_details  Whether to return the attributes instead of a short text.
	 * @return array[] Descriptions.
	 */
	private function describe_blocks( array $block, string $path, array $problems, bool $has_details ): array {
		$blocks = array();
		foreach ( $block['innerBlocks'] as $index => $inner_block ) {
			$blocks[] = $this->describe_block( $inner_block, "{$path}/{$index}", $problems, $has_details );
		}
		return $blocks;
	}

	/**
	 * Describes a block.
	 *
	 * @since 7.3.0
	 *
	 * @param array                   $block        Block.
	 * @param string                  $path         Where the block is.
	 * @param array<string, string[]> $problems     Problems by the path of the block.
	 * @param bool                    $has_details  Whether to return the attributes instead of a short text.
	 * @return array Description.
	 */
	private function describe_block( array $block, string $path, array $problems, bool $has_details ): array {
		$description = array(
			'ref'  => $block['ref'],
			'name' => $block['name'],
		);
		if ( is_string( $block['attributes']['metadata']['name'] ?? null ) ) {
			$description['label'] = $block['attributes']['metadata']['name'];
		}
		if ( $has_details && null !== $block['name'] ) {
			$result     = $this->read_attributes( $block );
			$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $block['name'] );
			$schemas    = $block_type ? WP_Block_Type_Details::get_attribute_schemas( $block_type ) : array();
			foreach ( $result['attributes'] as $name => $value ) {
				if ( isset( $schemas[ $name ]['default'] ) && $schemas[ $name ]['default'] === $value ) {
					unset( $result['attributes'][ $name ] );
				}
			}
			if ( 'core/block' === $block['name'] ) {
				// These are the inner blocks.
				unset( $result['attributes']['slots'] );
			}
			// The attributes of older markup can have other names.
			$description['attributes'] = 'outdated_markup' === ( $result['problem']['code'] ?? null ) ? array() : $result['attributes'];
		} else {
			$text                = self::get_text( $block );
			$description['text'] = $has_details ? $text : self::shorten( $text );
		}
		if ( 'core/block' === $block['name'] ) {
			$description['from_pattern'] = self::get_texts_of_pattern( $block );
		}
		$description['problems']    = $problems[ $path ] ?? array();
		$description['innerBlocks'] = $this->describe_blocks( $block, $path, $problems, $has_details );
		return array_filter( $description, static fn( $value ) => ! in_array( $value, array( null, '', array() ), true ) );
	}

	/**
	 * Returns a text that people know a block by.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Block.
	 * @return string Text, without the ones of the inner blocks.
	 */
	private static function get_text( array $block ): string {
		if ( 'core/block' === $block['name'] ) {
			$pattern = WP_Block_Pattern_Parts::get_pattern( $block['attributes']['ref'] ?? 0 );
			$text    = $pattern ? $pattern->post_title : '';
			// Its own content is in attributes, and not in the HTML.
			foreach ( (array) ( $block['attributes']['content'] ?? array() ) as $values ) {
				$values = array_filter( array_intersect_key( (array) $values, array_flip( array( 'content', 'text', 'alt', 'caption' ) ) ), 'is_string' );
				$text  .= $values ? ( '' === $text ? '' : ' | ' ) . html_entity_decode( wp_strip_all_tags( implode( ' ', $values ) ), ENT_QUOTES | ENT_HTML5 ) : '';
			}
			return $text;
		}

		// There is no space between the cells of a table, for example.
		$text = preg_replace( '~<(?=/?(?:br|cite|div|figcaption|h\d|li|p|summary|t[dhr])\b)~', ' <', WP_Block_Footnotes::add_brackets( $block['originalContent'] ) );
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5 );
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) ?? '' );
		if ( '' === $text ) {
			$processor = new WP_HTML_Tag_Processor( $block['originalContent'] );
			$text      = $processor->next_tag( 'IMG' ) ? (string) $processor->get_attribute( 'alt' ) : '';
		}
		if ( '' === $text && null !== $block['name'] && '' === trim( $block['originalContent'] ) ) {
			// Blocks that PHP renders have their text in attributes, such as the links of a menu.
			$texts = array_filter( array_intersect_key( $block['attributes'], array_flip( array( 'label', 'title', 'text', 'content' ) ) ), 'is_string' );
			$text  = html_entity_decode( wp_strip_all_tags( implode( ' ', $texts ) ), ENT_QUOTES | ENT_HTML5 );
		}
		return $text;
	}

	/**
	 * Returns the texts that an instance of a synced pattern did not replace, so that visitors see the ones of the pattern.
	 *
	 * That can be on purpose, or a sample text that someone forgot.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Instance.
	 * @return string[] Texts by the name of the content or slot.
	 */
	private static function get_texts_of_pattern( array $block ): array {
		$ref   = $block['attributes']['ref'] ?? 0;
		$parts = WP_Block_Pattern_Parts::get( $ref );
		if ( ! $parts ) {
			return array();
		}
		$own = array_keys( array_filter( (array) ( $block['attributes']['content'] ?? array() ) ) );
		foreach ( $block['innerBlocks'] as $inner_block ) {
			$own[] = $inner_block['attributes']['name'] ?? '';
		}

		// Without the blocks that an option hides.
		$blocks = wp_apply_pattern_instance( parse_blocks( WP_Block_Pattern_Parts::get_pattern( $ref )->post_content ), (array) ( $block['attributes']['options'] ?? array() ), array() );
		$find   = static function ( array $parent, bool $is_all ) use ( &$find, $parts, $own ): array {
			$texts = array();
			foreach ( $parent['innerBlocks'] as $inner_block ) {
				$metadata = $inner_block['attributes']['metadata'] ?? array();
				$slot     = _wp_get_pattern_slot( array( 'attrs' => array( 'metadata' => $metadata ) ) );
				if ( $is_all ) {
					$texts = array_merge( $texts, array( self::get_text( $inner_block ) ), $find( $inner_block, true ) );
				} elseif ( $slot ) {
					$texts[ $slot['name'] ] = implode( ' | ', array_filter( $find( $inner_block, true ), 'strlen' ) );
				} else {
					$texts += isset( $parts['content'][ $metadata['name'] ?? '' ] ) ? array( $metadata['name'] => self::get_text( $inner_block ) ) : array();
					$texts += $find( $inner_block, false );
				}
			}
			return $texts;
		};
		$texts  = array_diff_key( $find( WP_Block_Markup_Tree::parse( serialize_blocks( $blocks ) ), false ), array_flip( $own ) );
		return array_map( array( self::class, 'shorten' ), array_filter( $texts, 'strlen' ) );
	}

	/**
	 * Returns the start of a text.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text   Text.
	 * @param int    $length Optional. How many characters to keep. Default is the length for outlines.
	 * @return string Text.
	 */
	private static function shorten( string $text, int $length = self::TEXT_LENGTH ): string {
		return mb_strlen( $text ) > $length ? rtrim( mb_substr( $text, 0, $length ) ) . '…' : $text;
	}

	/**
	 * Returns the attributes of a block, also the ones in its HTML.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Block.
	 * @return array Result of `WP_Block_Markup_Validator::read_block()`.
	 */
	private function read_attributes( array $block ): array {
		return $this->validator->read_block( $block['parsed'], $block['innerBlocks'] );
	}

	/**
	 * Changes blocks.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_Block_Markup::edit()
	 *
	 * @param array[] $edits Changes.
	 * @return string|WP_Error Block markup, or an error with a message for each problem.
	 */
	public function edit( array $edits ) {
		$this->errors = new WP_Error();
		foreach ( array_values( $edits ) as $index => $edit ) {
			// Reports every reference that does not exist, not only the first one.
			foreach ( array( 'ref', 'to' ) as $key ) {
				if ( isset( $edit[ $key ] ) ) {
					$this->find( $edit[ $key ], "edits[{$index}].{$key}" );
				}
			}
		}
		if ( $this->errors->has_errors() ) {
			return $this->errors;
		}

		$this->accepted = array( $this->content );
		$this->repaired = array();
		$this->texts    = null;
		$this->replaced = array();
		foreach ( array_values( $edits ) as $index => $edit ) {
			$path = "edits[{$index}]";
			switch ( $edit['action'] ?? null ) {
				case 'update':
					$this->update( $edit, $path );
					break;
				case 'replace':
					if ( $this->replace( $edit, $path ) ) {
						$this->replaced[ $index ] = true;
					}
					break;
				case 'insert':
					$this->insert( $edit, $path );
					break;
				case 'move':
				case 'remove':
					$this->move_or_remove( $edit, $path );
					break;
				default:
					$this->errors->add( 'invalid_edit', "{$path}.action: " . __( 'This must be `update`, `replace`, `insert`, `move`, or `remove`.' ) );
			}
		}
		if ( $this->errors->has_errors() ) {
			return $this->errors;
		}

		$content = WP_Block_Markup_Tree::serialize( $this->tree );
		$this->check( $content );
		foreach ( $this->repaired as $path => list( $before, $after, $is_broken ) ) {
			$lost = $this->find_lost_content( $before, $after, $is_broken );
			if ( $lost ) {
				/* translators: %s: Texts and addresses. */
				$this->errors->add( 'content_would_be_lost', "{$path}: " . sprintf( __( 'This does not fit into the block, and would be gone: %s. In the same call, put it somewhere else, for example with `insert` of a paragraph `after` this block. If it can go, send `can_lose_content` with this update.' ), '“' . implode( '”, “', $lost ) . '”' ) );
			}
		}
		return $this->errors->has_errors() ? $this->errors : $content;
	}

	/**
	 * Returns which changes with `replace` the last `edit()` really made. With `is_any_count`, it is fine to find nothing.
	 *
	 * @since 7.3.0
	 *
	 * @return array<int, true> The indexes of the changes, as keys.
	 */
	public function get_replaced(): array {
		return $this->replaced;
	}

	/**
	 * Finds blocks that are next to each other.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $refs References, in the order of the blocks.
	 * @return array[]|WP_Error Blocks in the format of `WP_Block_Markup_Tree`, or an error.
	 */
	public function get_siblings( array $refs ) {
		$this->errors = new WP_Error();
		$paths        = array();
		foreach ( array_values( $refs ) as $index => $ref ) {
			$paths[] = $this->find( $ref, "refs[{$index}]" );
		}
		if ( $this->errors->has_errors() ) {
			return $this->errors;
		}
		foreach ( $paths as $index => $path ) {
			$expected                             = $paths[0];
			$expected[ count( $expected ) - 1 ] += $index;
			if ( $path !== $expected ) {
				$this->errors->add( 'invalid_edit', "refs[{$index}]: " . __( 'These blocks must be next to each other, in this order.' ) );
				return $this->errors;
			}
		}
		return array_map( fn( array $path ): array => $this->get_block( $path ), $paths );
	}

	/**
	 * Finds blocks of some types next to each other, anywhere in the content.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $names Names of the block types, in their order.
	 * @return array[] A list of references for each place. No block is in two of them.
	 */
	public function find_runs( array $names ): array {
		$runs = array();
		$walk = static function ( array $blocks ) use ( &$walk, &$runs, $names ): void {
			for ( $index = 0; $index < count( $blocks ); ++$index ) {
				$run = array_slice( $blocks, $index, count( $names ) );
				if ( array_column( $run, 'name' ) === $names ) {
					$runs[] = array_column( $run, 'ref' );
					$index += count( $names ) - 1;
				} else {
					$walk( $blocks[ $index ]['innerBlocks'] );
				}
			}
		};
		$walk( $this->tree['innerBlocks'] );
		return $runs;
	}

	/**
	 * Puts something else in the place of blocks that are next to each other.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $refs   References, in the order of the blocks.
	 * @param string   $markup Block markup.
	 * @return WP_Error|null Error, or null if it worked.
	 */
	public function replace_siblings( array $refs, string $markup ): ?WP_Error {
		$blocks = $this->get_siblings( $refs );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}
		$path  = $this->find( $refs[0], 'refs[0]' );
		$index = array_pop( $path );
		if ( in_array( $this->get_template_lock( $path ), array( 'all', 'insert', 'contentOnly' ), true ) ) {
			$this->add_lock_error( 'refs' );
			return $this->errors;
		}
		$parent_block = &$this->get_block( $path );
		$parent_block = WP_Block_Markup_Tree::insert( $parent_block, $index, WP_Block_Markup_Tree::parse( $markup )['innerBlocks'] );
		foreach ( $refs as $ref ) {
			$parent_block = WP_Block_Markup_Tree::remove( $parent_block, $index + 1 );
		}
		return null;
	}

	/**
	 * Returns the content after changes that were not made with `edit()`.
	 *
	 * @since 7.3.0
	 *
	 * @return string|WP_Error Block markup, or an error if there are problems that were not there before.
	 */
	public function get_content() {
		$this->errors   = new WP_Error();
		$this->accepted = array( $this->content );
		$content        = WP_Block_Markup_Tree::serialize( $this->tree );
		$this->check( $content );
		return $this->errors->has_errors() ? $this->errors : $content;
	}

	/**
	 * Turns blocks into new content.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_Block_Markup::create_content()
	 *
	 * @param array[] $blocks Blocks.
	 * @return string|WP_Error Block markup, or an error with a message for each problem.
	 */
	public function create( array $blocks ) {
		$this->errors   = new WP_Error();
		$this->accepted = array();
		if ( in_array( $this->get_template_lock( array() ), array( 'all', 'insert', 'contentOnly' ), true ) ) {
			$this->errors->add( 'locked', 'blocks: ' . __( 'New items of this type always start with the same blocks.' ) );
			return $this->errors;
		}

		$markup = $this->create_markup( $blocks, 'blocks' );
		if ( null !== $markup ) {
			$this->check( $markup );
		}
		return $this->errors->has_errors() ? $this->errors : $markup;
	}

	/**
	 * Says in a short text for people what changes do.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $edits Changes that `edit()` accepted for the same content.
	 * @return string Text.
	 */
	public function summarize( array $edits ): string {
		$messages = array(
			/* translators: %s: Name and text of a block. */
			'update' => __( 'Changed %s.' ),
			/* translators: %s: Names and texts of blocks. */
			'insert' => __( 'Added %s.' ),
			/* translators: %s: Name and text of a block. */
			'move'   => __( 'Moved %s.' ),
			/* translators: %s: Name and text of a block. */
			'remove' => __( 'Removed %s.' ),
		);

		$sentences = array();
		foreach ( $edits as $edit ) {
			if ( 'replace' === $edit['action'] ) {
				/* translators: 1: Old text. 2: New text. */
				$sentences[] = sprintf( __( 'Replaced “%1$s” with “%2$s”.' ), self::shorten( wp_strip_all_tags( $edit['find'] ), self::TITLE_LENGTH ), self::shorten( wp_strip_all_tags( $edit['replace'] ), self::TITLE_LENGTH ) );
				continue;
			}
			$blocks = 'insert' === $edit['action'] ? $edit['blocks'] : array( $this->get_block( self::find_in( $this->tree, $edit['ref'] ) ) );
			$titles = array_unique( array_map( array( self::class, 'get_title' ), $blocks ) );

			$sentences[] = sprintf( $messages[ $edit['action'] ], wp_sprintf( '%l', $titles ) );
		}

		$sentences = array_unique( $sentences );
		$more      = count( $sentences ) - self::SUMMARY_LENGTH;
		if ( $more > 0 ) {
			$sentences = array_slice( $sentences, 0, self::SUMMARY_LENGTH );
			/* translators: %s: Number of changes. */
			$sentences[] = sprintf( _n( '%s more change.', '%s more changes.', $more ), number_format_i18n( $more ) );
		}
		return implode( ' ', $sentences );
	}

	/**
	 * Returns what people call a block.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Block, also a new one that has no markup yet.
	 * @return string Name of its type, with the name or the start of the text of the block.
	 */
	public static function get_title( array $block ): string {
		$name       = (string) $block['name'];
		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		$title      = $block_type && $block_type->title ? $block_type->title : ( '' === $name ? 'HTML' : $name );
		if ( 'core/pattern' === $name ) {
			$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $block['attributes']['slug'] ?? '' );
			$text    = $pattern['title'] ?? '';
		} else {
			$text = $block['attributes']['metadata']['name'] ?? self::get_first_text( $block );
		}
		$text = is_string( $text ) ? wp_strip_all_tags( $text ) : '';
		/* translators: 1: Type of a block. 2: Name or text of the block. */
		return '' === $text ? $title : sprintf( __( '%1$s “%2$s”' ), $title, self::shorten( $text, self::TITLE_LENGTH ) );
	}

	/**
	 * Returns the text of a block, or of the first block in it that has one.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Block, also a new one that has no markup yet.
	 * @return string Text, which can have HTML.
	 */
	private static function get_first_text( array $block ): string {
		if ( isset( $block['originalContent'] ) || 'core/block' === $block['name'] ) {
			$text = self::get_text( $block );
		} else {
			$text = $block['attributes']['content'] ?? '';
			$text = is_string( $text ) ? $text : '';
		}
		foreach ( $block['innerBlocks'] ?? array() as $inner_block ) {
			$text = '' === $text ? self::get_first_text( $inner_block ) : $text;
		}
		return $text;
	}

	/**
	 * Finds problems that did not exist before.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content The new content.
	 */
	private function check( string $content ): void {
		$get_key = static function ( array $problem ): string {
			return "{$problem['code']}: {$problem['message']}";
		};

		$known = array();
		foreach ( $this->accepted as $markup ) {
			array_push( $known, ...array_map( $get_key, WP_Block_Markup::validate( $markup, $this->post_type ) ) );
		}
		$known = array_count_values( $known );
		foreach ( WP_Block_Markup::validate( $content, $this->post_type ) as $problem ) {
			$key = $get_key( $problem );
			if ( empty( $known[ $key ] ) ) {
				$this->errors->add( $problem['code'], "{$problem['path']}: {$problem['message']}" );
			} else {
				--$known[ $key ];
			}
		}
	}

	/**
	 * Finds what visitors saw in a block before it was repaired, and what is not in the content anymore.
	 *
	 * @since 7.3.0
	 *
	 * @param string $before        The HTML of the block before, without its inner blocks.
	 * @param string $after         The HTML of the block now.
	 * @param bool   $has_addresses Whether addresses of links and media count too.
	 * @return string[] Texts and addresses.
	 */
	private function find_lost_content( string $before, string $after, bool $has_addresses ): array {
		if ( $before === $after ) {
			return array();
		}
		// The same text can be there twice, and another tag can be around it now. So this counts.
		$is_less = static fn( string $part, array $old_and_new ): bool => substr_count( $old_and_new[1], $part ) < substr_count( $old_and_new[0], $part );
		$block   = array( implode( ' ', self::get_visible_parts( $before ) ), implode( ' ', self::get_visible_parts( $after ) ) );
		$lost    = array_filter( self::get_visible_parts( $before, $has_addresses ), static fn( string $part ): bool => $is_less( $part, $block ) );
		if ( ! $lost ) {
			return array();
		}
		// It can be in another block now. Reading all of them takes long, so this happens once for all changes.
		if ( null === $this->texts ) {
			$this->texts = array_map( array( self::class, 'get_all_texts' ), array( $this->content, WP_Block_Markup_Tree::serialize( $this->tree ) ) );
		}
		return array_values( array_filter( $lost, fn( string $part ): bool => $is_less( $part, $this->texts ) ) );
	}

	/**
	 * Returns what visitors see in all blocks, and the addresses of links and media.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content Block markup.
	 * @return string Texts and addresses.
	 */
	private static function get_all_texts( string $content ): string {
		$parts = array();
		$walk  = static function ( array $block ) use ( &$walk, &$parts ): void {
			array_push( $parts, ...self::get_visible_parts( $block['originalContent'] ?? '' ) );
			// Some blocks have their texts only in attributes.
			$attributes = (array) ( $block['parsed']['attrs'] ?? array() );
			array_walk_recursive(
				$attributes,
				static function ( $value ) use ( &$parts ): void {
					if ( is_string( $value ) ) {
						array_push( $parts, ...self::get_visible_parts( $value ) );
					}
				}
			);
			array_map( $walk, $block['innerBlocks'] );
		};
		$walk( WP_Block_Markup_Tree::parse( $content ) );
		return implode( ' ', $parts );
	}

	/**
	 * Returns the texts in HTML, and the addresses of its links and media.
	 *
	 * @since 7.3.0
	 *
	 * @param string $html          HTML.
	 * @param bool   $has_addresses Optional. Whether to return addresses too. Default true.
	 * @return string[] Texts and addresses.
	 */
	private static function get_visible_parts( string $html, bool $has_addresses = true ): array {
		$parts     = array();
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_token() ) {
			if ( '#text' === $processor->get_token_name() ) {
				$text    = trim( preg_replace( '/\s+/u', ' ', $processor->get_modifiable_text() ) ?? '' );
				$parts[] = preg_match( '/[^\p{P}\s]/u', $text ) ? $text : '';
			} elseif ( $has_addresses && '#tag' === $processor->get_token_type() ) {
				foreach ( array( 'href', 'src' ) as $name ) {
					$value   = $processor->get_attribute( $name );
					$parts[] = is_string( $value ) ? trim( $value ) : '';
				}
			}
		}
		return array_values( array_unique( array_filter( $parts, 'strlen' ) ) );
	}

	/**
	 * Changes the attributes of a block, and writes its markup again.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $edit Change.
	 * @param string $path Where the change is.
	 */
	private function update( array $edit, string $path ): void {
		$changes = $edit['attributes'] ?? null;
		$target  = $this->find( $edit['ref'] ?? '', "{$path}.ref" );
		if ( null === $target ) {
			return;
		}
		if ( ! is_array( $changes ) ) {
			$this->errors->add( 'invalid_edit', "{$path}.attributes: " . __( 'This must be an object with the attributes to change.' ) );
			return;
		}

		$block     = &$this->get_block( $target );
		$is_locked = ! empty( $block['attributes']['lock']['edit'] ) || array_intersect_key( $changes, array_flip( array( 'lock', 'templateLock' ) ) );
		if ( ! $is_locked && 'contentOnly' === $this->get_template_lock( array_slice( $target, 0, -1 ) ) ) {
			$block_type = WP_Block_Type_Registry::get_instance()->get_registered( (string) $block['name'] );
			$is_locked  = array_diff_key( $changes, wp_list_filter( $block_type->attributes ?? array(), array( 'role' => 'content' ) ) );
		}
		if ( $is_locked ) {
			$this->add_lock_error( $path );
			return;
		}
		$before = $block;
		$block  = $this->write_block( $block, $changes, $path );
		if ( ! $changes && empty( $edit['can_lose_content'] ) ) {
			// The update of an old block can change where a link goes, like in the editor. A broken one only loses it.
			$is_broken = null !== $before['name'] && 'invalid_markup' === ( $this->read_attributes( $before )['problem']['code'] ?? '' );

			$this->repaired[ $path ] = array( (string) ( $before['originalContent'] ?? '' ), (string) ( $block['originalContent'] ?? '' ), $is_broken );
		}
	}

	/**
	 * Replaces an exact text in one block, or in all of them.
	 *
	 * An agent does not have to send the rest of the text again, and can not change it by accident.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $edit Change.
	 * @param string $path Where the change is.
	 * @return bool Whether it changed something.
	 */
	private function replace( array $edit, string $path ): bool {
		$find = $edit['find'] ?? null;
		$new  = $edit['replace'] ?? null;
		if ( ! is_string( $find ) || '' === $find || ! is_string( $new ) ) {
			$this->errors->add( 'invalid_edit', "{$path}: " . __( '`find` and `replace` must be texts, and `find` can not be empty.' ) );
			return false;
		}
		$target = isset( $edit['ref'] ) ? $this->find( $edit['ref'], "{$path}.ref" ) : array();
		if ( null === $target ) {
			return false;
		}

		$count    = 0;
		$changes  = array();
		$has_text = false;
		$walk     = function ( array $block ) use ( &$walk, &$count, &$changes, &$has_text, $find, $new ): void {
			$name       = $block['name'] ?? null;
			$block_type = null === $name ? null : WP_Block_Type_Registry::get_instance()->get_registered( $name );
			$found      = $count;
			$changed    = $block_type ? $this->replace_in_attributes( $block_type, $this->read_attributes( $block )['attributes'], $find, $new, $count ) : array();
			if ( $changed ) {
				$changes[ $block['ref'] ] = $changed;
			} elseif ( $found === $count && isset( $block['ref'] ) && null !== self::find_words( self::get_text( $block ), wp_strip_all_tags( $find ) ) ) {
				$has_text = true;
			}
			array_map( $walk, $block['innerBlocks'] );
		};
		$walk( $this->get_block( $target ) );

		$expected = empty( $edit['is_any_count'] ) ? (int) ( $edit['count'] ?? 1 ) : $count;
		if ( $count !== $expected ) {
			if ( $count ) {
				/* translators: 1: How often the text is there. 2: How often it should be. */
				$message = sprintf( __( 'The text is there %1$d times, and not %2$d. Send `count` with this number to replace all of them, or a longer text to replace only one.' ), $count, $expected );
			} else {
				$message = __( 'The text is not there.' ) . ' ' . ( $has_text ? __( 'All of its words are, so look at the exact text with `core/content-blocks-get` and `refs`.' ) : __( 'It has to be exact, with the same letters, spaces, and quotes.' ) );
			}
			$this->errors->add( 'text_not_found', "{$path}.find: {$message}" );
			return false;
		}
		$has_half_tag = static function ( $value ) use ( &$has_half_tag ): bool {
			if ( is_array( $value ) ) {
				return (bool) array_filter( $value, $has_half_tag );
			}
			$processor = new WP_HTML_Tag_Processor( is_string( $value ) ? $value : '' );
			while ( $processor->next_token() ) {
				continue;
			}
			return $processor->paused_at_incomplete_token();
		};
		if ( str_contains( $new, '<' ) && $has_half_tag( $changes ) ) {
			$this->errors->add( 'invalid_edit', "{$path}.replace: " . __( 'This would leave a part of a tag in the text, and everything after it would be gone. Send the whole tag.' ) );
			return false;
		}
		foreach ( $changes as $ref => $attributes ) {
			$this->update( compact( 'ref', 'attributes' ), $path );
		}
		return (bool) $changes;
	}

	/**
	 * Replaces a text in the attributes of a block that people write.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type $block_type Block type.
	 * @param array         $attributes Attributes.
	 * @param string        $find       Old text.
	 * @param string        $replace    New text.
	 * @param int           $count      How often it was replaced so far. Changes.
	 * @return array The attributes that are different.
	 */
	private function replace_in_attributes( WP_Block_Type $block_type, array $attributes, string $find, string $replace, int &$count ): array {
		$in_html  = static function ( string $html ) use ( $find, $replace, &$count ): string {
			list( $old, $new ) = preg_replace( '/&(?!#?\w+;)/', '&amp;', array( $find, $replace ) );
			if ( str_contains( $old, '<' ) ) {
				$html   = str_replace( $old, $new, $html, $found );
				$count += $found;
				return $html;
			}
			// Not in a tag, such as in the address of a link.
			$parts = preg_split( '/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
			foreach ( $parts as $index => $part ) {
				if ( 0 === $index % 2 ) {
					$parts[ $index ] = str_replace( $old, $new, $part, $found );
					$count          += $found;
				}
			}
			return implode( '', $parts );
		};
		$in_plain = static function ( string $text ) use ( $find, $replace, &$count ): string {
			$text   = str_replace( $find, $replace, $text, $found );
			$count += $found;
			return $text;
		};
		$changes = array();
		foreach ( self::get_attribute_texts( $block_type, $attributes ) as list( $path, $value, $format ) ) {
			$new = 'html' === $format ? $in_html( $value ) : ( 'plain' === $format ? $in_plain( $value ) : $value );
			if ( $new !== $value ) {
				$changes += array( $path[0] => $attributes[ $path[0] ] );
				_wp_array_set( $changes, $path, $new );
			}
		}
		return $changes;
	}

	/**
	 * Returns the texts in the attributes of a block that people write, and the addresses of links.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type $block_type Block type.
	 * @param array         $attributes Attributes.
	 * @return array[] For each text, where it is as a list of keys, its value, and `html`, `plain` or `url`.
	 */
	private static function get_attribute_texts( WP_Block_Type $block_type, array $attributes ): array {
		$texts = array();
		$walk  = static function ( $value, array $path ) use ( &$walk, &$texts ): void {
			if ( is_array( $value ) ) {
				foreach ( $value as $key => $inner_value ) {
					$walk( $inner_value, array_merge( $path, array( $key ) ) );
				}
			} elseif ( is_string( $value ) ) {
				$key = end( $path );
				if ( in_array( $key, array( 'alt', 'title', 'placeholder' ), true ) ) {
					$texts[] = array( $path, $value, 'plain' );
				} elseif ( in_array( $key, array( 'content', 'text', 'caption', 'citation', 'label', 'value', 'summary' ), true ) ) {
					$texts[] = array( $path, $value, 'html' );
				} elseif ( in_array( $key, array( 'url', 'href' ), true ) ) {
					$texts[] = array( $path, $value, 'url' );
				}
			}
		};
		foreach ( WP_Block_Type_Details::get_attribute_schemas( $block_type ) as $name => $schema ) {
			$value  = $attributes[ $name ] ?? null;
			$source = $schema['source'] ?? '';
			// The only lists and objects with texts are the ones from HTML, such as the rows of a table, and the content of an
			// instance of a pattern. Others are about the design, and `slots` are the inner blocks.
			if ( null === $value || 'slots' === $name || ( is_array( $value ) && 'query' !== $source && ! ( 'core/block' === $block_type->name && 'content' === $name ) ) ) {
				continue;
			}
			if ( is_string( $value ) && ( 'rich-text' === ( $schema['type'] ?? '' ) || in_array( $source, array( 'rich-text', 'html', 'raw' ), true ) ) ) {
				$texts[] = array( array( $name ), $value, 'html' );
			} else {
				$walk( $value, array( $name ) );
			}
		}
		return $texts;
	}

	/**
	 * Goes through all blocks in the order of the content, with their texts, and changes some of these.
	 *
	 * @since 7.3.0
	 *
	 * @param callable $callback Gets the block, its texts, and why it can not be changed, or an empty string. The texts are the
	 *                           ones of `get_attribute_texts()`. HTML outside of blocks is a block without a name, with one
	 *                           text. A block whose texts nobody knows has none. Returns the new texts by the index of the old
	 *                           ones, or an empty array. The last argument has the names of the blocks around it.
	 * @return string|WP_Error Block markup, or an error with a message for each problem.
	 */
	public function map_texts( callable $callback ) {
		$this->errors   = new WP_Error();
		$this->accepted = array( $this->content );
		$changes        = array();
		$walk           = function ( array $block, $lock, array $parents ) use ( &$walk, &$changes, $callback ): void {
			$name       = $block['name'];
			$block_type = null === $name ? null : WP_Block_Type_Registry::get_instance()->get_registered( $name );
			$result     = $block_type ? $this->read_attributes( $block ) : array();
			$problem    = $result['problem']['code'] ?? '';
			$reason     = '';
			if ( null === $name ) {
				$texts = array( array( array(), $block['markup'][0], 'html' ) );
			} else {
				$texts = $block_type ? self::get_attribute_texts( $block_type, $result['attributes'] ) : array();
				if ( ! $block_type || ! WP_Block_Type_Details::can_create( $name ) || 'not_checked' === $problem ) {
					$reason = __( 'This block can only be changed in the editor.' );
				} elseif ( 'invalid_markup' === $problem ) {
					$reason = __( 'This block is broken. Open it in the editor to repair it.' );
				}
			}
			$content_attributes = wp_list_filter( $block_type->attributes ?? array(), array( 'role' => 'content' ) );
			$is_content         = ! array_diff_key( array_flip( array_unique( array_map( static fn( array $text ): string => (string) ( $text[0][0] ?? '' ), $texts ) ) ), $content_attributes );
			if ( ! empty( $block['attributes']['lock']['edit'] ) || ( 'contentOnly' === $lock && null !== $name && ! $is_content ) ) {
				$reason = __( 'Someone locked this block, so that it stays as it is.' );
			}

			$new = $callback( $block, $texts, $reason, $parents );
			if ( $new ) {
				$attributes = array();
				foreach ( $new as $index => $value ) {
					$path = $texts[ $index ][0];
					if ( ! $path ) {
						$attributes = $value;
						break;
					}
					$attributes += array( $path[0] => $result['attributes'][ $path[0] ] );
					_wp_array_set( $attributes, $path, $value );
				}
				$changes[ $block['ref'] ] = $attributes;
			}
			foreach ( $block['innerBlocks'] as $inner_block ) {
				$walk( $inner_block, $block['attributes']['templateLock'] ?? $lock, array_merge( $parents, array( $name ) ) );
			}
		};
		foreach ( $this->tree['innerBlocks'] as $block ) {
			$walk( $block, $this->get_template_lock( array() ), array() );
		}
		foreach ( $changes as $ref => $attributes ) {
			if ( is_string( $attributes ) ) {
				$block           = &$this->get_block( self::find_in( $this->tree, $ref ) );
				$block['markup'] = array( $attributes );
				unset( $block );
			} else {
				$this->update( compact( 'ref', 'attributes' ), 'content' );
			}
		}
		$content = WP_Block_Markup_Tree::serialize( $this->tree );
		if ( $changes && ! $this->errors->has_errors() ) {
			$this->check( $content );
		}
		return $this->errors->has_errors() ? $this->errors : $content;
	}

	/**
	 * Changes attributes of the first block.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_Block_Markup::change_attributes()
	 *
	 * @param array $changes Attributes to change.
	 * @return string|WP_Error Block markup, or an error.
	 */
	public function change_first_block( array $changes ) {
		$this->errors = new WP_Error();
		$block        = $this->write_block( $this->tree['innerBlocks'][0], $changes, 'blocks[0]' );
		return $this->errors->has_errors() ? $this->errors : WP_Block_Markup_Tree::serialize( $block );
	}

	/**
	 * Writes the markup of a block again.
	 *
	 * @since 7.3.0
	 *
	 * @param array   $block        Block.
	 * @param array   $changes      Attributes to change.
	 * @param string  $path         Where the change is.
	 * @param array[] $inner_blocks Optional. The first inner blocks for a block that has none. Default empty array.
	 * @return array Block. The same one if there is a problem.
	 */
	private function write_block( array $block, array $changes, string $path, array $inner_blocks = array() ): array {
		$path  .= " ({$block['name']})";
		$result = null === $block['name'] ? array() : $this->read_attributes( $block );
		if ( 'outdated_markup' === ( $result['problem']['code'] ?? null ) ) {
			$block  = $this->migrate_block( $block );
			$result = $this->read_attributes( $block );
			if ( null === $result['problem'] && ! $changes && ! $inner_blocks ) {
				return $block;
			}
		}
		$block_type = null === $block['name'] ? null : WP_Block_Type_Registry::get_instance()->get_registered( $block['name'] );
		$code       = $result['problem']['code'] ?? null;
		if ( ! $block_type || ! WP_Block_Type_Details::can_create( $block['name'] ) || in_array( $code, array( 'outdated_markup', 'not_checked' ), true ) ) {
			$this->errors->add( 'unsupported_block', "{$path}: " . __( 'This block can only be changed in the editor. It can be moved and removed here.' ) );
			return $block;
		}
		if ( 'invalid_markup' === $code && ( $changes || $inner_blocks ) ) {
			$this->errors->add( 'invalid_markup', "{$path}: " . __( 'The HTML of this block does not fit its attributes. First repair it with an update that has empty `attributes`. This removes the HTML that does not belong to the block.' ) );
			return $block;
		}

		if ( $inner_blocks ) {
			if ( WP_Block_Type_Details::is_only_in_php( $block['name'] ) ) {
				$this->errors->add( 'invalid_inner_blocks', "{$path}: " . __( 'This block cannot have inner blocks.' ) );
				return $block;
			}
			$block['innerBlocks'] = $inner_blocks;
		}
		$schemas    = WP_Block_Type_Details::get_attribute_schemas( $block_type );
		$attributes = array_diff_key( array_intersect_key( $result['attributes'], $schemas ), $changes );
		$attributes = array_merge( $attributes, array_filter( $changes, static fn( $value ) => null !== $value ) );
		$attributes = ( new WP_Block_Markup_Creator() )->get_attributes( $block_type, $attributes, $path );
		if ( is_wp_error( $attributes ) ) {
			$this->errors->merge_from( $attributes );
			return $block;
		}

		try {
			// A plugin can add attributes that only it knows.
			return WP_Block_Markup_Tree::save( array( 'attributes' => $attributes ) + $block, array_diff_key( $result['comment_attributes'], $schemas, $changes ) );
		} catch ( Throwable $error ) {
			$this->errors->add( 'invalid_attributes', "{$path}: " . __( 'The block cannot be saved with these attributes and inner blocks.' ) );
			return $block;
		}
	}

	/**
	 * Updates a block with older markup.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Block.
	 * @return array Block. The same one if only the editor can update it.
	 */
	private function migrate_block( array $block ): array {
		$markup  = WP_Block_Markup::update( WP_Block_Markup_Tree::serialize( $block ) );
		$updated = WP_Block_Markup_Tree::parse( $markup )['innerBlocks'][0];

		// The name can be a new one, and the same problem can be in another attribute.
		$this->accepted[] = $markup;

		// Keeps the inner blocks as they are, unless the update of this block changes them.
		foreach ( $updated['innerBlocks'] as $index => $inner_block ) {
			$original = $block['innerBlocks'][ $index ] ?? null;
			if ( $original && WP_Block_Markup::update( WP_Block_Markup_Tree::serialize( $original ) ) === WP_Block_Markup_Tree::serialize( $inner_block ) ) {
				$updated['innerBlocks'][ $index ] = $original;
			}
		}
		return array( 'ref' => $block['ref'] ) + $updated;
	}

	/**
	 * Adds new blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $edit Change.
	 * @param string $path Where the change is.
	 */
	private function insert( array $edit, string $path ): void {
		if ( empty( $edit['blocks'] ) || ! is_array( $edit['blocks'] ) ) {
			$this->errors->add( 'invalid_edit', "{$path}.blocks: " . __( 'This must be a list of blocks.' ) );
			return;
		}
		$markup = $this->create_markup( $edit['blocks'], "{$path}.blocks" );
		if ( null !== $markup ) {
			$this->insert_blocks( WP_Block_Markup_Tree::parse( $markup )['innerBlocks'], $edit, $path );
		}
	}

	/**
	 * Creates the markup of new blocks, with the content of patterns instead of core/pattern blocks.
	 *
	 * Synced patterns stay a reference, so that they follow the changes to the pattern.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $blocks Blocks.
	 * @param string  $path   Where the blocks are, for error messages.
	 * @return string|null Block markup, or null if there is a problem.
	 */
	private function create_markup( array $blocks, string $path ): ?string {
		$markup = ( new WP_Block_Markup_Creator() )->create( $blocks, $path );
		if ( is_wp_error( $markup ) ) {
			$this->errors->merge_from( $markup );
			return null;
		}

		return preg_replace_callback(
			'~<!-- wp:pattern (\{.*?\}) /-->~',
			function ( array $matches ): string {
				$pattern = WP_Block_Pattern_Content::get( (string) ( json_decode( $matches[1], true )['slug'] ?? '' ) );
				// The person who inserts a pattern did not write it.
				$this->accepted[] = (string) $pattern;
				return $pattern ?? $matches[0];
			},
			$markup
		);
	}

	/**
	 * Moves or removes a block.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $edit Change.
	 * @param string $path Where the change is.
	 */
	private function move_or_remove( array $edit, string $path ): void {
		$target = $this->find( $edit['ref'] ?? '', "{$path}.ref" );
		if ( null === $target ) {
			return;
		}

		$block = $this->get_block( $target );
		$lock  = $block['attributes']['lock'][ $edit['action'] ] ?? null;
		if ( $lock ?? in_array( $this->get_template_lock( array_slice( $target, 0, -1 ) ), 'move' === $edit['action'] ? array( 'all', 'contentOnly' ) : array( 'all', 'insert', 'contentOnly' ), true ) ) {
			$this->add_lock_error( $path );
			return;
		}
		if ( 'move' === $edit['action'] && isset( $edit['to'] ) && null !== self::find_in( $block, $edit['to'] ) ) {
			$this->errors->add( 'invalid_edit', "{$path}.to: " . __( 'A block cannot move inside of itself.' ) );
			return;
		}

		$index        = array_pop( $target );
		$parent_block = &$this->get_block( $target );
		$parent_block = WP_Block_Markup_Tree::remove( $parent_block, $index );
		if ( 'move' === $edit['action'] ) {
			$this->insert_blocks( array( $block ), $edit, $path );
		}
	}

	/**
	 * Adds blocks where a change asks for it.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $blocks Blocks.
	 * @param array   $edit   Change.
	 * @param string  $path   Where the change is.
	 */
	private function insert_blocks( array $blocks, array $edit, string $path ): void {
		$position  = $edit['position'] ?? 'end';
		$is_inside = in_array( $position, array( 'start', 'end' ), true );
		$target    = isset( $edit['to'] ) ? $this->find( $edit['to'], "{$path}.to" ) : array();
		if ( null === $target ) {
			return;
		}
		if ( ! $is_inside && ( ! $target || ! in_array( $position, array( 'before', 'after' ), true ) ) ) {
			$this->errors->add( 'invalid_edit', "{$path}.position: " . __( 'This must be `before` or `after` the block in `to`, or the `start` or `end` inside of it. Without `to`, it must be `start` or `end`.' ) );
			return;
		}

		$index = $is_inside ? null : array_pop( $target ) + ( 'after' === $position ? 1 : 0 );
		if ( in_array( $this->get_template_lock( $target ), array( 'all', 'insert', 'contentOnly' ), true ) ) {
			$this->add_lock_error( $path );
			return;
		}

		$parent_block = &$this->get_block( $target );
		if ( $target && ! $parent_block['innerBlocks'] ) {
			// Only the block itself knows where its inner blocks are.
			$parent_block = $this->write_block( $parent_block, array(), $path, $blocks );
			return;
		}
		$parent_block = WP_Block_Markup_Tree::insert( $parent_block, $index ?? ( 'start' === $position ? 0 : count( $parent_block['innerBlocks'] ) ), $blocks );
	}

	/**
	 * Returns the lock for the inner blocks of a block.
	 *
	 * @since 7.3.0
	 *
	 * @param int[] $path Path of the block.
	 * @return mixed Value of `templateLock`. `all`, `insert`, or `contentOnly` if there is a lock.
	 */
	private function get_template_lock( array $path ) {
		for ( ; $path; array_pop( $path ) ) {
			// The lock is also for the blocks inside, unless they have their own.
			$lock = $this->get_block( $path )['attributes']['templateLock'] ?? null;
			if ( null !== $lock ) {
				return $lock;
			}
		}
		$post_type = get_post_type_object( $this->post_type );
		return $post_type && $post_type->template ? $post_type->template_lock : false;
	}

	/**
	 * Adds the error for a change that is locked.
	 *
	 * @since 7.3.0
	 *
	 * @param string $path Where the change is.
	 */
	private function add_lock_error( string $path ): void {
		$this->errors->add( 'locked', "{$path}: " . __( 'Someone locked this block, so that it stays as it is.' ) );
	}

	/**
	 * Finds a block, and adds an error if it does not exist.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed  $ref  Reference.
	 * @param string $path Where the reference is.
	 * @return int[]|null Indexes of the block and the ones around it, or null if it does not exist.
	 */
	private function find( $ref, string $path ): ?array {
		$found = is_string( $ref ) ? self::find_in( $this->tree, $ref ) : null;
		if ( null === $found ) {
			/* translators: %s: Reference of a block. */
			$this->errors->add( 'unknown_ref', "{$path}: " . sprintf( __( 'There is no block with the reference "%s". Someone changed or removed the block after you read it. Read the blocks again.' ), is_string( $ref ) ? $ref : '' ) );
		}
		return $found;
	}

	/**
	 * Finds a block in a block.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $block Block.
	 * @param string $ref   Reference.
	 * @return int[]|null Indexes, or null if it does not exist. An empty array for the block itself.
	 */
	private static function find_in( array $block, string $ref ): ?array {
		if ( ( $block['ref'] ?? null ) === $ref ) {
			return array();
		}
		foreach ( $block['innerBlocks'] as $index => $inner_block ) {
			$path = self::find_in( $inner_block, $ref );
			if ( null !== $path ) {
				return array_merge( array( $index ), $path );
			}
		}
		return null;
	}

	/**
	 * Returns a block.
	 *
	 * @since 7.3.0
	 *
	 * @param int[] $path Indexes from `find()`. An empty array for the whole content.
	 * @return array Block, as a reference.
	 */
	private function &get_block( array $path ): array {
		$block = &$this->tree;
		foreach ( $path as $index ) {
			$block = &$block['innerBlocks'][ $index ];
		}
		return $block;
	}
}
