/**
 * WordPress dependencies
 */
import { test, expect } from '../fixtures';

test.use( { extraHTTPHeaders: {} } );

test.describe( 'The form of a comment in the admin app', () => {
	let post;
	let comments;

	test.beforeAll( async ( { requestUtils } ) => {
		post = await requestUtils.createPost( {
			title: 'Tea',
			status: 'publish',
		} );
		comments = [];
		for ( const content of [ 'With milk?', 'Always.' ] ) {
			comments.push(
				await requestUtils.rest( {
					method: 'POST',
					path: '/wp/v2/comments',
					data: { post: post.id, content, status: 'approve' },
				} )
			);
		}
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	test( 'has everything in sections, and saves it', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const [ first, second ] = comments;
		await admin.visitAdminPage(
			'comment.php',
			`action=editcomment&c=${ second.id }`
		);
		const app = page.locator( '#wp-admin-app' );
		const getSection = ( name ) =>
			app.getByRole( 'region', { name, exact: true } );
		const save = app.getByRole( 'button', { name: 'Save' } );
		await expect( save ).toHaveAttribute( 'aria-disabled', 'true' );

		await getSection( 'Comment' )
			.getByRole( 'textbox', { name: 'Comment' } )
			.fill( 'Never.' );
		await expect( save ).toHaveAttribute( 'aria-disabled', 'false' );
		await getSection( 'Author' ).getByLabel( 'Name' ).fill( 'Ada' );
		const details = getSection( 'Details' );
		await details.getByLabel( 'Pending' ).check();
		await details.getByLabel( 'Year' ).fill( '2020' );
		await details
			.getByRole( 'combobox', { name: 'Parent comment' } )
			.selectOption( String( first.id ) );
		await expect( details ).toContainText( 'In response to' );
		await expect(
			details.getByRole( 'link', { name: 'Tea', exact: true } )
		).toBeVisible();

		await save.click();
		await expect( page ).toHaveURL( /edit-comments\.php|#comment-/ );
		const saved = await requestUtils.rest( {
			path: `/wp/v2/comments/${ second.id }`,
			params: { context: 'edit' },
		} );
		expect( saved ).toMatchObject( {
			author_name: 'Ada',
			parent: first.id,
			status: 'hold',
			content: { raw: 'Never.' },
		} );
		expect( saved.date ).toMatch( /^2020-/ );
	} );
} );
