import { createContext } from '@wordpress/element';
import type { MenuEntryGroup } from './menu';

/**
 * A panel in the column.
 */
export interface Section {
	id: string;
	label: string;
	element: HTMLElement;
	/** Returns the settings of the section, for the search. */
	getItems: () => MenuEntryGroup[ 'items' ];
}

export interface InspectorColumn {
	/** The block whose settings the column shows. */
	clientId: string;
	blockName: string;
	/** All selected blocks, if there are several. */
	clientIds?: string[];
	/** The sections that the user has opened or closed for this type of block. */
	openSections: Record< string, boolean >;
	setIsOpen: ( id: string, isOpen: boolean ) => void;
	/** While someone searches, closed panels render, so that the search can read them. */
	isSearching: boolean;
	/** Whether people see the block because of its content, so its styles start closed. */
	isSection?: boolean;
	/** Whether the panels are for a state such as hover, and not for the block itself. */
	isStyleState?: boolean;
	/** Whether the panels are for what the block says. */
	isContent?: boolean;
	/** The panel for styles that is open, even without a value. */
	firstStyle: string;
	/** Shows the panels that are folded away. */
	openFold: () => void;
	registerSection: ( section: Section ) => () => void;
}

/**
 * Only there when the settings of the block are in one column.
 */
export const InspectorColumnContext = createContext<
	InspectorColumn | undefined
>( undefined );
InspectorColumnContext.displayName = 'InspectorColumnContext';
