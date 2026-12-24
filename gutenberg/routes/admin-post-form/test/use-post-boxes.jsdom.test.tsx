import { act, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import { useRef } from '@wordpress/element';
import { usePostBoxes } from '../use-post-boxes';

// The whole app needs the code of React for server components, which only its build has.
vi.mock(
	import( '@wordpress/routes-admin-app' ),
	async () =>
		( {
			...( await import( '../../admin-app/requests' ) ),
			ServerHtml: ( { html }: { html: string } ) => (
				<div dangerouslySetInnerHTML={ { __html: html } } />
			),
		} ) as any
);

type Boxes = NonNullable< ReturnType< typeof usePostBoxes > >;

const BOXES = {
	hidden: '<input type="hidden" name="post_ID" value="7">',
	top: '',
	main: '<input name="lender" aria-label="Lender" value="City Museum">',
	side: '<input type="checkbox" name="is_on_display" aria-label="On display">',
	url: 'http://localhost/wp-admin/post.php?post=7&meta-box-loader=1',
};

/** Renders the boxes in a form with a field, and returns what the hook returns. */
function setUpBoxes( isReadOnly = false ) {
	const result: { current: Boxes | null } = { current: null };
	function Form() {
		const ref = useRef< HTMLFormElement >( null );
		result.current = usePostBoxes( BOXES, ref, isReadOnly );
		const { attributes, header, children, aside } =
			result.current!.formProps;
		return (
			<form { ...attributes } ref={ ref }>
				<input aria-label="Title" />
				{ header }
				{ children }
				{ aside }
			</form>
		);
	}
	render( <Form /> );
	return result as { current: Boxes };
}

/** Answers the next requests, and returns what they sent. */
function mockServer( ...responses: Partial< Response >[] ) {
	const bodies: FormData[] = [];
	vi.stubGlobal(
		'fetch',
		vi.fn( async ( _url: string, { body }: { body: FormData } ) => {
			bodies.push( body );
			return responses.shift();
		} )
	);
	return bodies;
}

/** The answer of `post.php`, which leads to the screen of the post. */
const SAVED = { type: 'opaqueredirect', ok: false } as const;

afterEach( () => {
	vi.unstubAllGlobals();
} );

it( 'saves what was in the boxes when it was read', async () => {
	const bodies = mockServer( SAVED );
	const boxes = setUpBoxes();
	const lender = screen.getByLabelText< HTMLInputElement >( 'Lender' );
	lender.value = 'City Museum Oslo';
	const { save } = boxes.current.read( {
		author: 3,
		comment_status: 'open',
		sticky: false,
	} );
	lender.value = 'Changed later';
	await act( save );

	// A checkbox that is off is not sent, like in every form.
	expect( Object.fromEntries( bodies[ 0 ] ) ).toEqual( {
		post_ID: '7',
		lender: 'City Museum Oslo',
		post_author: '3',
		comment_status: 'open',
	} );
} );

it( 'says why the boxes were refused, and keeps them unsaved', async () => {
	mockServer( {
		type: 'basic',
		ok: false,
		status: 500,
		text: async () =>
			'<body><div class="wp-die-message">Nobody lends this.</div></body>',
	} );
	const boxes = setUpBoxes();
	const { save } = boxes.current.read( {} );
	await expect( save() ).rejects.toThrow(
		'The fields are saved, but not the boxes below them. Nobody lends this.'
	);
	expect( boxes.current.hasChanges() ).toBe( true );
} );

it( 'knows whether someone changed a box', () => {
	const boxes = setUpBoxes();
	const lender = screen.getByLabelText< HTMLInputElement >( 'Lender' );
	// A script did, or it was a field. Only events of the browser are trusted, so this can not test the others.
	lender.dispatchEvent( new window.Event( 'input', { bubbles: true } ) );
	expect( boxes.current.hasChanges() ).toBe( false );

	boxes.current.read( {} ).keep();
	expect( boxes.current.hasChanges() ).toBe( true );
	boxes.current.read( {} );
	expect( boxes.current.hasChanges() ).toBe( false );
} );

it( 'closes the boxes while someone else edits the post', () => {
	setUpBoxes( true );
	const isClosed = ( label: string ) =>
		screen.getByLabelText( label ).matches( '[inert] *' );
	expect( isClosed( 'Lender' ) ).toBe( true );
	expect( isClosed( 'On display' ) ).toBe( true );
	expect( isClosed( 'Title' ) ).toBe( false );
} );
