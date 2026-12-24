import { getPageData } from './page';

/**
 * The elements that the server printed, with the attributes they had then. What
 * is not in here, or is different by now, comes from a script.
 */
export type ServerElements = WeakMap< Element, Element >;

function updateAttributes( element: Element, old: Element, next: Element ) {
	const names = new Set( [
		...old.getAttributeNames(),
		...next.getAttributeNames(),
	] );
	names.delete( 'class' );
	for ( const name of names ) {
		const value = next.getAttribute( name );
		if ( value === old.getAttribute( name ) ) {
			continue;
		}
		if ( value === null ) {
			element.removeAttribute( name );
		} else {
			element.setAttribute( name, value );
		}
	}
	element.classList.remove(
		...Array.from( old.classList ).filter(
			( name ) => ! next.classList.contains( name )
		)
	);
	element.classList.add( ...next.classList );
}

function copyNode( node: Node, serverElements: ServerElements ): Node {
	const copy = document.importNode( node, false );
	if ( node instanceof Element ) {
		serverElements.set( copy as Element, node );
	}
	for ( const child of Array.from( node.childNodes ) ) {
		copy.appendChild( copyNode( child, serverElements ) );
	}
	return copy;
}

/**
 * Makes the children of an element like the ones that the server prints now.
 *
 * Elements that are in both stay, with their focus and their listeners, and so
 * does everything that scripts added or changed.
 *
 * @param element        The element on the page.
 * @param newElement     The element from the server.
 * @param serverElements The elements on the page that are from the server.
 */
export function morphChildren(
	element: Node,
	newElement: Node,
	serverElements: ServerElements
) {
	const nodes = Array.from( element.childNodes ).filter(
		( node ) => ! ( node instanceof Element ) || serverElements.has( node )
	);
	let index = 0;

	for ( const newNode of Array.from( newElement.childNodes ) ) {
		const { id } = newNode as Element;
		const match = id
			? nodes.findIndex(
					( node, i ) => i >= index && ( node as Element ).id === id
				)
			: index;
		const node = nodes[ match ];

		if (
			! node ||
			node.nodeName !== newNode.nodeName ||
			( node as Element ).id !== id
		) {
			element.insertBefore(
				copyNode( newNode, serverElements ),
				nodes[ index ] ?? null
			);
			continue;
		}

		// The nodes in between are not in the new element.
		nodes.slice( index, match ).forEach( ( old ) => old.remove() );
		if ( node instanceof Element ) {
			updateAttributes(
				node,
				serverElements.get( node ) as Element,
				newNode as Element
			);
			serverElements.set( node, newNode as Element );
			morphChildren( node, newNode, serverElements );
		} else if ( node.nodeValue !== newNode.nodeValue ) {
			node.nodeValue = newNode.nodeValue;
		}
		index = match + 1;
	}

	nodes.slice( index ).forEach( ( node ) => node.remove() );
}

const getServerHtml = () => document.querySelector( '.admin-app__server-html' );

/** The elements that React has just added, with the markup in them. */
const addedElements = new WeakSet< Element >();

/**
 * Remembers the markup of an element, before scripts change it. A page load does
 * that for what is on the page then.
 *
 * @param element The element that React has just added.
 */
export function rememberServerHtml( element: Element ) {
	const { elements } = getPageData()!;
	addedElements.add( element );
	if (
		! element.firstElementChild ||
		elements.has( element.firstElementChild )
	) {
		return;
	}
	const copies = element.cloneNode( true ) as Element;
	const all = copies.querySelectorAll( '*' );
	element
		.querySelectorAll( '*' )
		.forEach( ( child, index ) => elements.set( child, all[ index ] ) );
}

/** Lets the next version of the markup replace the one that React has added. */
export function settleServerHtml() {
	const element = getServerHtml();
	return !! element && addedElements.delete( element );
}

/**
 * Shows the markup of the classic screen.
 *
 * @param html     The markup.
 * @param isUpdate Whether only what is different changes. Otherwise it starts again,
 *                 without anything that the user or a script changed.
 */
export function showServerHtml( html: string, isUpdate: boolean ) {
	const element = getServerHtml();
	if ( settleServerHtml() || ! element ) {
		return;
	}
	const template = document.createElement( 'template' );
	template.innerHTML = html;
	if ( ! isUpdate ) {
		element.replaceChildren();
	}
	morphChildren( element, template.content, getPageData()!.elements );
}
