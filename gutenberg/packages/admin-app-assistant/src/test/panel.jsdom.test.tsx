import {
	act,
	fireEvent,
	render,
	screen,
	waitFor,
} from '@testing-library/react';
import { speak } from '@wordpress/a11y';
import apiFetch from '@wordpress/api-fetch';
import { watchRun, type ConversationTurn } from '@wordpress/runs';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createAssistant } from '../conversation';
import { Panel } from '../panel';

vi.mock( '@wordpress/a11y', () => ( { speak: vi.fn() } ) );
vi.mock( '@wordpress/api-fetch', () => ( { default: vi.fn() } ) );
vi.mock( '@wordpress/runs', async ( original ) => ( {
	...( await original< typeof import( '@wordpress/runs' ) >() ),
	watchRun: vi.fn(),
} ) );

const fetchMock = vi.mocked( apiFetch );
const spoken = () => vi.mocked( speak ).mock.calls.map( ( [ text ] ) => text );

const change = ( status: string, more = {} ) => ( {
	state: 'ready',
	kind: 'change',
	data: {
		id: 812,
		page: 149,
		title: 'Shop',
		status,
		details: '',
		reason: '',
		warning: '',
		obstacle: '',
		hasSpaces: false,
		isOutdated: false,
		version: 'v1',
		canUndo: status === 'published',
		fields: [
			{
				id: 'post_content',
				name: 'Content',
				diff: '<table><tr><td class="diff-deletedline">It costs <del>28</del> &lt;b&gt;now&lt;/b&gt;</td><td class="diff-addedline">It costs <ins>32</ins> &lt;b&gt;now&lt;/b&gt;</td></tr></table>',
			},
		],
		viewUrl: 'http://localhost/shop',
		url: 'http://localhost/review',
		...more,
	},
} );

const turn = ( more: Partial< ConversationTurn > ): ConversationTurn => ( {
	id: 'turn-1',
	said: 'Change 28 to 32',
	at: Math.floor( Date.now() / 1000 ),
	state: 'completed',
	last: 5,
	items: [],
	error: '',
	missing: '',
	forgets: 0,
	undo: null,
	...more,
} );

/** What the server answers, by the end of the path. */
let answers: Record< string, ( data: any ) => unknown >;

function open( turns?: ConversationTurn[] ) {
	const assistant = createAssistant( () => {} );
	const stage = document.body.appendChild( document.createElement( 'div' ) );
	const onClose = vi.fn();
	render(
		<Panel
			assistant={ assistant }
			settings={ {
				canAsk: true,
				pageUrl: 'all',
				suggestions: [ 'What is new?' ],
			} }
			stage={ stage }
			isOpen
			getContext={ () => null }
			onClose={ onClose }
		/>
	);
	if ( turns ) {
		answers[ 'conversations/c-1' ] = () => ( {
			id: 'c-1',
			title: 'Prices',
			state: 'completed',
			turns,
			more: false,
		} );
		act( () => assistant.open( 'c-1' ) );
	}
	return { assistant, onClose };
}

beforeEach( () => {
	window.matchMedia ??= ( () => ( { matches: true } ) ) as any;
	window.ResizeObserver ??= class {
		observe() {}
		unobserve() {}
		disconnect() {}
	} as any;
	answers = { conversations: () => [] };
	fetchMock.mockImplementation( ( async ( { path, data }: any ) => {
		const key = Object.keys( answers )
			.sort( ( a, b ) => b.length - a.length )
			.find( ( end ) => path.split( '?' )[ 0 ].endsWith( end ) );
		if ( ! key ) {
			throw new Error( `No answer for ${ path }` );
		}
		return answers[ key ]( data );
	} ) as any );
	vi.mocked( watchRun ).mockResolvedValue( null );
} );
afterEach( () => {
	vi.clearAllMocks();
} );

