import type { Block } from '@wordpress/blocks';

/** The attributes that decide how much space a block takes. */
interface Attributes {
	align?: string;
	aspectRatio?: string;
	fontSize?: string;
	height?: number | string;
	level?: number;
	minHeight?: number;
	minHeightUnit?: string;
	mediaWidth?: number;
	width?: number | string;
	layout?: {
		type?: string;
		orientation?: string;
		columnCount?: number;
		minimumColumnWidth?: string;
		contentSize?: string;
	};
	style?: {
		dimensions?: { aspectRatio?: string; minHeight?: string };
		spacing?: {
			padding?: Record< string, string >;
			blockGap?: unknown;
		};
		typography?: { fontSize?: string };
	};
	query?: { perPage?: number };
}

const TEXT_SIZE = 18;
const HEADING_SIZES = [ 64, 48, 32, 24, 20, 18 ];
const PRESET_SIZES: Record< string, number > = {
	small: 14,
	medium: 20,
	large: 28,
	'x-large': 40,
	'xx-large': 56,
};
const GAP = 24;
const CONTENT_WIDTH = 650;
const IMAGE_RATIO = 0.66;

/**
 * Returns a length in pixels.
 *
 * @param value    Any length of CSS, or a preset. Presets go by numbers like 40,
 *                 which are close to their size in most themes.
 * @param width    What percentages are of.
 * @param fallback For everything that is not a length.
 */
function toPixels( value: unknown, width: number, fallback = 0 ) {
	if ( typeof value === 'number' ) {
		return value;
	}
	// The last one is the most that `clamp()` allows.
	const [ , number, unit ] =
		Array.from(
			String( value ?? '' ).matchAll( /([\d.]+)(px|r?em|vw|vh|%)?/g )
		).at( -1 ) ?? [];
	if ( ! number ) {
		return fallback;
	}
	const factor = { rem: 16, em: 16, vw: 12, vh: 8, '%': width / 100 }[ unit ];
	return Number( number ) * ( factor ?? 1 );
}

const getText = ( attributes: Record< string, unknown > ) =>
	String( attributes.content ?? attributes.text ?? '' ).replace(
		/<[^>]*>/g,
		''
	);

function getTextHeight(
	attributes: Attributes,
	width: number,
	defaultSize: number
) {
	const size = toPixels(
		attributes.style?.typography?.fontSize,
		width,
		PRESET_SIZES[ attributes.fontSize ?? '' ] ?? defaultSize
	);
	const { length } = getText( attributes as Record< string, unknown > );
	const lines = Math.max( 1, Math.ceil( ( length * size * 0.5 ) / width ) );
	return lines * size * ( size > 30 ? 1.15 : 1.5 );
}

function getRatio( value?: string ) {
	const [ x, y = 1 ] = ( value ?? '' ).split( '/' ).map( Number );
	return x ? y / x : IMAGE_RATIO;
}

const sum = ( numbers: number[] ) => numbers.reduce( ( a, b ) => a + b, 0 );

/**
 * Splits blocks into rows of columns, and adds up the rows.
 *
 * @param heights Heights of the blocks.
 * @param columns Number of columns.
 */
function getRowsHeight( heights: number[], columns: number ) {
	let height = 0;
	for ( let index = 0; index < heights.length; index += columns ) {
		height +=
			Math.max( ...heights.slice( index, index + columns ) ) +
			( index ? GAP : 0 );
	}
	return height;
}

/**
 * Returns the height of a block without its own padding.
 *
 * @param block The block.
 * @param width Its width, without the padding.
 */
