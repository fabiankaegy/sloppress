import { getCommentDelimitedContent } from '../serializer';
import type { RawBlock } from '../../types';

/**
 * Serializes the blocks in the slots of a pattern instance.
 *
 * Unlike `serializeRawBlock()`, this keeps the line breaks in the HTML of the blocks,
 * because the result is saved again.
 *
 * @param rawBlocks Block nodes as returned by the parser.
 *
 * @return HTML with block delimiters.
 */
export function serializeSlots( rawBlocks: RawBlock[] ): string {
	return rawBlocks.map( serializeNode ).join( '\n\n' );
}

function serializeNode( {
	blockName,
	attrs,
	innerBlocks = [],
	innerContent = [],
}: RawBlock ): string {
	let childIndex = 0;
	const content = innerContent
		.map( ( item ) => item ?? serializeNode( innerBlocks[ childIndex++ ] ) )
		.join( '' )
		.trim();

	return blockName
		? getCommentDelimitedContent( blockName, attrs ?? null, content )
		: content;
}
