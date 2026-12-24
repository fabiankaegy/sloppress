import { __experimentalUseSlotFills as useSlotFills } from '@wordpress/components';
import { forwardRef, useContext, useMemo } from '@wordpress/element';
import warning from '@wordpress/warning';
import type {
	ForwardedRef,
	ForwardRefExoticComponent,
	RefAttributes,
} from 'react';
import BlockSupportToolsPanel from './block-support-tools-panel';
import BlockSupportSlotContainer from './block-support-slot-container';
import { InspectorColumnContext } from '../one-column-inspector/context';
import groups from './groups';
import type { ForwardedContext, InspectorControlsSlotProps } from './types';

function InspectorControlsSlot(
	{
		group = 'default',
		label,
		fillProps,
		...props
	}: InspectorControlsSlotProps,
	ref: ForwardedRef< unknown >
) {
	const column = useContext( InspectorColumnContext );
	// The controls of blocks are in another part of the React tree.
	const columnFillProps = useMemo(
		() =>
			column
				? {
						...fillProps,
						forwardedContext: [
							...( ( fillProps?.forwardedContext as
								ForwardedContext | undefined ) ?? [] ),
							[
								InspectorColumnContext.Provider,
								{ value: column },
							],
						] as ForwardedContext,
					}
				: fillProps,
		[ column, fillProps ]
	);

	const slotFill = groups[ group ];
	const fills = useSlotFills( slotFill?.name );

	if ( ! slotFill ) {
		warning( `Unknown InspectorControls group "${ group }" provided.` );
		return null;
	}

	if ( ! fills?.length ) {
		return null;
	}

	const { Slot } = slotFill;

	if ( label ) {
		return (
			<BlockSupportToolsPanel group={ group } label={ label }>
				<BlockSupportSlotContainer
					{ ...props }
					fillProps={ columnFillProps }
					Slot={ Slot }
				/>
			</BlockSupportToolsPanel>
		);
	}

	return (
		<Slot
			{ ...props }
			ref={ ref }
			fillProps={ columnFillProps }
			bubblesVirtually
		/>
	);
}

// `forwardRef` drops the named props of a type with an index signature.
export default forwardRef( InspectorControlsSlot ) as ForwardRefExoticComponent<
	InspectorControlsSlotProps & RefAttributes< unknown >
>;
