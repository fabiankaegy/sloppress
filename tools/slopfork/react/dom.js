/** What the scripts in the browser know about the elements of components. */

const FAILED = '__wpReactFailed';

const CONTROLS = [ 'button', 'input:not( [type="hidden"] )', 'select', 'textarea', '[contenteditable]', ...[ 'button', 'checkbox', 'combobox', 'menuitem', 'option', 'radio', 'slider', 'switch', 'tab', 'textbox' ].map( ( role ) => `[role="${ role }"]` ) ].join( ', ' );

/** Returns what React knows about a node, if it is one of its nodes. */
export const fiberOf = ( node ) => node[ Object.keys( node ).find( ( name ) => name.startsWith( '__reactFiber$' ) ) ];

function isRunning( fiber ) {
	while ( fiber.return ) {
		if ( fiber.memoizedState?.dehydrated ) {
			return false;
		}
		fiber = fiber.return;
	}
	return fiber.stateNode?.current?.memoizedState?.isDehydrated === false;
}

/**
 * Tells whether an element is in a component that React did not start yet, for example because its code still loads.
 *
 * @param {Node} element
 */
export function isWaiting( element ) {
	for ( let node = element; node; node = node.parentNode ) {
		if ( node[ FAILED ] ) {
			return false;
		}
		const fiber = fiberOf( node );
		if ( fiber ) {
			return ! isRunning( fiber );
		}
		// There are comments around apps, and around the parts of an app that start on their own.
		let depth = 0;
		for ( let previous = node.previousSibling; previous; previous = previous.previousSibling ) {
			const [ , end, start ] = ( previous.nodeType === 8 && /^(\/)?(\$|wp-react:)/.exec( previous.data ) ) || [];
			if ( end ) {
				depth++;
			} else if ( start && depth-- === 0 ) {
				return true;
			}
		}
	}
	return Boolean( window.__wpReactApp ); // This app is the whole document.
}

/**
 * Tells whether the browser can send a form without React.
 *
 * @param {HTMLFormElement} form
 */
export const isNative = ( form ) => form.hasAttribute( 'action' ) && ! form.getAttribute( 'action' ).startsWith( 'javascript:' );

/**
 * Turns off the controls that do nothing without React. Links, texts and forms for the server stay as they are.
 *
 * @param {Node[]} nodes What a component that failed leaves on the page.
 */
export function turnOff( nodes ) {
	for ( const node of nodes ) {
		node[ FAILED ] = true;
		if ( node.nodeType !== 1 ) {
			continue;
		}
		for ( const control of [ node, ...node.querySelectorAll( CONTROLS ) ] ) {
			if ( ! control.matches( CONTROLS ) || ( control.form && control.type !== 'button' && isNative( control.form ) ) ) {
				continue;
			}
			control.disabled = true;
			control.setAttribute( 'aria-disabled', 'true' );
			control.removeAttribute( 'tabindex' );
			control.removeAttribute( 'contenteditable' );
			control.style.opacity = '0.5';
			control.style.cursor = 'default';
		}
	}
}
