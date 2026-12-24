import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import PatternSlotAppender from './pattern-slot-appender';
import { store as blockEditorStore } from '../../store';
import { getPatternRef } from '../../store/pattern-slots';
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
	const { slot, showAppender } = useSelect(
		( select ) => {
			const {
				getPatternSlot,
				getParentSectionBlock,
				isBlockSelected,
				hasSelectedInnerBlock,
				getBlockCount,
				canChangeSlotCount,
			} = unlock( select( blockEditorStore ) );
			const _slot: PatternSlot | undefined = clientId
				? getPatternSlot( clientId )
				: undefined;
			if ( ! _slot ) {
				return {};
			}
			// Once it is full, there is nothing to do, so only people who are in it have to know.
			const activeId = canChangeSlotCount( clientId, 1 )
				? getParentSectionBlock( clientId )
				: clientId;
			return {
				slot: _slot,
				showAppender:
					! getBlockCount( clientId ) ||
					isBlockSelected( activeId ) ||
					hasSelectedInnerBlock( activeId, true ),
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
		}
		return options;
	}, [ slot, showAppender ] );
}
