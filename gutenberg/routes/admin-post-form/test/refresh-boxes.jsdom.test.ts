import { afterEach, expect, it, vi } from 'vitest';
import { followBoxes, getBoxValues } from '../refresh-boxes';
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
	hasOwnButtons: false,
	url: '',
};

const box = ( content: string ) =>
	`<div id="normal-sortables" class="meta-box-sortables"><div id="ware" class="postbox"><div class="inside">${ content }</div></div></div>`;

/**
 * Shows a box as the page has it after it has loaded.
 *
 * @param content   What the server prints in the box.
 * @param runScript The script of a plugin.
 */
function showBox(
	content: string,
	runScript?: ( form: HTMLFormElement ) => void
) {
	document.body.innerHTML = `<form><div data-part="main">${ box( content ) }</div></form>`;
	const form = document.querySelector( 'form' )!;
	const copy = form.cloneNode( true ) as Element;
	const copies = copy.querySelectorAll( '*' );
	form.querySelectorAll( '*' ).forEach( ( element, index ) =>
		elements.set( element, copies[ index ] )
	);
	const boxes = followBoxes( form );
	runScript?.( form );
	form.dispatchEvent( new window.Event( 'pointerdown' ) );
	return {
		get: < E extends Element = HTMLInputElement >( selector: string ) =>
			form.querySelector< E >( selector )!,
		/**
		 * Saves the box.
		 *
		 * @param next          What the server prints in the box after it.
		 * @param onSaving      What happens until the server answers.
		 * @param hasOwnButtons Whether the plugin has the buttons to save.
		 */
		save( next: string, onSaving?: () => void, hasOwnButtons = false ) {
			const sent = boxes.send();
			onSaving?.();
			const answer: PostBoxes = {
				...EMPTY,
				hasOwnButtons,
				main: box( next ),
			};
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

it( 'needs a page when it can not show what the server changed', () => {
	const { get, save } = showBox( '<p>None</p><input name="a" value="1">' );
	// It has no place for the text.
	expect(
		save( '<p>One</p><p>New</p><input name="a" value="2">' ).isShown
	).toBe( false );
	expect( get( 'p' ) ).toHaveTextContent( 'None' );
	expect( get( 'input' ).value ).toBe( '1' );
	// Nobody sees a style.
	expect(
		save( '<style></style><p>One</p><input name="a" value="2">' ).isShown
	).toBe( true );
	expect( get( 'p' ) ).toHaveTextContent( 'One' );
	// Another box is there now.
	expect(
		save(
			'<p>One</p><input name="a" value="2"><div class="postbox" id="history"></div>'
		).isShown
	).toBe( false );
} );

it( 'keeps what a script wrote into an input when it started', () => {
	const time = ( value: string, text = value ) =>
		`<p>${ text }</p><input name="time" value="${ value }">`;
	const { get, save } = showBox( time( '23:59:59' ), ( form ) => {
		form.querySelector( 'input' )!.value = '11:59pm';
	} );
	expect( save( time( '23:59:59', 'Saved' ) ).isShown ).toBe( true );
	expect( get( 'p' ) ).toHaveTextContent( 'Saved' );
	expect( get( 'input' ).value ).toBe( '11:59pm' );
	// Only the script knows how to write another one.
	get( 'input' ).value = '1:00pm';
	expect( save( time( '13:00:00' ) ).isShown ).toBe( false );
	expect( get( 'input' ).value ).toBe( '1:00pm' );
} );

it( 'leaves the state of an editor alone', () => {
	const editor = ( view: string, text: string ) =>
		`<p>${ text }</p><div class="wp-editor-wrap ${ view }"><textarea name="summary">${ text }</textarea></div>`;
	const { get, save } = showBox( editor( 'tmce-active', 'Old' ) );
	get( 'textarea' ).value = 'New';
	// The server prints it like the editor that someone used last.
	expect( save( editor( 'html-active', 'New' ) ).isShown ).toBe( true );
	expect( get( '.wp-editor-wrap' ).className ).toContain( 'tmce-active' );
	expect( get( 'p' ) ).toHaveTextContent( 'New' );
} );

it( 'updates a list that a script made out of an input', () => {
	const { get, save } = showBox( '<input name="state" value="CA">' );
	const select = document.createElement( 'select' );
	select.name = 'state';
	for ( const value of [ 'CA', 'NY' ] ) {
		select.add( new window.Option( value, value ) );
	}
	get( 'input' ).replaceWith( select );
	expect( save( '<input name="state" value="NY">' ) ).toEqual( {
		mayNeedPage: false,
		isShown: true,
	} );
	expect( select.value ).toBe( 'NY' );
	expect( select.isConnected ).toBe( true );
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

it( 'shows the button that the server has', () => {
	const { get, save } = showBox(
		'<input type="submit" name="publish" value="Send">'
	);
	const button = get( '[type=submit]' );
	const next = '<input type="submit" name="save" value="Update">';
	expect( save( next, undefined, true ).isShown ).toBe( true );
	expect( get( '[type=submit]' ) ).toBe( button );
	expect( button.name ).toBe( 'save' );
	expect( button.value ).toBe( 'Update' );

	// Whether there is another one, or one less.
	expect( save( next + next, undefined, true ).isShown ).toBe( false );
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

it( 'compares what is in the boxes, wherever these are', () => {
	document.body.innerHTML = `<form>
		<div data-part="hidden"><input type="hidden" name="_wpnonce" value="1"></div>
		<div data-part="main">
			<div class="postbox" id="a"><input type="hidden" name="photo"><textarea class="wp-editor-area" name="text"></textarea></div>
			<div class="postbox" id="b"><input type="checkbox" name="shown" value="1"><i><input name="works[]" value="1"></i><i><input name="works[]" value="2"></i></div>
		</div>
	</form>`;
	const form = document.querySelector( 'form' )!;
	const get = ( selector: string ) =>
		form.querySelector< HTMLInputElement >( selector )!;
	const before = getBoxValues( form );

	get( '#b' ).after( get( '#a' ) );
	get( '[name=_wpnonce]' ).value = '2';
	get( '[name=text]' ).value = 'Cleaned up.';
	expect( getBoxValues( form ) ).toBe( before );

	const isDifferentAfter = ( change: () => void ) => {
		const last = getBoxValues( form );
		change();
		return getBoxValues( form ) !== last;
	};
	expect(
		[
			() => ( get( '[name=photo]' ).value = '7' ),
			() => ( get( '[name=shown]' ).checked = true ),
			() => get( 'i:last-of-type' ).after( get( 'i' ) ),
			() => ( get( '[name=photo]' ).disabled = true ),
			() => get( 'i' ).remove(),
		].map( isDifferentAfter )
	).toEqual( [ true, true, true, true, true ] );
} );