describe( 'a change in the text', () => {
	const text = 'It is there once.\n\n[[change 812]]';
	const items = [ { type: 'text' as const, id: 'agent/model-1', text } ];

	it( 'shows the words as text, publishes, and can be undone', async () => {
		answers.references = () => ( { 'change:812': change( 'waiting' ) } );
		answers[ 'references/act' ] = ( { action } ) => ( {
			reference: change( action === 'undo' ? 'undone' : 'published' ),
			message: '',
			question: '',
		} );
		open( [ turn( { items } ) ] );
		const publish = await screen.findByRole( 'button', {
			name: 'Publish',
		} );
		expect( screen.getByRole( 'deletion' ) ).toHaveTextContent( '28' );
		// The markup in it is not used.
		expect( screen.getByRole( 'article' ).innerHTML ).not.toContain(
			'<b>'
		);

		publish.focus();
		fireEvent.click( publish );
		const undo = await screen.findByRole( 'button', { name: 'Undo' } );
		expect( fetchMock ).toHaveBeenLastCalledWith(
			expect.objectContaining( {
				data: expect.objectContaining( {
					reference: 'change:812',
					action: 'publish',
					version: 'v1',
				} ),
			} )
		);
		expect( undo ).toHaveFocus();
		expect( spoken() ).toContain( 'Published' );

		fireEvent.click( undo );
		expect( await screen.findByText( 'Undone' ) ).toBeVisible();
	} );

	it( 'asks before it publishes more than the words say', async () => {
		answers.references = () => ( {
			'change:812': change( 'waiting', {
				warning: 'It has a link to evil.example.',
			} ),
		} );
		answers[ 'references/act' ] = () => ( {
			reference: change( 'published' ),
			message: '',
			question: '',
		} );
		open( [ turn( { items } ) ] );
		fireEvent.click(
			await screen.findByRole( 'button', { name: 'Publish' } )
		);
		const again = await screen.findByRole( 'button', {
			name: 'Publish anyway',
		} );
		expect(
			fetchMock.mock.calls.some( ( [ { path } ] ) =>
				path?.endsWith( '/act' )
			)
		).toBe( false );
		fireEvent.click( again );
		expect( await screen.findByText( 'Published' ) ).toBeVisible();
	} );

	it( 'shows all changes before somebody can publish them', async () => {
		const row = ( word: string ) =>
			`<tr><td class="diff-deletedline"><del>old</del></td><td class="diff-addedline"><ins>${ word }</ins></td></tr>`;
		const words = [ 'one', 'two', 'three', 'four', 'five' ];
		answers.references = () => ( {
			'change:812': change( 'waiting', {
				fields: [
					{
						id: 'post_content',
						name: 'Content',
						diff: `<table>${ words.map( row ).join( '' ) }</table>`,
					},
				],
			} ),
		} );
		open( [ turn( { items } ) ] );
		await screen.findByRole( 'button', { name: 'Show all 5 changes' } );
		expect( screen.getAllByRole( 'insertion' ) ).toHaveLength( 3 );
		// The first click on "Publish" does the same as the button, and nothing more.
		fireEvent.click( screen.getByRole( 'button', { name: 'Publish' } ) );
		expect( screen.getAllByRole( 'insertion' ) ).toHaveLength( 5 );
		expect( spoken() ).toContain( 'Look at all changes first.' );
		expect(
			fetchMock.mock.calls.some( ( [ { path } ] ) =>
				path?.endsWith( '/act' )
			)
		).toBe( false );
	} );

	it( 'says why it did not work, and shows how it is now', async () => {
		let status = 'waiting';
		answers.references = () => ( { 'change:812': change( status ) } );
		answers[ 'references/act' ] = () => {
			status = 'declined';
			throw new Error( 'Somebody has decided already.' );
		};
		open( [ turn( { items } ) ] );
		fireEvent.click(
			await screen.findByRole( 'button', { name: 'Publish' } )
		);
		await screen.findByText( 'Somebody has decided already.' );
		await screen.findByText( 'Not used' );
		expect(
			screen.queryByRole( 'button', { name: 'Publish' } )
		).not.toBeInTheDocument();
	} );

	it( 'shows the words of a change that is only in a sentence', async () => {
		answers.references = () => ( { 'change:812': change( 'waiting' ) } );
		open( [
			turn( {
				items: [
					{
						type: 'change',
						id: 3,
						action: 'propose',
						object: { type: 'change', id: 812 },
					},
					{
						type: 'text',
						id: 'agent/model-1',
						text: 'I changed [[change 812]] for you.',
					},
				],
			} ),
		] );
		expect(
			await screen.findByRole( 'button', { name: 'Publish' } )
		).toBeVisible();
		expect( screen.getByRole( 'insertion' ) ).toHaveTextContent( '32' );
	} );

	it( 'leads to the review when the page has changed', async () => {
		answers.references = () => ( {
			'change:812': change( 'waiting', { isOutdated: true } ),
		} );
		open( [ turn( { items } ) ] );
		expect(
			await screen.findByRole( 'link', { name: 'Review' } )
		).toBeVisible();
		expect(
			screen.queryByRole( 'button', { name: 'Publish' } )
		).not.toBeInTheDocument();
	} );

	it( 'shows a change that the model does not mention', async () => {
		answers.references = () => ( { 'change:812': change( 'waiting' ) } );
		open( [
			turn( {
				items: [
					{
						type: 'change',
						id: 3,
						action: 'propose',
						object: { type: 'change', id: 812 },
					},
					{ type: 'text', id: 'agent/model-1', text: 'All done.' },
				],
			} ),
		] );
		expect(
			await screen.findByRole( 'button', { name: 'Publish' } )
		).toBeVisible();
	} );
} );

