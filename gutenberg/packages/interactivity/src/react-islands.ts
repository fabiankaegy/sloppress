/**
 * Leaves HTML that belongs to React alone.
 *
 * Blocks can render React components, which are between two comments. See
 * `tools/slopfork/react/island.js`. Preact would remove the comments that React
 * needs, and React expects to be the only one that changes its elements.
 *
 * For Preact, all of that is one component that renders an empty text. The
 * elements of React are after the text, and Preact never sees them. When the
 * router replaces a region, this component decides whether React keeps, updates
 * or removes them.
 */
import { Component, h, type VNode } from 'preact';
import { context } from './inherited-context';

/** What React needs to render a page's version of an island. Only React looks into it. */
export type ReactPayload = object;

/** The part of `tools/slopfork/react/runtime.js` that is used here. */
interface ReactServer {
	mount: ( start: Comment, end: Comment, payload: ReactPayload ) => void;
	update: ( start: Comment, payload: ReactPayload ) => void;
	unmount: ( start: Comment ) => void;
}

declare global {
	interface Window {
		/** Exists when React renders the whole document. */
		__wpReactApp?: { prefix: string };
	}
}

const getReact = () =>
	( window as { wp?: { reactServer?: ReactServer } } ).wp?.reactServer;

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
 * Returns the comment where the innermost island around a node starts.
 *
 * @param node The node.
 * @return The comment, or `null` if the node is not in an island.
 */
export function getEnclosingReactIsland( node: Node ): Comment | null {
	for (
		let parent: Node | null = node;
		parent?.parentNode;
		parent = parent.parentNode
	) {
		// Every start without an end before the node is around it.
		let ends = 0;
		let sibling = parent.previousSibling;
		for ( ; sibling; sibling = sibling.previousSibling ) {
			if ( isReactIsland( sibling ) && ends-- === 0 ) {
				return sibling;
			}
			if (
				isComment( sibling ) &&
				sibling.data.startsWith( '/wp-react:' )
			) {
				ends++;
			}
		}
	}
	return null;
}

/**
 * Tells whether React renders a node.
 *
 * @param node The node.
 * @return Whether it does.
 */
export function isInReactIsland( node: Node ): boolean {
	if ( getEnclosingReactIsland( node ) ) {
		return true;
	}
	if ( ! window.__wpReactApp || node.ownerDocument !== document ) {
		return false;
	}
	// React renders the document up to a comment in front of the footer.
	const end = `/wp-react:${ window.__wpReactApp.prefix }`;
	return ! [ ...document.body.childNodes ].some(
		( child ) =>
			isComment( child ) &&
			child.data === end &&
			// eslint-disable-next-line no-bitwise
			child.compareDocumentPosition( node ) &
				Node.DOCUMENT_POSITION_FOLLOWING
	);
}

const payloads = new WeakMap< Node, Map< string, ReactPayload > >();

/**
 * Returns what React needs for the islands of a page, by their names. The router
 * adds it when it prepares the page.
 *
 * @param page The document of the page.
 * @return The payloads.
 */
export function getReactPayloads( page: Node ): Map< string, ReactPayload > {
	if ( ! payloads.has( page ) ) {
		payloads.set( page, new Map() );
	}
	return payloads.get( page )!;
}

/** What directives around an island provide to those in it. */
interface Inherited {
	context: object;
	namespace: string | null;
}

const inherited = new WeakMap< Comment, Inherited >();

/**
 * Returns what directives around an island provide to those in it.
 *
 * @param start The comment where the island starts.
 * @return The context and the namespace, if there are any.
 */
export const getInherited = ( start: Comment | null ) =>
	start ? inherited.get( start ) : undefined;

interface ReactIslandProps {
	island: {
		name: string;
		namespace: string | null;
		payloads: Map< string, ReactPayload >;
		/** The comment, until a component is responsible for it. */
		start: Comment | null;
	};
}

class ReactIsland extends Component< ReactIslandProps > {
	static contextType = context;

	start: Comment | null = null;

	componentDidMount() {
		const { island } = this.props;
		const text = this.base as unknown as Text;
		this.start = island.start;
		// It can come back when the visitor does, but then without its nodes.
		island.start = null;
		if ( ! this.start ) {
			const payload = island.payloads.get( island.name );
			if ( ! payload ) {
				return;
			}
			this.start = document.createComment( `wp-react:${ island.name }` );
			const end = document.createComment( `/wp-react:${ island.name }` );
			text.after( this.start, end );
			this.inherit();
			getReact()?.mount( this.start, end, payload );
		}
		this.inherit();
		// Preact uses this to find out what comes after the text.
		Object.defineProperty( text, 'nextSibling', {
			get: () =>
				this.start?.parentNode === text.parentNode
					? getReactIsland( this.start! ).pop()!.nextSibling
					: Object.getOwnPropertyDescriptor(
							Node.prototype,
							'nextSibling'
						)!.get!.call( text ),
		} );
	}

	componentDidUpdate() {
		const { island } = this.props;
		const text = this.base as unknown as Text;
		if ( ! this.start ) {
			return;
		}
		this.inherit();
		if ( this.start.previousSibling !== text ) {
			text.after( ...getReactIsland( this.start ) );
		}
		const payload = island.payloads.get( island.name );
		if ( payload ) {
			getReact()?.update( this.start, payload );
		}
	}

	componentWillUnmount() {
		const text = this.base as unknown as Text;
		// Components in elements with directives have no name, because React removes them.
		if ( this.start && this.props.island.name ) {
			getReact()?.unmount( this.start );
			getReactIsland( this.start ).forEach( ( node ) => node.remove() );
		}
		text.remove();
	}

	inherit() {
		inherited.set( this.start!, {
			context: this.context,
			namespace: this.props.island.namespace,
		} );
	}

	render() {
		return '';
	}
}

/**
 * Creates the vDOM for an island.
 *
 * @param start     The comment where it starts.
 * @param namespace The namespace of the directives around it.
 * @return The vDOM.
 */
export function reactIslandToVdom(
	start: Comment,
	namespace: string | null
): VNode< any > {
	return h( ReactIsland, {
		island: {
			name: start.data.slice( 9 ),
			namespace,
			payloads: getReactPayloads( start.ownerDocument ),
			start: start.ownerDocument === document ? start : null,
		},
	} );
}

/**
 * Runs a function while there are empty texts in place of what belongs to React.
 *
 * The islands are the same texts in the vDOM, so Preact keeps them.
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

let isConvertingReactElement = false;

/**
 * Tells whether the vDOM is for an element of React, so that React and not the
 * router replaces the regions in it.
 *
 * @return Whether it is.
 */
export const reactOwnsRegions = () => isConvertingReactElement;

/**
 * Runs a function that creates the vDOM for an element of React.
 *
 * @param callback The function.
 * @return What it returns.
 */
export function withReactRegions< Result >( callback: () => Result ): Result {
	isConvertingReactElement = true;
	try {
		return callback();
	} finally {
		isConvertingReactElement = false;
	}
}
