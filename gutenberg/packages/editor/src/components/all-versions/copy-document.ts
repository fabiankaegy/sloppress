/**
 * Live copies of a canvas. Each version of a component shows the same elements, only in another
 * width or state, so the browser can do nearly all of the work: a copy has the elements and the
 * stylesheets of the canvas, and its frame has another width. No block renders twice.
 *
 * An observer finds out which elements of the canvas changed, and only these change in the
 * copies, once for each frame that the browser paints. So typing costs the same with ten
 * versions as without them.
 */

/** Parts of the canvas that are only there to edit. */
const EDITING_ELEMENTS = [
	'script',
	'.block-canvas-cover',
	'.block-list-appender',
	'.block-editor-warning__actions',
	'.block-editor-warning__secondary',
	'.block-editor-block-list__insertion-point',
	'.components-resizable-box__handle',
	'[data-all-versions]',
	'[data-marks]',
].join();

/** Classes that say what someone does with a block, and not what it looks like. */
const EDITING_CLASSES = new Set( [
	'has-child-selected',
	'has-editable-outline',
	'is-block-hidden',
	'is-focus-mode',
	'is-highlighted',
	'is-hovered',
	'is-multi-selected',
	'is-outline-mode',
	'is-partially-selected',
	'is-selected',
	'is-typing',
] );

const EDITING_ATTRIBUTES = new Set( [
	'autofocus',
	'contenteditable',
	'data-style-state',
	'draggable',
	'tabindex',
] );

/** The states that blocks of a copy are in, by client ID. */
export type BlockStates = Record< string, string >;

export interface DocumentCopy {
	/** Changes the states that blocks are in. */
	setStates: ( states: BlockStates ) => void;
	/** Changes the styles that only this copy has. */
	setStyles: ( css: string ) => void;
	stop: () => void;
}

const isElement = ( node: Node ): node is HTMLElement =>
	node.nodeType === node.ELEMENT_NODE;

const isCopied = ( node: Node ) =>
	node.nodeType === node.TEXT_NODE ||
	( isElement( node ) && ! node.matches( EDITING_ELEMENTS ) );

function copyAttribute( from: Element, to: Element, name: string ) {
	if ( EDITING_ATTRIBUTES.has( name ) || name.startsWith( 'on' ) ) {
		return;
	}
	const value = from.getAttribute( name );
	if ( value === null ) {
		to.removeAttribute( name );
		return;
	}
	const next =
		name === 'class'
			? value
					.split( /\s+/ )
					.filter( ( token ) => ! EDITING_CLASSES.has( token ) )
					.join( ' ' )
			: value;
	if ( to.getAttribute( name ) !== next ) {
		to.setAttribute( name, next );
	}
}

/**
 * Copies the body and the styles of a document into another one, and keeps them the same.
 *
 * @param source The document of a canvas.
 * @param target An empty document, or one with a copy of another canvas of the editor. That has
 *               the same stylesheets, so they stay.
 * @return The copy.
 */
