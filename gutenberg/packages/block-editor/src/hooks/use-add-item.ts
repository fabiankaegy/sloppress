import { speak } from '@wordpress/a11y';
import { useDispatch, useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { store as blockEditorStore } from '../store';
import { unlock } from '../lock-unlock';

/**
 * Adds another item, such as a card, after one that a pattern has. It starts as
 * a copy, so that it has the same design.
 *
 * @param clientId Client ID of the item.
 * @return A function that adds the item and returns its client ID, or undefined
 *         if that is not possible.
 */
export default function useAddItem( clientId?: string ) {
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
		return undefined;
	}

	return async () => {
		const [ addedId ] = ( await duplicateBlocks(
			[ clientId! ],
			false
		) ) as unknown as string[];
		speak( __( 'Added.' ), 'assertive' );
		return addedId;
	};
}
