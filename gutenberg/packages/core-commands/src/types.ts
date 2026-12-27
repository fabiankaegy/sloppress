/**
 * Something in the admin that has an address. See `wp_get_command_index()` in PHP.
 */
export interface IndexItem {
	/** A name that stays the same. */
	name: string;
	/** What it is called. */
	label: string;
	/** The address. */
	url: string;
	/** What it is. */
	type: 'screen' | 'section' | 'setting' | 'command';
	/** Where it is, such as "Settings › General". */
	path?: string;
	/** The slug of its menu. */
	menu?: string;
	/** Other words that find it, with commas between them. */
	keywords?: string;
	/** A sentence whose words find it. */
	about?: string;
}

/**
 * Something that the user can edit, such as a page, a file or a user. See
 * `WP_REST_Admin_Search_Controller` in PHP.
 */
export interface ContentItem {
	/** Its type and ID, such as `page-12`. */
	name: string;
	/** The title. */
	label: string;
	/** The address of the screen where the user edits it. */
	url: string;
	/** What it is, such as "Page". */
	kind: string;
	/** More about it, such as the email address of a user. */
	path?: string;
	/** The address of a small version of an image. */
	image?: string;
}

/**
 * What the server sends for the palette. See `wp_send_command_index()` in PHP.
 */
export interface CommandIndex {
	/** Everything in the admin that has an address. */
	commands: IndexItem[];
	/** The icons of the menus: the markup of an SVG, a class of Dashicons, or an address. */
	icons: Record< string, string >;
}

/**
 * Command palette settings.
 */
export interface CommandPaletteSettings {
	/** Where the index is. The browser keeps it until the version is another one. */
	index?: { url: string; version: string };
	/** What the user can add with the text that finds nothing, such as "Add Page". */
	create?: { label: string; url: string }[];
	/** Where the user can change a value everywhere, such as a price that finds nothing. */
	changeValueUrl?: string | null;
	/** What the current screen edits. */
	current?: ContentItem | null;
	/** Which admin this is. The personal dashboard of a network has no content. */
	scope: 'site' | 'network' | 'user';
	/** The key in the storage of the browser for what was open last. It belongs to the user and the site. */
	recents?: string;
}
