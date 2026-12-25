import { beforeEach, describe, expect, it, vi } from 'vitest';
import apiFetch from '@wordpress/api-fetch';
import {
	compareItems,
	createStore,
	getItems,
	getTotal,
	type Store,
} from '../store';
import type { Action, Answer, Item, Kind } from '../types';

vi.mock( '@wordpress/api-fetch', () => ( { default: vi.fn() } ) );

const request = vi.mocked( apiFetch );

const KINDS: Kind[] = [
	{
		name: 'core/failed-update',
		label: 'Failed update',
		plural: 'Failed updates',
		icon: '',
		isBroken: true,
		count: 1,
	},
	{
		name: 'core/comment',
		label: 'Comment',
		plural: 'Comments',
		icon: '',
		isBroken: false,
		count: 3,
	},
];

const approve: Action = {
	label: 'Approve',
	requests: [ { path: '/approve', data: { status: 'approved' } } ],
	undo: { path: '/hold' },
	done: 'Comment approved',
};
const send: Action = {
	label: 'Send',
	requests: [ { path: '/one' }, { path: '/two' } ],
	question: 'Send it?',
	done: 'Sent',
};

const getItem = ( id: string, date: number | null, more = {} ): Item => ( {
	id: `core/comment/${ id }`,
	kind: 'core/comment',
	title: `Comment ${ id }`,
	longTitle: `Comment ${ id }`,
	line: '',
	text: '',
	isQuote: false,
	person: '',
	date,
	isBroken: false,
	facts: [],
	actions: [ approve, send ],
	...more,
} );

const ITEMS = [
	getItem( '9', 1, {
		id: 'core/failed-update/9',
		kind: 'core/failed-update',
		isBroken: true,
	} ),
	getItem( '3', 300 ),
	getItem( '2', 200 ),
	getItem( '1', 100 ),
];

/** What the server has, and which requests do not work. */
let server: { items: Item[]; errors: Record< string, string > };
let messages: {
	content: string;
	actions?: { onClick: () => Promise< boolean > }[];
}[];
let numbers: number[];
let store: Store;

const getTitles = () =>
	getItems( store.getState() ).map( ( { title } ) => title );
const getCurrent = () => {
	const state = store.getState();
	return getItems( state )[ state.index ]?.title;
};
const getPosts = () =>
	request.mock.calls
		.map( ( [ options ] ) => options as { path: string; method?: string } )
		.filter( ( { method } ) => method === 'POST' )
		.map( ( { path } ) => path );

beforeEach( async () => {
	server = { items: ITEMS, errors: {} };
	messages = [];
	numbers = [];
	request.mockReset().mockImplementation( async ( options ) => {
		const { path } = options as { path: string };
		await Promise.resolve();
		if ( server.errors[ path ] ) {
			throw { code: 'no', message: server.errors[ path ] };
		}
		if ( ! path.startsWith( '/wp/v2/notifications?' ) ) {
			return {};
		}
		const params = new URLSearchParams( path.split( '?' )[ 1 ] );
		const include = params.getAll( 'include[]' );
		const kinds = params.getAll( 'kinds[]' );
		return {
			items: server.items.filter(
				( { id, kind } ) =>
					( ! include.length || include.includes( id ) ) &&
					( ! kinds.length || kinds.includes( kind ) )
			),
			kinds: KINDS,
			later: 0,
			next: null,
		} satisfies Answer;
	} );
	( window as any ).wp = {
		adminApp: {
			showMessage: ( message: ( typeof messages )[ 0 ] ) => {
				messages.push( message );
				return message;
			},
			removeMessage: ( message: ( typeof messages )[ 0 ] ) =>
				( messages = messages.filter(
					( other ) => other !== message
				) ),
			refreshScreen: async () => {},
			trackChange: () => {},
		},
	};
	store = createStore(
		( number ) => numbers.push( number ),
		() => true,
		() => {}
	);
	await store.refresh();
	request.mockClear();
} );