function createCopy( source: Document, target: Document ) {
	const copies = new WeakMap< Node, Node >();
	let states: BlockStates = {};

	const updateState = ( element: Element ) => {
		const state = states[ element.getAttribute( 'data-block' ) ?? '' ];
		if ( state ) {
			element.setAttribute( 'data-style-state', state );
		} else {
			element.removeAttribute( 'data-style-state' );
		}
	};

	const create = ( node: Node ): Node => {
		let copy: Node;
		if ( ! isElement( node ) ) {
			copy = target.createTextNode( node.nodeValue ?? '' );
		} else {
			// What another site shows in a frame would load once for each version.
			const isFrame = node.localName === 'iframe';
			const element = isFrame
				? target.createElement( 'div' )
				: ( target.importNode( node, false ) as Element );
			for ( const name of isFrame
				? [ 'class', 'style' ]
				: node.getAttributeNames() ) {
				if (
					EDITING_ATTRIBUTES.has( name ) ||
					name.startsWith( 'on' )
				) {
					element.removeAttribute( name );
				} else {
					copyAttribute( node, element, name );
				}
			}
			if ( isFrame ) {
				( element as HTMLElement ).style.minHeight =
					`${ node.offsetHeight }px`;
			} else {
				element.append( ...createChildren( node ) );
			}
			if ( node.hasAttribute( 'data-block' ) ) {
				updateState( element );
			}
			copy = element;
		}
		copies.set( node, copy );
		return copy;
	};

	const createChildren = ( node: Node ) =>
		[ ...node.childNodes ]
			.filter( isCopied )
			.map( ( child ) => copies.get( child ) ?? create( child ) );

	const replaceChildren = ( node: Node ) => {
		const copy = copies.get( node );
		if ( ! copy || ( isElement( node ) && node.localName === 'iframe' ) ) {
			return;
		}
		const children = createChildren( node );
		const isSame =
			children.length === copy.childNodes.length &&
			children.every(
				( child, index ) => child === copy.childNodes[ index ]
			);
		if ( ! isSame ) {
			( copy as Element ).replaceChildren( ...children );
		}
	};

	const { documentElement } = target;
	for ( const name of source.documentElement.getAttributeNames() ) {
		copyAttribute( source.documentElement, documentElement, name );
	}
	if ( ! target.head.childNodes.length ) {
		target.head.append( ...createChildren( source.head ) );
	}
	const ownStyles =
		target.querySelector( 'html > style' ) ??
		target.createElement( 'style' );
	copies.set( source.head, target.head );
	const body = create( source.body );
	target.body.replaceWith( body );
	// The styles of this copy come after those of the canvas.
	target.documentElement.append( ownStyles );

	return {
		replaceChildren: ( node: Node ) => {
			if ( node !== source.head ) {
				replaceChildren( node );
				return;
			}
			target.head.append(
				...[ ...source.head.childNodes ]
					.filter( isCopied )
					.filter( ( child ) => ! copies.has( child ) )
					.map( create )
			);
		},
		updateAttribute: ( node: Element, name: string ) => {
			const copy = copies.get( node ) as Element | undefined;
			if ( copy ) {
				copyAttribute( node, copy, name );
			}
		},
		updateText: ( node: Node ) => {
			const copy = copies.get( node );
			if ( copy && copy.nodeValue !== node.nodeValue ) {
				copy.nodeValue = node.nodeValue;
			}
		},
		setStates: ( next: BlockStates ) => {
			const changed = new Set( [
				...Object.keys( states ),
				...Object.keys( next ),
			] );
			states = next;
			changed.forEach( ( clientId ) =>
				target
					.querySelectorAll( `[data-block="${ clientId }"]` )
					.forEach( updateState )
			);
		},
		setStyles: ( css: string ) => {
			if ( ownStyles.textContent !== css ) {
				ownStyles.textContent = css;
			}
		},
	};
}

export interface CopiedDocument {
	copyTo: ( target: Document ) => DocumentCopy;
	/** Calls a function after the copies changed. */
	subscribe: ( listener: () => void ) => () => void;
	stop: () => void;
}

/**
 * Watches a canvas, and keeps copies of it up to date.
 *
 * @param source The document of the canvas.
 * @return A function to make a copy, and one to stop.
 */
export function watchDocument( source: Document ): CopiedDocument {
	const copies = new Set< ReturnType< typeof createCopy > >();
	const listeners = new Set< () => void >();
	let records: MutationRecord[] = [];
	let frame = 0;

	const update = () => {
		frame = 0;
		records.push( ...observer.takeRecords() );
		const children = new Set< Node >();
		const texts = new Set< Node >();
		const attributes = new Map< Node, Set< string > >();
		for ( const { type, target, attributeName } of records ) {
			if ( type === 'childList' ) {
				children.add( target );
			} else if ( type === 'characterData' ) {
				texts.add( target );
			} else if ( ! EDITING_ATTRIBUTES.has( attributeName! ) ) {
				attributes.set(
					target,
					( attributes.get( target ) ?? new Set() ).add(
						attributeName!
					)
				);
			}
		}
		records = [];
		if ( ! children.size && ! texts.size && ! attributes.size ) {
			return;
		}
		copies.forEach( ( copy ) => {
			children.forEach( copy.replaceChildren );
			texts.forEach( copy.updateText );
			attributes.forEach( ( names, node ) =>
				names.forEach( ( name ) =>
					copy.updateAttribute( node as Element, name )
				)
			);
		} );
		listeners.forEach( ( listener ) => listener() );
	};

	const observer = new window.MutationObserver( ( newRecords ) => {
		records.push( ...newRecords );
		// After the editor painted what someone typed.
		frame ||= window.requestAnimationFrame( update );
	} );
	observer.observe( source.documentElement, {
		attributes: true,
		characterData: true,
		childList: true,
		subtree: true,
	} );

	return {
		copyTo( target ) {
			const copy = createCopy( source, target );
			copies.add( copy );
			return {
				setStates: copy.setStates,
				setStyles: copy.setStyles,
				stop: () => {
					copies.delete( copy );
				},
			};
		},
		subscribe( listener ) {
			listeners.add( listener );
			return () => {
				listeners.delete( listener );
			};
		},
		stop() {
			observer.disconnect();
			window.cancelAnimationFrame( frame );
			copies.clear();
			listeners.clear();
		},
	};
}

/**
 * Makes the document of a frame empty, in the mode that the canvas has.
 *
 * @param frame The frame.
 * @return The document.
 */
export function createEmptyDocument( frame: HTMLIFrameElement ) {
	const target = frame.contentDocument!;
	target.open();
	target.write( '<!doctype html><html><head></head><body></body></html>' );
	target.close();
	return target;
}
