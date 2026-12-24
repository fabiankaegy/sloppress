import { __experimentalToolsPanelContext as ToolsPanelContext } from '@wordpress/components';
import { useContext, useMemo } from '@wordpress/element';
import { PanelSectionContext } from '../one-column-inspector/menu';
import type { BlockSupportSlotContainerProps } from './types';

export default function BlockSupportSlotContainer( {
	Slot,
	fillProps,
	...props
}: BlockSupportSlotContainerProps ) {
	// Add the toolspanel context provider and value to existing fill props
	const toolsPanelContext = useContext( ToolsPanelContext );
	const section = useContext( PanelSectionContext );
	const computedFillProps = useMemo(
		() => ( {
			...( fillProps ?? {} ),
			forwardedContext: [
				...( fillProps?.forwardedContext ?? [] ),
				[ ToolsPanelContext.Provider, { value: toolsPanelContext } ],
				[ PanelSectionContext.Provider, { value: section } ],
			],
		} ),
		[ toolsPanelContext, section, fillProps ]
	);

	return (
		<Slot { ...props } fillProps={ computedFillProps } bubblesVirtually />
	);
}
