/** What the keyboard does at the edges of a text, so that people get in and out of a component like in all blocks. */

import { use } from 'react';
import { store as blockEditorStore, useBlockEditContext } from '@wordpress/block-editor';
import { createBlock, getBlockType, getDefaultBlockName, isUnmodifiedBlock } from '@wordpress/blocks';
import { useRegistry } from '@wordpress/data';
import { Block, isEmpty } from './block';

export function useKeyboard( text ) {
	const { root } = use( Block );
	const { clientId, name } = useBlockEditContext();
	const registry = useRegistry();
	return {
		/** Enter at the end of the text: goes to the next text or block in the component, or adds a block after it. */
		goOn() {
			const { getBlockListSettings, getBlockRootClientId, getBlockIndex, canInsertBlockType } = registry.select( blockEditorStore );
			const { insertAfterBlock, insertBlock, selectBlock, selectionChange } = registry.dispatch( blockEditorStore );
			const next = [ ...root.current.querySelectorAll( '[data-wp-block-attribute-key], [data-block]' ) ].find(
				// eslint-disable-next-line no-bitwise
				( element ) => text.current.compareDocumentPosition( element ) & element.DOCUMENT_POSITION_FOLLOWING && element.parentElement.closest( '[data-block]' ) === root.current && element.checkVisibility()
			);
			if ( next?.dataset.block ) {
				selectBlock( next.dataset.block, 0 );
				return;
			}
			if ( next ) {
				selectionChange( clientId, next.dataset.wpBlockAttributeKey, 0, 0 );
				return;
			}
			const parent = getBlockRootClientId( clientId );
			if ( canInsertBlockType( getBlockListSettings( parent )?.defaultBlock?.name ?? getDefaultBlockName(), parent ) ) {
				insertAfterBlock( clientId );
			} else if ( canInsertBlockType( name, parent ) ) {
				// For example, the next item of an accordion.
				insertBlock( createBlock( name ), getBlockIndex( clientId ) + 1, parent );
			}
		},
		/** Backspace in an empty text: removes the block, if nothing else is in it. */
		removeEmpty() {
			const { getBlock, canRemoveBlock } = registry.select( blockEditorStore );
			const { attributes, innerBlocks } = getBlock( clientId );
			const hasContent = Object.entries( getBlockType( name ).attributes ).some( ( [ key, { role } ] ) => role === 'content' && ! isEmpty( attributes[ key ] ) );
			if ( ! hasContent && innerBlocks.every( ( block ) => isUnmodifiedBlock( block, 'content' ) ) && canRemoveBlock( clientId ) ) {
				registry.dispatch( blockEditorStore ).removeBlock( clientId );
			}
		},
	};
}
