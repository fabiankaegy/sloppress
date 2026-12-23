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
 * Blocks are arrays with the `name`, `attributes`, `innerBlocks`, and `originalContent`, which
 * the compiled `migrate` functions use, and with the `markup`: a list of strings, with null in
 * the place of each inner block. Blocks that a `migrate` function creates have no `markup` yet.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Markup_Updater {

	/**
	 * Stands for the inner blocks when a block is saved. A block cannot have this in its own HTML.
	 *
	 * @since 7.3.0
	 */
	const INNER_BLOCKS = '<!-- wp:inner-blocks /-->';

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
	 * Opening comments of the blocks that are not read yet, in the order of the document.
	 *
	 * Blocks that do not change keep theirs, because parsing and serializing it can change its attributes.
	 *
	 * @since 7.3.0
	 * @var string[]
	 */
	private $comments = array();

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

		$this->comments = array();
		$processor      = new WP_Block_Processor( $content );
		while ( $processor->next_delimiter() ) {
			if ( WP_Block_Processor::CLOSER !== $processor->get_delimiter_type() ) {
				$span             = $processor->get_span();
				$this->comments[] = substr( $content, $span->start, $span->length );
			}
		}

		$blocks = array_map( array( $this, 'update_block' ), parse_blocks( $content ) );

		return $this->has_changes ? implode( '', array_map( array( self::class, 'serialize' ), $blocks ) ) : $content;
	}

	/**
	 * Updates a block and its inner blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array $parsed_block Parsed block.
	 * @return array Block.
	 */
	private function update_block( array $parsed_block ): array {
		$name    = $parsed_block['blockName'];
		$comment = null === $name ? '' : array_shift( $this->comments );
		$block   = array(
			'name'            => $name,
			'attributes'      => array(),
			'innerBlocks'     => array_map( array( $this, 'update_block' ), $parsed_block['innerBlocks'] ),
			'originalContent' => trim( $parsed_block['innerHTML'] ),
			'markup'          => $parsed_block['innerContent'],
		);
		if ( null === $name ) {
			return $block;
		}

		array_unshift( $block['markup'], $comment );
		if ( ! str_ends_with( $comment, '/-->' ) ) {
			$block['markup'][] = '<!-- /wp:' . strip_core_block_namespace( $name ) . ' -->';
		}

		$result              = $this->validator->read_block( $parsed_block, $block['innerBlocks'] );
		$block['name']       = $result['name'];
		$block['attributes'] = $result['attributes'];
		if (
			null === $parsed_block['attrs'] ||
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
			$updated = self::add_markup(
				$updated,
				$result['older_versions'] ? array_diff_key( $result['comment_attributes'], $result['older_attributes'] ) : array(),
				preg_match( '~\{.*\}~s', $comment, $matches ) ? json_decode( $matches[0] ) : null
			);

			// The editor also saves some blocks that it cannot load again.
			$saved = parse_blocks( implode( '', $updated['markup'] ) )[0];
			if ( 'invalid_markup' === ( $this->validator->read_block( $saved, $updated['innerBlocks'] )['problem']['code'] ?? null ) ) {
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
	 * Saves a block, and the inner blocks that are not saved yet.
	 *
	 * @since 7.3.0
	 *
	 * @throws UnexpectedValueException If the block cannot be saved without losing something.
	 *
	 * @param array    $block    Block.
	 * @param array    $unknown  Optional. Attributes that no older version of the block has. Default empty array.
	 * @param stdClass $original Optional. Attributes of the original block comment, with objects instead of arrays. Default null.
	 * @return array Block with its `markup`.
	 */
	private static function add_markup( array $block, array $unknown = array(), ?stdClass $original = null ): array {
		foreach ( $block['innerBlocks'] as $index => $inner_block ) {
			if ( ! isset( $inner_block['markup'] ) ) {
				$block['innerBlocks'][ $index ] = self::add_markup( $inner_block );
			}
		}

		$version    = WP_Block_Save_Functions::get_version( WP_Block_Type_Registry::get_instance()->get_registered( $block['name'] ) );
		$count      = count( $block['innerBlocks'] );
		$inner_html = $count ? self::INNER_BLOCKS : '';
		$html       = WP_Block_Save_Functions::save( $version, $block['attributes'], $inner_html );
		if ( substr_count( $html, self::INNER_BLOCKS ) !== min( 1, $count ) || ! WP_Block_HTML_Node::is_nested_correctly( str_replace( self::INNER_BLOCKS, '', $html ) ) ) {
			throw new UnexpectedValueException( 'The block cannot be saved.' );
		}

		// A plugin can add attributes to blocks, but not to their older versions here. Keep these, unless they change the HTML.
		$known = array_intersect_key( $unknown, $version['attributes'] );
		if ( $known && WP_Block_Save_Functions::save( $version, $block['attributes'] + $known, $inner_html ) === $html ) {
			$block['attributes'] += $known;
		}

		$attributes = WP_Block_Save_Functions::get_comment_attributes( $block['attributes'], $version['attributes'] );
		foreach ( $attributes + array_diff_key( $unknown, $version['attributes'] ) as $name => $value ) {
			$attributes[ $name ] = self::restore_objects( $value, $original->$name ?? null );
		}

		$markup          = get_comment_delimited_block_content( $block['name'], $attributes, '' === $html ? '' : "\n{$html}\n" );
		$block['markup'] = explode( self::INNER_BLOCKS, $markup );
		if ( $count ) {
			$inner_markup = array_slice( array_merge( ...array_fill( 0, $count, array( "\n\n", null ) ) ), 1 );
			array_splice( $block['markup'], 1, 0, $inner_markup );
		}
		return $block;
	}

	/**
	 * Changes empty arrays to objects if they were objects before, so that JSON has `{}` instead of `[]`.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $value    Value.
	 * @param mixed $original The value before the update, with objects instead of arrays.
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

	/**
	 * Returns the markup of a block and its inner blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Block.
	 * @return string Block markup.
	 */
	private static function serialize( array $block ): string {
		$markup = '';
		$index  = 0;
		foreach ( $block['markup'] as $part ) {
			$markup .= $part ?? self::serialize( $block['innerBlocks'][ $index++ ] );
		}
		return $markup;
	}
}