describe( 'what can not show', () => {
	it.each( [
		[ { state: 'gone' }, 'This does not exist anymore.' ],
		[ { state: 'hidden' }, 'You can’t see this.' ],
		[ { state: 'unknown' }, 'This can’t be shown here.' ],
		[
			{
				state: 'trash',
				kind: 'page',
				data: { title: 'Directions', since: 'December 20' },
			},
			'“Directions” is in the trash since December 20.',
		],
	] )( 'says so for %o', async ( reference, sentence ) => {
		answers.references = () => ( { 'page:7': reference } );
		open( [
			turn( {
				items: [ { type: 'text', id: 'm', text: '[[page 7]]' } ],
			} ),
		] );
		expect( await screen.findByText( sentence ) ).toBeVisible();
	} );

	it( 'loads it again', async () => {
		answers.references = () => {
			throw new Error( 'offline' );
		};
		open( [
			turn( {
				items: [ { type: 'text', id: 'm', text: '[[page 7]]' } ],
			} ),
		] );
		const again = await screen.findByRole( 'button', {
			name: 'Try again',
		} );
		answers.references = () => ( { 'page:7': { state: 'gone' } } );
		fireEvent.click( again );
		expect(
			await screen.findByText( 'This does not exist anymore.' )
		).toBeVisible();
	} );
} );

