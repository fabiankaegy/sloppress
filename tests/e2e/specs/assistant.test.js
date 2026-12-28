/**
 * The assistant: a request in the panel, a streamed answer with real things in it, and what the person does with them.
 *
 * It uses the example provider, whose answers are written in advance. What the server does is in
 * `tests/phpunit/tests/ai-client/Ai_Client_Assistant_Test.php`, and who can see what in `wpRestReferencesController.php`.
 */

/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { resolve } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

// The screens are those of the admin app.
test.use( { extraHTTPHeaders: {} } );

test.describe( 'The assistant', () => {
	let shop;
	// Tests run at the same time, and the assistant searches the whole site.
	let price;

	test.beforeEach( async ( { muPlugin, page, postFactory } ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'assistant-example',
			await readFile(
				resolve(
					'tools/slopfork/assistant-example/assistant-example.php'
				),
				'utf8'
			)
		);
		price = `${ Math.floor( Math.random() * 1e8 ) + 1e8 }€`;
		shop = await postFactory.createPage( {
			title: 'The shop',
			status: 'publish',
			content: `<!-- wp:paragraph -->\n<p>The calendar costs ${ price } in the shop.</p>\n<!-- /wp:paragraph -->`,
		} );
	} );

	const getPanel = ( page ) =>
		page.getByRole( 'complementary', { name: 'Assistant' } );
	const open = async ( page ) => {
		await page.getByRole( 'menuitem', { name: 'Assistant' } ).click();
		return getPanel( page );
	};
	const getText = async ( requestUtils ) =>
		(
			await requestUtils.rest( {
				path: `/wp/v2/pages/${ shop.id }`,
				params: { context: 'edit' },
			} )
		 ).content.raw;

	test( 'suggests a change, and the person publishes it and takes it back', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await admin.visitAdminPage( 'edit.php' );
		const panel = await open( page );
		await expect( panel.getByRole( 'textbox' ) ).toBeFocused();
		await page.keyboard.type( `Change ${ price } to 32€` );
		await page.keyboard.press( 'Enter' );

		await expect(
			panel.getByRole( 'heading', { name: `Change ${ price } to 32€` } ).last()
		).toBeVisible();
		const change = panel
			.getByRole( 'article' )
			.filter( { hasText: 'Suggested' } );
		await expect( change.locator( 'del' ) ).toContainText(
			price.slice( 0, -1 )
		);
		await expect( change.locator( 'ins' ) ).toContainText( '32' );
		expect( await getText( requestUtils ) ).toContain( price );

		// The page is next to the text, as visitors see it, and the decision is only there.
		await change.getByRole( 'button', { name: 'The shop' } ).click();
		const stage = page.getByRole( 'region', { name: 'The shop' } );
		await expect(
			stage.frameLocator( 'iframe' ).getByText( `costs ${ price }` )
		).toBeInViewport();
		await expect(
			change.getByRole( 'button', { name: 'Publish' } )
		).toBeHidden();
		await stage.getByRole( 'button', { name: 'Publish' } ).click();
		await expect(
			stage.getByRole( 'button', { name: 'Undo' } )
		).toBeFocused();
		await expect(
			stage.frameLocator( 'iframe' ).getByText( 'costs 32€' )
		).toBeVisible();
		expect( await getText( requestUtils ) ).toContain( '32€' );

		await page.keyboard.press( 'Escape' );
		await expect( stage ).toBeHidden();
		const done = panel
			.getByRole( 'article' )
			.filter( { hasText: 'Published' } );
		await done.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( panel.getByText( 'Undone' ) ).toBeVisible();
		expect( await getText( requestUtils ) ).toContain( price );

		// The bar below the page does not say that it is still published.
		await panel
			.getByRole( 'article' )
			.getByRole( 'button', { name: 'The shop' } )
			.click();
		await expect( stage.getByText( 'Undone' ) ).toBeVisible();
		await expect( stage.getByText( 'Published' ) ).toHaveCount( 0 );
	} );

	test( 'puts words into the post that is open, and not over other ones', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await admin.editPost( shop.id );
		const text = editor.canvas.getByRole( 'document', {
			name: 'Block: Paragraph',
		} );
		const panel = await open( page );
		await panel.getByRole( 'textbox' ).fill( `Change ${ price } to 32€` );
		await page.keyboard.press( 'Enter' );
		const use = panel.getByRole( 'button', { name: 'Use this' } );
		await use.click();
		await expect( text ).toHaveText( 'The calendar costs 32€ in the shop.' );
		await expect( panel.getByText( 'In the post, not saved' ) ).toBeVisible();
		expect( await getText( requestUtils ) ).toContain( price );

		// One step for undo.
		await panel.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( text ).toHaveText(
			`The calendar costs ${ price } in the shop.`
		);

		// Saving other words is no decision about the suggestion.
		await text.click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' Really.' );
		await expect( use ).toBeHidden();
		await expect(
			panel.getByRole( 'link', { name: 'Review' } )
		).toBeVisible();
		await page.keyboard.press( 'ControlOrMeta+Z' );
		await use.click();
		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			panel.getByRole( 'article' ).filter( { hasText: 'Published' } )
		).toBeVisible();
		expect( await getText( requestUtils ) ).toContain( '32€' );
	} );

	test( 'goes on with ticked pages, after a question', async ( {
		admin,
		page,
		postFactory,
	} ) => {
		await postFactory.createPage( {
			title: 'Our boat',
			status: 'publish',
			content:
				'<!-- wp:image -->\n<figure class="wp-block-image"><img src="/boat.jpg" alt=""/></figure>\n<!-- /wp:image -->',
		} );
		await admin.visitAdminPage( 'edit.php' );
		const panel = await open( page );
		await panel
			.getByRole( 'list', { name: 'Suggestions' } )
			.getByRole( 'button', { name: 'Which images have no' } )
			.click();
		await expect(
			panel.getByRole( 'checkbox', { name: 'Our boat' } )
		).toBeChecked();
		await panel.getByRole( 'button', { name: /^Go on with/ } ).click();
		await panel.getByRole( 'button', { name: 'Short and plain' } ).click();
		await expect(
			panel.getByRole( 'heading', { name: 'Go on with 1 of 1 page' } )
		).toBeVisible();
		await expect(
			panel.getByRole( 'checkbox', { name: 'Our boat' } )
		).toBeDisabled();
		await expect(
			panel.getByText( 'Picture for “Our boat”' )
		).toBeVisible();
		await expect(
			panel.getByRole( 'button', { name: 'Publish' } )
		).toBeVisible();
	} );

	test( 'stays on the next screen, and gives the focus back', async ( {
		admin,
		page,
		postFactory,
	} ) => {
		await postFactory.create( { title: 'News', status: 'publish' } );
		await admin.visitAdminPage( 'edit.php' );
		const panel = await open( page );
		await panel
			.getByRole( 'list', { name: 'Suggestions' } )
			.getByRole( 'button', { name: 'What did I publish last?' } )
			.click();
		await expect( panel.getByText( 'The newest post is this' ) ).toBeVisible();

		// Another screen of the app, and then a new page.
		await page
			.getByRole( 'navigation', { name: 'Main menu' } )
			.getByRole( 'link', { name: 'Comments' } )
			.click();
		await expect(
			page.getByRole( 'heading', { name: 'Comments', level: 1 } )
		).toBeVisible();
		await expect( panel.getByText( 'The newest post is this' ) ).toBeVisible();
		await page.reload();
		await expect( panel.getByText( 'The newest post is this' ) ).toBeVisible();

		await panel.getByRole( 'textbox' ).press( 'Escape' );
		await expect( panel ).toBeHidden();
		await expect(
			page.getByRole( 'menuitem', { name: 'Assistant' } )
		).toBeFocused();
	} );

	test( 'is there once after a screen with a classic form', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'profile.php' );
		const panel = await open( page );
		await panel.getByRole( 'textbox' ).fill( 'Not sent yet' );
		await page.getByRole( 'link', { name: 'Media', exact: true } ).click();
		await expect(
			page.getByRole( 'heading', { name: 'Media', level: 1 } )
		).toBeVisible();
		await expect( page.locator( '#wp-assistant' ) ).toHaveCount( 1 );
		await expect( panel.getByRole( 'textbox' ) ).toHaveValue(
			'Not sent yet'
		);
	} );

	test( 'loads nothing before somebody opens it', async ( {
		admin,
		page,
	} ) => {
		const files = [];
		page.on( 'request', ( request ) => files.push( request.url() ) );
		await admin.visitAdminPage( 'edit.php' );
		await page.waitForLoadState( 'networkidle' );
		const isOwn = ( url ) => url.includes( 'admin-app-assistant' );
		expect( files.filter( isOwn ) ).toEqual( [] );
		await open( page );
		await expect.poll( () => files.filter( isOwn ).length ).toBe( 2 );
	} );

	test( 'opens with a finger, and closes the menu that it is in', async ( {
		browser,
		page,
	} ) => {
		const context = await browser.newContext( {
			storageState: await page.context().storageState(),
			viewport: { width: 440, height: 860 },
			hasTouch: true,
			isMobile: true,
			baseURL: test.info().project.use.baseURL,
		} );
		const phone = await context.newPage();
		await phone.goto( '/wp-admin/edit.php' );
		const more = phone.getByRole( 'menuitem', { name: 'More' } );
		await more.tap();
		await phone.getByRole( 'menuitem', { name: 'Assistant' } ).tap();
		const field = getPanel( phone ).getByRole( 'textbox' );
		await expect( field ).toBeFocused();
		await expect( more ).toHaveAttribute( 'aria-expanded', 'false' );
		// Nothing is on top of it.
		await field.tap();
		await context.close();
	} );

	test( 'covers the screen on a phone', async ( { admin, page } ) => {
		await page.setViewportSize( { width: 360, height: 740 } );
		await admin.visitAdminPage( 'edit.php' );
		await page.getByRole( 'menuitem', { name: 'More' } ).click();
		const panel = await open( page );
		await panel.getByRole( 'textbox' ).fill( `Change ${ price } to 32€` );
		await page.keyboard.press( 'Enter' );
		await expect(
			panel.getByRole( 'button', { name: 'Publish' } )
		).toBeVisible();
		expect( ( await panel.boundingBox() ).width ).toBe( 360 );
		expect(
			await page.evaluate(
				() =>
					Array.from(
						document.querySelectorAll( '#wp-assistant *' )
					).filter(
						( element ) =>
							! element.closest( '.assistant__preview' ) &&
							element.getBoundingClientRect().right > 361
					).length
			)
		).toBe( 0 );
	} );

	test( 'gets a question from the command palette', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'edit.php' );
		await page.keyboard.press( 'ControlOrMeta+k' );
		const text = `Change ${ price } to 8${ price }`;
		await page.getByRole( 'combobox' ).fill( text );
		await page.getByRole( 'option', { name: `Ask: “${ text }”` } ).click();
		await expect( page.getByRole( 'combobox' ) ).toHaveCount( 0 );
		const panel = getPanel( page );
		await expect(
			panel.getByRole( 'heading', { name: text } )
		).toBeVisible();
		await expect(
			panel.getByRole( 'button', { name: 'Publish' } )
		).toBeVisible();

		// The next one is another request.
		await page.keyboard.press( 'ControlOrMeta+k' );
		await page.getByRole( 'combobox' ).fill( 'What did I publish last?' );
		await page
			.getByRole( 'option', { name: 'Ask: “What did I publish last?”' } )
			.click();
		await expect(
			panel.getByRole( 'heading', { name: 'What did I publish last?' } )
		).toBeVisible();
		await expect(
			panel.getByRole( 'heading', { name: text } )
		).toHaveCount( 0 );
	} );

	test( 'opens its page from the profile', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php' );
		const panel = await open( page );
		await panel.getByRole( 'textbox' ).fill( 'What did I publish last?' );
		await page.keyboard.press( 'Enter' );
		await expect(
			panel.getByRole( 'heading', { name: 'What did I publish last?' } )
		).toBeVisible();
		// It has an address on the server only after the first answer.
		await expect(
			panel.getByRole( 'textbox', { name: 'Answer, or ask' } )
		).toBeVisible();
		await panel.getByRole( 'button', { name: 'Close' } ).click();

		// Nothing has loaded the panel on this page yet.
		await admin.visitAdminPage( 'profile.php' );
		await page
			.getByRole( 'link', { name: /^Requests to the assistant: / } )
			.click();
		await expect(
			page.getByRole( 'heading', { name: 'Assistant', level: 1 } )
		).toBeVisible();
		await expect(
			panel.getByRole( 'heading', { name: 'What did I publish last?' } )
		).toBeVisible();
	} );

	test( 'has a page with all requests', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php' );
		const panel = await open( page );
		const name = `Change ${ price } to 7${ price }`;
		await panel.getByRole( 'textbox' ).fill( name );
		await page.keyboard.press( 'Enter' );
		await expect(
			panel.getByRole( 'button', { name: 'Publish' } )
		).toBeVisible();

		await panel.getByRole( 'link', { name: 'Open as a page' } ).click();
		await expect(
			page.getByRole( 'heading', { name: 'Assistant', level: 1 } )
		).toBeVisible();
		// The same text, in its large size.
		await expect(
			panel.getByRole( 'button', { name: 'Publish' } )
		).toBeVisible();
		await expect( panel.getByRole( 'textbox' ) ).toBeFocused();
		await page.reload();
		const list = page.getByRole( 'grid' );
		const row = list.getByRole( 'row' ).filter( { hasText: name } );
		await row.getByRole( 'button', { name } ).first().click();
		await expect(
			panel.getByRole( 'button', { name: 'Publish' } )
		).toBeVisible();

		await expect( row ).toContainText( '1 to decide' );
		await panel.getByRole( 'button', { name: 'Leave it' } ).click();
		await expect( row ).not.toContainText( 'to decide' );

		const downloading = page.waitForEvent( 'download' );
		await page
			.getByRole( 'button', { name: 'Options', exact: true } )
			.click();
		await page.getByRole( 'menuitem', { name: 'Download all' } ).click();
		const file = await ( await downloading ).path();
		expect( await readFile( file, 'utf8' ) ).toContain( name );

		await row.getByRole( 'button', { name: 'Actions' } ).click();
		await page.getByRole( 'menuitem', { name: 'Delete' } ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Delete' } )
			.click();
		await expect( row ).toHaveCount( 0 );
		await page.reload();
		await expect(
			page.getByRole( 'heading', { name: 'Assistant', level: 1 } )
		).toBeVisible();
		await expect( row ).toHaveCount( 0 );
	} );
} );

test( 'The page with all requests works without an AI', async ( {
	admin,
	page,
} ) => {
	await admin.visitAdminPage( 'admin.php', 'page=assistant' );
	const panel = page.getByRole( 'complementary', { name: 'Assistant' } );
	await expect( panel.getByText( 'No AI is connected' ) ).toBeVisible();
	await expect( panel.getByRole( 'textbox' ) ).toHaveCount( 0 );
	// It belongs to this page only.
	await page.getByRole( 'link', { name: 'Media', exact: true } ).click();
	await expect(
		page.getByRole( 'heading', { name: 'Media', level: 1 } )
	).toBeVisible();
	await expect( panel ).toBeHidden();
} );

test( 'The assistant does not show without an AI', async ( {
	admin,
	page,
} ) => {
	await admin.visitAdminPage( 'edit.php' );
	await expect(
		page.getByRole( 'menuitem', { name: 'Assistant' } )
	).toHaveCount( 0 );
} );
