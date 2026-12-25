import { expect, it, vi } from 'vitest';
import { getPostField, withoutOnlyHeading } from '../fields';

vi.mock( '../content-control', () => ( { ContentControl: () => null } ) );

const getField = ( elements: { value: any; label: string }[] ) =>
	getPostField( {
		id: 'shelf',
		type: 'array',
		elements,
	} ) as any;

it( 'lets people write the names of terms, and saves their IDs', () => {
	const field = getField( [
		{ value: 3, label: 'Kitchen' },
		{ value: 8, label: 'Garden & shed' },
	] );
	const item = { shelf: [ 8 ] };

	expect( field.getValue( { item } ) ).toEqual( [ 'Garden & shed' ] );
	expect( field.render( { item } ) ).toBe( 'Garden & shed' );
	expect(
		field.setValue( { item, value: [ 'Garden & shed', 'Kitchen' ] } )
	).toEqual( { shelf: [ 8, 3 ] } );
} );

it( 'ignores the name of a term that does not exist', () => {
	const field = getField( [ { value: 3, label: 'Kitchen' } ] );
	expect(
		field.setValue( { item: {}, value: [ 'Attic', '2024', 'Kitchen' ] } )
	).toEqual( { shelf: [ 3 ] } );
} );

it( 'keeps a term of the post that is not in the list', () => {
	const field = getField( [ { value: 3, label: 'Kitchen' } ] );
	const item = { shelf: [ 12 ] };
	expect(
		field.setValue( {
			item,
			value: [ ...field.getValue( { item } ), 'Kitchen' ],
		} )
	).toEqual( { shelf: [ 12, 3 ] } );
} );

it( 'tells terms with the same name apart', () => {
	const field = getField( [
		{ value: 3, label: 'Sink' },
		{ value: 8, label: 'Sink' },
	] );
	const value = field.getValue( { item: { shelf: [ 3, 8 ] } } );
	expect( value ).toEqual( [ 'Sink', 'Sink (8)' ] );
	expect( field.setValue( { item: {}, value } ) ).toEqual( {
		shelf: [ 3, 8 ],
	} );
} );

it( 'keeps new names of a taxonomy without a fixed list', () => {
	const field = getField( [ { value: 'Calm', label: 'Calm' } ] );
	expect(
		field.setValue( { item: {}, value: [ 'Calm', "O'Neill" ] } )
	).toEqual( { shelf: [ 'Calm', "O'Neill" ] } );
} );

it( 'takes the heading away from the only section', () => {
	const details = {
		id: 'meta',
		label: 'Details',
		layout: { type: 'card' as const, isCollapsible: false as const },
		children: [ 'title' ],
	};
	const alone = { fields: [ details, 'status' ] };
	expect( withoutOnlyHeading( alone, false ).fields ).toEqual( [
		{ ...details, layout: { type: 'card', withHeader: false } },
		'status',
	] );

	// Its description would be gone too, and the others would have a heading without it.
	const described = {
		fields: [ { ...details, description: 'What the book is.' } ],
	};
	const two = { fields: [ details, { ...details, id: 'edition' } ] };
	expect( withoutOnlyHeading( described, false ) ).toBe( described );
	expect( withoutOnlyHeading( two, false ) ).toBe( two );
	expect( withoutOnlyHeading( alone, true ) ).toBe( alone );
} );
