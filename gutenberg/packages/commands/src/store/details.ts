/**
 * What a command of this palette can have in addition to the ones of upstream.
 */
export interface CommandDetails {
	/**
	 * The address that the command opens. The command is a link then, so people can open it in a
	 * new tab too. With a `callback`, only a new tab uses it.
	 */
	url?: string;
	/** Where it is, such as "Settings › General". It shows next to the label. */
	path?: string;
	/** The menu of the admin that its screen is in. The palette shows the screens of one together. */
	menu?: string;
	/** What it is, such as "Page". It shows at the end of the row. */
	kind?: string;
	/** The address of a small image to show in place of the icon. */
	image?: string;
	/** A sentence about it. Its words find the command, after everything else. */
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
	/** Whether it takes any text, such as a question for an assistant. It shows below all results. */
	isForAnyText?: boolean;
}

const NAMES: ( keyof CommandDetails )[] = [
	'url',
	'path',
	'menu',
	'kind',
	'image',
	'about',
	'isCurrent',
	'isUsedHere',
	'isFallback',
	'isForAnyText',
];

/**
 * Returns the details of a command, for the places that copy one.
 *
 * @param command The command.
 */
export const getDetails = ( command: CommandDetails ): CommandDetails =>
	Object.fromEntries( NAMES.map( ( name ) => [ name, command[ name ] ] ) );
