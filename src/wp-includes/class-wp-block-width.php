<?php
/**
 * Blocks API: WP_Block_Width class
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * The space that a block gets on the page, as far as its layout tells.
 *
 * It follows the widths of the theme, alignments, columns and grids from the template
 * down to the block. Padding and gaps are left out, so the result can be slightly too
 * wide, but not too narrow.
 *
 * @since 7.3.0
 * @access private
 */
final class WP_Block_Width {

	/**
	 * Columns are below each other in viewports narrower than this, in pixels.
	 */
	const STACK_BREAKPOINT = 782;

	/**
	 * The width of the block that is being rendered.
	 *
	 * @var self|null
	 */
	public static $current = null;

	/**
	 * The part of the viewport that the block fills, from 0 to 1.
	 *
	 * @var float
	 */
	public $viewport_share = 1.0;

	/**
	 * The maximum width in pixels.
	 *
	 * @var float
	 */
	public $max = INF;

	/**
	 * The maximum width in pixels while columns are below each other.
	 *
	 * @var float
	 */
	public $stacked_max = INF;

	/**
	 * The maximum width in pixels of the blocks inside, by alignment.
	 *
	 * @var array<string, float>
	 */
	private $inner_max = array();

	/**
	 * The part of the block that each block inside fills, from 0 to 1.
	 *
	 * @var float
	 */
	private $inner_share = 1.0;

	/**
	 * Returns the width of a block.
	 *
	 * @param WP_Block  $block The block.
	 * @param self|null $outer The width of the block around it. Null outside of any block.
	 * @return self|null The width, or null in a classic theme, where only the theme knows.
	 */
	public static function of( WP_Block $block, ?self $outer ) {
		if ( ! $outer && ! wp_is_block_theme() ) {
			return null;
		}

		$outer = $outer ?? new self();

		// These have no element of their own. The block type is also missing while Post Template renders its posts.
		if ( null === $block->block_type || in_array( $block->name, array( 'core/block', 'core/pattern' ), true ) ) {
			return $outer;
		}

		$attributes = $block->parsed_block['attrs'] ?? array();
		$width      = new self();

		$width->viewport_share = $outer->viewport_share;
		$width->max            = $outer->max;
		$width->stacked_max    = $outer->stacked_max;

		$share = $outer->inner_share;
		if ( 'core/column' === $block->name ) {
			$share = self::get_share( $attributes['width'] ?? null ) ?? $share;
			$width->limit( self::to_pixels( $attributes['width'] ?? null ) );
			// A column with a width in pixels fills the row when it is stacked.
			$width->stacked_max = $outer->stacked_max;
		} elseif ( $share < 1 ) {
			$share = min( 1.0, $share * max( 1, (int) ( $attributes['style']['layout']['columnSpan'] ?? 1 ) ) );
		}
		$width->viewport_share *= $share;
		$width->max             = min( $width->max, $outer->max * $share );

		$align = $attributes['align'] ?? '';
		$width->limit( $outer->inner_max[ 'center' === $align ? '' : $align ] ?? null );

		$width->set_inner_layout( $block, $attributes );
		return $width;
	}

	/**
	 * Makes the block narrower.
	 *
	 * @param float|null $max The maximum width in pixels, or null for no limit.
	 */
	public function limit( $max ) {
		$this->max         = min( $this->max, $max ?? INF );
		$this->stacked_max = min( $this->stacked_max, $max ?? INF );
	}

	/**
	 * Returns the width as a value for the `sizes` attribute of an image.
	 *
	 * An image that is cropped to its box is wider than that box, because it has to
	 * fill the height too. Browsers do not take that into account.
	 *
	 * @param float  $scale      How much wider the image is than the block. Default 1.
	 * @param string $min_length CSS length that the image is at least as wide as. Default none.
	 * @return string The value.
	 */
	public function get_sizes( $scale = 1.0, $min_length = '' ) {
		$get_length = static function ( $viewport_share, $max ) use ( $scale, $min_length ) {
			$length = self::format( $viewport_share * $scale * 100 ) . 'vw';
			if ( is_finite( $max ) ) {
				$length = "min($length, " . self::format( ceil( $max * $scale ) ) . 'px)';
			}
			return $min_length ? "max($length, $min_length)" : $length;
		};

		$sizes   = $get_length( $this->viewport_share, $this->max );
		$stacked = $get_length( 1, $this->stacked_max );

		return $sizes === $stacked
			? $sizes
			: '(max-width: ' . ( self::STACK_BREAKPOINT - 1 ) . "px) $stacked, $sizes";
	}

