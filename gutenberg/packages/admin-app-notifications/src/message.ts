import { __ } from '@wordpress/i18n';

export interface Message {
	content: string;
	actions?: { label: string; onClick: () => void | Promise< boolean > }[];
}

let removeLast = () => {};

/**
 * Shows a message at the bottom of the screen, on a screen without the admin app.
 *
 * @param message The message.
 */
function showOwnMessage( message: Message ) {
	removeLast();
	const element = document.createElement( 'div' );
	element.className = 'wp-admin-notifications__message';
	element.setAttribute( 'role', 'status' );
	document.body.append( element );
	let timer: number;
	const remove = () => {
		window.clearTimeout( timer );
		element.remove();
	};
	const start = () => {
		window.clearTimeout( timer );
		timer = window.setTimeout(
			remove,
			message.actions?.length ? 10000 : 6000
		);
	};
	const stop = () => window.clearTimeout( timer );
	const text = document.createElement( 'span' );
	// A screen reader only reads what comes into an element that it knows.
	window.setTimeout( () => ( text.textContent = message.content ) );
	element.append( text );
	for ( const { label, onClick } of message.actions ?? [] ) {
		const button = document.createElement( 'button' );
		button.type = 'button';
		button.textContent = label;
		button.addEventListener( 'click', async () => {
			remove();
			if ( ( await onClick() ) === false ) {
				showOwnMessage( message );
			}
		} );
		element.append( button );
	}
	element.addEventListener( 'pointerenter', stop );
	element.addEventListener( 'pointerleave', start );
	element.addEventListener( 'focusin', stop );
	element.addEventListener( 'focusout', start );
	start();
	removeLast = remove;
	return remove;
}

/**
 * Shows a message for a moment, in the list of the admin app when there is one.
 *
 * @param message The message.
 * @return Removes it.
 */
export function showMessage( message: Message ): () => void {
	const app = ( window as any ).wp?.adminApp;
	if ( ! app?.showMessage ) {
		return showOwnMessage( message );
	}
	const id = app.showMessage( message );
	return () => app.removeMessage( id );
}

export const getUndo = ( onClick: () => Promise< boolean > ) => ( {
	label: __( 'Undo' ),
	onClick,
} );
