import { createContext, useContext } from '@wordpress/element';
import type { ReactElement, ReactNode } from 'react';
import type {
	ToolsPanelContext as ToolsPanelContextType,
	ToolsPanelProps,
} from './types';

const noop = () => undefined;

export const ToolsPanelContext = createContext< ToolsPanelContextType >( {
	menuItems: { default: {}, optional: {} },
	hasMenuItems: false,
	isResetting: false,
	shouldRenderPlaceholderItems: false,
	registerPanelItem: noop,
	deregisterPanelItem: noop,
	flagItemCustomization: noop,
	registerResetAllFilter: noop,
	deregisterResetAllFilter: noop,
	areAllOptionalControlsHidden: true,
} );
ToolsPanelContext.displayName = 'ToolsPanelContext';

/**
 * Extends each `ToolsPanel` that has a `name`. The block editor uses it to add
 * the controls that plugins registered for the panel.
 */
export const NamedToolsPanelContext = createContext<
	( name: string, panel: ReactElement< ToolsPanelProps > ) => ReactNode
>( ( _, panel ) => panel );
NamedToolsPanelContext.displayName = 'NamedToolsPanelContext';

export const useToolsPanelContext = () =>
	useContext< ToolsPanelContextType >( ToolsPanelContext );
