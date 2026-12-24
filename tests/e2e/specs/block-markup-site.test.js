/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/*
 * PHP has its own version of the rules for inner blocks, and of what the editor adds to
 * a pattern. These tests fail when the editor changes them.
 */
// The editor never lets people insert blocks into these, but does not have a rule for it.
const SPECIAL_BLOCKS = [ 'core/html', 'core/template-part' ];

test.describe( 'Blocks and patterns on this site', () => {
	test( 'allows the same inner blocks as the editor', async ( { admin, page, requestUtils } ) => {
		await admin.createNewPost();
		const { parents, children, allowed } = await page.evaluate( ( exceptions ) => {
			const { createBlock, getBlockTypes, hasBlockSupport } = window.wp.blocks;
			const { canInsertBlockType } = window.wp.data.select( 'core/block-editor' );
			const { resetBlocks, updateBlockListSettings } = window.wp.data.dispatch( 'core/block-editor' );
			const types = getBlockTypes().filter( ( type ) => type.name.startsWith( 'core/' ) && hasBlockSupport( type, 'inserter', true ) && ! exceptions.includes( type.name ) );

			// All blocks that any rule is about, and one that has none.
			const names = new Set( types.flatMap( ( { name, parent, ancestor, allowedBlocks } ) => [ ...( parent || ancestor ? [ name ] : [] ), ...( allowedBlocks ?? [] ) ] ) );
			const candidates = types.map( ( { name } ) => name ).filter( ( name ) => names.has( name ) || name === 'core/paragraph' );

			const blocks = types.map( ( { name } ) => createBlock( name ) );
			resetBlocks( blocks );
			// Without this, no block accepts others before it is rendered. Some blocks also have
			// more rules once they are, but only JavaScript knows these.
			blocks.forEach( ( { clientId } ) => updateBlockListSettings( clientId, {} ) );
			return {
				parents: types.map( ( { name } ) => name ),
				children: candidates,
				allowed: {
					root: candidates.filter( ( name ) => canInsertBlockType( name ) ),
					...Object.fromEntries( blocks.map( ( { name, clientId } ) => [ name, candidates.filter( ( child ) => canInsertBlockType( child, clientId ) ) ] ) ),
				},
			};
		}, SPECIAL_BLOCKS );
		expect( children.length ).toBeGreaterThan( 30 );

		const markup = children.map( ( name ) => `<!-- wp:${ name } /-->` ).join( '' );
		const findWrong = async ( content ) => {
			const { problems } = await requestUtils.rest( {
				method: 'POST',
				path: '/wp-abilities/v1/abilities/core/block-markup-validate/run',
				data: { input: { content } },
			} );
			return new Set( problems.filter( ( { code, message } ) => code === 'wrong_nesting' && ! message.includes( 'only be used once' ) ).map( ( { path } ) => path ) );
		};
		const getAllowed = ( wrong, prefix ) => children.filter( ( name, index ) => ! wrong.has( `${ prefix }[${ index }] (${ name })` ) );

		const actual = { root: getAllowed( await findWrong( markup ), 'blocks' ) };
		const wrong = await findWrong( parents.map( ( name ) => `<!-- wp:${ name } -->${ markup }<!-- /wp:${ name } -->` ).join( '' ) );
		parents.forEach( ( name, index ) => {
			actual[ name ] = getAllowed( wrong, `blocks[${ index }] (${ name }).innerBlocks` );
		} );
		expect( actual ).toEqual( allowed );
	} );

	test( 'returns patterns as the editor inserts them', async ( { admin, page, requestUtils } ) => {
		const { id } = await requestUtils.createBlock( {
			title: 'My pattern',
			status: 'publish',
			content: '<!-- wp:paragraph -->\n<p>Mine</p>\n<!-- /wp:paragraph -->',
			meta: { wp_pattern_sync_status: 'unsynced' },
		} );
		await admin.createNewPost();
		const expected = await page.evaluate( async () => {
			const { select, resolveSelect } = window.wp.data;
			await resolveSelect( 'core' ).getBlockPatterns();
			await resolveSelect( 'core' ).getEntityRecords( 'postType', 'wp_block', { per_page: -1 } );
			const getPatterns = () => select( 'core/block-editor' ).__experimentalGetAllowedPatterns();
			for ( let tries = 0; tries < 50 && ! getPatterns().some( ( { name } ) => name.startsWith( 'core/block/' ) ); tries++ ) {
				await new Promise( ( resolve ) => setTimeout( resolve, 100 ) );
			}
			return Object.fromEntries( getPatterns().map( ( { name, blocks } ) => [ name, blocks.length === 1 ? blocks[ 0 ].attributes.metadata : null ] ) );
		} );
		expect( expected ).toHaveProperty( `core/block/${ id }` );

		const names = Object.keys( expected );
		const params = Object.fromEntries( names.slice( 0, 50 ).map( ( name, index ) => [ `input[where][names][${ index }]`, name ] ) );
		const { items } = await requestUtils.rest( { path: '/wp-abilities/v1/abilities/core/patterns-query/run', params } );
		const actual = await page.evaluate(
			( patterns ) => patterns.map( ( { name, content } ) => [ name, window.wp.blocks.parse( content ) ] ).map( ( [ name, blocks ] ) => [ name, blocks.length === 1 ? blocks[ 0 ].attributes.metadata : null ] ),
			items
		);
		expect( actual.length ).toBeGreaterThan( 5 );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/blocks/${ id }`, params: { force: true } } );
		for ( const [ name, metadata ] of actual ) {
			expect( metadata, name ).toEqual( expected[ name ] );
		}
	} );
} );
