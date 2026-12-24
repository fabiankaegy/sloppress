/**
 * Adds directives to elements that React renders.
 *
 * Blocks from PHP can be in React components. React creates, changes and removes
 * their elements, and says so here. See `tools/slopfork/react/interactivity.js`.
 */
import { h, hydrate, render, type ContainerNode } from 'preact';
import { initialVdomPromise } from './hydration';
import { context } from './inherited-context';
import {
	getEnclosingReactIsland,
	getInherited,
	withoutReactIslands,
	withReactRegions,
} from './react-islands';
import { runWithoutScope } from './scopes';
import { createRootFragment } from './utils';
import { toVdom } from './vdom';

/** Elements that wait, and what connects them. */
const waiting = new Map< Element, () => void >();

async function connectWaiting() {
	// Elements outside of React come first, because those inside inherit from them.
	await initialVdomPromise;
	const elements = [ ...waiting ].sort( ( [ a ], [ b ] ) =>
		// eslint-disable-next-line no-bitwise
		a.compareDocumentPosition( b ) & Node.DOCUMENT_POSITION_FOLLOWING
			? -1
			: 1
	);
	waiting.clear();
	elements.forEach( ( [ , connect ] ) => connect() );
}

/**
 * Runs the directives of an element that React rendered, and of those in it.
 *
 * @param element The element.
 * @param prepare Runs right before, to put comments around components in it.
 * @return Stops the directives. The element stays, because React removes it.
 */
export function connectReactElement(
	element: Element,
	prepare: () => void
): () => void {
	let stop = () => {
		waiting.delete( element );
	};
	if ( ! waiting.size ) {
		void connectWaiting();
	}
	waiting.set( element, () => {
		const parent = element.parentElement;
		const outer = getInherited( getEnclosingReactIsland( element ) );
		const selector = '[data-wp-interactive]';
		if (
			! parent ||
			! (
				outer ||
				element.matches( selector ) ||
				element.querySelector( selector )
			)
		) {
			return;
		}
		prepare();
		const vdom = withReactRegions( () =>
			toVdom( element, outer?.namespace ?? null )
		);
		const fragment = createRootFragment(
			parent,
			element
		) as unknown as ContainerNode;
		const tree = outer
			? h( context.Provider, { value: outer.context }, vdom )
			: vdom;
		runWithoutScope( () =>
			withoutReactIslands( element, () => hydrate( tree, fragment ) )
		);
		stop = () => {
			// Preact only removes elements that have a parent.
			Object.defineProperty( element, 'parentNode', {
				configurable: true,
				value: null,
			} );
			runWithoutScope( () => render( null, fragment ) );
			delete ( element as { parentNode?: ParentNode | null } ).parentNode;
		};
	} );
	return () => stop();
}
