import { afterEach, describe, expect, it, vi } from 'vitest';
import { putInEditor } from '../editor';
import type { ChangeData } from '../types';

const change = {
	id: 7,
	page: 1,
	status: 'waiting',
	version: 'v',
	edits: [
		{
			block: 'core/paragraph',
			attribute: 'content',
			old: 'It costs €25.',
			new: 'It costs €29.',
		},
	],
} as unknown as ChangeData;

/**
 * Opens an editor.
 *
 * @param paragraph     The paragraph with the old words.
 * @param around        The names of the blocks around it.
 * @param renderingMode How the editor shows the post.
 * @return The function that writes into blocks.
 */
function openEditor(
	paragraph: string,
	around: string[],
	renderingMode = 'post-only'
) {
	const updateBlockAttributes = vi.fn();
	const stores: Record< string, object > = {
		'core/editor': {
			getCurrentPostId: () => 1,
			getRenderingMode: () => renderingMode,
		},
		'core/block-editor': {
			getSettings: () => ( {} ),
			getClientIdsWithDescendants: () => [ 'text' ],
			getBlockParents: () => around,
			getBlockName: ( id: string ) =>
				id === 'text' ? 'core/paragraph' : id,
			getBlockAttributes: () => ( { content: paragraph } ),
			canEditBlock: () => true,
			getBlockEditingMode: () => 'default',
		},
	};
	( window as any ).wp = {
		data: {
			select: ( name: string ) => stores[ name ],
			dispatch: () => ( { updateBlockAttributes } ),
			subscribe: () => () => {},
		},
	};
	return updateBlockAttributes;
}

afterEach( () => {
	delete ( window as any ).wp;
} );

describe( 'putInEditor', () => {
	it.each( [
		[ [], 'post-only' ],
		[ [ 'core/group' ], 'post-only' ],
		[ [ 'core/group', 'core/post-content' ], 'template-locked' ],
	] )( 'writes into the post (%j, %s)', ( around, mode ) => {
		const update = openEditor( 'It costs €25.', around, mode );
		expect( putInEditor( change, () => {} ) ).toBe( true );
		expect( update ).toHaveBeenCalledWith(
			[ 'text' ],
			{ text: { content: 'It costs €29.' } },
			{ uniqueByBlock: true }
		);
	} );

	it.each( [
		[ 'other words', 'It costs €27.', [], 'post-only' ],
		[ 'a synced pattern', 'It costs €25.', [ 'core/block' ], 'post-only' ],
		[
			'a template part',
			'It costs €25.',
			[ 'core/template-part' ],
			'template-locked',
		],
		[
			'the template',
			'It costs €25.',
			[ 'core/group' ],
			'template-locked',
		],
	] )( 'leaves %s alone', ( _, text, around, mode ) => {
		const update = openEditor( text, around, mode );
		expect( putInEditor( change, () => {} ) ).toBe( false );
		expect( update ).not.toHaveBeenCalled();
	} );
} );
