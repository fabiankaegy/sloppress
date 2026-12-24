import { describe, expect, it } from 'vitest';
import {
	getActiveSlug,
	getEntrySearch,
	getListUrl,
	getViewLayers,
	isSortedByRelevance,
} from '../list-view';
import type { Screen, View, ViewListEntry } from '../types';

const viewList: ViewListEntry[] = [
	{ title: 'All', slug: 'all' },
	{
		title: 'Mine',
		slug: 'mine',
		view: {
			filters: [ { field: 'author', operator: 'isAny', value: [ 7 ] } ],
		},
	},
	{
		title: 'Drafts',
		slug: 'drafts',
		view: {
			filters: [ { field: 'status', operator: 'isAny', value: 'draft' } ],
		},
	},
	{
		title: 'Old drafts',
		slug: 'acme/old-drafts',
		view: {
			filters: [
				{ field: 'status', operator: 'isAny', value: 'draft' },
				{ field: 'date', operator: 'before', value: '2020-01-01' },
			],
		},
	},
];

const defaultView = {
	type: 'table',
	perPage: 20,
	sort: { field: 'date', direction: 'desc' },
	fields: [ 'author', 'categories', 'date' ],
} as View;

const screen = {
	postType: 'post',
	search: {},
	defaultView,
	viewList,
	persistedView: null,
	columns: [ 'categories', 'reading_time' ],
	pluginColumns: [ 'comments', 'reading_time' ],
} as unknown as Screen;

describe( 'the URL of a view', () => {
	it( 'opens the view', () => {
		expect( getActiveSlug( {}, viewList ) ).toBe( 'all' );
		expect( getActiveSlug( { post_status: 'draft' }, viewList ) ).toBe(
			'drafts'
		);
		expect( getActiveSlug( { author: '7' }, viewList ) ).toBe( 'mine' );
		expect( getActiveSlug( { post_status: 'gone' }, viewList ) ).toBe(
			'all'
		);
	} );

	it( 'has the query arguments of the classic list', () => {
		const [ all, mine, drafts ] = viewList;
		expect( getEntrySearch( all, viewList, 'post', 7 ) ).toEqual( {} );
		expect( getEntrySearch( mine, viewList, 'post', 7 ) ).toEqual( {
			author: '7',
		} );
		expect( getEntrySearch( drafts, viewList, 'page', 7 ) ).toEqual( {
			post_type: 'page',
			post_status: 'draft',
		} );
	} );

	it( 'has the slug of a view that the classic list does not have', () => {
		const search = getEntrySearch( viewList[ 3 ], viewList, 'post', 7 );
		expect( search ).toEqual( { view: 'acme/old-drafts' } );
		expect( getActiveSlug( search, viewList ) ).toBe( 'acme/old-drafts' );
		expect( getActiveSlug( { view: 'gone' }, viewList ) ).toBe( 'all' );
	} );
} );

describe( 'getListUrl', () => {
	it( 'leaves out what is empty', () => {
		expect( getListUrl( { s: '', paged: undefined } ) ).toBe( 'edit.php' );
		expect( getListUrl( { post_type: 'page', s: 'green tea' } ) ).toBe(
			'edit.php?post_type=page&s=green+tea'
		);
	} );
} );

describe( 'getViewLayers', () => {
	const getFields = ( changes: Partial< Screen > ) =>
		getViewLayers( { ...screen, ...changes } ).defaultView.fields;

	it( 'shows the columns of the classic list, in its order', () => {
		expect( getFields( {} ) ).toEqual( [
			'author',
			'categories',
			'date',
			'reading_time',
		] );
	} );

	it( 'keeps the columns that a plugin removes from posts removed', () => {
		const changes = {
			defaultView: { ...defaultView, fields: [ 'author' ] } as View,
			columns: [ 'categories' ],
			pluginColumns: [],
		};
		expect( getFields( changes ) ).toEqual( [ 'author' ] );
		// The configuration of pages never has them.
		expect( getFields( { ...changes, postType: 'page' } ) ).toEqual( [
			'author',
			'categories',
			'date',
		] );
	} );

	it( 'has the view that the URL opens', () => {
		const layers = getViewLayers( {
			...screen,
			search: { post_status: 'draft' },
		} );
		expect( layers.activeViewOverrides ).toEqual( viewList[ 2 ].view );
	} );
} );

describe( 'isSortedByRelevance', () => {
	it( 'lists the best matches of a search first, until the user picks an order', () => {
		const isRelevance = ( view: Partial< View > ) =>
			isSortedByRelevance(
				{ ...defaultView, search: 'tea', ...view } as View,
				defaultView
			);
		expect( isRelevance( {} ) ).toBe( true );
		expect( isRelevance( { search: '' } ) ).toBe( false );
		expect( isRelevance( { showLevels: true } ) ).toBe( false );
		expect(
			isRelevance( { sort: { field: 'date', direction: 'asc' } } )
		).toBe( false );
	} );
} );
