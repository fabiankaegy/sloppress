<?php
/**
 * Blocks API: WP_Block_Markup_Tree class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Turns block markup into blocks that can be changed, and back.
 *
 * Blocks that do not change keep their exact source, because parsing and serializing them with
 * `serialize_blocks()` can change it.
 *
 * Blocks are arrays with the `name`, `attributes`, `innerBlocks`, and `originalContent`, which the
 * compiled `migrate` functions use, with the `parsed` block from `parse_blocks()`, and with the
 * `markup`: a list of strings, with null in the place of each inner block. Blocks that a `migrate`
 * function creates have no `markup` yet. `saved` has the attributes that the `markup` was written from.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Markup_Tree {

	/**
	 * Stands for the inner blocks when a block is saved. A block cannot have this in its own HTML.
	 *
	 * @since 7.3.0
	 */
	const INNER_BLOCKS = '<!-- wp:inner-blocks /-->';

	/**
	 * Parses block markup.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content Block markup.
	 * @return array A block without a name, with the blocks inside of it. HTML outside of blocks is also
	 *               a block without a name.
	 */
	public static function parse( string $content ): array {
		$comments  = array();
		$processor = new WP_Block_Processor( $content );
		while ( $processor->next_delimiter() ) {
			if ( WP_Block_Processor::CLOSER !== $processor->get_delimiter_type() ) {
				$span       = $processor->get_span();
				$comments[] = substr( $content, $span->start, $span->length );
			}
		}

		$root = array(
			'name'        => null,
			'markup'      => array(),
			'innerBlocks' => array(),
		);
		foreach ( parse_blocks( $content ) as $parsed ) {
			if ( null === $parsed['blockName'] && '' === trim( $parsed['innerHTML'] ) ) {
				$root['markup'][] = $parsed['innerHTML'];
			} else {
				$root['markup'][]      = null;
				$root['innerBlocks'][] = self::convert( $parsed, $comments );
			}
		}
		return $root;
	}

	/**
	 * Converts a parsed block and its inner blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array    $parsed   Parsed block.
	 * @param string[] $comments Opening comments of the blocks that are not converted yet, in the order of the document.
	 * @return array Block.
	 */
	private static function convert( array $parsed, array &$comments ): array {
		$markup = $parsed['innerContent'];
		if ( null !== $parsed['blockName'] ) {
			$comment = array_shift( $comments );
			array_unshift( $markup, $comment );
			if ( ! str_ends_with( $comment, '/-->' ) ) {
				$markup[] = '<!-- /wp:' . strip_core_block_namespace( $parsed['blockName'] ) . ' -->';
			}
		}

		$inner_blocks = array();
		foreach ( $parsed['innerBlocks'] as $inner_block ) {
			$inner_blocks[] = self::convert( $inner_block, $comments );
		}
		return array(
			'name'            => $parsed['blockName'],
			'attributes'      => $parsed['attrs'] ?? array(),
			'innerBlocks'     => $inner_blocks,
			'originalContent' => trim( $parsed['innerHTML'] ),
			'parsed'          => $parsed,
			'markup'          => $markup,
		);
	}

	/**
	 * Returns the markup of a block and its inner blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Block.
	 * @return string Block markup.
	 */
	public static function serialize( array $block ): string {
		$markup = '';
		$index  = 0;
		foreach ( $block['markup'] as $part ) {
			$markup .= $part ?? self::serialize( $block['innerBlocks'][ $index++ ] );
		}
		return $markup;
	}

	/**
	 * Writes the markup of a block from its attributes, and of the inner blocks that have none yet.
	 *
	 * @since 7.3.0
	 *
	 * @throws UnexpectedValueException If the block cannot be saved without losing something.
	 *
	 * @param array $block   Block.
	 * @param array $unknown Optional. Attributes that the block does not know, such as from a plugin. They stay in
	 *                       the block comment. Default empty array.
	 * @return array Block.
	 */
	public static function save( array $block, array $unknown = array() ): array {
		foreach ( $block['innerBlocks'] as $index => $inner_block ) {
			if ( ! isset( $inner_block['markup'] ) ) {
				$block['innerBlocks'][ $index ] = self::save( $inner_block );
			}
		}

		$version    = WP_Block_Save_Functions::get_version( WP_Block_Type_Registry::get_instance()->get_registered( $block['name'] ) );
		$count      = count( $block['innerBlocks'] );
		$inner_html = $count ? self::INNER_BLOCKS : '';
		$html       = WP_Block_Save_Functions::save( $version, $block['attributes'], $inner_html );
		if ( substr_count( $html, self::INNER_BLOCKS ) !== min( 1, $count ) || ! WP_Block_HTML_Node::can_be_saved( str_replace( self::INNER_BLOCKS, '', $html ) ) ) {
			throw new UnexpectedValueException( 'The block cannot be saved.' );
		}

		// A plugin can add attributes to blocks, but not to their older versions here. Keep these, unless they change the HTML.
		$known = array_intersect_key( $unknown, $version['attributes'] );
		if ( $known && WP_Block_Save_Functions::save( $version, $block['attributes'] + $known, $inner_html ) === $html ) {
			$block['attributes'] += $known;
		}

		$attributes = WP_Block_Save_Functions::get_comment_attributes( $block['attributes'], $version['attributes'] );
		// Parsing the comment turned empty objects into arrays.
		$original = preg_match( '~\{.*\}~s', $block['markup'][0] ?? '', $matches ) ? json_decode( $matches[0] ) : null;
		foreach ( $attributes + array_diff_key( $unknown, $version['attributes'] ) as $name => $value ) {
			$attributes[ $name ] = self::restore_objects( $value, $original->$name ?? null );
		}

		// Keeps the indentation, so that only what changed is different.
		preg_match( '/^\s+(?=\S)/', $block['parsed']['innerHTML'] ?? '', $start );
		preg_match( '/(?<=\S)\s+$/', $block['parsed']['innerHTML'] ?? '', $end );
		$html            = '' === $html ? '' : ( $start[0] ?? "\n" ) . $html . ( $end[0] ?? "\n" );
		$markup          = get_comment_delimited_block_content( $block['name'], $attributes, $html );
		$block['markup'] = explode( self::INNER_BLOCKS, $markup );
		$block['parsed'] = parse_blocks( implode( '', $block['markup'] ) )[0];

		$block['originalContent'] = trim( $block['parsed']['innerHTML'] );
		$block['saved']           = $block['attributes'];
		if ( $count ) {
			array_splice( $block['markup'], 1, 0, self::get_places( $count ) );
		}
		return $block;
	}

	/**
	 * Adds blocks to a block that has other inner blocks, or to the content.
	 *
	 * @since 7.3.0
	 *
	 * @param array   $parent_block Block.
	 * @param int     $index        Index of the first new block.
	 * @param array[] $blocks       Blocks to add.
	 * @return array Block.
	 */
	public static function insert( array $parent_block, int $index, array $blocks ): array {
		$places = self::get_places( count( $blocks ) );
		$count  = count( $parent_block['innerBlocks'] );
		if ( 0 === $count ) {
			$parent_block['markup'] = $places;
		} elseif ( $index < $count ) {
			array_splice( $parent_block['markup'], self::get_place( $parent_block, $index ), 0, array_merge( $places, array( "\n\n" ) ) );
		} else {
			array_splice( $parent_block['markup'], self::get_place( $parent_block, $count - 1 ) + 1, 0, array_merge( array( "\n\n" ), $places ) );
		}
		array_splice( $parent_block['innerBlocks'], $index, 0, $blocks );
		return $parent_block;
	}

	/**
	 * Removes an inner block, and the space around it.
	 *
	 * @since 7.3.0
	 *
	 * @param array $parent_block Block.
	 * @param int   $index        Index of the inner block.
	 * @return array Block.
	 */
	public static function remove( array $parent_block, int $index ): array {
		$markup = $parent_block['markup'];
		$place  = self::get_place( $parent_block, $index );
		if ( 0 === $index && isset( $markup[ $place + 1 ] ) ) {
			$markup[ $place + 1 ] = ltrim( $markup[ $place + 1 ] );
		} elseif ( isset( $markup[ $place - 1 ] ) ) {
			$markup[ $place - 1 ] = rtrim( $markup[ $place - 1 ] );
		}
		array_splice( $markup, $place, 1 );
		if ( isset( $markup[ $place - 1 ], $markup[ $place ] ) && ( $place > 1 || null === $parent_block['name'] ) ) {
			// The next block that is removed has to find all of the space. The first part of a block is its comment.
			array_splice( $markup, $place - 1, 2, $markup[ $place - 1 ] . $markup[ $place ] );
		}
		array_splice( $parent_block['innerBlocks'], $index, 1 );
		$parent_block['markup'] = $markup;
		return $parent_block;
	}

	/**
	 * Returns markup with only the places of inner blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param int $count Number of blocks.
	 * @return array<string|null> Markup.
	 */
	private static function get_places( int $count ): array {
		return array_slice( array_merge( ...array_fill( 0, $count, array( "\n\n", null ) ) ), 1 );
	}

	/**
	 * Returns the index of an inner block in the markup.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Block.
	 * @param int   $index Index of the inner block.
	 * @return int Index.
	 */
	private static function get_place( array $block, int $index ): int {
		return array_keys( $block['markup'], null, true )[ $index ];
	}

	/**
	 * Changes empty arrays to objects if they were objects before, so that JSON has `{}` instead of `[]`.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $value    Value.
	 * @param mixed $original The value before, with objects instead of arrays.
	 * @return mixed Value.
	 */
	private static function restore_objects( $value, $original ) {
		if ( array() === $value && $original instanceof stdClass ) {
			return new stdClass();
		}
		if ( is_array( $value ) ) {
			$original = (array) $original;
			foreach ( $value as $key => $member ) {
				$value[ $key ] = self::restore_objects( $member, $original[ $key ] ?? null );
			}
		}
		return $value;
	}
}
