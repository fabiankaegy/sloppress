import { describe, expect, it } from 'vitest';
import { getView, getViewUrl } from '../list-view';
import type { List } from '../types';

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
} );
