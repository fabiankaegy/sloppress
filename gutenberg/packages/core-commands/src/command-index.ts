import { useEffect, useSyncExternalStore } from '@wordpress/element';
import type { CommandIndex, CommandPaletteSettings } from './types';

type Source = NonNullable< CommandPaletteSettings[ 'index' ] >;

/** The key in the storage of the browser. The value starts with the version. */
const STORAGE_KEY = 'wp-command-index';

/** What opens the palette, apart from the keyboard shortcut. */
const OPENERS =
	'#menu-search, #wp-admin-bar-command-palette, .editor-document-bar__command';

/** What the palette has when the index does not load. It tries again when it opens the next time. */
const EMPTY: CommandIndex = { commands: [], icons: {} };

let current: { version: string; index: CommandIndex } | undefined;
let loadingVersion: string | undefined;
let wanted: Source | undefined;
const listeners = new Set< () => void >();

function setCurrent( next: typeof current ) {
	current = next;
	listeners.forEach( ( listener ) => listener() );
}

function readStored( version: string ): CommandIndex | undefined {
	try {
		const stored = window.sessionStorage.getItem( STORAGE_KEY );
		return stored?.startsWith( version )
			? JSON.parse( stored.slice( version.length ) )
			: undefined;
	} catch {
		// The browser does not allow the storage.
		return undefined;
	}
}

/**
 * Gets the index from the server.
 *
 * @param source Where it is, and its version.
 */
export async function loadCommandIndex( source: Source ) {
	const { url, version } = source;
	if (
		loadingVersion === version ||
		( current?.version === version && current.index !== EMPTY )
	) {
		return;
	}
	loadingVersion = version;
	let index = EMPTY;
	try {
		const response = await window.fetch( url, {
			headers: { Accept: 'application/json' },
		} );
		const text = await response.text();
		if ( response.ok ) {
			index = JSON.parse( text );
			window.sessionStorage.setItem( STORAGE_KEY, version + text );
		}
	} catch {
		// Without the index, the palette still finds content. The storage can also be full.
	}
	if ( loadingVersion === version ) {
		loadingVersion = undefined;
		setCurrent( { version, index } );
	}
}

function onApproach( event: Event ) {
	if ( wanted && ( event.target as Element ).closest?.( OPENERS ) ) {
		void loadCommandIndex( wanted );
	}
}

/**
 * Gets the index before someone needs it. When this session does not have it, it loads when the
 * browser has nothing else to do, or when the pointer or the focus is on what opens the palette.
 *
 * @param source Where it is, and its version.
 */
export function prepareCommandIndex( source: Source ) {
	if ( ! wanted ) {
		document.addEventListener( 'pointerover', onApproach );
		document.addEventListener( 'focusin', onApproach );
	}
	wanted = source;
	const { version } = source;
	const stored =
		current?.version === version ? undefined : readStored( version );
	// Without a stored one, those who read the index still have to know about the new version.
	setCurrent( stored ? { version, index: stored } : current );
	if ( current?.version === version ) {
		return;
	}
	const load = () => {
		// Another screen can have another version by now.
		if ( wanted === source ) {
			void loadCommandIndex( source );
		}
	};
	const wait = () =>
		window.requestIdleCallback
			? window.requestIdleCallback( load )
			: // Safari.
				window.setTimeout( load, 500 );
	if ( document.readyState === 'complete' ) {
		wait();
	} else {
		window.addEventListener( 'load', wait, { once: true } );
	}
}

function subscribe( listener: () => void ) {
	listeners.add( listener );
	return () => {
		listeners.delete( listener );
	};
}

function getCommandIndex() {
	if ( ! wanted ) {
		return EMPTY;
	}
	return current?.version === wanted.version ? current.index : undefined;
}

/**
 * Returns the index, or undefined while it loads. Without an address, there is no index.
 *
 * @param isNeeded Whether someone needs it now.
 */
export function useCommandIndex( isNeeded = false ): CommandIndex | undefined {
	useEffect( () => {
		if ( isNeeded && wanted ) {
			void loadCommandIndex( wanted );
		}
	}, [ isNeeded ] );
	return useSyncExternalStore( subscribe, getCommandIndex );
}
