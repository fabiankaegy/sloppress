import { useCommandLoader, type CommandConfig } from '@wordpress/commands';
import { useState } from '@wordpress/element';
import type { ReactElement } from 'react';

/** From `useScreenCommands()` of the admin app. */
export interface ScreenCommand {
	name: string;
	label: string;
	path?: string;
	icon?: ReactElement;
	url?: string;
	onRun?: () => void;
	isHidden?: boolean;
}

const getCommands = ( isHidden: boolean ) =>
	Array.from( window.wpCommandPalette?.sources ?? [] )
		.flatMap( ( source ) => source() )
		.filter( ( command ) => !! command.isHidden === isHidden )
		.map( ( { onRun, isHidden: _, ...command } ): CommandConfig => ( {
			...command,
			category: command.url ? 'view' : 'command',
			callback:
				onRun &&
				( ( { close } ) => {
					close();
					onRun();
				} ),
		} ) );

// The palette uses a loader from when it opens until it closes, and the screen stays the same.
const useCommands = () => ( {
	commands: useState( () => getCommands( false ) )[ 0 ],
	isLoading: false,
} );
const useHiddenCommands = () => ( {
	commands: useState( () => getCommands( true ) )[ 0 ],
	isLoading: false,
} );

/** Adds what the current screen of the admin app can do. */
export function useScreenCommands() {
	useCommandLoader( {
		name: 'core/admin-app/screen',
		context: 'root',
		hook: useCommands,
	} );
	useCommandLoader( {
		name: 'core/admin-app/screen-views',
		hook: useHiddenCommands,
	} );
}
