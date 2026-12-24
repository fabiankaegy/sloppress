import { describe, expect, it, vi } from 'vitest';
import apiFetch from '@wordpress/api-fetch';
import { fireEvent, render, screen } from '@testing-library/react';
import {
	getDeleteTitle,
	UsedBy,
	UsesBeforeDelete,
	UsesDialog,
	UsesList,
	useUsesOfItems,
} from '..';
import type { UsedBySummary, Uses } from '..';

vi.mock( '@wordpress/api-fetch', () => ( { default: vi.fn() } ) );

const usedBy: UsedBySummary = {
	state: 'used',
	total: 11,
	counts: { page: 3, post: 7, wp_template: 1 },
	places: [
		{ type: 'page', label: '3 pages', url: '/pages' },
		{ type: 'post', label: '7 posts', url: '/posts' },
		{ type: 'wp_template', label: '1 template', url: null },
	],
	rule: null,
	complete: true,
};
const empty = { ...usedBy, total: 0, counts: {}, places: [] };

describe( 'UsedBy', () => {
	it( 'links to lists, and shows the names of what has none', () => {
		const onShowPlaces = vi.fn();
		const { container } = render(
			<UsedBy usedBy={ usedBy } onShowPlaces={ onShowPlaces } />
		);

		expect( container ).toHaveTextContent( '3 pages, 7 posts, 1 template' );
		expect(
			screen.getByRole( 'link', { name: '7 posts' } )
		).toHaveAttribute( 'href', '/posts' );
		fireEvent.click( screen.getByRole( 'button', { name: '1 template' } ) );
		expect( onShowPlaces ).toHaveBeenCalled();
	} );

	it( 'has a short version', () => {
		const { container } = render(
			<UsedBy usedBy={ usedBy } onShowPlaces={ () => {} } isCompact />
		);

		expect( container ).toHaveTextContent( /^3 pages, 8 more$/ );
		expect(
			screen.getByRole( 'button', { name: '8 more' } )
		).toBeVisible();
	} );

	it( 'only says that there are no uses when that is known', () => {
		const { container, rerender } = render(
			<UsedBy usedBy={ { ...empty, state: 'none' } } />
		);
		expect( container ).toHaveTextContent( 'No uses found' );

		rerender( <UsedBy usedBy={ { ...empty, state: 'maybe' } } /> );
		expect( container ).toHaveTextContent( /^Maybe used$/ );

		rerender( <UsedBy usedBy={ { ...empty, state: 'counting' } } /> );
		expect( container ).toHaveTextContent( /^Still counting$/ );

		// Loading, which keeps the space.
		rerender( <UsedBy /> );
		expect( container ).not.toBeEmptyDOMElement();

		rerender( <UsedBy usedBy={ null } /> );
		expect( container ).toBeEmptyDOMElement();
	} );

	it( 'shows what a template is for', () => {
		const { container } = render(
			<UsedBy usedBy={ { ...usedBy, rule: 'All posts' } } isCompact />
		);
		expect( container ).toHaveTextContent( 'All posts, 3 pages, 8 more' );
	} );
} );

describe( 'UsesList', () => {
	const uses: Uses = {
		state: 'used',
		message: 'Used by: 9 pages.',
		where: '9 pages',
		complete: true,
		total: 9,
		items: [ 1, 2, 3 ].map( ( id ) => ( {
			type: 'page',
			id,
			title: id === 3 ? '' : `Page ${ id }`,
			url: `/${ id }`,
		} ) ),
		maybe: [],
	};

	it( 'has the first names, and counts the places that the user can’t see', () => {
		render( <UsesList uses={ uses } limit={ 2 } /> );
		expect( screen.getAllByRole( 'link' ) ).toHaveLength( 2 );
		expect( screen.getByText( 'And 7 more.' ) ).toBeVisible();
	} );

	it( 'names a place without a title', () => {
		render( <UsesList uses={ uses } /> );
		expect( screen.getByText( '(no title)' ) ).toBeVisible();
		expect( screen.getByText( 'And 6 more.' ) ).toBeVisible();
	} );

	it( 'says when the user can’t see any place', () => {
		render( <UsesList uses={ { ...uses, items: [] } } /> );
		expect( screen.queryByRole( 'list' ) ).not.toBeInTheDocument();
		expect(
			screen.getByText( 'You can’t see these places.' )
		).toBeVisible();
	} );

	it( 'has the reason for a sign', () => {
		render(
			<UsesList
				uses={ {
					...uses,
					state: 'maybe',
					message: 'No uses found, but there are signs of some.',
					total: 0,
					items: [],
					maybe: [
						{
							type: 'page',
							id: null,
							title: null,
							url: null,
							reason: 'It is in the trash.',
						},
					],
				} }
			/>
		);
		expect( screen.getByRole( 'listitem' ) ).toHaveTextContent(
			'Something that you can’t seeIt is in the trash.'
		);
	} );
} );

