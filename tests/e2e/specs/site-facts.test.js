/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

// The screen is a screen of the admin app.
test.use( { extraHTTPHeaders: {} } );

const SCREEN = 'options-general.php';
const QUERY = 'page=site-facts';

const bit = ( source, data, text = 'saved text' ) =>
	`<data class="wp-bit" value="core/${ source }" ${ data }>${ text }</data>`;
const paragraph = ( content ) =>
	`<!-- wp:paragraph --><p>${ content }</p><!-- /wp:paragraph -->`;

test( 'Site facts turn a text into a value that changes everywhere', async ( {
	admin,
	editor,
	page,
	postFactory,
	siteSettings,
} ) => {
	await siteSettings.set( { site_facts: [] } );
	const post = await postFactory.create( {
		title: postFactory.uniqueTitle( 'Bits' ),
		status: 'publish',
		content: paragraph( '2031-03-20' ),
	} );
	await admin.editPost( post.id );

	// Selects the date and saves it as a fact, which knows that it is a date.
	const text = editor.canvas.getByRole( 'document', {
		name: 'Block: Paragraph',
	} );
	await text.click();
	await page.keyboard.press( 'End' );
	await page.keyboard.press( 'Shift+Home' );
	await editor.clickBlockToolbarButton( 'More' );
	await page.getByRole( 'menuitem', { name: 'Bit' } ).click();
	await page.getByRole( 'button', { name: 'New site fact' } ).click();
	await expect( page.getByRole( 'combobox', { name: 'Type' } ) ).toHaveText(
		'Date'
	);
	await page.getByRole( 'textbox', { name: 'Name' } ).fill( 'Season start' );
	await page.keyboard.press( 'Enter' );
	await expect( text.locator( '.wp-bit' ) ).toContainText( 'March 20, 2031' );
	await page
		.getByRole( 'region', { name: 'Editor top bar' } )
		.getByRole( 'button', { name: 'Save', exact: true } )
		.click();
	// It can be in front of the settings of the fact.
	await page
		.getByRole( 'button', { name: 'Dismiss this notice' } )
		.filter( { hasText: 'Post updated' } )
		.click();

	// The editor has a link to the form of the fact.
	await text.locator( '.wp-bit' ).click();
	const settings = page.waitForEvent( 'popup' );
	await page.getByRole( 'link', { name: 'Edit in settings' } ).click();
	const screen = await settings;
	const value = screen.getByLabel( 'Value', { exact: true } );
	await expect( value ).toHaveValue( '2031-03-20' );
	await expect( value ).toBeFocused();
	await value.fill( '2031-04-02' );
	// The row changes before the server has saved it.
	const saved = screen.waitForResponse(
		( response ) => response.request().method() === 'POST'
	);
	await value.press( 'Enter' );
	const row = screen.getByRole( 'row', { name: 'Season start' } );
	await expect( row ).toContainText( 'April 2, 2031' );
	await expect( row ).toContainText( '1 place' );
	await ( await saved ).finished();
	await screen.close();

	// The open editor learns it without a reload, and so does the page.
	await page.evaluate( () =>
		document.dispatchEvent( new Event( 'visibilitychange' ) )
	);
	await expect( text.locator( '.wp-bit' ) ).toContainText( 'April 2, 2031' );
	await page.goto( post.link );
	await expect(
		page.getByText( 'April 2, 2031', { exact: true } )
	).toBeVisible();
} );