describe( 'a request', () => {
	const type = ( value: string ) => {
		const field = screen.getByRole( 'textbox' );
		fireEvent.change( field, { target: { value } } );
		fireEvent.keyDown( field, { key: 'Enter' } );
		return field as HTMLTextAreaElement;
	};

	it( 'shows at once, and streams without talking all the time', async () => {
		let emit: ( event: any ) => void = () => {};
		let finish: ( run: any ) => void = () => {};
		vi.mocked( watchRun ).mockImplementation( ( _id, options ) => {
			emit = options!.onEvent!;
			return new Promise( ( resolve ) => {
				finish = resolve;
			} );
		} );
		answers.conversations = ( data ) =>
			data
				? {
						conversation: 'c-1',
						turn: 'turn-1',
						is_new: true,
						state: 'queued',
					}
				: [];
		answers.references = () => ( {} );
		open();
		type( 'What is new?' );
		await screen.findByText( 'What is new?', { selector: 'h2 span' } );

		await waitFor( () => expect( watchRun ).toHaveBeenCalled() );
		const words = 'There are three new posts.'.split( /(?<= )/ );
		words.forEach( ( text, index ) =>
			emit( {
				seq: index + 1,
				time: 1,
				part: 'agent/model-1',
				type: 'text',
				data: { text },
			} )
		);
		await screen.findByText( 'There are three new posts.' );
		expect( spoken() ).toEqual( [ 'Working' ] );

		await act( async () =>
			finish( { state: 'completed', questions: {}, error: null } )
		);
		expect( spoken() ).toEqual( [
			'Working',
			'There are three new posts.',
		] );
	} );

	it( 'gives the words back when they did not arrive', async () => {
		answers.conversations = ( data ) => {
			if ( data ) {
				throw new Error( 'No connection.' );
			}
			return [];
		};
		open();
		type( 'A long request' );
		await screen.findByText( 'No connection.' );
		expect(
			screen.getByRole( 'textbox' ) as HTMLTextAreaElement
		).toHaveValue( 'A long request' );
	} );

	it( 'does not send while somebody writes in an IME', async () => {
		open();
		await waitFor( () => expect( fetchMock ).toHaveBeenCalled() );
		const field = screen.getByRole( 'textbox' );
		fireEvent.change( field, { target: { value: 'にほ' } } );
		fireEvent.keyDown( field, { key: 'Enter', isComposing: true } );
		expect( field as HTMLTextAreaElement ).toHaveValue( 'にほ' );
	} );

	it( 'closes with Escape', async () => {
		const { onClose } = open();
		await waitFor( () => expect( fetchMock ).toHaveBeenCalled() );
		fireEvent.keyDown( screen.getByRole( 'textbox' ), { key: 'Escape' } );
		expect( onClose ).toHaveBeenCalled();
	} );
} );

