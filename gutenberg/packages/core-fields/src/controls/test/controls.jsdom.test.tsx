import { beforeEach, describe, expect, it, vi } from 'vitest';
import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { store as coreStore } from '@wordpress/core-data';
import { createRegistry, RegistryProvider } from '@wordpress/data';
import { DataForm, useFormValidity, type Field } from '@wordpress/dataviews';
import { useState } from '@wordpress/element';
import { store as noticesStore } from '@wordpress/notices';
import getControlParts from '..';

vi.hoisted( () => globalThis.wpVitest.mockMatchMedia() );

const PAGES = [
	{ id: 1, title: { rendered: 'Venue &amp; travel' } },
	{ id: 2, title: { rendered: 'Schedule' } },
	{ id: 3, title: { rendered: '' } },
];

type Item = Record< string, any >;
type FieldConfig = Omit< Field< Item >, 'Edit' > & { Edit: unknown };

function toField( field: FieldConfig ) {
	return { ...field, ...getControlParts( field ) } as Field< Item >;
}

function Form( {
	field: config,
	initial = {},
	onChange,
}: {
	field: FieldConfig;
	initial?: Item;
	onChange?: ( edits: Item ) => void;
} ) {
	const [ data, setData ] = useState( initial );
	const [ registry ] = useState( () => {
		const newRegistry = createRegistry();
		newRegistry.register( coreStore );
		newRegistry.register( noticesStore );
		newRegistry.dispatch( coreStore ).addEntities( [
			{
				kind: 'postType',
				name: 'page',
				baseURL: '/wp/v2/pages',
				baseURLParams: { context: 'edit' },
			},
			{ kind: 'taxonomy', name: 'post_tag', baseURL: '/wp/v2/tags' },
		] );
		return newRegistry;
	} );
	const [ fields ] = useState( () => [ toField( config ) ] );
	const form = { fields: [ config.id ] };
	const { validity } = useFormValidity( data, fields, form );
	return (
		<RegistryProvider value={ registry }>
			<DataForm
				data={ data }
				fields={ fields }
				form={ form }
				validity={ validity }
				onChange={ ( edits ) => {
					setData( { ...data, ...edits } );
					onChange?.( edits );
				} }
			/>
		</RegistryProvider>
	);
}

beforeEach( () => {
	Element.prototype.scrollIntoView = () => {};
	vi.spyOn( window, 'fetch' ).mockImplementation( async ( url ) => {
		const params = new URL( String( url ), 'http://localhost' )
			.searchParams;
		const ids = [ ...params ].flatMap( ( [ name, value ] ) =>
			name.startsWith( 'include' ) ? value.split( ',' ) : []
		);
		const search = params.get( 'search' )?.toLowerCase() ?? '';
		const found = PAGES.filter(
			( { id, title } ) =>
				( ids.length === 0 || ids.includes( String( id ) ) ) &&
				title.rendered.toLowerCase().includes( search )
		);
		return new Response( JSON.stringify( found ), {
			headers: {
				'X-WP-Total': String( found.length ),
				'X-WP-TotalPages': '1',
			},
		} );
	} );
} );

describe( 'getControlParts', () => {
	it( 'leaves a field with another control alone', () => {
		expect( getControlParts( { id: 'title' } ) ).toEqual( {} );
		expect( getControlParts( { id: 'title', Edit: 'textarea' } ) ).toEqual(
			{}
		);
	} );

	it( 'resolves the fields inside of a repeater', () => {
		const { Edit } = getControlParts( {
			id: 'slides',
			Edit: {
				control: 'repeater',
				addLabel: 'Add slide',
				fields: [ { id: 'title' }, { id: 'image', Edit: 'image' } ],
			},
		} ) as { Edit: any };

		expect( Edit.addLabel ).toBe( 'Add slide' );
		expect( Edit.fields[ 0 ] ).toEqual( { id: 'title' } );
		expect( Edit.fields[ 1 ].Edit ).toBeInstanceOf( Function );
	} );
} );

