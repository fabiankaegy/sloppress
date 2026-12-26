import { render } from 'vitest-browser-react';
import { page } from 'vitest/browser';
import { speak } from '@wordpress/a11y';
import type { Field, View } from '@wordpress/dataviews';
import { useState } from '@wordpress/element';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import '@wordpress/theme/design-tokens.css';
import '../../../packages/dataviews/src/style.scss';
import { AdminList, prepareFilters } from '../list';

vi.mock( '@wordpress/a11y', () => ( { speak: vi.fn() } ) );

interface Item {
	id: string;
	title: string;
	kind: string;
}

const elements = [ { value: 'a', label: 'A' } ];
const getFilter = ( id: string ): Field< Item > => ( {
	id,
	label: id,
	elements,
	filterBy: { operators: [ 'is' ] },
} );
const FIELDS: Field< Item >[] = [
	{ id: 'title', label: 'Title', filterBy: false },
	getFilter( 'kind' ),
];

const getItems = ( count: number ): Item[] =>
	Array.from( { length: count }, ( _, index ) => ( {
		id: String( index ),
		title: `Item ${ index }`,
		kind: 'a',
	} ) );

function List( {
	items,
	view: firstView = {},
	isLoading,
}: {
	items: Item[];
	view?: Partial< View >;
	isLoading?: boolean;
} ) {
	const [ view, setView ] = useState< View >( {
		type: 'table',
		titleField: 'title',
		fields: [],
		search: '',
		filters: [],
		...firstView,
	} as View );
	const isMatch = ! view.search && ! view.filters?.length;
	const data = isMatch ? items : [];
	return (
		<AdminList< Item >
			data={ data }
			fields={ FIELDS }
			view={ view }
			onChangeView={ setView }
			isLoading={ isLoading }
			paginationInfo={ { totalItems: data.length, totalPages: 1 } }
			defaultLayouts={ { table: {} } }
			allItems={ items.length }
			emptyTitle="No items found."
			emptyAction={ { label: 'Add item', url: 'new.php' } }
		/>
	);
}

describe( 'prepareFilters', () => {
	const getPrimary = ( fields: Field< Item >[] ) =>
		fields
			.filter( ( { filterBy } ) => filterBy && filterBy.isPrimary )
			.map( ( { id } ) => id );

	it( 'shows the first filters, and has the others in the menu', () => {
		const fields = prepareFilters(
			[ FIELDS[ 0 ], ...[ 'a', 'b', 'c', 'd' ].map( getFilter ) ],
			true
		);
		expect( getPrimary( fields ) ).toEqual( [ 'a', 'b', 'c' ] );
		expect( fields[ 4 ].filterBy ).toBeTruthy();
	} );

	it( 'keeps the choice of a screen', () => {
		const chosen: Field< Item > = {
			...getFilter( 'b' ),
			filterBy: { operators: [ 'is' ], isPrimary: true },
		};
		expect(
			getPrimary( prepareFilters( [ getFilter( 'a' ), chosen ], true ) )
		).toEqual( [ 'b' ] );
	} );

	it( 'removes all of them', () => {
		expect(
			prepareFilters( FIELDS, false ).some( ( { filterBy } ) => filterBy )
		).toBe( false );
	} );
} );

describe( 'AdminList', () => {
	beforeEach( () => vi.mocked( speak ).mockClear() );

	it( 'only says how to start when there is nothing', async () => {
		await render( <List items={ [] } /> );
		await expect
			.element( page.getByRole( 'heading', { name: 'No items found' } ) )
			.toBeVisible();
		await expect
			.element( page.getByRole( 'link', { name: 'Add item' } ) )
			.toHaveAttribute( 'href', 'new.php' );
		await expect
			.element( page.getByRole( 'searchbox' ) )
			.not.toBeInTheDocument();
	} );

	it( 'has a way back when nothing matches', async () => {
		await render(
			<List items={ getItems( 3 ) } view={ { search: 'x' } } />
		);
		await expect
			.element( page.getByText( 'Nothing matches “x”.' ) )
			.toBeVisible();
		await expect
			.element( page.getByRole( 'link', { name: 'Add item' } ) )
			.not.toBeInTheDocument();

		await page
			.getByRole( 'button', { name: 'Clear search', exact: true } )
			.last()
			.click();
		await expect.element( page.getByText( 'Item 2' ) ).toBeVisible();
		await expect.element( page.getByRole( 'searchbox' ) ).toHaveFocus();
		expect( speak ).toHaveBeenCalledExactlyOnceWith( '3 items' );
	} );

	it( 'clears filters', async () => {
		await render(
			<List
				items={ getItems( 3 ) }
				view={ {
					filters: [
						{ field: 'kind', operator: 'is', value: 'other' },
					],
				} }
			/>
		);
		await page.getByRole( 'button', { name: 'Clear filters' } ).click();
		await expect.element( page.getByText( 'Item 2' ) ).toBeVisible();
	} );

	it( 'has a way back from a filter for 0', async () => {
		await render(
			<List
				items={ getItems( 3 ) }
				view={ {
					filters: [ { field: 'kind', operator: 'is', value: 0 } ],
				} }
			/>
		);
		await page.getByRole( 'button', { name: 'Clear filters' } ).click();
		await expect.element( page.getByText( 'Item 2' ) ).toBeVisible();
	} );

	it( 'has filters when there is enough to filter', async () => {
		const { unmount } = await render( <List items={ getItems( 9 ) } /> );
		await expect
			.element( page.getByRole( 'button', { name: /kind/i } ) )
			.not.toBeInTheDocument();
		await unmount();
		await render( <List items={ getItems( 10 ) } /> );
		await expect
			.element( page.getByRole( 'button', { name: /kind/i } ) )
			.toBeVisible();
	} );

	it( 'stays as it is while it loads', async () => {
		const { rerender } = await render( <List items={ getItems( 1 ) } /> );
		await rerender( <List items={ [] } isLoading /> );
		await expect.element( page.getByRole( 'searchbox' ) ).toBeVisible();
		await rerender( <List items={ [] } /> );
		await expect
			.element( page.getByRole( 'searchbox' ) )
			.not.toBeInTheDocument();
	} );
} );
