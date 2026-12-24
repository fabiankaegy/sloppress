/**
 * Starts Storybook for the theme in this folder, and uses it in a browser.
 *
 *     npm run test:storybook
 *
 * Needs the build of WordPress in `src/`, and PHP 8.4, or its command in `PHP`.
 */

import assert from 'node:assert/strict';
import { readFileSync, writeFileSync } from 'node:fs';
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
	const file = `${ theme }/blocks/note/view.jsx`;
	const code = readFileSync( file, 'utf8' );
	const { page, site, editor } = await open( 'note--default' );
	try {
		writeFileSync( file, code.replace( '{ children }', '{ children }<p>Just added</p>' ) );
		await Promise.all( [ site, editor ].map( ( frame ) => frame.getByText( 'Just added' ).waitFor() ) );
		writeFileSync( file, code.replace( '{ children }', '{ children' ) );
		await page.getByRole( 'alert' ).filter( { hasText: 'view.jsx' } ).waitFor();
	} finally {
		writeFileSync( file, code );
	}
	await page.close();
} );
