/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const asset = ( name ) =>
	readFile( join( __dirname, '../assets', name ), 'utf8' );

test.describe( 'Plugins in the editor header', () => {
	test( 'should show toggles and badges on large screens and on phones', async ( {
		admin,
		editor,
		muPlugin,
		page,
	} ) => {
		await muPlugin.write(
			'editor-header-tools.php',
			await asset( 'editor-header-tools.php' )
		);
		await page.setViewportSize( { width: 1440, height: 900 } );
		await admin.createNewPost( { title: 'Harbour' } );
		await editor.openDocumentSettingsSidebar();
		const topBar = page.getByRole( 'region', { name: 'Editor top bar' } );
		const settings = page.getByRole( 'region', {
			name: 'Editor settings',
		} );
		const toggle = topBar.getByRole( 'button', { name: 'Reading length' } );

		await expect( toggle ).toHaveAttribute( 'aria-pressed', 'false' );
		await expect( topBar.getByText( 'Short read' ) ).toBeHidden();
		await toggle.click();
		await expect( toggle ).toHaveAttribute( 'aria-pressed', 'true' );
		await expect( topBar.getByText( 'Short read' ) ).toBeVisible();
		await expect( settings.getByText( 'Short read' ) ).toBeVisible();

		await page.setViewportSize( { width: 390, height: 800 } );
		await expect( toggle ).toBeHidden();
		await editor.openDocumentSettingsSidebar();
		await expect( settings.getByText( 'Short read' ) ).toBeVisible();
		await settings
			.getByRole( 'button', { name: 'Close Settings' } )
			.click();
		const options = topBar.getByRole( 'button', { name: 'Options' } );
		const item = page.getByRole( 'menuitemcheckbox', {
			name: 'Reading length',
		} );
		await options.click();
		await expect( item ).toBeChecked();
		await item.click();
		await options.click();
		await expect( item ).not.toBeChecked();
	} );

	test( 'should let a plugin open revisions and describe the shown one', async ( {
		admin,
		editor,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		await muPlugin.write(
			'revision-summary.php',
			await asset( 'revision-summary.php' )
		);
		const { id } = await requestUtils.createPost( {
			title: 'Harbour',
			status: 'draft',
		} );
		for ( const content of [ 'One two', 'One two three' ] ) {
			await requestUtils.rest( {
				method: 'POST',
				path: `/wp/v2/posts/${ id }`,
				data: { content },
			} );
		}
		const revisions = await requestUtils.rest( {
			path: `/wp/v2/posts/${ id }/revisions`,
		} );

		await admin.editPost( id );
		await editor.openDocumentSettingsSidebar();
		const open = page.getByRole( 'button', { name: 'What changed?' } );
		const settings = page.getByRole( 'region', {
			name: 'Editor settings',
		} );
		await open.click();
		await expect(
			settings.getByText( 'This version has 3 words.' )
		).toBeVisible();

		await page.evaluate(
			( revisionId ) =>
				window.wp.data
					.dispatch( 'core/editor' )
					.openRevisions( revisionId ),
			revisions[ 1 ].id
		);
		await expect(
			settings.getByText( 'This version has 2 words.' )
		).toBeVisible();

		await page.evaluate( () =>
			window.wp.data.dispatch( 'core/editor' ).closeRevisions()
		);
		await expect( open ).toBeVisible();
	} );
} );
