/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const THEME = `<?php
add_filter( 'wp_theme_json_data_theme', static fn( $data ) => $data->update_with( array(
	'version'  => 3,
	'settings' => array(
		'viewport' => array( 'mobile' => '480px', 'tablet' => '1024px' ),
		'layout'   => array( 'stackAt' => '@mobile' ),
	),
) ) );`;

test.describe( 'Stack at', () => {
	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	test( 'puts columns below each other at the size of the block or the theme', async ( { admin, editor, muPlugin, page } ) => {
		await addPagePlugin( page, muPlugin, 'stack-at', THEME );
		await admin.createNewPost( { title: 'Columns' } );
		const columns = {
			name: 'core/columns',
			attributes: { align: 'wide' },
			innerBlocks: [ '70%', '30%' ].map( ( width ) => ( {
				name: 'core/column',
				attributes: { width },
				innerBlocks: [ { name: 'core/paragraph', attributes: { content: width } } ],
			} ) ),
		};
		await editor.insertBlock( columns );
		await editor.insertBlock( columns );
		await editor.openDocumentSettingsSidebar();
		await editor.selectBlocks( editor.canvas.locator( '[data-type="core/columns"]' ).first() );
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		const size = settings.getByRole( 'combobox', { name: 'Stack at' } );
		await expect( size ).toHaveText( 'Default (Mobile)' );
		await size.click();
		await expect( page.getByRole( 'option' ) ).toHaveText( [ 'Default (Mobile)', 'Mobile (up to 480 px)', 'Tablet (up to 1024 px)' ] );
		await page.getByRole( 'option', { name: 'Tablet' } ).click();

		const isStacked = ( blocks ) =>
			blocks.evaluateAll( ( elements ) =>
				elements.map( ( { children: [ one, two ] } ) => two.offsetTop > one.offsetTop )
			);
		const inEditor = editor.canvas.locator( '[data-type="core/columns"]' );
		for ( const [ name, expected ] of [ [ 'Tablet', [ true, false ] ], [ 'Mobile', [ true, true ] ] ] ) {
			await page.getByRole( 'button', { name: 'View', exact: true } ).click();
			await page.getByRole( 'menuitemradio', { name } ).click();
			await page.keyboard.press( 'Escape' );
			await expect.poll( () => isStacked( inEditor ) ).toEqual( expected );
		}

		const id = await editor.publishPost();
		await page.goto( `/?p=${ id }` );
		const onSite = page.locator( '.wp-block-columns' );
		for ( const [ width, expected ] of [ [ 1200, [ false, false ] ], [ 1000, [ true, false ] ], [ 700, [ true, false ] ], [ 400, [ true, true ] ] ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await expect.poll( () => isStacked( onSite ), { message: `${ width }px` } ).toEqual( expected );
		}
	} );

	test( 'gives a column another width at a size, also where the others are below each other', async ( { admin, editor, page } ) => {
		await admin.createNewPost( { title: 'Widths' } );
		await editor.insertBlock( {
			name: 'core/columns',
			attributes: { align: 'wide' },
			innerBlocks: [ '70%', '30%' ].map( ( width ) => ( { name: 'core/column', attributes: { width }, innerBlocks: [ { name: 'core/paragraph', attributes: { content: width } } ] } ) ),
		} );
		await editor.openDocumentSettingsSidebar();
		await page.getByRole( 'button', { name: 'View', exact: true } ).click();
		await page.getByRole( 'menuitemcheckbox', { name: 'Responsive styles' } ).click();
		await page.getByRole( 'menuitemradio', { name: 'Mobile' } ).click();
		await page.keyboard.press( 'Escape' );
		// Whether they are in one line, and how much of both the first one has.
		const getPlaces = ( columns ) =>
			columns.evaluateAll( ( [ one, two ] ) => [
				one.offsetTop === two.offsetTop,
				Math.round( ( 10 * one.offsetWidth ) / ( one.offsetWidth + two.offsetWidth ) ),
			] );
		for ( const index of [ 0, 1 ] ) {
			await page.evaluate( ( i ) => {
				const { select, dispatch } = window.wp.data;
				dispatch( 'core/block-editor' ).selectBlock( select( 'core/block-editor' ).getBlocks()[ 0 ].innerBlocks[ i ].clientId );
			}, index );
			const width = page.getByRole( 'region', { name: 'Editor settings' } ).getByRole( 'spinbutton', { name: 'Width', exact: true } );
			await width.fill( '50' );
			await width.press( 'Enter' );
		}
		await expect.poll( () => getPlaces( editor.canvas.locator( '[data-type="core/column"]' ) ) ).toEqual( [ true, 5 ] );

		const id = await editor.publishPost();
		await page.goto( `/?p=${ id }` );
		for ( const [ size, expected ] of [ [ 1200, [ true, 7 ] ], [ 600, [ false, 5 ] ], [ 400, [ true, 5 ] ] ] ) {
			await page.setViewportSize( { width: size, height: 900 } );
			await expect.poll( () => getPlaces( page.locator( '.wp-block-column' ) ), { message: `${ size }px` } ).toEqual( expected );
		}
	} );
} );
