/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { GENERAL_SETTINGS } from '../utils/locks';

/*
 * Agents build content from what these abilities return. This test fails when they
 * describe the blocks differently than the editor.
 */

// The editor only has these on the Widgets screen.
const WIDGET_BLOCKS = [ 'core/legacy-widget', 'core/widget-group' ];

// Turns the input into a query, such as `input[where][names][0]=core/list`.
const toQuery = ( value, name = 'input' ) =>
	typeof value === 'object' ? Object.entries( value ).flatMap( ( [ key, member ] ) => toQuery( member, `${ name }[${ key }]` ) ) : [ [ name, value ] ];

test.describe( 'Block catalog on the server', () => {
	let run;

	test.beforeEach( ( { requestUtils } ) => {
		run = ( ability, input = {} ) =>
			requestUtils.rest( { path: `/wp-abilities/v1/abilities/core/${ ability }/run`, params: Object.fromEntries( toQuery( input ) ) } );
	} );

	test( 'describes the blocks like the editor', async ( { admin, page } ) => {
		await admin.createNewPost();
		const expected = await page.evaluate( () => {
			const { createBlock, getBlockTypes, hasBlockSupport, serialize } = window.wp.blocks;
			const child = createBlock( 'core/paragraph', { content: 'Inner block' } );
			return getBlockTypes()
				.filter( ( type ) => type.name.startsWith( 'core/' ) && hasBlockSupport( type, 'inserter', true ) )
				.map( ( { name, attributes } ) => ( {
					name,
					attributes: Object.keys( attributes )
						.filter( ( attribute ) => attributes[ attribute ].role !== 'local' )
						.sort(),
					acceptsInnerBlocks: serialize( createBlock( name, {}, [ child ] ) ).includes( 'Inner block' ),
				} ) )
				.sort( ( a, b ) => ( a.name < b.name ? -1 : 1 ) );
		} );

		const names = ( await run( 'block-types-query' ) ).items
			.map( ( { name } ) => name )
			.filter( ( name ) => name.startsWith( 'core/' ) && ! WIDGET_BLOCKS.includes( name ) )
			.sort();
		expect( names ).toEqual( expected.map( ( { name } ) => name ) );

		const blocks = [];
		for ( let index = 0; index < names.length; index += 40 ) {
			blocks.push( ...( await run( 'block-types-query', { where: { names: names.slice( index, index + 40 ) } } ) ).items );
		}
		const byName = Object.fromEntries( blocks.map( ( block ) => [ block.name, block ] ) );
		expect(
			names.map( ( name ) => ( {
				name,
				attributes: Object.keys( byName[ name ].attributes ).sort(),
				// Only the editor knows this for blocks that PHP cannot create.
				acceptsInnerBlocks: byName[ name ].accepts_inner_blocks ?? expected.find( ( block ) => block.name === name ).acceptsInnerBlocks,
			} ) )
		).toEqual( expected );
	} );

	test( 'has everything that is needed to build a post', async ( { admin, editor, requestUtils } ) => {
		const { tokens } = await run( 'design-tokens-get', { types: [ 'color', 'spacing' ] } );
		const color = tokens.find( ( { type } ) => type === 'color' );
		const spacing = tokens.find( ( { type } ) => type === 'spacing' );
		const { items: patterns } = await run( 'patterns-query' );
		const { items: [ pattern ] } = await run( 'patterns-query', { where: { names: [ patterns[ 0 ].name ] } } );
		const { content } = await requestUtils.rest( {
			method: 'POST',
			path: '/wp-abilities/v1/abilities/core/block-markup-create/run',
			data: {
				input: {
					blocks: [
						{
							name: 'core/group',
							attributes: { backgroundColor: color.slug, style: { spacing: { padding: { top: spacing.style_value } } } },
							innerBlocks: [ { name: 'core/heading', attributes: { content: 'Built from the catalog', fitText: true } } ],
						},
					],
				},
			},
		} );

		const post = await requestUtils.createPost( { title: 'Catalog', status: 'publish', content: `${ content }\n\n${ pattern.content }` } );
		await admin.editPost( post.id );
		await expect( editor.canvas.getByRole( 'document', { name: 'Block: Heading' } ).first() ).toHaveText( 'Built from the catalog' );
		await expect( editor.canvas.locator( '.block-editor-warning' ) ).toHaveCount( 0 );
		await expect( editor.canvas.locator( `.has-${ color.slug }-background-color` ).first() ).toHaveCSS( 'padding-top', /[1-9]/ );
	} );

	test( 'has live values that work in the editor and for visitors', { lock: GENERAL_SETTINGS }, async ( { admin, editor, page, requestUtils } ) => {
		const setTagline = ( description ) => requestUtils.rest( { method: 'POST', path: '/wp/v2/settings', data: { description } } );
		const { description: before } = await requestUtils.rest( { path: '/wp/v2/settings' } );
		await setTagline( 'Fresh coffee' );
		const { items } = await run( 'bits-query' );
		const { html } = items.find( ( { label } ) => label === 'Tagline' );
		expect( html ).toContain( 'Fresh coffee' );
		const { url } = items.find( ( item ) => item.url?.endsWith( 'field=link' ) );
		const { content } = await requestUtils.rest( {
			method: 'POST',
			path: '/wp-abilities/v1/abilities/core/block-markup-create/run',
			data: { input: { blocks: [ { name: 'core/paragraph', attributes: { content: `We have ${ html } or see <a href="${ url }">this post</a>.` } } ] } },
		} );
		const post = await requestUtils.createPost( { title: 'Live', status: 'publish', content } );
		await setTagline( 'Green tea' );

		await admin.editPost( post.id );
		await expect( editor.canvas.getByRole( 'document', { name: 'Block: Paragraph' } ) ).toContainText( 'We have Green tea' );
		expect( await page.evaluate( () => window.wp.data.select( 'core/block-editor' ).getBlocks().every( ( { isValid } ) => isValid ) ) ).toBe( true );

		await page.goto( post.link );
		await expect( page.getByText( 'We have Green tea or see this post.' ) ).toBeVisible();
		await expect( page.getByRole( 'link', { name: 'this post' } ) ).toHaveAttribute( 'href', post.link );
		await setTagline( before );
	} );
} );
