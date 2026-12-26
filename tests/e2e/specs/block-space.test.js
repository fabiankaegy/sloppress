/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const THEME = `<?php
add_filter( 'wp_theme_json_data_theme', static fn( $data ) => $data->update_with( array(
	'version'  => 3,
	'settings' => array( 'viewport' => array(
		'narrow' => array( 'label' => 'Narrow space', 'max' => '300px', 'container' => true ),
	) ),
) ) );`;

const card = () => ( {
	name: 'core/group',
	attributes: { metadata: { name: 'Card' }, layout: { type: 'grid', columnCount: 2 } },
	innerBlocks: [ 'Picture', 'Introduction' ].map( ( content ) => ( { name: 'core/paragraph', attributes: { content } } ) ),
} );

test.describe( 'The space of a block', () => {
	test.beforeEach( async ( { muPlugin, page } ) => {
		await addPagePlugin( page, muPlugin, 'block-space', THEME );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	const getColumns = ( locator ) =>
		locator.evaluate( ( element ) => getComputedStyle( element ).gridTemplateColumns.split( ' ' ).length );

	test( 'gives the same card another look in a narrow column', async ( { admin, editor, page } ) => {
		await admin.createNewPost( { title: 'Magazine' } );
		await editor.insertBlock( card() );
		await editor.openDocumentSettingsSidebar();
		const cards = editor.canvas.locator( '[data-type="core/group"]' );
		await editor.selectBlocks( cards.first() );

		// The canvas shows the card as narrow while someone designs it.
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		await settings.getByRole( 'button', { name: /^State:/ } ).click();
		await page.getByRole( 'menuitemradio', { name: 'Narrow space' } ).click();
		await expect.poll( () => cards.first().evaluate( ( element ) => element.offsetWidth ) ).toBeLessThanOrEqual( 300 );
		await settings.getByRole( 'spinbutton', { name: 'Columns' } ).fill( '1' );
		await expect.poll( () => getColumns( cards.first() ) ).toBe( 1 );
		await editor.selectBlocks( editor.canvas.getByText( 'Introduction' ) );
		await settings.getByRole( 'switch', { name: 'Show this block' } ).click();
		await settings.getByRole( 'button', { name: 'Done' } ).click();
		await expect.poll( () => getColumns( cards.first() ) ).toBe( 2 );

		// The same card in a narrow column.
		await page.evaluate( () => {
			const { select, dispatch } = window.wp.data;
			const { createBlock, cloneBlock } = window.wp.blocks;
			const [ block ] = select( 'core/block-editor' ).getBlocks();
			dispatch( 'core/block-editor' ).insertBlocks(
				createBlock( 'core/columns', { isStackedOnMobile: false }, [
					createBlock( 'core/column', { width: '200px' }, [ cloneBlock( block ) ] ),
					createBlock( 'core/column', {}, [ createBlock( 'core/paragraph', { content: 'Next to it' } ) ] ),
				] )
			);
		} );
		await expect( cards ).toHaveCount( 2 );
		await expect.poll( () => getColumns( cards.last() ) ).toBe( 1 );
		await expect( editor.canvas.getByText( 'Introduction' ).first() ).toBeVisible();
		await expect( editor.canvas.getByText( 'Introduction' ).last() ).toBeHidden();

		const id = await editor.publishPost();
		await page.goto( `/?p=${ id }` );
		const onSite = page.locator( '.wp-block-group.is-layout-grid' );
		expect( await getColumns( onSite.first() ) ).toBe( 2 );
		expect( await getColumns( onSite.last() ) ).toBe( 1 );
		await expect( page.getByText( 'Introduction' ).first() ).toBeVisible();
		await expect( page.getByText( 'Introduction' ).last() ).toBeHidden();
	} );

	test( 'gives a title in the card another size of the theme', async ( { admin, editor, page } ) => {
		await admin.createNewPost( { title: 'Titles' } );
		await editor.insertBlock( {
			name: 'core/columns',
			attributes: { isStackedOnMobile: false, align: 'wide' },
			innerBlocks: [ '250px', '500px' ].map( ( width ) => ( {
				name: 'core/column',
				attributes: { width },
				innerBlocks: [
					{
						...card(),
						innerBlocks: [ { name: 'core/heading', attributes: { content: 'Orchid', fontSize: 'extra-large' } } ],
					},
				],
			} ) ),
		} );
		await editor.openDocumentSettingsSidebar();
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		await page.evaluate( () => {
			const { select, dispatch } = window.wp.data;
			const { getBlockName, getClientIdsWithDescendants } = select( 'core/block-editor' );
			const id = getClientIdsWithDescendants().find( ( clientId ) => getBlockName( clientId ) === 'core/heading' );
			dispatch( 'core/block-editor' ).updateBlockAttributes( select( 'core/block-editor' ).getClientIdsWithDescendants().filter( ( clientId ) => getBlockName( clientId ) === 'core/heading' ).at( -1 ), {
				style: { '@narrow': { typography: { fontSize: 'var:preset|font-size|small' } } },
			} );
			dispatch( 'core/block-editor' ).selectBlock( select( 'core/block-editor' ).getBlockRootClientId( id ) );
		} );
		await settings.getByRole( 'button', { name: /^State:/ } ).click();
		await page.getByRole( 'menuitemradio', { name: 'Narrow space' } ).click();
		await editor.selectBlocks( editor.canvas.getByText( 'Orchid' ).first() );
		await expect( settings.getByText( 'You can also hide this block there' ) ).toBeVisible();
		await settings.getByRole( 'combobox', { name: 'Font size' } ).click();
		await page.getByRole( 'option', { name: /^Small/ } ).click();

		const [ { innerBlocks } ] = await editor.getBlocks();
		expect( innerBlocks[ 0 ].innerBlocks[ 0 ].innerBlocks[ 0 ].attributes ).toMatchObject( {
			fontSize: 'extra-large',
			style: { '@narrow': { typography: { fontSize: 'var:preset|font-size|small' } } },
		} );

		const id = await editor.publishPost();
		await page.goto( `/?p=${ id }` );
		const getSize = ( title ) => title.evaluate( ( element ) => parseFloat( getComputedStyle( element ).fontSize ) );
		const titles = page.getByRole( 'heading', { name: 'Orchid' } );
		expect( await getSize( titles.first() ) ).toBeLessThan( 20 );
		expect( await getSize( titles.last() ) ).toBeGreaterThan( 30 );
	} );

	test( 'resets what is hidden, and leaves the styles of a block for its own space', async ( { admin, editor, page } ) => {
		const own = { '@narrow': { spacing: { blockGap: '8px' } } };
		await admin.createNewPost( { title: 'Card in a card' } );
		await editor.insertBlock( {
			...card(),
			innerBlocks: [
				{
					name: 'core/group',
					attributes: {
						metadata: { name: 'Facts', blockVisibility: { states: { 'core/group': { '@narrow': false } } } },
						style: own,
					},
					innerBlocks: [ { name: 'core/paragraph', attributes: { content: 'Orchid' } } ],
				},
			],
		} );
		await editor.openDocumentSettingsSidebar();
		await editor.selectBlocks( editor.canvas.locator( '[data-type="core/group"]' ).first() );
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		await settings.getByRole( 'button', { name: /^State:/ } ).click();
		await page.getByRole( 'menuitemradio', { name: 'Narrow space' } ).click();
		await settings.getByRole( 'button', { name: 'Reset “Facts” to the default look' } ).click();

		const [ { innerBlocks } ] = await editor.getBlocks();
		expect( innerBlocks[ 0 ].attributes.metadata ).toEqual( { name: 'Facts' } );
		expect( innerBlocks[ 0 ].attributes.style ).toEqual( own );
	} );

	test( 'offers a group for a card that is next to others', async ( { admin, editor, page } ) => {
		await admin.createNewPost( { title: 'Cards' } );
		await editor.insertBlock( {
			name: 'core/group',
			attributes: { layout: { type: 'grid', columnCount: 3 } },
			innerBlocks: [ card(), card(), card() ],
		} );
		await editor.openDocumentSettingsSidebar();
		await page.evaluate( () => {
			const { select, dispatch } = window.wp.data;
			dispatch( 'core/block-editor' ).selectBlock( select( 'core/block-editor' ).getBlocks()[ 0 ].innerBlocks[ 0 ].clientId );
		} );
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		await settings.getByRole( 'button', { name: /^State:/ } ).click();
		await page.getByRole( 'menuitemradio', { name: 'Narrow space' } ).click();
		await settings.getByRole( 'button', { name: 'Group', exact: true } ).click();
		await expect( settings.getByRole( 'heading', { name: 'Editing “Narrow space”' } ) ).toBeVisible();
		await expect( settings.getByText( 'This block is next to others' ) ).toBeHidden();

		const [ { innerBlocks } ] = await editor.getBlocks();
		expect( innerBlocks[ 0 ].innerBlocks[ 0 ].attributes.metadata.name ).toBe( 'Card' );
	} );
} );
