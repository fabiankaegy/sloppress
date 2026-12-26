/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { McpApp } from '../utils/mcp-app';

/*
 * The preview of a draft in a chat app. The app of these tests works as the protocol says, and an agent is not needed:
 * the tests do what it would do.
 */

const paragraph = ( content ) => ( {
	name: 'core/paragraph',
	attributes: { content },
} );
const heading = ( content ) => ( {
	name: 'core/heading',
	attributes: { content },
} );

async function createDraft( app, title = 'Iced coffee' ) {
	const { id } = await app.call( 'core-content-create', {
		data: {
			type: 'post',
			title,
			status: 'draft',
			blocks: [
				heading( 'Ingredients' ),
				paragraph( 'Coffee and ice.' ),
				paragraph( 'Milk.' ),
			],
		},
	} );
	return { type: 'post', id };
}

/** Changes the blocks as an agent does. `getEdits` gets the references of the blocks. */
async function edit( app, where, getEdits ) {
	const { blocks } = await app.call( 'core-content-blocks-get', { where } );
	return app.call( 'core-content-blocks-update', {
		where,
		edits: getEdits( blocks.map( ( { ref } ) => ref ) ),
	} );
}

test.describe( 'The preview of a content item in a chat app', () => {
	test( 'shows a draft, passes on what should be different, marks it and publishes', async ( {
		page,
		muPlugin,
		requestUtils,
	} ) => {
		const app = await McpApp.connect( { page, muPlugin, requestUtils } );
		const where = await createDraft( app );

		const first = await app.show( 'core-content-preview', { where } );
		const text = first
			.locator( 'iframe' )
			.contentFrame()
			.getByText( 'Coffee and ice.' );
		await expect( text ).toBeVisible();
		await expect( first.locator( '.status' ) ).toHaveText( 'Draft' );
		await expect( first.locator( '.changes' ) ).toBeHidden();

		await text.click();
		const request = first.getByRole( 'textbox', {
			name: 'What should be different about this Paragraph?',
		} );
		await expect(
			first.getByRole( 'button', { name: 'Send' } )
		).toBeDisabled();
		await request.fill( 'Say how much ice' );
		await request.press( 'Enter' );
		await expect(
			first.getByText( 'Sent', { exact: true } )
		).toBeVisible();
		expect( app.messages ).toHaveLength( 1 );
		expect( app.messages[ 0 ] ).toMatch(
			/^Say how much ice \(.+ Paragraph “Coffee and ice\.” \(ref .+\) in “Iced coffee”\.\)$/
		);

		await edit( app, where, ( refs ) => [
			{
				action: 'update',
				ref: refs[ 1 ],
				attributes: { content: 'Coffee and 100 g ice.' },
			},
			{ action: 'remove', ref: refs[ 2 ] },
		] );

		// What someone saw before can not be published anymore, because it is not what is there.
		await first.getByRole( 'button', { name: 'Publish' } ).click();
		await expect(
			first.getByText(
				'It changed after this preview. Nothing was published.'
			)
		).toBeVisible();

		const second = await app.show( 'core-content-preview', { where } );
		await expect( second.getByText( '1 of 2 changes' ) ).toBeVisible();
		await expect(
			second.getByText( 'Before: Coffee and ice.' )
		).toBeVisible();
		await expect(
			second
				.locator( 'iframe' )
				.contentFrame()
				.locator( '[data-wp-change="changed"]' )
		).toHaveText( 'Coffee and 100 g ice.' );
		await second.getByRole( 'button', { name: 'Next change' } ).click();
		await expect(
			second.getByText( 'Removed', { exact: true } )
		).toBeVisible();

		await second.getByRole( 'button', { name: 'Publish' } ).click();
		await expect( second.locator( '.status' ) ).toHaveText( 'Published' );
		await expect(
			second.getByRole( 'button', { name: 'View' } )
		).toBeFocused();
		await expect.poll( () => app.context.length ).toBe( 1 );
		expect(
			(
				await requestUtils.rest( {
					path: `/wp/v2/posts/${ where.id }`,
				} )
			).status
		).toBe( 'publish' );
		await second.getByRole( 'button', { name: 'View' } ).click();
		await expect.poll( () => app.links.length ).toBe( 1 );
	} );

	test( 'lets a contributor submit their post for review, and not publish it', async ( {
		page,
		muPlugin,
		requestUtils,
		userFactory,
	} ) => {
		const app = await McpApp.connect(
			{ page, muPlugin, requestUtils },
			await userFactory.create( { roles: [ 'contributor' ] } )
		);
		const where = await createDraft( app, 'From a contributor' );
		const view = await app.show( 'core-content-preview', { where } );
		await expect(
			view.getByRole( 'button', { name: 'Publish' } )
		).toBeHidden();
		await view.getByRole( 'button', { name: 'Submit for review' } ).click();
		await expect( view.locator( '.status' ) ).toHaveText( 'Pending' );
		expect(
			(
				await requestUtils.rest( {
					path: `/wp/v2/posts/${ where.id }`,
				} )
			).status
		).toBe( 'pending' );
	} );

	test( 'fits on a phone, also in the dark', async ( {
		page,
		muPlugin,
		requestUtils,
	} ) => {
		await page.setViewportSize( { width: 360, height: 740 } );
		const app = await McpApp.connect( { page, muPlugin, requestUtils } );
		const where = await createDraft(
			app,
			'A title that is much longer than what a phone has room for in one line'
		);
		const view = await app.show(
			'core-content-preview',
			{ where },
			{ theme: 'dark' }
		);
		await expect(
			view
				.locator( 'iframe' )
				.contentFrame()
				.getByText( 'Coffee and ice.' )
		).toBeVisible();
		await expect(
			view.getByRole( 'button', { name: 'Publish' } )
		).toBeInViewport();
		await expect(
			view.getByRole( 'button', { name: 'Phone' } )
		).toHaveAttribute( 'aria-pressed', 'true' );
		expect(
			await view
				.locator( 'html' )
				.evaluate( ( html ) => html.scrollWidth - html.clientWidth )
		).toBe( 0 );
	} );

	test( 'is not there for an app without views, and the text has the links', async ( {
		page,
		muPlugin,
		requestUtils,
	} ) => {
		const app = await McpApp.connect( { page, muPlugin, requestUtils } );
		const { tools } = ( await app.send( 'tools/list', {}, {} ) ).result;
		expect(
			tools.filter( ( { name } ) => /preview|approve/.test( name ) )
		).toEqual( [] );
		const where = await createDraft( app );
		const { result } = await app.send(
			'tools/call',
			{
				name: 'run-read-only-tool',
				arguments: {
					name: 'core-content-preview',
					arguments: { where },
				},
			},
			{}
		);
		expect( JSON.parse( result.content[ 0 ].text ).previewUrl ).toContain(
			'preview=true'
		);
		const refused = await app.send(
			'tools/call',
			{
				name: 'core-content-approve',
				arguments: { where, approval: '1.x' },
			},
			{}
		);
		expect( refused.error.message ).toContain( 'Unknown tool' );
	} );
} );
