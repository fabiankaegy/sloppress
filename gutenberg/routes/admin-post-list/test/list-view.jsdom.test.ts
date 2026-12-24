import { describe, expect, it } from 'vitest';
import {
	getActiveSlug,
	getChangedView,
	getEntrySearch,
	getListUrl,
	getViewLayers,
	isSortedByRelevance,
} from '../list-view';
import {
	getUserModifications,
	resolveView,
} from '../../../packages/views/src/resolve-view';
import type { Screen, View, ViewListEntry, ViewOverrides } from '../types';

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

	it( 'has a layout with a preview, for what the site shows', () => {
		const getLayouts = ( changes: Partial< Screen > ) =>
			Object.keys(
				getViewLayers( { ...screen, ...changes } ).defaultLayouts
			);
		const trash = { title: 'Trash', slug: 'trash' };
		expect( getLayouts( {} ) ).toEqual( [ 'table', 'grid' ] );
		expect( getLayouts( { hasPreview: true } ) ).toEqual( [
			'table',
			'grid',
			'list',
		] );
		expect(
			getLayouts( {
				hasPreview: true,
				viewList: [ ...viewList, trash ],
				search: { view: 'trash' },
			} )
		).toEqual( [ 'table', 'grid' ] );
	} );

	it( 'keeps the columns of the table while the list has its own', () => {
		let current: Screen = { ...screen, hasPreview: true };
		const getCurrentView = () => resolveView( getViewLayers( current ) );
		// Like `DataViews` and the server do.
		const change = ( changes: Partial< View > ) => {
			const layers = getViewLayers( current );
			const view = getCurrentView();
			const newView = getChangedView(
				{ ...view, ...changes } as View,
				view,
				layers.defaultView
			);
			current = {
				...current,
				persistedView: getUserModifications( newView, layers ) ?? null,
			};
		};
		const changeType = ( type: 'table' | 'list' ) =>
			change( {
				type,
				...( getViewLayers( current ).defaultLayouts[
					type
				] as object ),
			} as Partial< View > );

		change( { fields: [ 'date' ] } );
		changeType( 'list' );
		expect( getCurrentView() ).toMatchObject( {
			type: 'list',
			fields: [ 'author', 'status' ],
			showMedia: true,
		} );

		changeType( 'table' );
		expect( getCurrentView() ).toMatchObject( {
			type: 'table',
			fields: [ 'date' ],
			showMedia: false,
		} );

		// Columns that nobody changed are not saved, so that new ones of plugins show.
		change( { fields: getViewLayers( current ).defaultView.fields } );
		changeType( 'list' );
		changeType( 'table' );
		expect( current.persistedView ).toBeNull();
	} );

	it( 'only has a list when there is a form to show next to it', () => {
		const getLayers = ( hasForm: boolean, changes: Partial< Screen > ) =>
			getViewLayers( {
				...screen,
				defaultLayouts: { list: { fields: [ 'meta.isbn' ] } },
				...changes,
				hasForm,
			} );
		const list = { defaultView: { ...defaultView, type: 'list' } as View };
		expect( resolveView( getLayers( true, list ) ) ).toMatchObject( {
			type: 'list',
			fields: [ 'meta.isbn' ],
		} );
		expect( resolveView( getLayers( false, list ) ).type ).toBe( 'table' );

		// Someone chose the list, and then a plugin added a meta box.
		const chosen = { persistedView: { type: 'list' } as ViewOverrides };
		expect( resolveView( getLayers( true, chosen ) ).type ).toBe( 'list' );
		expect( resolveView( getLayers( false, chosen ) ).type ).toBe(
			'table'
		);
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
