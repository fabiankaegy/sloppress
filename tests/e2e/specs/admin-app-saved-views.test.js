/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { markPage } from '../utils/admin-app';

test.use( { extraHTTPHeaders: {} } );

const getSentence = ( page ) =>
	page.getByRole( 'group', { name: 'What this list shows' } );

const visit = ( admin, query = '' ) =>
	admin.visitAdminPage( 'edit.php', `posts_list=app${ query }` );

/** Creates posts, because a short list has no filters. */
const fillList = async ( postFactory ) => {
	const name = postFactory.uniqueTitle( 'Saved view' );
	for ( let i = 0; i < 10; i++ ) {
		await postFactory.create( {
			title: `${ name } ${ i }`,
			status: 'draft',
		} );
	}
	await postFactory.create( { title: `${ name } here`, status: 'publish' } );
	return name;
};

const chooseStatus = async ( page, status ) => {
	await page
		.getByRole( 'button', { name: 'Status', exact: true } )
		.first()
		.click();
	await page.getByRole( 'option', { name: status, exact: true } ).click();
	await page.keyboard.press( 'Escape' );
};

test.describe( 'Saved views', () => {
	// WordPress remembers what someone changed in a list.
	test.beforeEach( ( { requestUtils } ) => requestUtils.resetPreferences() );

	test( 'says in a sentence what the list shows', async ( {
		admin,
		page,
		postFactory,
	} ) => {
		await fillList( postFactory );
		await visit( admin );
		const sentence = getSentence( page );
		await expect( sentence ).toHaveText( 'All posts. Newest first.' );

		await chooseStatus( page, 'Draft' );
		await expect( sentence ).toHaveText(
			'Posts that are drafts. Newest first.'
		);
		// It was a button outside of the sentence before.
		const phrase = sentence.getByRole( 'button', {
			name: 'that are drafts',
		} );
		await expect( phrase ).toBeFocused();

		await sentence.getByRole( 'button', { name: 'Newest first' } ).click();
		await page
			.getByRole( 'menuitemradio', { name: 'A to Z', exact: true } )
			.click();
		await expect( sentence ).toHaveText( 'Posts that are drafts. A to Z.' );

		await page
			.getByRole( 'button', { name: 'Reset', exact: true } )
			.click();
		await expect( sentence ).toHaveText( 'All posts. A to Z.' );

		// A tab of WordPress says what it shows too, but nobody can change that there.
		await page.getByRole( 'link', { name: /^Drafts/ } ).click();
		await expect( sentence ).toContainText( 'Posts that are drafts.' );
		await expect( phrase ).toHaveCount( 0 );
	} );

	test( 'keeps a view as a tab', async ( { admin, page, postFactory } ) => {
		const name = await fillList( postFactory );
		await visit( admin );
		await markPage( page );
		await chooseStatus( page, 'Published' );
		await page.getByRole( 'button', { name: 'Save as view' } ).click();
		await page.getByRole( 'textbox', { name: 'Name' } ).fill( name );
		await page.keyboard.press( 'Enter' );

		const tabs = page.getByRole( 'navigation', {
			name: 'Filter posts list',
		} );
		const tab = tabs.getByRole( 'link', { name } );
		await expect( tab ).toHaveAttribute( 'aria-current', 'page' );
		await expect( tab ).toBeFocused();
		await expect( page ).toHaveURL( /view=saved-\d+/ );
		const url = page.url();
		await expect( getSentence( page ) ).toContainText(
			'Posts that are published.'
		);

		// The first tab has everything again.
		await tabs.getByRole( 'link', { name: /^All/ } ).click();
		await expect( getSentence( page ) ).toContainText( 'All posts.' );

		// A change is only for this person until they save it.
		await tab.click();
		await getSentence( page )
			.getByRole( 'button', { name: 'Newest first' } )
			.click();
		await page
			.getByRole( 'menuitemradio', { name: 'Oldest first' } )
			.click();
		await page.getByRole( 'button', { name: 'Undo changes' } ).click();
		await expect( getSentence( page ) ).toContainText( 'Newest first.' );

		await page
			.getByRole( 'button', { name: 'Options of this view' } )
			.click();
		await page.getByRole( 'menuitem', { name: 'Move to trash' } ).click();
		await expect( tab ).toHaveCount( 0 );
		await page
			.locator( '.components-snackbar' )
			.getByRole( 'button', { name: 'Undo' } )
			.click();
		await expect( tab ).toHaveAttribute( 'aria-current', 'page' );

		// A link to a view that is gone must not show all posts.
		await page
			.getByRole( 'button', { name: 'Options of this view' } )
			.click();
		await page.getByRole( 'menuitem', { name: 'Move to trash' } ).click();
		await expect( tab ).toHaveCount( 0 );
		await page.goto( url );
		await expect(
			page.getByRole( 'heading', { name: 'This saved view is not here' } )
		).toBeVisible();
	} );

	test( 'closes when one of its conditions is gone', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const name = await fillList( postFactory );
		const category = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/categories',
			data: { name },
		} );
		await postFactory.create( {
			title: `${ name } tea`,
			status: 'draft',
			categories: [ category.id ],
		} );
		await visit( admin );
		await page.getByRole( 'button', { name: 'Add filter' } ).click();
		await page.getByRole( 'menuitem', { name: 'Categories' } ).click();
		await page.getByRole( 'option', { name } ).click();
		await page.keyboard.press( 'Escape' );
		await page.getByRole( 'button', { name: 'Save as view' } ).click();
		await page.getByRole( 'textbox', { name: 'Name' } ).fill( name );
		await page.keyboard.press( 'Enter' );
		await expect( page ).toHaveURL( /view=saved-\d+/ );

		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/categories/${ category.id }`,
			params: { force: true },
		} );
		await page.reload();
		await expect(
			page.getByRole( 'heading', { name: 'This view is closed' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'table' ).getByRole( 'link' )
		).toHaveCount( 0 );

		await page
			.getByRole( 'button', { name: 'Remove this condition' } )
			.click();
		await expect(
			page.getByRole( 'link', { name: `${ name } tea` } )
		).toBeVisible();

		// The change is only for this person until they save it.
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await page
			.getByRole( 'button', { name: 'Options of this view' } )
			.click();
		await page.getByRole( 'menuitem', { name: 'Move to trash' } ).click();
		await expect( page ).not.toHaveURL( /view=saved/ );
	} );
} );