describe( 'UsesBeforeDelete', () => {
	const none = {
		state: 'none',
		message: 'None.',
		where: '',
		complete: true,
		total: 0,
		items: [],
		maybe: [],
	};
	const used = {
		...none,
		state: 'used',
		message: 'Used by: 1 page.',
		where: '1 page',
		total: 1,
	};

	function Question( {
		ids,
		type = 'attachment',
	}: {
		ids: string[];
		type?: string;
	} ) {
		const items = ids.map( ( id ) => ( {
			type,
			id,
			title: `File ${ id }`,
		} ) );
		return (
			<UsesBeforeDelete
				items={ items }
				uses={ useUsesOfItems( items ) }
			/>
		);
	}

	it( 'names those that have uses, or that could not be checked', async () => {
		vi.mocked( apiFetch ).mockImplementation( async ( { path } ) => {
			const id = new URLSearchParams( path!.split( '?' )[ 1 ] ).get(
				'input[id]'
			);
			if ( id === '3' ) {
				throw new Error();
			}
			return id === '1' ? used : none;
		} );
		const { container } = render(
			<Question ids={ [ '1', '2', '3', '4', '5', '6' ] } />
		);
		expect( screen.getByRole( 'status' ) ).toHaveTextContent(
			'Looking for uses…'
		);

		expect( await screen.findByText( 'File 1' ) ).toBeVisible();
		expect( screen.getAllByRole( 'listitem' ) ).toHaveLength( 2 );
		expect( container ).toHaveTextContent(
			'File 1It disappears from 1 page.'
		);
		expect( container ).toHaveTextContent(
			'File 3Could not check where this is used.'
		);
		expect( container ).toHaveTextContent(
			'No uses found for 4 other items.'
		);
	} );

	it( 'has a title with the name or the number', () => {
		expect( getDeleteTitle( [ { title: 'Hero' } ] ) ).toBe(
			'Delete “Hero”?'
		);
		expect( getDeleteTitle( [ { title: 'A' }, { title: 'B' } ] ) ).toBe(
			'Delete 2 items?'
		);
	} );

	it( 'says what happens to the places', async () => {
		vi.mocked( apiFetch ).mockResolvedValue( { ...used, complete: false } );
		const { unmount } = render( <Question ids={ [ '1' ] } /> );
		expect(
			await screen.findByText(
				'It disappears from 1 page. Not all content is counted yet.'
			)
		).toBeVisible();
		unmount();

		// The pages stay, but look different.
		vi.mocked( apiFetch ).mockResolvedValue( used );
		render( <Question ids={ [ '1' ] } type="wp_template" /> );
		expect(
			await screen.findByText(
				'Used by: 1 page. WordPress uses another template there instead.'
			)
		).toBeVisible();
	} );
} );

describe( 'UsesDialog', () => {
	it( 'has the uses, or says that they could not be loaded', async () => {
		vi.mocked( apiFetch ).mockResolvedValueOnce( {
			state: 'used',
			message: 'Used by: 1 page.',
			total: 1,
			items: [ { type: 'page', id: 1, title: 'About', url: '/1' } ],
			maybe: [],
		} );
		const props = { type: 'wp_block', title: 'Hero', onClose: () => {} };
		const { rerender } = render( <UsesDialog { ...props } id={ 1 } /> );
		const dialog = screen.getByRole( 'dialog', { name: 'Uses of “Hero”' } );
		expect( await screen.findByText( 'Used by: 1 page.' ) ).toBeVisible();
		expect( screen.getByRole( 'link', { name: /About/ } ) ).toBeVisible();

		vi.mocked( apiFetch ).mockRejectedValueOnce( {} );
		rerender( <UsesDialog { ...props } id={ 2 } /> );
		expect( dialog ).toHaveTextContent( 'Looking for uses…' );
		expect(
			await screen.findByText( 'Could not check where this is used.' )
		).toBeVisible();
	} );
} );
