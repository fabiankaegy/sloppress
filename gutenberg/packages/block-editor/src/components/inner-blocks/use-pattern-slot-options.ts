import { getDefaultBlockName } from '@wordpress/blocks';
import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import PatternSlotAppender from './pattern-slot-appender';
import { store as blockEditorStore } from '../../store';
import { getPatternRef, isBlockAllowedInSlot } from '../../store/pattern-slots';
import { unlock } from '../../lock-unlock';
import type { PatternSlot } from '../../store/pattern-slots';
import type { InnerBlocksProps } from './types';

/**
 * Returns the inner blocks options that a container gets because it is the slot of a
 * synced pattern.
 *
 * @param clientId Client ID of the container.
 *
 * @return Inner blocks options, or `undefined` if the container is not a slot.
 */
export default function usePatternSlotOptions( clientId?: string ) {
	const { slot, showAppender, siblingName, siblingRef } = useSelect(
		( select ) => {
			const {
				getPatternSlot,
				getParentSectionBlock,
				getSelectedBlockClientIds,
				getBlockParents,
				getBlockOrder,
				getBlockName,
				getBlockAttributes,
				canChangeSlotCount,
			} = unlock( select( blockEditorStore ) );
			const _slot: PatternSlot | undefined = clientId
				? getPatternSlot( clientId )
				: undefined;
			if ( ! _slot ) {
				return {};
			}
			const [ selectedId ] = getSelectedBlockClientIds();
			const selection: string[] = selectedId
				? [ selectedId, ...getBlockParents( selectedId, true ) ]
				: [];
			// Slots can be nested. Only the closest one offers something, so that the buttons
			// do not pile up.
			const activeSlotId = selection.find( ( id ) =>
				getPatternSlot( id )
			);
			const order: string[] = getBlockOrder( clientId );
			const siblingId =
				order.find( ( id ) => selection.includes( id ) ) ??
				order.at( -1 );
			return {
				slot: _slot,
				siblingName: siblingId && getBlockName( siblingId ),
				siblingRef: siblingId && getBlockAttributes( siblingId )?.ref,
				showAppender:
					! order.length ||
					activeSlotId === clientId ||
					// Once it is full, there is nothing to do, so only people who are in it
					// have to know.
					( ! activeSlotId &&
						canChangeSlotCount( clientId, 1 ) &&
						selection.includes(
							getParentSectionBlock( clientId )
						) ),
			};
		},
		[ clientId ]
	);

	return useMemo( () => {
		if ( ! slot ) {
			return undefined;
		}

		const options: Partial< InnerBlocksProps > = {
			isPatternSlot: true,
			renderAppender: showAppender ? PatternSlotAppender : undefined,
		};
		// There is nothing to choose from, so the button adds the item right away.
		if ( slot.item ) {
			options.defaultBlock = slot.item;
			options.directInsert = true;
		} else if (
			slot.allowedPatterns?.length === 1 &&
			! slot.allowedBlocks?.length
		) {
			options.defaultBlock = {
				name: 'core/block',
				attributes: { ref: getPatternRef( slot.allowedPatterns[ 0 ] ) },
			};
			options.directInsert = true;
		} else if (
			siblingName &&
			! isBlockAllowedInSlot( slot, getDefaultBlockName()! )
		) {
			// Enter, and "Add after", add the same as the selected item.
			options.defaultBlock = {
				name: siblingName,
				attributes: siblingRef ? { ref: siblingRef } : {},
			};
		}
		return options;
	}, [ slot, showAppender, siblingName, siblingRef ] );
}
