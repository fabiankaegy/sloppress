/** A place in a block, to put the caret where someone clicked. */
export interface Position {
	clientId: string;
	/**
	 * The texts around the click, from the smallest element to the block, with the character in
	 * each. A copy does not always say which of them is the one that people edit.
	 */
	texts?: { text: string; offset: number }[];
}

// The canvas has an invisible character where a text would be empty.
const getText = ( text: string | null ) =>
	( text ?? '' ).replaceAll( '\uFEFF', '' );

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
	const block = element.closest( '[data-block]' )!;
	const caret = getCaret( target, clientX, clientY );
	const texts: Position[ 'texts' ] = [];
	if ( caret && block.contains( caret.node ) ) {
		const range = target.createRange();
		for (
			let current: Node | null = caret.node;
			current && block.contains( current );
			current = current.parentNode
		) {
			if ( current.nodeType === current.ELEMENT_NODE ) {
				range.setStart( current, 0 );
				range.setEnd( caret.node, caret.offset );
				texts.push( {
					text: getText( current.textContent ),
					offset: getText( range.toString() ).length,
				} );
			}
		}
	}
	return { clientId, texts };
}

/**
 * Finds the text of a position in the canvas.
 *
 * @param canvas            The document of the canvas.
 * @param position          The position.
 * @param position.clientId
 * @param position.texts
 * @return The attribute with the text and the character in it, or nothing for a block without one.
 */
export function findText(
	canvas: Document,
	{ clientId, texts = [] }: Position
) {
	const block = canvas.querySelector( `[data-block="${ clientId }"]` );
	const elements = block
		? [ block, ...block.querySelectorAll( '*' ) ].filter(
				( element ) =>
					element.hasAttribute( 'data-wp-block-attribute-key' ) &&
					element.closest( '[data-block]' ) === block
			)
		: [];
	for ( const { text, offset } of texts ) {
		const element = elements.find(
			( { textContent } ) => getText( textContent ) === text
		);
		if ( element ) {
			return {
				attributeKey: element.getAttribute(
					'data-wp-block-attribute-key'
				)!,
				offset,
			};
		}
	}
	return undefined;
}
