import { afterEach, expect, it, vi } from 'vitest';
import { followBoxes } from '../refresh-boxes';
import type { PostBoxes } from '../types';

const elements = vi.hoisted( () => new WeakMap< Element, Element >() );

// The whole app needs the code of React for server components, which only its build has.
vi.mock(
	import( '@wordpress/routes-admin-app' ),
	() => ( { getPageData: () => ( { elements } ) } ) as any
);

const EMPTY = {
	hidden: '',
	top: '',
	content: '',
	main: '',
	side: '',
	pluginFields: [],
	url: '',
};

const box = ( content: string ) =>
	`<div id="normal-sortables" class="meta-box-sortables"><div id="ware" class="postbox"><div class="inside">${ content }</div></div></div>`;

/**
 * Shows a box as the page has it after it has loaded.
 *
 * @param content What the server prints in the box.
 */
function showBox( content: string ) {
	document.body.innerHTML = `<form><div data-part="main">${ box( content ) }</div></form>`;
	const form = document.querySelector( 'form' )!;
	const copy = form.cloneNode( true ) as Element;
	const copies = copy.querySelectorAll( '*' );
	form.querySelectorAll( '*' ).forEach( ( element, index ) =>
		elements.set( element, copies[ index ] )
	);
	const boxes = followBoxes( form );
	form.dispatchEvent( new window.Event( 'pointerdown' ) );
	return {
		get: < E extends Element = HTMLInputElement >( selector: string ) =>
			form.querySelector< E >( selector )!,
		/**
		 * Saves the box.
		 *
		 * @param next     What the server prints in the box after it.
		 * @param onSaving What happens until the server answers.
		 */
		save( next: string, onSaving?: () => void ) {
			const sent = boxes.send();
			onSaving?.();
			const answer: PostBoxes = { ...EMPTY, main: box( next ) };
			return {
				mayNeedPage: sent.mayNeedPage,
				isShown: sent.refresh( answer ),
			};
		},
	};
}

afterEach( () => {
	document.body.innerHTML = '';
} );

it( 'shows what only the server knows, and keeps the elements', () => {
	const stock = ( value: number ) =>
		`<input type="hidden" name="original_stock" value="${ value }"><input name="stock" value="${ value }"><p class="is-${ value }">In the shop: <b>${ value }</b></p>`;
	const { get, save } = showBox( stock( 5 ) );
	const input = get( '[name=stock]' );
	input.value = '7';
	expect( save( stock( 7 ) ) ).toEqual( {
		mayNeedPage: false,
		isShown: true,
	} );
	expect( get( '[name=stock]' ) ).toBe( input );
	expect( input.value ).toBe( '7' );
	expect( input.defaultValue ).toBe( '7' );
	expect( get( '[name=original_stock]' ).value ).toBe( '7' );
	expect( get( 'p' ) ).toHaveTextContent( 'In the shop: 7' );
	expect( get( 'p' ).className ).toBe( 'is-7' );

	// The next save starts from there.
	input.value = '8';
	expect( save( stock( 8 ) ).isShown ).toBe( true );
	expect( get( '[name=original_stock]' ).value ).toBe( '8' );
} );

it( 'takes a value that the server cleaned up, but not one that someone types meanwhile', () => {
	const inputs = ( a: string, b: string ) =>
		`<input name="a" value="${ a }"><input name="b" value="${ b }"><input type="checkbox" name="c">`;
	const { get, save } = showBox( inputs( '', '' ) );
	get( '[name=a]' ).value = 'A <b>bold</b> one';
	get( '[name=b]' ).value = 'First';
	get( '[name=c]' ).checked = true;
	const { isShown } = save( inputs( 'A bold one', 'First' ), () => {
		get( '[name=b]' ).value = 'First and second';
	} );
	expect( isShown ).toBe( true );
	expect( get( '[name=a]' ).value ).toBe( 'A bold one' );
	expect( get( '[name=b]' ).value ).toBe( 'First and second' );
	expect( get( '[name=b]' ).defaultValue ).toBe( 'First' );
	// The server did not accept it.
	expect( get( '[name=c]' ).checked ).toBe( false );
} );

it( 'keeps a row that a script added when the server has the same one', () => {
	const row = ( value: string ) =>
		`<p><input name="colors[]" value="${ value }"></p>`;
	const { get, save } = showBox( `<div id="list">${ row( 'Blue' ) }</div>` );
	const added = document.createElement( 'input' );
	added.name = 'colors[]';
	added.value = 'White';
	get( '#list' ).append( added );
	expect(
		save( `<div id="list">${ row( 'Blue' ) }${ row( 'White' ) }</div>` )
	).toEqual( { mayNeedPage: true, isShown: true } );
	// The next save must not have it twice.
	expect( get( '#list' ).querySelectorAll( 'input' ) ).toHaveLength( 2 );
	expect( added.isConnected ).toBe( true );
} );

it( 'needs a page when the server has other inputs', () => {
	const { get, save } = showBox( '<div id="list"></div>' );
	const added = document.createElement( 'input' );
	added.name = 'rows[new-1]';
	added.value = 'Handle';
	get( '#list' ).append( added );
	expect(
		save( '<div id="list"><input name="rows[12]" value="Handle"></div>' )
	).toEqual( { mayNeedPage: true, isShown: false } );
	expect( added.name ).toBe( 'rows[new-1]' );
} );

it( 'needs a page when someone changed what only a script knows', () => {
	const { get, save } = showBox( '<div id="variations"></div>' );
	get( '#variations' ).innerHTML = '<input name="price[0]" value="10">';
	expect( save( '<div id="variations"></div>' ).isShown ).toBe( true );
	get( '[name="price[0]"]' ).value = '12';
	expect( save( '<div id="variations"></div>' ).isShown ).toBe( false );
} );

it( 'needs a page when the server did not take a picture that someone chose', () => {
	const markup = '<input type="hidden" name="image" value="1"><img alt="">';
	const listeners: ( ( event: { target: Element } ) => void )[] = [];
	vi.stubGlobal( 'jQuery', () => ( {
		on: ( _type: string, listener: ( typeof listeners )[ 0 ] ) =>
			listeners.push( listener ),
	} ) );
	const { get, save } = showBox( markup );
	// A script only counts something.
	get( '[name=image]' ).value = '-5';
	expect( save( markup ).isShown ).toBe( true );
	expect( get( '[name=image]' ).value ).toBe( '1' );

	get( '[name=image]' ).value = '2';
	listeners.forEach( ( listener ) =>
		listener( { target: get( '[name=image]' ) } )
	);
	expect( save( markup ).isShown ).toBe( false );
	vi.unstubAllGlobals();
} );

it( 'needs no new page for custom fields that nobody sees', () => {
	const fields = ( values: Record< string, string > ) =>
		`<div id="postcustom">${ Object.entries( values )
			.map(
				( [ id, value ] ) =>
					`<input name="meta[${ id }][value]" value="${ value }">`
			)
			.join( '' ) }</div>`;
	const { get, save } = showBox( fields( { 1: 'old' } ) );
	expect( save( fields( { 1: 'new', 2: 'another' } ) ) ).toEqual( {
		mayNeedPage: false,
		isShown: true,
	} );
	expect( get( 'input' ).value ).toBe( 'new' );

	// JSDOM has no layout.
	get( '#postcustom' ).getClientRects = () =>
		[ {} ] as unknown as DOMRectList;
	expect( save( fields( { 1: 'new', 2: 'another' } ) ).isShown ).toBe(
		false
	);
} );
