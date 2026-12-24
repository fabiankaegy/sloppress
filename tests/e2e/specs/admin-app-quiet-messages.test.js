/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test.use( { extraHTTPHeaders: {} } );

const getMessage = ( page ) => page.getByTestId( 'snackbar' );
/** What a screen reader reads out, without a message. */
const getStatus = ( page, text ) =>
	page.locator( '.admin-app [role="status"]' ).filter( { hasText: text } );
const getSwitch = ( page ) =>
	page.locator( 'tr' ).filter( { hasText: 'Hello Dolly' } ).getByRole( 'switch' );

test.describe( 'A result that is visible in its place has no message', () => {
	test.afterEach( ( { requestUtils } ) => requestUtils.deactivatePlugin( 'hello-dolly' ) );

	test( 'when a form says that it is saved', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'options-general.php' );
		await page.getByLabel( 'Tagline' ).fill( `Tagline ${ Date.now() }` );
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect( page.getByRole( 'button', { name: 'Saved' } ) ).toBeVisible();
		await expect( getStatus( page, 'Settings saved.' ) ).toHaveCount( 1 );
		await expect( getMessage( page ) ).toHaveCount( 0 );
	} );

	test( 'when the switch of a plugin is on', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'plugins.php', 'plugin_status=all' );
		await getSwitch( page ).click();
		await expect( getStatus( page, 'Plugin activated.' ) ).toHaveCount( 1 );
		await expect( getSwitch( page ) ).toBeChecked();
		await expect( getMessage( page ) ).toHaveCount( 0 );
	} );

	test( 'but a message that says more stays', async ( { admin, page, requestUtils } ) => {
		await requestUtils.createPost( { title: 'A post for the trash', status: 'publish' } );
		await admin.visitAdminPage( 'edit.php' );
		const row = page.locator( 'tr' ).filter( { hasText: 'A post for the trash' } ).first();
		await row.getByRole( 'button', { name: 'Actions' } ).click();
		await page.getByRole( 'menuitem', { name: /trash/i } ).click();
		await page.getByRole( 'dialog' ).getByRole( 'button', { name: 'Trash' } ).click();
		await expect( getMessage( page ).getByRole( 'button', { name: 'Undo' } ) ).toBeVisible();
	} );
} );
