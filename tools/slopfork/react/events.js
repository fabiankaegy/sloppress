/**
 * Keeps what people do with a component before React is ready, and tells the component later.
 *
 * PHP puts this script into the page, because components are there before their code. What the browser
 * does itself, such as opening a link or changing a field, does not wait.
 */

import { isNative, isWaiting, turnOff } from './dom';

/** Only the last one of these matters. */
const CHANGES = [ 'input', 'change', 'toggle' ];

const events = [];
let isReplaying = false;
let timer = 0;

function hold( event ) {
	const { target, type } = event;
	if ( isReplaying || ! ( target instanceof Element ) || ! isWaiting( target ) || ( type === 'submit' && isNative( target ) ) ) {
		return;
	}
	// The others on the page get it together with React.
	event.stopImmediatePropagation();
	if ( type === 'submit' ) {
		event.preventDefault();
	}
	const previous = CHANGES.includes( type ) ? events.findIndex( ( item ) => item.target === target && item.event.type === type ) : -1;
	if ( previous >= 0 ) {
		events.splice( previous, 1 );
	}
	events.push( { event, target, value: target.value, checked: target.checked } );
	timer ||= setTimeout( release );
}

async function release() {
	for ( const item of [ ...events ] ) {
		if ( item.target.isConnected && isWaiting( item.target ) ) {
			continue;
		}
		events.splice( events.indexOf( item ), 1 );
		if ( item.target.isConnected ) {
			isReplaying = true;
			try {
				replay( item );
			} finally {
				isReplaying = false;
			}
			await new Promise( ( resolve ) => setTimeout( resolve ) ); // The next one needs the state after this one.
		}
	}
	timer = events.length ? setTimeout( release, 50 ) : 0;
}

function replay( { event, target, value, checked } ) {
	const { type } = event;
	if ( type === 'submit' ) {
		if ( ! event.submitter?.disabled ) {
			target.requestSubmit( event.submitter );
		}
		return;
	}
	const isBox = target.type === 'checkbox' || target.type === 'radio';
	if ( type === ( isBox ? 'click' : 'input' ) ) {
		// React has its own value here if it rendered again.
		if ( isBox && target.checked !== checked ) {
			target.checked = checked;
		} else if ( ! isBox && ! target.multiple && target.value !== value ) {
			target.value = value;
		}
		// It ignores events for a value that it knows.
		target._valueTracker?.setValue( isBox ? String( ! checked ) : `${ value }.` );
	}
	const copy = new Event( type, { bubbles: event.bubbles, cancelable: event.cancelable, composed: event.composed } );
	// The browser must not do again what it already did, such as checking a box. Components do not see that.
	copy.preventDefault();
	let isPrevented = false;
	Object.defineProperty( copy, 'defaultPrevented', { get: () => isPrevented } );
	copy.preventDefault = () => ( isPrevented = true );
	for ( const name in event ) {
		if ( ! ( name in copy ) && typeof event[ name ] !== 'function' ) {
			copy[ name ] = event[ name ];
		}
	}
	target.dispatchEvent( copy );
}

for ( const type of [ 'click', 'submit', ...CHANGES ] ) {
	window.addEventListener( type, hold, true );
}
window.addEventListener( 'load', () => {
	if ( ! window.wp?.reactServer ) {
		turnOff( [ ...document.body.querySelectorAll( '*' ) ].filter( isWaiting ) ); // The script did not load.
	}
} );

// Themes style the elements of a page by their order, and React does not expect it.
document.currentScript.remove();
