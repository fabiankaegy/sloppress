/**
 * Navigation updates React components, which `tools/slopfork/react/runtime.js`
 * renders. This has a stand-in for it that writes what it should render.
 */
import { beforeAll, beforeEach, expect, test, vi } from 'vitest';
import { actions } from '../index';
import {
	hydrateHtml,
	nextFrames,
	pageHtml,
	quiet,
	traverseTo,
} from './fixtures/helpers';

// Fill jsdom's runtime gaps before the Interactivity API evaluates.
await vi.hoisted( async () => {
	await import( './fixtures/jsdom-setup' );
} );

interface Payload {
	text: string;
}

const show = ( start: Comment, { text }: Payload ) => {
	( start.nextSibling as Element ).textContent = text;
};

const react = {
	readPage: vi.fn( async ( page: Document ) => {
		const data = page.getElementById( 'wp-react-data' )!.textContent!;
		return new Map< string, Payload >(
			Object.entries( JSON.parse( data ).islands )
		);
	} ),
	showPage: vi.fn(),
	mount: vi.fn( ( start: Comment, end: Comment, payload: Payload ) => {
		start.after( document.createElement( 'b' ) );
		show( start, payload );
	} ),
	update: vi.fn( show ),
	unmount: vi.fn(),
};

/**
 * A component as PHP renders it.
 * @param name
 * @param text
 */
const island = ( name: string, text: string ) =>
	`<!--wp-react:${ name }--><b>${ text }</b><!--/wp-react:${ name }-->`;

/**
 * What PHP adds to the end of the page.
 * @param islands
 * @param scripts
 */
const data = (
	islands: Record< string, string >,
	scripts = [ 'wp-react-server' ]
) =>
	`<script type="application/json" id="wp-react-data">${ JSON.stringify( {
		scripts,
		islands: Object.fromEntries(
			Object.entries( islands ).map( ( [ name, text ] ) => [
				name,
				{ text },
			] )
		),
	} ) }</script>`;

const region = ( id: string, content: string ) =>
	`<ul data-wp-interactive="test" data-wp-router-region="${ id }">${ content }</ul>`;

const navigate = async ( url: string, body: string ) => {
	await actions.navigate( url, { ...quiet, html: pageHtml( body ) } );
	await nextFrames();
};

beforeAll( nextFrames );

beforeEach( () => {
	document.body.innerHTML = '';
	vi.stubGlobal( 'wp', { reactServer: react } );
	vi.clearAllMocks();
} );

test( 'components stay with their element, and others come and go', async () => {
	const item = ( key: string, name: string ) =>
		`<li data-wp-key="${ key }">${ island( name, key ) }after</li>`;
	const ul = hydrateHtml( region( 'a', '' ) );
	await navigate(
		'http://localhost/react-1',
		region( 'a', item( 'one', 'x-1-' ) + item( 'two', 'x-2-' ) ) +
			data( { 'x-1-': 'one', 'x-2-': 'two' } )
	);
	expect( ul ).toHaveTextContent( 'oneaftertwoafter' );
	const two = ul.children[ 1 ].querySelector( 'b' );

	// The second item is the first one now, so its component has another name.
	await navigate(
		'http://localhost/react-2',
		region( 'a', item( 'two', 'x-1-' ) + item( 'three', 'x-2-' ) ) +
			data( { 'x-1-': 'two again', 'x-2-': 'three' } )
	);
	expect( ul ).toHaveTextContent( 'two againafterthreeafter' );
	expect( ul.querySelector( 'b' ) ).toBe( two );
	expect( react.unmount ).toHaveBeenCalledTimes( 1 );
	expect( react.mount ).toHaveBeenCalledTimes( 3 );
	expect( ul.innerHTML ).toContain(
		'<!--wp-react:x-2---><b>three</b><!--/wp-react:x-2--->after'
	);

	await navigate( 'http://localhost/react-3', region( 'a', '' ) );
	expect( ul ).toBeEmptyDOMElement();
	expect( react.unmount ).toHaveBeenCalledTimes( 3 );

	await traverseTo( 'http://localhost/react-2' );
	await nextFrames();
	expect( ul ).toHaveTextContent( 'two againafterthreeafter' );
	expect( react.mount ).toHaveBeenCalledTimes( 5 );
} );

test( 'components keep their place between other elements', async () => {
	const ul = hydrateHtml( region( 'b', '' ) );
	await navigate(
		'http://localhost/react-one',
		region( 'b', `<li data-wp-key="a">a</li>${ island( 'x-1-', 'x' ) }` ) +
			data( { 'x-1-': 'x' } )
	);
	await navigate(
		'http://localhost/react-place',
		region(
			'b',
			`<li data-wp-key="a">a</li>${ island(
				'x-1-',
				'x'
			) }<li data-wp-key="b">b</li><li data-wp-key="c">c</li>`
		) + data( { 'x-1-': 'x' } )
	);
	expect( ul ).toHaveTextContent( 'axbc' );
} );

test( 'React replaces the regions in its components', async () => {
	const inside = ( text: string ) =>
		`<!--wp-react:x-1--->${ region( 'c', text ) }<!--/wp-react:x-1--->`;
	document.body.innerHTML = inside( 'before' );
	await navigate(
		'http://localhost/react-inside',
		inside( 'after' ) + data( { 'x-1-': 'new' } )
	);
	expect( document.querySelector( 'ul' )! ).toHaveTextContent( 'before' );
	expect( react.showPage ).toHaveBeenCalledExactlyOnceWith(
		'/react-inside',
		new Map( [ [ 'x-1-', { text: 'new' } ] ] )
	);
} );

test( 'React loads when a page needs it for the first time', async () => {
	vi.stubGlobal( 'wp', {} );
	const added: string[] = [];
	const append = vi
		.spyOn( document.head, 'append' )
		.mockImplementation( ( node ) => {
			const { rel, href } = node as HTMLLinkElement;
			const { src, text } = node as HTMLScriptElement;
			added.push( rel ? `${ rel } ${ href }` : src || text );
			vi.stubGlobal( 'wp', { reactServer: react } );
			( node as HTMLScriptElement ).onload?.( new Event( 'load' ) );
		} );
	const ul = hydrateHtml( region( 'd', '' ) );
	await navigate(
		'http://localhost/react-first',
		region( 'd', `<li>${ island( 'x-1-', 'x' ) }</li>` ) +
			data( { 'x-1-': 'x' }, [ 'react', 'wp-react-server' ] ) +
			'<script id="other-js" src="/other.js"></script>' +
			'<script id="react-js" src="/react.js"></script>' +
			'<script id="wp-react-server-js-before">before</script>' +
			'<script id="wp-react-server-js" src="/react-server.js"></script>'
	);
	// All of them load at the same time, and run in the right order.
	expect( added ).toEqual( [
		'preload http://localhost/react.js',
		'preload http://localhost/react-server.js',
		'http://localhost/react.js',
		'before',
		'http://localhost/react-server.js',
	] );
	expect( ul ).toHaveTextContent( 'x' );
	append.mockRestore();
} );
