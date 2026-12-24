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
	 * What someone chose for conflicts.
	 *
	 * @since 7.3.0
	 * @var array<string, string>
	 */
	private static array $choices = array();

	/**
	 * Merges two versions that come from the same content.
	 *
	 * @since 7.3.0
	 *
	 * @param string $base Content that both versions come from.
	 * @param string $ours One version. It wins where there is a conflict.
	 * @param string $live The other version.
	 * @param array<string, string> $choices Optional. What someone chose for conflicts, by their `id`: `ours`,
	 *                                       `live`, or `new:` and block markup.
	 * @return array {
	 *     @type string  $content   Block markup with both changes.
	 *     @type array[] $conflicts What both changed, each with an `id`, and the block markup of `base`, `ours`,
	 *                              and `live`.
	 * }
	 */
	public static function merge( string $base, string $ours, string $live, array $choices = array() ): array {
		WP_Block_Markup::load();
		self::$choices = $choices;
		$conflicts     = array();
		$content       = self::merge_block(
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
			return self::choose( $sources, $conflicts );
		}
		$blocks = self::merge_list( $base['innerBlocks'], $ours['innerBlocks'], $live['innerBlocks'], $conflicts );
		return $frame[0] . implode( "\n\n", $blocks ) . $frame[1];
	}

	/**
	 * Returns an ID for a conflict. It is another one when one of the versions changes again.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $versions The base, our version, and the live one.
	 * @return string ID.
	 */
	public static function get_conflict_id( array $versions ): string {
		return md5( implode( "\0", $versions ) );
	}

	/**
	 * Returns the version that someone chose, or adds a conflict.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $versions  The base, our version, and the live one.
	 * @param array[]  $conflicts Conflicts, which this adds to.
	 * @return string One of the versions.
	 */
	private static function choose( array $versions, array &$conflicts ): string {
		$id = self::get_conflict_id( $versions );
		if ( isset( self::$choices[ $id ] ) ) {
			$choice = self::$choices[ $id ];
			return str_starts_with( $choice, 'new:' ) ? substr( $choice, 4 ) : $versions[ 'live' === $choice ? 2 : 1 ];
		}
		$conflicts[] = array( 'id' => $id ) + array_combine( array( 'base', 'ours', 'live' ), $versions );
		return $versions[1];
	}

	/**
	 * Returns the blocks around a part of the content.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content Block markup.
	 * @param string $part    Block markup of one or more blocks in it.
	 * @return string[]|null Block markup of the block before and the one after it, or null if the part is not there.
	 */
	public static function get_neighbors( string $content, string $part ): ?array {
		WP_Block_Markup::load();
		$find = static function ( array $blocks ) use ( &$find, $part ): ?array {
			$sources = array_map( array( WP_Block_Markup_Tree::class, 'serialize' ), $blocks );
			for ( $start = 0, $count = count( $sources ); $start < $count; $start++ ) {
				$joined = '';
				for ( $end = $start; $end < $count && strlen( $joined ) < strlen( $part ); $end++ ) {
					$joined .= ( '' === $joined ? '' : "\n\n" ) . $sources[ $end ];
				}
				if ( $joined === $part ) {
					return array( $sources[ $start - 1 ] ?? '', $sources[ $end ] ?? '' );
				}
				$inside = $find( $blocks[ $start ]['innerBlocks'] );
				if ( $inside ) {
					return $inside;
				}
			}
			return null;
		};
		return '' === $part ? null : $find( WP_Block_Markup_Tree::parse( $content )['innerBlocks'] );
	}

	/**
	 * Lists what is different in the second version, as changes that can be accepted one by one.
	 *
	 * When only something inside of a block changed, it is that inner block.
	 *
	 * @since 7.3.0
	 *
	 * @param string $from Block markup.
	 * @param string $to   Block markup.
	 * @return array[] For each change, an `id`, the `kind` (`added`, `changed`, or `removed`), and the block markup `from` and
	 *                 `to`. The ID stays the same when a note is added to the block.
	 */
	public static function get_changes( string $from, string $to ): array {
		$changes = array();
		self::walk( $from, $to, null, $changes );
		return $changes;
	}

	/**
	 * Returns the first version with some of the changes of the second one.
	 *
	 * @since 7.3.0
	 *
	 * @param string   $from Block markup.
	 * @param string   $to   Block markup.
	 * @param string[] $ids  IDs of the changes to take.
	 * @return string Block markup.
	 */
	public static function pick( string $from, string $to, array $ids ): string {
		$changes = array();
		return self::walk( $from, $to, $ids, $changes );
	}

	/**
	 * Goes through both versions of the content.
	 *
	 * @since 7.3.0
	 *
	 * @param string        $from    Block markup.
	 * @param string        $to      Block markup.
	 * @param string[]|null $ids     IDs of the changes to take, or null for all.
	 * @param array[]       $changes The changes, which this adds to.
	 * @return string Block markup.
	 */
	private static function walk( string $from, string $to, ?array $ids, array &$changes ): string {
		WP_Block_Markup::load();
		return implode( "\n\n", self::walk_lists( WP_Block_Markup_Tree::parse( $from )['innerBlocks'], WP_Block_Markup_Tree::parse( $to )['innerBlocks'], $ids, $changes ) );
	}

	/**
	 * Goes through both versions of a list of blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array[]       $from    Blocks.
	 * @param array[]       $to      Blocks.
	 * @param string[]|null $ids     IDs of the changes to take, or null for all.
	 * @param array[]       $changes The changes, which this adds to.
	 * @return string[] Block markup of each block.
	 */
	private static function walk_lists( array $from, array $to, ?array $ids, array &$changes ): array {
		$serialize = array( WP_Block_Markup_Tree::class, 'serialize' );
		$sources   = array_map( $serialize, $from );
		$same      = self::find_same( $sources, array_map( $serialize, $to ) );
		$at        = array( 0, 0 );
		$result    = array();
		$add       = static function ( string $kind, ?array $before, ?array $after ) use ( $serialize, $ids, &$changes, &$result ): void {
			$old = $before ? $serialize( $before ) : '';
			$new = $after ? $serialize( $after ) : '';
			if ( $before && $after && self::remove_notes( $old ) === self::remove_notes( $new ) ) {
				$result[] = $new;
				return;
			}
			$id = md5( $kind . "\0" . self::remove_notes( $old ) . "\0" . self::remove_notes( $new ) );
			while ( in_array( $id, array_column( $changes, 'id' ), true ) ) {
				// The same change twice, such as two equal new blocks.
				$id = md5( $id );
			}
			$changes[] = array(
				'id'   => $id,
				'kind' => $kind,
				'from' => $old,
				'to'   => $new,
			);
			$source    = null === $ids || in_array( $id, $ids, true ) ? $new : $old;
			if ( '' !== $source ) {
				$result[] = $source;
			}
		};

		for ( $index = 0, $count = count( $from ); $index <= $count; $index++ ) {
			if ( $index < $count && ! isset( $same[ $index ] ) ) {
				continue;
			}
			$end = $index < $count ? array( $index, $same[ $index ] ) : array( $count, count( $to ) );
			$old = array_slice( $from, $at[0], $end[0] - $at[0] );
			$new = array_slice( $to, $at[1], $end[1] - $at[1] );

			$is_aligned = count( $old ) === count( $new );
			foreach ( $new as $offset => $block ) {
				$found = null;
				foreach ( $old as $key => $candidate ) {
					if ( self::is_same_block( $candidate, $block, $is_aligned && $key === $offset ) ) {
						$found = $key;
						break;
					}
				}
				if ( null === $found ) {
					$add( 'added', null, $block );
					continue;
				}
				// Blocks keep their order, so the ones before it are gone.
				foreach ( $old as $key => $candidate ) {
					unset( $old[ $key ] );
					if ( $key === $found ) {
						break;
					}
					$add( 'removed', $candidate, null );
				}
				$frame = self::get_frame( $block );
				if ( $frame && self::get_frame( $candidate ) === $frame ) {
					$result[] = $frame[0] . implode( "\n\n", self::walk_lists( $candidate['innerBlocks'], $block['innerBlocks'], $ids, $changes ) ) . $frame[1];
				} else {
					$add( 'changed', $candidate, $block );
				}
			}
			foreach ( $old as $candidate ) {
				$add( 'removed', $candidate, null );
			}
			if ( $index < $count ) {
				$result[] = $sources[ $index ];
			}
			$at = array( $end[0] + 1, $end[1] + 1 );
		}
		return $result;
	}

	/**
	 * Returns block markup without the IDs of notes, to compare it.
	 *
	 * @since 7.3.0
	 *
	 * @param string $markup Block markup.
	 * @return string Block markup.
	 */
	private static function remove_notes( string $markup ): string {
		if ( ! str_contains( $markup, '"noteId"' ) ) {
			return $markup;
		}
		$clean = static function ( array $block ) use ( &$clean ): array {
			unset( $block['attrs']['metadata']['noteId'] );
			if ( empty( $block['attrs']['metadata'] ) ) {
				unset( $block['attrs']['metadata'] );
			}
			$block['innerBlocks'] = array_map( $clean, $block['innerBlocks'] );
			return $block;
		};
		return serialize_blocks( array_map( $clean, parse_blocks( $markup ) ) );
	}

	/**
	 * Adds a note to a block, like the editor does.
	 *
	 * @since 7.3.0
	 *
	 * @param string $markup  Block markup of one block.
	 * @param int    $note_id ID of the note.
	 * @return string Block markup, which is the same if this is not a block.
	 */
	public static function add_note( string $markup, int $note_id ): string {
		$block = parse_blocks( $markup )[0] ?? null;
		if ( ! $block || null === $block['blockName'] ) {
			return $markup;
		}
		$ids = array_unique( array( ...array_map( 'intval', (array) ( $block['attrs']['metadata']['noteId'] ?? array() ) ), $note_id ) );

		$block['attrs']['metadata']['noteId'] = 1 === count( $ids ) ? $note_id : array_values( $ids );
		return serialize_block( $block );
	}

	/**
	 * Returns whether a block is probably another version of the first one, and not a new one.
	 *
	 * @since 7.3.0
	 *
	 * @param array $before       Block.
	 * @param array $after        Block.
	 * @param bool  $is_same_spot Whether it is at the same place, and nothing was added or removed around it.
	 * @return bool Whether it is.
	 */
	private static function is_same_block( array $before, array $after, bool $is_same_spot ): bool {
		if ( $before['name'] !== $after['name'] ) {
			return false;
		}
		if ( $is_same_spot ) {
			return true;
		}
		// Only the start, because this gets slow with long texts.
		similar_text(
			substr( wp_strip_all_tags( WP_Block_Markup_Tree::serialize( $before ) ), 0, 1000 ),
			substr( wp_strip_all_tags( WP_Block_Markup_Tree::serialize( $after ) ), 0, 1000 ),
			$percent
		);
		return $percent > 50;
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
				$chosen = self::choose( array_map( static fn( array $part ): string => implode( "\n\n", $part ), $parts ), $conflicts );
				if ( '' !== $chosen ) {
					$merged[] = $chosen;
				}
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
