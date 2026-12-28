/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { McpApp } from '../utils/mcp-app';

test.use( { extraHTTPHeaders: {} } );

test.describe( 'What an app can not do without a yes in WordPress', () => {
	test( 'waits on a page, happens after the click, and the app gets the result', async ( {
		page,
		muPlugin,
		requestUtils,
	} ) => {
		const app = await McpApp.connect( { page, muPlugin, requestUtils } );
		const { id } = await requestUtils.createPost( {
			title: 'Open day in the library',
			status: 'publish',
		} );
		const ask = () =>
			app.send( 'tools/call', {
				name: 'run-tool',
				arguments: {
					name: 'core-content-delete',
					arguments: { where: { type: 'post', id }, permanent: true },
				},
			} );
		const getPost = () =>
			page.request.get( `/?rest_route=/wp/v2/posts/${ id }` );

		// The app says that it can ask the person, but it does not get this question.
		const { result } = await ask();
		expect( result.resultType ).toBe( 'complete' );
		const { text } = result.content.find( ( item ) =>
			item.text.includes( 'Nothing has happened yet' )
		);
		const [ url, run ] = text.match( /http\S+page=request&id=([0-9a-f-]+)/ );
		expect( ( await getPost() ).status() ).toBe( 200 );

		await page.goto( url );
		// The bell in the toolbar has the same question.
		const region = page.getByRole( 'region', { name: 'Request' } );
		await expect(
			region.getByText( 'Delete “Open day in the library” for good?' )
		).toBeVisible();
		await expect( region.getByText( 'nobody can bring it back' ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Delete permanently' } ).click();
		await expect.poll( async () => ( await getPost() ).status(), {
				timeout: 20_000,
			} ).toBe( 404 );

		const later = await app.send( 'tools/call', {
			name: 'run-read-only-tool',
			arguments: { name: 'core-run-get', arguments: { id: run } },
		} );
		expect( later.result.isError ).toBeUndefined();
		expect( later.result.content[ 0 ].text ).toContain( 'deleted' );
	} );
} );
