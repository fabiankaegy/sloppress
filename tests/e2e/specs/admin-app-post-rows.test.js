/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin, deletePosts } from '../fixtures/page-plugin';

const read = ( asset ) =>
	readFile( join( __dirname, '../assets', asset ), 'utf8' );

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
		name: 'what the plugin wants to be in a new ware',
		run: ( { input } ) => input( 'Code' ).fill( 'A-0' ),
	},
	{
		name: 'a ware',
		async run( { title, content, input, button } ) {
			await title.fill( 'Mug & "Saucer" \\ Set' );
			await content.fill( 'One <em>mug</em>.\n\nTwo saucers \\ "blue".' );
			await input( 'Code' ).fill( 'A-1 "\\"' );
			await input( 'Stock' ).fill( '5' );
			await input( 'Summary' ).fill( 'Line one &amp; <b>\nLine two' );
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
	{ name: 'nothing', run: async () => {}, isUnchanged: true },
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
	await muPlugin.write( 'post-rows.php', await read( 'post-rows.php' ) );
	await addPagePlugin(
		page,
		muPlugin,
		'e2e_wares',
		await read( 'wares.php' ),
		{ isForRequests: true }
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
		for ( const {
			name,
			run: change,
			isRefused,
			isReloaded,
			isUnchanged,
		} of STEPS ) {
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
			} else if ( isUnchanged ) {
				await expect( screen.publish ).toBeDisabled();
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
				// The plugin has set the shelf, and the form knows its name.
				await expect( page.getByText( 'Unsorted' ) ).toBeVisible();
			}
			results[ name ] = await requestUtils.rest( {
				path: `/e2e/v1/post-rows/${ id }`,
			} );
		}
		return results;
	};

	const classic = await run( true );
	expect( Object.values( classic )[ 0 ].post ).toMatchObject( {
		post_title: 'Cup & saucer',
		post_excerpt: 'In short',
	} );
	expect( classic[ 'a ware' ].meta ).toContainEqual( {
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

/** Opens the control of a setting, and closes it after the change. */
const inSetting = async ( page, name, change ) => {
	await page.getByRole( 'button', { name: `Edit ${ name }` } ).click();
	await change();
	await page.keyboard.press( 'Escape' );
};

const addTerm = async ( page, field, name, option = name ) => {
	const input = page.getByRole( 'combobox', { name: field } );
	await input.fill( name );
	await page.getByRole( 'option', { name: option } ).click();
	// A new one is there when the server has created it.
	await expect(
		page
			.locator( '.dataforms-layouts-panel__field-trigger' )
			.filter( { hasText: field } )
	).toContainText( name );
};

/** Changes a control in a box that the classic screen hides at first. */
const setHidden = ( page, selector, values ) =>
	page
		.locator( selector )
		.evaluate(
			( input, changes ) => Object.assign( input, changes ),
			values
		);

const savePost = async ( page, isClassic, button = '#publish' ) => {
	if ( isClassic ) {
		// This screen ignores the button when an autosave starts.
		await expect( async () => {
			await page.locator( button ).click();
			await expect( page.locator( '#message' ) ).toBeVisible( {
				timeout: 3000,
			} );
		} ).toPass();
		// The message is there before the scripts of the page are.
		await page.waitForLoadState();
		return;
	}
	await Promise.all( [
		page.waitForResponse( /admin-app=1/ ),
		page.locator( button ).click(),
	] );
	await expect( page.locator( button ) ).not.toHaveClass( /is-busy/ );
};

const POST_STEPS = [
	{
		name: 'a new post',
		classic: ( page ) => page.locator( '#title' ).fill( 'The old pier' ),
		form: ( page ) =>
			page
				.getByRole( 'textbox', { name: 'Title', exact: true } )
				.fill( 'The old pier' ),
	},
	{
		name: 'terms, some of them new',
		async classic( page, number ) {
			await page
				.locator( '#categorychecklist' )
				.getByLabel( 'Harbour' )
				.check();
			await page.locator( '#category-add-toggle' ).click();
			await page.locator( '#newcategory' ).fill( `Boats ${ number }` );
			await page.locator( '#category-add-submit' ).click();
			await expect(
				page
					.locator( '#categorychecklist' )
					.getByLabel( `Boats ${ number }` )
			).toBeChecked();
			await page
				.locator( '#new-tag-post_tag' )
				.fill( `pier, sea ${ number }` );
			await page.locator( '#post_tag .tagadd' ).click();
		},
		async form( page, number ) {
			await inSetting( page, 'Categories', async () => {
				await addTerm( page, 'Categories', 'Harbour' );
				await addTerm(
					page,
					'Categories',
					`Boats ${ number }`,
					/^Create/
				);
			} );
			await inSetting( page, 'Tags', async () => {
				await addTerm( page, 'Tags', 'pier' );
				await addTerm( page, 'Tags', `sea ${ number }`, /^Create/ );
			} );
		},
	},
	{
		name: 'sticky, a format, an excerpt, and no comments',
		async classic( page ) {
			await page.locator( '.edit-visibility' ).click();
			await page.locator( '#sticky' ).check();
			await page.locator( '.save-post-visibility' ).click();
			await page.locator( '#post-format-aside' ).check();
			await setHidden( page, '#excerpt', { value: 'It is open.' } );
			await setHidden( page, '#comment_status', { checked: false } );
		},
		async form( page ) {
			await inSetting( page, 'Status', () =>
				page.getByRole( 'checkbox', { name: 'Sticky' } ).check()
			);
			await inSetting( page, 'Format', () =>
				page.getByRole( 'option', { name: 'Aside' } ).click()
			);
			await page
				.getByRole( 'textbox', { name: 'Excerpt' } )
				.fill( 'It is open.' );
			await inSetting( page, 'Discussion', () =>
				page.getByRole( 'radio', { name: 'Closed' } ).check()
			);
		},
	},
	{
		name: 'a password',
		async classic( page ) {
			await page.locator( '.edit-visibility' ).click();
			await page.locator( '#visibility-radio-password' ).check();
			await page.locator( '#post_password' ).fill( 'harbour' );
			await page.locator( '.save-post-visibility' ).click();
		},
		form: ( page ) =>
			inSetting( page, 'Status', async () => {
				await page
					.getByRole( 'checkbox', { name: 'Sticky' } )
					.uncheck();
				await page
					.getByRole( 'textbox', { name: 'Password' } )
					.fill( 'harbour' );
			} ),
	},
];

const PAGE_STEPS = [
	{
		name: 'a new page',
		async classic( page ) {
			await page.locator( '#title' ).fill( 'Our boats' );
			await page.locator( '#parent_id' ).selectOption( 'About us' );
			await page.locator( '#menu_order' ).fill( '3' );
			await page.locator( '#page_template' ).selectOption( { index: 1 } );
		},
		async form( page ) {
			await page
				.getByRole( 'textbox', { name: 'Title', exact: true } )
				.fill( 'Our boats' );
			await inSetting( page, 'Parent', async () => {
				await page
					.getByRole( 'combobox', { name: 'Parent' } )
					.fill( 'About' );
				await page.getByRole( 'option', { name: 'About us' } ).click();
			} );
			await inSetting( page, 'Order', () =>
				page.getByLabel( 'Order', { exact: true } ).fill( '3' )
			);
			await inSetting( page, 'Template', () =>
				page
					.getByRole( 'combobox', { name: 'Template' } )
					.selectOption( { index: 1 } )
			);
		},
	},
	{
		name: 'without a parent',
		classic: ( page ) =>
			page.locator( '#parent_id' ).selectOption( { index: 0 } ),
		form: ( page ) =>
			inSetting( page, 'Parent', () =>
				page.getByRole( 'option', { name: '(no parent)' } ).click()
			),
	},
];

test.afterAll( async ( { requestUtils } ) => {
	await deletePosts( requestUtils, 'e2e_ware' );
	// They have a password, which other tests do not expect.
	await requestUtils.deleteAllPosts();
} );

for ( const [ type, steps ] of [
	[ 'post', POST_STEPS ],
	[ 'page', PAGE_STEPS ],
] ) {
	test( `Without the block editor, the form of a ${ type } leaves the same rows as the classic screen`, async ( {
		muPlugin,
		page,
		requestUtils,
	} ) => {
		test.slow();
		await muPlugin.write( 'post-rows.php', await read( 'post-rows.php' ) );
		await muPlugin.write(
			'no-blocks.php',
			// The file stays, and other tests need the block editor.
			`<?php
			if ( isset( $_SERVER['HTTP_X_E2E_NO_BLOCKS'] ) ) {
				add_filter( 'use_block_editor_for_post', '__return_false' );
				add_filter( 'theme_page_templates', static fn( $templates ) => $templates + array( 'wide.php' => 'Wide' ) );
			}`
		);
		await requestUtils.deleteAllPages();
		for ( const [ path, data ] of [
			[ '/wp/v2/categories', { name: 'Harbour' } ],
			[ '/wp/v2/tags', { name: 'pier' } ],
			[ '/wp/v2/pages', { title: 'About us', status: 'publish' } ],
		] ) {
			await requestUtils
				.rest( { method: 'POST', path, data } )
				.catch( ( error ) => {
					if ( error.code !== 'term_exists' ) {
						throw error;
					}
				} );
		}

		const run = async ( isClassic ) => {
			await page.setExtraHTTPHeaders( {
				'X-E2E-No-Blocks': '1',
				...( isClassic && { 'X-E2E-Classic-Screens': '1' } ),
			} );
			await page.goto( `/wp-admin/post-new.php?post_type=${ type }` );
			const id = await page.locator( '#post_ID' ).inputValue();
			const results = {};
			// Terms can only be new once.
			const number = Date.now();
			for ( const step of steps ) {
				await step[ isClassic ? 'classic' : 'form' ]( page, number );
				await savePost( page, isClassic );
				const rows = await requestUtils.rest( {
					path: `/e2e/v1/post-rows/${ id }`,
				} );
				results[ step.name ] = JSON.parse(
					JSON.stringify( rows ).replaceAll( ` ${ number }`, '' )
				);
			}
			return results;
		};

		const classic = await run( true );
		const form = await run( false );
		for ( const { name } of steps ) {
			expect( form[ name ], name ).toEqual( classic[ name ] );
		}
		if ( type === 'post' ) {
			expect( classic[ 'a password' ].post.post_password ).toBe(
				'harbour'
			);
			expect( form[ 'terms, some of them new' ].terms ).toEqual(
				expect.arrayContaining( [ 'Harbour', 'Boats', 'pier', 'sea' ] )
			);
		}
	} );
}
