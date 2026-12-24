/**
 * External dependencies
 */
const fs = require( 'fs' );
const path = require( 'path' );

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/*
 * PHP has its own version of the rules that the editor uses to compare markup. This test
 * fails when the two disagree about a block.
 */

const FIXTURES = path.resolve( __dirname, '../../../gutenberg/test/integration/fixtures/blocks' );
const FIRST_TAG = /<([a-z][a-z0-9]*)([ >])/;

// Changes to the markup of a block. Many of them make it invalid.
const CHANGES = {
	'no change': ( html ) => html,
	'an added attribute': ( html ) => html.replace( FIRST_TAG, '<$1 title="x"$2' ),
	'a removed class': ( html ) => html.replace( /(<[a-z][^>]*class="[^" ]*)[^" ]( |")/, '$1$2' ),
	'another tag': ( html ) => html.replace( /<(\/?)(p|figure|div|ul|h2|section|blockquote)\b/g, '<$1article' ),
	'a removed tag': ( html ) => html.replace( /(-->\n)<[a-z][^>]*>/, '$1' ),
	'another style': ( html ) => html.replace( /(style="[^"]*?):[^;"]+/, '$1:7px' ),
	'other spaces': ( html ) =>
		html
			.replace( />\n?</g, '>\n\t<' )
			.replace( /style="([^"]*)"/g, ( match, style ) => `style="${ style.split( ';' ).reverse().join( ' ; ' ) };"` ),
	'no attributes in the comment': ( html ) => html.replace( /(<!-- wp:[\w/-]+) \{.*?\} (\/?-->)/g, '$1 $2' ),
	'attributes with another type': ( html ) => html.replace( /":(true|false|\d+)([,}])/g, '":"$1"$2' ),
	'an added color': ( html ) =>
		html.replace( /(<!-- wp:[\w/-]+ )(\{)?/, ( match, name, open ) => `${ name }{"textColor":"red"${ open ? ',' : '} ' }` ),
};

test.describe( 'Block markup validation on the server', () => {
	for ( const [ label, change ] of Object.entries( CHANGES ) ) {
		test( `agrees with the editor about blocks with ${ label }`, async ( { admin, page, requestUtils } ) => {
			const content = fs
				.readdirSync( FIXTURES )
				.filter( ( file ) => file.endsWith( '.html' ) )
				.map( ( file ) => change( fs.readFileSync( path.join( FIXTURES, file ), 'utf8' ) ) )
				.join( '\n\n' );

			await admin.createNewPost();
			const expected = await page.evaluate( ( markup ) => {
				// The editor logs every invalid block, and there are hundreds.
				window.console.error = window.console.warn = () => {};
				const getInvalid = ( blocks, parent ) =>
					blocks.flatMap( ( block, index ) => [
						...( block.isValid ? [] : [ `${ parent }[${ index }]` ] ),
						// The editor parses the slots of a pattern instance later, and PHP right away.
						...getInvalid(
							block.attributes.slots ? window.wp.blocks.parse( block.attributes.slots ) : block.innerBlocks,
							`${ parent }[${ index }].innerBlocks`
						),
					] );
				return getInvalid( window.wp.blocks.parse( markup ), 'blocks' );
			}, content );

			const { problems } = await requestUtils.rest( {
				method: 'POST',
				path: '/wp-abilities/v1/abilities/core/block-markup-validate/run',
				data: { input: { content } },
			} );
			const getPaths = ( wanted ) =>
				problems.filter( ( { code } ) => code === wanted ).map( ( problem ) => problem.path.replace( / \([^)]*\)/g, '' ) );

			// One old version of the pullquote needs the colors of the editor.
			const notChecked = getPaths( 'not_checked' );
			expect( notChecked.length ).toBeLessThan( 5 );
			expect( getPaths( 'invalid_markup' ).sort() ).toEqual( expected.filter( ( block ) => ! notChecked.includes( block ) ).sort() );
		} );
	}
} );
