import { render } from 'vitest-browser-react';
import { page, userEvent } from 'vitest/browser';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { useLayoutEffect, useState } from '@wordpress/element';
import '@wordpress/theme/design-tokens.css';
import DataViews from '../index';
import type { Action, Field, View } from '../../types';
import filterSortAndPaginate from '../../utils/filter-sort-and-paginate';
import '../../style.scss';

const initialViewport = {
	width: window.innerWidth,
	height: window.innerHeight,
};
beforeEach( async () => {
	await page.viewport( 1280, 900 );
} );
afterEach( async () => {
	await page.viewport( initialViewport.width, initialViewport.height );
} );

type Post = { id: string; title: string; author: string };
const posts: Post[] = [
	{ id: '1', title: 'First post', author: 'Alice' },
	{ id: '2', title: 'Second post', author: 'Bob' },
];
const fields: Field< Post >[] = [
	{ id: 'title', label: 'Title', type: 'text' },
	{ id: 'author', label: 'Author', type: 'text' },
];
const actions: Action< Post >[] = [
	{ id: 'edit', label: 'Edit', supportsBulk: true, callback: () => {} },
];

function SelectableTable( { isLoading = false } = {} ) {
	const [ view, setView ] = useState< View >( {
		type: 'table',
		titleField: 'title',
		fields: [ 'author' ],
		sort: { field: 'author', direction: 'desc' },
		page: 1,
		perPage: 10,
	} );
	const { data, paginationInfo } = filterSortAndPaginate(
		posts,
		view,
		fields
	);
	return (
		<DataViews
			data={ data }
			fields={ fields }
			view={ view }
			onChangeView={ setView }
			actions={ actions }
			isLoading={ isLoading }
			paginationInfo={ paginationInfo }
			defaultLayouts={ { table: true } }
		/>
	);
}

it( 'keeps column names and sorting accessible during selection, skips covered controls, and restores sorting after deselection', async () => {
	const user = userEvent.setup();
	await render( <SelectableTable /> );
	await user.click(
		page.getByRole( 'checkbox', { name: 'Select all', exact: true } )
	);

	await expect
		.element(
			page.getByRole( 'columnheader', { name: 'Title', exact: true } )
		)
		.toBeVisible();
	await expect
		.element(
			page.getByRole( 'columnheader', { name: 'Author', exact: true } )
		)
		.toHaveAttribute( 'aria-sort', 'descending' );
	await expect
		.element( page.getByRole( 'button', { name: /^Title/ } ) )
		.not.toBeInTheDocument();
	await expect
		.element( page.getByRole( 'button', { name: /^Author/ } ) )
		.not.toBeInTheDocument();

	await expect
		.element(
			page.getByRole( 'checkbox', { name: 'Deselect all', exact: true } )
		)
		.toHaveFocus();
	await user.keyboard( '{Tab}' );
	await expect
		.element( page.getByRole( 'button', { name: '2 items selected' } ) )
		.toHaveFocus();
	await user.keyboard( '{Tab}' );
	await expect
		.element( page.getByRole( 'button', { name: 'Edit', exact: true } ) )
		.toHaveFocus();
	await user.keyboard( '{Tab}' );
	await expect
		.element( page.getByRole( 'button', { name: 'Cancel', exact: true } ) )
		.toHaveFocus();
	await user.click(
		page.getByRole( 'button', { name: 'Cancel', exact: true } )
	);

	await expect
		.element(
			page.getByRole( 'checkbox', { name: 'Select all', exact: true } )
		)
		.toHaveFocus();
	await user.keyboard( '{Tab}' );
	await expect
		.element( page.getByRole( 'button', { name: /^Title/ } ) )
		.toHaveFocus();
	await user.keyboard( '{Enter}' );
	await user.click(
		page.getByRole( 'menuitemradio', {
			name: 'Sort descending',
			exact: true,
		} )
	);
	await user.keyboard( '{Escape}' );
	await expect
		.element( page.getByRole( 'columnheader', { name: /Title/ } ) )
		.toHaveAttribute( 'aria-sort', 'descending' );
	await expect
		.element( page.getByRole( 'columnheader', { name: /Author/ } ) )
		.not.toHaveAttribute( 'aria-sort' );
} );

