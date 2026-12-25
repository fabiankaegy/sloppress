import { ToolbarButton } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { trash } from '@wordpress/icons';
import { store as keyboardShortcutsStore } from '@wordpress/keyboard-shortcuts';
import { store as blockEditorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import type { ClientIdsProps } from './types';

/**
 * Removes the block, without a question, because there is an undo.
 *
 * @param props
 * @param props.clientIds The selected blocks.
 */
export default function DeleteButton( { clientIds }: ClientIdsProps ) {
	const { removeBlocks } = useDispatch( blockEditorStore );
	const { canRemove, hint, shortcut } = useSelect(
		( select ) => {
			const { canRemoveBlocks, getBlockRootClientId, getSlotMessage } =
				unlock( select( blockEditorStore ) );
			return {
				canRemove: canRemoveBlocks( clientIds ),
				// Why the slot of a synced pattern needs this block.
				hint: getSlotMessage(
					getBlockRootClientId( clientIds[ 0 ] ),
					-clientIds.length
				),
				shortcut: select(
					keyboardShortcutsStore
				).getShortcutRepresentation( 'core/block-editor/remove' ),
			};
		},
		[ clientIds ]
	);

	if ( ! canRemove && ! hint ) {
		return null;
	}

	return (
		<ToolbarButton
			icon={ trash }
			label={ __( 'Delete' ) }
			description={ hint }
			shortcut={ shortcut ?? undefined }
			disabled={ ! canRemove }
			onClick={ () => removeBlocks( clientIds ) }
		/>
	);
}
