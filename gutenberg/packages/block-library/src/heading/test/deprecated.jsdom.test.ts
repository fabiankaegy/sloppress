import { afterAll, beforeAll, describe, expect, it } from 'vitest';
// Load block support registration filters.
import '@wordpress/block-editor';
import {
	parse,
	registerBlockType,
	serialize,
	unregisterBlockType,
} from '@wordpress/blocks';
import type { Block, BlockConfiguration } from '@wordpress/blocks';
import type { RichTextData } from '@wordpress/rich-text';
import deprecated from '../deprecated';
import metadata from '../block.json';
import save from '../save';

const getText = ( { attributes }: Block ) =>
	( attributes.content as RichTextData ).text;

describe( 'Heading block deprecations', () => {
	beforeAll( () => {
		registerBlockType(
			metadata as BlockConfiguration,
			{
				deprecated,
				save,
			} as Partial< BlockConfiguration >
		);
	} );

	afterAll( () => {
		unregisterBlockType( metadata.name );
	} );

	it( 'should collapse the indentation of an aligned heading, as for any other heading', () => {
		const text = `
				<strong>Francesca Piovani</strong>
				is an architect
			`;
		const [ heading, aligned ] = parse(
			`<!-- wp:heading -->
			<h2 class="wp-block-heading">${ text }</h2>
			<!-- /wp:heading -->

			<!-- wp:heading {"textAlign":"center"} -->
			<h2 class="wp-block-heading has-text-align-center">${ text }</h2>
			<!-- /wp:heading -->`
		);

		expect( aligned.isValid ).toBe( true );
		expect( aligned.attributes.style ).toEqual( {
			typography: { textAlign: 'center' },
		} );
		// Otherwise, rich text shows each line break of the markup.
		expect( getText( aligned ) ).toBe(
			'Francesca Piovani is an architect'
		);
		expect( getText( aligned ) ).toBe( getText( heading ) );
		// The markup keeps its own line breaks until someone edits the text.
		expect( serialize( aligned ) ).toContain( `>${ text }</h2>` );
	} );
} );
