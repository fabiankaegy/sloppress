import {
	act,
	fireEvent,
	render,
	screen,
	waitFor,
} from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { useRef } from '@wordpress/element';
import { ClassicValues } from '../classic-values';
import { usePostBoxes } from '../use-post-boxes';

const showMessage = vi.hoisted( () => vi.fn() );
const elements = vi.hoisted( () => new WeakMap< Element, Element >() );

const rememberServerHtml = vi.hoisted( () => ( element: Element ) => {
	const copies = document.createTreeWalker(
		element.cloneNode( true ),
		window.NodeFilter.SHOW_ELEMENT
	);
	const walker = document.createTreeWalker(
		element,
		window.NodeFilter.SHOW_ELEMENT
	);
	while ( walker.nextNode() && copies.nextNode() ) {
		elements.set(
			walker.currentNode as Element,
			copies.currentNode as Element
		);
	}
} );

vi.mock(
	import( '@wordpress/routes-admin-app' ),
	async () =>
		( {
			...( await import( '../../admin-app/requests' ) ),
			getPageData: () => ( { elements } ),
			placePrinted: () => false,
			// What the server has printed, before scripts change it.
			rememberServerHtml,
			showMessage,
			waitForScripts: async () => {},
		} ) as any
);

type Boxes = NonNullable< ReturnType< typeof usePostBoxes > >;

const BOXES = {
	hidden: '<input type="hidden" name="post_ID" value="7">',
	top: '',
	content: '',
	pluginFields: [] as string[],
	hasOwnButtons: false,
	main: '<input name="lender" aria-label="Lender" value="City Museum">',
	side: '<input type="checkbox" name="is_on_display" aria-label="On display">',
	url: 'http://localhost/wp-admin/post.php?post=7&meta-box-loader=1',
};

const ITEM = {
	title: 'The Blue Room',
	content: '',
	slug: 'blue-room',
	author: 3,
	comment_status: 'open',
	sticky: false,
};

/**
 * Renders the boxes in a form with a field, and returns what the hook returns.
 *
 * @param options
 * @param options.isReadOnly Whether someone else is editing the post.
 * @param boxes              What is different from the boxes of a post without content.
 */
function setUpBoxes(
	options: { isReadOnly?: boolean } = {},
	boxes: Partial< typeof BOXES > = {}
) {
	const result: { current: Boxes | null } = { current: null };
	const onSubmit = vi.fn();
	const getSaved = vi.fn();
	const onChange = vi.fn();
	function Form() {
		const formRef = useRef< HTMLFormElement >( null );
		result.current = usePostBoxes(
			{ ...BOXES, ...boxes },
			{
				formRef,
				item: ITEM,
				isReadOnly: false,
				getSaved,
				onSubmit,
				...options,
			}
		);
		const { attributes, header, children, aside } =
			result.current!.formProps;
		return (
			<form { ...attributes } ref={ formRef }>
				<input aria-label="Title" />
				{ header }
				<ClassicValues data={ ITEM } onChange={ onChange } />
				{ children }
				{ aside }
				<button type="submit" id="publish">
					Publish
				</button>
			</form>
		);
	}
	const view = render( <Form /> );
	return {
		result: result as { current: Boxes },
		onSubmit,
		onChange,
		getSaved,
		view,
	};
}

/**
 * Answers the next request, and returns what it sent.
 *
 * @param text The answer.
 */
function mockServer( text: string ) {
	const bodies: FormData[] = [];
	vi.stubGlobal(
		'fetch',
		vi.fn( async ( _url: string, { body }: { body: FormData } ) => {
			bodies.push( body );
			return { text: async () => text };
		} )
	);
	return bodies;
}

beforeEach( () => {
	// `jsdom` cannot open another page.
	vi.spyOn( console, 'error' ).mockImplementation( () => {} );
} );

afterEach( () => {
	vi.unstubAllGlobals();
	vi.restoreAllMocks();
	window.sessionStorage.clear();
	showMessage.mockClear();
} );

