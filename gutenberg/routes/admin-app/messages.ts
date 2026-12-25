import { useSyncExternalStore } from '@wordpress/element';

export interface Message {
	content: string;
	/** What the user can do about it, such as undo it. */
	actions?: { label: string; url?: string; onClick?: () => void }[];
}

export type ShownMessage = Message & { id: string };

/** A message stays when another screen opens, because the server can answer after that. */
let messages: ShownMessage[] = [];

const NO_MESSAGES: ShownMessage[] = [];

let lastId = 0;

const listeners = new Set< () => void >();

function update( newMessages: ShownMessage[] ) {
	messages = newMessages;
	listeners.forEach( ( listener ) => listener() );
}

function subscribe( listener: () => void ) {
	listeners.add( listener );
	return () => void listeners.delete( listener );
}

/**
 * Shows a message for a moment, on the screen that is open.
 *
 * @param message The text, or a message with actions. Without a text, there is nothing to show.
 * @return The ID, for `removeMessage()`.
 */
export const showMessage = ( message: string | Message ) => {
	const { content, actions } =
		typeof message === 'string'
			? { content: message, actions: undefined }
			: message;
	const id = String( ++lastId );
	if ( content ) {
		update( [ ...messages, { content, actions, id } ] );
	}
	return id;
};

export const removeMessage = ( id: string ) =>
	update( messages.filter( ( message ) => message.id !== id ) );

/** Removes what is out of date after the next request, but not what the user can still undo. */
export const removeOldMessages = () =>
	update( messages.filter( ( { actions } ) => actions?.length ) );

export const useMessages = () =>
	useSyncExternalStore(
		subscribe,
		() => messages,
		() => NO_MESSAGES
	);
