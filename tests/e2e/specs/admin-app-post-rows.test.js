/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

/** What both screens have in the same place. */
const getScreen = ( page, isClassic ) => ( {
	title: isClassic
		? page.locator( '#title' )
		: page.getByRole( 'textbox', { name: 'Title', exact: true } ),
	content: page.locator( '#content' ),
	input: ( name ) => page.locator( '#ware-data' ).getByLabel( name ),
	button: ( name ) => page.getByRole( 'button', { name, exact: true } ),
	publish: page.locator( '#publish' ),
	problem: page.getByText( 'A ware needs a code.' ),
} );

/**
 * What someone does, up to each save. `isReloaded` says whether the form needs a new page
 * after it, and `isRefused` that the plugin stops the save.
 */
const STEPS = [
	{
		name: 'a new ware',
		async run( { title, content, input, button } ) {
			await title.fill( 'Mug & "Saucer" \\ Set' );
			await content.fill( 'One <em>mug</em>.\n\nTwo saucers \\ "blue".' );
			await input( 'Code' ).fill( 'A-1 "\\"' );
			await input( 'Stock' ).fill( '5' );
			await input( 'Summary' ).fill( 'Line one\nLine two' );
			await button( 'Add color' ).click();
			await input( 'Color' ).fill( 'Blue' );
		},
	},
	{
		name: 'the stock, twice',
		run: ( { input } ) => input( 'Stock' ).fill( '7' ),
	},
	{
		name: 'the stock again, without a new page',
		run: ( { input } ) => input( 'Stock' ).fill( '8' ),
	},
	{ name: 'nothing', run: async () => {} },
	{
		name: 'only a value of the plugin, which makes a revision',
		async run( { input } ) {
			await input( 'Code' ).fill( 'B-2' );
			await input( 'Code' ).press( 'Tab' );
		},
	},
	{
		name: 'a row that gets its ID on the server',
		isReloaded: true,
		async run( { input, button } ) {
			await button( 'Add part' ).click();
			await input( 'Part' ).fill( 'Handle' );
		},
	},
	{
		name: 'the same row, and another color',
		async run( { input, button } ) {
			await input( 'Part' ).fill( 'Blue handle' );
			await button( 'Add color' ).click();
			await input( 'Color' ).last().fill( 'White' );
			await input( 'Reviews' ).uncheck();
		},
	},
	{
		name: 'a required value is missing',
		isRefused: true,
		async run( { title, input } ) {
			await title.fill( 'Not saved' );
			await input( 'Code' ).fill( '' );
		},
	},
	{
		name: 'the required value is back, and others are empty',
		// The server leaves out the empty color, and the plugin has stopped a save on this page.
		isReloaded: true,
		async run( { title, content, input } ) {
			await title.fill( 'Set' );
			await content.fill( '' );
			await input( 'Code' ).fill( 'C-3' );
			await input( 'Summary' ).fill( '' );
			await input( 'Color' ).first().fill( '' );
			await input( 'Reviews' ).check();
		},
	},
];

test.use( { extraHTTPHeaders: {} } );

test( 'The form of a post leaves the same rows in the database as the classic screen', async ( {
	muPlugin,
	page,
	requestUtils,
} ) => {
	test.slow();
	await muPlugin.write(
		'wares.php',
		await readFile( join( __dirname, '../assets/wares.php' ), 'utf8' )
	);

	let loads = 0;
	page.on( 'load', () => loads++ );

	/** Does all steps on one of the screens, and returns the rows after each of them. */
	const run = async ( isClassic ) => {
		await page.setExtraHTTPHeaders(
			isClassic ? { 'X-E2E-Classic-Screens': '1' } : {}
		);
		const screen = getScreen( page, isClassic );
		await page.goto( '/wp-admin/post-new.php?post_type=e2e_ware' );
		const id = await page.locator( '#post_ID' ).inputValue();
		await page.locator( '#content-html' ).click();
		const results = {};
		for ( const { name, run: change, isRefused, isReloaded } of STEPS ) {
			await change( screen );
			loads = 0;
			if ( isRefused ) {
				await screen.publish.click();
				await expect( screen.problem ).toBeVisible();
			} else if ( isClassic ) {
				// This screen ignores the button when an autosave starts.
				await expect( async () => {
					await screen.publish.click();
					await expect
						.poll( () => loads, { timeout: 3000 } )
						.toBe( 1 );
				} ).toPass();
			} else {
				await Promise.all( [
					page.waitForResponse( /admin-app=1/ ),
					screen.publish.click(),
				] );
				// It is busy until it shows what the server has, or until there is a new page.
				await expect( screen.publish ).not.toHaveClass( /is-busy/ );
				await page.waitForLoadState( 'load' );
				await expect
					.poll( () => loads, {
						message: `New pages after: ${ name }`,
					} )
					.toBe( isReloaded ? 1 : 0 );
			}
			results[ name ] = await requestUtils.rest( {
				path: `/e2e/v1/ware-rows/${ id }`,
			} );
		}
		return results;
	};

	const classic = await run( true );
	expect( classic[ 'a new ware' ].meta ).toContainEqual( {
		meta_key: '_stock',
		meta_value: '5',
	} );
	const form = await run( false );
	for ( const { name } of STEPS ) {
		expect( form[ name ], name ).toEqual( classic[ name ] );
	}
	// What only the server knows shows without a new page.
	await expect( page.locator( '#ware-in-shop' ) ).toHaveText( '8' );
} );
