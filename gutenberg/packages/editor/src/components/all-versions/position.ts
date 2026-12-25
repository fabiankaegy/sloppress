/** A place in a block, to put the caret where someone clicked. */
export interface Position {
	clientId: string;
	/** The attribute with the text, and the character in it. */
	attributeKey?: string;
	offset?: number;
}

/** Returns the node and the character at a point. */
function getCaret( target: Document, x: number, y: number ) {
	// Older versions of Safari only have the second function.
	if ( 'caretPositionFromPoint' in target ) {
		const caret = target.caretPositionFromPoint( x, y );
		return caret && { node: caret.offsetNode, offset: caret.offset };
	}
	const range = ( target as Document ).caretRangeFromPoint( x, y );
	return range && { node: range.startContainer, offset: range.startOffset };
}

/**
 * Returns the block at a point of a copy, and the character if there is a text.
 *
 * @param target        The document of the copy.
 * @param point         The point.
 * @param point.clientX
 * @param point.clientY
 * @return The position, or nothing outside of the blocks.
 */
export function getPosition(
	target: Document,
	{ clientX, clientY }: Pick< MouseEvent, 'clientX' | 'clientY' >
): Position | undefined {
	const element = target.elementFromPoint( clientX, clientY );
	const clientId = element
		?.closest( '[data-block]' )
		?.getAttribute( 'data-block' );
	if ( ! element || ! clientId ) {
		return undefined;
	}
	const text = element.closest( '[data-wp-block-attribute-key]' );
	const caret = text && getCaret( target, clientX, clientY );
	if ( ! caret || ! text.contains( caret.node ) ) {
		return { clientId };
	}
	const range = target.createRange();
	range.setStart( text, 0 );
	range.setEnd( caret.node, caret.offset );
	return {
		clientId,
		attributeKey: text.getAttribute( 'data-wp-block-attribute-key' )!,
		// The canvas has an invisible character where a text would be empty.
		offset: range.toString().replaceAll( '\uFEFF', '' ).length,
	};
}
