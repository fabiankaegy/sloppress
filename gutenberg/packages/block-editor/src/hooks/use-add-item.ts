import { speak } from '@wordpress/a11y';
import { useDispatch, useSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import getAddLabel from '../components/inner-blocks/get-add-label';
import { store as blockEditorStore } from '../store';
import { unlock } from '../lock-unlock';

/**
 * Adds another item, such as a card, after one that a pattern has. It starts as
 * a copy, so that it has the same design.
 *
 * @param clientId Client ID of the item.
 * @return A function that adds the item and returns its client ID, and a label
 *         for the button, or undefined if that is not possible.
 */
export default function useAddItem( clientId?: string ) {
	const { canAddItem, name } = useSelect(
		( select ) => {
			const {
				canInsertBlockType,
				getBlockAttributes,
				getBlockName,
				getBlockRootClientId,
				getContentItems,
				getParentSectionBlock,
				isContentItem,
			} = unlock( select( blockEditorStore ) );
			if (
				! clientId ||
				! getParentSectionBlock( clientId ) ||
				! isContentItem( clientId ) ||
				! canInsertBlockType(
					getBlockName( clientId ),
					getBlockRootClientId( clientId )
				)
			) {
				return { canAddItem: false };
			}
			const names: Array< string | undefined > = getContentItems(
				getBlockRootClientId( clientId )
			).map( ( id: string ) => getBlockAttributes( id )?.metadata?.name );
			return {
				canAddItem: true,
				// "Plan" says what the button adds. "Basic" and "Pro" do not.
				name: names.every( ( other ) => other === names[ 0 ] )
					? names[ 0 ]
					: undefined,
			};
		},
		[ clientId ]
	);
	const { duplicateBlocks } = useDispatch( blockEditorStore );

	if ( ! canAddItem ) {
		return undefined;
	}

	return {
		label: name
			? getAddLabel(
					sprintf(
						/* translators: %s: Name of an item of a pattern, such as "Card". */
						__( 'Add %s' ),
						name
					)
				)
			: __( 'Add another' ),
		addItem: async () => {
			const [ addedId ] = ( await duplicateBlocks(
				[ clientId! ],
				false
			) ) as unknown as string[];
			speak( __( 'Added.' ), 'assertive' );
			return addedId;
		},
	};
}
