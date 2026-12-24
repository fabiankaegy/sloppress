<?php
/**
 * Blocks API: WP_Block_Merge class
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Brings together two changes to the same content, block by block.
 *
 * Changes to different blocks are both kept. When both changed the same block, nobody can know what is right, so
 * that is a conflict.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Merge {
	/**
	 * Merges two versions that come from the same content.
	 *
	 * @since 7.3.0
	 *
	 * @param string $base Content that both versions come from.
	 * @param string $ours One version. It wins where there is a conflict.
	 * @param string $live The other version.
	 * @return array {
	 *     @type string  $content   Block markup with both changes.
	 *     @type array[] $conflicts What both changed, each with the block markup of `base`, `ours`, and `live`.
	 * }
	 */
	public static function merge( string $base, string $ours, string $live ): array {
		WP_Block_Markup::load();
		$conflicts = array();
		$content   = self::merge_block(
			WP_Block_Markup_Tree::parse( $base ),
			WP_Block_Markup_Tree::parse( $ours ),
			WP_Block_Markup_Tree::parse( $live ),
			$conflicts
		);
		return array(
			'content'   => $content,
			'conflicts' => $conflicts,
		);
	}

	/**
	 * Merges two versions of one block, and of the blocks inside of it.
	 *
	 * @since 7.3.0
	 *
	 * @param array   $base      Block.
	 * @param array   $ours      Block.
	 * @param array   $live      Block.
	 * @param array[] $conflicts Conflicts, which this adds to.
	 * @return string Block markup.
	 */
	private static function merge_block( array $base, array $ours, array $live, array &$conflicts ): string {
		$sources = array_map( array( WP_Block_Markup_Tree::class, 'serialize' ), array( $base, $ours, $live ) );
		if ( $sources[1] === $sources[0] || $sources[1] === $sources[2] ) {
			return $sources[2];
		}
		if ( $sources[2] === $sources[0] ) {
			return $sources[1];
		}

		$frames = array_map( array( self::class, 'get_frame' ), array( $base, $ours, $live ) );
		$frame  = $frames[1] === $frames[0] ? $frames[2] : $frames[1];
		if ( in_array( null, $frames, true ) || ( $frames[1] !== $frames[0] && $frames[2] !== $frames[0] && $frames[1] !== $frames[2] ) ) {
			$conflicts[] = array_combine( array( 'base', 'ours', 'live' ), $sources );
			return $sources[1];
		}
		$blocks = self::merge_list( $base['innerBlocks'], $ours['innerBlocks'], $live['innerBlocks'], $conflicts );
		return $frame[0] . implode( "\n\n", $blocks ) . $frame[1];
	}

	/**
	 * Returns the markup of a block around its inner blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Block.
	 * @return string[]|null The markup before and after the inner blocks, or null if the block has none, or if
	 *                       there is something between them.
	 */
	private static function get_frame( array $block ): ?array {
		$first = array_search( null, $block['markup'], true );
		if ( false === $first ) {
			return null === $block['name'] && ! array_filter( array_map( 'trim', $block['markup'] ) ) ? array( '', '' ) : null;
		}
		$last = max( array_keys( $block['markup'], null, true ) );
		foreach ( array_slice( $block['markup'], $first, $last - $first ) as $part ) {
			if ( null !== $part && '' !== trim( $part ) ) {
				return null;
			}
		}
		return array(
			implode( '', array_slice( $block['markup'], 0, $first ) ),
			implode( '', array_slice( $block['markup'], $last + 1 ) ),
		);
	}

	/**
	 * Merges two versions of a list of blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $base      Blocks.
	 * @param array[] $ours      Blocks.
	 * @param array[] $live      Blocks.
	 * @param array[] $conflicts Conflicts, which this adds to.
	 * @return string[] Block markup of each block.
	 */
	private static function merge_list( array $base, array $ours, array $live, array &$conflicts ): array {
		$serialize = array( WP_Block_Markup_Tree::class, 'serialize' );
		$sources   = array_map( static fn( array $blocks ): array => array_map( $serialize, $blocks ), array( $base, $ours, $live ) );
		$in_ours   = self::find_same( $sources[0], $sources[1] );
		$in_live   = self::find_same( $sources[0], $sources[2] );
		$merged    = array();
		$at        = array( 0, 0, 0 );

		// Between two blocks that nobody changed, there is a part that one or both of them changed.
		for ( $index = 0, $count = count( $base ); $index <= $count; $index++ ) {
			if ( $index < $count && ! isset( $in_ours[ $index ], $in_live[ $index ] ) ) {
				continue;
			}
			$end   = $index < $count ? array( $index, $in_ours[ $index ], $in_live[ $index ] ) : array( $count, count( $ours ), count( $live ) );
			$parts = array();
			foreach ( $sources as $key => $source ) {
				$parts[] = array_slice( $source, $at[ $key ], $end[ $key ] - $at[ $key ] );
			}
			if ( $parts[1] === $parts[0] || $parts[1] === $parts[2] ) {
				array_push( $merged, ...$parts[2] );
			} elseif ( $parts[2] === $parts[0] ) {
				array_push( $merged, ...$parts[1] );
			} elseif ( count( $parts[0] ) === count( $parts[1] ) && count( $parts[0] ) === count( $parts[2] ) ) {
				foreach ( array_keys( $parts[0] ) as $offset ) {
					$merged[] = self::merge_block( $base[ $at[0] + $offset ], $ours[ $at[1] + $offset ], $live[ $at[2] + $offset ], $conflicts );
				}
			} else {
				$conflicts[] = array_combine( array( 'base', 'ours', 'live' ), array_map( static fn( array $part ): string => implode( "\n\n", $part ), $parts ) );
				array_push( $merged, ...$parts[1] );
			}
			if ( $index < $count ) {
				$merged[] = $sources[0][ $index ];
				$at       = array( $end[0] + 1, $end[1] + 1, $end[2] + 1 );
			}
		}
		return $merged;
	}

	/**
	 * Finds the blocks that are the same in two lists, in the same order.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $from Block markup of each block.
	 * @param string[] $to   Block markup of each block.
	 * @return array<int, int> The place in the second list, by the place in the first one.
	 */
	private static function find_same( array $from, array $to ): array {
		$lengths = array_fill( 0, count( $from ) + 1, array_fill( 0, count( $to ) + 1, 0 ) );
		for ( $i = count( $from ) - 1; $i >= 0; $i-- ) {
			for ( $j = count( $to ) - 1; $j >= 0; $j-- ) {
				$lengths[ $i ][ $j ] = $from[ $i ] === $to[ $j ]
					? $lengths[ $i + 1 ][ $j + 1 ] + 1
					: max( $lengths[ $i + 1 ][ $j ], $lengths[ $i ][ $j + 1 ] );
			}
		}
		$same = array();
		$i    = 0;
		$j    = 0;
		while ( $i < count( $from ) && $j < count( $to ) ) {
			if ( $from[ $i ] === $to[ $j ] ) {
				$same[ $i++ ] = $j++;
			} elseif ( $lengths[ $i + 1 ][ $j ] >= $lengths[ $i ][ $j + 1 ] ) {
				++$i;
			} else {
				++$j;
			}
		}
		return $same;
	}
}
