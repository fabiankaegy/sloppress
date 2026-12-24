/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test( 'Site details turn a text into a value that changes everywhere', async ( {
	admin,
	editor,
	page,
	postFactory,
	siteSettings,
} ) => {
	await siteSettings.remember( [ 'site_details' ] );
	const post = await postFactory.create( {
		title: postFactory.uniqueTitle( 'Bits' ),
		status: 'publish',
		content:
			'<!-- wp:paragraph -->\n<p>555-0100</p>\n<!-- /wp:paragraph -->',
	} );
	await admin.editPost( post.id );

	// Selects the phone number and saves it as a detail.
	const paragraph = editor.canvas.getByRole( 'document', {
		name: 'Block: Paragraph',
	} );
	await paragraph.click();
	await page.keyboard.press( 'End' );
	await page.keyboard.press( 'Shift+Home' );
	await editor.clickBlockToolbarButton( 'More' );
	await page.getByRole( 'menuitem', { name: 'Bit' } ).click();
	await page.getByRole( 'button', { name: 'New site detail' } ).click();
	await expect( page.getByRole( 'textbox', { name: 'Value' } ) ).toHaveValue(
		'555-0100'
	);
	await page.getByRole( 'textbox', { name: 'Name' } ).fill( 'Front desk' );
	await page.keyboard.press( 'Enter' );
	await expect( paragraph.locator( '.wp-bit' ) ).toContainText( '555-0100' );

	await page
		.getByRole( 'region', { name: 'Editor top bar' } )
		.getByRole( 'button', { name: 'Save', exact: true } )
		.click();
	await expect(
		page.getByRole( 'button', { name: 'Dismiss this notice' } ).filter( {
			hasText: 'Post updated',
		} )
	).toBeVisible();

	// A change in the settings changes the post.
	await admin.visitAdminPage( '/options-general.php' );
	const value = page
		.getByRole( 'row' )
		.filter( { has: page.locator( '[value="front-desk"]' ) } )
		.getByRole( 'textbox', { name: 'Value' } );
	await expect( value ).toHaveValue( '555-0100' );
	await value.fill( '555-0199' );
	await page.getByRole( 'button', { name: 'Save Changes' } ).click();
	await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();

	await page.goto( post.link );
	await expect(
		page.getByText( '555-0199', { exact: true } )
	).toBeVisible();
} );

test( 'Live values work together on the page of an event', async ( {
	page,
	postFactory,
	siteSettings,
} ) => {
	await siteSettings.set( {
		site_details: [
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
	const { title: siteTitle } = await siteSettings.get();
	const search = postFactory.uniqueTitle( 'Story' );
	const titles = [ `${ search } A`, `${ search } B` ];
	for ( const title of titles ) {
		await postFactory.create( { title, status: 'publish' } );
	}

	const bit = ( source, data, text = 'saved text' ) =>
		`<data class="wp-bit" value="core/${ source }" ${ data }>${ text }</data>`;
	const paragraph = ( content ) =>
		`<!-- wp:paragraph --><p>${ content }</p><!-- /wp:paragraph -->`;
	const eventTitle = postFactory.uniqueTitle( 'Open evening' );
	const event = await postFactory.createPage( {
		title: eventTitle,
		status: 'publish',
		content: [
			paragraph(
				`Come on ${ bit(
					'site-details',
					'data-key="opening" data-format="j F"'
				) }. The ferry costs ${ bit(
					'site-details',
					'data-key="ferry"'
				) }. <a href="https://example.com/#wp-bit=core/site-details&amp;key=shop">Get a ticket</a> for ${ bit(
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
