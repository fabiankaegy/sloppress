import { afterEach, describe, expect, it } from 'vitest';
import { createEmptyDocument, watchDocument } from '../copy-document';
import { findText, getPosition } from '../position';

const frames: HTMLIFrameElement[] = [];

function createFrame( body = '' ) {
	const frame = document.createElement( 'iframe' );
	frame.width = '400';
	frame.height = '300';
	document.body.append( frame );
	frames.push( frame );
	const target = createEmptyDocument( frame );
	target.body.innerHTML = body;
	return target;
}

const nextFrame = () =>
	new Promise( ( resolve ) =>
		window.requestAnimationFrame( () =>
			window.requestAnimationFrame( resolve )
		)
	);

const CANVAS = `<style>p { color: rgb(1, 2, 3); }</style>
<div class="is-root-container">
	<p data-block="a" class="wp-block is-selected" contenteditable="true" onclick="alert()">One</p>
	<div data-block="b" data-style-state="-open"><iframe class="embed" src="about:blank"></iframe></div>
	<div class="block-list-appender">+</div>
</div>`;

describe( 'watchDocument', () => {
	afterEach( () => {
		frames.splice( 0 ).forEach( ( frame ) => frame.remove() );
	} );

	it( 'copies what visitors see, and nothing of the editor', () => {
		const source = createFrame( CANVAS );
		const target = createFrame();
		const copied = watchDocument( source );
		copied.copyTo( target );

		const text = target.querySelector( '[data-block="a"]' )!;
		expect( text.outerHTML ).toBe(
			'<p data-block="a" class="wp-block">One</p>'
		);
		expect( target.defaultView!.getComputedStyle( text ).color ).toBe(
			'rgb(1, 2, 3)'
		);
		expect( target.querySelector( '.block-list-appender' ) ).toBeNull();
		expect( target.querySelector( 'iframe' ) ).toBeNull();
		expect( target.querySelector( 'div.embed' ) ).not.toBeNull();
		expect( target.querySelector( '[data-style-state]' ) ).toBeNull();
		copied.stop();
	} );

	it( 'follows changes, and leaves the other elements alone', async () => {
		const source = createFrame( CANVAS );
		const target = createFrame();
		const copied = watchDocument( source );
		copied.copyTo( target );
		const root = source.querySelector( '.is-root-container' )!;
		const [ a, b ] = target.querySelectorAll( '[data-block]' );

		source.querySelector( 'p' )!.firstChild!.nodeValue = 'Two';
		source.querySelector( 'p' )!.classList.add( 'has-background' );
		root.append( source.querySelector( 'p' )! );
		const added = source.createElement( 'h2' );
		added.textContent = 'New';
		root.prepend( added );
		await nextFrame();

		expect( a ).toHaveTextContent( 'Two' );
		expect( a.className ).toBe( 'wp-block has-background' );
		const copy = target.querySelector( '.is-root-container' )!;
		expect( copy.firstElementChild! ).toHaveTextContent( 'New' );
		expect( copy.lastElementChild ).toBe( a );
		expect( copy.contains( b ) ).toBe( true );

		added.remove();
		await nextFrame();
		expect( target.querySelector( 'h2' ) ).toBeNull();
		copied.stop();
	} );

	it( 'keeps the state of a copy when the canvas has another one', async () => {
		const source = createFrame( CANVAS );
		const target = createFrame();
		const copied = watchDocument( source );
		const copy = copied.copyTo( target );
		copy.setStates( { a: '-current' } );
		source
			.querySelector( '[data-block="b"]' )!
			.setAttribute( 'data-style-state', '-other' );
		await nextFrame();
		expect(
			[ ...target.querySelectorAll( '[data-style-state]' ) ].map(
				( element ) => element.outerHTML.slice( 0, 48 )
			)
		).toEqual( [ '<p data-block="a" class="wp-block" data-style-st' ] );
		copy.setStates( {} );
		expect( target.querySelector( '[data-style-state]' ) ).toBeNull();
		copied.stop();
	} );

	it( 'shows another canvas in the same frame', () => {
		const target = createFrame();
		const first = watchDocument( createFrame( CANVAS ) );
		first.copyTo( target ).setStyles( 'p { margin: 1px; }' );
		const second = watchDocument(
			createFrame( '<p data-block="c">Three</p>' )
		);
		second.copyTo( target ).setStyles( 'p { margin: 2px; }' );
		expect( target.body ).toHaveTextContent( 'Three' );
		expect( target.querySelectorAll( 'html > style' ) ).toHaveLength( 1 );
		first.stop();
		second.stop();
	} );
} );

describe( 'getPosition', () => {
	it( 'finds the text and the character that someone clicked', () => {
		const target = createFrame(
			'<h3 data-block="a"><span style="font: 20px monospace">Hello <b>you</b></span></h3>'
		);
		const bold = target.querySelector( 'b' )!.getBoundingClientRect();
		const position = getPosition( target, {
			clientX: bold.left + 1,
			clientY: bold.top + bold.height / 2,
		} )!;
		expect( position.clientId ).toBe( 'a' );
		const canvas = createFrame(
			'<h3 data-block="a"><span data-wp-block-attribute-key="title">Hello <b>you</b>\uFEFF</span></h3>'
		);
		expect( findText( canvas, position ) ).toEqual( {
			attributeKey: 'title',
			offset: 6,
		} );
		expect( getPosition( target, { clientX: 1, clientY: 250 } ) ).toBe(
			undefined
		);
	} );
} );
