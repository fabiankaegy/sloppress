import { renderHook } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { Item, View } from '../types';
import { useKnownCells } from '../use-known-cells';

const table = { type: 'table', fields: [ 'author', 'date' ] } as View;
const list = { type: 'list', fields: [ 'author' ], showMedia: true } as View;
const post = ( id: number, cells: Item[ 'cells' ] ) =>
	( { id, cells } ) as Item;

describe( 'useKnownCells', () => {
	const render = ( items: Item[], view: View ) =>
		renderHook( ( props ) => useKnownCells( props.items, props.view ), {
			initialProps: { items, view },
		} );

	it( 'keeps what the next view does not show', () => {
		const { result, rerender } = render(
			[ post( 1, { author: 'Ana', date: 'May' } ) ],
			table
		);
		rerender( {
			items: [ post( 1, { author: 'Bo' } ), post( 2, { author: 'Cy' } ) ],
			view: list,
		} );
		expect( result.current.map( ( { cells } ) => cells ) ).toEqual( [
			{ author: 'Bo', date: 'May' },
			{ author: 'Cy' },
		] );
	} );

	it( 'does not keep what is gone', () => {
		const { result, rerender } = render(
			[ post( 1, { author: 'Ana', featured_media: 'A picture' } ) ],
			list
		);
		rerender( { items: [ post( 1, {} ) ], view: list } );
		expect( result.current[ 0 ].cells ).toEqual( {} );
	} );
} );