it( 'saves what was in the boxes when it was read', async () => {
	const bodies = mockServer(
		'Notice: of a plugin {"savedUrl":"http:\\/\\/localhost\\/#saved"}'
	);
	const { result, view } = setUpBoxes();
	const lender = screen.getByLabelText< HTMLInputElement >( 'Lender' );
	lender.value = 'City Museum Oslo';
	const { save } = result.current.read( {} );
	lender.value = 'Changed later';
	await act( () => save( { content: 'Post updated.' }, true ) );

	// A checkbox that is off is not sent, like in every form.
	expect( Object.fromEntries( bodies[ 0 ] ) ).toEqual( {
		post_ID: '7',
		post_title: 'The Blue Room',
		post_name: 'blue-room',
		lender: 'City Museum Oslo',
		post_author: '3',
		comment_status: 'open',
	} );
	expect( result.current.isLeaving() ).toBe( true );

	// The server did not say what the boxes have, so the page loads again, and shows the message there too.
	expect( showMessage ).toHaveBeenCalledTimes( 1 );
	view.unmount();
	setUpBoxes();
	expect( showMessage ).toHaveBeenCalledTimes( 2 );
	expect( showMessage ).toHaveBeenLastCalledWith( {
		content: 'Post updated.',
	} );
} );

it( 'stays on the page when it can show what the server has', async () => {
	mockServer( '{"savedUrl":"#"}' );
	const { result, getSaved } = setUpBoxes();
	const notices = document.createElement( 'div' );
	notices.id = 'wp-admin-app-notices';
	notices.innerHTML =
		// Copies in the hidden element of a plugin, and one with the button that `common.js` adds.
		'<div hidden><div class="notice">Still true</div><div class="notice">Solved</div></div>' +
		'<div class="notice">Still true<button class="notice-dismiss">Dismiss</button></div><div class="notice">Solved</div>';
	document.body.append( notices );
	getSaved.mockResolvedValue( {
		saved: 'The post',
		boxes: BOXES,
		notices:
			'<div class="notice">Still true</div><div class="notice">New</div>',
	} );
	const { save } = result.current.read( {} );
	let saved;
	await act( async () => {
		saved = await save( { content: 'Post updated.' }, true );
	} );
	expect( saved ).toBe( 'The post' );
	expect( result.current.isLeaving() ).toBe( false );
	expect( result.current.hasChanges() ).toBe( false );
	expect( notices.innerHTML ).toBe(
		'<div hidden=""><div class="notice">Still true</div></div>' +
			'<div class="notice">Still true<button class="notice-dismiss">Dismiss</button></div>' +
			'<div class="notice">New</div>'
	);
	notices.remove();
} );

it( 'leaves the fields that a plugin has in its box to the plugin', async () => {
	const bodies = mockServer( '{"savedUrl":"#"}' );
	const { result } = setUpBoxes( {}, { pluginFields: [ 'comment_status' ] } );
	const { save } = result.current.read( {} );
	await act( () => save( { content: '' }, true ) );
	expect( bodies[ 0 ].has( 'comment_status' ) ).toBe( false );
	expect( bodies[ 0 ].get( 'post_author' ) ).toBe( '3' );
} );

it( 'only sends the content when it is different', async () => {
	const bodies = mockServer( '{"savedUrl":"#"}' );
	const { result } = setUpBoxes(
		{},
		{ content: 'The editor', main: '<textarea name="content"></textarea>' }
	);
	for ( const changes of [ {}, { content: 'New' } ] ) {
		const { save } = result.current.read( changes );
		await act( () => save( { content: '' }, true ) );
	}
	expect( bodies.map( ( body ) => body.get( 'content' ) ) ).toEqual( [
		null,
		'New',
	] );
} );

it( 'only has content when someone changed it', () => {
	const { result } = setUpBoxes(
		{},
		{
			content: 'The editor',
			main: '<textarea id="content" aria-label="Content">Text</textarea>',
		}
	);
	const editor = {
		startContent:
			'<p><span class="mce_SELRES_start" data-mce-type="bookmark"></span>Text</p>',
		getContent: () => '<p>Text</p>',
		isHidden: () => false,
		save: () => {
			textarea.value = 'Cleaned up';
		},
	};
	const textarea = screen.getByLabelText< HTMLTextAreaElement >( 'Content' );
	expect( result.current.getTexts() ).toEqual( {} );

	vi.stubGlobal( 'tinyMCE', { get: () => editor } );
	// Another script has saved the editor.
	editor.save();
	expect( result.current.getTexts() ).toEqual( {} );

	editor.getContent = () => '<p>Changed</p>';
	expect( result.current.getTexts() ).toEqual( {
		content: 'Cleaned up',
	} );

	editor.isHidden = () => true;
	textarea.value = 'Code';
	expect( result.current.getTexts() ).toEqual( {
		content: 'Code',
	} );
} );

