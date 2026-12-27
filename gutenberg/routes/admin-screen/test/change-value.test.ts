import { describe, expect, it } from 'vitest';
import { getChoice, getRows, splitSentence } from '../change-value/rows';
import type { Found } from '../change-value/types';

const place = ( id: string, more = {} ) => ( {
	id,
	written: '240 €',
	sentence: 'It is 240 €.',
	...more,
} );
const item = {
	type: 'page',
	id: 1,
	title: 'Prices',
	typeLabel: 'Page',
	url: null,
	viewUrl: null,
};
const found: Found = {
	check: '',
	items: [
		{
			...item,
			places: [
				place( 'quote', { reason: 'It is in a quote.' } ),
				place( 'one' ),
				place( 'locked', { reason: 'x', blocked: 'It is locked.' } ),
			],
		},
		{ ...item, id: 2, places: [ place( 'two' ) ] },
	],
	elsewhere: [ { ...item, id: 3, reason: 'It is in a widget.' } ],
};

describe( 'getRows', () => {
	it( 'has what changes first, and what nobody can choose last', () => {
		expect(
			getRows( found ).map( ( { id, group, note } ) => [
				id,
				group,
				note,
			] )
		).toEqual( [
			[ 'one', 'ready', '' ],
			[ 'two', 'ready', '' ],
			[ 'quote', 'check', 'It is in a quote.' ],
			[ 'locked', 'own', 'It is locked.' ],
			[ 'elsewhere-0', 'own', 'It is in a widget.' ],
		] );
	} );

	it( 'marks the second value of a sentence in the second row', () => {
		const sentence = 'From 240 € to 240 €.';
		const rows = getRows( {
			...found,
			items: [
				{
					...item,
					places: [
						place( 'a', { sentence } ),
						place( 'b', { sentence } ),
					],
				},
			],
		} );
		expect( rows[ 0 ].parts ).toEqual( [ 'From ', ' to 240 €.' ] );
		expect( rows[ 1 ].parts ).toEqual( [ 'From 240 € to ', '.' ] );
	} );
} );

describe( 'splitSentence', () => {
	it( 'shows the sentence when the value is not in it', () => {
		expect( splitSentence( 'Call us', '+49 30', 0 ) ).toEqual( [
			'Call us ',
			'',
		] );
	} );
} );

describe( 'getChoice', () => {
	it( 'only has what differs from the choice of the server', () => {
		const rows = getRows( found );
		expect( getChoice( rows, new Set( [ 'one', 'two' ] ) ) ).toEqual( {
			also: [],
			leave_out: [],
		} );
		expect( getChoice( rows, new Set( [ 'one', 'quote' ] ) ) ).toEqual( {
			also: [ 'quote' ],
			leave_out: [ 'two' ],
		} );
	} );
} );
