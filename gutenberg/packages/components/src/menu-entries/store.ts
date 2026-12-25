import type { MenuEntriesStore, MenuEntry } from './types';

/**
 * Creates the list of the controls that a toolbar shows in a menu.
 */
export function createMenuEntriesStore(): MenuEntriesStore {
	const entries = new Map< string, MenuEntry >();
	const listeners = new Set< () => void >();
	let sorted: MenuEntry[] | undefined;
	let isOpen = false;
	const primary = new Set< string >();
	let maximumPrimary = Infinity;

	function notify() {
		sorted = undefined;
		listeners.forEach( ( listener ) => listener() );
	}

	return {
		subscribe( listener ) {
			listeners.add( listener );
			return () => {
				listeners.delete( listener );
			};
		},
		getEntries() {
			sorted ??= Array.from( entries.values() ).sort( ( a, b ) =>
				// eslint-disable-next-line no-bitwise
				a.element.compareDocumentPosition( b.element ) &
				Node.DOCUMENT_POSITION_FOLLOWING
					? -1
					: 1
			);
			return sorted;
		},
		setEntry( entry ) {
			entries.set( entry.id, entry );
			notify();
		},
		removeEntry( id ) {
			entries.delete( id );
			notify();
		},
		isOpen: () => isOpen,
		setIsOpen( newIsOpen ) {
			isOpen = newIsOpen;
			notify();
		},
		addPrimary( id ) {
			primary.add( id );
			notify();
			return () => {
				primary.delete( id );
				notify();
			};
		},
		hasPlace: ( id ) =>
			! primary.has( id ) ||
			[ ...primary ].indexOf( id ) < maximumPrimary,
		setMaximumPrimary( maximum ) {
			if ( maximum !== maximumPrimary ) {
				maximumPrimary = maximum;
				notify();
			}
		},
	};
}