it( 'does not send a status that a script adds', () => {
	const { result } = setUpBoxes();
	const bodies = mockServer( '{"savedUrl":"#"}' );
	const publish = document.createElement( 'input' );
	publish.name = 'publish';
	publish.value = '1';
	screen.getByLabelText< HTMLInputElement >( 'Lender' ).after( publish );
	let sent: ReturnType< Boxes[ 'read' ] >;
	act( () => {
		sent = result.current.read( {} );
	} );
	return act( () => sent.save( { content: '' }, true ) ).then( () =>
		expect( bodies[ 0 ].has( 'publish' ) ).toBe( false )
	);
} );

it( 'sends the button of a plugin that has its own', async () => {
	const { result, onSubmit } = setUpBoxes(
		{},
		{
			hasOwnButtons: true,
			side: '<button name="call" value="1">Save and call</button><button name="save" value="Update">Update</button>',
		}
	);
	const bodies = mockServer( '{"savedUrl":"#"}' );
	const save = () => {
		const { save: send } = result.current.read( {} );
		return act( () => send( { content: '' }, true ) );
	};
	fireEvent.click( screen.getByText( 'Save and call' ) );
	expect( onSubmit ).toHaveBeenCalledTimes( 1 );
	await save();
	expect( bodies[ 0 ].get( 'call' ) ).toBe( '1' );
	expect( bodies[ 0 ].has( 'save' ) ).toBe( false );

	// The shortcut takes the one that only saves.
	act( () => result.current.clickOwnButton() );
	await save();
	expect( bodies[ 1 ].has( 'call' ) ).toBe( false );
	expect( bodies[ 1 ].get( 'save' ) ).toBe( 'Update' );
} );

it( 'is a save of the classic screen when the fields made no revision', async () => {
	mockServer( '{"savedUrl":"#"}' );
	const { result } = setUpBoxes();
	const { save } = result.current.read( {} );
	await act( () => save( { content: '' }, true ) );
	await act( () => save( { content: '' }, false ) );
	expect(
		vi.mocked( window.fetch ).mock.calls.map( ( [ url ] ) => url )
	).toEqual( [
		'http://localhost/wp-admin/post.php?post=7&meta-box-loader=1',
		'http://localhost/wp-admin/post.php?post=7',
	] );
} );

it( 'says why the boxes were refused, and keeps them unsaved', async () => {
	mockServer(
		'<body><div class="wp-die-message">Nobody lends this.</div></body>'
	);
	const { result } = setUpBoxes();
	await act( () =>
		expect(
			result.current.read( {} ).save( { content: '' }, true )
		).rejects.toThrow(
			'The fields are saved, but not the boxes below them. Nobody lends this.'
		)
	);
	expect( result.current.hasChanges() ).toBe( true );
	expect( result.current.isUsed ).toBe( true );
	expect( result.current.isLeaving() ).toBe( false );
} );

it( 'lets a plugin stop a save, and go on with it later', () => {
	const { onSubmit } = setUpBoxes();
	const button = screen.getByRole( 'button', { name: 'Publish' } );
	const form = document.forms.namedItem( 'post' )!;
	// Like jQuery, for all forms of the page.
	const stop = vi.fn( ( event: Event ) => event.preventDefault() );
	document.addEventListener( 'submit', stop, { once: true } );

	act( () => button.click() );
	expect( stop ).toHaveBeenCalledTimes( 1 );
	expect( onSubmit ).not.toHaveBeenCalled();

	act( () => button.click() );
	expect( onSubmit ).toHaveBeenLastCalledWith( button );

	// This is how jQuery sends a form after its own event.
	act( () => form.submit() );
	expect( onSubmit ).toHaveBeenCalledTimes( 2 );
} );

