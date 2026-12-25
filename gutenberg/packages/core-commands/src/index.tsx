import { useDispatch, useSelect } from '@wordpress/data';
import {
	createRoot,
	StrictMode,
	useEffect,
	useState,
} from '@wordpress/element';
import { privateApis as routerPrivateApis } from '@wordpress/router';
import type { RouterPrivateApis } from '@wordpress/router';
import {
	CommandMenu,
	privateApis as commandsPrivateApis,
	store as commandsStore,
} from '@wordpress/commands';
import { useAdminNavigationCommands } from './admin-navigation-commands';
import { prepareCommandIndex, useCommandIndex } from './command-index';
import { useContentCommands } from './content-commands';
import { useSiteEditorNavigationCommands } from './site-editor-navigation-commands';
import { markSettingsFromAddress } from './mark-field';
import { useScreenCommands, type ScreenCommand } from './use-screen-commands';
import { unlock } from './lock-unlock';
import type { CommandPaletteSettings } from './types';
export type { CommandPaletteSettings, ContentItem, IndexItem } from './types';
export { privateApis } from './private-apis';

const { RouterProvider } = unlock< RouterPrivateApis >( routerPrivateApis );
const { rememberRecent } = unlock< any >( commandsPrivateApis );

declare global {
	interface Window {
		/** The palette before its scripts are there. See `wp_print_command_palette_loader()` in core. */
		wpCommandPalette?: {
			/** The settings of the screen, when they come before the palette or change. */
			settings?: CommandPaletteSettings;
			/** Gets the settings of the next screen of the admin app. */
			onSettings?: ( settings: CommandPaletteSettings ) => void;
			/** What the screen can do. */
			sources?: Set< () => ScreenCommand[] >;
			/** Hands over what someone did, once. */
			takeOver?: (
				open: ( text: string, isByPointer: boolean ) => void
			) => void;
		};
	}
}

// Several users can share a browser.
function getRecentsKey( settings: CommandPaletteSettings ) {
	const { user, is_network_admin: isNetworkAdmin } = settings;
	return user
		? `wp-recent-${ user }${ isNetworkAdmin ? '-network' : '' }`
		: undefined;
}

/**
 * Opens the palette when someone wanted it before it was there. It has to be after the palette.
 *
 * @param props
 * @param props.onText Gets what they typed since then.
 */
function EarlyOpener( { onText }: { onText: ( text: string ) => void } ) {
	const { open, openByPointer } = unlock( useDispatch( commandsStore ) );
	useEffect( () => {
		window.wpCommandPalette?.takeOver?.( ( text, isByPointer ) => {
			onText( text );
			void ( isByPointer ? openByPointer() : open() );
		} );
	}, [ open, openByPointer, onText ] );
	return null;
}

// Register core commands and render the Command Palette.
function CommandPalette( { settings }: { settings: CommandPaletteSettings } ) {
	const { create, is_network_admin: isNetworkAdmin } = settings;
	const recentsKey = getRecentsKey( settings );
	const isOpen = useSelect(
		( select ) => select( commandsStore ).isOpen(),
		[]
	);
	const index = useCommandIndex( isOpen );
	const [ earlyText, setEarlyText ] = useState< string >();
	// Only the first time.
	useEffect(
		() => ( isOpen ? () => setEarlyText( undefined ) : undefined ),
		[ isOpen ]
	);
	// The last one with an address stays, and those of the index know their menu.
	useScreenCommands();
	useAdminNavigationCommands();
	useContentCommands( { recentsKey, create, isDisabled: isNetworkAdmin } );
	useSiteEditorNavigationCommands( isNetworkAdmin, true );
	return (
		<RouterProvider pathArg="p">
			<CommandMenu
				recentsKey={ recentsKey }
				current={ settings.current?.name }
				isWaiting={ ! index }
				initialSearch={ earlyText }
			/>
			<EarlyOpener onText={ setEarlyText } />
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
	if ( settings.index ) {
		prepareCommandIndex( settings.index );
	}
	if ( ! root ) {
		markSettingsFromAddress();
		if ( window.wpCommandPalette ) {
			window.wpCommandPalette.onSettings = initializeCommandPalette;
		}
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