function getContentHeight( block: Block, width: number ): number {
	const { name, innerBlocks } = block;
	const attributes = block.attributes as Attributes;
	const { layout, style, level = 2 } = attributes;
	switch ( name ) {
		case 'core/heading':
		case 'core/post-title':
		case 'core/site-title':
			return getTextHeight(
				attributes,
				width,
				HEADING_SIZES[ level - 1 ]
			);
		case 'core/spacer':
			return toPixels( attributes.height, width, 100 );
		case 'core/separator':
			return 2;
		case 'core/buttons':
			return 48;
		case 'core/image':
		case 'core/video':
		case 'core/post-featured-image':
			return toPixels(
				attributes.height,
				width,
				Math.min( width, toPixels( attributes.width, width, width ) ) *
					getRatio(
						attributes.aspectRatio ?? style?.dimensions?.aspectRatio
					)
			);
		case 'core/media-text': {
			const media = ( width * ( attributes.mediaWidth ?? 50 ) ) / 100;
			return Math.max(
				media * IMAGE_RATIO,
				getHeight( innerBlocks, ( width - media ) * 0.84 )
			);
		}
		case 'core/columns': {
			const known = innerBlocks.map( ( column ) =>
				toPixels( column.attributes.width, width )
			);
			const autoWidth =
				( width - sum( known ) - GAP * ( known.length - 1 ) ) /
				known.filter( ( value ) => ! value ).length;
			return Math.max(
				0,
				...innerBlocks.map( ( column, index ) =>
					getBlockHeight( column, known[ index ] || autoWidth )
				)
			);
		}
		case 'core/gallery':
			return getRowsHeight(
				innerBlocks.map( () => ( width / 3 ) * IMAGE_RATIO ),
				3
			);
		case 'core/post-template': {
			// One row, because it is not known how many posts there are. A
			// preview that is cut off looks better than an empty one.
			const columns =
				layout?.type === 'grid' ? ( layout.columnCount ?? 3 ) : 1;
			return getHeight( innerBlocks, width / columns - GAP );
		}
		case 'core/cover':
			return Math.max(
				toPixels(
					`${ attributes.minHeight ?? '' }${
						attributes.minHeightUnit ?? 'px'
					}`,
					width,
					430
				),
				getHeight( innerBlocks, width, layout )
			);
		case 'core/block':
		case 'core/pattern':
			// Another pattern, which is not known here.
			return width / 2;
	}

	return innerBlocks.length
		? getHeight( innerBlocks, width, layout )
		: getTextHeight( attributes, width, TEXT_SIZE );
}

function getBlockHeight( block: Block, width: number ) {
	const { spacing, dimensions } =
		( block.attributes as Attributes ).style ?? {};
	const { top, right, bottom, left } = spacing?.padding ?? {};
	const horizontal = toPixels( left, width ) + toPixels( right, width );
	const vertical = toPixels( top, width ) + toPixels( bottom, width );
	return Math.max(
		toPixels( dimensions?.minHeight, width ),
		vertical + getContentHeight( block, Math.max( 80, width - horizontal ) )
	);
}

function getHeight(
	blocks: Block[],
	width: number,
	layout: Attributes[ 'layout' ] = {}
): number {
	const { type, orientation, columnCount, minimumColumnWidth } = layout;
	if ( type === 'flex' && orientation !== 'vertical' ) {
		return Math.max(
			0,
			...blocks.map( ( block ) =>
				getBlockHeight( block, width / blocks.length )
			)
		);
	}
	if ( type === 'grid' ) {
		const columns =
			columnCount ??
			Math.max(
				1,
				Math.floor( width / toPixels( minimumColumnWidth, width, 300 ) )
			);
		return getRowsHeight(
			blocks.map( ( block ) =>
				getBlockHeight( block, width / columns - GAP )
			),
			columns
		);
	}
	const contentWidth =
		type === 'constrained'
			? toPixels( layout.contentSize, width, CONTENT_WIDTH )
			: width;
	return sum(
		blocks.map(
			( block, index ) =>
				( index ? GAP : 0 ) +
				getBlockHeight(
					block,
					( block.attributes as Attributes ).align
						? width
						: Math.min( width, contentWidth )
				)
		)
	);
}

/**
 * Guesses how tall blocks are for their width, from what they contain. It only has
 * to be close: it is used until they were on the screen once.
 *
 * @param blocks The blocks.
 * @param width  How wide the blocks are laid out.
 */
export function estimateRatio( blocks: Block[], width = 1200 ) {
	const ratio = getHeight( blocks, width ) / width;
	// Attributes can have any value, for example text instead of a number.
	return Number.isFinite( ratio ) ? ratio : IMAGE_RATIO;
}
