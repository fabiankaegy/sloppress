import { describe, expect, it, vi } from 'vitest';
import { dispatch, resolveSelect, select } from '@wordpress/data';
import { createBlock, registerBlockType } from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { createElement } from '@wordpress/element';
import { store } from '..';
import { updateFootnotesFromMeta } from '../footnotes';

// Most screens of the admin read entities, but have no block editor.
describe( 'without the block editor', () => {
	it( 'does not load it', () => {
		expect( select( store ) ).toBeDefined();
		expect( select( 'core/block-editor' ) ).toBeUndefined();
	} );

	it( 'keeps the footnotes of a post', () => {
		const blocks: Block[] = [];
		const meta = { footnotes: '[{"id":"a","content":"Note"}]' };
		expect( updateFootnotesFromMeta( blocks, meta ) ).toEqual( { blocks } );
	} );

	// Like the editor that opens over a list, or a plugin that loads it when it needs it.
	it( 'uses it when it is there later', async () => {
		vi.spyOn( window, 'fetch' ).mockImplementation( async () =>
			Response.json( { id: 1, content: { raw: '' } } )
		);
		const { RichText } = await import( '@wordpress/block-editor' );
		registerBlockType( 'test/text', {
			apiVersion: 3,
			title: 'Text',
			category: 'text',
			attributes: { content: { type: 'rich-text' } },
			save: ( { attributes } ) =>
				createElement( RichText.Content, {
					value: attributes.content as string,
				} ),
		} );

		// A plugin loads an entity, and puts it into the editor.
		dispatch( store ).addEntities( [
			{ kind: 'test', name: 'note', baseURL: '/wp/v2/notes' },
		] );
		const note = await resolveSelect( store ).getEntityRecord(
			'test',
			'note',
			1
		);
		expect( note ).toMatchObject( { id: 1 } );
		const block = createBlock( 'test/text', { content: 'No footnotes' } );
		// The types of the store are in the package that this must not need.
		const { insertBlock } = dispatch( 'core/block-editor' ) as any;
		insertBlock( block );
		const { getBlocks } = select( 'core/block-editor' ) as any;
		expect( getBlocks() ).toHaveLength( 1 );

		// Now it can read the text, so it knows that the footnote is gone.
		const { meta } = updateFootnotesFromMeta( [ block ], {
			footnotes: '[{"id":"a","content":"Note"}]',
		} );
		expect( meta ).toEqual( { footnotes: '[]' } );
	}, 30000 );
} );
