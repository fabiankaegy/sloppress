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

describe( 'Paragraph block deprecations', () => {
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

	it( 'should collapse the indentation of an aligned paragraph, as for any other paragraph', () => {
		const text = `
				<strong>Francesca Piovani</strong>
				is an architect
			`;
		const [ paragraph, aligned ] = parse(
			`<!-- wp:paragraph -->
			<p>${ text }</p>
			<!-- /wp:paragraph -->

			<!-- wp:paragraph {"align":"center"} -->
			<p class="has-text-align-center">${ text }</p>
			<!-- /wp:paragraph -->`
		);

		expect( aligned.isValid ).toBe( true );
		expect( aligned.attributes.style ).toEqual( {
			typography: { textAlign: 'center' },
		} );
		// Otherwise, rich text shows each line break of the markup.
		expect( getText( aligned ) ).toBe(
			'Francesca Piovani is an architect'
		);
		expect( getText( aligned ) ).toBe( getText( paragraph ) );
		// The markup keeps its own line breaks until someone edits the text.
		expect( serialize( aligned ) ).toContain( `>${ text }</p>` );
	} );
} );