describe( 'relation', () => {
	const RELATION = { control: 'relation', kind: 'postType', name: 'page' };

	it( 'stores the id of the item', async () => {
		const user = userEvent.setup();
		const onChange = vi.fn();
		render(
			<Form
				field={ { id: 'parent', label: 'Parent', Edit: RELATION } }
				initial={ { parent: 1 } }
				onChange={ onChange }
			/>
		);

		const input = screen.getByRole( 'combobox', { name: 'Parent' } );
		await waitFor( () => expect( input ).toHaveValue( 'Venue & travel' ) );

		await user.clear( input );
		await user.type( input, 'sched' );
		await user.click(
			await screen.findByRole( 'option', { name: 'Schedule' } )
		);
		expect( onChange ).toHaveBeenLastCalledWith( { parent: 2 } );
	} );

	it( 'keeps an item that is not available', async () => {
		render(
			<Form
				field={ { id: 'parent', label: 'Parent', Edit: RELATION } }
				initial={ { parent: 99 } }
			/>
		);
		await waitFor( () =>
			expect( screen.getByRole( 'combobox' ) ).toHaveValue(
				'Unavailable (99)'
			)
		);
	} );

	it( 'stores a list of ids', async () => {
		const user = userEvent.setup();
		const onChange = vi.fn();
		render(
			<Form
				field={ {
					id: 'related',
					label: 'Related pages',
					type: 'array',
					Edit: { ...RELATION, multiple: true },
				} }
				initial={ { related: [ 1 ] } }
				onChange={ onChange }
			/>
		);
		await screen.findByText( 'Venue & travel' );

		await user.click(
			screen.getByRole( 'combobox', { name: 'Related pages' } )
		);
		await user.click(
			await screen.findByRole( 'option', { name: 'Schedule' } )
		);
		expect( onChange ).toHaveBeenLastCalledWith( { related: [ 1, 2 ] } );
	} );

	it.each( [
		[ 'a new term', 201, { id: 7, name: 'Boats' } ],
		[
			'a term that is not in the results',
			400,
			{ code: 'term_exists', message: 'Exists', data: { term_id: 7 } },
		],
	] )( 'adds %s by its name', async ( _name, status, answer ) => {
		const user = userEvent.setup();
		const onChange = vi.fn();
		const onRequest = vi.fn();
		vi.mocked( window.fetch ).mockImplementation( async ( _url, init ) => {
			if ( init?.method !== 'POST' ) {
				return new Response( '[]' );
			}
			onRequest( JSON.parse( String( init.body ) ) );
			return new Response( JSON.stringify( answer ), { status } );
		} );
		render(
			<Form
				field={ {
					id: 'tags',
					label: 'Tags',
					Edit: {
						control: 'relation',
						kind: 'taxonomy',
						name: 'post_tag',
						multiple: true,
						canCreate: true,
					},
				} }
				initial={ { tags: [] } }
				onChange={ onChange }
			/>
		);
		await user.type(
			screen.getByRole( 'combobox', { name: 'Tags' } ),
			'Boats '
		);
		await screen.findByRole( 'option', { name: 'Create “Boats”' } );
		await user.keyboard( '{Enter}' );
		await waitFor( () =>
			expect( onChange ).toHaveBeenLastCalledWith( { tags: [ 7 ] } )
		);
		expect( onRequest ).toHaveBeenCalledExactlyOnceWith( {
			name: 'Boats',
		} );
	} );
} );

describe( 'link', () => {
	it( 'shows and removes a link', async () => {
		const user = userEvent.setup();
		const onChange = vi.fn();
		render(
			<Form
				field={ { id: 'cta', label: 'Button', Edit: 'link' } }
				initial={ {
					cta: { url: 'https://example.org/', title: 'Read more' },
				} }
				onChange={ onChange }
			/>
		);

		expect(
			screen.getByRole( 'button', { name: /Read more.*example\.org/ } )
		).toBeVisible();
		await user.click(
			screen.getByRole( 'button', { name: 'Remove link' } )
		);
		expect( onChange ).toHaveBeenLastCalledWith( { cta: undefined } );
		expect(
			screen.getByRole( 'button', { name: 'Choose a link' } )
		).toBeVisible();
	} );
} );

describe( 'validation', () => {
	it.each( [
		[ 'image', { control: 'image' } ],
		[ 'link', { control: 'link' } ],
		[ 'relation', { control: 'relation', kind: 'postType', name: 'page' } ],
	] )( 'reports a required %s that is missing', async ( _name, Edit ) => {
		const { container } = render(
			<Form
				field={ {
					id: 'field',
					label: 'Field',
					isValid: { required: true },
					Edit,
				} }
			/>
		);
		// The media control has a hidden input of its own before this one.
		const target = [
			// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access
			...container.querySelectorAll( 'input[aria-hidden]' ),
		].at( -1 ) as HTMLInputElement;
		act( () => {
			target.reportValidity();
		} );
		expect( await screen.findByText( /Constraints|fill/i ) ).toBeVisible();
	} );
} );