it( 'does not move focus when the selection is cleared without an interaction', async () => {
	const renderTable = ( selection: string[] ) => (
		<DataViews
			data={ posts }
			fields={ fields }
			view={ {
				type: 'table',
				titleField: 'title',
				fields: [ 'author' ],
			} }
			onChangeView={ () => {} }
			actions={ actions }
			selection={ selection }
			onChangeSelection={ () => {} }
			paginationInfo={ { totalItems: posts.length, totalPages: 1 } }
			defaultLayouts={ { table: true } }
		/>
	);
	const { rerender } = await render( renderTable( [ '1', '2' ] ) );
	const { ownerDocument } = page.getByRole( 'table' ).element();
	await expect
		.element( page.getByRole( 'button', { name: 'Cancel', exact: true } ) )
		.toBeVisible();
	( ownerDocument.activeElement as HTMLElement | null )?.blur();

	await rerender( renderTable( [] ) );

	await expect
		.element(
			page.getByRole( 'checkbox', { name: 'Select all', exact: true } )
		)
		.toBeVisible();
	expect( ownerDocument.activeElement ).toBe( ownerDocument.body );
} );

it( 'blocks focus on bulk actions and covers column headings while loading', async () => {
	const { rerender } = await render( <SelectableTable /> );
	const user = userEvent.setup();
	await user.click(
		page.getByRole( 'checkbox', { name: 'Select all', exact: true } )
	);
	const cancel = page
		.getByRole( 'button', { name: 'Cancel', exact: true } )
		.element();
	const table = page.getByRole( 'table' ).element();
	const toolbar = document.querySelector( '.dataviews-bulk-actions' )!;
	const overlay = toolbar.parentElement!;
	await rerender( <SelectableTable isLoading /> );
	cancel.focus();
	expect( cancel ).not.toHaveFocus();
	await expect
		.poll( () => {
			const style = getComputedStyle( table );
			return (
				style.animationName !== 'none' || Number( style.opacity ) < 1
			);
		} )
		.toBe( true );
	expect( getComputedStyle( overlay ).opacity ).toBe( '1' );
	expect( getComputedStyle( overlay ).animationName ).toBe( 'none' );
	const toolbarStyle = getComputedStyle( toolbar );
	expect(
		toolbarStyle.animationName !== 'none' ||
			Number( toolbarStyle.opacity ) < 1
	).toBe( true );
	const backing = getComputedStyle( overlay, '::before' );
	expect( backing.content ).toBe( '""' );
	expect( backing.backgroundColor ).toBe(
		getComputedStyle( toolbar ).backgroundColor
	);
	expect( backing.backgroundColor ).not.toBe( 'rgba(0, 0, 0, 0)' );
	await rerender( <SelectableTable /> );
	cancel.focus();
	expect( cancel ).toHaveFocus();
} );

