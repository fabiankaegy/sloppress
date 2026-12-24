import type { ComponentProps } from 'react';
import { privateApis } from '@wordpress/components';
import { unlock } from '../../lock-unlock';

// The same search as in the Options menu of the block toolbar.
export const { SearchableMenu, PanelSectionContext, ExtendPanelContext } =
	unlock( privateApis );

export type MenuEntryGroup = ComponentProps<
	typeof SearchableMenu
>[ 'groups' ][ number ];
