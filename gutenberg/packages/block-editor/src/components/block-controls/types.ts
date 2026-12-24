import type { ComponentProps, ReactNode } from 'react';
import type { SlotComponentProps, ToolbarGroup } from '@wordpress/components';

/**
 * Props of `BlockControls`.
 */
export interface BlockControlsFillProps {
	group?: string;
	controls?: ComponentProps< typeof ToolbarGroup >[ 'controls' ];
	children?: ReactNode;
	/**
	 * Whether the controls are what people do with this block most of the time.
	 * The simpler toolbar shows them, with their name, and moves all others to
	 * the Options menu.
	 */
	isPrimary?: boolean;
	__experimentalShareWithChildBlocks?: boolean;
}

/**
 * Props of `BlockControls.Slot`.
 */
export type BlockControlsSlotProps = Omit<
	Extract< SlotComponentProps, { bubblesVirtually: true } >,
	'name' | 'fillProps' | 'bubblesVirtually' | 'children'
> & {
	group?: string;
};
