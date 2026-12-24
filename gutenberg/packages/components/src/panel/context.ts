import type { ReactElement, ReactNode } from 'react';
import { createContext } from '@wordpress/element';
import type { ToolsPanelProps } from '../tools-panel/types';
import type { PanelBodyProps } from './types';

/**
 * Extends each `ToolsPanel`, and each `PanelBody` with a name. The block editor
 * uses it to add the controls that plugins registered for the panel.
 */
export const ExtendPanelContext = createContext<
	(
		panel: ReactElement< ToolsPanelProps > | ReactElement< PanelBodyProps >,
		name?: string
	) => ReactNode
>( ( panel ) => panel );
ExtendPanelContext.displayName = 'ExtendPanelContext';
