/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/*
 * PHP changes single blocks in a post. These tests fail when the result is different from
 * the same changes in the editor.
 */

const CONTENT = `<!-- wp:heading {"textColor":"contrast"} -->
<h2 class="wp-block-heading has-contrast-color has-text-color">Plans &amp; prices</h2>
<!-- /wp:heading -->

<!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column {"width":"66%"} -->
<div class="wp-block-column" style="flex-basis:66%"><!-- wp:paragraph -->
<p>One <strong>two</strong></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:list -->
<ul class="wp-block-list"><!-- wp:list-item -->
<li>Beans</li>
<!-- /wp:list-item --></ul>
<!-- /wp:list -->

<!-- wp:heading {"textColor":"contrast"} -->
<h2 class="wp-block-heading">Someone broke this one</h2>
<!-- /wp:heading -->`;

test.describe( 'Changes to single blocks on the server', () => {
	let id;

	const run = ( requestUtils, ability, input ) => {
		const data = { where: { type: 'page', id }, ...input };
		return requestUtils.rest(
			ability === 'get'
				? { path: '/wp-abilities/v1/abilities/core/content-blocks-get/run', params: { 'input[where][type]': 'page', 'input[where][id]': id } }
				: { method: 'POST', path: `/wp-abilities/v1/abilities/core/content-${ ability }/run`, data: { input: data } }
		);
	};
	const getContent = async ( requestUtils ) => ( await requestUtils.rest( { path: `/wp/v2/pages/${ id }`, params: { context: 'edit' } } ) ).content.raw;

	test.beforeEach( async ( { requestUtils } ) => {
		( { id } = await requestUtils.createPage( { title: 'Page', content: CONTENT, status: 'publish' } ) );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPages();
	} );

	test( 'are the same as in the editor', async ( { admin, page, requestUtils } ) => {
		const { blocks } = await run( requestUtils, 'get' );
		const [ heading, columns, list, broken ] = blocks;
		const [ left, right ] = columns.innerBlocks;
		expect( broken.problems[ 0 ] ).toContain( 'invalid_markup' );

		const attributes = { content: 'New <em>plans</em>', level: 3, style: { typography: { fontSize: '2rem' } }, textColor: null };
		await run( requestUtils, 'blocks-update', {
			edits: [
				{ action: 'update', ref: heading.ref, attributes },
				{ action: 'insert', to: right.ref, blocks: [ { name: 'core/buttons', innerBlocks: [ { name: 'core/button', attributes: { text: 'Join', url: '/join' } } ] } ] },
				{ action: 'insert', to: left.innerBlocks[ 0 ].ref, position: 'before', blocks: [ { name: 'core/separator' } ] },
				{ action: 'move', ref: columns.ref, to: list.ref, position: 'after' },
				{ action: 'remove', ref: left.innerBlocks[ 0 ].ref },
				{ action: 'update', ref: broken.ref, attributes: {} },
			],
		} );
		const actual = await getContent( requestUtils );

		await admin.createNewPost();
		const { expected, areValid } = await page.evaluate(
			( [ original, changes, fromPHP ] ) => {
				// The editor logs every invalid block.
				window.console.error = window.console.warn = () => {};
				const { createBlock, parse, serialize } = window.wp.blocks;
				const { getBlocks } = window.wp.data.select( 'core/block-editor' );
				const { resetBlocks, updateBlockListSettings, updateBlockAttributes, insertBlocks, moveBlockToPosition, removeBlock, replaceBlock } = window.wp.data.dispatch( 'core/block-editor' );

				resetBlocks( parse( original ) );
				const [ title, wide, , invalid ] = getBlocks();
				const [ first, second ] = wide.innerBlocks;
				// Without this, no block accepts others before it is rendered.
				[ first, second ].forEach( ( { clientId } ) => updateBlockListSettings( clientId, {} ) );
				updateBlockAttributes( title.clientId, { ...changes, textColor: undefined } );
				insertBlocks( createBlock( 'core/buttons', {}, [ createBlock( 'core/button', { text: 'Join', url: '/join' } ) ] ), 0, second.clientId );
				insertBlocks( createBlock( 'core/separator' ), 0, first.clientId );
				moveBlockToPosition( wide.clientId, '', '', 2 );
				removeBlock( first.innerBlocks[ 0 ].clientId );
				// What the button "Attempt recovery" does.
				replaceBlock( invalid.clientId, createBlock( invalid.name, invalid.attributes, invalid.innerBlocks ) );

				const isValid = ( block ) => block.isValid && block.innerBlocks.every( isValid );
				return { expected: serialize( getBlocks() ), areValid: parse( fromPHP ).every( isValid ) };
			},
			[ CONTENT, attributes, actual ]
		);
		expect( actual ).toBe( expected );
		expect( areValid ).toBe( true );
	} );

	test( 'never overwrite what someone else did', async ( { admin, editor, page, requestUtils } ) => {
		const [ heading, , list ] = ( await run( requestUtils, 'get' ) ).blocks;
		const update = ( ref, content ) => run( requestUtils, 'blocks-update', { edits: [ { action: 'update', ref, attributes: { content } } ] } );

		await update( heading.ref, 'First' );
		await expect( update( heading.ref, 'Second' ) ).rejects.toMatchObject( { code: 'unknown_ref' } );
		// Another block is still the same.
		await update( list.innerBlocks[ 0 ].ref, 'Coffee' );
		const content = await getContent( requestUtils );
		expect( content ).toBe( CONTENT.replace( 'Plans &amp; prices', 'First' ).replace( 'Beans', 'Coffee' ) );

		await admin.editPost( id );
		await expect( editor.canvas.getByText( 'Coffee' ) ).toBeVisible();
		const [ first ] = ( await run( requestUtils, 'get' ) ).blocks;
		await expect( update( first.ref, 'Third' ) ).rejects.toMatchObject( { code: 'content_in_use' } );
		expect( await getContent( requestUtils ) ).toBe( content );
		await page.close();
	} );

	// The server of the tests shows errors of the database, and they would break the JSON.
	test( 'can wait for each other', async ( { requestUtils } ) => {
		const [ { ref } ] = ( await run( requestUtils, 'get' ) ).blocks;
		const texts = Array.from( { length: 40 }, ( _, i ) => `Text ${ i }.` );
		for ( let i = 0; i < texts.length; i += 8 ) {
			await Promise.all(
				texts
					.slice( i, i + 8 )
					.map( ( content ) => run( requestUtils, 'blocks-update', { edits: [ { action: 'insert', to: ref, position: 'after', blocks: [ { name: 'core/paragraph', attributes: { content } } ] } ] } ) )
			);
		}
		const content = await getContent( requestUtils );
		expect( texts.filter( ( text ) => ! content.includes( text ) ) ).toEqual( [] );
	} );

	test( 'do not remove each other at the same time', async ( { requestUtils } ) => {
		const [ heading, columns, list ] = ( await run( requestUtils, 'get' ) ).blocks;
		const update = ( { ref }, content ) => run( requestUtils, 'blocks-update', { edits: [ { action: 'update', ref, attributes: { content } } ] } );
		await Promise.all( [
			update( heading, 'First' ),
			update( columns.innerBlocks[ 0 ].innerBlocks[ 0 ], 'Second' ),
			update( list.innerBlocks[ 0 ], 'Third' ),
			run( requestUtils, 'update', { data: { title: 'New title' } } ),
		] );
		const expected = CONTENT.replace( 'Plans &amp; prices', 'First' ).replace( 'One <strong>two</strong>', 'Second' ).replace( 'Beans', 'Third' );
		expect( await getContent( requestUtils ) ).toBe( expected );
		expect( ( await requestUtils.rest( { path: `/wp/v2/pages/${ id }` } ) ).title.rendered ).toBe( 'New title' );

		const [ { ref } ] = ( await run( requestUtils, 'get' ) ).blocks;
		const results = await Promise.allSettled( [ update( { ref }, 'Left' ), update( { ref }, 'Right' ) ] );
		expect( results.filter( ( { status } ) => status === 'rejected' ).map( ( { reason } ) => reason.code ) ).toEqual( [ 'unknown_ref' ] );
		expect( await getContent( requestUtils ) ).toBe( expected.replace( 'First', results[ 0 ].status === 'fulfilled' ? 'Left' : 'Right' ) );
	} );

	test( 'can start with a new item that the editor accepts', async ( { admin, editor, page, requestUtils } ) => {
		const create = ( data ) =>
			requestUtils.rest( {
				method: 'POST',
				path: '/wp-abilities/v1/abilities/core/content-create/run',
				data: { input: { data: { type: 'page', title: 'From blocks', ...data } } },
			} );
		const cell = ( content ) => ( { content } );
		const blocks = [
			{ name: 'core/heading', attributes: { content: 'Plans & prices' } },
			{
				name: 'core/columns',
				innerBlocks: [
					{ name: 'core/column', attributes: { width: '66%' }, innerBlocks: [ { name: 'core/paragraph', attributes: { content: 'One <strong>two</strong>' } } ] },
					{ name: 'core/column' },
				],
			},
			{ name: 'core/table', attributes: { body: [ { cells: [ cell( 'Water' ), cell( '1 l' ) ] } ] } },
		];
		await expect( create( { blocks: [ ...blocks, { name: 'core/nope' } ] } ) ).rejects.toMatchObject( { code: 'unknown_block' } );

		const result = await create( { blocks } );
		id = result.id;
		const ref = result.blocks[ 1 ].innerBlocks[ 0 ].innerBlocks[ 0 ].ref;
		await run( requestUtils, 'blocks-update', { edits: [ { action: 'update', ref, attributes: { content: 'Three' } } ] } );

		await admin.editPost( id );
		await expect( editor.canvas.getByText( 'Three' ) ).toBeVisible();
		const [ saved, edited, areValid ] = await page.evaluate( () => {
			const all = window.wp.data.select( 'core/block-editor' ).getBlocks();
			const isValid = ( block ) => block.isValid && block.innerBlocks.every( isValid );
			return [ window.wp.data.select( 'core/editor' ).getCurrentPost().content, window.wp.blocks.serialize( all ), all.every( isValid ) ];
		} );
		expect( areValid ).toBe( true );
		expect( edited ).toBe( saved );
	} );

	test( 'can be undone, and the editor says what they were', async ( { admin, editor, page, requestUtils } ) => {
		const [ heading ] = ( await run( requestUtils, 'get' ) ).blocks;
		const { revision } = await run( requestUtils, 'blocks-update', { edits: [ { action: 'remove', ref: heading.ref } ] } );
		expect( await getContent( requestUtils ) ).not.toContain( 'prices' );
		await run( requestUtils, 'blocks-undo', { revision } );
		expect( await getContent( requestUtils ) ).toBe( CONTENT );

		await admin.editPost( id );
		await editor.openDocumentSettingsSidebar();
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		await settings.getByRole( 'tab', { name: 'Page' } ).click();
		await settings.getByRole( 'button', { name: 'Open revisions screen: 3 revisions' } ).click();
		await expect( settings.getByText( 'Removed Heading “Plans & prices”.', { exact: true } ) ).toBeVisible();
		await expect( settings.getByText( 'Undone: Removed Heading “Plans & prices”.' ) ).toBeVisible();
	} );
} );