describe( 'a question', () => {
	const ask = ( question: any, more: any = {} ) => {
		const sent: unknown[] = [];
		answers.answer = ( { answer } ) => {
			sent.push( answer );
			return {};
		};
		vi.mocked( watchRun ).mockReturnValue( new Promise( () => {} ) );
		open( [
			turn( {
				state: 'waiting',
				items: [
					{
						type: 'question',
						id: 'q-1',
						question,
						answer: null,
						at: null,
						...more,
					},
				],
			} ),
		] );
		return sent;
	};

	it( 'has likely answers as buttons, and room for another one', async () => {
		const sent = ask( {
			message: 'How long?',
			is_from_model: true,
			fields: { answer: { type: 'string', examples: [ 'Short' ] } },
			required: [ 'answer' ],
		} );
		fireEvent.click(
			await screen.findByRole( 'button', { name: 'Something else…' } )
		);
		const field = screen.getByRole( 'textbox', { name: 'Your answer' } );
		expect( field ).toHaveFocus();
		expect( screen.getByText( /Never tell it a password/ ) ).toBeVisible();
		expect(
			screen.getByRole( 'button', { name: 'Answer' } )
		).toHaveAttribute( 'aria-disabled', 'true' );
		fireEvent.change( field, { target: { value: 'As long as needed' } } );
		fireEvent.click( screen.getByRole( 'button', { name: 'Answer' } ) );
		await waitFor( () =>
			expect( sent ).toEqual( [
				{
					action: 'accept',
					content: { answer: 'As long as needed' },
				},
			] )
		);
		expect( screen.getByText( 'As long as needed' ) ).toBeVisible();
	} );

	it( 'shows all things before somebody can agree to them', async () => {
		const items = Array.from( { length: 10 }, ( _, index ) => ( {
			id: `i-${ index }`,
			message: `Publish number ${ index }?`,
		} ) );
		const sent = ask( {
			message: 'Publish these?',
			items,
			button: 'Publish',
		} );
		const showAll = await screen.findByRole( 'button', {
			name: 'Show all 10',
		} );
		// It is not the one that agrees, so two clicks do not agree either.
		expect(
			screen.getByRole( 'button', { name: 'Publish (10)' } )
		).toHaveAttribute( 'aria-disabled', 'true' );
		expect( screen.getAllByRole( 'checkbox' ) ).toHaveLength( 8 );
		fireEvent.click( showAll, { detail: 1 } );
		fireEvent.click( showAll, { detail: 2 } );
		expect( screen.getAllByRole( 'checkbox' ) ).toHaveLength( 10 );
		expect(
			screen.getByRole( 'checkbox', { name: 'Publish number 8?' } )
		).toHaveFocus();
		expect( sent ).toEqual( [] );
		fireEvent.click(
			screen.getByRole( 'checkbox', { name: 'Publish number 9?' } )
		);
		// Not in the first moment.
		const agree = screen.getByRole( 'button', { name: 'Publish (9)' } );
		fireEvent.click( agree );
		expect( sent ).toEqual( [] );
		await new Promise( ( done ) => setTimeout( done, 600 ) );
		fireEvent.click( agree );
		await waitFor( () => expect( sent ).toHaveLength( 1 ) );
		expect( ( sent[ 0 ] as any ).content.items ).not.toContain( 'i-9' );
		expect( screen.getByText( 'Yes, to 9 of 10' ) ).toBeVisible();
	} );

	it( 'says that the model asks, and believes nobody else about it', async () => {
		ask( {
			message: 'The assistant wants to know: “Which one?”',
			own_words: 'Which one?',
			is_from_model: true,
			fields: { answer: { type: 'string', examples: [ 'One' ] } },
			required: [ 'answer' ],
		} );
		expect(
			await screen.findByText( 'The assistant asks:' )
		).toBeVisible();
		expect( screen.getByText( 'Which one?' ) ).toBeVisible();
		// A screen reader says it, too.
		expect( spoken() ).toContain(
			'The assistant wants to know: “Which one?”'
		);
	} );

	it( 'shows the message when no model wrote the question', async () => {
		ask( { message: 'Delete the shop?', own_words: 'Tea?' } );
		expect( await screen.findByText( 'Delete the shop?' ) ).toBeVisible();
		expect( screen.queryByText( 'Tea?' ) ).not.toBeInTheDocument();
	} );

	it( 'shows what a choice is about, and can be left without one', async () => {
		const sent = ask( {
			message: 'Which one?',
			asker: 'The assistant asks:',
			note: 'It counts at once.',
			parts: { heading: 'Which one?', notes: 'It has 2 comments.' },
			fields: { answer: { type: 'string', enum: [ 'One', 'Two' ] } },
			required: [ 'answer' ],
		} );
		await screen.findByRole( 'button', { name: 'One' } );
		for ( const text of [
			'The assistant asks:',
			'It counts at once.',
			'It has 2 comments.',
		] ) {
			expect( screen.getByText( text ) ).toBeVisible();
		}
		fireEvent.click(
			screen.getByRole( 'button', { name: 'Do not answer' } )
		);
		await waitFor( () =>
			expect( sent ).toEqual( [ { action: 'decline' } ] )
		);
	} );

	it( 'says no', async () => {
		const sent = ask( {
			message: 'Delete “Old” for good?',
			button: 'Delete',
			is_destructive: true,
			parts: {
				heading: 'Delete “Old” for good?',
				notes: 'It has <b>2</b> comments.',
			},
		} );
		expect(
			await screen.findByText( 'It has <b>2</b> comments.' )
		).toBeVisible();
		fireEvent.click( screen.getByRole( 'button', { name: 'No' } ) );
		await waitFor( () =>
			expect( sent ).toEqual( [ { action: 'decline' } ] )
		);
	} );
} );

