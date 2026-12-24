import type { ComponentType, ReactNode } from 'react';
import { createContext } from '@wordpress/element';
import type { ToolsPanelMenuItems } from './types';

export interface PanelSectionHeaderProps {
	label: string;
	menuItems: ToolsPanelMenuItems;
	resetAll: () => void;
}

export interface PanelSectionItemProps {
	label: string;
	hasValue: () => boolean;
	onDeselect?: () => void;
	children?: ReactNode;
}

/**
 * Turns a `ToolsPanel` into a section that opens and closes.
 */
export interface PanelSection {
	/** A closed section does not render its controls. */
	isOpen: boolean;
	/** Whether all controls show, and not only the default ones. */
	isShowingAll: boolean;
	/** Whether a control shows at all. */
	isAvailable?: ( label: string ) => boolean;
	/** Replaces the header with the menu. */
	Header: ComponentType< PanelSectionHeaderProps >;
	/** Is around each control. */
	Item: ComponentType< PanelSectionItemProps >;
}

export const PanelSectionContext = createContext< PanelSection | undefined >(
	undefined
);
PanelSectionContext.displayName = 'PanelSectionContext';
