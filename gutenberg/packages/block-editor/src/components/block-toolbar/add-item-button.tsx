import { ToolbarButton, ToolbarGroup } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { useDispatch, useSelect } from '@wordpress/data';
import { plus } from '@wordpress/icons';
import { store as blockEditorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import type { ClientIdProps } from './types';

/**
 * Adds another item, such as a card, after the selected one of a pattern. It
 * starts as a copy, so that it has the same design.
 *
 * @param props
 * @param props.clientId Client ID of the selected block.
 */
export default function AddItemButton( { clientId }: ClientIdProps ) {
	const canAddItem = useSelect(
		( select ) => {
			const {
				canInsertBlockType,
				getBlockName,
				getBlockRootClientId,
				getParentSectionBlock,
				isContentItem,
			} = unlock( select( blockEditorStore ) );
			return (
				!! clientId &&
				!! getParentSectionBlock( clientId ) &&
				isContentItem( clientId ) &&
				canInsertBlockType(
					getBlockName( clientId ),
					getBlockRootClientId( clientId )
				)
			);
		},
		[ clientId ]
	);
	const { duplicateBlocks } = useDispatch( blockEditorStore );

	if ( ! canAddItem ) {
		return null;
	}

	return (
		<ToolbarGroup>
			<ToolbarButton
				icon={ plus }
				label={ __( 'Add another' ) }
				onClick={ () => duplicateBlocks( [ clientId! ] ) }
			/>
		</ToolbarGroup>
	);
}
