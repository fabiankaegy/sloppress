import { afterEach, describe, expect, it, vi } from 'vitest';
import { getStored, moveMenuElements, showMenu } from '../menu-preview';
import type { MenuItem } from '../types';

const create = (
	uid: string,
	label: string,
	children: MenuItem[] = [],
	status?: string
): MenuItem => ( {
	uid,
	name: 'core/navigation-link',
	attrs: {},
	content: '',
	children,
	info: { kind: 'link', kindLabel: 'Link', label, status },
} );

const link = ( uid: string, label: string ) =>
	`<li class="wp-block-navigation-item" data-menu-item="${ uid }"><a class="wp-block-navigation-item__content" href="/${ uid }"><span class="wp-block-navigation-item__label">${ label }</span></a></li>`;

const BLOCK_MENU = `<nav data-wp-interactive="core/navigation" data-wp-router-region="site-menu-0"><ul>${ link(
	'a',
	'A'
) }${ link( 'b', '<em>B</em>' ) }</ul></nav>`;

const parse = ( html: string ) =>
	new DOMParser().parseFromString( html, 'text/html' );

/**
 * The matchers for elements only work in the document of the test.
 * @param element
 */
const getHTML = ( element: Element | null ) => element?.outerHTML;

const getLabels = ( doc: Document ) =>
	Array.from( doc.querySelectorAll( 'nav > ul > li > a' ) ).map(
		( { textContent } ) => textContent
	);

afterEach( () => {
	vi.unstubAllGlobals();
} );

describe( 'moveMenuElements()', () => {
	it( 'shows a menu of blocks before the server does', () => {
		const doc = parse( BLOCK_MENU );
		moveMenuElements( doc, [
			create( 'b', 'B', [ create( 'a', 'Changed' ) ] ),
			create( 'new', 'New' ),
			create( 'draft', 'Draft', [], 'Draft' ),
		] );
		expect( getLabels( doc ) ).toEqual( [ 'B', 'New' ] );
		expect(
			getHTML(
				doc.querySelector(
					'[data-menu-item=b] > .wp-block-navigation__submenu-container'
				)
			)
		).toContain( '>Changed<' );
		// Nobody changed this name, so its format stays.
		expect( getHTML( doc.querySelector( 'em' ) ) ).toBe( '<em>B</em>' );
	} );

	it( 'shows a classic menu, whose markup is from the theme', () => {
		const doc = parse(
			'<nav data-wp-router-region="site-menu-0"><ul><li class="menu-item" data-menu-item="a"><a href="/a">A</a></li><li class="menu-item" data-menu-item="b"><a href="/b">B</a></li></ul></nav>'
		);
		moveMenuElements( doc, [
			create( 'b', 'Bee', [ create( 'a', 'A' ) ] ),
		] );
		expect( getLabels( doc ) ).toEqual( [ 'Bee' ] );
		expect(
			getHTML(
				doc.querySelector(
					'.menu-item-has-children[data-menu-item=b] > .sub-menu'
				)
			)
		).toContain( '<a href="/a">A</a>' );
	} );
} );

describe( 'showMenu()', () => {
	const createFrame = ( html: string ) => ( {
		document: parse( html ),
		location: { href: 'https://example.org/', reload: vi.fn() },
		wpShowMenu: vi.fn( async () => {} ),
	} );
	const show = ( frame: ReturnType< typeof createFrame >, html: string ) => {
		vi.stubGlobal(
			'fetch',
			vi.fn( async () => ( { text: async () => html } ) )
		);
		return showMenu(
			frame as unknown as Window,
			{ items: [], locations: [] },
			'nonce',
			new AbortController().signal
		);
	};

	it( 'uses the router for a menu of blocks', async () => {
		const frame = createFrame( BLOCK_MENU );
		await show( frame, BLOCK_MENU );
		expect( frame.wpShowMenu ).toHaveBeenCalledWith( BLOCK_MENU );
	} );

	it( 'replaces a classic menu, which can have handlers in its HTML', async () => {
		const frame = createFrame(
			'<nav data-wp-router-region="site-menu-0">Old</nav>'
		);
		await show(
			frame,
			'<nav data-wp-router-region="site-menu-0"><button onclick="open()">New</button></nav>'
		);
		expect( frame.wpShowMenu ).not.toHaveBeenCalled();
		expect( getHTML( frame.document.body ) ).toContain(
			'<button onclick="open()">New</button>'
		);
	} );

	it( 'loads the page when the menu shows in another place', async () => {
		const frame = createFrame( BLOCK_MENU );
		await show( frame, '<p>No menu</p>' );
		expect( frame.location.reload ).toHaveBeenCalled();
	} );
} );

it( 'sends no data that PHP already has', () => {
	expect(
		getStored( [ create( 'a', 'A', [ create( 'b', 'B' ) ] ) ] )
	).toEqual( [ expect.not.objectContaining( { info: expect.anything() } ) ] );
} );