it.each( [ 'balanced', 'compact', 'comfortable' ] as const )(
	'keeps the %s table toolbar aligned during scrolling and resizing',
	async ( density ) => {
		const data = Array.from( { length: 20 }, ( _, index ) => ( {
			...posts[ 0 ],
			id: String( index ),
			title: `Post ${ index }`,
		} ) );
		await render(
			<div style={ { height: 300 } }>
				<DataViews
					data={ data }
					fields={ fields }
					view={ {
						type: 'table',
						titleField: 'title',
						fields: [ 'author' ],
						layout: {
							density,
							styles: { author: { minWidth: '1400.625px' } },
						},
					} }
					onChangeView={ () => {} }
					actions={ actions }
					paginationInfo={ {
						totalItems: data.length,
						totalPages: 1,
					} }
					defaultLayouts={ { table: true } }
				/>
			</div>
		);
		const table = page.getByRole( 'table' ).element();
		const header = table.querySelector( 'thead' )!;
		const scroller = table.parentElement!;
		const firstRowTop = table
			.querySelector( 'tbody' )!
			.getBoundingClientRect().top;
		const user = userEvent.setup();
		await user.click(
			page.getByRole( 'checkbox', { name: 'Select all', exact: true } )
		);
		const toolbar = document.querySelector< HTMLDivElement >(
			'.dataviews-bulk-actions'
		)!;
		expect( table ).not.toContainElement( toolbar );
		expect(
			table.querySelector( 'tbody' )!.getBoundingClientRect().top
		).toBe( firstRowTop );

		for ( const width of [ 1280, 390 ] ) {
			await page.viewport( width, 900 );
			scroller.scrollTop = scroller.scrollHeight;
			scroller.scrollLeft = scroller.scrollWidth;
			expect( scroller.scrollTop ).toBeGreaterThan( 0 );
			expect( scroller.scrollLeft ).toBeGreaterThan( 0 );
			await expect
				.poll( () => toolbar.getBoundingClientRect().height )
				.toBe( header.getBoundingClientRect().height );
			await expect
				.poll( () => toolbar.getBoundingClientRect().top )
				.toBe( scroller.getBoundingClientRect().top );
			// Scroll extents round to whole pixels, unlike fractional sticky bounds.
			expect(
				Math.abs(
					toolbar.getBoundingClientRect().left -
						scroller.getBoundingClientRect().left
				)
			).toBeLessThanOrEqual( 0.5 );
			expect(
				Math.abs(
					toolbar.getBoundingClientRect().width - scroller.clientWidth
				)
			).toBeLessThanOrEqual( 0.5 );
			await expect
				.element(
					page.getByRole( 'button', { name: 'Cancel', exact: true } )
				)
				.toBeInViewport();
		}

		// Custom headers can change height after mount, independently of density.
		header.style.height = '96px';
		await expect
			.poll( () => toolbar.getBoundingClientRect().height )
			.toBe( 96 );
		await user.click(
			page.getByRole( 'button', { name: 'Cancel', exact: true } )
		);
		await expect
			.element(
				page.getByRole( 'checkbox', {
					name: 'Select all',
					exact: true,
				} )
			)
			.toHaveFocus();
	}
);

it.each( [ 'balanced', 'compact', 'comfortable' ] as const )(
	'sizes the %s table toolbar to the header before the first paint',
	async ( density ) => {
		const heights: Array< { toolbar: number; header: number } > = [];
		// Layout effects of a later sibling run after the table commits and
		// before the browser paints, so this records the first painted frame.
		function MeasureFirstFrame() {
			useLayoutEffect( () => {
				heights.push( {
					toolbar: document
						.querySelector( '.dataviews-bulk-actions' )!
						.getBoundingClientRect().height,
					header: document
						.querySelector( 'thead' )!
						.getBoundingClientRect().height,
				} );
			}, [] );
			return null;
		}
		await render(
			<>
				<DataViews
					data={ posts }
					fields={ fields }
					view={ {
						type: 'table',
						titleField: 'title',
						fields: [ 'author' ],
						layout: { density },
					} }
					onChangeView={ () => {} }
					actions={ actions }
					selection={ [ '1' ] }
					onChangeSelection={ () => {} }
					paginationInfo={ { totalItems: 2, totalPages: 1 } }
					defaultLayouts={ { table: true } }
				/>
				<MeasureFirstFrame />
			</>
		);
		expect( heights ).toHaveLength( 1 );
		expect( heights[ 0 ].toolbar ).toBe( heights[ 0 ].header );
	}
);

it( 'keeps the table toolbar over a header that consumers offset', async () => {
	const data = Array.from( { length: 20 }, ( _, index ) => ( {
		...posts[ 0 ],
		id: String( index ),
		title: `Post ${ index }`,
	} ) );
	await render(
		<div style={ { height: 300 } }>
			<style>
				{ '.offset-layout thead { inset-block-start: 40px; }' }
			</style>
			<DataViews
				data={ data }
				fields={ fields }
				view={ { type: 'table', titleField: 'title', fields: [] } }
				onChangeView={ () => {} }
				actions={ actions }
				paginationInfo={ { totalItems: data.length, totalPages: 1 } }
				defaultLayouts={ { table: true } }
			>
				<DataViews.Layout className="offset-layout" />
			</DataViews>
		</div>
	);
	await userEvent.click(
		page.getByRole( 'checkbox', { name: 'Select all', exact: true } )
	);
	const header = document.querySelector( 'thead' )!;
	const toolbar = document.querySelector( '.dataviews-bulk-actions' )!;
	const scroller = document.querySelector( '.dataviews-layout__container' )!;
	for ( const scrollTop of [ 0, scroller.scrollHeight ] ) {
		scroller.scrollTop = scrollTop;
		await expect
			.poll( () => toolbar.getBoundingClientRect().top )
			.toBe( header.getBoundingClientRect().top );
	}
} );

