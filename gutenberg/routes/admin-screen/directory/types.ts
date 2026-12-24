/** What the user can do with a plugin, or what the button says instead. */
export interface PluginAction {
	/** Null when the button is only a text, such as "Active". */
	type: 'install' | 'update' | 'activate' | null;
	label: string;
	/** The label with the name of the plugin. */
	name: string | null;
	/** Null when the plugin does not work here. */
	url: string | null;
	/** The file of an installed plugin. */
	plugin: string | null;
	isActive: boolean;
}

/** What `wp_admin_app_read_plugin_card()` returns. */
export interface Plugin {
	slug: string;
	name: string;
	icon: string | null;
	author: string;
	description: string;
	/** Why it does not work here, or which other plugins it needs. */
	notes: { isError: boolean; html: string }[];
	action: PluginAction | null;
	/** The markup of the links that plugins add. */
	links: string[];
	/** From 0 to 100. */
	rating: number;
	ratingCount: number;
	installs: string;
	updated: string;
	/** What to say when nobody has tested it with this version of WordPress. */
	untested: string;
}

/** What `wp_admin_app_read_plugin_upload()` returns. */
export interface Upload {
	url: string;
	nonce: string;
	field: string;
	label: string;
	help: string;
}

/** What `wp_admin_app_read_plugin_directory()` returns. */
export interface Directory< Item > {
	items: Item[];
	totalItems: number;
	totalPages: number;
	page: number;
	tab: string;
	search: string;
	searchType: string;
	/** Why the directory did not answer. */
	problem: string | null;
	upload: Upload | null;
	favorites: { user: string; nonce: string } | null;
}
