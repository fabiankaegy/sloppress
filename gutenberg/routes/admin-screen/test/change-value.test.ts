import { describe, expect, it } from 'vitest';
import { getChoice, getRows, splitSentence } from '../change-value/rows';
import type { Found } from '../change-value/types';

const place = ( id: string, more = {} ) => ( {
	id,
	written: '240 €',
	sentence: 'It is 240 €.',
	position: 6,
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
} );

describe( 'splitSentence', () => {
	const split = ( sentence: string, written: string, position?: number ) =>
		splitSentence( { sentence, written, position } );

	it( 'splits at the position, and not at the first text that looks the same', () => {
		expect( split( 'Not 1.240 €, but 240 €.', '240 €', 17 ) ).toEqual( [
			'Not 1.240 €, but ',
			'.',
		] );
	} );

	it( 'knows a value at the start', () => {
		expect( split( '240 € a month', '240 €', 0 ) ).toEqual( [
			'',
			' a month',
		] );
	} );

	it( 'finds the end of a value with other white space', () => {
		expect( split( 'It is 240 € now', '240 \u00a0€', 6 ) ).toEqual( [
			'It is ',
			' now',
		] );
	} );

	it( 'shows the sentence when the value is not in it', () => {
		expect( split( 'Call us', '+49 30' ) ).toEqual( [ 'Call us ', '' ] );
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
