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
 * Splits the sentence of a place at the value.
 *
 * @param place          The place.
 * @param place.sentence
 * @param place.written
 * @param place.position
 */
export function splitSentence( {
	sentence,
	written,
	position,
}: Pick< Place, 'sentence' | 'written' | 'position' > ): [ string, string ] {
	if ( position === undefined ) {
		return [ `${ sentence } `, '' ];
	}
	// All white space in the sentence is one space.
	const end = position + written.replace( /\s+/g, ' ' ).length;
	return [ sentence.slice( 0, position ), sentence.slice( end ) ];
}

/**
 * Returns the rows of the list. First what changes, then what somebody should look at, and then what WordPress leaves alone.
 *
 * @param found           What the server has found.
 * @param found.items     What has places.
 * @param found.elsewhere What only a person can change.
 */
export function getRows( { items, elsewhere }: Found ): Row[] {
	const rows = items.flatMap( ( item ) =>
		( item.places ?? [] ).map( ( place ): Row => {
			let group: Group = place.reason ? 'check' : 'ready';
			if ( place.blocked ) {
				group = 'own';
			}
			return {
				id: place.id,
				group,
				item,
				place,
				parts: splitSentence( place ),
				note: place.blocked || place.reason || item.shown_in || '',
			};
		} )
	);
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
