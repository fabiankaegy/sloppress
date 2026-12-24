import type { ReactNode } from 'react';
import type { Props as IconProps } from '../icon';

/**
 * An item of a `SearchableMenu`.
 */
export interface MenuEntryItem {
	id: string;
	/** The text of the item. */
	label: string;
	/** What the item is called without the group around it. Search uses it too. */
	name?: string;
	/** The part of the menu that the item belongs to. */
	section?: string;
	/**
	 * An icon, or an element of the page to copy it from. Only submenus show
	 * it, because the words line up better without icons.
	 */
	icon?: IconProps[ 'icon' ] | Element;
	/** The current value, for items with a submenu. */
	value?: string;
	shortcut?: string;
	description?: string;
	isChecked?: boolean;
	/** Whether only one of the items around it can be checked. */
	isRadio?: boolean;
	isDisabled?: boolean;
	onSelect?: () => void;
	/** How many items this one is inside of, in a list that is a tree. */
	depth?: number;
	/** Called when the pointer or the focus is on the item, and when it leaves. */
	onHighlight?: ( isHighlighted: boolean ) => void;
	/** The submenu. */
	groups?: MenuEntryGroup[];
	/**
	 * Whether the submenu only collects items, so that their names are clear
	 * without it.
	 */
	isFolder?: boolean;
	/**
	 * Receives the element of the submenu, for content that is not a list of
	 * items.
	 */
	setContentElement?: ( element: HTMLElement | null ) => void;
}

export interface MenuEntryGroup {
	id: string;
	label?: string;
	items: MenuEntryItem[];
}

/**
 * What a control says about its place in the menu.
 */
export interface MenuEntryInfo {
	/** Keeps the control in the toolbar, with its name. */
	isPrimary?: boolean;
	/** Whether a button hides the control, if it stays in the toolbar. */
	isCollapsed?: boolean;
	/** The part of the menu that the control belongs to. */
	section?: string;
	/** A shorter name, for controls that have a heading above them. */
	label?: string;
	/** The current value, if none of the options says it. */
	value?: string;
	/** Shorter names for the options, by their title. */
	optionLabels?: Record< string, string >;
}

/**
 * A control of a toolbar that shows up in a menu.
 */
export interface MenuEntry extends MenuEntryItem {
	/** Where the control is in the toolbar. */
	element: Element;
}

export interface MenuEntriesStore {
	subscribe: ( listener: () => void ) => () => void;
	/** The entries, in the order of their controls in the toolbar. */
	getEntries: () => MenuEntry[];
	setEntry: ( entry: MenuEntry ) => void;
	removeEntry: ( id: string ) => void;
	/** Whether the menu is open. Only then, controls render their submenu. */
	isOpen: () => boolean;
	setIsOpen: ( isOpen: boolean ) => void;
	/** Asks for a place in the toolbar. Returns a function that gives it back. */
	addPrimary: ( id: string ) => () => void;
	/** Whether the control stays in the toolbar. */
	hasPlace: ( id: string ) => boolean;
	/** How many controls can stay in the toolbar. The others are in the menu. */
	setMaximumPrimary: ( maximum: number ) => void;
}

export interface MenuEntriesProviderProps {
	/** The menu for the controls inside, or nothing to keep them where they are. */
	store: MenuEntriesStore | undefined;
	children: ReactNode;
}
