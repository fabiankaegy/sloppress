import type { JSX } from 'react';

export type CommandCategory =
	'command' | 'view' | 'edit' | 'workflow' | 'action';

/**
 * The categories `registerCommand` and `registerCommandLoader` keep. Any other
 * value, including the internal `workflow`, becomes `action`.
 */
export type RegisterableCommandCategory = Exclude<
	CommandCategory,
	'workflow'
>;

/**
 * Configuration of a registered command.
 */
export interface CommandConfig {
	/**
	 * Command name.
	 */
	name: string;
	/**
	 * Command label.
	 */
	label: string;
	/**
	 * Command search label.
	 */
	searchLabel?: string;
	/**
	 * Command context.
	 */
	context?: string;
	/**
	 * Command category.
	 */
	category?: RegisterableCommandCategory;
	/**
	 * Command icon.
	 */
	icon?: JSX.Element;
	/**
	 * Command callback. Optional for a command with a `url`.
	 */
	callback?: ( options: { close: () => void } ) => void;
	/**
	 * The address that the command opens. People can open it in a new tab too.
	 * With a `callback`, only a new tab uses it.
	 */
	url?: string;
	/**
	 * Where it is, such as "Settings › General". It shows next to the label.
	 */
	path?: string;
	/** The menu of the admin that its screen is in. The palette shows the screens of one together. */
	menu?: string;
	/**
	 * What it is, such as "Page". It shows at the end of the row.
	 */
	kind?: string;
	/**
	 * Address of a small image to show in place of the icon.
	 */
	image?: string;
	/**
	 * A sentence about it. Its words find the command, after everything else.
	 */
	about?: string;

	/**
	 * Whether it is what is open. Its label is the heading of what someone can do with it. Without it,
	 * that is the screen.
	 */
	isCurrent?: boolean;
	/** Whether what is open uses it, such as the template of a page. */
	isUsedHere?: boolean;
	/** Whether it only shows when nothing else matches, such as to add what someone looked for. */
	isFallback?: boolean;
	/**
	 * Whether to disable the command.
	 */
	disabled?: boolean;
	/**
	 * Command keywords for search matching.
	 */
	keywords?: string[];
}

export interface CommandLoaderHookResult {
	commands?: CommandConfig[];
	isLoading?: boolean;
}

export type CommandLoaderHook = ( options: {
	search: string;
} ) => CommandLoaderHookResult | undefined;

/**
 * Command loader config.
 */
export interface CommandLoaderConfig {
	/**
	 * Command loader name.
	 */
	name: string;
	/**
	 * Command loader context.
	 */
	context?: string;
	/**
	 * Command loader category.
	 */
	category?: RegisterableCommandCategory;
	/**
	 * Command loader hook.
	 */
	hook: CommandLoaderHook;
	/**
	 * Whether to disable the command loader.
	 */
	disabled?: boolean;
}

export type Command = Omit< CommandConfig, 'disabled' >;

export type CommandLoader = Omit< CommandLoaderConfig, 'disabled' >;

export type Action =
	| ( Omit< CommandConfig, 'category' > & {
			type: 'REGISTER_COMMAND';
			category: RegisterableCommandCategory;
	  } )
	| { type: 'UNREGISTER_COMMAND'; name: string }
	| ( Omit< CommandLoaderConfig, 'category' > & {
			type: 'REGISTER_COMMAND_LOADER';
			category: RegisterableCommandCategory;
	  } )
	| { type: 'UNREGISTER_COMMAND_LOADER'; name: string }
	| { type: 'OPEN'; isByPointer: boolean }
	| { type: 'CLOSE' }
	| { type: 'SET_CONTEXT'; context: string }
	| {
			type: 'SET_LOADER_LOADING';
			name: string;
			isLoading: boolean | undefined;
	  };

export interface State {
	commands: Record< string, Command >;
	commandLoaders: Record< string, CommandLoader >;
	isOpen: boolean;
	isOpenedByPointer: boolean;
	context: string;
	loaderStates: Record< string, boolean | undefined >;
}