describe( 'the notifications', () => {
	it( 'have the order of the server', () => {
		const mixed = [
			getItem( '2', 100 ),
			getItem( '10', 100 ),
			getItem( '4', null ),
			ITEMS[ 0 ],
			getItem( '5', 200 ),
		];
		expect(
			mixed.sort( compareItems ).map( ( { title } ) => title )
		).toEqual( [
			'Comment 9',
			'Comment 4',
			'Comment 5',
			'Comment 10',
			'Comment 2',
		] );
	} );

	it( 'are gone right away, and come back with "Undo"', async () => {
		store.select( 1 );
		void store.run( ITEMS[ 1 ], approve );
		expect( getCurrent() ).toBe( 'Comment 2' );
		expect( getTotal( store.getState(), 'all' ) ).toBe( 3 );
		expect( numbers.at( -1 ) ).toBe( 3 );
		expect( messages[ 0 ].content ).toBe( 'Comment approved' );

		expect( await messages[ 0 ].actions![ 0 ].onClick() ).toBe( true );
		expect( getPosts() ).toEqual( [ '/approve', '/hold' ] );
		expect( getCurrent() ).toBe( 'Comment 3' );
		expect( numbers.at( -1 ) ).toBe( 4 );
	} );

	it( 'show again when it does not work', async () => {
		server.errors[ '/approve' ] = 'The database is gone.';
		store.select( 1 );
		void store.run( ITEMS[ 1 ], approve );
		expect( getCurrent() ).toBe( 'Comment 2' );
		await vi.waitFor( () => expect( getCurrent() ).toBe( 'Comment 3' ) );
		expect( getTitles() ).toHaveLength( 4 );
		expect( messages ).toEqual( [] );
	} );

	it( 'come next when it does not work and someone already went on', async () => {
		server.errors[ '/approve' ] = 'The database is <b>gone</b>.';
		store.select( 2 );
		void store.run( ITEMS[ 1 ], approve );
		store.select( 1 );
		await vi.waitFor( () =>
			expect( getTitles() ).toEqual( [
				'Comment 9',
				'Comment 2',
				'Comment 3',
				'Comment 1',
			] )
		);
		expect( getCurrent() ).toBe( 'Comment 2' );
		expect( store.getState().problems[ ITEMS[ 1 ].id ].reason ).toBe(
			'The database is gone.'
		);
		// Nobody can undo what did not happen.
		expect( messages.map( ( { content } ) => content ) ).toEqual( [
			'Comment 3: The database is gone.',
		] );
	} );

	it( 'are not changed again when someone else was faster', async () => {
		server.items = ITEMS.filter( ( item ) => item !== ITEMS[ 1 ] );
		store.select( 1 );
		void store.run( ITEMS[ 1 ], approve );
		await vi.waitFor( () =>
			expect( messages.map( ( { content } ) => content ) ).toEqual( [
				'Someone else has already done that',
			] )
		);
		expect( getPosts() ).toEqual( [] );
		expect( getTitles() ).not.toContain( 'Comment 3' );
	} );

	it( 'stay until the server has done what nobody can undo, and only repeat what is missing', async () => {
		server.errors[ '/two' ] = 'No mail.';
		store.select( 1 );
		const run = store.run( ITEMS[ 1 ], send );
		expect( getCurrent() ).toBe( 'Comment 3' );
		expect( store.getState().busy[ ITEMS[ 1 ].id ] ).toBe( send );
		expect( await run ).toBe( false );
		expect( getCurrent() ).toBe( 'Comment 3' );
		const { action, reason } = store.getState().problems[ ITEMS[ 1 ].id ];
		expect( reason ).toBe( 'No mail.' );
		expect( store.getState().busy ).toEqual( {} );

		server.errors = {};
		expect( await store.run( ITEMS[ 1 ], action ) ).toBe( true );
		expect( getPosts() ).toEqual( [ '/one', '/two', '/two' ] );
		expect( getCurrent() ).toBe( 'Comment 2' );
		expect( store.getState().problems ).toEqual( {} );
	} );

	it( 'do not come back with an answer from before a change', async () => {
		const refresh = store.refresh();
		void store.run( ITEMS[ 1 ], approve );
		server.items = ITEMS.filter( ( item ) => item !== ITEMS[ 1 ] );
		await refresh;
		expect( getTitles() ).toEqual( [
			'Comment 9',
			'Comment 2',
			'Comment 1',
		] );
	} );

	it( 'show all again when the last one of a kind is done', async () => {
		store.setFilter( 'broken' );
		expect( getTitles() ).toEqual( [ 'Comment 9' ] );
		void store.run( ITEMS[ 0 ], approve );
		expect( store.getState().filter ).toBe( 'all' );
		expect( getCurrent() ).toBe( 'Comment 3' );
	} );

	it( 'can wait until tomorrow', async () => {
		store.postponeItem( ITEMS[ 0 ] );
		expect( getCurrent() ).toBe( 'Comment 3' );
		await vi.waitFor( () => expect( store.getState().later ).toBe( 1 ) );
		expect( messages ).toHaveLength( 1 );
		await store.showLater();
		expect( store.getState().later ).toBe( 0 );
		expect( getTitles() ).toHaveLength( 4 );
		// There is nothing to undo anymore.
		expect( messages ).toEqual( [] );
	} );

	it( 'change the number of comments that wait', async () => {
		document.body.innerHTML = `
			<div id="adminmenu"><span class="awaiting-mod"><span class="pending-count">1,000</span><span class="comments-in-moderation-text"></span></span></div>
			<div id="wpadminbar"><span class="awaiting-mod pending-count">1</span></div>`;
		const getCounts = () =>
			Array.from(
				document.querySelectorAll( '.pending-count' ),
				( { textContent } ) => textContent
			);
		void store.run( ITEMS[ 1 ], approve );
		expect( getCounts() ).toEqual( [ '999', '0' ] );
		expect( document.querySelectorAll( '.count-0' ) ).toHaveLength( 1 );
		expect(
			document.querySelector( '.comments-in-moderation-text' )!
		).toHaveTextContent( '999 Comments in moderation' );
		await messages[ 0 ].actions![ 0 ].onClick();
		expect( getCounts() ).toEqual( [ '1,000', '1' ] );

		// It still waits.
		store.postponeItem( ITEMS[ 1 ] );
		expect( getCounts() ).toEqual( [ '1,000', '1' ] );

		server.errors[ '/approve' ] = 'No.';
		void store.run( ITEMS[ 2 ], approve );
		expect( getCounts() ).toEqual( [ '999', '0' ] );
		await vi.waitFor( () =>
			expect( getCounts() ).toEqual( [ '1,000', '1' ] )
		);
	} );
} );
