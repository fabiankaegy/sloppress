import { store as noticesStore } from '@wordpress/notices';
import type { Block } from '@wordpress/blocks';
import type { BlockEditorThunkArgs } from './types';

/**
 * Returns whether a slot of a synced pattern does not allow a change, and tells people why.
 *
 * @param thunkArgs          What a thunk of the store gets.
 * @param thunkArgs.select   Selectors.
 * @param thunkArgs.registry The registry.
 * @param rootClientId       Client ID of the container.
 * @param change             How many blocks it gets. A negative number removes blocks.
 * @param blocks             The new blocks, or client IDs of blocks in the editor.
 *
 * @return Whether the slot is the reason that the change is not possible.
 */
export function isBlockedBySlot(
	{ select, registry }: Pick< BlockEditorThunkArgs, 'select' | 'registry' >,
	rootClientId: string | null | undefined,
	change: number,
	blocks?: Array< string | Block >
): boolean {
	// The tests of the actions only pass the selectors that they need.
	const message = select.getSlotMessage?.( rootClientId, change, blocks );
	if ( message ) {
		registry.dispatch( noticesStore ).createInfoNotice( message, {
			// Trying again does not pile up notices.
			id: 'pattern-slot',
			type: 'snackbar',
		} );
	}
	return !! message;
}
