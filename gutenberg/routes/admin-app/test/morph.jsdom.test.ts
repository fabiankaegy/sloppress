import { beforeEach, describe, expect, it } from 'vitest';
import { morphChildren, type ServerElements } from '../morph';

function parse( html: string ) {
	const menu = document.createElement( 'ul' );
	menu.innerHTML = html;
	return menu;
}

describe( 'morphChildren', () => {
	let menu: HTMLElement;
	let serverElements: ServerElements;

	function update( html: string ) {
		morphChildren( menu, parse( html ), serverElements );
	}

	beforeEach( () => {
		menu = parse(
			`<li id="posts" class="menu current" aria-current="page">Posts</li><li id="media" class="menu">Media <b>1</b></li>`
		);
		serverElements = new WeakMap(
			Array.from( menu.querySelectorAll( '*' ), ( element ) => [
				element,
				element.cloneNode() as Element,
			] )
		);
	} );

	it( 'keeps the elements that are in both', () => {
		const [ posts, media ] = Array.from( menu.children );
		update(
			`<li id="media" class="menu current">Media <b>2</b></li><li id="pages">Pages</li>`
		);

		expect( menu.children[ 0 ] ).toBe( media );
		expect( menu ).not.toContainElement( posts as HTMLElement );
		expect( menu.innerHTML ).toBe(
			`<li id="media" class="menu current">Media <b>2</b></li><li id="pages">Pages</li>`
		);
	} );

	it( 'keeps what scripts added and changed', () => {
		const [ posts, media ] = Array.from( menu.children );
		posts.classList.add( 'hover' );
		posts.setAttribute( 'aria-expanded', 'true' );
		media.insertAdjacentHTML( 'afterbegin', '<i>By a script</i>' );
		update(
			`<li id="posts" class="menu">Posts</li><li id="media" class="menu current">Media <b>2</b></li>`
		);

		expect( menu.innerHTML ).toBe(
			`<li id="posts" class="menu hover" aria-expanded="true">Posts</li><li id="media" class="menu current"><i>By a script</i>Media <b>2</b></li>`
		);
	} );

	it( 'recognizes an element that a script gave another ID', () => {
		const [ posts, media ] = Array.from( menu.children );
		media.querySelector( 'b' )!.id = 'picker-1';
		posts.id = 'renamed';
		update(
			`<li id="posts" class="menu">Posts</li><li id="media" class="menu">Media <b>2</b></li>`
		);
		expect( Array.from( menu.children ) ).toEqual( [ posts, media ] );
		expect( menu.querySelector( '#picker-1' ) ).toHaveTextContent( '2' );
	} );

	it( 'updates the elements that it added before', () => {
		update( `<li id="pages" class="menu"><a href="a">Pages</a></li>` );
		update( `<li id="pages"><a href="b">Pages</a></li>` );

		expect( menu.innerHTML ).toBe(
			`<li id="pages" class=""><a href="b">Pages</a></li>`
		);
	} );
} );
