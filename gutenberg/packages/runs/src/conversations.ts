import apiFetch from '@wordpress/api-fetch';
import type { RunEvent, RunQuestion } from './types';
import { wakeUp } from './watch-run';

const PATH = '/wp/v2/conversations';

/** What the assistant writes. Finds its answers, and not those of a tool that also uses a model. */
const ANSWER = /^agent(-short)?\/model-\d+(-\d+)?$/;

export type ConversationState =
	'queued' | 'running' | 'waiting' | 'completed' | 'failed' | 'stopped';

/** Something on the site. Whoever shows it asks the site what it is, with the rights of the person. */
export interface ConversationObject {
	type: string;
	id: number | string;
}

export type ConversationItem =
	/** Markdown of the model, exactly as it wrote it. Show it as text, and never as HTML. */
	| { type: 'text'; id: string; text: string }
	/** What the person added while it worked. `read` says whether the model has it. */
	| { type: 'said'; id: number; text: string; read: boolean }
	| {
			type: 'step';
			id: string;
			label: string;
			object: ConversationObject | null;
			done: number | null;
			total: number | null;
			state: 'working' | 'done' | 'failed';
	  }
	/** `at` is null as long as nobody has answered. */
	| {
			type: 'question';
			id: string;
			question: RunQuestion;
			answer: any;
			at: number | null;
	  }
	/** `propose` is a change that waits for a decision. */
	| {
			type: 'change';
			id: number;
			action: string;
			object: ConversationObject;
	  };

/** One request of the person and everything that came of it. It is a run with this ID. */
export interface ConversationTurn {
	id: string;
	/** Empty when the person only wanted it to go on. */
	said: string;
	at: number;
	state: ConversationState;
	/** Number of the last event that is in here, for `after` of watchRun(). */
	last: number;
	items: ConversationItem[];
	error: string;
	/** What the model says that is not done. Say that it is from the model. */
	missing: string;
	/** How many of the first turns the model does not know anymore. */
	forgets: number;
	/** ID to undo everything that this turn has changed. */
	undo: string | null;
}

export interface Conversation {
	id: string;
	title: string;
	state: ConversationState;
	/** The oldest first. */
	turns: ConversationTurn[];
	/** Whether there are older ones, see getConversation(). */
	more: boolean;
}

export interface ConversationSummary {
	id: string;
	title: string;
	state: ConversationState;
	/** ID of the newest turn. */
	turn: string;
	/** What it does now. */
	label: string;
	done: number | null;
	total: number | null;
	/** Whether it needs an answer, also while it goes on with the rest. */
	question: boolean;
	changed: number;
	/** The last words of the person, shortened. Empty when they only said the title. */
	last: string;
}

/** Where the person is. */
export interface ConversationContext {
	screen?: string;
	type?: string;
	id?: number | string;
}

export interface Said {
	conversation: string;
	turn: string;
	/** Whether this started a turn. Otherwise, it was added to the one that works. */
	is_new: boolean;
	state: ConversationState;
}

/**
 * Returns the conversations of the current user, the newest first.
 *
 * @param page Number of the page, with 50 of them.
 */
export function getConversations( page = 1 ): Promise< ConversationSummary[] > {
	return apiFetch( { path: `${ PATH }?page=${ page }` } );
}

/**
 * Returns a conversation with its newest turns.
 *
 * @param id     ID of the conversation.
 * @param before ID of a turn, to get older ones.
 */
export function getConversation(
	id: string,
	before?: string
): Promise< Conversation > {
	return apiFetch( {
		path: `${ PATH }/${ id }${ before ? `?before=${ before }` : '' }`,
	} );
}

/**
 * Returns all conversations of the current user as one text that people can read, for a file. Nobody else can get it,
 * also not with the tools for personal data.
 */
export async function exportConversations(): Promise< string > {
	const texts: string[] = [];
	for ( let page = 1; ; page++ ) {
		const { text, more } = await apiFetch< {
			text: string;
			more: boolean;
		} >( { path: `${ PATH }/export?page=${ page }` } );
		texts.push( text );
		if ( ! more ) {
			return texts.join( '' );
		}
	}
}

/**
 * Says something to an assistant. While it works, that is added to the work. Otherwise, it is a new turn: open it with
 * watchRun(), because the site only works on it while somebody watches, or after a moment.
 *
 * @param text                 What the person says.
 * @param options              Options.
 * @param options.key          Made once for each thing that somebody sends. After an error of the connection, the same key makes sure that it does not arrive twice.
 * @param options.conversation ID of the conversation. Without it, this starts one.
 * @param options.context      Where the person is.
 * @param options.goOn         Whether the last turn should go on after it was stopped or failed. The text can be empty then.
 * @param options.type         Name of the assistant, for a new conversation.
 */
