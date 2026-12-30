<?php
/**
 * Blocks API: WP_Block_Markup_Updater class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Updates blocks with older markup, like the block editor does when it loads and saves a post.
 *
 * The rules for this are in `gutenberg/packages/blocks/src/api/parser/`.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Markup_Updater {

	/**
	 * How often a block can change. The editor migrates some blocks again every time.
	 *
	 * @since 7.3.0
	 */
	const MAX_STEPS = 5;

	/**
	 * Finds the versions of blocks.
	 *
	 * @since 7.3.0
	 * @var WP_Block_Markup_Validator
	 */
	private $validator;

	/**
	 * Whether a block was updated.
	 *
	 * @since 7.3.0
	 * @var bool
	 */
	private $has_changes = false;

	/**
	 * Updates the blocks in block markup.
	 *
	 * The editor only does one step each time someone opens a post, and some blocks need several.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_Block_Markup::update()
	 *
	 * @param string $content Block markup.
	 * @return string Block markup.
	 */
	public function update( string $content ): string {
		$this->validator = new WP_Block_Markup_Validator();

		for ( $step = 0; $step < self::MAX_STEPS; $step++ ) {
			$updated = $this->update_once( $content );
			if ( $updated === $content ) {
				break;
			}
			$content = $updated;
		}
		return $content;
	}

	/**
	 * Updates each block like the editor does when it opens a post.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content Block markup.
	 * @return string Block markup.
	 */
	private function update_once( string $content ): string {
		$this->has_changes = false;

		$tree                = WP_Block_Markup_Tree::parse( $content );
		$tree['innerBlocks'] = array_map( array( $this, 'update_block' ), $tree['innerBlocks'] );
		return $this->has_changes ? WP_Block_Markup_Tree::serialize( $tree ) : $content;
	}

	/**
	 * Updates a block and its inner blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Block.
	 * @return array Block.
	 */
	private function update_block( array $block ): array {
		if ( null === $block['name'] ) {
			return $block;
		}
		$block['innerBlocks'] = array_map( array( $this, 'update_block' ), $block['innerBlocks'] );

		$result              = $this->validator->read_block( $block['parsed'], $block['innerBlocks'] );
		$block['name']       = $result['name'];
		$block['attributes'] = $result['attributes'];
		$block['saved']      = $result['attributes'];
		if (
			null === $block['parsed']['attrs'] ||
			! $result['is_complete'] ||
			'outdated_markup' !== ( $result['problem']['code'] ?? null )
		) {
			return $block;
		}

		try {
			$updated = $block;
			foreach ( $result['older_versions'] as $older ) {
				list( $updated['attributes'], $updated['innerBlocks'] ) = WP_Block_Save_Functions::migrate( $older['version'], $older['attributes'], $updated['innerBlocks'] );
			}
			$updated['innerBlocks'] = array_map( array( $this, 'save_changed_block' ), $updated['innerBlocks'] );
			$updated = WP_Block_Markup_Tree::save( $updated, $result['older_versions'] ? array_diff_key( $result['comment_attributes'], $result['older_attributes'] ) : array() );

			// The editor also saves some blocks that it cannot load again.
			if ( 'invalid_markup' === ( $this->validator->read_block( $updated['parsed'], $updated['innerBlocks'] )['problem']['code'] ?? null ) ) {
				return $block;
			}
		} catch ( Throwable $error ) {
			// The editor may still be able to do this.
			return $block;
		}
		$this->has_changes = true;
		return $updated;
	}

	/**
	 * Writes the markup of an inner block again if a `migrate` function changed its attributes.
	 *
	 * Otherwise, the block would keep its source, and the change would be lost.
	 *
	 * @since 7.3.0
	 *
	 * @throws UnexpectedValueException If the block cannot be saved without losing something.
	 *
	 * @param array $block Block.
	 * @return array Block.
	 */
	private function save_changed_block( array $block ): array {
		// A block that a `migrate` function created has no markup yet, and gets it with the block around it.
		if ( ! isset( $block['markup'], $block['name'] ) ) {
			return $block;
		}
		$block['innerBlocks'] = array_map( array( $this, 'save_changed_block' ), $block['innerBlocks'] );
		if ( $block['attributes'] === $block['saved'] ) {
			return $block;
		}

		$result = $this->validator->read_block( $block['parsed'], $block['innerBlocks'] );
		if ( $result['problem'] ) {
			throw new UnexpectedValueException( 'The block cannot be saved.' );
		}
		$schemas = WP_Block_Save_Functions::get_version( WP_Block_Type_Registry::get_instance()->get_registered( $block['name'] ) )['attributes'];
		return WP_Block_Markup_Tree::save( $block, array_diff_key( $result['comment_attributes'], $schemas ) );
	}
}
