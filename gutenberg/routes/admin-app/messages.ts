import { useSyncExternalStore } from '@wordpress/element';

export interface Message {
	content: string;
	/**
	 * What the user can do about it, such as undo it. When `onClick()` returns a promise of `false`, that did
	 * not work, and the message comes back.
	 */
	actions?: {
		label: string;
		url?: string;
		onClick?: () => void | Promise< boolean >;
	}[];
	/** Stays until someone closes it. */
	hasNoTimeout?: boolean;
	/** Stays until something removes it. */
	explicitDismiss?: boolean;
	/** What a screen reader says, when that is not all of it. */
	spokenMessage?: string;
	/**
	 * Whether the screen shows the same thing in its place, such as a button that says "Saved". Then it is only
	 * read out, unless the user has opened another screen by then. Only for `change()`.
	 */
	isVisible?: boolean;
	/** What it is about, such as a form. A newer message about the same replaces it. */
	topic?: string;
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
	const newMessage =
		typeof message === 'string' ? { content: message } : message;
	const { topic } = newMessage;
	const id = String( ++lastId );
	if ( newMessage.content ) {
		update( [
			...messages.filter( ( old ) => ! topic || old.topic !== topic ),
			{ ...newMessage, id },
		] );
	}
	return id;
};

/**
 * Changes the text of a message that still shows.
 *
 * @param id      The ID of the message.
 * @param content The text.
 */
export const updateMessage = ( id: string, content: string ) =>
	update(
		messages.map( ( message ) =>
			message.id === id ? { ...message, content } : message
		)
	);

export const removeMessage = ( id: string ) =>
	update( messages.filter( ( message ) => message.id !== id ) );

/**
 * Removes the message about something, because the screen shows by now that it is different.
 *
 * @param topic What it is about.
 */
export const removeTopic = ( topic?: string ) =>
	topic &&
	update( messages.filter( ( message ) => message.topic !== topic ) );

/** Removes what is out of date after the next request, but not what the user can still undo. */
export const removeOldMessages = () =>
	update(
		messages.filter(
			( { actions, explicitDismiss } ) =>
				actions?.length || explicitDismiss
		)
	);

export const useMessages = () =>
	useSyncExternalStore(
		subscribe,
		() => messages,
		() => NO_MESSAGES
	);