export async function say(
	text: string,
	options: {
		key: string;
		conversation?: string;
		context?: ConversationContext;
		goOn?: boolean;
		type?: string;
	}
): Promise< Said > {
	const { key, conversation, context, goOn, type } = options;
	const said = await apiFetch< Said >( {
		path: conversation ? `${ PATH }/${ conversation }` : PATH,
		method: 'POST',
		data: {
			text,
			key,
			...( context && { context } ),
			...( conversation ? { go_on: !! goOn } : type && { type } ),
		},
	} );
	wakeUp( said.turn );
	return said;
}

/**
 * Deletes a conversation for good, also while it works.
 *
 * @param id ID of the conversation.
 */
export async function deleteConversation( id: string ): Promise< void > {
	await apiFetch( { path: `${ PATH }/${ id }`, method: 'DELETE' } );
}

interface Entry {
	seq: number;
	item: ConversationItem;
}

/**
 * Makes what the interface shows from the events of a turn. PHP does the same in WP_Conversation::get_items().
 *
 * @example
 * const items = createItems( turn.items );
 * watchRun( turn.id, {
 * 	after: turn.last,
 * 	onEvent: ( event ) => show( items.add( event ) ),
 * } );
 *
 * @param loaded The items that came with the turn.
 * @return `add()` takes the next event and returns all items. An item that did not change stays the same object.
 */
export function createItems( loaded: ConversationItem[] = [] ) {
	const entries = new Map< string, Entry >();
	let sorted: ConversationItem[] = loaded;

	// Numbers of the server are never below 1, so what was there stays in front.
	loaded.forEach( ( item, index ) =>
		entries.set( `${ item.type }:${ item.id }`, {
			seq: ( index - loaded.length ) / ( loaded.length + 1 ),
			item,
		} )
	);

	const set = ( seq: number, item: ConversationItem ) => {
		const key = `${ item.type }:${ item.id }`;
		entries.set( key, { seq: entries.get( key )?.seq ?? seq, item } );
	};
	const each = (
		change: ( item: ConversationItem ) => ConversationItem | undefined
	) =>
		entries.forEach( ( entry, key ) => {
			const item = change( entry.item );
			if ( item ) {
				entries.set( key, { ...entry, item } );
			}
		} );

	const apply = ( { seq, time, part, type, data }: RunEvent ) => {
		switch ( type ) {
			case 'text': {
				// At the end, one event has the whole text, and where it began.
				const isWhole = data.from !== undefined;
				if ( ANSWER.test( part ) && ( isWhole || data.text ) ) {
					const before = entries.get( `text:${ part }` )?.item;
					set( isWhole ? data.from : seq, {
						type,
						id: part,
						text:
							( ! isWhole && before?.type === 'text'
								? before.text
								: '' ) + data.text,
					} );
				}
				break;
			}
			case 'restart':
				entries.delete( `text:${ part }` );
				break;
			case 'said':
				if ( data.said ) {
					set( seq, { type, id: seq, text: data.said, read: false } );
				}
				break;
			case 'heard':
				each( ( item ) =>
					item.type === 'said' && item.id <= data.until && ! item.read
						? { ...item, read: true }
						: undefined
				);
				break;
			case 'progress':
			case 'did':
				if ( data.step ) {
					set( seq, {
						type: 'step',
						id: data.step,
						label: data.message ?? '',
						object: data.object ?? null,
						done: null,
						total: null,
						state: data.state ?? 'working',
					} );
				} else if (
					data.done !== undefined &&
					data.total !== undefined
				) {
					// From inside of a tool, such as "80 of 312".
					each( ( item ) =>
						item.type === 'step' &&
						item.state === 'working' &&
						( part === item.id ||
							part.startsWith( `${ item.id }/` ) ||
							part.startsWith( `${ item.id }-` ) )
							? { ...item, done: data.done, total: data.total }
							: undefined
					);
				}
				break;
			case 'question': {
				const before = entries.get( `question:${ data.name }` )?.item;
				// It can come again when nothing else is left to do, at the same moment as its answer.
				if ( before?.type !== 'question' || before.at === null ) {
					set( seq, {
						type,
						id: data.name,
						question: data.question,
						answer: null,
						at: null,
					} );
				}
				break;
			}
			case 'answer':
				// The first one counts.
				each( ( item ) =>
					item.type === 'question' &&
					item.id === data.name &&
					item.at === null
						? {
								...item,
								answer: data.answer,
								at: Math.floor( time ),
							}
						: undefined
				);
				break;
			case 'change':
				set( seq, {
					type,
					id: seq,
					action: data.action,
					object: { type: data.object.type, id: data.object.id },
				} );
				break;
			case 'proposal':
				set( seq, {
					type: 'change',
					id: seq,
					action: 'propose',
					object: { type: 'change', id: data.id },
				} );
				break;
		}
	};

	return {
		add( ...events: RunEvent[] ): ConversationItem[] {
			events.forEach( apply );
			sorted = [ ...entries.values() ]
				.sort( ( a, b ) => a.seq - b.seq )
				.map( ( { item } ) => item );
			return sorted;
		},
		get: () => sorted,
	};
}
