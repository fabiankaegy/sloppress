/**
 * External dependencies
 */
const fs = require( 'fs' );
const path = require( 'path' );

/**
 * WordPress dependencies
 */
import { test, expect } from '../fixtures';

/*
 * PHP updates old blocks with the editor's own code, compiled to PHP. This test fails when
 * the result is different from what the editor saves.
 */

const FIXTURES = path.resolve( __dirname, '../../../gutenberg/test/integration/fixtures/blocks' );
// Between the fixtures, because the editor merges HTML without a block.
const PAGE_BREAK = '\n\n<!-- wp:nextpage -->\n<!--nextpage-->\n<!-- /wp:nextpage -->\n\n';
const DIFFERENT = [
	// The editor cannot load what it saves for these, so PHP leaves them alone.
	'core__image__deprecated-v2-add-is-resized-class',
	'core__image__deprecated-v4-remove-align-wrapper',
	// The editor updates these every time, but the result stays the same.
	'core__group-layout-content-size__deprecated',
];

test.describe( 'Block markup updates on the server', () => {
	test( 'are what the editor saves', async ( { admin, muPlugin, page, requestUtils } ) => {
		// Some of these old blocks have an image as `data:`, which an ability does not save without this. It is only for this
		// request with many changes, because the plugin stays for other tests.
		await muPlugin.write(
			'old-blocks.php',
			"<?php add_filter( 'wp_allow_unsafe_html_in_ability', static fn( $allow, $name, $input ) => $allow || count( $input['edits'] ?? array() ) > 50, 10, 3 );"
		);
		const files = fs.readdirSync( FIXTURES ).filter( ( file ) => file.endsWith( '.html' ) && ! DIFFERENT.includes( file.split( '.' )[ 0 ] ) );
		const content = files.map( ( file ) => fs.readFileSync( path.join( FIXTURES, file ), 'utf8' ) ).join( PAGE_BREAK );
		const { id } = await requestUtils.createPage( { title: 'Page', content, status: 'draft' } );
		const run = ( ability, method, data ) => requestUtils.rest( { method, path: `/wp-abilities/v1/abilities/core/content-blocks-${ ability }/run`, ...data } );
		const read = async () => ( await run( 'get', 'GET', { params: { 'input[where][type]': 'page', 'input[where][id]': id } } ) ).blocks;
		// The inner blocks first, because the update of a block can replace them.
		const findOutdated = ( blocks ) =>
			blocks.flatMap( ( { ref, problems = [], innerBlocks = [] } ) => [
				...findOutdated( innerBlocks ),
				...( problems.some( ( problem ) => problem.startsWith( 'outdated_markup' ) ) ? [ ref ] : [] ),
			] );

		const edits = findOutdated( await read() ).map( ( ref ) => ( { action: 'update', ref, attributes: {} } ) );
		expect( edits.length ).toBeGreaterThan( 50 );
		await run( 'update', 'POST', { data: { input: { where: { type: 'page', id }, edits } } } );
		expect( findOutdated( await read() ) ).toEqual( [] );
		const updated = ( await requestUtils.rest( { path: `/wp/v2/pages/${ id }`, params: { context: 'edit' } } ) ).content.raw;

		await admin.createNewPost();
		const [ expected, actual ] = await page.evaluate(
			( [ original, fromPHP ] ) => {
				// The editor logs every block that it updates.
				window.console.groupCollapsed = window.console.info = () => {};
				const { parse, serialize } = window.wp.blocks;

				// The order of attributes has no meaning, and neither have empty ones.
				const isEmpty = ( value ) => value === null || JSON.stringify( value ) === '{}' || JSON.stringify( value ) === '[]';
				const normalize = ( value ) => {
					if ( Array.isArray( value ) ) {
						return value.map( normalize );
					}
					if ( value && typeof value === 'object' ) {
						const entries = Object.entries( value ).filter( ( [ , member ] ) => ! isEmpty( member ) );
						return Object.fromEntries( entries.sort( ( [ a ], [ b ] ) => ( a < b ? -1 : 1 ) ).map( ( [ key, member ] ) => [ key, normalize( member ) ] ) );
					}
					return typeof value === 'string'
						? value.replace( /<\w+((?: [\w-]+="[^"]*")+)/g, ( tag, attributes ) => tag.replace( attributes, attributes.match( / [\w-]+="[^"]*"/g ).sort().join( '' ) ) )
						: value;
				};
				const simplify = ( blocks ) =>
					blocks.map( ( { name, isValid, attributes, innerBlocks } ) => ( {
						name,
						isValid,
						attributes: normalize( JSON.parse( JSON.stringify( attributes ) ) ),
						innerBlocks: simplify( innerBlocks ),
					} ) );
				// Some blocks need several steps, and the editor does one each time.
				const save = ( markup ) => serialize( parse( markup ) );
				return [ simplify( parse( save( save( original ) ) ) ), simplify( parse( fromPHP ) ) ];
			},
			[ content, updated ]
		);
		expect( actual.length ).toBeGreaterThan( files.length / 2 );
		expect( actual ).toEqual( expected );

		// A list of pages would render all of these blocks. Without `_fields`, this does it too.
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ id }`, params: { force: true, _fields: 'deleted' } } );
	} );
} );
