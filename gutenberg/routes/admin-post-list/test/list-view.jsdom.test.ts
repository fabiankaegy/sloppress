import { describe, expect, it } from 'vitest';
import type { View } from '@wordpress/dataviews';
import type { Taxonomy } from '@wordpress/core-data';
import {
	getActiveSlug,
	getEntrySearch,
	getListQuery,
	getQuickEditForm,
	getViewParams,
} from '../list-view';
import type { ViewListEntry } from '../../post-list/view-utils';
import type { ScreenData } from '../screen-data';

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

const taxonomies = [
	{
		slug: 'category',
		rest_base: 'categories',
		visibility: { show_admin_column: true },
	},
	{
		slug: 'mood',
		rest_base: 'mood',
		visibility: { show_admin_column: false },
	},
] as Taxonomy[];

const screen = {
	statuses: 'draft,future,pending,private,publish',
	postType: 'post',
	columns: [
		{ id: 'comments', label: 'Comments', isHidden: true },
		{ id: 'reading_time', label: 'Reading time', isHidden: false },
	],
} as ScreenData;

const defaultView = {
	type: 'table',
	perPage: 20,
	sort: { field: 'date', direction: 'desc' },
	fields: [ 'author', 'categories', 'date' ],
} as View;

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

describe( 'getViewParams', () => {
	const config = { default_view: defaultView, view_list: viewList };

	it( 'shows the columns of the classic list, in its order', () => {
		const params = getViewParams( config, screen, taxonomies, {} );
		expect( params.defaultView.fields ).toEqual( [
			'author',
			'categories',
			'date',
			'reading_time',
		] );
	} );

	it( 'keeps the columns that a plugin removes from posts removed', () => {
		const view = { ...defaultView, fields: [ 'author' ] } as View;
		const getFields = ( postType: string ) =>
			getViewParams(
				{ ...config, default_view: view },
				{ ...screen, postType, columns: [] },
				taxonomies,
				{}
			).defaultView.fields;
		expect( getFields( 'post' ) ).toEqual( [ 'author' ] );
		expect( getFields( 'acme_book' ) ).toEqual( [ 'author' ] );
		// The configuration of pages never has them.
		expect( getFields( 'page' ) ).toEqual( [
			'author',
			'categories',
			'date',
		] );
	} );

	it( 'reads the page, the search and the view from the URL', () => {
		const params = getViewParams( config, screen, taxonomies, {
			paged: '3',
			s: 'tea',
			post_status: 'draft',
		} );
		expect( params.queryParams ).toEqual( { page: 3, search: 'tea' } );
		expect( params.activeViewOverrides ).toEqual( viewList[ 2 ].view );
	} );

	it.each( [ undefined, '0', '-2', 'x' ] )(
		'opens the first page for %s',
		( paged ) => {
			const params = getViewParams( config, screen, taxonomies, {
				paged,
			} );
			expect( params.queryParams.page ).toBe( 1 );
		}
	);
} );

describe( 'getListQuery', () => {
	it( 'requests the authors with the posts', () => {
		expect(
			getListQuery( defaultView, defaultView, screen, taxonomies )
		).toEqual( {
			_embed: 'author,wp:featuredmedia',
			per_page: 20,
			orderby: 'date',
			order: 'desc',
			status: 'draft,future,pending,private,publish',
		} );
	} );

	it( 'lists the statuses of plugins with all posts, and one status in its view', () => {
		const pitches = { ...screen, statuses: 'draft,pitch,publish' };
		const getStatuses = ( view: View ) =>
			getListQuery( view, defaultView, pitches, taxonomies ).status;
		expect( getStatuses( defaultView ) ).toBe( 'draft,pitch,publish' );
		expect(
			getStatuses( {
				...defaultView,
				filters: [
					{ field: 'status', operator: 'isAny', value: 'draft' },
				],
			} as View )
		).toBe( 'draft' );
	} );

	it.each( [
		[ 'isAny', 'author' ],
		[ 'isNone', 'author_exclude' ],
	] as const )( 'filters by author with %s', ( operator, param ) => {
		const view = {
			...defaultView,
			filters: [ { field: 'author', operator, value: [ 1, 2 ] } ],
		} as View;
		expect(
			getListQuery( view, defaultView, screen, taxonomies )
		).toMatchObject( {
			[ param ]: '1,2',
		} );
	} );

	it( 'lists the best matches of a search first, until the user picks an order', () => {
		const search = ( view: Partial< View > ) =>
			getListQuery(
				{ ...defaultView, search: 'tea', ...view } as View,
				defaultView,
				screen,
				taxonomies
			).orderby;
		expect( search( {} ) ).toBe( 'relevance' );
		expect( search( { search: '' } ) ).toBe( 'date' );
		expect( search( { showLevels: true } ) ).toBe( 'date' );
		expect( search( { sort: { field: 'date', direction: 'asc' } } ) ).toBe(
			'date'
		);
	} );
} );

it( 'edits the settings of a post in quick edit, and not its content', () => {
	const status = { id: 'status', layout: { type: 'panel' as const } };
	expect(
		getQuickEditForm( {
			fields: [
				'title',
				{ id: 'featured_media', layout: { type: 'regular' } },
				{
					id: 'basics',
					layout: { type: 'card' },
					children: [ 'title', 'meta.client' ],
				},
				status,
				'author',
			],
		} )
	).toEqual( { fields: [ status, 'author' ] } );
} );
