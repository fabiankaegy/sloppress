import { describe, expect, it } from 'vitest';
import { getFieldErrors, prepareFields } from '../utils';

describe( 'getFieldErrors', () => {
	it( 'returns nothing for an error that is not about a field', () => {
		expect( getFieldErrors() ).toBeUndefined();
		expect(
			getFieldErrors( { message: 'Offline.', data: {} } )
		).toBeUndefined();
	} );

	it( 'reads the messages of a request that was refused', () => {
		expect(
			getFieldErrors( {
				message: 'Invalid parameter(s): date',
				data: { params: { date: 'Invalid date.' } },
			} )
		).toEqual( { date: 'Invalid date.' } );
	} );

	it( 'reads the messages of custom fields', () => {
		expect(
			getFieldErrors( {
				message: 'meta.isbn does not match the pattern.',
				data: { param: 'meta.isbn' },
				additional_errors: [
					{
						message: 'meta.slides[1][title] is too long.',
						data: { param: 'meta.slides[1][title]' },
					},
					{
						message: 'You are not allowed to edit this.',
						data: { key: 'budget' },
					},
				],
			} )
		).toEqual( {
			'meta.isbn': 'meta.isbn does not match the pattern.',
			'meta.slides': 'meta.slides[1][title] is too long.',
			'meta.budget': 'You are not allowed to edit this.',
		} );
	} );
} );

describe( 'prepareFields', () => {
	const options = { editableMeta: [ 'pages' ], hasTemplates: true };

	it( 'makes custom fields read-only that the user cannot edit', () => {
		const fields = prepareFields(
			[ { id: 'meta.pages' }, { id: 'meta.budget' }, { id: 'title' } ],
			options
		);
		expect( fields.map( ( { readOnly } ) => !! readOnly ) ).toEqual( [
			false,
			true,
			false,
		] );
	} );

	it( 'only keeps a description of the excerpt from a plugin', () => {
		const getDescription = ( description: any ) =>
			prepareFields( [ { id: 'excerpt', description } ], options )[ 0 ]
				.description;
		expect( getDescription( { type: 'a' } ) ).toBeUndefined();
		expect( getDescription( 'For the cards.' ) ).toBe( 'For the cards.' );
	} );

	it( 'only says that there is no excerpt where it opens from a row', () => {
		const getPlaceholder = ( isExcerptInPanel: boolean ) =>
			prepareFields( [ { id: 'excerpt', placeholder: '(none)' } ], {
				...options,
				isExcerptInPanel,
			} )[ 0 ].placeholder;
		expect( getPlaceholder( true ) ).toBe( '(none)' );
		expect( getPlaceholder( false ) ).toBeUndefined();
	} );

	it( 'makes all fields read-only', () => {
		const fields = prepareFields(
			[ { id: 'meta.pages' }, { id: 'title' } ],
			{
				...options,
				isReadOnly: true,
			}
		);
		expect( fields.every( ( { readOnly } ) => readOnly ) ).toBe( true );
	} );

	it( 'deletes a custom field that is empty', () => {
		const [ field ] = prepareFields(
			[ { id: 'meta.pages', type: 'integer' } ],
			options
		);
		expect(
			field.setValue!( { item: { meta: { pages: 3 } }, value: '' } )
		).toEqual( { meta: { pages: null } } );
	} );

	it( 'leaves out empty values that would not be valid inside of a list', () => {
		const [ field ] = prepareFields(
			[
				{
					id: 'meta.talks',
					Edit: {
						control: 'repeater',
						fields: [
							{ id: 'title', type: 'text' },
							{ id: 'day', type: 'date' },
							{ id: 'photo', type: 'integer' },
						],
					},
				},
			],
			options
		);
		const value = [ { title: '', day: '', photo: undefined } ];
		expect( field.setValue!( { item: {}, value } ) ).toEqual( {
			meta: { talks: [ { title: '' } ] },
		} );
	} );

	it( 'hides custom fields that the user cannot see', () => {
		const [ field ] = prepareFields( [ { id: 'meta.pages' } ], options );
		expect( field.isVisible!( { meta: {} } ) ).toBe( false );
		expect( field.isVisible!( { meta: { pages: 0 } } ) ).toBe( true );
	} );

	it( 'leaves the template out when there are none', () => {
		expect(
			prepareFields( [ { id: 'template' } ], {
				...options,
				hasTemplates: false,
			} )
		).toEqual( [] );
	} );
} );
