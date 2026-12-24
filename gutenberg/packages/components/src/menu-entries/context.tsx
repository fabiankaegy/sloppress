import {
	createContext,
	useContext,
	useId,
	useLayoutEffect,
	useSyncExternalStore,
} from '@wordpress/element';
import type { ReactNode } from 'react';
import type {
	MenuEntriesProviderProps,
	MenuEntriesStore,
	MenuEntryInfo,
} from './types';

const MenuEntriesContext = createContext< MenuEntriesStore | undefined >(
	undefined
);
MenuEntriesContext.displayName = 'MenuEntriesContext';

const MenuEntryInfoContext = createContext< MenuEntryInfo >( {} );
MenuEntryInfoContext.displayName = 'MenuEntryInfoContext';

const noop = () => () => {};

/**
 * Moves the toolbar controls inside of it into a menu. `ToolbarButton`,
 * `ToolbarDropdownMenu`, and `ToolbarGroup` do that on their own, so that the
 * code that uses them does not have to change. Everything else stays where it
 * is.
 *
 * @param props
 * @param props.store
 * @param props.children
 */
export function MenuEntriesProvider( {
	store,
	children,
}: MenuEntriesProviderProps ) {
	return (
		<MenuEntriesContext.Provider value={ store }>
			{ children }
		</MenuEntriesContext.Provider>
	);
}

/**
 * Says where the controls inside of it belong when a menu shows them. Without
 * such a menu, it does nothing.
 *
 * @param props
 * @param props.children
 */
export function MenuEntry( {
	children,
	...info
}: MenuEntryInfo & { children: ReactNode } ) {
	const outer = useContext( MenuEntryInfoContext );
	return (
		<MenuEntryInfoContext.Provider value={ { ...outer, ...info } }>
			{ children }
		</MenuEntryInfoContext.Provider>
	);
}

/**
 * Returns the menu that shows the control instead of the toolbar, if there is
 * one.
 */
export function useMenuEntries() {
	const store = useContext( MenuEntriesContext );
	const { isPrimary } = useContext( MenuEntryInfoContext );
	return isPrimary ? undefined : store;
}

/**
 * Returns whether the control is one of the few that stay in a short toolbar,
 * or the menu that shows it instead.
 */
export function useMenuEntryPlace() {
	const id = useId();
	const store = useContext( MenuEntriesContext );
	const { isPrimary } = useContext( MenuEntryInfoContext );
	const primaryStore = isPrimary ? store : undefined;
	useLayoutEffect(
		() => primaryStore?.addPrimary( id ),
		[ primaryStore, id ]
	);
	const hasPlace = useSyncExternalStore(
		primaryStore?.subscribe ?? noop,
		() => primaryStore?.hasPlace( id ) ?? false
	);
	return { isPrimary: hasPlace, store: hasPlace ? undefined : store };
}

export function useMenuEntryInfo() {
	return useContext( MenuEntryInfoContext );
}

/**
 * Returns the entries of the menu.
 *
 * @param store
 */
export function useMenuEntriesList( store: MenuEntriesStore ) {
	return useSyncExternalStore( store.subscribe, store.getEntries );
}

export function useIsMenuOpen( store: MenuEntriesStore | undefined ) {
	return useSyncExternalStore(
		store?.subscribe ?? noop,
		() => store?.isOpen() ?? false
	);
}

export { MenuEntriesContext };