it( 'keeps the table toolbar below sticky page elements', async () => {
	const data = Array.from( { length: 20 }, ( _, index ) => ( {
		...posts[ 0 ],
		id: String( index ),
		title: `Post ${ index }`,
	} ) );
	await render(
		<>
			<div
				data-testid="page-heading"
				style={ {
					position: 'sticky',
					top: 0,
					zIndex: 2,
					height: 60,
					background: '#fff',
				} }
			/>
			<DataViews
				data={ data }
				fields={ fields }
				view={ { type: 'table', titleField: 'title', fields: [] } }
				onChangeView={ () => {} }
				actions={ actions }
				paginationInfo={ { totalItems: data.length, totalPages: 1 } }
				defaultLayouts={ { table: true } }
			/>
		</>
	);
	await userEvent.click(
		page.getByRole( 'checkbox', { name: 'Select all', exact: true } )
	);
	const toolbar = document.querySelector( '.dataviews-bulk-actions' )!;
	// Scroll the page so the toolbar passes under the sticky heading.
	window.scrollBy( 0, toolbar.getBoundingClientRect().top - 20 );
	const { left, width } = toolbar.getBoundingClientRect();
	await expect
		.poll( () => document.elementFromPoint( left + width / 2, 40 ) )
		.toBe( page.getByTestId( 'page-heading' ).element() );
	window.scrollTo( 0, 0 );
} );

it( 'keeps a grid item checkbox below the sticky toolbar after arrow navigation and Tab', async () => {
	const data = Array.from( { length: 8 }, ( _, index ) => ( {
		...posts[ 0 ],
		id: String( index ),
		title: `Post ${ index }`,
	} ) );
	await render(
		<div style={ { height: 300, width: 400, overflow: 'auto' } }>
			<DataViews
				data={ data }
				fields={ [ fields[ 0 ] ] }
				view={ { type: 'grid', titleField: 'title', fields: [] } }
				onChangeView={ () => {} }
				onClickItem={ () => {} }
				actions={ actions }
				paginationInfo={ { totalItems: data.length, totalPages: 1 } }
				defaultLayouts={ { grid: true } }
			/>
		</div>
	);
	const user = userEvent.setup();
	page.getByRole( 'gridcell' ).first().element().focus();
	await user.keyboard( '{ArrowDown}{ArrowDown}{ArrowUp}{Tab}{Tab}' );
	const checkbox = page.getByRole( 'checkbox', {
		name: 'Select Post 1',
		exact: true,
	} );
	await expect.element( checkbox ).toHaveFocus();
	await expect
		.poll( () => {
			const header = document.querySelector(
				'.dataviews-view-grid__bulk-actions-header'
			)!;
			return (
				checkbox.element().getBoundingClientRect().top >=
				header.getBoundingClientRect().bottom
			);
		} )
		.toBe( true );
} );

it( 'selects a grid item on a modifier click on the edge of its selection background', async () => {
	function SelectableGrid() {
		const [ selection, setSelection ] = useState< string[] >( [ '1' ] );
		return (
			<DataViews
				data={ posts }
				fields={ fields }
				view={ { type: 'grid', titleField: 'title', fields: [] } }
				onChangeView={ () => {} }
				actions={ actions }
				selection={ selection }
				onChangeSelection={ setSelection }
				paginationInfo={ { totalItems: posts.length, totalPages: 1 } }
				defaultLayouts={ { grid: true } }
			/>
		);
	}
	await render( <SelectableGrid /> );
	const checkbox = page.getByRole( 'checkbox', {
		name: 'Select First post',
		exact: true,
	} );
	await expect.element( checkbox ).toBeChecked();

	// The background reaches past the card, so click just outside the card.
	const card = checkbox.element().closest( '.dataviews-view-grid__card' )!;
	const { height } = card.getBoundingClientRect();
	await userEvent.click( card, {
		position: { x: -2, y: height / 2 },
		modifiers: [ 'ControlOrMeta' ],
	} );

	await expect.element( checkbox ).not.toBeChecked();
} );