it( 'shows why a plugin has stopped a save', async () => {
	setUpBoxes(
		{},
		{
			main: '<div class="notice">Old</div><div class="notice" data-testid="problem"></div><label class="error" for="lender">Lender</label><input id="lender">',
		}
	);
	const publish = screen.getByRole( 'button', { name: 'Publish' } );
	const lender = screen.getByLabelText( 'Lender' );
	const problem = screen.getByTestId( 'problem' );
	let check = () => {};
	const stop = ( event: Event ) => {
		event.preventDefault();
		check();
	};
	document.addEventListener( 'submit', stop );
	const save = () => {
		publish.focus();
		fireEvent.click( publish );
	};

	check = () => lender.setAttribute( 'aria-invalid', 'true' );
	save();
	expect( lender ).toHaveFocus();

	// The script asks the server first.
	lender.removeAttribute( 'aria-invalid' );
	check = () => {};
	save();
	expect( publish ).toHaveFocus();
	problem.textContent = 'Nobody lends this.';
	await waitFor( () => expect( problem ).toHaveFocus() );

	// It is still the reason, and comes before a field.
	check = () => lender.setAttribute( 'aria-invalid', 'true' );
	save();
	expect( problem ).toHaveFocus();

	// Someone does something else in the meantime.
	lender.removeAttribute( 'aria-invalid' );
	problem.textContent = '';
	check = () => {};
	save();
	fireEvent.pointerDown( lender );
	lender.setAttribute( 'aria-invalid', 'true' );
	// The observer would have run by now.
	await Promise.resolve();
	expect( publish ).toHaveFocus();
	document.removeEventListener( 'submit', stop );
} );

it( 'loads the page again when a plugin has checked its fields', async () => {
	mockServer( '{"savedUrl":"#"}' );
	const { result, getSaved } = setUpBoxes();
	document.addEventListener( 'submit', ( event ) => event.preventDefault(), {
		once: true,
	} );
	const button = screen.getByRole( 'button', { name: 'Publish' } );
	act( () => button.click() );
	await act( () => result.current.read( {} ).save( { content: '' }, true ) );
	expect( getSaved ).not.toHaveBeenCalled();
	expect( result.current.isLeaving() ).toBe( true );
} );

it( 'knows whether someone changed a box', () => {
	const { result } = setUpBoxes();
	const lender = screen.getByLabelText< HTMLInputElement >( 'Lender' );
	// A script did. Only events of the browser are trusted, so this can not test the others.
	lender.dispatchEvent( new window.Event( 'input', { bubbles: true } ) );
	expect( result.current.hasChanges() ).toBe( false );
	expect( result.current.isUsed ).toBe( false );

	act( () => result.current.read( {} ).keep() );
	expect( result.current.hasChanges() ).toBe( true );
	expect( result.current.isUsed ).toBe( true );
	act( () => void result.current.read( {} ) );
	expect( result.current.hasChanges() ).toBe( false );
	expect( result.current.isUsed ).toBe( false );
} );

it( 'closes the boxes while someone else edits the post', () => {
	setUpBoxes( { isReadOnly: true } );
	const isClosed = ( label: string ) =>
		screen.getByLabelText( label ).matches( '[inert] *' );
	expect( isClosed( 'Lender' ) ).toBe( true );
	expect( isClosed( 'On display' ) ).toBe( true );
	expect( isClosed( 'Title' ) ).toBe( false );
} );

it( 'puts the title into the form that a button of a plugin writes', () => {
	const { result, onChange } = setUpBoxes();
	// eslint-disable-next-line testing-library/no-node-access -- Plugins find it like this, and it is hidden.
	const title = document.querySelector< HTMLInputElement >( '#title' )!;
	const button = document.createElement( 'button' );
	button.type = 'button';
	button.textContent = 'Generate';
	button.addEventListener( 'click', () => ( title.value = 'SPRING-7' ) );
	title.after( button );
	expect( result.current.getTexts() ).toEqual( {} );

	fireEvent.click( screen.getByRole( 'button', { name: 'Generate' } ) );
	expect( onChange ).toHaveBeenCalledWith( { title: 'SPRING-7' } );
	// Also when the plugin asks a server first, and writes it later.
	expect( result.current.getTexts() ).toEqual( { title: 'SPRING-7' } );
} );

it( 'sends a text of a plugin that the post type does not have', async () => {
	const bodies = mockServer( '{"savedUrl":"http:\\/\\/localhost\\/#saved"}' );
	const { result } = setUpBoxes(
		{},
		{ top: '<textarea name="excerpt">For spring</textarea>' }
	);
	await act( () =>
		result.current.read( {} ).save( { content: 'Post updated.' }, true )
	);
	expect( bodies[ 0 ].get( 'excerpt' ) ).toBe( 'For spring' );
} );
