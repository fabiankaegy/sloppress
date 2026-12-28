import { describe, expect, it } from 'vitest';
import { getView, getViewUrl, getVisibleColumns } from '../list-view';
import type { List, Row } from '../types';

const column = {
	orderby: null,
	firstOrder: 'asc' as const,
	isHidden: false,
	isNumber: false,
};

const list: List = {
	itemType: null,
	columns: [
		{ ...column, id: 'email', label: 'Email', orderby: 'email' },
		{ ...column, id: 'posts', label: 'Posts', isNumber: true },
		{ ...column, id: 'secret', label: 'Secret', isHidden: true },
	],
	styles: {},
	titleField: 'username',
	titleLabel: 'Name',
	titleOrderby: 'login',
	rows: [],
	filters: [
		{
			name: 'comment_type',
			label: 'Type',
			defaultValue: '',
			elements: [ { value: 'pings', label: 'Pings' } ],
		},
	],
	actions: [],
	form: null,
	roles: null,
	replyNonce: null,
	hasSearch: true,
	empty: '',
	totalItems: 40,
	totalPages: 2,
	perPage: 20,
	sort: { field: 'username', direction: 'asc' },
	args: { role: 'editor', s: 'tea', paged: '2', comment_type: 'pings' },
};

describe( 'getView', () => {
	it( 'shows what the arguments of the classic list say', () => {
		expect( getView( list ) ).toMatchObject( {
			fields: [ 'email', 'posts' ],
			filters: [
				{ field: 'comment_type', operator: 'is', value: 'pings' },
			],
			layout: { styles: { posts: { align: 'end' } } },
			page: 2,
			perPage: 20,
			search: 'tea',
			sort: { field: 'username', direction: 'asc' },
		} );
	} );

	it( 'has levels and images only when a row has them', () => {
		expect( getView( list ) ).toMatchObject( {
			mediaField: undefined,
			showLevels: false,
		} );
	} );
} );

describe( 'The description of a plugin', () => {
	const plugins: List = {
		...list,
		columns: [
			{ ...column, id: 'description', label: 'Description' },
			...list.columns,
		],
		rows: [ { id: 'tea', switch: { isOn: true, action: null } } as Row ],
	};

	it( 'is below the name, and not in a column', () => {
		const view = getView( plugins );
		expect( view.descriptionField ).toBe( 'description' );
		expect( view.fields ).toEqual( [ 'email', 'posts' ] );
		expect( getVisibleColumns( view ) ).toContain( 'description' );
	} );

	it( 'can be hidden like a column', () => {
		const view = getView( {
			...plugins,
			columns: plugins.columns.map( ( other ) =>
				other.id === 'description'
					? { ...other, isHidden: true }
					: other
			),
		} );
		expect( view.showDescription ).toBe( false );
		expect( getVisibleColumns( view ) ).toEqual( [ 'email', 'posts' ] );
	} );

	it( 'is a column in the lists of other things', () => {
		const view = getView( { ...plugins, rows: [] } );
		expect( view.descriptionField ).toBeUndefined();
		expect( view.fields ).toContain( 'description' );
	} );
} );

describe( 'getViewUrl', () => {
	const view = getView( list );

	it( 'keeps the arguments that the view does not have', () => {
		expect( getViewUrl( 'users.php', list, view, view ) ).toBe(
			'users.php?role=editor&s=tea&paged=2&comment_type=pings'
		);
	} );

	it.each( [
		[
			'a search',
			{ search: 'milk', page: 1 },
			'role=editor&s=milk&comment_type=pings',
		],
		[
			'the order of the title',
			{ sort: { field: 'username', direction: 'desc' as const } },
			'role=editor&s=tea&paged=2&comment_type=pings&orderby=login&order=desc',
		],
		[
			'the order of a column',
			{ sort: { field: 'email', direction: 'asc' as const } },
			'role=editor&s=tea&paged=2&comment_type=pings&orderby=email&order=asc',
		],
		[ 'no filter', { filters: [] }, 'role=editor&s=tea&paged=2' ],
	] )( 'has the arguments for %s', ( _, change, query ) => {
		expect(
			getViewUrl( 'users.php', list, view, { ...view, ...change } )
		).toBe( `users.php?${ query }` );
	} );

	it( 'has no query for the list without arguments', () => {
		const empty = { ...list, args: {} };
		const emptyView = getView( empty );
		expect( getViewUrl( 'users.php', empty, emptyView, emptyView ) ).toBe(
			'users.php'
		);
	} );

	it( 'stays at the same items in a layout with another number of them', () => {
		const media = {
			...list,
			perPage: 20,
			perPages: { grid: 48, list: 20 },
			args: { s: 'tea', m: '202612', paged: '4' },
		};
		const table = getView( media );
		// The 61st file is on the second page of the grid.
		expect(
			getViewUrl( 'upload.php', media, table, {
				...table,
				type: 'grid',
				layout: {},
			} )
		).toBe( 'upload.php?s=tea&m=202612&paged=2&mode=grid' );
		const grid = {
			...media,
			perPage: 48,
			args: { ...media.args, paged: '2' },
		};
		const gridView = {
			...getView( grid ),
			type: 'grid' as const,
			layout: {},
		};
		expect(
			getViewUrl( 'upload.php', grid, gridView, {
				...gridView,
				type: 'table',
			} )
		).toBe( 'upload.php?s=tea&m=202612&paged=3&mode=list' );
	} );
} );
