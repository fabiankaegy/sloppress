import type { ReactNode, RefObject } from 'react';

export interface SimpleBlockToolbarProps {
	/** Client IDs of the selected blocks. */
	clientIds: string[];
	className: string;
	toolbarRef?: RefObject< HTMLDivElement | null >;
	/** Shown before everything else, in a toolbar that does not float. */
	parentSelector?: ReactNode;
	hideDragHandle?: boolean;
	/** Whether the toolbar is next to the block, and not in the header. */
	isFloating: boolean;
	/** Whether the block is shown as it looks, and not as HTML. */
	isVisual: boolean;
	/** The groups of `BlockControls` that apply. */
	controlGroups: string[];
	/** Whether the block can have another design. */
	showChangeDesign: boolean;
	showSectionStyle: boolean;
	/** Whether several blocks can become a group. */
	showGroupButtons: boolean;
	/** Whether to say that the block is hidden on some screens. */
	showVisibility: boolean;
	canEdit: boolean;
}

/**
 * Two questions that are still open. A site can set `simpleBlockToolbar` to
 * these options, to compare the answers.
 */
export interface SimpleBlockToolbarVariants {
	/** Where formatting shows up when text is selected. */
	formatting?: 'toolbar' | 'selection';
	/** Whether blocks of text have the handle and the arrows. */
	hasMoversForText?: boolean;
}

export interface ClientIdsProps {
	/** Client IDs of the selected blocks. */
	clientIds: string[];
}
