import type { ComponentProps } from 'react';
import { privateApis } from '@wordpress/components';
import { unlock } from '../../lock-unlock';

export const {
	createMenuEntriesStore,
	MenuEntriesProvider,
	MenuEntry,
	readMenuItems,
	SearchableMenu,
	useMenuEntriesList,
} = unlock( privateApis );

export type Group = ComponentProps<
	typeof SearchableMenu
>[ 'groups' ][ number ];
export type Item = Group[ 'items' ][ number ];
export type Store = ReturnType< typeof createMenuEntriesStore >;
