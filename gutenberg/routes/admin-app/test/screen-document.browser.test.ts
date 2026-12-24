import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import {
	addScripts,
	enableScriptStyles,
	findUnknownScript,
	parseScreen,
	readScreen,
	rememberInlineScripts,
	rememberNotices,
	showScreen,
} from '../screen-document';

// The parts of an admin screen that the app uses.
function getHtml( { head = '', footer = '', type = 'page' } = {} ) {
	return `<!DOCTYPE html>
<html><head>
	<link rel="expect" href="#wp-admin-app" blocking="render">
	<script>
		Object.assign( window, {"typenow":"${ type }","pagenow":"edit-${ type }"} );
	</script>
	${ head }
</head>
<body class="wp-admin no-js post-type-${ type }">
<div id="wpwrap"><div id="wpcontent"><div id="wpbody-content">
	<div id="wp-admin-app"><div id="wp-admin-app-notices"><div class="notice">About ${ type }s</div></div></div>
</div></div></div>
${ footer }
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
		delete window.wpAdminAppPage;
	} );

	it( 'has the notices, the classes and the globals of the screen', () => {
		const screen = readScreen( parse() );

		expect(
			screen?.notices.map( ( { textContent } ) => textContent )
		).toEqual( [ 'About pages' ] );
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

		expect( await addScripts( parse( { footer } ) ) ).toBe( true );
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
		expect( await addScripts( parse( { footer: newFooter } ) ) ).toBe(
			true
		);
		expect( ( window as any ).testCalls ).toEqual( [ 'new' ] );
	} );

	it( 'reports a script that waits for the page to load', async () => {
		const { addEventListener } = document;
		const footer = `<script id="${ id }-js-after">document.addEventListener( "DOMContentLoaded", () => {} );</script>`;

		expect( await addScripts( parse( { footer } ) ) ).toBe( false );
		expect( document.addEventListener ).toBe( addEventListener );
	} );

	it( 'shows the screen with its own classes, elements and notices', async () => {
		const posts = parse( {
			type: 'post',
			footer: `<div id="${ id }-post-element"></div>`,
		} );
		const pages = parse( {
			footer: `<div id="${ id }-page-element"></div>`,
		} );
		document.body.insertAdjacentHTML(
			'beforeend',
			`<div id="${ id }-app"><div id="wp-admin-app-notices"><p>Before</p></div></div>`
		);
		window.wpAdminAppPage = { elements: new WeakMap() } as any;
		rememberNotices();
		await addScripts( posts );
		document.body.className = 'folded post-type-post';
		await addScripts( pages );
		const previous = readScreen( posts )!;
		showScreen( readScreen( pages )!, previous );

		expect( Array.from( document.body.classList ).sort() ).toEqual( [
			'folded',
			'post-type-page',
			'wp-admin',
		] );
		expect( ( window as any ).typenow ).toBe( 'page' );
		expect( document.getElementById( `${ id }-post-element` ) ).toBeNull();
		expect(
			document.getElementById( `${ id }-page-element` )
		).not.toBeNull();
		expect(
			document.getElementById( 'wp-admin-app-notices' )
		).toHaveTextContent( 'About pages' );
		// The way back shows the notices as they were.
		expect( previous.notices[ 0 ] ).toHaveTextContent( 'Before' );
	} );

	it( 'turns the styles of scripts on again, and leaves those of the server alone', () => {
		document.body.insertAdjacentHTML(
			'beforeend',
			`<div id="${ id }"><style>body { --test-script: 1; }</style><style>body { --test-server: 1; }</style></div>`
		);
		const styles = Array.from(
			document.querySelectorAll< HTMLStyleElement >( `#${ id } style` )
		);
		styles.forEach( ( { sheet } ) => ( sheet!.disabled = true ) );
		window.wpAdminAppPage = { styles: new Set( [ styles[ 1 ] ] ) } as any;
		enableScriptStyles();

		expect( styles.map( ( { sheet } ) => sheet!.disabled ) ).toEqual( [
			false,
			true,
		] );
	} );
} );
