<?php
/**
 * Blocks API: WP_Block_Markup_Undo class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Takes one change of some content back, and keeps what somebody has changed after it.
 *
 * It gets the content before the change, right after it, and now. A block goes back if it is still as the change left it.
 * Every other block stays exactly as it is now.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Markup_Undo {

	/**
	 * Above this number of pairs of blocks, only the ones that are exactly the same are compared.
	 *
	 * @since 7.3.0
	 */
	private const MAX_PAIRS = 40000;

	/**
	 * Names of the blocks that had to stay, by their markup after the change.
	 *
	 * @since 7.3.0
	 * @var array<string, string>
	 */
	private $left = array();

	/**
	 * Markup of blocks that the change added and that stay. What they replaced does not come back next to them.
	 *
	 * @since 7.3.0
	 * @var array<string, bool>
	 */
	private $kept = array();

	/**
	 * How often the markup of a block is in the content after the change and now.
	 *
	 * @since 7.3.0
	 * @var string[]
	 */
	private $contents;

	/**
	 * Takes a change back.
	 *
	 * @since 7.3.0
	 *
	 * @param string $before    The content before the change.
	 * @param string $after     The content right after it.
	 * @param string $now       The content now.
	 * @param string $post_type Post type of the content.
	 * @return array {
	 *     @type string   $content The new content.
	 *     @type string[] $left    Names of the blocks that the change touched and that stay, because they are different now.
	 * }
	 */
	public static function take_back( string $before, string $after, string $now, string $post_type ): array {
		WP_Block_Markup::load();
		$trees          = array_map( array( WP_Block_Markup_Tree::class, 'parse' ), array( $before, $after, $now ) );
		$undo           = new self();
		$undo->contents = array( $after, $now );

		$content = WP_Block_Markup_Tree::serialize( $undo->merge( ...$trees ) );
		if ( $undo->kept ) {
			// Now it is known what stays, also in other places of the page.
			$undo->left = array();
			$content    = WP_Block_Markup_Tree::serialize( $undo->merge( ...$trees ) );
		}
		if ( $content !== $now && self::has_new_problems( $content, array( $before, $now ), $post_type ) ) {
			return array(
				'content' => $now,
				'left'    => array( __( 'All blocks' ) ),
			);
		}
		return array(
			'content' => $content,
			'left'    => array_values( $undo->left ),
		);
	}

	/**
	 * Does the same for a value in JSON, such as global styles: each key goes back on its own.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed  $before Value before the change. Null if there was none.
	 * @param mixed  $after  Value right after it.
	 * @param mixed  $now    Value now.
	 * @param string $path   Optional. Where the value is.
	 * @return array {
	 *     @type mixed    $value The new value. Null if there is none.
	 *     @type string[] $left  Paths of the values that stay, because they are different now.
	 * }
	 */
	public static function take_back_value( $before, $after, $now, string $path = '' ): array {
		$left = array();
		if ( $now === $after ) {
			$now = $before;
		} elseif ( $before !== $after && $now !== $before ) {
			$is_object = static fn( $value ): bool => null === $value || ( is_array( $value ) && ( ! $value || ! array_is_list( $value ) ) );
			if ( ! is_array( $now ) || ! $is_object( $before ) || ! $is_object( $after ) || ! $is_object( $now ) ) {
				$left[] = $path;
			} else {
				foreach ( array_keys( (array) $before + (array) $after ) as $key ) {
					$result = self::take_back_value( $before[ $key ] ?? null, $after[ $key ] ?? null, $now[ $key ] ?? null, '' === $path ? (string) $key : "{$path}.{$key}" );
					array_push( $left, ...$result['left'] );
					if ( null === $result['value'] || ( array() === $result['value'] && ! isset( $before[ $key ] ) ) ) {
						unset( $now[ $key ] );
					} else {
						$now[ $key ] = $result['value'];
					}
				}
			}
		}
		return array(
			'value' => $now,
			'left'  => $left,
		);
	}

	/**
	 * Checks if content has a problem that none of the others has.
	 *
	 * @since 7.3.0
	 *
	 * @param string   $content   Block markup.
	 * @param string[] $others    Block markup.
	 * @param string   $post_type Post type of the content.
	 * @return bool Whether it has one.
	 */
	private static function has_new_problems( string $content, array $others, string $post_type ): bool {
		$get_problems = static fn( string $markup ): array => array_map( static fn( array $problem ): string => "{$problem['code']}: {$problem['message']}", WP_Block_Markup::validate( $markup, $post_type ) );
		return (bool) array_diff( $get_problems( $content ), ...array_map( $get_problems, $others ) );
	}

	/**
	 * Takes the change back in the blocks inside of a block.
	 *
	 * @since 7.3.0
	 *
	 * @param array $before Block before the change.
	 * @param array $after  The same block after it.
	 * @param array $now    The same block now.
	 * @return array Block.
	 */
	private function merge( array $before, array $after, array $now ): array {
		$places = array();
		foreach ( $this->pair( $after['innerBlocks'], $now['innerBlocks'] ) as list( $index, $place ) ) {
			if ( null !== $index ) {
				$places[ $index ] = $place;
			}
		}

		$blocks   = $now['innerBlocks'];
		$new      = array();
		$removed  = array();
		$previous = -1;
		$is_stuck = false;
		foreach ( $this->pair( $after['innerBlocks'], $before['innerBlocks'] ) as list( $index, $old_index ) ) {
			$block = null === $index ? null : $after['innerBlocks'][ $index ];
			$old   = null === $old_index ? null : $before['innerBlocks'][ $old_index ];
			$place = null === $index ? null : $places[ $index ];
			$is    = null === $place ? null : $now['innerBlocks'][ $place ];

			if ( $block && $old && self::is_same( $block, $old ) ) {
				$is_stuck = false;
			} elseif ( ! $block ) {
				// The change removed it.
				if ( ! $is_stuck && ! $this->is_back( $old, $after, $now ) ) {
					$new[ $previous ][] = $old;
				}
			} elseif ( ! $is ) {
				// Somebody removed it, or moved it to another block.
				if ( $old || str_contains( $this->contents[1], self::get_markup( $block ) ) ) {
					$is_stuck = $is_stuck || ! $old;
					$this->leave( $block, $block, ! $old );
				}
			} elseif ( ! $old ) {
				// The change added it.
				if ( self::is_same( $is, $block ) ) {
					$removed[] = $place;
				} else {
					$is_stuck = true;
					$this->leave( $block, $is, true );
				}
			} elseif ( self::is_same( $is, $block ) && ! $this->has_kept( $old ) ) {
				$blocks[ $place ] = $old;
			} elseif ( ! self::is_same( $is, $old ) ) {
				$blocks[ $place ] = $this->merge_block( $old, $block, $is );
			}
			$previous = $place ?? $previous;
		}

		$now['innerBlocks'] = $blocks;
		// From the end, so that the places stay right. First the new ones, so that the block is never empty in between.
		krsort( $new );
		foreach ( $new as $place => $more ) {
			$now     = WP_Block_Markup_Tree::insert( $now, $place + 1, $more );
			$removed = array_map( static fn( int $index ): int => $index > $place ? $index + count( $more ) : $index, $removed );
		}
		rsort( $removed );
		foreach ( $removed as $place ) {
			$now = WP_Block_Markup_Tree::remove( $now, $place );
		}
		return $now;
	}

	/**
	 * Takes the change back in a block that somebody has changed after it.
	 *
	 * @since 7.3.0
	 *
	 * @param array $before Block before the change.
	 * @param array $after  The same block after it.
	 * @param array $now    The same block now.
	 * @return array Block.
	 */
	private function merge_block( array $before, array $after, array $now ): array {
		if ( ! $before['innerBlocks'] || ! $after['innerBlocks'] || ! $now['innerBlocks'] ) {
			$this->leave( $after, $now, false );
			return $now;
		}
		$own = self::get_own_markup( $after );
		if ( self::get_own_markup( $before ) !== $own && self::get_own_markup( $before ) !== self::get_own_markup( $now ) ) {
			if ( self::get_own_markup( $now ) === $own ) {
				// Only the blocks in it are different now.
				$start         = array_search( null, $before['markup'], true );
				$end           = count( $before['markup'] ) - array_search( null, array_reverse( $before['markup'] ), true );
				$now_start     = array_search( null, $now['markup'], true );
				$now_end       = array_search( null, array_reverse( $now['markup'] ), true );
				$now['markup'] = array_merge( array_slice( $before['markup'], 0, $start ), array_slice( $now['markup'], $now_start, count( $now['markup'] ) - $now_start - $now_end ), array_slice( $before['markup'], $end ) );
				$now           = array( 'attributes' => $before['attributes'] ) + $now;
			} else {
				$this->leave( $after, $now, false );
			}
		}
		return $this->merge( $before, $after, $now );
	}

	/**
	 * Notes a block that stays.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block    Block after the change.
	 * @param array $now      The block now.
	 * @param bool  $is_added Whether the change added it.
	 */
	private function leave( array $block, array $now, bool $is_added ): void {
		$markup                = self::get_markup( $block );
		$this->left[ $markup ] = WP_Block_Markup_Editor::get_title( $now );
		if ( $is_added ) {
			$this->kept[ $markup ] = true;
		}
	}

	/**
	 * Checks if a block that the change removed is there again, or never left, because the change only moved it.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Block.
	 * @param array $after Its parent after the change.
	 * @param array $now   Its parent now.
	 * @return bool Whether it is.
	 */
	private function is_back( array $block, array $after, array $now ): bool {
		$markup = self::get_markup( $block );
		$count  = static fn( array $blocks ): int => count( array_keys( array_map( array( self::class, 'get_markup' ), $blocks ), $markup, true ) );
		return isset( $this->kept[ $markup ] )
			|| substr_count( $this->contents[1], $markup ) > substr_count( $this->contents[0], $markup )
			|| $count( $now['innerBlocks'] ) > $count( $after['innerBlocks'] );
	}

	/**
	 * Checks if a block has one in it that the change moved somewhere else, where it stays.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Block.
	 * @return bool Whether it has.
	 */
	private function has_kept( array $block ): bool {
		foreach ( $block['innerBlocks'] as $inner_block ) {
			if ( isset( $this->kept[ self::get_markup( $inner_block ) ] ) || $this->has_kept( $inner_block ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Finds the same blocks in two versions of their parent.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $first  Blocks.
	 * @param array[] $second Blocks.
	 * @return array<array{0: int|null, 1: int|null}> Pairs of indexes, in the order of both. Null if a block is only in one.
	 */
	private function pair( array $first, array $second ): array {
		$count_first  = count( $first );
		$count_second = count( $second );
		$get_score    = $this->get_scores( $first, $second );

		// The best sum of all pairs from here to the end.
		$sums = array_fill( 0, $count_first + 1, array_fill( 0, $count_second + 1, 0 ) );
		for ( $i = $count_first - 1; $i >= 0; $i-- ) {
			for ( $j = $count_second - 1; $j >= 0; $j-- ) {
				$score            = $get_score( $i, $j );
				$sums[ $i ][ $j ] = max( $sums[ $i + 1 ][ $j ], $sums[ $i ][ $j + 1 ], $score ? $score + $sums[ $i + 1 ][ $j + 1 ] : 0 );
			}
		}

		$pairs = array();
		$i     = 0;
		$j     = 0;
		while ( $i < $count_first || $j < $count_second ) {
			$score = $i < $count_first && $j < $count_second ? $get_score( $i, $j ) : 0;
			if ( $score && $sums[ $i ][ $j ] === $score + $sums[ $i + 1 ][ $j + 1 ] ) {
				$pairs[] = array( $i++, $j++ );
			} elseif ( $i < $count_first && $sums[ $i ][ $j ] === $sums[ $i + 1 ][ $j ] ) {
				$pairs[] = array( $i++, null );
			} else {
				$pairs[] = array( null, $j++ );
			}
		}
		return $pairs;
	}

	/**
	 * Returns a function that says how much two blocks have in common.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $first  Blocks.
	 * @param array[] $second Blocks.
	 * @return callable Gets two indexes, and returns a number. 0 if it can not be the same block.
	 */
	private function get_scores( array $first, array $second ): callable {
		$markup = array_map( static fn( array $blocks ): array => array_map( array( self::class, 'get_markup' ), $blocks ), array( $first, $second ) );
		$words  = array( array(), array() );
		if ( count( $first ) * count( $second ) <= self::MAX_PAIRS ) {
			$words = array_map( static fn( array $list ): array => array_map( static fn( string $text ): array => array_flip( preg_split( '/[^\p{L}\p{N}]+/u', wp_strip_all_tags( $text ), -1, PREG_SPLIT_NO_EMPTY ) ?: array() ), $list ), $markup ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- The text can be no UTF-8.
		}
		$scores = array();
		return static function ( int $i, int $j ) use ( $first, $second, $markup, $words, &$scores ): int {
			if ( ! isset( $scores[ $i ][ $j ] ) ) {
				if ( $markup[0][ $i ] === $markup[1][ $j ] ) {
					// More than all others together.
					$score = 1000000;
				} elseif ( $first[ $i ]['name'] !== $second[ $j ]['name'] || ! $words[0] ) {
					$score = 0;
				} else {
					$all   = count( $words[0][ $i ] + $words[1][ $j ] );
					$score = 1 + ( $all ? (int) ( 100 * count( array_intersect_key( $words[0][ $i ], $words[1][ $j ] ) ) / $all ) : 0 );
				}
				$scores[ $i ][ $j ] = $score;
			}
			return $scores[ $i ][ $j ];
		};
	}

	/**
	 * Whether two blocks have the same markup.
	 *
	 * @since 7.3.0
	 *
	 * @param array $first  Block.
	 * @param array $second Block.
	 */
	private static function is_same( array $first, array $second ): bool {
		return self::get_markup( $first ) === self::get_markup( $second );
	}

	/**
	 * Returns the markup of a block, without the space around it.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Block.
	 */
	private static function get_markup( array $block ): string {
		return trim( WP_Block_Markup_Tree::serialize( $block ) );
	}

	/**
	 * Returns the markup of a block without the blocks in it.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Block.
	 */
	private static function get_own_markup( array $block ): string {
		return implode( '', array_filter( $block['markup'], static fn( ?string $part ): bool => null !== $part && '' !== trim( $part ) ) );
	}
}