const manyPosts: Post[] = Array.from( { length: 6 }, ( _, index ) => ( {
	id: String( index + 1 ),
	title: `Post ${ index + 1 }`,
	author: 'Alice',
} ) );
const rowActions: Action< Post >[] = [
	...actions,
	{ id: 'view', label: 'View', isPrimary: true, callback: () => {} },
];

function SelectableView( {
	type,
	onClickItem = () => {},
}: {
	type: 'table' | 'grid';
	onClickItem?: ( item: Post ) => void;
} ) {
	return (
		<DataViews
			data={ manyPosts }
			fields={ fields }
			view={ { type, titleField: 'title', fields: [ 'author' ] } }
			onChangeView={ () => {} }
			onClickItem={ onClickItem }
			actions={ rowActions }
			paginationInfo={ { totalItems: 6, totalPages: 1 } }
			defaultLayouts={ { table: true, grid: true } }
		/>
	);
}

const getCheckbox = ( name: string ) =>
	page.getByRole( 'checkbox', { name: `Select ${ name }`, exact: true } );

/** The elements that must not move, by their place. */
const getPlaces = ( type: string ) =>
	Array.from(
		document.querySelectorAll(
			type === 'table'
				? 'tr, th, tbody td'
				: '.dataviews-view-grid__card, .dataviews-view-grid__title-field'
		),
		( element ) => {
			const { x, y, width, height } = element.getBoundingClientRect();
			return [ x, y, width, height ];
		}
	);

it.each( [ 'table', 'grid' ] as const )(
	'selects with a click anywhere on an item of the %s while there is a selection',
	async ( type ) => {
		const user = userEvent.setup();
		const onClickItem = vi.fn();
		await render(
			<SelectableView type={ type } onClickItem={ onClickItem } />
		);
		const title = page.getByText( 'Post 3', { exact: true } ).last();
		await user.click( title );
		expect( onClickItem ).toHaveBeenCalledTimes( 1 );
		const places = getPlaces( type );

		await user.hover( page.getByText( 'Post 1', { exact: true } ).last() );
		await user.click( getCheckbox( 'Post 1' ) );
		await expect.element( getCheckbox( 'Post 1' ) ).toHaveFocus();
		expect( getPlaces( type ) ).toEqual( places );
		// An action of one item would look like it is for all of them.
		await user.hover( title );
		await expect
			.element( page.getByRole( 'button', { name: 'View' } ).first() )
			.not.toBeInTheDocument();

		await user.click( title );
		await expect.element( getCheckbox( 'Post 3' ) ).toBeChecked();
		await expect.element( getCheckbox( 'Post 3' ) ).toHaveFocus();
		await expect
			.element( page.getByRole( 'button', { name: '2 items selected' } ) )
			.toBeVisible();
		// The next click with Shift extends from there.
		await user.keyboard( '{Shift>}' );
		await user.click( page.getByText( 'Post 5', { exact: true } ).last() );
		await user.keyboard( '{/Shift}' );
		await expect
			.element( page.getByRole( 'button', { name: '4 items selected' } ) )
			.toBeVisible();
		await user.click( title );
		await expect.element( getCheckbox( 'Post 3' ) ).not.toBeChecked();

		// The keyboard can still open an item.
		( title.element().closest( '[tabindex="0"]' ) as HTMLElement ).focus();
		await user.keyboard( '{Enter}' );
		expect( onClickItem ).toHaveBeenCalledTimes( 2 );

		await user.keyboard( '{Escape}' );
		await expect.element( getCheckbox( 'Post 1' ) ).not.toBeChecked();
		await user.click( title );
		expect( onClickItem ).toHaveBeenCalledTimes( 3 );
		expect( getPlaces( type ) ).toEqual( places );
	}
);

