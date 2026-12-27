import { afterEach, describe, expect, it } from 'vitest';
import { resetLocaleData } from '@wordpress/i18n';
import {
	describeFilter,
	describeOrder,
	isTranslated,
	splitText,
} from '../describe-view';
import normalizeFields from '../../field-types';
import type { Field, Filter } from '../../types';

const text = (
	field: Partial< Field< any > >,
	filter: Partial< Filter >,
	locale = 'en'
) => {
	const [ normalized ] = normalizeFields( [
		{ id: 'field', label: 'Visits', ...field } as Field< any >,
	] );
	return describeFilter(
		{ field: 'field', ...filter } as Filter,
		normalized,
		normalized.elements ?? [],
		locale
	)
		.map( ( part ) => part.text )
		.join( '' );
};

const order = (
	field: Partial< Field< any > >,
	direction: 'asc' | 'desc',
	locale = 'en'
) =>
	describeOrder(
		normalizeFields( [
			{ id: 'field', label: 'Visits', ...field } as Field< any >,
		] )[ 0 ],
		direction,
		locale
	);

const people = [
	{ value: 1, label: 'Anna' },
	{ value: 2, label: 'Ben' },
	{ value: 3, label: 'Cem' },
];

afterEach( () => resetLocaleData() );

describe( 'describeFilter', () => {
	it( 'takes the phrase of the field, and the one for a value first', () => {
		const phrases = { is: 'with %s visits', 'is:0': 'without visits' };
		const field = { type: 'integer', phrases } as const;
		expect( text( field, { operator: 'is', value: 1200 } ) ).toBe(
			'with 1,200 visits'
		);
		expect( text( field, { operator: 'is', value: 0 } ) ).toBe(
			'without visits'
		);
	} );

	it( 'joins several values as the operator means it', () => {
		const field = { elements: people, phrases: { isAny: 'by %s' } };
		expect( text( field, { operator: 'isAny', value: [ 1, 2, 3 ] } ) ).toBe(
			'by Anna, Ben, or Cem'
		);
		expect(
			text(
				{ label: 'Topics', elements: people },
				{
					operator: 'isAll',
					value: [ 1, 2 ],
				}
			)
		).toBe( 'whose topics is Anna and Ben' );
	} );

	it( 'has a phrase for a field of a plugin that has none', () => {
		expect(
			text(
				{ label: 'Price', type: 'number' },
				{ operator: 'greaterThan', value: 20 }
			)
		).toBe( 'whose price is above 20' );
		// An abbreviation stays as it is.
		expect(
			text( { label: 'SKU' }, { operator: 'contains', value: 'A-1' } )
		).toBe( 'whose SKU contains “A-1”' );
	} );

	it( 'knows the plural of a time', () => {
		const field = { label: 'Date', type: 'date' } as const;
		const over = ( value: number ) =>
			text( field, {
				operator: 'over',
				value: { value, unit: 'years' },
			} );
		expect( over( 1 ) ).toBe( 'whose date is more than 1 year ago' );
		expect( over( 2 ) ).toBe( 'whose date is more than 2 years ago' );
	} );

	it( 'uses labels and signs in a language without translations', () => {
		const field = {
			label: 'Aufrufe',
			type: 'integer',
			phrases: { greaterThan: 'with more than %s visits' },
		} as const;
		expect( isTranslated( 'de' ) ).toBe( false );
		expect(
			text( field, { operator: 'greaterThan', value: 1200 }, 'de' )
		).toBe( 'Aufrufe > 1.200' );
		expect(
			text(
				{ label: 'Autor', elements: people },
				{ operator: 'isAny', value: [ 1, 2 ] },
				'de'
			)
		).toBe( 'Autor: Anna oder Ben' );
	} );

	it( 'takes all texts of a language that has the sentence', () => {
		resetLocaleData( {
			'what a list shows\u0004%1$s %2$s.': [ '%2$s%1$s。' ],
			'what a list shows\u0004whose %1$s is %2$s': [ '%1$sが%2$sの' ],
		} );
		expect( isTranslated( 'ja' ) ).toBe( true );
		expect(
			text(
				{ label: '作成者', elements: people },
				{ operator: 'isAny', value: [ 1 ] },
				'ja'
			)
		).toBe( '作成者がAnnaの' );
	} );
} );

describe( 'describeOrder', () => {
	it( 'has words for each type', () => {
		expect( order( { type: 'integer' }, 'desc' ) ).toBe(
			'Visits, highest first'
		);
		expect( order( { type: 'date' }, 'asc' ) ).toBe( 'Oldest first' );
		expect( order( { label: 'Title' }, 'asc' ) ).toBe( 'Title, A to Z' );
		expect(
			order( { phrases: { desc: 'Most visits first' } }, 'desc' )
		).toBe( 'Most visits first' );
		expect( order( { label: 'Aufrufe' }, 'desc', 'de' ) ).toBe(
			'Aufrufe ↓'
		);
	} );
} );

describe( 'splitText', () => {
	it( 'finds the placeholders in every order', () => {
		expect( splitText( '%2$s%1$s。' ) ).toEqual( [ 2, 1, '。' ] );
		expect( splitText( 'by %s' ) ).toEqual( [ 'by ', 2 ] );
	} );
} );