test( 'Facts are added, changed and removed in place', async ( {
	admin,
	page,
	siteSettings,
} ) => {
	await siteSettings.set( { site_facts: [] } );
	await admin.visitAdminPage( SCREEN, QUERY );
	await expect( page.getByText( 'No facts yet' ) ).toBeVisible();

	// Only with the keyboard.
	await page.getByRole( 'button', { name: 'Add fact' } ).press( 'Enter' );
	const name = page.getByLabel( 'Name', { exact: true } );
	await expect( name ).toBeFocused();
	await page.keyboard.press( 'Enter' );
	await expect( name ).toBeFocused();
	await page.keyboard.type( 'Pier shop' );
	await page.keyboard.press( 'Tab' );
	await page.keyboard.type( 'www.example.com' );

	// It shows before the server has answered.
	let answer;
	const isAllowed = new Promise( ( resolve ) => ( answer = resolve ) );
	const pattern = /admin-ajax\.php|page=site-facts/;
	await page.route( pattern, async ( route ) => {
		await isAllowed;
		await route.continue();
	} );
	await page.keyboard.press( 'Enter' );
	const row = page.getByRole( 'row', { name: 'Pier shop' } );
	await expect(
		row.getByRole( 'link', { name: 'https://www.example.com' } )
	).toBeVisible();
	await expect( page.getByText( '1 fact', { exact: true } ) ).toBeVisible();
	const edit = page.getByRole( 'button', { name: 'Edit “Pier shop”' } );
	await expect( edit ).toBeDisabled();
	answer();
	await expect( edit ).toBeEnabled();
	await expect( edit ).toBeFocused();
	await page.unroute( pattern );

	// The server refuses it, so what was typed comes back with a message.
	await edit.press( 'Enter' );
	const value = page.getByLabel( 'Value', { exact: true } );
	await expect( value ).toBeFocused();
	await value.fill( 'javascript://example.com' );
	await value.press( 'Enter' );
	await expect( page.getByText( 'Enter a valid address' ) ).toBeVisible();
	await expect( value ).toHaveValue( 'javascript://example.com' );
	await value.press( 'Escape' );
	await expect( row ).toContainText( 'https://www.example.com' );

	// A new name and type.
	await edit.press( 'Enter' );
	await page.getByLabel( 'Type', { exact: true } ).selectOption( 'Text' );
	await value.fill( 'Pier 4' );
	await name.fill( 'Ticket office' );
	await name.press( 'Enter' );
	const renamed = page.getByRole( 'row', { name: 'Ticket office' } );
	await expect( renamed ).toContainText( 'Pier 4' );
	await expect( renamed ).toContainText( 'Text' );

	// Nothing uses it, so it goes away without a question.
	await page
		.getByRole( 'button', { name: 'Remove “Ticket office”' } )
		.click();
	await expect( page.getByText( 'No facts yet' ) ).toBeVisible();

	// The message stays when another screen opens, so its button works there too.
	const menu = page.getByRole( 'navigation', { name: 'Main menu' } );
	await menu.getByRole( 'link', { name: 'Reading' } ).click();
	await expect(
		page.getByRole( 'heading', { name: 'Reading', level: 1 } )
	).toBeVisible();
	await page.getByRole( 'button', { name: 'Undo' } ).click();
	await menu.getByRole( 'link', { name: 'Site Facts' } ).click();
	await expect( renamed ).toBeVisible();

	// The key is still the first one, so texts with it still work.
	await expect
		.poll( async () => ( await siteSettings.get() ).site_facts )
		.toEqual( [
			{
				key: 'pier-shop',
				label: 'Ticket office',
				type: 'string',
				value: 'Pier 4',
			},
		] );
} );

