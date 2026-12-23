/**
 * Leaves HTML that belongs to React alone.
 *
 * Blocks can render React components, which are between two comments. See
 * `tools/slopfork/react/island.js`. Preact would remove the comments that React
 * needs, and React expects to be the only one that changes its elements.
 */

const isComment = ( node: Node ): node is Comment => node.nodeType === 8;

/**
 * Tells whether a node is where a part of the page starts that belongs to React.
 *
 * @param node The node.
 * @return Whether it is.
 */
export const isReactIsland = ( node: Node ): node is Comment =>
	isComment( node ) && node.data.startsWith( 'wp-react:' );

/**
 * Returns the nodes from the comment at the start to the one at the end.
 *
 * @param start The comment at the start.
 * @return The nodes.
 */
export function getReactIsland( start: Comment ): ChildNode[] {
	const nodes: ChildNode[] = [ start ];
	let node: ChildNode = start;
	const end = `/${ start.data }`;
	while ( node.nextSibling && ! ( isComment( node ) && node.data === end ) ) {
		node = node.nextSibling;
		nodes.push( node );
	}
	return nodes;
}

/**
 * Tells whether an interactive element is a part of another one. It is not if
 * there is a part that belongs to React in between.
 *
 * @param element The interactive element.
 * @return Whether it is.
 */
export function isNestedRegion( element: Element ): boolean {
	let node = element;
	while ( node.parentElement?.closest( '[data-wp-interactive]' ) ) {
		// Every start without an end before the node is around it.
		let ends = 0;
		let sibling = node.previousSibling;
		for ( ; sibling; sibling = sibling.previousSibling ) {
			if ( isReactIsland( sibling ) && ends-- === 0 ) {
				return false;
			}
			if (
				isComment( sibling ) &&
				sibling.data.startsWith( '/wp-react:' )
			) {
				ends++;
			}
		}
		node = node.parentElement;
		if ( node.hasAttribute( 'data-wp-interactive' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Runs a function while there are empty texts in place of what belongs to React.
 *
 * `toVdom()` returns the same texts, so Preact keeps them, and never sees the
 * elements that are next to them afterwards.
 *
 * @param root     The element to look in.
 * @param callback The function, which must not be asynchronous.
 */
export function withoutReactIslands( root: Element, callback: () => void ) {
	const walker = root.ownerDocument.createTreeWalker( root, 128 ); // COMMENT
	const islands = new Map< Text, ChildNode[] >();
	while ( walker.nextNode() ) {
		if ( isReactIsland( walker.currentNode ) ) {
			const nodes = getReactIsland( walker.currentNode );
			islands.set( root.ownerDocument.createTextNode( '' ), nodes );
			// It can have other islands in it, which move with it.
			walker.currentNode = nodes[ nodes.length - 1 ];
		}
	}
	islands.forEach( ( nodes, text ) => {
		nodes[ 0 ].before( text );
		nodes.forEach( ( node ) => node.remove() );
	} );
	callback();
	islands.forEach( ( nodes, text ) => text.after( ...nodes ) );
}
