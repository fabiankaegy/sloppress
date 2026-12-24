import type { View } from '@wordpress/dataviews';
import { describe, expect, it } from 'vitest';
import type { ListTable } from '../list-table';
import { getArgsFromView, getViewFromArgs, parseUrl } from '../url';

const table = {
	columns: [
		{ id: 'username', orderby: 'login' },
		{ id: 'email', orderby: 'email' },
		{ id: 'plan' },
	],
	rows: [],
	filters: [
		{ name: 'plan', label: 'Plan', defaultValue: '0', elements: [] },
	],
	perPage: 20,
	sort: { field: 'username', direction: 'asc' },
} as unknown as ListTable;

describe( 'the URL of a list', () => {
	it( 'has a path and arguments', () => {
		expect( parseUrl( '/users.php?role=author&s=a%20b' ) ).toEqual( {
			path: '/users.php',
			args: { role: 'author', s: 'a b' },
		} );
		expect( parseUrl( '/users.php' ) ).toEqual( {
			path: '/users.php',
			args: {},
		} );
	} );

	it( 'has the search, the page and the filters of the view', () => {
		expect(
			getViewFromArgs( table, { s: 'ada', paged: '3', plan: 'pro' } )
		).toEqual( {
			search: 'ada',
			page: 3,
			perPage: 20,
			sort: { field: 'username', direction: 'asc' },
			filters: [ { field: 'plan', operator: 'is', value: 'pro' } ],
		} );
		expect( getViewFromArgs( table, { plan: '0' } ).filters ).toEqual( [] );
	} );

	it( 'changes with the view, and keeps the arguments that the list does not know', () => {
		const args = { role: 'author', paged: '3', s: 'ada' };
		const view = {
			type: 'table',
			...getViewFromArgs( table, args ),
		} as View;

		expect( getArgsFromView( table, args, view, view ) ).toEqual( args );
		expect(
			getArgsFromView( table, args, view, {
				...view,
				page: 1,
				search: '',
				sort: { field: 'email', direction: 'desc' },
				filters: [ { field: 'plan', operator: 'is', value: 'pro' } ],
			} )
		).toEqual( {
			role: 'author',
			orderby: 'email',
			order: 'desc',
			plan: 'pro',
		} );
	} );

	it( 'ignores an order that the server does not have', () => {
		const view = { type: 'table', ...getViewFromArgs( table, {} ) } as View;

		expect(
			getArgsFromView( table, {}, view, {
				...view,
				sort: { field: 'plan', direction: 'asc' },
			} )
		).toEqual( {} );
	} );
} );
