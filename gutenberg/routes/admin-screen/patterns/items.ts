import { estimateRatio } from '../../../packages/block-editor/src/components/pattern-library/estimate';
import type { Pattern, PatternItem } from './types';

/** How wide the page in a preview is, such as on a computer. */
const PAGE_WIDTH = 1200;

/** The room around the content of a small pattern. */
const PADDING = 48;

/**
 * Returns the patterns for the browser. Their previews have a size before they load, so the cards
 * do not move. This runs on the server only.
 *
 * @param items The patterns from PHP.
 */
export const getPatterns = ( items: PatternItem[] ) =>
	items.map( ( { outline, contentWidth, ...item } ): Pattern => {
		// A small pattern has a narrow page, so that it is not lost in the middle of an empty one.
		const width = contentWidth ? contentWidth + 2 * PADDING : PAGE_WIDTH;
		const inner = contentWidth ?? PAGE_WIDTH;
		const height = estimateRatio( outline, inner ) * inner + PADDING;
		return {
			...item,
			size: {
				width,
				// The end of what is very long does not show, and what is empty still has a card.
				height: Math.round(
					Math.min( Math.max( height, width / 5 ), width )
				),
			},
		};
	} );
