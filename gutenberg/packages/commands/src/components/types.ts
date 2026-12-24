import type { CommandConfig } from '../store/types';

export interface CommandMenuProps {
	/**
	 * The key in the storage of the browser for what was open last. It has to belong to the
	 * user, such as a name with their ID. Without it, only commands show under "Recent".
	 */
	recentsKey?: string;
	/** The name of what is open now, which the palette does not have to offer. */
	current?: string;
}

export interface CommandItemProps {
	command: CommandConfig;
	/** The text to highlight. */
	search: string;
	/** Makes the item unique, because a command can be in two groups. */
	value: string;
	onSelect: () => void;
}
