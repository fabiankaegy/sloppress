import { render, renderHook, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useRegisteredParts } from '../registered-parts';
import type { Item, Screen } from '../types';

/**
 * Returns the ID of a script module.
 *
 * @param parts The code of its parts, by name.
 */
const getModule = ( parts: string ) =>
	`data:text/javascript,${ encodeURIComponent( `export default ${ parts };` ) }`;

const getItem = ( record: object | null ) => ( { id: 1, record } ) as Item;

const renderParts = ( changes: Partial< Screen >, onChange = () => {} ) =>
	renderHook( useRegisteredParts, {
		initialProps: {
			screen: changes as Screen,
			onChange,
			onMessage: () => {},
		},
	} );

describe( 'useRegisteredParts', () => {
	beforeEach( () => {
		( window as any ).wp = {
			data: { subscribe: () => () => {}, select: vi.fn() },
		};
	} );

	afterEach( () => {
		delete ( window as any ).wp;
	} );

	it( 'shows the value of a field without JavaScript', () => {
		const { result } = renderField( {
			elements: [ { value: 'a', label: 'Assam' } ],
			registered: [],
		} );
		const { render: Cell } = result.current.fields[ 0 ] as any;
		render( <Cell item={ getItem( { 'acme/tea': 'a' } ) } /> );
		expect( screen.getByText( 'Assam' ) ).toBeInTheDocument();
	} );

	it( 'leaves the cell empty when a plugin fails to render it', async () => {
		const { result } = renderField( {
			registered: [
				getModule(
					`{ 'acme/tea': { render() { throw new Error( 'broken' ); } } }`
				),
			],
		} );
		const before = result.current.fields;
		await waitFor( () =>
			expect( result.current.fields ).not.toBe( before )
		);
		const { render: Cell } = result.current.fields[ 0 ] as any;
		render(
			<p data-testid="cell">
				<Cell item={ getItem( {} ) } />
			</p>
		);
		expect( screen.getByTestId( 'cell' ) ).toBeEmptyDOMElement();
		expect( console ).toHaveErrored();
	} );

	it( 'has the actions whose code is there, for the posts that they are for', async () => {
		const onChange = vi.fn();
		const modules = [
			getModule( `{
				'acme/approve': {
					isEligible: ( { status } ) => status === 'pending',
					callback: ( [ item ] ) => { item.isApproved = true; },
				},
				'acme/broken': { isEligible() { throw new Error( 'broken' ); }, callback() {} },
			}` ),
		];
		const { result } = renderParts(
			{
				fields: [],
				pluginActions: [
					{ id: 'acme/approve', label: 'Approve', modules },
					{ id: 'acme/broken', label: 'Broken', modules },
					{ id: 'acme/gone', label: 'Gone', modules },
				],
			},
			onChange
		);
		expect( result.current.actions ).toEqual( [] );
		await waitFor( () =>
			expect( result.current.actions.map( ( { id } ) => id ) ).toEqual( [
				'acme/approve',
				'acme/broken',
			] )
		);

		const [ approve, broken ] = result.current.actions as any[];
		const record: any = { status: 'pending' };
		expect( approve.isEligible( getItem( record ) ) ).toBe( true );
		expect( approve.isEligible( getItem( { status: 'draft' } ) ) ).toBe(
			false
		);
		// The user can not edit the post.
		expect( approve.isEligible( getItem( null ) ) ).toBe( false );
		expect( broken.isEligible( getItem( record ) ) ).toBe( false );
		expect( console ).toHaveErrored();

		await approve.callback( [ getItem( record ) ] );
		expect( record.isApproved ).toBe( true );
		expect( onChange ).toHaveBeenCalledTimes( 1 );
	} );
} );

function renderField( field: object ) {
	return renderParts( {
		fields: [ { id: 'acme/tea', label: 'Tea', ...field } ],
		pluginActions: [],
	} );
}
