import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import {
	addAssets,
	findUnknownScript,
	getPreloads,
	parseScreen,
	readScreen,
	rememberInlineScripts,
	rememberScripts,
	showScreen,
} from '../screen-document';

// The parts of an admin screen that the app uses.
function getHtml( {
	head = '',
	footer = '',
	type = 'page',
	data = { postType: type } as object,
} = {} ) {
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
<script type="application/json" id="wp-admin-app-screen">${ JSON.stringify( data ) }</script>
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

	it( 'has the notices in their order when nothing marks their place', () => {
		const html = getHtml()
			.replace( '<hr class="wp-header-end">', '' )
			.replace( '<div class="wrap">', '<div class="error">Next</div>$&' );

		expect( readScreen( parseScreen( html ) )?.notices ).toHaveTextContent(
			/Above\s*Next\s*Below/
		);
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

	it( 'runs the scripts of the content of a screen each time', async () => {
		( window as any ).testCalls = [];
		const footer = `
			<script id="${ id }-library-js" src="data:text/javascript,//wp-includes/js/dist/"></script>
			<script id="${ id }-library-js-after">testCalls.push( "setup" );</script>
			<script id="${ id }-js-after">testCalls.push( "own" );</script>
			<script id="theme-js-after">testCalls.push( "core" );</script>`;
		const open = () => {
			const source = parse( { footer, data: { file: 'themes.php' } } );
			const screen = readScreen( source )!;
			rememberScripts( screen, '/themes.php' );
			return addAssets( source, screen.content );
		};
		rememberScripts( readScreen( parse() )!, '/edit.php' );

		expect( await open() ).toBe( true );
		expect( await open() ).toBe( true );
		expect( ( window as any ).testCalls ).toEqual( [
			'setup',
			'own',
			'core',
			'own',
			'core',
		] );
		document.getElementById( 'theme-js-after' )?.remove();
	} );

	it( 'runs a new inline script of a list that can show again only once', async () => {
		( window as any ).testCalls = [];
		rememberInlineScripts();
		const footer = `<script>testCalls.push( document.title + "asks" );</script>`;
		const open = () => {
			const source = parse( { footer, data: { file: 'users.php' } } );
			return addAssets( source, readScreen( source )!.content, true );
		};

		expect( await open() ).toBe( true );
		expect( await open() ).toBe( true );
		expect( ( window as any ).testCalls ).toHaveLength( 1 );
	} );

	it( 'reports the file of a plugin that would run twice', async () => {
		const footer = `<script id="${ id }-js" src="data:text/javascript,"></script>`;
		const open = () => {
			const source = parse( { footer, data: { file: 'themes.php' } } );
			return addAssets( source, readScreen( source )!.content );
		};

		expect( await open() ).toBe( true );
		expect( await open() ).toBe( false );
	} );

	it( 'reports the modules of plugins that only work on a new page', async () => {
		const module = ( name: string ) =>
			`<script type="module" id="${ id }-${ name }-js" src="data:text/javascript,"></script>`;
		const extra = `<script id="${ id }-b-js-extra">var testData = {};</script>`;
		const open = ( footer: string, file: string ) => {
			const source = parse( { footer, data: { file } } );
			const screen = readScreen( source )!;
			rememberScripts( screen, file );
			return addAssets( source, screen.content );
		};

		expect( await open( module( 'a' ), '/index.php' ) ).toBe( true );
		// It would not run again.
		expect( await open( module( 'a' ), '/index.php' ) ).toBe( false );
		expect( await open( module( 'c' ), '/tools.php' ) ).toBe( true );
		// It has data, and can share code with the ones that ran already.
		expect( await open( extra + module( 'b' ), '/users.php' ) ).toBe(
			false
		);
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

	it( 'keeps the elements of the screen options, for their scripts', async () => {
		const parent = document.createElement( 'div' );
		parent.id = 'wpbody-content';
		parent.innerHTML = '<div id="screen-meta">Posts</div>';
		document.body.append( parent );
		const options = parent.firstElementChild;
		const posts = {
			...readScreen( parse( { type: 'post' } ) )!,
			document: undefined,
			meta: [ options! ],
		};
		const pages = readScreen(
			parseScreen(
				getHtml().replace(
					'<div id="wpbody-content">',
					'$&<div id="screen-meta">Pages</div><div id="screen-meta-links"></div>'
				)
			)
		)!;

		showScreen( pages, posts );
		expect( parent ).toHaveTextContent( 'Pages' );
		expect( parent.children ).toHaveLength( 2 );

		showScreen( posts, pages );
		expect( Array.from( parent.children ) ).toEqual( [ options ] );
		parent.remove();
	} );
} );
