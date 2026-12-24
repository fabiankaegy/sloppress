import { useDispatch } from '@wordpress/data';
import { createRoot, StrictMode, useEffect } from '@wordpress/element';
import { privateApis as routerPrivateApis } from '@wordpress/router';
import type { RouterPrivateApis } from '@wordpress/router';
import {
	CommandMenu,
	privateApis as commandsPrivateApis,
	store as commandsStore,
} from '@wordpress/commands';
import { useAdminNavigationCommands } from './admin-navigation-commands';
import { useContentCommands } from './content-commands';
import { useSiteEditorNavigationCommands } from './site-editor-navigation-commands';
import { markSettingsFromAddress } from './mark-field';
import { unlock } from './lock-unlock';
import type { CommandPaletteSettings } from './types';
export type { CommandPaletteSettings, ContentItem, IndexItem } from './types';
export { privateApis } from './private-apis';

const { RouterProvider } = unlock< RouterPrivateApis >( routerPrivateApis );
const { rememberRecent } = unlock< any >( commandsPrivateApis );

declare global {
	interface Window {
		/** What someone did before the palette was there. See `wp_print_early_command_palette_script()`. */
		wpEarlyCommandPalette?: { isWanted: boolean; stop: () => void };
	}
}

// Several users can share a browser.
function getRecentsKey( settings: CommandPaletteSettings ) {
	const { user, is_network_admin: isNetworkAdmin } = settings;
	return user
		? `wp-recent-${ user }${ isNetworkAdmin ? '-network' : '' }`
		: undefined;
}

/** Opens the palette when someone wanted it before it was there. It has to be after the palette. */
function EarlyOpener() {
	const { open } = useDispatch( commandsStore );
	useEffect( () => {
		const early = window.wpEarlyCommandPalette;
		early?.stop();
		if ( early?.isWanted ) {
			early.isWanted = false;
			void open();
		}
	}, [ open ] );
	return null;
}

// Register core commands and render the Command Palette.
function CommandPalette( { settings }: { settings: CommandPaletteSettings } ) {
	const { commands, create, is_network_admin: isNetworkAdmin } = settings;
	const recentsKey = getRecentsKey( settings );
	useAdminNavigationCommands( commands, settings.icons );
	useContentCommands( { recentsKey, create, isDisabled: isNetworkAdmin } );
	useSiteEditorNavigationCommands( isNetworkAdmin, true );
	return (
		<RouterProvider pathArg="p">
			<CommandMenu
				recentsKey={ recentsKey }
				current={ settings.current?.name }
			/>
			<EarlyOpener />
		</RouterProvider>
	);
}

let root: ReturnType< typeof createRoot > | undefined;

/**
 * Initializes the Command Palette. The admin app calls it again when another screen opens.
 *
 * @param settings Command palette settings.
 */
export function initializeCommandPalette( settings: CommandPaletteSettings ) {
	const recentsKey = getRecentsKey( settings );
	if ( settings.current && recentsKey ) {
		rememberRecent( recentsKey, settings.current );
	}
	if ( ! root ) {
		markSettingsFromAddress();
		const element = document.createElement( 'div' );
		document.body.appendChild( element );
		root = createRoot( element );
	}
	root.render(
		<StrictMode>
			<CommandPalette settings={ settings } />
		</StrictMode>
	);
}
