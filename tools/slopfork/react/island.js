const START = 'wp-react:';

/**
 * Stands for the part of an element between two comments, so that an app needs no element of its own.
 *
 * `hydrateRoot()` gets this instead of an element. It has what React uses of its container.
 */
export class Island {
	nodeType = Node.ELEMENT_NODE;
	nodeName = 'WP-REACT';
	tagName = 'WP-REACT';

	/**
	 * @param {Comment} start
	 * @param {Comment} end
	 */
	constructor( start, end ) {
		this.start = start;
		this.end = end;
		this.prefix = start.data.slice( START.length );
	}

	/** Returns the islands in an element, with those around others first. */
	static find( element ) {
		const islands = [];
		const walker = document.createTreeWalker( element, NodeFilter.SHOW_COMMENT );
		while ( walker.nextNode() ) {
			const start = walker.currentNode;
			if ( ! start.data.startsWith( START ) ) {
				continue;
			}
			let end = start;
			while ( end && ! ( end.nodeType === Node.COMMENT_NODE && end.data === `/${ start.data }` ) ) {
				end = end.nextSibling;
			}
			if ( end ) {
				islands.push( new Island( start, end ) );
			}
		}
		return islands;
	}

	get childNodes() {
		const nodes = [];
		for ( let node = this.start.nextSibling; node && node !== this.end; node = node.nextSibling ) {
			nodes.push( node );
		}
		return nodes;
	}

	/** Returns the first element in it that matches. */
	querySelector( selector ) {
		for ( const node of this.childNodes ) {
			const match = node.nodeType === Node.ELEMENT_NODE && ( node.matches( selector ) ? node : node.querySelector( selector ) );
			if ( match ) {
				return match;
			}
		}
		return null;
	}

	get ownerDocument() {
		return this.start.ownerDocument;
	}
	get parentNode() {
		return this.start.parentNode;
	}
	get namespaceURI() {
		return this.parentNode.namespaceURI;
	}
	get firstChild() {
		const { nextSibling } = this.start;
		return nextSibling === this.end ? null : nextSibling;
	}
	getRootNode() {
		return this.start.getRootNode();
	}
	contains( node ) {
		return Boolean( this.start.compareDocumentPosition( node ) & Node.DOCUMENT_POSITION_FOLLOWING && this.end.compareDocumentPosition( node ) & Node.DOCUMENT_POSITION_PRECEDING );
	}

	appendChild( node ) {
		return this.parentNode.insertBefore( node, this.end );
	}
	insertBefore( node, before ) {
		return this.parentNode.insertBefore( node, before ?? this.end );
	}
	removeChild( node ) {
		return this.parentNode.removeChild( node );
	}
	/** React only sets this to remove everything. */
	set textContent( text ) {
		while ( this.firstChild ) {
			this.firstChild.remove();
		}
	}

	// Events bubble to the parent. React ignores those from outside of its tree.
	addEventListener( ...listener ) {
		this.parentNode.addEventListener( ...listener );
	}
	removeEventListener( ...listener ) {
		this.parentNode.removeEventListener( ...listener );
	}
}
