import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { watchContent } from '../content-limits';

const LONG = 'A title that is much longer than the room that it has';

function hover( element: Element ) {
	element.dispatchEvent(
		new PointerEvent( 'pointerover', { bubbles: true } )
	);
	return element.getAttribute( 'title' );
}

describe( 'what happens with too much content', () => {
	let root: HTMLElement;

	beforeEach( () => {
		root = document.createElement( 'div' );
		document.body.append( root );
	} );

	afterEach( () => root.remove() );

	function addText( text: string, attributes = '' ) {
		root.innerHTML = `<div class="admin-app__title-text" style="width:100px;overflow:hidden;white-space:nowrap" ${ attributes }>${ text }</div>`;
		return root.firstElementChild as HTMLElement;
	}

	it( 'gives a text that is cut a tooltip, until there is room for it', () => {
		watchContent( root );
		const text = addText( LONG );
		expect( hover( text ) ).toBe( LONG );

		text.style.width = '1000px';
		expect( hover( text ) ).toBeNull();
	} );

	it( 'leaves short texts and the tooltips of others alone', () => {
		watchContent( root );
		expect( hover( addText( 'Short' ) ) ).toBeNull();
		expect( hover( addText( LONG, 'title="From a plugin"' ) ) ).toBe(
			'From a plugin'
		);
	} );

	it( 'marks images that are gone, also those from before', async () => {
		const isMarked = () =>
			root.querySelector( 'img' )?.hasAttribute( 'data-is-missing' );
		const image = new Image();
		root.append( image );
		image.src = 'data:image/png;base64,broken';
		await expect
			.poll( () => image.complete && ! image.naturalWidth )
			.toBe( true );
		watchContent( root );
		expect( isMarked() ).toBe( true );

		image.src =
			'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==';
		await expect.poll( isMarked ).toBe( false );

		image.src = 'data:image/png;base64,broken';
		await expect.poll( isMarked ).toBe( true );
	} );
} );
