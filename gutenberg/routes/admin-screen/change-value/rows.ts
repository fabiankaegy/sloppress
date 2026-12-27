import type { Found, Item, Place } from './types';

/** `ready` changes, `check` needs a look first, and `own` is only for a person. */
export type Group = 'ready' | 'check' | 'own';

/** A row of the list: one place, or something that only a person can change. */
export interface Row {
	id: string;
	group: Group;
	item: Item;
	place?: Place;
	/** The sentence around the value, in front of it and after it. */
	parts: [ string, string ];
	note: string;
}

const ORDER: Group[] = [ 'ready', 'check', 'own' ];

/**
 * Splits a sentence at the value.
 *
 * @param sentence The sentence.
 * @param written  How the value is written.
 * @param index    Which one it is, when the sentence has several.
 */
export function splitSentence(
	sentence: string,
	written: string,
	index: number
): [ string, string ] {
	let at = sentence.indexOf( written );
	for ( let i = 0; i < index && at > -1; i++ ) {
		const next = sentence.indexOf( written, at + written.length );
		if ( next < 0 ) {
			break;
		}
		at = next;
	}
	return at < 0
		? [ `${ sentence } `, '' ]
		: [ sentence.slice( 0, at ), sentence.slice( at + written.length ) ];
}

/**
 * Returns the rows of the list. First what changes, then what somebody should look at, and then what WordPress leaves alone.
 *
 * @param found           What the server has found.
 * @param found.items     What has places.
 * @param found.elsewhere What only a person can change.
 */
export function getRows( { items, elsewhere }: Found ): Row[] {
	const rows = items.flatMap( ( item ) => {
		const seen = new Map< string, number >();
		return ( item.places ?? [] ).map( ( place ): Row => {
			const key = JSON.stringify( [ place.sentence, place.written ] );
			const index = seen.get( key ) ?? 0;
			seen.set( key, index + 1 );
			let group: Group = place.reason ? 'check' : 'ready';
			if ( place.blocked ) {
				group = 'own';
			}
			return {
				id: place.id,
				group,
				item,
				place,
				parts: splitSentence( place.sentence, place.written, index ),
				note: place.blocked || place.reason || item.shown_in || '',
			};
		} );
	} );
	elsewhere.forEach( ( item, index ) =>
		rows.push( {
			id: `elsewhere-${ index }`,
			group: 'own',
			item,
			parts: [ '', '' ],
			note: item.reason ?? '',
		} )
	);
	return ORDER.flatMap( ( group ) =>
		rows.filter( ( row ) => row.group === group )
	);
}

/**
 * Returns the places that differ from what the server chooses on its own.
 *
 * @param rows   All rows.
 * @param chosen The IDs of the chosen places.
 */
export const getChoice = ( rows: Row[], chosen: ReadonlySet< string > ) => ( {
	also: rows
		.filter( ( { group, id } ) => group === 'check' && chosen.has( id ) )
		.map( ( { id } ) => id ),
	leave_out: rows
		.filter( ( { group, id } ) => group === 'ready' && ! chosen.has( id ) )
		.map( ( { id } ) => id ),
} );