describe( 'the texts of images', () => {
	it( 'shows the image with its new text, and no markup', async () => {
		answers.references = () => ( {
			'change:812': {
				...change( 'waiting' ),
				data: {
					...change( 'waiting' ).data,
					fields: [
						{
							id: 'post_content',
							name: 'Content',
							diff: '',
							images: [
								{
									url: 'http://localhost/boat.jpg',
									old: '',
									new: 'A <b>red</b> boat',
								},
							],
						},
					],
				},
			},
		} );
		open( [
			turn( {
				items: [ { type: 'text', id: 'm', text: '[[change 812]]' } ],
			} ),
		] );
		expect( await screen.findByText( 'A <b>red</b> boat' ) ).toBeVisible();
		// eslint-disable-next-line testing-library/no-node-access -- Its text is next to it, so it has no role.
		expect( document.querySelector( 'img' ) ).toHaveAttribute(
			'src',
			'http://localhost/boat.jpg'
		);
		expect( screen.queryByText( /Only spaces/ ) ).not.toBeInTheDocument();
	} );
} );

describe( 'pages to tick', () => {
	it( 'keeps the ticks, and says the choice in one line', async () => {
		answers.references = () =>
			Object.fromEntries(
				[ 1, 2, 9 ].map( ( id ) => [
					`page:${ id }`,
					{
						state: 'ready',
						kind: 'page',
						data: { id, title: `Page ${ id }`, status: '' },
					},
				] )
			);
		open( [
			turn( {
				items: [ { type: 'text', id: 'm', text: '[[pages 1 2]]' } ],
			} ),
			turn( {
				id: 'turn-2',
				said: 'Go on with 1 of 2 pages [[pages 2]]',
			} ),
			// Nobody has offered this one, so its title shows.
			turn( { id: 'turn-3', said: 'And this [[pages 9]]' } ),
		] );
		const first = await screen.findByRole( 'checkbox', { name: 'Page 1' } );
		const second = screen.getByRole( 'checkbox', { name: 'Page 2' } );
		expect( first ).not.toBeChecked();
		expect( second ).toBeChecked();
		expect( second ).toHaveAttribute( 'aria-disabled', 'true' );
		expect(
			screen.getByRole( 'heading', { name: 'Go on with 1 of 2 pages' } )
		).toBeVisible();
		expect(
			screen.getByRole( 'heading', { name: /And this.*Page 9/ } )
		).toBeVisible();
	} );

	it( 'goes on with the ones that somebody leaves ticked', async () => {
		const page = ( id: number ) => ( {
			state: 'ready',
			kind: 'page',
			data: {
				id,
				title: `Page ${ id }`,
				status: '',
				viewUrl: 'http://localhost/',
				editUrl: '',
			},
		} );
		answers.references = () => ( {
			'page:1': page( 1 ),
			'page:2': page( 2 ),
			'page:3': { state: 'hidden' },
		} );
		const said: string[] = [];
		answers[ 'conversations/c-1' ] = () => ( {} );
		open( [
			turn( {
				items: [ { type: 'text', id: 'm', text: '[[pages 1 2 3]]' } ],
			} ),
		] );
		const second = await screen.findByRole( 'checkbox', {
			name: 'Page 2',
		} );
		expect(
			screen.getByRole( 'checkbox', { name: 'Page' } )
		).toHaveAttribute( 'aria-disabled', 'true' );
		expect(
			screen.getByRole( 'button', { name: 'Go on with 2 pages' } )
		).toBeVisible();
		const load = answers[ 'conversations/c-1' ];
		answers[ 'conversations/c-1' ] = ( data ) => {
			if ( data?.text ) {
				said.push( data.text );
				return {
					conversation: 'c-1',
					turn: 'turn-2',
					is_new: true,
					state: 'queued',
				};
			}
			return load( data );
		};
		fireEvent.click( second );
		fireEvent.click( screen.getByRole( 'button', { name: /Go on with/ } ) );
		await waitFor( () =>
			expect( said ).toEqual( [ 'Go on with 1 of 2 pages [[pages 1]]' ] )
		);
	} );
} );
