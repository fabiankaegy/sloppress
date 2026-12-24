import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import {
	addAssets,
	findUnknownScript,
	getPreloads,
	parseScreen,
	readScreen,
	rememberInlineScripts,
	showScreen,
} from '../screen-document';

// The parts of an admin screen that the app uses.
function getHtml( { head = '', footer = '', type = 'page' } = {} ) {
	return `<!DOCTYPE html>
<html><head>
	<link rel="expect" href="#wp-admin-app-snapshot" blocking="render">
	<script>
		Object.assign( window, {"typenow":"${ type }","pagenow":"edit-${ type }"} );
	</script>
	${ head }
</head>
<body class="wp-admin no-js post-type-${ type }">
<div id="wpwrap"><div id="wpcontent"><div id="wpbody-content">
	<div class="notice">Above</div>
	<div class="wrap"><h1>Pages</h1><hr class="wp-header-end"><div class="notice">Below</div></div>
</div></div></div>
${ footer }
<script type="application/json" id="wp-admin-app-screen">{"postType":"${ type }"}</script>
</body></html>`;
}

const parse = ( options?: Parameters< typeof getHtml >[ 0 ] ) =>
	parseScreen( getHtml( options ) );

let count = 0;

describe( 'the document of an admin screen', () => {
	let id: string;

	beforeEach( () => {
		id = `test-${ ++count }`;
		rememberInlineScripts();
	} );

	afterEach( () => {
		document
			.querySelectorAll( '[id^="test-"]' )
			.forEach( ( element ) => element.remove() );
		document.body.className = '';
		delete ( window as any ).testCalls;
	} );

	it( 'has the data, the notices and the globals of the screen', () => {
		const screen = readScreen( parse() );

		expect( screen?.data ).toEqual( { postType: 'page' } );
		expect( screen?.notices ).toHaveTextContent( /Above\s*Below/ );
		expect( screen?.globals ).toEqual( {
			typenow: 'page',
			pagenow: 'edit-page',
		} );
		expect( screen?.bodyClasses ).toEqual( [
			'wp-admin',
			'post-type-page',
		] );
	} );

	it( 'is undefined for a screen that is not in the app', () => {
		expect(
			readScreen( parseScreen( '<body class="wp-admin"></body>' ) )
		).toBeUndefined();
	} );

	it( 'has the REST responses that the page preloads', () => {
		const source = parse( {
			footer: `<script id="wp-api-fetch-js-after">
wp.apiFetch.use( wp.apiFetch.createPreloadingMiddleware( {"/a":{"body":"( ) );"}} ) );
wp.apiFetch.use( wp.apiFetch.createPreloadingMiddleware( {"/b":{"body":1}} ) );
</script>`,
		} );

		expect( getPreloads( source ) ).toEqual( [
			{ '/a': { body: '( ) );' } },
			{ '/b': { body: 1 } },
		] );
	} );

	it( 'needs a page load for an inline script that the page never ran', () => {
		document.body.insertAdjacentHTML(
			'beforeend',
			`<div id="${ id }"><script>track( "a", 1 );</script></div>`
		);
		rememberInlineScripts();

		expect(
			findUnknownScript(
				parse( { footer: '<script>track( "b", 20 );</script>' } )
			)
		).toBeUndefined();
		expect(
			findUnknownScript(
				parse( { footer: '<script>start( "b" );</script>' } )
			)
		).toBe( 'start( "b" );' );
	} );

	it( 'runs the scripts that the page does not have, in order', async () => {
		const footer = `
			<div id="${ id }-element"></div>
			<script type="text/html" id="${ id }-tmpl"><b>{{ data.name }}</b></script>
			<script id="${ id }-js-extra">window.testCalls = [ "extra" ];</script>
			<script id="${ id }-js" src="data:text/javascript,testCalls.push('file')"></script>
			<script id="${ id }-js-after">testCalls.push( !! document.getElementById( "${ id }-element" ) );</script>`;

		expect( await addAssets( parse( { footer } ) ) ).toBe( true );
		expect( ( window as any ).testCalls ).toEqual( [
			'extra',
			'file',
			true,
		] );
		expect( document.getElementById( `${ id }-tmpl` )?.innerHTML ).toBe(
			'<b>{{ data.name }}</b>'
		);

		// Again, only the data of the scripts is new.
		const newFooter = footer.replace( '"extra"', '"new"' );
		expect( await addAssets( parse( { footer: newFooter } ) ) ).toBe(
			true
		);
		expect( ( window as any ).testCalls ).toEqual( [ 'new' ] );
	} );

	it( 'reports a script that waits for the page to load', async () => {
		const { addEventListener } = document;
		const footer = `<script id="${ id }-js-after">document.addEventListener( "DOMContentLoaded", () => {} );</script>`;

		expect( await addAssets( parse( { footer } ) ) ).toBe( false );
		expect( document.addEventListener ).toBe( addEventListener );
	} );

	it( 'shows the screen with its own styles, classes and elements', async () => {
		const posts = parse( {
			type: 'post',
			head: `<style id="${ id }-post-css">body { --test-post: 1; }</style>`,
			footer: `<div id="${ id }-post-element"></div>`,
		} );
		const pages = parse( {
			head: `<style id="${ id }-page-css">body { --test-page: 1; }</style>`,
		} );
		const getValue = ( name: string ) =>
			window.getComputedStyle( document.body ).getPropertyValue( name );
		await addAssets( posts );
		document.body.className = 'folded post-type-post';
		await addAssets( pages );
		showScreen( readScreen( pages )!, readScreen( posts )! );

		expect( Array.from( document.body.classList ).sort() ).toEqual( [
			'folded',
			'post-type-page',
			'wp-admin',
		] );
		expect( ( window as any ).typenow ).toBe( 'page' );
		expect( getValue( '--test-post' ) ).toBe( '' );
		expect( getValue( '--test-page' ) ).toBe( '1' );
		expect( document.getElementById( `${ id }-post-element` ) ).toBeNull();
	} );
} );