test( 'The screen says where a fact is used, also before it is removed', async ( {
	admin,
	browser,
	page,
	postFactory,
	siteSettings,
} ) => {
	await siteSettings.set( {
		site_facts: [
			{ key: 'e2e-phone', label: 'Phone', value: '555-0100' },
			{ key: 'fax', label: 'Fax', value: '555-0101' },
		],
	} );
	const title = postFactory.uniqueTitle( 'Contact' );
	const post = await postFactory.create( {
		title,
		status: 'publish',
		content: paragraph( bit( 'site-facts', 'data-key="e2e-phone"' ) ),
	} );
	await admin.visitAdminPage( SCREEN, QUERY );
	const row = page.getByRole( 'row', { name: 'Phone' } );
	await row.getByRole( 'button', { name: '1 place' } ).click();
	await expect( page.getByRole( 'link', { name: title } ) ).toBeVisible();
	await page.keyboard.press( 'Escape' );
	await expect( page.getByRole( 'link', { name: title } ) ).toBeHidden();

	const remove = page.getByRole( 'button', { name: 'Remove “Phone”' } );
	await remove.click();
	const dialog = page.getByRole( 'dialog', { name: 'Remove “Phone”?' } );
	await expect( dialog ).toContainText(
		'The text stays as it is now in 1 place'
	);
	await expect( dialog.getByRole( 'link', { name: title } ) ).toBeVisible();
	await dialog.getByRole( 'button', { name: 'Remove' } ).click();
	await expect( row ).toBeHidden();

	// The post still shows the last value, and not the text that was saved in it.
	const undo = page.getByRole( 'button', { name: 'Undo' } );
	await expect( undo ).toBeVisible();
	const site = await page.context().newPage();
	await site.goto( post.link );
	await expect( site.getByText( '555-0100', { exact: true } ) ).toBeVisible();
	await site.close();

	await undo.click();
	await expect( row ).toContainText( '1 place' );
	// Where it was, before the other one.
	await expect( page.getByRole( 'rowheader' ) ).toHaveText( [
		'Phone',
		'Fax',
	] );

	// The HTML from the server has everything.
	const { cookies } = await page.context().storageState();
	const context = await browser.newContext( {
		javaScriptEnabled: false,
		// Firefox cannot restore the local storage without JavaScript.
		storageState: { cookies, origins: [] },
	} );
	const plain = await context.newPage();
	await plain.goto( page.url() );
	await expect( plain.getByRole( 'row', { name: 'Phone' } ) ).toContainText(
		'555-0100'
	);
	await context.close();
} );

test( 'Live values work together on the page of an event', async ( {
	page,
	postFactory,
	siteSettings,
} ) => {
	const siteTitle = 'Harbour & Co';
	await siteSettings.set( {
		title: siteTitle,
		site_facts: [
			{ key: 'ferry', label: 'Ferry', value: '€14 & up' },
			{
				key: 'opening',
				label: 'Opening',
				type: 'date',
				value: '2031-03-20',
			},
			{
				key: 'shop',
				label: 'Shop',
				type: 'url',
				value: 'https://example.com/tickets',
			},
		],
	} );
	const search = postFactory.uniqueTitle( 'Story' );
	const titles = [ `${ search } A`, `${ search } B` ];
	for ( const title of titles ) {
		await postFactory.create( { title, status: 'publish' } );
	}

	const eventTitle = postFactory.uniqueTitle( 'Open evening' );
	const event = await postFactory.createPage( {
		title: eventTitle,
		status: 'publish',
		content: [
			paragraph(
				`Come on ${ bit(
					'site-facts',
					'data-key="opening" data-format="j F"'
				) }. The ferry costs ${ bit(
					'site-facts',
					'data-key="ferry"'
				) }. <a href="https://example.com/#wp-bit=core/site-facts&amp;key=shop">Get a ticket</a> for ${ bit(
					'post-data',
					'data-field="title"'
				) }.`
			),
			`<!-- wp:query ${ JSON.stringify( {
				query: {
					perPage: 2,
					postType: 'post',
					search,
					order: 'asc',
					orderBy: 'title',
					inherit: false,
				},
			} ) } --><div class="wp-block-query"><!-- wp:post-template -->${ paragraph(
				`Read ${ bit( 'post-data', 'data-field="title"' ) } next.`
			) }<!-- /wp:post-template --></div><!-- /wp:query -->`,
			paragraph(
				`© ${ bit(
					'site-data',
					'data-field="year" data-start-year="1994"'
				) } ${ bit( 'site-data', 'data-field="title"' ) }, ${ bit(
					'gone',
					'data-key="x"',
					'since the first ferry'
				) }`
			),
		].join( '\n' ),
	} );

	await page.goto( event.link );
	for ( const text of [
		`Come on 20 March. The ferry costs €14 & up. Get a ticket for ${ eventTitle }.`,
		...titles.map( ( title ) => `Read ${ title } next.` ),
		`© 1994–${ new Date().getFullYear() } ${ siteTitle }, since the first ferry`,
	] ) {
		await expect( page.getByText( text, { exact: true } ) ).toBeVisible();
	}
	await expect(
		page.getByRole( 'link', { name: 'Get a ticket' } )
	).toHaveAttribute( 'href', 'https://example.com/tickets' );
	await expect( page.locator( '.wp-bit' ) ).toHaveCount( 0 );
} );
