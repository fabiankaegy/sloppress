/** What the keyboard does at the edges of a text, so that people get in and out of a component like in all blocks. */

import { use } from 'react';
import { store as blockEditorStore, useBlockEditContext } from '@wordpress/block-editor';
import { cloneBlock, createBlock, getBlockType, getDefaultBlockName, isUnmodifiedBlock } from '@wordpress/blocks';
import { useRegistry } from '@wordpress/data';
import { Block, isEmpty } from './block';

export function useKeyboard( text ) {
	const { root } = use( Block );
	const { clientId, name } = useBlockEditContext();
	const registry = useRegistry();
	const hasContent = () => {
		const { attributes, innerBlocks } = registry.select( blockEditorStore ).getBlock( clientId );
		return Object.entries( getBlockType( name ).attributes ).some( ( [ key, { role } ] ) => role === 'content' && ! isEmpty( attributes[ key ] ) ) || ! innerBlocks.every( ( block ) => isUnmodifiedBlock( block, 'content' ) );
	};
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
			if ( ! hasContent() && registry.select( blockEditorStore ).canRemoveBlock( clientId ) ) {
				registry.dispatch( blockEditorStore ).removeBlock( clientId );
			}
		},
		/** Enter in an empty block of a group that only has such blocks, for example buttons: goes on with a paragraph after the group, or between its halves. */
		leaveGroup() {
			const { getBlock, getBlockRootClientId, getBlockIndex, canInsertBlockType, canRemoveBlock } = registry.select( blockEditorStore );
			const parent = getBlockRootClientId( clientId );
			const paragraph = getDefaultBlockName();
			if ( ! parent || hasContent() || canInsertBlockType( paragraph, parent ) || ! canInsertBlockType( paragraph, getBlockRootClientId( parent ) ) || ! canRemoveBlock( parent ) ) {
				return false;
			}
			const group = getBlock( parent );
			const index = getBlockIndex( clientId );
			const middle = createBlock( paragraph );
			const [ head, tail ] = [ group.innerBlocks.slice( 0, index ), group.innerBlocks.slice( index + 1 ) ].map( ( innerBlocks ) => ( innerBlocks.length ? [ cloneBlock( group, {}, innerBlocks ) ] : [] ) );
			registry.batch( () => {
				registry.dispatch( blockEditorStore ).replaceBlocks( parent, [ ...head, middle, ...tail ] );
				registry.dispatch( blockEditorStore ).selectionChange( middle.clientId );
			} );
			return true;
		},
	};
}