	/**
	 * Formats a number for CSS, independent of the locale.
	 *
	 * @param float $number The number.
	 * @return string The number with up to two decimals.
	 */
	public static function format( $number ) {
		return rtrim( rtrim( number_format( $number, 2, '.', '' ), '0' ), '.' );
	}

	/**
	 * Converts a CSS length to pixels.
	 *
	 * @param mixed $length The length.
	 * @return float|null The pixels, or null when they depend on something else.
	 */
	public static function to_pixels( $length ) {
		if ( ! preg_match( '/^(\d*\.?\d+)(px|rem|em)?$/', is_scalar( $length ) ? (string) $length : '', $match ) ) {
			return null;
		}
		return (float) $match[1] * ( in_array( $match[2] ?? 'px', array( 'rem', 'em' ), true ) ? 16 : 1 );
	}

	/**
	 * Sets how much space the blocks inside get.
	 *
	 * @param WP_Block             $block      The block.
	 * @param array<string, mixed> $attributes Its attributes.
	 */
	private function set_inner_layout( WP_Block $block, $attributes ) {
		if ( 'core/columns' === $block->name ) {
			$this->inner_share = self::get_column_share( $block->parsed_block['innerBlocks'] ?? array() );
			return;
		}

		$layout = $attributes['layout'] ?? $block->block_type->supports['layout']['default'] ?? array();

		if ( ! empty( $layout['inherit'] ) || ! empty( $layout['contentSize'] ) || 'constrained' === ( $layout['type'] ?? '' ) ) {
			$content = $layout['contentSize'] ?? '';
			$wide    = $layout['wideSize'] ?? '';
			if ( ! $content && ! $wide ) {
				$settings = wp_get_global_settings( array( 'layout' ) );
				$content  = $settings['contentSize'] ?? '';
				$wide     = $settings['wideSize'] ?? '';
			}
			$this->inner_max = array(
				''     => self::to_pixels( $content ? $content : $wide ),
				'wide' => self::to_pixels( $wide ? $wide : $content ),
			);
			return;
		}

		// The columns of a grid with a minimum width depend on the viewport.
		if ( 'grid' === ( $layout['type'] ?? '' ) && ! empty( $layout['columnCount'] ) && empty( $layout['minimumColumnWidth'] ) ) {
			foreach ( $attributes['style'] ?? array() as $key => $style ) {
				if ( str_starts_with( (string) $key, '@' ) && isset( $style['layout'] ) ) {
					return;
				}
			}
			$this->inner_share = 1 / max( 1, (int) $layout['columnCount'] );
		}
	}

	/**
	 * Returns the share of a column without a width. Those columns divide the rest of the row.
	 *
	 * @param array[] $columns The parsed columns.
	 * @return float The share, from 0 to 1.
	 */
	private static function get_column_share( $columns ) {
		$rest  = 1.0;
		$count = 0;
		foreach ( $columns as $column ) {
			$share = $column['attrs']['width'] ?? null;
			if ( null === $share || '' === $share ) {
				++$count;
			} else {
				$rest -= self::get_share( $share ) ?? 0;
			}
		}
		return $rest > 0 ? $rest / max( 1, $count ) : 1.0;
	}

	/**
	 * Converts a percentage to a number from 0 to 1.
	 *
	 * @param mixed $width The CSS width.
	 * @return float|null The share, or null when the width is not a percentage.
	 */
	private static function get_share( $width ) {
		// Old columns have a number, which is a percentage.
		if ( is_int( $width ) || is_float( $width ) || ( is_string( $width ) && preg_match( '/^\d*\.?\d+%$/', $width ) ) ) {
			return min( 1.0, (float) $width / 100 );
		}
		return null;
	}
}
