/**
 * Connects blocks from PHP that use the Interactivity API with React components around and inside of them.
 *
 * `Html` in PHP puts these components around elements with directives. React stays responsible for the elements,
 * and tells the Interactivity API when it adds, changes or removes them.
 */

import { createElement, useEffect, useRef } from 'react';

const CONSENT = 'I acknowledge that using private APIs means my theme or plugin will inevitably break in the next version of WordPress.';

/** Loads a script module, which `_wp_register_react_server_script()` in PHP adds to the import map. */
export const importModule = ( name ) => import( name );

let api;
const getApi = () => ( api ??= importModule( '@wordpress/interactivity' ).then( ( { privateApis } ) => privateApis( CONSENT ) ) );

/** Marks the place of a component in an element with directives. */
export const Slot = ( { children } ) => children;

const fiberOf = ( node ) => node[ Object.keys( node ).find( ( name ) => name.startsWith( '__reactFiber$' ) ) ];

/** Tells whether React created a node for a component in a `Slot`, and not for the HTML around it. */
function isInSlot( node, parent ) {
	for ( let fiber = fiberOf( node )?.return; fiber && fiber.stateNode !== parent; fiber = fiber.return ) {
		if ( fiber.type === Slot ) {
			return true;
		}
	}
	return false;
}

/** Puts comments around what is in a `Slot`, as around all that the Interactivity API must leave alone. */
function markSlots( parent, comments ) {
	let end = null;
	for ( const node of [ ...parent.childNodes ] ) {
		if ( isInSlot( node, parent ) ) {
			if ( ! end ) {
				const start = document.createComment( 'wp-react:' );
				node.before( start );
				end = document.createComment( '/wp-react:' );
				comments.push( start, end );
			}
			node.after( end );
		} else if ( node.nodeType === Node.COMMENT_NODE && end ) {
			node.after( end ); // React has comments around what can suspend.
		} else {
			end = null;
			// The other elements are HTML from PHP, without components.
			if ( node.nodeType === Node.ELEMENT_NODE && fiberOf( node ) ) {
				markSlots( node, comments );
			}
		}
	}
}

/** Renders an element with directives. It starts again when the server sends another `version`. */
export function Interactive( { tag, props, version, children } ) {
	const ref = useRef( null );
	useEffect( () => {
		const comments = [];
		let stop = null;
		let isStopped = false;
		getApi().then(
			( { connectReactElement } ) => {
				if ( ! isStopped ) {
					stop = connectReactElement( ref.current, () => markSlots( ref.current, comments ) );
				}
			},
			() => {} // Without the module, no block on the page uses the API.
		);
		return () => {
			isStopped = true;
			stop?.();
			comments.forEach( ( comment ) => comment.remove() );
		};
	}, [ version ] );
	return createElement( tag, { ...props, ref }, children );
}
