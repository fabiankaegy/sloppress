/**
 * Starts Storybook for the theme in this folder, and uses it in a browser.
 *
 *     npm run test:storybook
 *
 * Needs the build of WordPress in `src/`, and PHP, or its command in `PHP`.
 */

import assert from 'node:assert/strict';
import { readFileSync, utimesSync, writeFileSync } from 'node:fs';
import http from 'node:http';
import { after, before, test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { startStorybook } from './start.mjs';

const theme = fileURLToPath( new URL( './theme', import.meta.url ) );
let storybook, entries;

before( async () => {
	storybook = await startStorybook( theme );
	entries = await storybook.getEntries();
} );

after( () => storybook?.stop() );

const open = ( id, globals ) => storybook.open( `components-${ id }`, globals );

test( 'components have stories that nobody wrote', () => {
	const names = ( title ) => entries.filter( ( entry ) => entry.title === `Components/${ title }` ).map( ( { name } ) => name );
	assert.deepEqual( names( 'Note' ).sort(), [ 'Default', 'Empty', 'Moved in the editor', 'Nested', 'New', 'Size: large', 'Style: Quiet', 'Too much' ] );
	assert.deepEqual( names( 'Banner' ).sort(), [ 'Background: Dark', 'Default', 'Empty', 'Too much', 'Without actions' ] );
} );

test( 'a component looks the same on the site and in the editor', async () => {
	const { page, site, expectDifferences } = await open( 'note--default' );
	await site.locator( 'section.wp-block-storybook-test-note h2' ).waitFor();
	assert.match( await site.locator( 'h2' ).evaluate( ( element ) => getComputedStyle( element ).fontFamily ), /Manrope/, 'It has the font of the theme.' );
	await expectDifferences( [] );
	await page.close();
} );

test( 'hints for missing content are no difference', async () => {
	const { page, editor, expectDifferences } = await open( 'note--empty' );
	await editor.getByRole( 'button', { name: 'Upload' } ).waitFor();
	await expectDifferences( [] );
	await page.close();
} );

test( 'a mistake is a difference, and an intended one has its reason', async () => {
	const { page, expectDifferences } = await open( 'note--moved-in-the-editor' );
	await expectDifferences( [ 'color: It is red, so that everybody sees it.', 'Left' ] );
	await page.close();
} );

test( 'what people write in the editor is on the site', async () => {
	const { page, site, editor } = await open( 'note--default' );
	await editor.locator( 'h2' ).click();
	await page.keyboard.press( 'End' );
	await page.keyboard.type( ' and more' );
	await site.locator( 'h2', { hasText: 'and more' } ).waitFor();
	await page.close();
} );

test( 'components in a story can be inside of each other, and work', async () => {
	const { page, site } = await open( 'note--nested' );
	await site.locator( 'section section p', { hasText: 'A paragraph' } ).waitFor();
	// The story clicks once.
	await site.getByRole( 'button', { name: 'Clicked 1 times' } ).waitFor();
	await page.close();
} );

test( 'a synced pattern has its options, and the styles that the toolbar chose', async () => {
	const { page, site, editor, expectDifferences } = await open( 'banner--background-dark', ';variation:evening' );
	const getColors = ( frame ) => frame.locator( '.wp-block-group' ).first().evaluate( ( element ) => [ getComputedStyle( element ).backgroundColor, getComputedStyle( element.ownerDocument.body ).backgroundColor ] );
	const colors = await getColors( site );
	assert.notEqual( colors[ 0 ], 'rgba(0, 0, 0, 0)' );
	assert.deepEqual( colors, await getColors( editor ) );
	await expectDifferences( [] );
	await page.close();
} );

test( 'agents get the components in the format of Storybook', async () => {
	const { components } = await ( await fetch( `${ storybook.url }/manifests/components.json` ) ).json();
	assert.deepEqual( Object.keys( components ), [ 'components-banner', 'components-note' ] );
	const { reactComponentMeta, stories } = components[ 'components-note' ];
	assert.deepEqual( reactComponentMeta.props.size, { required: false, type: { name: '"small" | "large"' }, description: 'Size', defaultValue: { value: '"small"' } } );
	assert.ok( stories.every( ( { id } ) => entries.some( ( entry ) => entry.id === id ) ) );
} );

test( 'other websites cannot use the server, which is an administrator', async () => {
	const getStatus = ( headers ) => new Promise( ( resolve ) => http.get( `${ storybook.url }/wordpress/wp-json/wp/v2/users/me`, { headers }, ( response ) => resolve( response.resume().statusCode ) ) );
	assert.equal( await getStatus( {} ), 200 );
	assert.equal( await getStatus( { 'sec-fetch-site': 'same-origin' } ), 200 );
	assert.equal( await getStatus( { 'sec-fetch-site': 'cross-site' } ), 403 );
	assert.equal( await getStatus( { host: 'example.org' } ), 403 );
} );

test( 'a change to a file shows up on both sides', async () => {
	const file = `${ theme }/blocks/note/index.js`;
	const code = readFileSync( file, 'utf8' );
	const { page, site, editor } = await open( 'note--default' );
	// The site loads with the old HTML first. On a slow computer, that is only ready when the new one has taken its place.
	// The new HTML can also be there before the old one has loaded. Then there is nothing to wait for.
	await page.addInitScript( () => {
		const { frameElement: frame, parent, requestAnimationFrame } = window;
		if ( frame?.title === 'Site' ) {
			window.requestAnimationFrame = parent.eval( `( frame, requestAnimationFrame ) => ( callback ) => {
				if ( frame.contentDocument.body.textContent.includes( 'Just added' ) ) {
					requestAnimationFrame( callback );
					return;
				}
				const interval = setInterval( () => {
					if ( ! frame.isConnected ) {
						clearInterval( interval );
						callback();
					}
				}, 10 );
			}` )( frame, requestAnimationFrame.bind( window ) );
		}
	} );
	try {
		writeFileSync( file, code.replace( "=> isNew && h( 'button', { type: 'button' }, 'Clicked 0 times' )", "=> h( 'p', {}, 'Just added' )" ) );
		await Promise.all( [ site, editor ].map( ( frame ) => frame.getByText( 'Just added' ).waitFor() ) );
		writeFileSync( file, code.replace( 'const getEnd', 'const const' ) );
		await page.getByRole( 'alert' ).filter( { hasText: 'The editor has no block storybook-test/note. Does its script run?' } ).waitFor();
	} finally {
		writeFileSync( file, code );
	}
	await page.close();
} );

test( 'an editor that loads again has the content that changed in the meantime', async () => {
	const file = `${ theme }/blocks/note/index.js`;
	const code = readFileSync( file, 'utf8' );
	const { page, site, editor } = await open( 'note--default' );
	const frame = page.locator( 'iframe[title="Editor"]' );
	await page.route( '**/@story/editor/**', async ( route ) => {
		// There is also an editor that nobody sees. It writes the new HTML, so it must not wait.
		if ( route.request().url().endsWith( await frame.getAttribute( 'src' ) ) ) {
			await site.getByText( 'Just added' ).waitFor();
		}
		await route.continue();
	} );
	await frame.evaluate( ( { contentWindow } ) => ( contentWindow.isOld = true ) );
	try {
		writeFileSync( file, code.replace( "=> isNew && h( 'button', { type: 'button' }, 'Clicked 0 times' )", "=> h( 'p', {}, 'Just added' )" ) );
		await page.waitForFunction( () => {
			const { contentWindow } = document.querySelector( 'iframe[title="Editor"]' );
			return ! contentWindow.isOld && contentWindow.setStory;
		} );
		await editor.getByText( 'Just added' ).waitFor();
	} finally {
		await page.unrouteAll( { behavior: 'ignoreErrors' } );
		writeFileSync( file, code );
	}
	await page.close();
} );

test( 'content that arrives while the editor starts is in the editor', async () => {
	const page = await storybook.openPage( 'components-note--default', 'view:site' );
	await page.addInitScript( () => {
		if ( window.frameElement?.title !== 'Editor' ) {
			return;
		}
		let setStory;
		Object.defineProperty( window, 'setStory', {
			get: () => setStory,
			set: ( value ) => {
				setStory = value;
				// The script has just started, and the editor does not have its post yet.
				setStory( '<!-- wp:paragraph --><p>Arrived early</p><!-- /wp:paragraph -->' );
			},
		} );
	} );
	await page.goto( `${ storybook.url }/iframe.html?id=components-note--default&globals=view:both` );
	await page.frameLocator( 'iframe[title="Editor"]' ).frameLocator( 'iframe[name="editor-canvas"]' ).getByText( 'Arrived early' ).waitFor();
	await page.close();
} );

test( 'a preview that cannot start says why, and not only that it is loading', async () => {
	const page = await storybook.openStorybook( 'components-note--default', ( next ) => next.route( '**/config/preview.jsx*', ( route ) => route.fulfill( { contentType: 'text/javascript', body: 'throw new Error( "The catalog is empty" );' } ) ) );
	const alert = page.getByRole( 'alert' ).filter( { hasText: 'Storybook cannot start: The catalog is empty' } );
	await alert.waitFor();
	// Storybook covers the frame of a story while it loads, so this looks at what is really on top.
	const isOnTop = await alert.evaluate( ( element ) => {
		const { left, top } = element.getBoundingClientRect();
		return element.contains( document.elementFromPoint( left + 40, top + 40 ) );
	} );
	assert.ok( isOnTop );
	await page.unroute( '**/config/preview.jsx*' );
	await page.reload();
	await page.frameLocator( '#storybook-preview-iframe' ).frameLocator( 'iframe[title="Site"][data-ready]' ).locator( 'h2' ).waitFor();
	assert.equal( await alert.count(), 0 );
	await page.close();
} );

test( 'stories load again after an update of Storybook, without doing anything', async () => {
	const page = await storybook.openStorybook( 'components-note--default' );
	const site = page.frameLocator( '#storybook-preview-iframe' ).frameLocator( 'iframe[title="Site"][data-ready]' );
	await site.locator( 'h2' ).waitFor();
	const now = new Date();
	utimesSync( new URL( '../../tools/slopfork/storybook/stories.js', import.meta.url ), now, now );
	const isUp = () => fetch( `${ storybook.url }/index.json` ).then( ( { ok } ) => ok, () => false );
	const waitUntil = async ( expected ) => {
		for ( let attempt = 0; ( await isUp() ) !== expected; attempt++ ) {
			assert.ok( attempt < 600, `The server is not ${ expected ? 'back' : 'gone' }.` );
			await new Promise( ( resolve ) => setTimeout( resolve, 50 ) );
		}
	};
	await page.evaluate( () => ( document.querySelector( '#storybook-preview-iframe' ).contentWindow.isOld = true ) );
	await waitUntil( false );
	await waitUntil( true );
	await page.waitForFunction( () => ! document.querySelector( '#storybook-preview-iframe' ).contentWindow.isOld );
	await site.locator( 'h2' ).waitFor();
	await page.close();
} );