it( 'has a menu to select all items of the page, or none', async () => {
	const user = userEvent.setup();
	await render( <SelectableView type="table" /> );
	await getCheckbox( 'Post 2' ).click();
	await user.click( page.getByRole( 'button', { name: '1 item selected' } ) );
	// Escape closes the menu, and keeps the selection.
	await user.keyboard( '{Escape}' );
	await expect.element( getCheckbox( 'Post 2' ) ).toBeChecked();

	await user.click( page.getByRole( 'button', { name: '1 item selected' } ) );
	await user.click(
		page.getByRole( 'menuitem', { name: 'Select all on this page' } )
	);
	await expect
		.element( page.getByRole( 'button', { name: '6 items selected' } ) )
		.toHaveFocus();
	await user.keyboard( '{Enter}' );
	await user.click( page.getByRole( 'menuitem', { name: 'Select none' } ) );
	await expect
		.element(
			page.getByRole( 'checkbox', { name: 'Select all', exact: true } )
		)
		.toHaveFocus();
} );

it( 'leaves the selection with Escape in the toolbar', async () => {
	const user = userEvent.setup();
	await render( <SelectableView type="table" /> );
	await getCheckbox( 'Post 2' ).click();
	page.getByRole( 'button', { name: 'Edit', exact: true } ).element().focus();
	await user.keyboard( '{Escape}' );
	await expect
		.element(
			page.getByRole( 'checkbox', { name: 'Select all', exact: true } )
		)
		.toHaveFocus();
} );

const pagedPosts: Post[] = Array.from( { length: 7 }, ( _, index ) => ( {
	id: String( index + 1 ),
	title: `Post ${ index + 1 }`,
	author: 'Alice',
} ) );

it( 'selects all items that match, on all pages, until others match', async () => {
	const callback = vi.fn();
	const pageOnly = vi.fn();
	function PagedTable() {
		const [ view, setView ] = useState< View >( {
			type: 'table',
			titleField: 'title',
			page: 1,
			perPage: 3,
		} );
		const { data, paginationInfo } = filterSortAndPaginate(
			pagedPosts,
			view,
			[ { ...fields[ 0 ], enableGlobalSearch: true } ]
		);
		return (
			<DataViews
				data={ data }
				fields={ fields }
				view={ view }
				onChangeView={ setView }
				actions={ [
					{
						id: 'edit',
						label: 'Edit',
						supportsBulk: true,
						callback,
					},
					{
						id: 'page-only',
						label: 'Only with an author',
						supportsBulk: true,
						isEligible: ( { author } ) => !! author,
						callback: pageOnly,
					},
				] }
				paginationInfo={ paginationInfo }
				defaultLayouts={ { table: true } }
				// The items only have what the first action needs.
				getAllItems={ async () =>
					pagedPosts.map( ( { id } ) => ( {
						id,
						title: '',
						author: '',
					} ) )
				}
			/>
		);
	}
	const user = userEvent.setup();
	await render( <PagedTable /> );
	const getButton = ( name: string ) =>
		page.getByRole( 'button', { name, exact: true } );

	await user.click( page.getByRole( 'checkbox', { name: 'Select Post 1' } ) );
	await expect
		.element( getButton( 'Only with an author' ) )
		.toBeInTheDocument();
	await user.click( getButton( '1 item selected' ) );
	await user.click(
		page.getByRole( 'menuitem', { name: 'Select all 7 items' } )
	);
	await expect.element( getButton( '7 items selected' ) ).toBeInTheDocument();
	// It would only run for the items of the page.
	await expect
		.element( getButton( 'Only with an author' ) )
		.not.toBeInTheDocument();

	await user.click( getButton( 'Next page' ) );
	await user.click( page.getByRole( 'checkbox', { name: 'Select Post 5' } ) );
	await expect.element( getButton( '6 items selected' ) ).toBeInTheDocument();
	await user.click( getButton( 'Edit' ) );
	expect(
		callback.mock.calls[ 0 ][ 0 ].map( ( { id }: Post ) => id )
	).toEqual( [ '1', '2', '3', '4', '6', '7' ] );

	await user.fill( page.getByRole( 'searchbox' ), 'Post 6' );
	await expect
		.element( page.getByRole( 'checkbox', { name: 'Select Post 6' } ) )
		.not.toBeChecked();
	await expect
		.element( getButton( '6 items selected' ) )
		.not.toBeInTheDocument();
} );
