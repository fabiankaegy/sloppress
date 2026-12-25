import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import {
	hasNewNoticeControls,
	parseScreen,
	readScreen,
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
<div id="wpwrap"><div id="wpcontent"><div id="wpbody"><div id="wpbody-content">
	<div id="wp-admin-app" data-kind="list">
		<div id="wp-admin-app-root"></div>
		<div id="wp-admin-app-printed" hidden><div id="wp-admin-app-notices"><div class="notice">About ${ type }s</div></div><div data-part=""><p>Classic</p></div><div data-part="submit"><button>Save</button></div></div>
		<script id="wp-admin-app-data" type="application/json">{"nonce":"1","screen":{"title":"${ type }"}}</script>
	</div>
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

	it( 'has the data, with the markup of the classic screen', () => {
		expect( readScreen( parse() )?.data ).toEqual( {
			nonce: '1',
			screen: {
				title: 'page',
				html: '<p>Classic</p>',
				parts: { submit: '<button>Save</button>' },
			},
		} );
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
			`<div id="${ id }-app"><div id="wp-admin-app-notices"><p>Before</p></div></div>`
		);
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
	} );

	it( 'keeps the notices that both screens have, also when one moves into the tray', () => {
		const notice =
			'<div class="notice"><p>Rate us.</p><button>Later</button></div>';
		const getScreen = ( tray: string, more = '' ) =>
			readScreen(
				parseScreen(
					getHtml()
						.replace(
							'<div id="wp-admin-app" ',
							`<div id="wp-admin-notifications-plugins"><div class="wp-admin-notifications__header"><button class="wp-admin-notifications__back">Back</button></div><div class="wp-admin-notifications__content"><ul>${ tray }</ul></div></div>
						<div id="wp-admin-app" `
						)
						.replace(
							'<div class="notice">About',
							`${ more }<div class="notice">About`
						)
				)
			)!;
		const item = `<li><div class="wp-admin-notifications__notice">${ notice }</div></li>`;
		document.body.insertAdjacentHTML(
			'beforeend',
			`<div id="${ id }"><div id="wp-admin-app-notices"></div><div id="wp-admin-notifications-plugins"></div></div>`
		);
		window.wpAdminAppPage = {
			elements: new WeakMap(),
			endObserver: new MutationObserver( () => {} ),
		} as any;
		rememberNotices();
		const tray = document.getElementById(
			'wp-admin-notifications-plugins'
		)!;
		const onPage = getScreen( '', notice );
		const inTray = getScreen( item );
		expect( hasNewNoticeControls( onPage ) ).toBe( true );
		showScreen( onPage, getScreen( '' ) );
		const button = document.querySelector( '#wp-admin-app-notices button' );
		expect( button ).toHaveTextContent( 'Later' );

		expect( hasNewNoticeControls( inTray ) ).toBe( false );
		const counts: number[] = [];
		const onShown = () =>
			counts.push( tray.querySelectorAll( 'li' ).length );
		document.addEventListener( 'wp-admin-screen-shown', onShown );
		showScreen( inTray, onPage );
		document.removeEventListener( 'wp-admin-screen-shown', onShown );
		expect( tray.querySelector( 'li button' ) ).toBe( button );
		// The button in the toolbar counts them then.
		expect( counts ).toEqual( [ 1 ] );

		showScreen( onPage, inTray );
		expect( document.querySelector( '#wp-admin-app-notices button' ) ).toBe(
			button
		);
		expect( tray.querySelector( 'li' ) ).toBeNull();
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
} );
