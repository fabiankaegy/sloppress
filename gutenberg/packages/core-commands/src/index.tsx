import { useDispatch } from '@wordpress/data';
import { createRoot, StrictMode, useEffect } from '@wordpress/element';
import { privateApis as routerPrivateApis } from '@wordpress/router';
import type { RouterPrivateApis } from '@wordpress/router';
import { CommandMenu, store as commandsStore } from '@wordpress/commands';
import { useAdminNavigationCommands } from './admin-navigation-commands';
import { useSiteEditorNavigationCommands } from './site-editor-navigation-commands';
import { unlock } from './lock-unlock';
import type { CommandPaletteSettings } from './types';
export type { AdminMenuCommand, CommandPaletteSettings } from './types';
export { privateApis } from './private-apis';

const { RouterProvider } = unlock< RouterPrivateApis >( routerPrivateApis );

declare global {
	interface Window {
		/** What someone did before the palette was there. See `wp_print_command_palette_loader()` in core. */
		wpCommandPalette?: {
			isWanted: boolean;
			stop: () => void;
		};
	}
}

// Register core commands and render the Command Palette.
function CommandPalette( { settings }: { settings: CommandPaletteSettings } ) {
	const { menu_commands: menuCommands, is_network_admin: isNetworkAdmin } =
		settings;
	useAdminNavigationCommands( menuCommands );
	useSiteEditorNavigationCommands( isNetworkAdmin );
	const { open } = useDispatch( commandsStore );
	useEffect( () => {
		window.wpCommandPalette?.stop();
		if ( window.wpCommandPalette?.isWanted ) {
			window.wpCommandPalette.isWanted = false;
			void open();
		}
	}, [ open ] );
	return (
		<RouterProvider pathArg="p">
			<CommandMenu />
		</RouterProvider>
	);
}

/**
 * Initializes the Command Palette.
 *
 * @param settings Command palette settings.
 */
export function initializeCommandPalette( settings: CommandPaletteSettings ) {
	const root = document.createElement( 'div' );
	document.body.appendChild( root );
	createRoot( root ).render(
		<StrictMode>
			<CommandPalette settings={ settings } />
		</StrictMode>
	);
}
