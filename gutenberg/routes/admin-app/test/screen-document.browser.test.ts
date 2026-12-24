import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
	enableScriptStyles,
	parseScreen,
	readScreen,
	rememberNotices,
	runSettingsClock,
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
<div id="wpwrap"><div id="wpcontent"><div id="wpbody"><div id="wpbody-content">
	<div id="wp-admin-app" data-kind="list"><div id="wp-admin-app-notices"><div class="notice">About ${ type }s</div></div></div>
	<div id="wp-admin-notifications" popover><p>News about ${ type }s</p></div>
</div></div></div></div>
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
	} );

	afterEach( () => {
		document
			.querySelectorAll( '[id^="test-"]' )
			.forEach( ( element ) => element.remove() );
		document.body.className = '';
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

	it( 'shows the screen with its own classes, elements and notices', () => {
		const posts = parse( {
			type: 'post',
			footer: `<div id="${ id }-post-element"></div>`,
		} );
		const pages = parse( {
			footer: `<div id="${ id }-page-element"></div>`,
		} );
		document.body.insertAdjacentHTML(
			'beforeend',
			`<div id="${ id }-app"><div id="wp-admin-app-notices"><p>Before</p></div><div id="wp-admin-notifications"><p>Before</p></div></div>`
		);
		const shown: ( string | null | undefined )[] = [];
		const onShown = () =>
			shown.push(
				document.getElementById( 'wp-admin-notifications' )?.textContent
			);
		document.addEventListener( 'wp-admin-screen-shown', onShown );
		window.wpAdminAppPage = {
			elements: new WeakMap(),
			endObserver: new MutationObserver( () => {} ),
		} as any;
		rememberNotices();
		const previous = readScreen( posts )!;
		showScreen( previous, readScreen( pages )! );
		document.body.className = 'folded post-type-post';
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
		expect( previous.notices[ 0 ] ).toHaveTextContent( 'About posts' );
		expect( previous.notifications[ 0 ] ).toHaveTextContent(
			'News about posts'
		);
		// The button in the toolbar counts them then.
		document.removeEventListener( 'wp-admin-screen-shown', onShown );
		expect( shown ).toEqual( [ 'News about posts', 'News about pages' ] );
	} );

	it( 'replaces what plugins print next to the app, with what their scripts added', () => {
		const getScreen = ( bar: string ) =>
			readScreen(
				parseScreen(
					getHtml().replace(
						'<div id="wpcontent">',
						`<div id="wpcontent">${ bar }<script></script>`
					)
				)
			)!;
		document.body.insertAdjacentHTML(
			'beforeend',
			`<div id="${ id }"><div id="wpcontent"><p>Shop</p><p>Added</p><div id="wpbody"></div></div></div>`
		);
		window.wpAdminAppPage = { elements: new WeakMap() } as any;
		const content = document.getElementById( 'wpcontent' );

		// The scripts of a screen that the app draws may not run again.
		showScreen( getScreen( '<p>Shop</p>' ), getScreen( '<p>Shop</p>' ) );
		expect( content ).toHaveTextContent( 'ShopAdded' );

		showScreen( getScreen( '<p>Blog</p>' ), getScreen( '<p>Shop</p>' ) );
		expect( content?.innerHTML ).toBe(
			'<p>Blog</p><div id="wpbody"></div>'
		);

		showScreen( getScreen( '' ), getScreen( '<p>Blog</p>' ) );
		expect( content?.innerHTML ).toBe( '<div id="wpbody"></div>' );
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

describe( 'the time of the user settings', () => {
	afterEach( () => {
		vi.restoreAllMocks();
		delete window.userSettings;
	} );

	it( 'goes on while the page is open', () => {
		window.userSettings = { time: '1000' };
		const now = vi.spyOn( Date, 'now' );
		runSettingsClock();
		now.mockReturnValue( performance.timeOrigin + 1500 );
		expect( window.userSettings.time ).toBe( '1001' );
		now.mockReturnValue( performance.timeOrigin + 3_600_000 );
		expect( window.userSettings.time ).toBe( '4600' );
	} );

	it( 'does not need the script of WordPress', () => {
		expect( runSettingsClock ).not.toThrow();
	} );
} );
